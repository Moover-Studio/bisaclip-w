<?php
// Proses latar belakang alat More tools: php tools/media_job.php <upscale|compress> <folder item>
//   upscale  + video : perbesar 2x / 4x (maks. 4K). Mac + video kecil (≤960 px): AI super-resolution Apple per frame
//                      (tools/superres mode ll), lalu diskalakan ke ukuran tujuan; selain itu penskalaan Lanczos + dipertajam.
//   compress + video : H.264 (CRF sesuai level) + AAC, resolusi bisa dibatasi.
//   compress + gambar: tools/compress_image.py (kualitas sesuai level, format & ukuran maks.).
//   convert  + gambar: tools/convert_image.py (ubah format: JPG, PNG, WEBP, AVIF, GIF, BMP, TIFF).
// Status (state queued|running|done|error, progress, msg, ai, ow, oh, size, same) ditulis ke status.json.
// Satu item per alat diproses sekali waktu (kunci <folder alat>/.lock, sama dengan tools/upscale_image.py).
if (PHP_SAPI !== 'cli') {
    exit;
}
require dirname(__DIR__) . '/config.php';
umask(0000);
set_time_limit(0);
setup_env();

[, $tool, $dir] = $argv + [null, '', ''];
if (!in_array($tool, ['upscale', 'compress', 'convert'], true) || !is_file("$dir/meta.json")) {
    exit("Item tidak valid\n");
}
$meta = json_decode((string) file_get_contents("$dir/meta.json"), true);
$st = ['state' => 'queued', 'progress' => 0, 'msg' => 'Menunggu antrean…', 'pid' => getmypid()];
$save = function (array $kw = []) use (&$st, $dir) {
    $st = array_merge($st, $kw, ['t' => time()]);
    file_put_contents("$dir/status.json.tmp", json_encode($st));
    @chmod("$dir/status.json.tmp", 0666);
    rename("$dir/status.json.tmp", "$dir/status.json");
};
$save();

$lock = fopen(dirname($dir) . '/.lock', 'c');
while (!flock($lock, LOCK_EX | LOCK_NB)) {
    if (!is_dir($dir)) {
        exit; // item dihapus selagi menunggu
    }
    $save(); // tetap segar supaya tidak dianggap macet
    sleep(2);
}

/** Jalankan perintah; tiap baris "out_time_us=" (ffmpeg -progress) diteruskan ke $onTime (detik). [kode keluar, 20 baris terakhir]. */
function mj_run(string $cmd, ?callable $onTime = null): array
{
    if (IS_WIN) {
        // Windows: pipe proses tidak bisa di-select, output (stdout+stderr) dibaca lewat file (win_run)
        $tail = [];
        $buf = '';
        [$code] = win_run($cmd, function (string $chunk) use (&$buf, &$tail, $onTime) {
            $buf .= $chunk;
            while (($pos = strpos($buf, "\n")) !== false) {
                $line = trim(substr($buf, 0, $pos));
                $buf = substr($buf, $pos + 1);
                if ($onTime && str_starts_with($line, 'out_time_us=')) {
                    $onTime(((int) substr($line, 12)) / 1e6);
                } elseif ($line !== '' && !preg_match('/^[a-z_]+=/', $line)) {
                    $tail[] = $line;
                    $tail = array_slice($tail, -20);
                }
            }
        }, function () use ($onTime) {
            $onTime && $onTime(null); // detak supaya status tetap segar
            return null;
        }, true);
        return [$code, $tail];
    }
    $p = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    if (!is_resource($p)) {
        return [1, ['gagal menjalankan proses']];
    }
    stream_set_blocking($pipes[1], false);
    stream_set_blocking($pipes[2], false);
    $tail = [];
    $buf = ['', ''];
    while (true) {
        $r = [$pipes[1], $pipes[2]];
        $w = $e = null;
        if (@stream_select($r, $w, $e, 2) === false) {
            break;
        }
        foreach ([1, 2] as $k) {
            $chunk = (string) fread($pipes[$k], 65536);
            $buf[$k - 1] .= $chunk;
            while (($pos = strpos($buf[$k - 1], "\n")) !== false) {
                $line = trim(substr($buf[$k - 1], 0, $pos));
                $buf[$k - 1] = substr($buf[$k - 1], $pos + 1);
                if ($onTime && str_starts_with($line, 'out_time_us=')) {
                    $onTime(((int) substr($line, 12)) / 1e6);
                } elseif ($line !== '' && !preg_match('/^[a-z_]+=/', $line)) {
                    $tail[] = $line;
                    $tail = array_slice($tail, -20);
                }
            }
        }
        if ($onTime) {
            $onTime(null); // detak supaya status tetap segar walau ffmpeg belum memberi kabar
        }
        if (feof($pipes[1]) && feof($pipes[2])) {
            break;
        }
    }
    fclose($pipes[1]);
    fclose($pipes[2]);
    return [proc_close($p), $tail];
}

function mj_error(array $tail): string
{
    $msg = trim((string) end($tail));
    return $msg !== '' ? mb_substr($msg, 0, 200) : 'Proses gagal.';
}

$even = fn(float $v) => max(2, (int) round($v / 2) * 2);
const UPSCALE_SIDE_CAP = 3840; // hasil upscale video maks. 4K

try {
    $save(['state' => 'running', 'progress' => 0, 'msg' => 'Menyiapkan…']);
    $in = "$dir/in.{$meta['ext']}";
    $type = $meta['type'] ?? 'image';

    if ($tool === 'convert') {
        // Ubah format gambar (JPG, PNG, WEBP, AVIF, GIF, BMP, TIFF)
        $outExt = $meta['out_ext'];
        $save(['msg' => 'Mengubah ke ' . strtoupper($outExt) . '…', 'progress' => 30]);
        [$code, $tail] = mj_run(implode(' ', array_map('sh_arg', [PYTHON, APP_DIR . '/tools/convert_image.py', $in, "$dir/out.$outExt",
            (string) ($meta['quality'] ?? 90), (string) ($meta['bg'] ?? 'white')])) . ' 2>&1');
        $res = json_decode((string) end($tail), true);
        if ($code !== 0 || !is_array($res) || empty($res['w']) || !is_file("$dir/out.$outExt")) {
            throw new RuntimeException(is_array($res) && !empty($res['error']) ? $res['error'] : mj_error($tail));
        }
        clearstatcache();
        $save(['state' => 'done', 'progress' => 100, 'msg' => 'Selesai', 'ow' => (int) $res['w'], 'oh' => (int) $res['h'], 'size' => filesize("$dir/out.$outExt")]);
        exit;
    }

    if ($type === 'image') {
        // Compress gambar (upscale gambar memakai tools/upscale_image.py)
        $outExt = $meta['out_ext'];
        $save(['msg' => 'Mengompres gambar…', 'progress' => 30]);
        [$code, $tail] = mj_run(implode(' ', array_map('sh_arg', [PYTHON, APP_DIR . '/tools/compress_image.py', $in, "$dir/out.$outExt",
            (string) $meta['level'], (string) ($meta['max_side'] ?? 0)])) . ' 2>&1');
        $res = json_decode((string) end($tail), true);
        if ($code !== 0 || !is_array($res) || !is_file("$dir/out.$outExt")) {
            throw new RuntimeException(is_array($res) && !empty($res['error']) ? $res['error'] : mj_error($tail));
        }
        clearstatcache();
        $same = false;
        if (filesize("$dir/out.$outExt") >= filesize($in) && $outExt === $meta['ext'] && empty($meta['max_side'])) {
            copy($in, "$dir/out.$outExt"); // tidak bisa lebih kecil: pakai file asli
            $same = true;
        }
        $save(['state' => 'done', 'progress' => 100, 'msg' => 'Selesai', 'ow' => (int) $res['w'], 'oh' => (int) $res['h'],
            'size' => filesize("$dir/out.$outExt"), 'same' => $same]);
        exit;
    }

    // ---------- Video ----------
    [$w, $h, $dur] = [(int) $meta['w'], (int) $meta['h'], max(0.1, (float) $meta['dur'])];
    $out = "$dir/out.mp4";
    $tmp = "$dir/out.part.mp4";
    @unlink($tmp);
    $progress = function (?float $t) use ($save, $dur, &$st) {
        static $last = 0;
        if ($t !== null) {
            $st['progress'] = round(min(99, $t / $dur * 100), 1);
        }
        if (time() - $last >= 2) {
            $last = time();
            $save();
        }
    };
    $prog = ' -nostats -progress pipe:1';

    if ($tool === 'upscale') {
        $k = (int) $meta['scale'];
        $sc = min($k, UPSCALE_SIDE_CAP / max($w, $h));
        [$ow, $oh] = [$even($w * $sc), $even($h * $sc)];
        $fps = (float) ($meta['fps'] ?: 30);
        // Bitrate hasil sebanding jumlah piksel (±12 Mbps untuk 1080p30)
        $mbps = (int) max(8, min(80, round($ow * $oh / (1920 * 1080) * 12 * max(1, $fps / 30))));
        $encs = IS_MAC ? ["-c:v h264_videotoolbox -b:v {$mbps}M -maxrate " . round($mbps * 1.5) . "M -bufsize " . ($mbps * 2) . 'M -allow_sw 1 -profile:v high',
            '-c:v libx264 -preset medium -crf 18'] : ['-c:v libx264 -preset medium -crf 18'];
        $sr = IS_MAC && is_executable(APP_DIR . '/tools/superres') && max($w, $h) <= 960 && min($w, $h) >= 64;
        $common = " -map '1:a:0?' -c:a aac -b:a 192k -pix_fmt yuv420p -movflags +faststart -shortest";
        $done = false;
        $err = '';
        foreach ($sr ? [true, false] : [false] as $useAi) {
            foreach ($encs as $enc) {
                $save(['ai' => $useAi, 'msg' => $useAi ? 'AI upscale per frame…' : 'Memperbesar video…', 'progress' => 0]);
                if ($useAi) {
                    // AI 2x dari ukuran asli (genap), lalu diskalakan ke tujuan kalau 4x
                    [$iw, $ih] = [$even($w), $even($h)];
                    $fpsArg = rtrim(rtrim(number_format($fps, 3, '.', ''), '0'), '.');
                    $post = $ow === $iw * 2 && $oh === $ih * 2 ? 'null' : "scale=$ow:$oh:flags=lanczos,cas=0.3";
                    $cmd = '/bin/bash -c ' . sh_arg('set -o pipefail; ' . sh_arg(FFMPEG) . ' -hide_banner -nostdin -loglevel error -i ' . sh_arg($in)
                        . " -vf scale=$iw:$ih:flags=lanczos -f rawvideo -pix_fmt bgra - | " . sh_arg(APP_DIR . '/tools/superres') . " $iw $ih " . ($iw * 2) . ' ' . ($ih * 2) . ' ll | '
                        . sh_arg(FFMPEG) . " -hide_banner -nostdin -y -loglevel error$prog -f rawvideo -pix_fmt bgra -s " . ($iw * 2) . 'x' . ($ih * 2)
                        . " -framerate $fpsArg -i - -i " . sh_arg($in) . " -vf $post -map 0:v $enc$common " . sh_arg($tmp));
                } else {
                    $cmd = sh_arg(FFMPEG) . " -hide_banner -nostdin -y -loglevel error$prog -i " . sh_arg($in) . ' -i ' . sh_arg($in)
                        . " -vf scale=$ow:$oh:flags=lanczos+accurate_rnd,cas=0.4 -map 0:v:0 $enc$common " . sh_arg($tmp);
                }
                [$code, $tail] = mj_run($cmd . ' 2>&1', $progress);
                clearstatcache();
                if ($code === 0 && is_file($tmp) && filesize($tmp) > 0) {
                    $done = true;
                    break 2;
                }
                $err = mj_error($tail);
                if ($useAi && $code === 3) {
                    break; // AI tidak didukung: langsung jalur biasa
                }
            }
        }
        if (!$done) {
            throw new RuntimeException($err ?: 'Gagal memperbesar video.');
        }
        rename($tmp, $out);
        $save(['state' => 'done', 'progress' => 100, 'msg' => 'Selesai', 'ow' => $ow, 'oh' => $oh, 'size' => filesize($out)]);
        exit;
    }

    // Compress video: CRF makin besar = file makin kecil; resolusi hanya diperkecil (tidak pernah diperbesar)
    [$crf, $abr] = ['light' => [23, 160], 'medium' => [27, 128], 'strong' => [31, 96]][$meta['level'] ?? 'medium'] ?? [27, 128];
    $max = (int) ($meta['max_side'] ?? 0);
    $sc = $max > 0 && max($w, $h) > $max ? $max / max($w, $h) : 1;
    [$ow, $oh] = [$even($w * $sc), $even($h * $sc)];
    $save(['msg' => 'Mengompres video…', 'progress' => 0]);
    $cmd = sh_arg(FFMPEG) . " -hide_banner -nostdin -y -loglevel error$prog -i " . sh_arg($in)
        . " -map 0:v:0 -map '0:a:0?' -vf scale=$ow:$oh:flags=lanczos -c:v libx264 -preset medium -crf $crf -pix_fmt yuv420p"
        . " -c:a aac -b:a {$abr}k -movflags +faststart " . sh_arg($tmp);
    [$code, $tail] = mj_run($cmd . ' 2>&1', $progress);
    clearstatcache();
    if ($code !== 0 || !is_file($tmp) || filesize($tmp) === 0) {
        throw new RuntimeException(mj_error($tail));
    }
    $same = false;
    if (filesize($tmp) >= filesize($in) && $meta['ext'] === 'mp4' && $sc === 1) {
        copy($in, $tmp); // sudah optimal: hasil kompres malah lebih besar, pakai file asli
        $same = true;
    }
    rename($tmp, $out);
    $save(['state' => 'done', 'progress' => 100, 'msg' => 'Selesai', 'ow' => $ow, 'oh' => $oh, 'size' => filesize($out), 'same' => $same]);
} catch (Throwable $e) {
    @unlink("$dir/out.part.mp4");
    $save(['state' => 'error', 'msg' => $e->getMessage() ?: 'Proses gagal.']);
    exit(1);
}
