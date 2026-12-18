<?php
// Potong satu clip langsung dari stream YouTube (dipanggil dari worker.php untuk mode=clip)

require_once __DIR__ . '/subtitles.php';
require_once __DIR__ . '/editor_lib.php';
require_once __DIR__ . '/source.php';

const CLIP_LAYOUTS = [
    'speaker' => '9:16 ikuti pembicara',
    'split' => '9:16 split screen',
    'gaming' => '9:16 streaming game',
    'landscape' => '16:9 (asli)',
    'crop_center' => '9:16 crop tengah',
    'crop_left' => '9:16 crop kiri',
    'crop_right' => '9:16 crop kanan',
    'blur' => '9:16 background blur',
    'letterbox' => '9:16 letterbox 3:4',
];

function clip_filter(string $layout): string
{
    // Output vertikal standar platform: 1080x1920
    return match ($layout) {
        'crop_center' => 'crop=trunc(ih*9/16/2)*2:ih:(iw-ow)/2:0,scale=1080:1920:flags=lanczos',
        // Video 3:4 di tengah layar hitam (bar 228 px atas & bawah)
        'letterbox' => 'scale=1080:1464:force_original_aspect_ratio=increase:flags=lanczos,crop=1080:1464,pad=1080:1920:0:228:black',
        'crop_left' => 'crop=trunc(ih*9/16/2)*2:ih:iw*0.06:0,scale=1080:1920:flags=lanczos',
        'crop_right' => 'crop=trunc(ih*9/16/2)*2:ih:iw*0.94-ow:0,scale=1080:1920:flags=lanczos',
        'blur' => 'split[a][b];[a]scale=1080:1920:force_original_aspect_ratio=increase,crop=1080:1920,'
            . 'boxblur=25:3,eq=brightness=-0.08[bg];[b]scale=1080:-2:flags=lanczos[fg];[bg][fg]overlay=(W-w)/2:(H-h)/2',
        default => '',
    };
}

/** Ambil URL stream video + audio kualitas tertinggi (DASH https supaya bisa langsung seek). */
function clip_streams(string $url, string $cancelFlag): array
{
    $raw = '';
    [$code, $tail] = run(ytdlp_cmd() . ' -j --no-playlist --no-warnings'
        . ' -f ' . sh_arg('bv*[protocol=https]+ba[protocol=https]/b[protocol=https]/bv*+ba/b')
        . ' -S ' . sh_arg('hdr:SDR,res,fps,vbr') . ' --socket-timeout 20 -- ' . sh_arg($url),
        function ($line) use (&$raw) {
            if ($line !== '' && $line[0] === '{') {
                $raw = $line;
            }
        }, $cancelFlag, 90);
    $info = json_decode($raw, true);
    if ($code !== 0 || !is_array($info)) {
        throw new RuntimeException(error_from($tail));
    }
    $video = $audio = null;
    foreach ($info['requested_formats'] ?? [$info] as $f) {
        if (($f['vcodec'] ?? 'none') !== 'none' && !$video) {
            $video = $f;
        }
        if (($f['acodec'] ?? 'none') !== 'none' && !$audio) {
            $audio = $f;
        }
    }
    if (!$video) {
        throw new RuntimeException('Stream video tidak ditemukan.');
    }
    return [$video, $audio];
}

function clip_inputs(array $video, ?array $audio, float $start): array
{
    $inputs = '';
    $index = [];
    $n = 0;
    foreach (array_unique(array_filter([$video, $audio]), SORT_REGULAR) as $f) {
        $headers = '';
        foreach ($f['http_headers'] ?? [] as $k => $v) {
            $headers .= "$k: $v\r\n";
        }
        $local = !preg_match('#^https?://#i', $f['url']); // file lokal: /... (Mac/Linux) atau C:/... (Windows)
        // Potongan sumber lokal: posisi dihitung dari awal potongan
        $inputs .= ' -ss ' . number_format(max(0, $start - (float) ($f['shift'] ?? 0)), 3, '.', '')
            . ($headers && !$local ? ' -headers ' . sh_arg($headers) : '')
            . ($local ? '' : ' -reconnect 1 -reconnect_streamed 1') . ' -i ' . sh_arg($f['url']);
        $index[$f['format_id']] = $n++;
    }
    return [$inputs, $index[$video['format_id']], $audio ? $index[$audio['format_id']] : null];
}

/**
 * Siapkan file ASS untuk clip: subtitle animasi (Whisper) dan/atau teks hook.
 * Mengembalikan [path_ass|null, catatan].
 */
function clip_subtitles(string $id, array $job, ?array $audio, float $start, float $dur, string $layout, string $cancelFlag): array
{
    $wantSubs = !empty($job['subtitles']);
    $hook = trim((string) ($job['hook_text'] ?? ''));
    if (!$wantSubs && $hook === '') {
        return [null, ''];
    }
    $tmpDir = TMP_DIR . '/' . $id;
    $words = [];
    $note = '';
    if ($wantSubs && $audio) {
        $wav = "$tmpDir/audio.wav";
        // Stream audio kadang ditolak (403) atau macet: coba sampai 3 kali dengan URL baru
        for ($try = 1; $try <= 3; $try++) {
            update_job($id, ['status' => 'converting', 'progress' => 0,
                'stage' => $try === 1 ? 'Mengambil audio untuk subtitle…' : "Mengambil audio (percobaan $try/3)…"]);
            if ($try > 1) {
                sleep(2);
                try {
                    [, $fresh] = clip_streams($job['url'], $cancelFlag);
                    $audio = $fresh ?: $audio;
                } catch (Cancelled $e) {
                    throw $e;
                } catch (Throwable $e) {
                    continue;
                }
            }
            @unlink($wav);
            [$inputs] = clip_inputs($audio, null, $start);
            try {
                [$code] = run(sh_arg(FFMPEG) . ' -hide_banner -nostdin -y -loglevel error' . $inputs
                    . ' -t ' . number_format($dur, 3, '.', '') . ' -vn -ac 1 -ar 16000 -c:a pcm_s16le ' . sh_arg($wav),
                    fn() => null, $cancelFlag, 120);
            } catch (Cancelled $e) {
                throw $e;
            } catch (Throwable $e) {
                $code = 1; // waktu habis
            }
            clearstatcache();
            // Audio dianggap lengkap kalau durasinya mendekati durasi clip (16 kHz mono 16-bit = 32000 byte/detik)
            if ($code === 0 && is_file($wav) && filesize($wav) > $dur * 32000 * 0.9) {
                break;
            }
        }
        if (is_file($wav) && filesize($wav) > $dur * 32000 * 0.9) {
            update_job($id, ['stage' => 'Membuat subtitle dengan Whisper…']);
            try {
                $words = whisper_words($wav, (string) ($job['language'] ?? ''), $tmpDir, $cancelFlag);
                $note = count($words) . ' kata subtitle.';
                file_put_contents("$tmpDir/words_clip.json", json_encode($words));
            } catch (Cancelled $e) {
                throw $e;
            } catch (Throwable $e) {
                $note = 'Subtitle gagal dibuat (' . $e->getMessage() . '), clip dirender tanpa subtitle.';
            }
        } else {
            $note = 'Audio untuk subtitle gagal diambil, clip dirender tanpa subtitle.';
        }
    }
    if (!$words && $hook === '') {
        return [null, $note];
    }
    $path = "$tmpDir/sub.ass";
    file_put_contents($path, build_ass($words, $layout, $hook, $dur));
    return [$path, $note];
}

function wait_prepare_job(string $prepId, string $jobId, string $cancelFlag): void
{
    while ($prepId && ($prep = read_job($prepId)) && in_array($prep['status'], ['queued', 'downloading', 'converting'], true)) {
        if (file_exists($cancelFlag)) {
            throw new Cancelled();
        }
        update_job($jobId, ['stage' => 'Menunggu persiapan editor selesai…']);
        sleep(1);
    }
}

/**
 * Jalankan pelacak pembicara (tools/speaker_track.py) pada stream resolusi rendah.
 * Mengembalikan daftar segmen kamera, atau [] kalau gagal / tidak ada wajah.
 */
function speaker_segments(string $id, array $job, float $start, float $dur, string $cancelFlag): array
{
    $tmpDir = TMP_DIR . '/' . $id;
    update_job($id, ['status' => 'converting', 'stage' => 'Mendeteksi wajah & pembicara…', 'progress' => 0]);
    $raw = '';
    run(ytdlp_cmd() . ' -j --no-playlist --no-warnings'
        . ' -f ' . sh_arg('bv*[height<=720][protocol=https]/bv*[height<=720]/bv*')
        . ' -S ' . sh_arg('res,fps') . ' --socket-timeout 20 -- ' . sh_arg($job['url']),
        function ($line) use (&$raw) {
            if ($line !== '' && $line[0] === '{') {
                $raw = $line;
            }
        }, $cancelFlag, 90);
    $f = json_decode($raw, true);
    if (!is_array($f) || empty($f['url']) || empty($f['width']) || empty($f['height'])) {
        return [];
    }
    $w = TRACK_W;
    $h = (int) (round(TRACK_W * $f['height'] / $f['width'] / 2) * 2);
    [$inputs] = clip_inputs($f, null, $start);
    $words = is_file("$tmpDir/words_clip.json") ? ' --words ' . sh_arg("$tmpDir/words_clip.json") : '';
    $out = "$tmpDir/track.json";
    $cmd = sh_arg(FFMPEG) . ' -hide_banner -nostdin -loglevel error' . $inputs . ' -t ' . number_format($dur, 3, '.', '')
        . " -an -vf fps=10,scale=$w:$h -f rawvideo -pix_fmt bgr24 - | " . sh_arg(PYTHON) . ' '
        . sh_arg(APP_DIR . '/tools/speaker_track.py') . " --width $w --height $h --fps 10"
        . ' --model ' . sh_arg(FACE_MODEL) . $words . ' --out ' . sh_arg($out);
    run($cmd, fn() => null, $cancelFlag, 300);
    $data = json_decode((string) @file_get_contents($out), true);
    if (!is_array($data) || empty($data['segments']) || empty($data['faces'])) {
        return [];
    }
    return $data['segments'];
}

/** Hitung area crop 9:16 untuk satu segmen: wajah di tengah, tinggi wajah ±24% layar. */
function speaker_crop(array $seg, int $W, int $H, float $aspect = 9 / 16): array
{
    $minH = min($H, max($H * 0.5, 640)); // batasi zoom supaya gambar tidak pecah
    // Shot lebar (wajah < 10% tinggi layar, mis. 5 orang di sofa): crop setinggi layar. Zoom ke wajah sekecil itu
    // membuat gambar buram (diperbesar ±4x) & orang di sebelahnya terpotong setengah.
    $ch = $seg['fh'] > 0 && $seg['fh'] >= 0.1 ? $seg['fh'] * $H / 0.24 : $H;
    $ch = max($minH, min($H, $ch));
    $cw = $ch * $aspect;
    if ($cw > $W) {
        $cw = $W;
        $ch = min($H, $W / $aspect);
    }
    $cw = (int) (floor($cw / 2) * 2);
    $ch = (int) (floor($ch / 2) * 2);
    $x = (int) (floor(max(0, min($W - $cw, $seg['cx'] * $W - $cw / 2)) / 2) * 2);
    $y = (int) (floor(max(0, min($H - $ch, $seg['cy'] * $H - $ch * 0.36)) / 2) * 2);
    return [$cw, $ch, $x, $y];
}

/** Tinggi wajah sebagai bagian tinggi panel split: ideal, dan batas paling besar saat panel harus di-zoom. */
const SPLIT_FACE = 0.34;
const SPLIT_FACE_MAX = 0.6;
/** Posisi tengah wajah dari atas panel (sedikit di atas tengah, ruang kepala wajar). */
const SPLIT_FACE_Y = 0.42;

/**
 * Area crop untuk satu panel split screen (bawaan 1080x960, rasio 9:8). Wajah selalu di tengah panel secara horizontal
 * (kecuali mentok di tepi gambar). Kalau wajah tetangga ikut masuk, potongan diperkecil (zoom) tetapi tetap berpusat
 * di wajah. Panel tanpa wajah (fh = 0, kolom split manual) memakai jatah kolom lo..hi.
 */
function half_crop(array $p, int $W, int $H, float $aspect = 9 / 8): array
{
    $minH = min($H, max($H * 0.35, 400));
    $fh = (float) ($p['fh'] ?? 0);
    $ch = $fh > 0 ? $fh * $H / SPLIT_FACE : $H;
    $ch = max($minH, min($H, $ch));
    $cw = $ch * $aspect;
    if ($cw > $W) {
        $cw = $W;
        $ch = min($H, $W / $aspect);
    }
    $cx = (float) $p['cx'] * $W;
    if ($fh > 0 && !empty($p['nb'])) {
        // Setengah lebar maksimal supaya wajah tetangga (lebar wajah ±0,8 x tingginya) tidak masuk panel
        $half = INF;
        foreach ($p['nb'] as [$ncx, $nfh]) {
            $half = min($half, abs($cx - $ncx * $W) - 0.4 * $nfh * $H);
        }
        $cwMin = $fh * $H / SPLIT_FACE_MAX * $aspect;
        if ($cw / 2 > $half) {
            $cw = min($cw, max(2 * $half, $cwMin));
            $ch = $cw / $aspect;
        }
    } elseif ($fh <= 0) {
        // Kolom tanpa wajah: potongan tidak melewati jatah kolomnya
        [$lo, $hi] = [(float) ($p['lo'] ?? 0) * $W, (float) ($p['hi'] ?? 1) * $W];
        if ($cw > $hi - $lo) {
            $cw = $hi - $lo;
            $ch = $cw / $aspect;
        }
        $cx = min(max($cx, $lo + $cw / 2), $hi - $cw / 2);
    }
    $cw = (int) (floor($cw / 2) * 2);
    $ch = (int) (floor($ch / 2) * 2);
    $x = (int) (floor(max(0, min($W - $cw, $cx - $cw / 2)) / 2) * 2);
    $y = (int) (floor(max(0, min($H - $ch, $p['cy'] * $H - $ch * ($fh > 0 ? SPLIT_FACE_Y : 0.45))) / 2) * 2);
    return [$cw, $ch, $x, $y];
}

/** Tinggi bawaan area game di layout streaming game (70% layar); sisanya untuk webcam streamer. Bisa diatur lewat rasio split. */
const GAMING_TOP_H = 1344;

/**
 * Area crop layout streaming game: [game, webcam], masing-masing [w, h, x, y] dalam piksel sumber.
 * Game = crop tengah setinggi video (rasio 1080x1344). Webcam = area di sekitar wajah streamer
 * (rasio 1080x576, tinggi wajah ±35% panel) supaya sebisa mungkin tetap di dalam kotak webcam.
 */
function gaming_crops(array $cam, int $W, int $H, int $topH = GAMING_TOP_H): array
{
    $even = fn($v) => (int) (floor($v / 2) * 2);
    $ga = 1080 / $topH;
    $gh = $H;
    $gw = $gh * $ga;
    if ($gw > $W) {
        [$gw, $gh] = [$W, $W / $ga];
    }
    $game = [$even($gw), $even($gh), $even(($W - $gw) / 2), $even(($H - $gh) / 2)];
    $ca = 1080 / (1920 - $topH);
    $ch = max($cam['fh'] * $H / 0.35, $H * 0.12);
    $cw = $ch * $ca;
    if ($cw > $W) {
        [$cw, $ch] = [$W, $W / $ca];
    }
    if ($ch > $H) {
        [$cw, $ch] = [$H * $ca, $H];
    }
    $x = max(0, min($W - $cw, $cam['cx'] * $W - $cw / 2));
    $y = max(0, min($H - $ch, $cam['cy'] * $H - $ch * 0.45));
    return [$game, [$even($cw), $even($ch), $even($x), $even($y)]];
}

/**
 * Skala potongan ke panel w x h tanpa gepeng: diperbesar sampai menutupi panel dengan rasio asli, kelebihannya dipotong di tengah.
 * (Area crop sudah serasio panel; ini menghapus selisih kecil akibat pembulatan ukuran crop ke angka genap.)
 */
function fit_panel(int $w, int $h): string
{
    return "scale=$w:$h:force_original_aspect_ratio=increase:flags=lanczos,crop=$w:$h,setsar=1";
}

/** Filter layout streaming game: game di atas (topH px), webcam di bawah (sisanya), ditumpuk jadi 1080x1920. */
function gaming_filter(array $cam, int $W, int $H, int $topH = GAMING_TOP_H): string
{
    [[$gw, $gh, $gx, $gy], [$cw, $ch, $cx, $cy]] = gaming_crops($cam, $W, $H, $topH);
    $camH = 1920 - $topH;
    return "split[gmA][gmB];[gmA]crop=$gw:$gh:$gx:$gy," . fit_panel(1080, $topH) . '[gmT];'
        . "[gmB]crop=$cw:$ch:$cx:$cy," . fit_panel(1080, $camH) . '[gmW];[gmT][gmW]vstack=inputs=2';
}

/**
 * Filtergraph split screen: per potongan, shot 2 orang = atas/bawah (vstack), shot 3 orang (Auto split 3 layar) = 3 panel,
 * selain itu satu orang penuh.
 * Semua potongan digabung lagi → [cv].
 */
function split_graph(array $items, int $W, int $H, int $vi, float $dur, int $topH = 960): string
{
    $botH = 1920 - $topH;
    $n = count($items);
    $fmt = fn($t) => number_format(max(0, $t), 3, '.', '');
    $parts = ["[$vi:v]split=$n" . implode('', array_map(fn($i) => "[s$i]", range(0, $n - 1)))];
    foreach (array_values($items) as $i => $it) {
        $a = $i === 0 ? 0 : $it['start'];
        $b = $i === $n - 1 ? $dur + 1 : $it['end'];
        $cut = "[s$i]trim=start={$fmt($a)}:end={$fmt($b)},setpts=PTS-STARTPTS";
        if ($it['mode'] === 'split' && count($it['pp'] ?? []) >= 3) {
            // Auto split 3 layar: 3 panel sesuai rasio atas : tengah : bawah (bawaan 640 px), orang kiri → atas
            $hs = $it['hs'] ?? [640, 640, 640];
            $parts[] = "$cut,split=3[u$i][m$i][d$i]";
            foreach (['u', 'm', 'd'] as $k => $tag) {
                [$pw, $phh, $px, $py] = half_crop($it['pp'][$k], $W, $H, 1080 / $hs[$k]);
                $parts[] = "[$tag$i]crop=$pw:$phh:$px:$py," . fit_panel(1080, $hs[$k]) . "[t$tag$i]";
            }
            $parts[] = "[tu$i][tm$i][td$i]vstack=inputs=3[c$i]";
        } elseif ($it['mode'] === 'split') {
            [$aw, $ah, $ax, $ay] = half_crop($it['a'], $W, $H, 1080 / $topH);
            [$bw, $bh, $bx, $by] = half_crop($it['b'], $W, $H, 1080 / $botH);
            $parts[] = "$cut,split[u$i][d$i]";
            $parts[] = "[u$i]crop=$aw:$ah:$ax:$ay," . fit_panel(1080, $topH) . "[ta$i]";
            $parts[] = "[d$i]crop=$bw:$bh:$bx:$by," . fit_panel(1080, $botH) . "[tb$i]";
            $parts[] = "[ta$i][tb$i]vstack=inputs=2[c$i]";
        } elseif ($it['mode'] === 'blur') {
            $parts[] = "$cut,split[bg$i][fg$i]";
            $parts[] = "[bg$i]scale=1080:1920:force_original_aspect_ratio=increase,crop=1080:1920,boxblur=25:3,eq=brightness=-0.08[bb$i]";
            $parts[] = "[fg$i]scale=1080:-2:flags=lanczos[ff$i]";
            $parts[] = "[bb$i][ff$i]overlay=(W-w)/2:(H-h)/2,setsar=1[c$i]";
        } else {
            // single = ikuti pembicara (segmen), crop_center = crop tengah tanpa data wajah
            [$cw, $ch, $x, $y] = speaker_crop($it['mode'] === 'single' ? $it : ['cx' => 0.5, 'cy' => 0.5, 'fh' => 0], $W, $H);
            if ($it['mode'] !== 'single') {
                $y = (int) (floor(($H - $ch) / 4) * 2);
            }
            $parts[] = "$cut,crop=$cw:$ch:$x:$y," . fit_panel(1080, 1920) . "[c$i]";
        }
    }
    $parts[] = implode('', array_map(fn($i) => "[c$i]", range(0, $n - 1))) . "concat=n=$n:v=1:a=0[cv]";
    return implode(";\n", $parts);
}

/**
 * Panel media Split mix / Split 3: [[media, y atas, tinggi panel], …] dari atas ke bawah. Split mix = satu panel di bawah clip
 * (setinggi sisa layar), Split 3 = dua panel 640 px di luar panel clip. Panel tanpa media dilewati (tetap hitam dari masker).
 */
function mix_panels(?array $edit, int $topH): array
{
    $ratio = $edit['frame']['ratio'] ?? '';
    if ($ratio === 'mix') {
        return [[$edit['frame']['mix'] ?? null, $topH, 1920 - $topH]];
    }
    if ($ratio !== 'mix3') {
        return [];
    }
    $m3 = $edit['frame']['mix3'] ?? [];
    $clip = MIX3_POS[$m3['pos'] ?? 'mid'] ?? 1;
    $rows = array_values(array_diff([0, 1, 2], [$clip]));
    return array_map(fn($j) => [$m3['panels'][$j] ?? null, $rows[$j] * MIX3_H, MIX3_H], [0, 1]);
}

/**
 * Split mix / Split 3: media user (foto diam / video diulang tanpa suara) ditumpuk di panelnya [$in] -> [$out], dengan ukuran
 * & posisi dari editor (s = skala dari "memenuhi panel", cx/cy = titik tengah), di atas latar hitam. Sama dengan mixRect() di editor.
 * Kosong kalau layout bukan Split mix / Split 3 atau belum ada media.
 */
function mix_graph(?array $edit, int $topH, string $in, string $out): string
{
    $parts = [];
    $cur = $in;
    $n = 0;
    foreach (mix_panels($edit, $topH) as [$m, $py, $ph]) {
        $path = OVERLAY_DIR . '/' . ($m['file'] ?? '');
        if (!$m || !is_file($path)) {
            continue;
        }
        $info = json_decode((string) sh_out(sh_arg(FFPROBE) . ' -v error -select_streams v:0 -show_entries stream=width,height -of json '
            . sh_arg($path)), true);
        $iw = (int) ($info['streams'][0]['width'] ?? 0);
        $ih = (int) ($info['streams'][0]['height'] ?? 0);
        if (!$iw || !$ih) {
            continue;
        }
        $k = max(1080 / $iw, $ph / $ih) * (float) ($m['s'] ?? 1);
        $w = (int) min(8640, max(2, round($iw * $k / 2) * 2));
        $h = (int) min(8640, max(2, round($ih * $k / 2) * 2));
        $x = (int) round(1080 * (float) ($m['cx'] ?? 0.5) - $w / 2);
        $y = (int) round($ph * (float) ($m['cy'] ?? 0.5) - $h / 2);
        $src = "movie=" . ff_path($path) . (($m['kind'] ?? '') === 'video' ? ':loop=0,setpts=N/FRAME_RATE/TB' : '');
        $parts[] = "$src,scale=$w:$h:flags=lanczos,setsar=1,format=yuva420p[mxs$n]";
        $parts[] = "color=c=black:s=1080x$ph:r=60,format=yuva420p[mxb$n]";
        $parts[] = "[mxb$n][mxs$n]overlay=$x:$y:eof_action=repeat:format=auto[mxm$n]";
        $parts[] = "[$cur][mxm$n]overlay=0:$py:eof_action=repeat:format=auto[mxo$n]";
        $cur = "mxo$n";
        $n++;
    }
    if (!$parts) {
        return '';
    }
    $parts[count($parts) - 1] = preg_replace('/\[mxo\d+\]$/', "[$out]", $parts[count($parts) - 1]);
    return implode(";\n", $parts);
}

/** Filtergraph: potong per segmen, crop ke pembicara, skala 1080x1920, lalu gabungkan lagi → [cv]. */
const CAM_PAN = 0.9;        // durasi kamera bergeser halus untuk perpindahan kecil (detik)
const CAM_DEADZONE = 0.02;  // pergeseran lebih kecil dari 2% lebar/tinggi video diabaikan (tidak bergetar)
const CAM_HOLD = 1.0;       // pembicara yang tampil kurang dari ini tidak membuat kamera berpindah
// Perpindahan lebih jauh dari 18% lebar/tinggi video (mis. dari pembicara kiri ke kanan di shot lebar) dibuat
// cut langsung seperti ganti kamera — geseran kilat sejauh itu terlihat seperti glitch.
const CAM_JUMP = 0.18;
// Batas pergantian pembicara dari deteksi wajah (sampel 10 fps) bisa meleset ±0,5 dtk dari cut kamera di video sumber.
// Batas yang sedekat ini ke sebuah cut ditarik tepat ke cut itu, supaya crop pindah di frame yang sama dengan pergantian
// kamera sumber (tanpa itu, sepersekian detik shot baru tampil dengan crop shot lama = terlihat glitch).
const CAM_SNAP = 0.6;

/**
 * Cut kamera presisi frame dari video yang benar-benar dirender. Waktu cut dari editor berasal dari proxy (di-encode ulang), bisa meleset
 * ±1 frame dari video sumber → sepersekian detik shot baru tampil dengan crop shot lama (atau sebaliknya) = kedip / glitch.
 * Potongan sumber dibuka persis seperti saat render (seek yang sama), pergantian shot dideteksi, lalu tiap cut editor ditempel ke frame
 * pergantian terdekat (±0,3 dtk). Cut tegas di sumber yang belum tercatat ikut ditambahkan. Waktu dikurangi 4 md supaya frame pertama
 * shot baru pasti masuk ke run berikutnya (trim memakai pts ≥ start). Gagal = cut editor apa adanya.
 */
function exact_cuts(array $video, float $start, float $dur, array $cuts, string $cancelFlag): array
{
    [$in] = clip_inputs($video, null, $start);
    $lines = [];   // semua baris (run() hanya menyimpan 30 baris terakhir)
    [$code] = run(sh_arg(FFMPEG) . ' -hide_banner -nostdin -loglevel info' . $in . ' -t ' . number_format($dur + 0.5, 3, '.', '')
        . " -an -vf \"scale=192:-2,select='gt(scene,0.1)',metadata=print\" -f null -", function (string $l) use (&$lines) {
            if (str_contains($l, 'pts_time') || str_contains($l, 'scene_score')) {
                $lines[] = $l;
            }
        }, $cancelFlag, 600);
    if ($code !== 0) {
        return $cuts;
    }
    $real = [];
    $t = null;
    foreach ($lines as $l) {
        if (preg_match('/pts_time:([\d.]+)/', $l, $m)) {
            $t = (float) $m[1];
        } elseif ($t !== null && preg_match('/lavfi\.scene_score=([\d.]+)/', $l, $m)) {
            $real[] = [$t, (float) $m[1]];
            $t = null;
        }
    }
    if (!$real) {
        return $cuts;
    }
    $out = [];
    $taken = [];
    foreach ($cuts as $c) {
        $best = null;
        foreach ($real as $ri => [$rt, $sc]) {
            if (!isset($taken[$ri]) && abs($rt - $c) <= 0.3 && $sc >= 0.15 && ($best === null || $sc > $best[1])) {
                $best = [$rt, $sc, $ri];
            }
        }
        if ($best) {
            $taken[$best[2]] = true;   // satu pergantian shot hanya untuk satu cut
        }
        $out[] = $best ? round($best[0] - 0.004, 4) : (float) $c;
    }
    foreach ($real as [$rt, $sc]) {
        $near = false;
        foreach ($out as $c) {
            if (abs($c - $rt) <= 0.3) {
                $near = true;
                break;
            }
        }
        if (!$near && $sc >= 0.35) {
            $out[] = round($rt - 0.004, 4);
        }
    }
    // Cut yang berdempetan (< 0,12 dtk, mis. cut ganda di data editor) dibuang: run sependek itu = satu frame dengan crop lain (kedip).
    // Yang tertempel ke frame pergantian asli (punya pasangan di $real) yang dipertahankan.
    $isReal = fn($c) => (bool) array_filter($real, fn($r) => abs($r[0] - 0.004 - $c) < 0.0006);
    sort($out);
    $clean = [];
    foreach ($out as $c) {
        $last = end($clean);
        if ($last !== false && $c - $last < 0.12) {
            if ($isReal($c) && !$isReal($last)) {
                $clean[count($clean) - 1] = $c;
            }
            continue;
        }
        $clean[] = $c;
    }
    return $clean;
}

/** Tarik batas segmen pembicara ke cut kamera sumber terdekat (≤ CAM_SNAP detik). Sama dengan snapSegs() di editor. */
function snap_segments(array $segs, ?array $cuts): array
{
    // Segmen (hampir) nol-durasi dibuang: menghalangi penempelan ke cut & menghasilkan run kosong / sependek satu frame (kedip)
    $segs = array_values(array_filter($segs, fn($s) => $s['end'] - $s['start'] >= 0.04));
    if (!$cuts) {
        return $segs;
    }
    for ($i = 1; $i < count($segs); $i++) {
        $st = $segs[$i]['start'];
        $best = null;
        foreach ($cuts as $c) {
            if (abs($c - $st) <= CAM_SNAP && $c > $segs[$i - 1]['start'] + 0.05 && $c < $segs[$i]['end'] - 0.05
                && ($best === null || abs($c - $st) < abs($best - $st))) {
                $best = (float) $c;
            }
        }
        if ($best !== null) {
            $segs[$i]['start'] = $best;
            $segs[$i - 1]['end'] = $best;
        }
    }
    return $segs;
}

/** Posisi crop (x, y) untuk wajah di segmen dengan ukuran crop tetap cw x ch (sama dengan speaker_crop). */
function speaker_xy(array $seg, int $cw, int $ch, int $W, int $H): array
{
    $x = max(0, min($W - $cw, $seg['cx'] * $W - $cw / 2));
    $y = $seg['fh'] > 0 ? max(0, min($H - $ch, $seg['cy'] * $H - $ch * 0.36)) : ($H - $ch) / 2;
    return [round($x, 1), round($y, 1)];
}

/**
 * Gerak kamera "ikuti pembicara": segmen dikelompokkan jadi run per shot kamera sumber.
 * Di dalam satu run ukuran crop tetap (zoom terbesar yang memuat semua wajah) dan kamera bergeser halus (ease-in-out)
 * ke pembicara berikutnya; di antara run (video sumber memang pindah kamera / cut) kamera langsung pindah.
 * $cuts = waktu cut di video sumber (relatif); null = tidak diketahui, dipakai perbedaan ukuran wajah sebagai tanda cut.
 * Mengembalikan [['start','end','cw','ch','keys' => [[t, x, y], ...]], ...]. Sama dengan cameraRuns() di editor.
 */
function camera_runs(array $segs, ?array $cuts, int $W, int $H, float $aspect): array
{
    $segs = snap_segments($segs, $cuts);
    $runs = [];
    $prev = null;
    foreach (array_values($segs) as $i => $seg) {
        $crop = speaker_crop($seg, $W, $H, $aspect);
        $hard = $i === 0;
        if (!$hard) {
            if ($cuts !== null) {
                foreach ($cuts as $c) {
                    if (abs($c - $seg['start']) < 0.15) {
                        $hard = true;
                        break;
                    }
                }
            } else {
                // Orang yang sama (wajah mendekat / menjauh saat berjalan) bukan cut: tetap satu run, tidak lompat zoom
                $tr = (int) ($seg['tr'] ?? -1);
                $hard = !($tr >= 0 && $tr === (int) ($prevSeg['tr'] ?? -2)) && abs($crop[1] - $prev[1]) / max(1, $prev[1]) > 0.25;
            }
        }
        if ($hard) {
            $runs[] = ['start' => $seg['start'], 'end' => $seg['end'], 'segs' => [$seg], 'ch' => $crop[1]];
        } else {
            $r = &$runs[count($runs) - 1];
            $r['segs'][] = $seg;
            $r['end'] = $seg['end'];
            $r['ch'] = max($r['ch'], $crop[1]);
            unset($r);
        }
        $prev = $crop;
        $prevSeg = $seg;
    }
    foreach ($runs as &$r) {
        $ch = $r['ch'];
        $cw = $ch * $aspect;
        if ($cw > $W) {
            $cw = $W;
            $ch = min($H, $W / $aspect);
        }
        $r['cw'] = (int) (floor($cw / 2) * 2);
        $r['ch'] = (int) (floor($ch / 2) * 2);
        // Key: [t, x, y, lompat, ikut]. "ikut" = orang yang sama bergeser (tr sama dengan segmen sebelumnya): kamera
        // mengikutinya, jadi tidak dibuang walau singkat & tidak pernah dilompatkan.
        $keys = [];
        $prevTr = null;
        foreach ($r['segs'] as $k => $seg) {
            [$x, $y] = speaker_xy($seg, $r['cw'], $r['ch'], $W, $H);
            $tr = (int) ($seg['tr'] ?? -1);
            $follow = $k > 0 && $tr >= 0 && $tr === $prevTr;
            $prevTr = $tr;
            $last = end($keys);
            if ($k > 0 && abs($x - $last[1]) < $W * CAM_DEADZONE && abs($y - $last[2]) < $H * CAM_DEADZONE) {
                continue; // pembicara hampir di posisi yang sama: kamera diam
            }
            $keys[] = [$k === 0 ? $r['start'] : $seg['start'], $x, $y, false, $follow];
        }
        // Selaan singkat (< CAM_HOLD detik) tidak menggerakkan kamera bolak-balik — kecuali kamera sedang mengikuti gerakan
        $keys = array_values(array_filter($keys, fn($kv, $k) => $k === 0 || $kv[4] || (($keys[$k + 1][0] ?? $r['end']) - $kv[0]) >= CAM_HOLD,
            ARRAY_FILTER_USE_BOTH));
        // Awal shot yang singkat (deteksi wajah belum stabil) juga tidak dipakai: shot langsung dibuka di posisi berikutnya
        while (count($keys) > 1 && !$keys[1][4] && $keys[1][0] - $keys[0][0] < CAM_HOLD) {
            [$keys[0][1], $keys[0][2]] = [$keys[1][1], $keys[1][2]];
            array_splice($keys, 1, 1);
        }
        // Rangkaian "ikut" (orang yang sama bergerak): posisi dihaluskan (getaran deteksi wajah tidak ikut) dan kamera
        // bergeser linear menyambung dari key ke key. Dulu tiap potongan ±0,3 dtk memakai ease-in-out sendiri → kamera
        // maju-berhenti-maju (patah-patah) saat mengikuti orang berjalan / kamera handheld.
        $orig = $keys;
        foreach ($keys as $k => $kv) {
            if ($k > 0 && $kv[4] && !empty($orig[$k + 1][4])) {
                foreach ([1, 2] as $ax) {
                    $keys[$k][$ax] = round(($orig[$k - 1][$ax] + 2 * $kv[$ax] + $orig[$k + 1][$ax]) / 4, 1);
                }
            }
        }
        // Jenis perpindahan dari posisi kamera sebelumnya; geser "ikut" berlangsung sepanjang segmennya (maks. CAM_PAN)
        foreach ($keys as $k => $kv) {
            $keys[$k][3] = $k > 0 && !$kv[4] && (abs($kv[1] - $keys[$k - 1][1]) > $W * CAM_JUMP || abs($kv[2] - $keys[$k - 1][2]) > $H * CAM_JUMP);
            $keys[$k][5] = $kv[4] ? max(0.25, min(CAM_PAN, ($keys[$k + 1][0] ?? $r['end']) - $kv[0])) : CAM_PAN;
            $keys[$k][6] = $kv[4] && (!empty($keys[$k - 1][4]) || !empty($keys[$k + 1][4])); // geser linear
        }
        $r['keys'] = $keys;
        unset($r['segs']);
    }
    unset($r);
    return $runs;
}

/**
 * Ekspresi ffmpeg posisi kamera (x atau y) di dalam satu run; t lokal = 0 di awal potongan run.
 * Perpindahan jauh = cut langsung; perpindahan kecil = geser halus (smootherstep, mulai & berhenti sangat lembut).
 */
function camera_expr(array $keys, int $axis, float $t0): string
{
    $e = (string) $keys[0][$axis];
    for ($k = 1; $k < count($keys); $k++) {
        $d = $keys[$k][$axis] - $keys[$k - 1][$axis];
        if (abs($d) < 0.5) {
            continue;
        }
        $tk = $keys[$k][0] - $t0;
        if (!empty($keys[$k][3])) {
            $e .= sprintf('+%.1f*gte(t,%.3f)', $d, $tk);
            continue;
        }
        $p = sprintf('clip((t-%.3f)/%.3f,0,1)', $tk, $keys[$k][5] ?? CAM_PAN);
        if (!empty($keys[$k][6])) {
            $e .= sprintf('+%.1f*%s', $d, $p); // rangkaian ikut: kecepatan menyambung, kamera tidak berhenti di tiap key
            continue;
        }
        $e .= sprintf('+%.1f*pow(%2$s,3)*(%2$s*(6*%2$s-15)+10)', $d, $p);
    }
    return $e;
}

/** Posisi kamera (x atau y, px) pada waktu t dari key run — sama persis dengan camera_expr(). */
function camera_pos(array $keys, int $axis, float $t): float
{
    $v = (float) $keys[0][$axis];
    for ($k = 1; $k < count($keys); $k++) {
        $d = $keys[$k][$axis] - $keys[$k - 1][$axis];
        if (abs($d) < 0.5) {
            continue;
        }
        if (!empty($keys[$k][3])) {
            $v += $t >= $keys[$k][0] ? $d : 0;
            continue;
        }
        $p = max(0, min(1, ($t - $keys[$k][0]) / ($keys[$k][5] ?? CAM_PAN)));
        $v += $d * (!empty($keys[$k][6]) ? $p : $p * $p * $p * ($p * (6 * $p - 15) + 10));
    }
    return $v;
}

/**
 * Gabungkan kamera otomatis ($auto = run dari camera_runs, kosong = crop tengah diam) dengan keyframe posisi manual dari editor
 * ($pan = edit_pan_relative). Sebelum keyframe pertama & setelah keyframe "auto": kamera otomatis. Keyframe hold = langsung
 * pindah (seperti cut), ease = bergeser halus dari keyframe sebelumnya sepanjang jarak antar keyframe (zoom sama; zoom beda = hold).
 * Ukuran crop = crop tengah setinggi video dibagi zoom. Sama dengan panAt() di editor.
 */
function pan_runs(array $auto, array $pan, int $W, int $H, float $aspect, float $dur): array
{
    $bch = $H;
    $bcw = $H * $aspect;
    if ($bcw > $W) {
        $bcw = $W;
        $bch = min($H, $W / $aspect);
    }
    if (!$auto) {
        $cw = (int) (floor($bcw / 2) * 2);
        $ch = (int) (floor($bch / 2) * 2);
        $auto = [['start' => 0, 'end' => $dur + 1, 'cw' => $cw, 'ch' => $ch, 'keys' => [[0, round(($W - $cw) / 2, 1), round(($H - $ch) / 2, 1), false, false, CAM_PAN]]]];
    }
    $n = count($auto);
    $endT = $dur + 1;
    // Rentang waktu: [awal, akhir, keyframe | null = otomatis]
    $iv = [];
    $prevT = 0.0;
    $prevK = null;
    foreach ($pan as $k) {
        if ($k['t'] > $prevT + 0.001) {
            $iv[] = [$prevT, (float) $k['t'], $prevK];
        }
        $prevT = (float) $k['t'];
        $prevK = $k['m'] === 'auto' ? null : $k;
    }
    $iv[] = [$prevT, $endT, $prevK];
    $runs = [];
    $last = null;   // keyframe manual run terakhir
    foreach ($iv as [$a, $b, $k]) {
        if ($k === null) {
            foreach ($auto as $i => $r) {
                $ra = $i === 0 ? 0 : (float) $r['start'];
                $rb = $i === $n - 1 ? $endT : (float) $r['end'];
                $s = max($a, $ra);
                $e = min($b, $rb);
                if ($e - $s < 0.001) {
                    continue;
                }
                $keys = [[$s, round(camera_pos($r['keys'], 1, $s), 1), round(camera_pos($r['keys'], 2, $s), 1), false, false, CAM_PAN]];
                foreach ($r['keys'] as $kv) {
                    if ($kv[0] > $s && $kv[0] < $e) {
                        $keys[] = $kv;
                    }
                }
                $runs[] = ['start' => $s, 'end' => $e, 'cw' => $r['cw'], 'ch' => $r['ch'], 'keys' => $keys];
            }
            $last = null;
            continue;
        }
        $cw = (int) (floor($bcw / $k['z'] / 2) * 2);
        $ch = (int) (floor($bch / $k['z'] / 2) * 2);
        $x = round(max(0, min($W - $cw, $k['x'] * $W - $cw / 2)), 1);
        $y = round(max(0, min($H - $ch, $k['y'] * $H - $ch / 2)), 1);
        $prev = $runs ? $runs[count($runs) - 1] : null;
        $same = $last !== null && $prev && $prev['cw'] === $cw && $prev['ch'] === $ch;
        if ($same && $k['m'] === 'ease') {
            // Geser halus dari keyframe sebelumnya ke keyframe ini selama jarak keduanya
            $runs[count($runs) - 1]['keys'][] = [(float) $last['t'], $x, $y, false, false, max(0.05, $a - $last['t'])];
            $runs[count($runs) - 1]['end'] = $b;
        } elseif ($same) {
            $runs[count($runs) - 1]['keys'][] = [$a, $x, $y, true, false, CAM_PAN];   // hold: langsung pindah
            $runs[count($runs) - 1]['end'] = $b;
        } else {
            $runs[] = ['start' => $a, 'end' => $b, 'cw' => $cw, 'ch' => $ch, 'keys' => [[$a, $x, $y, false, false, CAM_PAN]]];
        }
        $last = $k;
    }
    return $runs;
}

function speaker_graph(array $segs, int $W, int $H, int $vi, float $dur, float $aspect = 9 / 16, int $outH = 1920, ?array $cuts = null, ?int $outY = null, array $pan = []): string
{
    $runs = $segs ? camera_runs($segs, $cuts, $W, $H, $aspect) : [];
    if ($pan) {
        $runs = pan_runs($runs, $pan, $W, $H, $aspect, $dur);
    }
    $n = count($runs);
    $fmt = fn($t) => number_format(max(0, $t), 4, '.', '');   // 4 desimal: batas run tepat di frame pergantian shot
    $parts = ["[$vi:v]split=$n" . implode('', array_map(fn($i) => "[s$i]", range(0, $n - 1)))];
    foreach ($runs as $i => $r) {
        $a = $i === 0 ? 0 : $r['start'];
        $b = $i === $n - 1 ? $dur + 1 : $r['end'];
        $x = camera_expr($r['keys'], 1, $a);
        $y = camera_expr($r['keys'], 2, $a);
        $parts[] = "[s$i]trim=start={$fmt($a)}:end={$fmt($b)},setpts=PTS-STARTPTS,crop={$r['cw']}:{$r['ch']}:x='$x':y='$y',"
            . "scale=1080:$outH:flags=lanczos,setsar=1[c$i]";
    }
    $cat = implode('', array_map(fn($i) => "[c$i]", range(0, $n - 1))) . "concat=n=$n:v=1:a=0";
    // Layout bingkai: area video di tengah layar hitam (Split mix: di panel atas, $outY = 0)
    $parts[] = $outH < 1920 ? "$cat,pad=1080:1920:0:" . ($outY ?? (int) ((1920 - $outH) / 2)) . ':black[cv]' : "{$cat}[cv]";
    return implode(";\n", $parts);
}

/**
 * Sambung footage (gambar / video) sebelum & sesudah clip hasil render, menimpa $output.
 * Footage dipaskan ke ukuran clip (utuh di tengah, sisa layar diisi versi blur-nya); gambar & video tanpa suara diberi audio hening.
 * Transisi (xfade) berpusat di sambungan: kedua sisi diperpanjang setengah durasi transisi dengan frame diam,
 * jadi total durasi tetap sama dengan jumlah durasi semua potongan (sama seperti timeline editor).
 */
/** geq lapisan cahaya transisi Light leak (durasi $d): gumpalan leak_warm bergerak, terang memuncak di tengah (sin). */
function leak_geq(float $d): string
{
    $P = "min(1,T/$d)";
    $env = "sin(PI*$P)";
    $ch = [];
    foreach ([5 => 'r', 6 => 'g', 7 => 'b'] as $ci => $name) {
        $terms = [];
        foreach (EFFECT_PRESETS['leak_warm']['blobs'] as $bl) {
            $c = round($bl[$ci] / 255, 3);
            $x = "({$bl[0]}+(" . ($bl[2] - $bl[0]) . ")*$P)";
            $y = "({$bl[1]}+(" . ($bl[3] - $bl[1]) . ")*$P)";
            $terms[] = "$c*exp(-((X/W-$x)*(X/W-$x)+(Y/H-$y)*(Y/H-$y)*(H/W)*(H/W))/({$bl[4]}*{$bl[4]}))";
        }
        $ch[] = "$name='clip(255*1.15*$env*(" . implode('+', $terms) . "),0,255)'";
    }
    return 'geq=' . implode(':', $ch);
}

/**
 * Filter layout footage tambahan (sama dengan paintFoot() di editor.php). Rantai filter dari satu input, keluaran W×H tanpa label.
 * lay: ratio fit (utuh, rasio asli) | full | 1:1 | 4:5 | 3:4 | 4:3 | 16:9, bg blur | solid, radius (px desain 1080), fx / fy posisi potongan.
 * Tanpa lay = utuh + background blur (perilaku lama).
 */
function footage_fit(int $n, array $lay, int $mw, int $mh, int $W, int $H): string
{
    $ratio = (string) ($lay['ratio'] ?? 'fit');
    $bg = ($lay['bg'] ?? '') === 'solid' ? 'solid' : 'blur';
    $r = (int) round(max(0, min(120, (int) ($lay['radius'] ?? 0))) * $W / 1080);
    $fx = number_format(max(0, min(1, (float) ($lay['fx'] ?? 0.5))), 3, '.', '');
    $fy = number_format(max(0, min(1, (float) ($lay['fy'] ?? 0.5))), 3, '.', '');
    $even = fn(float $v) => max(2, (int) round($v / 2) * 2);
    if ($ratio === 'full') {
        [$bw, $bh] = [$W, $H];
    } elseif ($ratio !== 'fit' && defined('FRAME_RATIOS') && isset(FRAME_RATIOS[$ratio])) {
        $a = FRAME_RATIOS[$ratio];
        [$bw, $bh] = $W / $a <= $H ? [$W, $even($W / $a)] : [$even($H * $a), $H];
    } elseif ($mw > 0 && $mh > 0) {
        $sc = min($W / $mw, $H / $mh);
        [$bw, $bh] = [min($W, $even($mw * $sc)), min($H, $even($mh * $sc))];
    } else {
        // Ukuran media tidak terbaca: cara lama (utuh di tengah)
        return "split[fa$n][fb$n];[fa$n]scale=$W:$H:force_original_aspect_ratio=increase,crop=$W:$H,"
            . ($bg === 'blur' ? 'boxblur=40:2' : 'drawbox=c=black:t=fill') . "[bg$n];"
            . "[fb$n]scale=$W:$H:force_original_aspect_ratio=decrease[fg$n];[bg$n][fg$n]overlay=(W-w)/2:(H-h)/2";
    }
    $x = (int) (($W - $bw) / 2);
    $y = (int) (($H - $bh) / 2);
    $fg = "scale=$bw:$bh:force_original_aspect_ratio=increase,crop=$bw:$bh:(iw-ow)*$fx:(ih-oh)*$fy,setsar=1";
    if ($bw >= $W && $bh >= $H && $r === 0) {
        return $fg; // memenuhi layar, background tidak terlihat
    }
    $back = "scale=$W:$H:force_original_aspect_ratio=increase,crop=$W:$H," . ($bg === 'blur' ? 'boxblur=40:2' : 'drawbox=c=black:t=fill');
    if ($r === 0) {
        return "split[fa$n][fb$n];[fa$n]{$back}[bg$n];[fb$n]{$fg}[fg$n];[bg$n][fg$n]overlay=$x:$y";
    }
    // Sudut membulat: masker hitam di luar kotak bersudut (solid), atau background blur dipotong masker yang sama (blur)
    $mask = footage_mask($W, $H, $x, $y, $bw, $bh, min($r, intdiv(min($bw, $bh), 2)));
    if ($mask === null) {
        return "split[fa$n][fb$n];[fa$n]{$back}[bg$n];[fb$n]{$fg}[fg$n];[bg$n][fg$n]overlay=$x:$y";
    }
    return $bg === 'blur'
        ? "split=3[fa$n][fb$n][fc$n];[fa$n]{$back}[bg$n];[fb$n]{$fg}[fg$n];[bg$n][fg$n]overlay={$x}:{$y}[fo$n];"
            . "[fc$n]{$back},format=rgba[fbb$n];movie=" . ff_path($mask) . ",format=rgba,alphaextract[fma$n];[fbb$n][fma$n]alphamerge[fbm$n];"
            . "[fo$n][fbm$n]overlay=0:0:format=auto"
        : "split[fa$n][fb$n];[fa$n]{$back}[bg$n];[fb$n]{$fg}[fg$n];[bg$n][fg$n]overlay={$x}:{$y}[fo$n];"
            . "movie=" . ff_path($mask) . ",format=rgba[fmk$n];[fo$n][fmk$n]overlay=0:0:format=auto";
}

/** Masker PNG W×H: hitam di luar kotak bersudut membulat, transparan di dalamnya (dibuat sekali per ukuran). */
function footage_mask(int $W, int $H, int $x, int $y, int $w, int $h, int $r): ?string
{
    $dir = TMP_DIR . '/masks';
    if (!is_dir($dir)) {
        @mkdir($dir, 0777, true);
    }
    $file = "$dir/foot_{$W}x{$H}_{$x}_{$y}_{$w}_{$h}_{$r}.png";
    if (!is_file($file)) {
        [$x1, $y1] = [$x + $w - 1, $y + $h - 1];
        $d = "hypot(max(0,max($x+$r-X,X-($x1-$r))),max(0,max($y+$r-Y,Y-($y1-$r))))";
        $a = "if(between(X,$x,$x1)*between(Y,$y,$y1),clip(($d-$r+0.5)*255,0,255),255)";
        sh_out(sh_arg(FFMPEG) . " -hide_banner -loglevel error -y -f lavfi -i color=c=black:s={$W}x{$H}:d=1 -frames:v 1 -vf "
            . sh_arg("format=rgba,geq=r=0:g=0:b=0:a='$a'") . ' ' . sh_arg($file));
        @chmod($file, 0666);
    }
    return is_file($file) ? $file : null;
}

function footage_concat(string $id, string $output, array $seq, array $encoders, string $cancelFlag, array $trans = [], array $tracks = [], ?array $opening = null, string $voiceDir = ''): void
{
    $hideVideo = !empty($tracks['video']['hide']);
    $mute = !empty($tracks['video']['mute']);
    update_job($id, ['status' => 'converting', 'stage' => 'Menyambung footage tambahan…', 'progress' => 0]);
    $main = probe($output);
    $W = $main['width'] ?: 1080;
    $H = $main['height'] ?: 1920;
    $fps = $main['fps'] ?: 30;
    $inputs = '';
    $lens = $fits = $hasAudio = [];
    foreach ($seq as $n => $it) {
        // Potongan clip (dipecah di titik footage sisipan): bagian [awal, akhir] dari clip hasil render
        $part = is_array($it) && isset($it['main']) ? $it['main'] : null;
        $isMain = $it === 'main' || $part !== null;
        $file = $isMain ? $output : OVERLAY_DIR . '/' . $it['file'];
        $isImg = !$isMain && $it['kind'] === 'image';
        $info = $isImg ? null : ($isMain ? $main : probe($file));
        $d = round($part ? min((float) $main['duration'] - $part[0], $part[1] - $part[0]) : ($isMain ? (float) $main['duration'] : min((float) $it['dur'], $isImg ? 60 : ((float) $info['duration'] ?: $it['dur']))), 3);
        $inputs .= ($isImg ? " -loop 1 -framerate $fps" : '') . ($part ? sprintf(' -ss %.3f', $part[0]) : '') . " -t $d -i " . sh_arg($file);
        if ($isMain) {
            $fits[$n] = "scale=$W:$H";
        } else {
            [$mw, $mh] = $isImg ? (@getimagesize($file) ?: [0, 0]) : [(int) ($info['width'] ?? 0), (int) ($info['height'] ?? 0)];
            $fits[$n] = footage_fit($n, (array) ($it['lay'] ?? []), (int) $mw, (int) $mh, $W, $H) . ($hideVideo ? ',drawbox=c=black:t=fill' : '');
        }
        $lens[$n] = $d;
        $hasAudio[$n] = !$isImg && !$mute && !empty($info['acodec']);
    }
    // Input tambahan dipasang setelah semua potongan: suara AI footage intro, frame matte & kertas transisi kertas robek
    $extra = count($seq);
    $voIn = [];
    foreach ($seq as $n => $it) {
        $vo = !seq_is_main($it) && !empty($it['vo']) && $voiceDir !== '' ? "$voiceDir/{$it['vo']}" : '';
        if ($vo !== '' && is_file($vo) && !$mute) {
            $inputs .= ' -i ' . sh_arg($vo);
            $voIn[$n] = $extra++;
        }
    }
    // Transisi masuk ke potongan n (n ≥ 1): [nama xfade, durasi], durasi dibatasi panjang kedua sisi
    $tin = [];
    foreach ($seq as $n => $it) {
        $tr = $n > 0 ? ($trans[$it === 'main' ? 'main' : $it['id']] ?? null) : null;   // potongan clip: id 'main' / 'main.N'
        if ($tr && isset(TRANSITION_PRESETS[$tr['type'] ?? ''])) {
            $xf = TRANSITION_PRESETS[$tr['type']]['xf'];
            $tin[$n] = [$xf, round(min((float) $tr['dur'], $lens[$n - 1], $lens[$n]), 3)];
        }
    }
    $parts = [];
    $alabels = '';
    $cur = '';
    $curLen = 0;
    foreach ($seq as $n => $it) {
        $d = $lens[$n];
        $padIn = isset($tin[$n]) ? $tin[$n][1] / 2 : 0;
        $padOut = isset($tin[$n + 1]) ? $tin[$n + 1][1] / 2 : 0;
        $tpad = $padIn || $padOut
            ? sprintf(',tpad=start_mode=clone:start_duration=%.3f:stop_mode=clone:stop_duration=%.3f', $padIn, $padOut) : '';
        $parts[] = "[$n:v]{$fits[$n]},setsar=1,fps=$fps,format=yuv420p,trim=0:$d,setpts=PTS-STARTPTS{$tpad}[v$n]";
        $parts[] = isset($voIn[$n])
            ? "[{$voIn[$n]}:a]aformat=sample_rates=48000:channel_layouts=stereo,apad,atrim=0:$d,asetpts=PTS-STARTPTS[a$n]"
            : ($hasAudio[$n]
                ? "[$n:a]aformat=sample_rates=48000:channel_layouts=stereo,apad,atrim=0:$d,asetpts=PTS-STARTPTS"
                    . (!seq_is_main($it) && ($fv = empty($it['mute']) ? (int) ($it['vol'] ?? 100) : 0) !== 100 ? ',volume=' . number_format($fv / 100, 2, '.', '') : '') . "[a$n]"
                : "anullsrc=r=48000:cl=stereo,atrim=0:$d,asetpts=PTS-STARTPTS[a$n]");
        $alabels .= "[a$n]";
        $len = $padIn + $d + $padOut;
        if ($n === 0) {
            [$cur, $curLen] = ['v0', $len];
            continue;
        }
        if (isset($tin[$n]) && $tin[$n][0] === 'paper') {
            // Kertas robek: ekor potongan sebelumnya & awal potongan ini digabung lewat matte, lalu lapisan kertas di atasnya.
            // Frame aset diputar dengan kecepatan yang pas untuk durasi transisi pilihan user (lebih pendek = lebih cepat).
            [, $td] = $tin[$n];
            [$pdir, $frames] = paper_assets($cancelFlag);
            $rate = number_format($frames / max(0.1, $td), 4, '.', '');
            $inputs .= " -framerate $rate -i " . sh_arg("$pdir/mask_%02d.png") . " -framerate $rate -i " . sh_arg("$pdir/paper_%02d.png");
            [$mi, $pi] = [$extra, $extra + 1];
            $extra += 2;
            $cut = round($curLen - $td, 3);
            array_push($parts,
                "[$cur]split[pa$n][pb$n]",
                "[pa$n]trim=0:$cut,setpts=PTS-STARTPTS[pA$n]",
                "[pb$n]trim=$cut,setpts=PTS-STARTPTS,format=gbrp[pB$n]",
                "[v$n]split[pc$n][pd$n]",
                "[pc$n]trim=0:$td,setpts=PTS-STARTPTS,format=gbrp[pC$n]",
                "[pd$n]trim=$td,setpts=PTS-STARTPTS[pD$n]",
                "[$mi:v]scale=$W:$H,fps=$fps,trim=0:$td,setpts=PTS-STARTPTS,format=gbrp[mk$n]",
                "[pB$n][pC$n][mk$n]maskedmerge,format=yuv420p[pm$n]",
                "[$pi:v]scale=$W:$H,fps=$fps,trim=0:$td,setpts=PTS-STARTPTS,format=rgba[pp$n]",
                "[pm$n][pp$n]overlay=format=auto:eof_action=pass,format=yuv420p,setsar=1[pt$n]",
                "[pA$n][pt$n][pD$n]concat=n=3:v=1:a=0[x$n]");
            $curLen += $len - $td;
        } elseif (isset($tin[$n]) && $tin[$n][0] === 'leak') {
            // Light leak: crossfade, lalu lapisan cahaya (frame kecil, gumpalan bergerak) dicampur mode screen hanya selama transisi
            [, $td] = $tin[$n];
            $off = round($curLen - $td, 3);
            $parts[] = sprintf("[$cur][v$n]xfade=transition=fade:duration=%.3f:offset=%.3f[xl$n]", $td, $off);
            $lw = (int) (round($W / 4 / 2) * 2);
            $lh = (int) (round($H / 4 / 2) * 2);
            $parts[] = sprintf("color=c=black:s={$lw}x{$lh}:r=$fps:d=%.3f,format=gbrp,%s,scale=$W:$H:flags=bicubic,"
                . "tpad=start_duration=%.3f:color=black,format=gbrp[lk$n]", $td, leak_geq($td), $off);
            $parts[] = sprintf("[xl$n]format=gbrp[xg$n];[xg$n][lk$n]blend=all_mode=screen:shortest=0:enable='between(t,%.3f,%.3f)',format=yuv420p[x$n]",
                $off, $off + $td);
            $curLen += $len - $td;
        } elseif (isset($tin[$n])) {
            [$xf, $td] = $tin[$n];
            $parts[] = sprintf("[$cur][v$n]xfade=transition=$xf:duration=%.3f:offset=%.3f[x$n]", $td, $curLen - $td);
            $curLen += $len - $td;
        } else {
            $parts[] = "[$cur][v$n]concat=n=2:v=1:a=0[x$n]";
            $curLen += $len;
        }
        $cur = "x$n";
    }
    // Opening di awal video (video diawali footage)
    $parts[] = $opening ? opening_graph($opening, $cur, 'v', (float) $fps) : "[$cur]null[v]";
    $parts[] = $alabels . 'concat=n=' . count($seq) . ':v=0:a=1[a]';
    $total = array_sum($lens);
    $graphFile = TMP_DIR . "/$id/footage.txt";
    file_put_contents($graphFile, implode(";\n", $parts));
    $out = TMP_DIR . "/$id/footage.mp4";
    $lastError = '';
    foreach ($encoders as $enc) {
        $cmd = sh_arg(FFMPEG) . ' -hide_banner -nostdin -y -loglevel error -nostats -progress pipe:1' . $inputs
            . ' -/filter_complex ' . sh_arg($graphFile) . " -map '[v]' -map '[a]' $enc -c:a aac -b:a 320k -movflags +faststart "
            . sh_arg($out);
        [$code, $tail] = run($cmd, function (string $line) use ($id, $total) {
            if (str_starts_with($line, 'out_time_us=')) {
                update_job($id, ['progress' => round(min(99.9, ((int) substr($line, 12)) / 1e6 / max(0.1, $total) * 100), 1)]);
            }
        }, $cancelFlag);
        clearstatcache();
        if ($code === 0 && is_file($out) && filesize($out) > 0 && rename($out, $output)) {
            return;
        }
        $lastError = error_from($tail);
    }
    @unlink($output);
    throw new RuntimeException('Gagal menyambung footage: ' . $lastError);
}

/**
 * Mode kualitas "HD Tajam" / "Ultra HD": bersihkan noise kompresi lalu perbesar bertahap dengan penajaman adaptif (CAS).
 * Sumber ≤1080p (diperbesar): tiap scale lanczos diganti dua tahap (2/3 ukuran → ukuran akhir), masing-masing dipertajam.
 * Sumber lebih besar (diperkecil): cukup scale presisi + penajaman ringan.
 */
function enhance_graph(string $graph, int $vi, int $srcH): string
{
    $flags = 'lanczos+accurate_rnd+full_chroma_int';
    $up = $srcH <= 1080;
    $graph = preg_replace_callback('/scale=(\d+):(-?\d+):flags=lanczos\b/', function ($m) use ($flags, $up) {
        [$w, $h] = [(int) $m[1], (int) $m[2]];
        if (!$up) {
            return "scale=$w:$h:flags=$flags,cas=0.35";
        }
        $w2 = (int) round($w / 3) * 2;
        $h2 = $h < 0 ? $h : (int) round($h / 3) * 2;
        return "scale=$w2:$h2:flags=$flags,cas=0.5,scale=$w:$h:flags=$flags,cas=0.45";
    }, $graph);
    if ($up) {
        $graph = str_replace("[$vi:v]", "[$vi:v]hqdn3d=2:1.5:6:6,", $graph);
    }
    return str_replace(";\n[cv]unsharp=5:5:0.5[cv0]", ";\n[cv]null[cv0]", $graph);
}

/**
 * Tool AI upscale & resolusi akhir clip vertikal: 2K. Mac: super-resolution Apple (tools/superres.swift).
 * Linux / Windows (WSL2): Real-ESRGAN di GPU NVIDIA (tools/superres.py). Antarmuka keduanya sama (frame BGRA lewat pipe).
 */
const SUPERRES_BIN = APP_DIR . '/tools/superres';

function superres_cmd(): ?string
{
    if (IS_MAC) {
        return is_executable(SUPERRES_BIN) ? sh_arg(SUPERRES_BIN) : null;
    }
    return is_file(PYTHON) && is_file(STORAGE_DIR . '/models/realesr-general-x4v3.pth')
        ? sh_arg(PYTHON) . ' ' . sh_arg(APP_DIR . '/tools/superres.py') : null;
}
const AI_W = 1440;
const AI_H = 2560;

/**
 * AI upscale ke 2K: video dasar (1080x1920, tanpa teks) → 540x960 → super-resolution Apple 2x → 1440x2560,
 * lalu subtitle & teks dibakar langsung di 2K (tetap tajam) dengan audio dari video dasar.
 * Kalau AI tidak tersedia / gagal, video dasar diskalakan biasa ke 2K. Mengembalikan catatan untuk hasil render.
 */
function ai_upscale(string $id, string $base, string $output, array $edit, array $assPaths, string $cancelFlag, ?array $opening = null): string
{
    $assPath = $assPaths['sub'] ?? null ?: (array_values(array_filter($assPaths))[0] ?? null);
    $info = probe($base);
    $dur = max(0.1, (float) $info['duration']);
    $rate = trim((string) sh_out(sh_arg(FFPROBE) . ' -v error -select_streams v:0 -show_entries stream=r_frame_rate -of csv=p=0 '
        . sh_arg($base))) ?: '30';
    $mbps = video_bitrate(['width' => AI_W, 'height' => AI_H, 'fps' => $info['fps']]);
    $encoders = clip_encoders($mbps);
    // Lapisan media / teks / subtitle ditumpuk langsung di 2K sesuai urutan editor
    $k = AI_W / 1080;
    $graphAi = TMP_DIR . "/$id/layers_ai.txt";
    // Opening dipasang paling akhir (di atas subtitle & teks), sama seperti di preview editor
    [$rn, $rd] = array_map('floatval', explode('/', $rate . '/1'));
    $fpsAi = $rd > 0 ? $rn / $rd : 30;
    file_put_contents($graphAi, graph_with_opening(layers_chain($edit, '0:v', 'v', $assPaths, $k), $opening, $fpsAi));
    $graphUp = TMP_DIR . "/$id/layers_up.txt";
    file_put_contents($graphUp, '[0:v]scale=' . AI_W . ':' . AI_H . ":flags=lanczos+accurate_rnd+full_chroma_int,cas=0.4[up];\n"
        . graph_with_opening(layers_chain($edit, 'up', 'v', $assPaths, $k), $opening, $fpsAi));
    $bin = sh_arg($assPath ? FFMPEG_FULL : FFMPEG);
    $onLine = function (string $line) use ($id, $dur) {
        if (str_starts_with($line, 'out_time_us=')) {
            update_job($id, ['progress' => round(min(99.9, ((int) substr($line, 12)) / 1e6 / $dur * 100), 1)]);
        }
    };
    $lastError = '';
    foreach ([true, false] as $useAi) {
        if ($useAi && !superres_cmd()) {
            continue;
        }
        foreach ($encoders as $enc) {
            update_job($id, ['status' => 'converting', 'stage' => $useAi ? 'AI upscale ke 2K…' : 'Menskalakan ke 2K…', 'progress' => 0]);
            if ($useAi) {
                $pipe = sh_arg(FFMPEG) . ' -hide_banner -nostdin -loglevel error -i ' . sh_arg($base)
                    . ' -vf scale=540:960:flags=area -f rawvideo -pix_fmt bgra - | '
                    . superres_cmd() . ' 540 960 ' . AI_W . ' ' . AI_H . ' ll | '
                    . "$bin -hide_banner -nostdin -y -loglevel error -nostats -progress pipe:1 -f rawvideo -pix_fmt bgra -s " . AI_W . 'x' . AI_H
                    . " -framerate $rate -i - -i " . sh_arg($base) . ' -/filter_complex ' . sh_arg($graphAi) . " -map '[v]' -map '1:a?'"
                    . " $enc -c:a copy -shortest -movflags +faststart " . sh_arg($output);
                $cmd = '/bin/bash -c ' . sh_arg("set -o pipefail; $pipe");
            } else {
                $cmd = "$bin -hide_banner -nostdin -y -loglevel error -nostats -progress pipe:1 -i " . sh_arg($base)
                    . ' -/filter_complex ' . sh_arg($graphUp) . " -map '[v]' -map '0:a?' $enc -c:a copy -movflags +faststart " . sh_arg($output);
            }
            [$code, $tail] = run($cmd, $onLine, $cancelFlag);
            clearstatcache();
            if ($code === 0 && is_file($output) && filesize($output) > 0) {
                @unlink($base);
                return $useAi ? 'AI upscale 2K.' : 'Diskalakan ke 2K (AI upscale tidak tersedia).';
            }
            $lastError = error_from($tail);
            if ($useAi && $code === 3) {
                break; // AI tidak didukung di komputer ini: langsung jalur biasa
            }
        }
    }
    @unlink($output);
    throw new RuntimeException('Gagal membuat video 2K: ' . $lastError);
}

/**
 * Campur musik latar (hasil edit_music_relative) ke audio $output. Video disalin apa adanya (tanpa encode ulang),
 * audio asli tetap di volumenya; tiap potongan musik dipotong, diberi volume & fade, lalu digeser ke posisinya.
 */
/** Ukuran 1080x1920 di filtergraph efek (overlay_graph) diganti ukuran video sebenarnya (mis. 2K hasil AI upscale). */
function graph_resize(string $g, int $W, int $H): string
{
    return str_replace(['s=1080x1920', 'crop=1080:1920', 'scale=1080:1920', 'trunc(1080*', 'trunc(1920*'],
        ["s={$W}x{$H}", "crop=$W:$H", "scale=$W:$H", "trunc($W*", "trunc($H*"], $g);
}

/**
 * Lapisan untuk item yang menempel ke footage / intro (bisa berlanjut ke clip): efek, media & grafik, teks tambahan.
 * $g = resep "video akhir" dari edit_ref_output() (waktu = detik video akhir). Dipasang di atas semua lapisan lain.
 */
function ref_layers_pass(string $id, string $file, array $g, array $encoders, string $cancelFlag, string $ver = ''): void
{
    if (!$g['media'] && !$g['texts'] && !$g['effects']) {
        return;
    }
    update_job($id, ['status' => 'converting', 'stage' => 'Memasang media & teks di bagian intro / footage…' . $ver, 'progress' => 0]);
    $info = probe($file);
    $W = $info['width'] ?: 1080;
    $H = $info['height'] ?: 1920;
    $total = max(0.1, (float) $info['duration']);
    $g['trim'] = [0.0, $total];
    $g['tracks']['video']['hide'] = false; // track video disembunyikan hanya berlaku untuk clip
    $ass = ['sub' => null, 'text' => null];
    if ($texts = edit_texts_relative($g)) {
        $ass += edit_text_ass($g, $texts, $g['layout'], $total, TMP_DIR . "/$id/reftext");
    }
    $parts = ['[0:v]null[rv0]'];
    $cur = 'rv0';
    $fx = overlay_graph($g, 'rv0', 'rfx', false);
    if ($fx !== '') {
        $parts[] = $W !== 1080 ? graph_resize($fx, $W, $H) : $fx;
        $cur = 'rfx';
    }
    $parts[] = layers_chain($g, $cur, 'v', $ass, $W / 1080);
    $graphFile = TMP_DIR . "/$id/reflayers.txt";
    file_put_contents($graphFile, implode(";\n", $parts));
    $out = TMP_DIR . "/$id/reflayers.mp4";
    $lastError = '';
    foreach ($encoders as $enc) {
        $cmd = sh_arg(FFMPEG_FULL) . ' -hide_banner -nostdin -y -loglevel error -nostats -progress pipe:1 -i ' . sh_arg($file)
            . ' -/filter_complex ' . sh_arg($graphFile) . " -map '[v]' -map '0:a?' $enc -c:a copy -movflags +faststart " . sh_arg($out);
        [$code, $tail] = run($cmd, function (string $line) use ($id, $total) {
            if (str_starts_with($line, 'out_time_us=')) {
                update_job($id, ['progress' => round(min(99.9, ((int) substr($line, 12)) / 1e6 / $total * 100), 1)]);
            }
        }, $cancelFlag);
        clearstatcache();
        if ($code === 0 && is_file($out) && filesize($out) > 0 && rename($out, $file)) {
            return;
        }
        $lastError = error_from($tail);
    }
    @unlink($out);
    throw new RuntimeException('Gagal memasang media di bagian intro / footage: ' . $lastError);
}

function mix_music(string $id, string $output, array $music, string $cancelFlag, string $stage = 'Menambahkan musik…'): void
{
    update_job($id, ['status' => 'converting', 'stage' => $stage, 'progress' => 0]);
    $info = probe($output);
    $dur = max(0.1, (float) $info['duration']);
    $inputs = ' -i ' . sh_arg($output);
    $graph = [];
    $labels = [];
    foreach ($music as $k => $m) {
        $n = $k + 1;
        $inputs .= ' -i ' . sh_arg($m['file']);
        $f = sprintf('[%d:a]atrim=start=%.3f:duration=%.3f,asetpts=PTS-STARTPTS,aformat=sample_rates=48000:channel_layouts=stereo,volume=%s',
            $n, $m['off'], $m['len'], !empty($m['kfexpr']) ? "'" . $m['kfexpr'] . "':eval=frame" : sprintf('%.3f', $m['vol']));
        if ($m['fin'] > 0) {
            $f .= sprintf(',afade=t=in:st=0:d=%.2f', $m['fin']);
        }
        if ($m['fout'] > 0) {
            $f .= sprintf(',afade=t=out:st=%.3f:d=%.2f', max(0, $m['len'] - $m['fout']), $m['fout']);
        }
        $ms = (int) round($m['at'] * 1000);
        $graph[] = $f . ($ms > 0 ? ",adelay=$ms:all=1" : '') . "[m$k]";
        $labels[] = "[m$k]";
    }
    // Clip tanpa audio: dasar campuran berupa hening sepanjang clip
    if ($info['acodec']) {
        $graph[] = '[0:a]aformat=sample_rates=48000:channel_layouts=stereo[base]';
    } else {
        $graph[] = sprintf('anullsrc=r=48000:cl=stereo,atrim=duration=%.3f[base]', $dur);
    }
    $graph[] = '[base]' . implode('', $labels) . 'amix=inputs=' . (count($labels) + 1)
        . ':duration=first:dropout_transition=0:normalize=0,alimiter=limit=0.97:level=disabled[aout]';
    $graphFile = TMP_DIR . "/$id/music.txt";
    @mkdir(dirname($graphFile), 0777, true);
    file_put_contents($graphFile, implode(";\n", $graph));
    $tmp = TMP_DIR . "/$id/music.mp4";
    $cmd = sh_arg(FFMPEG) . ' -hide_banner -nostdin -y -loglevel error -nostats -progress pipe:1' . $inputs
        . ' -/filter_complex ' . sh_arg($graphFile) . " -map 0:v -map '[aout]' -c:v copy"
        . ($info['vcodec'] === 'hevc' ? ' -tag:v hvc1' : '') . ' -c:a aac -b:a 320k -movflags +faststart ' . sh_arg($tmp);
    [$code, $tail] = run($cmd, function (string $line) use ($id, $dur) {
        if (str_starts_with($line, 'out_time_us=')) {
            update_job($id, ['progress' => round(min(99.9, ((int) substr($line, 12)) / 1e6 / $dur * 100), 1)]);
        }
    }, $cancelFlag);
    clearstatcache();
    if ($code !== 0 || !is_file($tmp) || filesize($tmp) === 0 || !rename($tmp, $output)) {
        @unlink($tmp);
        @unlink($output);
        throw new RuntimeException('Gagal menambahkan musik: ' . error_from($tail));
    }
}

function run_clip(string $id, array $job, string $cancelFlag): void
{
    // Clip proyek memakai resep edit: disiapkan dulu kalau belum ada, lalu render mengikuti resep
    $edit = null;
    $splitOn = false;
    if (!empty($job['project_id']) && !empty($job['item_id'])) {
        // Kalau job persiapan clip ini sedang/akan berjalan, tunggu saja (jangan ikut menyiapkan bersamaan)
        wait_prepare_job((string) ($job['prepare_job'] ?? ''), $id, $cancelFlag);
        $edit = ensure_edit($id, $job, $cancelFlag);
        // Item yang menempel ke footage / intro dirender terpisah di video akhir (lihat ref_layers_pass); sisanya seperti biasa di clip
        [$edit, $refItems] = edit_split_ref($edit);
        $refOut = edit_ref_output($edit, $refItems);
        $job['start'] = $edit['trim'][0];
        $job['end'] = $edit['trim'][1];
        $splitOn = split_cfg($edit)['enabled'];
        // Split screen otomatis dirender lewat jalur "split" (bagian 2 orang = split, sisanya framing dasar).
        // split_cfg() selalu mati untuk layout streaming game.
        $job['layout'] = $splitOn ? 'split' : base_layout($edit);
    }
    $start = max(0, (float) $job['start']);
    $end = (float) $job['end'];
    $dur = $end - $start;
    $layout = isset(CLIP_LAYOUTS[$job['layout'] ?? '']) ? $job['layout'] : 'landscape';
    if ($dur <= 0.5 || $dur > 600) {
        throw new RuntimeException('Durasi clip tidak valid.');
    }
    $vertical = $layout !== 'landscape';
    // Layout bingkai dari editor (rasio & sudut membulat); split screen selalu layar penuh
    if ($layout === 'letterbox') {
        $layout = 'crop_center';
    }
    [$fAspect, $fH, $fY0] = $edit && $layout !== 'split' ? frame_geom($edit) : [9 / 16, 1920, 0];
    $clipFilter = fn($l) => $fH < 1920 && in_array($l, ['crop_center', 'blur'], true)
        ? "crop='min(iw,trunc(ih*$fAspect/2)*2)':'min(ih,trunc(iw/$fAspect/2)*2)',scale=1080:$fH:flags=lanczos,setsar=1,pad=1080:1920:0:$fY0:black"
        : clip_filter($l);
    $frameMask = $edit && $vertical && $layout !== 'split' ? frame_mask($edit) : null;
    $filter = $clipFilter($layout);
    $title = safe_filename($job['title'] ?: 'clip');
    $range = str_replace(':', '.', fmt_ts($start)) . '-' . str_replace(':', '.', fmt_ts($end));

    // Video sumber lokal (sudah diunduh di room analisa): jauh lebih cepat & bebas error 403
    $local = !empty($job['analysis_id']) ? wait_local_source($job['analysis_id'], $id, $cancelFlag, $start, $end) : null;
    $output = null;
    $video = null;
    $ok = false;
    $assPath = null;
    $subNote = '';
    $subsDone = false;
    $segments = null;
    $camChecked = false;
    $layoutNote = '';
    $lastError = '';
    // Kualitas dari editor: standard | hd (dipertajam) | ultra (sumber resolusi tertinggi dari YouTube + dipertajam).
    // Sumber lokal hanya 1080p; ultra mengambil stream terbaik (bisa 1440p/4K) dan kembali ke sumber lokal kalau gagal.
    $quality = $edit ? ($edit['quality'] ?? 'hd') : 'standard';
    $enhance = $quality !== 'standard';
    $preferStream = $quality === 'ultra' && !empty($job['url']);
    $qualityNote = '';
    // AI upscale 2K untuk clip proyek vertikal: render dasar 1080x1920 tanpa teks ke file sementara, lalu ai_upscale()
    $aiMode = $edit && $layout !== 'landscape';
    if ($aiMode) {
        [$enhance, $preferStream] = [false, false];
    }
    // Animasi opening di awal video hasil akhir: dipasang di render clip, atau di sambungan footage kalau video diawali footage
    $opening = $edit['opening'] ?? null;
    $preSeq = $opening ? edit_footage_sequence($edit) : [];
    $openingAt = !$opening ? null : ($preSeq && !seq_is_main($preSeq[0]) ? 'footage' : 'main');
    $baseFile = TMP_DIR . "/$id/base.mp4";
    $aiNote = '';
    $assPaths = ['sub' => null, 'text' => null]; // ASS per lapisan (clip proyek)
    // Stream URL YouTube kadang ditolak (403); ambil URL baru lalu coba lagi
    for ($attempt = 1; $attempt <= 3; $attempt++) {
        if ($local && !$preferStream) {
            $video = $audio = local_format($local);
        } else {
            update_job($id, ['status' => 'downloading', 'progress' => 0,
                'stage' => $attempt === 1 ? 'Mencari stream kualitas terbaik…' : "Stream ditolak, mencoba lagi ($attempt/3)…"]);
            if ($attempt > 1) {
                sleep(2);
            }
            try {
                [$video, $audio] = clip_streams($job['url'], $cancelFlag);
            } catch (Cancelled $e) {
                throw $e;
            } catch (Throwable $e) {
                if (!$local) {
                    throw $e;
                }
                $preferStream = false;
                $qualityNote = 'Sumber resolusi tinggi tidak tersedia, memakai sumber lokal.';
                $video = $audio = local_format($local);
            }
        }
        [$inputs, $vi, $ai] = clip_inputs($video, $audio, $start);
        if (!$subsDone) {
            if ($edit) {
                // Subtitle & hook dari resep edit (teks dan gaya yang sudah diatur di editor)
                $lines = $edit['subtitles'] ? edit_lines_relative($edit) : [];
                $hookOn = !empty($edit['hook']['enabled']) && trim($edit['hook']['text']) !== '';
                $texts = edit_texts_relative($edit);
                $kinetic = ($edit['caption'] ?? '') === 'kinetic' && $edit['subtitles'] && !empty($edit['kinetic']['beats']);
                if ($kinetic) {
                    // Teks kinetik menggantikan subtitle biasa di lapisan subtitle
                    $assPaths['sub'] = TMP_DIR . "/$id/sub.ass";
                    file_put_contents($assPaths['sub'], build_kinetic_ass($edit['kinetic']['beats'], (float) ($edit['kinetic']['y'] ?? 0.3), $start, $dur, (float) ($edit['kinetic']['x'] ?? 0.5)));
                } elseif ($lines) {
                    $assPaths['sub'] = TMP_DIR . "/$id/sub.ass";
                    file_put_contents($assPaths['sub'], build_ass_lines($lines, $edit['style'], $layout, ['enabled' => false] + $edit['hook'], $dur, []));
                }
                if ($hookOn || $texts) {
                    // Satu file ASS per kelompok teks yang berurutan di tumpukan lapisan (lihat edit_layer_runs)
                    $assPaths += edit_text_ass($edit, $texts, $layout, $dur, TMP_DIR . "/$id/text");
                }
                $assPath = $assPaths['sub'] ?: (array_values(array_filter($assPaths))[0] ?? null);
                $job['subtitles'] = (bool) $lines;
                $subNote = $lines ? count($lines) . ' baris subtitle dari editor.' : '';
            } else {
                [$assPath, $subNote] = clip_subtitles($id, $job, $audio, $start, $dur, $layout, $cancelFlag);
            }
            $subsDone = true;
        }
        if ($layout === 'split' && $segments === null) {
            // Split screen butuh data shot dari resep edit; resep lama dihitung ulang dulu
            if ($edit && (!isset($edit['shots']) || (int) ($edit['precise'] ?? 0) < TRACK_VERSION)) {
                update_job($id, ['status' => 'converting', 'stage' => 'Mendeteksi posisi orang untuk split screen…']);
                $edit = retrack_edit($job['project_id'], $job['item_id']);
            }
            $segments = $edit ? edit_split_relative($edit) : [];
            if (!$segments) {
                $layout = 'crop_center';
                $filter = $clipFilter($layout);
                $layoutNote = 'Data wajah tidak tersedia, memakai crop tengah.';
            } else {
                $n2 = count(array_filter($segments, fn($x) => $x['mode'] === 'split'));
                $layoutNote = "$n2 bagian split screen, " . (count($segments) - $n2) . ' bagian satu orang.';
            }
        }
        if ($layout === 'gaming') {
            // Resep lama belum punya data webcam: deteksi ulang sekali
            if ($edit && !$camChecked && !array_key_exists('cam', $edit)) {
                update_job($id, ['status' => 'converting', 'stage' => 'Mencari posisi webcam streamer…']);
                $edit = retrack_edit($job['project_id'], $job['item_id']);
            }
            $camChecked = true;
            if (!empty($edit['cam'])) {
                $topH = split_top($edit);
                $filter = gaming_filter($edit['cam'], (int) $video['width'], (int) $video['height'], $topH);
                $layoutNote = 'Game ' . round($topH / 19.2) . '% di atas, webcam streamer ' . round(100 - $topH / 19.2) . '% di bawah.';
            } else {
                $layout = 'crop_center';
                $filter = $clipFilter($layout);
                $layoutNote = 'Webcam streamer tidak terdeteksi, memakai crop tengah.';
            }
        }
        if ($layout === 'speaker' && $segments === null) {
            // Resep dengan deteksi pembicara versi lama dihitung ulang dulu (sekali, hasilnya disimpan ke resep)
            if ($edit && (int) ($edit['precise'] ?? 0) < TRACK_VERSION) {
                update_job($id, ['status' => 'converting', 'stage' => 'Memperbarui deteksi pembicara…']);
                try {
                    $edit = retrack_edit($job['project_id'], $job['item_id']);
                } catch (Throwable $e) {
                    // preview lokal tidak ada: pakai data lama
                }
            }
            $segments = $edit ? edit_segments_relative($edit) : speaker_segments($id, $job, $start, $dur, $cancelFlag);
            if (!$segments) {
                $layout = 'crop_center'; // tidak ada wajah: kembali ke crop tengah
                $filter = $clipFilter($layout);
                $layoutNote = 'Wajah tidak terdeteksi, memakai crop tengah.';
            } else {
                $layoutNote = count($segments) . ' segmen kamera mengikuti pembicara.';
            }
        }

        $fps = (float) ($video['fps'] ?? 30);
        $outSize = $vertical ? ['width' => 1080, 'height' => 1920, 'fps' => $fps]
            : ['width' => (int) ($video['width'] ?? 1920), 'height' => (int) ($video['height'] ?? 1080), 'fps' => $fps];
        $mbps = video_bitrate($outSize);
        if ($enhance) {
            $mbps = (int) round($mbps * 1.4); // detail hasil penajaman butuh bitrate lebih
        }
        $tag = match ($layout) {
            'blur' => '9x16 blur',
            'letterbox' => '9x16 letterbox',
            'speaker' => '9x16',
            'split' => '9x16 split',
            'gaming' => '9x16 game',
            'landscape' => quality_tag($outSize),
            default => '9x16 ' . substr($layout, 5),
        } . ($aiMode ? ' 2K' : '') . ($assPath && !empty($job['subtitles']) ? ' sub' : '');
        // Render dengan musik diberi penanda di nama file; render ulang selalu dapat nama baru (riwayat render tidak tertimpa)
        // Mode "keduanya": file utama tanpa musik, versi musik dibuat terpisah (lihat di bawah)
        $withMusic = $edit && empty($job['no_music']) && empty($job['both_music'])
            && (edit_music_relative($edit) || (!empty($refOut) && edit_music_relative($refOut)));
        $outName = "$title [clip $range $tag";
        $output ??= unique_path(DOWNLOAD_DIR, $outName . ($withMusic ? ' musik' : '') . ']', 'mp4');

        // Subtitle dibakar setelah layout (crop/blur), memakai ffmpeg-full yang punya libass.
        // Filtergraph ditulis ke file (-/filter_complex) karena bisa panjang untuk mode ikuti pembicara.
        $ass = $assPath && !$edit && !$aiMode ? 'ass=filename=' . ff_path($assPath) . ':fontsdir=' . ff_path(SUB_FONTS_DIR) : '';
        $target = $aiMode ? $baseFile : $output;
        // Urutan: layout -> (tajamkan) -> efek -> lapisan media / teks / subtitle sesuai urutan editor.
        // Mode AI: lapisan dibakar setelah upscale 2K (lihat ai_upscale), jadi di sini hanya efek.
        $layered = $edit && $vertical;
        $finish = fn(string $from) => $layered && !$aiMode
            ? layers_chain($edit, $from, 'v', $assPaths)
            : "[$from]" . ($ass ? "$ass," : '') . 'format=yuv420p[v]';
        $overlay = $layered ? overlay_graph($edit, 'cv', 'co', false) : '';
        // Masker bingkai (bar hitam & sudut membulat) di atas video + efek, di bawah media & teks
        // Background blur: area video yang sama diperbesar memenuhi layar & diblur, tampil di luar bingkai (alpha masker)
        $frameBlur = $frameMask && $fH < 1920 && ($edit['frame']['bg'] ?? '') === 'blur' && !in_array($edit['frame']['ratio'] ?? '', ['mix', 'mix3'], true);
        // Split mix / Split 3: media user mengisi panel di luar clip, di atas masker & di bawah media / teks / subtitle
        $mixG = $frameMask && $layout !== 'split' ? mix_graph($edit, $fH, 'fmq', 'fmo') : '';
        $masked0 = fn(string $from) => !$frameMask ? "[$from]null[fmo];\n" : ($frameBlur
            ? "[$from]split[fga][fgb];\n[fgb]crop=1080:$fH:0:$fY0,scale=1080:1920:force_original_aspect_ratio=increase,crop=1080:1920,"
                . "boxblur=25:3,eq=brightness=-0.08,format=rgba[fbg];\nmovie=" . ff_path($frameMask) . ",format=rgba,alphaextract[fma];\n"
                . "[fbg][fma]alphamerge[fbm];\n[fga][fbm]overlay=0:0:format=auto[fmo];\n"
            : "movie=" . ff_path($frameMask) . ",format=rgba[fmk];\n[$from][fmk]overlay=0:0:format=auto[fmo];\n");
        $masked1 = fn(string $from) => $mixG === '' ? $masked0($from)
            : str_replace('[fmo]', '[fmq]', $masked0($from)) . "$mixG;\n";
        // Overlay gelap (gradasi sisi / full) di atas video + masker, di bawah media & teks
        $darkPng = $edit && $vertical ? frame_dark($edit) : null;
        $masked = fn(string $from) => !$darkPng ? $masked1($from)
            : str_replace('[fmo]', '[fmd]', $masked1($from)) . "movie=" . ff_path($darkPng) . ",format=rgba[fdk];\n[fmd][fdk]overlay=0:0:format=auto[fmo];\n";
        // Posisi manual footage utama dari editor (keyframe): jalur kamera, juga untuk crop tengah / tanpa data wajah
        $pan = $edit && in_array($layout, ['speaker', 'crop_center'], true) ? edit_pan_relative($edit) : [];
        if ($pan || (($layout === 'speaker' || $layout === 'split') && $segments)) {
            // Cut kamera presisi frame dari video yang dirender (anti kedip saat kamera sumber pindah)
            $camCuts = $edit ? edit_cut_times($edit) : null;
            if ($camCuts && ($layout === 'speaker' || $pan)) {
                update_job($id, ['stage' => 'Menyelaraskan pergantian kamera…']);
                $shotTimes = $camCuts;
                $camCuts = exact_cuts($video, $start, $dur, $camCuts, $cancelFlag);
                // Keyframe posisi yang dipasang di pergantian shot (waktu analisis) ikut ke frame pergantian yang sebenarnya,
                // supaya tidak ada 1–2 frame posisi lama di awal / akhir potongan
                foreach ($pan as &$pk) {
                    if (!array_filter($shotTimes, fn($st) => abs($pk['t'] - $st) < 0.05)) {
                        continue;
                    }
                    $best = null;
                    foreach ($camCuts as $ec) {
                        if (abs($ec - $pk['t']) <= 0.3 && ($best === null || abs($ec - $pk['t']) < abs($best - $pk['t']))) {
                            $best = (float) $ec;
                        }
                    }
                    if ($best !== null && $pk['t'] > 0) {
                        $pk['t'] = max(0.0, $best);
                    }
                }
                unset($pk);
                usort($pan, fn($a, $b) => $a['t'] <=> $b['t']);
            }
            $graph = ($layout === 'split'
                ? split_graph($segments, (int) $video['width'], (int) $video['height'], $vi, $dur, $edit ? split_top($edit) : 960)
                : speaker_graph($layout === 'speaker' ? (array) $segments : [], (int) $video['width'], (int) $video['height'], $vi, $dur, $fAspect, $fH, $camCuts, $fY0, $pan))
                . ";\n[cv]unsharp=5:5:0.5[cv0]";
            $graph .= $overlay ? ";\n" . overlay_graph($edit, 'cv0', 'co', false) : '';
            $graph .= ";\n" . $masked($overlay ? 'co' : 'cv0') . $finish('fmo');
        } elseif ($overlay) {
            $graph = "[$vi:v]" . ($filter ?: 'null') . "[cv];\n$overlay;\n" . $masked('co') . $finish('fmo');
        } elseif ($layered) {
            $graph = "[$vi:v]" . ($filter ?: 'null') . "[cv];\n" . $masked('cv') . $finish('fmo');
        } else {
            $chain = array_filter([$filter, $ass]);
            $graph = $chain ? "[$vi:v]" . implode(',', $chain) . ',format=yuv420p[v]' : '';
        }
        if ($graph !== '' && $enhance && $vertical) {
            $graph = enhance_graph($graph, $vi, (int) ($video['height'] ?? 1080));
        }
        // Animasi opening: di sini kalau video diawali clip ini & tanpa AI upscale (mode AI: di ai_upscale, ada footage awal: di footage_concat)
        if ($openingAt === 'main' && !$aiMode) {
            $graph = graph_with_opening($graph !== '' ? $graph : "[$vi:v]format=yuv420p[v]", $opening, $fps);
        }
        if ($graph !== '') {
            $graphFile = TMP_DIR . "/$id/graph.txt";
            file_put_contents($graphFile, $graph);
            $vmap = '-/filter_complex ' . sh_arg($graphFile) . " -map '[v]'";
        } else {
            $vmap = "-map $vi:v:0 -pix_fmt yuv420p";
        }
        // Volume dari editor (100% = asli)
        $vol = $edit ? (int) ($edit['volume'] ?? 100) : 100;
        if (!empty($edit['tracks']['video']['mute'])) {
            $vol = 0; // track video dibisukan di editor
        }
        $afilter = $vol !== 100 ? ' -af volume=' . number_format($vol / 100, 2, '.', '') : '';
        // Keyframe volume dari editor: kurva volume (t=0 = awal clip)
        if (empty($edit['tracks']['video']['mute']) && !empty($edit['volKf'])) {
            $afilter = ' -af ' . sh_arg("volume='" . volume_kf_expr($edit['volKf'], (float) $edit['trim'][0]) . "':eval=frame");
        }
        $amap = $ai !== null ? "-map $ai:a:0$afilter -c:a aac -b:a 320k" : '-an';
        $bin = $assPath && !$aiMode ? FFMPEG_FULL : FFMPEG;
        $base = sh_arg($bin) . ' -hide_banner -nostdin -y -loglevel error -nostats -progress pipe:1'
            . $inputs . ' -t ' . number_format($dur, 3, '.', '') . " $vmap $amap -movflags +faststart";
        // Video dasar mode AI hanya perantara (dihapus setelah upscale), jadi tetap kualitas maksimal
        $encoders = $aiMode ? clip_encoders($mbps, 'max') : clip_encoders($mbps);

        foreach ($encoders as $i => $enc) {
            update_job($id, ['status' => 'converting', 'stage' => $i === 0 ? 'Memotong & encode clip…' : 'Memotong (mode software)…',
                'progress' => 0, 'speed' => '', 'eta' => '']);
            $lastWrite = 0;
            try {
                [$code, $tail] = run("$base $enc " . sh_arg($target), function (string $line) use ($id, $dur, &$lastWrite) {
                    if (str_starts_with($line, 'out_time_us=') && microtime(true) - $lastWrite > 0.7) {
                        $sec = ((int) substr($line, 12)) / 1e6;
                        update_job($id, ['progress' => round(min(99.9, max(0, $sec / $dur * 100)), 1)]);
                        $lastWrite = microtime(true);
                    }
                }, $cancelFlag);
            } catch (Cancelled $e) {
                @unlink($target);
                throw $e;
            }
            clearstatcache();
            if ($code === 0 && is_file($target) && filesize($target) > 0) {
                $ok = true;
                break 2;
            }
            $lastError = error_from($tail);
            if (preg_match('/40[0-9] |Error opening input|HTTP error|Connection|I\/O error/i', $lastError)) {
                if ($preferStream && $local && $attempt >= 2) {
                    $preferStream = false;
                    $qualityNote = 'Sumber resolusi tinggi tidak tersedia, memakai sumber lokal.';
                }
                continue 2; // masalah stream: ambil URL baru
            }
        }
        break; // masalah encode, bukan stream: tidak perlu diulang
    }

    if (!$ok) {
        if ($output) {
            @unlink($output);
        }
        throw new RuntimeException('Gagal memotong clip: ' . $lastError);
    }
    // AI upscale 2K + subtitle/teks (sebelum bagian terhapus dibuang, supaya waktu teks tetap sinkron)
    if ($aiMode) {
        $aiNote = ai_upscale($id, $baseFile, $output, $edit, $assPaths, $cancelFlag, $openingAt === 'main' ? $opening : null);
    }

    // Musik latar dari editor dicampur ke audio clip (sebelum bagian terhapus dibuang, supaya ikut terpotong sinkron)
    $music = $edit && empty($job['no_music']) ? edit_music_relative($edit) : [];
    // Musik yang menempel ke footage / intro dicampur di video akhir (setelah footage disambung)
    $refMusic = !empty($refOut) && empty($job['no_music']) ? edit_music_relative($refOut) : [];
    // Render dengan & tanpa musik sekaligus: salinan video yang sama (tanpa encode ulang) diberi musik, jadi gambarnya identik
    $musicOut = null;
    if (($music || $refMusic) && !empty($job['both_music'])) {
        $musicOut = unique_path(DOWNLOAD_DIR, ($outName ?? pathinfo($output, PATHINFO_FILENAME)) . ' musik]', 'mp4');
        if (!copy($output, $musicOut)) {
            @unlink($musicOut);
            throw new RuntimeException('Gagal menyiapkan versi dengan musik.');
        }
        try {
            if ($music) {
                mix_music($id, $musicOut, $music, $cancelFlag);
            }
        } catch (Throwable $e) {
            @unlink($musicOut);
            throw $e;
        }
    } elseif ($music) {
        mix_music($id, $output, $music, $cancelFlag);
    }

    // Langkah akhir dijalankan untuk tiap file hasil (versi tanpa musik & versi musik)
    $fail = function (string $msg) use (&$output, &$musicOut) {
        @unlink($output);
        if ($musicOut) {
            @unlink($musicOut);
        }
        throw new RuntimeException($msg);
    };
    foreach (array_filter([$output, $musicOut]) as $file) {
        $ver = $file === $musicOut ? ' (versi musik)' : ($musicOut ? ' (versi tanpa musik)' : '');
        // Bagian video yang dihapus di editor (hasil potong): buang dari hasil render lalu sambung sisanya.
        // Subtitle, teks, & media sudah ikut terbakar, jadi waktunya otomatis tetap sinkron.
        $keep = $edit ? edit_keep_ranges($edit) : [];
        if ($keep) {
            update_job($id, ['status' => 'converting', 'stage' => 'Membuang bagian yang dihapus…' . $ver, 'progress' => 0]);
            $expr = implode('+', array_map(fn($r) => sprintf('between(t,%.3f,%.3f)', $r[0], $r[1]), $keep));
            $keptDur = array_sum(array_map(fn($r) => $r[1] - $r[0], $keep));
            $cutOut = TMP_DIR . "/$id/cut.mp4";
            $cutOk = false;
            foreach ($encoders as $enc) {
                $cmd = sh_arg(FFMPEG) . ' -hide_banner -nostdin -y -loglevel error -nostats -progress pipe:1 -i ' . sh_arg($file)
                    . ' -vf ' . sh_arg("select='$expr',setpts=N/FRAME_RATE/TB") . ' -af ' . sh_arg("aselect='$expr',asetpts=N/SR/TB")
                    . " $enc -c:a aac -b:a 320k -movflags +faststart " . sh_arg($cutOut);
                [$code, $tail] = run($cmd, function (string $line) use ($id, $keptDur) {
                    if (str_starts_with($line, 'out_time_us=')) {
                        update_job($id, ['progress' => round(min(99.9, ((int) substr($line, 12)) / 1e6 / max(0.1, $keptDur) * 100), 1)]);
                    }
                }, $cancelFlag);
                clearstatcache();
                if ($code === 0 && is_file($cutOut) && filesize($cutOut) > 0) {
                    $cutOk = rename($cutOut, $file);
                    break;
                }
                $lastError = error_from($tail);
            }
            if (!$cutOk) {
                $fail('Gagal membuang bagian yang dihapus: ' . $lastError);
            }
        }

        // Footage tambahan dari editor: disambung di awal / akhir clip
        $seq = $edit ? edit_footage_sequence($edit) : [];
        if ($seq) {
            footage_concat($id, $file, $seq, $encoders, $cancelFlag, (array) ($edit['transitions'] ?? []), (array) ($edit['tracks'] ?? []),
                $openingAt === 'footage' ? $opening : null, hook_voice_dir((string) $job['project_id']));
        }
        // Media, grafik, teks & efek yang menempel ke footage / intro: dipasang di video akhir
        if (!empty($refOut)) {
            ref_layers_pass($id, $file, $refOut, $encoders, $cancelFlag, $ver);
            // Musiknya hanya untuk file dengan musik (mode "keduanya": file tanpa musik dilewati)
            if ($refMusic && (!$musicOut || $file === $musicOut)) {
                mix_music($id, $file, $refMusic, $cancelFlag, 'Menambahkan musik…' . $ver);
            }
        }
        // Sound effect (track SFX): dicampur paling akhir karena posisinya mengikuti video akhir (termasuk footage & intro)
        if ($edit && ($sfx = edit_sfx_output($edit))) {
            mix_music($id, $file, $sfx, $cancelFlag, 'Menambahkan sound effect…' . $ver);
        }
    }

    @chmod($output, 0666);
    if ($musicOut) {
        @chmod($musicOut, 0666);
    }
    $final = probe($output);
    update_job($id, [
        'status' => 'done',
        'stage' => 'Selesai',
        'progress' => 100,
        'speed' => '',
        'eta' => '',
        'file' => basename($output),
        'path' => $output,
        'size' => filesize($output),
        'with_music' => (bool) $music && !$musicOut,
        // Render "keduanya": file = tanpa musik, file_music = dengan musik
        'both_music' => (bool) $musicOut,
        'file_music' => $musicOut ? basename($musicOut) : null,
        'size_music' => $musicOut ? filesize($musicOut) : null,
        'result' => [
            'resolution' => "{$final['width']}×{$final['height']}",
            'fps' => $final['fps'] ?: null,
            'vcodec' => $final['vcodec'],
            'acodec' => $final['acodec'],
            'duration' => $final['duration'],
        ],
        'note' => trim('Sumber ' . ($video['height'] ?? '?') . 'p ' . strtoupper(explode('.', (string) $video['vcodec'])[0])
            . ', ' . CLIP_LAYOUTS[$layout] . '. ' . $layoutNote . ' ' . $subNote
            . ($enhance ? ' Kualitas: ' . ($quality === 'ultra' ? 'Ultra HD' : 'HD Tajam') . '. ' . $qualityNote : '') . ' ' . $aiNote),
    ]);
    // Experiment: catat render di catatan produksi permanen, lalu kirim otomatis ke Google Drive (bisaclip/hari-N/) kalau saklarnya menyala
    try {
        if ($done = read_job($id)) {
            production_log_render($done);
            if (experiment_settings()['drive_auto']) {
                drive_enqueue($done);
            }
        }
    } catch (Throwable) {
    }
    // Repliz: jadwalkan otomatis ke akun tujuan bawaan di slot jam upload kosong berikutnya (kalau saklarnya menyala).
    // Clip yang sudah pernah dijadwalkan (render ulang) tidak dijadwalkan lagi.
    try {
        $rs = repliz_settings();
        if ($rs['auto'] && $rs['targets'] && repliz_key() && ($done = read_job($id)) && !empty($done['project_id'])) {
            $proj = json_decode((string) @file_get_contents(STORAGE_DIR . '/projects/' . basename($done['project_id']) . '.json'), true);
            $item = array_values(array_filter((array) ($proj['items'] ?? []), fn($it) => ($it['iid'] ?? '') === ($done['item_id'] ?? '')))[0] ?? null;
            $already = array_filter(repliz_tickets(), fn($t) => $t['project'] === $done['project_id'] && $t['item'] === ($done['item_id'] ?? '') && $t['status'] !== 'error');
            if ($item && !$already) {
                $accs = array_values(array_filter(repliz_accounts(false, true), fn($a) => in_array($a['id'], $rs['targets'], true)));
                $slot = repliz_next_slots(1, $rs['targets'])[0] ?? null;
                if ($accs && $slot) {
                    repliz_enqueue($done, $item, $accs, $slot['at']);
                }
            }
        }
    } catch (Throwable) {
    }
}
