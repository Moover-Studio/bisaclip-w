<?php
// Video contoh tiap style Clip narasi (assets/narasi_styles/<id>.mp4 + <id>.jpg), dirender dengan resep style yang sama persis
// dengan build sungguhan (ritme shot, transisi, zoom pelan, butiran film, label kuning). Bahan: stock footage Magnific yang sudah
// tersimpan di storage/magnific (berlisensi). Tanpa AI / kuota.
//
//   php tools/narasi_style_preview.php            semua style
//   php tools/narasi_style_preview.php sinematik  satu style
require dirname(__DIR__) . '/config.php';
umask(0000);
if (!class_exists('Cancelled')) {
    class Cancelled extends Exception {}
}
if (!function_exists('run')) {
    function run(string $cmd, callable $on, string $cancel, int $timeout = 600): array
    {
        sh_exec($cmd . ' 2>&1', $o, $c);
        return [$c, $o];
    }
}
if (!function_exists('error_from')) {
    function error_from(array $t): string { return implode(' ', array_slice($t, -3)); }
}
require_once APP_DIR . '/narasi_styles.php';
require_once APP_DIR . '/narasi_lib.php';

const PV_W = 540, PV_H = 960, PV_FPS = 30;
$dir = APP_DIR . '/assets/narasi_styles';
@mkdir($dir, 0777, true);
$tmp = TMP_DIR . '/nar_style_preview';
@mkdir($tmp, 0777, true);

// Bahan contoh (stock Magnific tersimpan): [file, detik mulai, jenis]. 'photo' = satu frame dipakai sebagai foto diam.
$M = STORAGE_DIR . '/magnific';
$pool = [
    'soldier' => ["$M/5488534.mov", 3.0], 'library' => ["$M/5526559.mov", 2.0], 'judge' => ["$M/706627.mov", 4.0],
    'meeting' => ["$M/7842451.mp4", 2.0], 'phone' => ["$M/3912375.mov", 0.5], 'archive' => ["$M/5610775.mov", 6.0],
    'book' => ["$M/9801786.mp4", 4.0],
];
foreach ($pool as $k => [$f]) {
    if (!is_file($f)) {
        fwrite(STDERR, "Bahan contoh tidak ada: $f\n");
        exit(1);
    }
}

// Naskah contoh (sama untuk semua style supaya mudah dibandingkan)
$lines = [
    ['Tahun 1944, perang mengubah segalanya.', '1944'],
    ['Arsip rahasia itu baru dibuka puluhan tahun kemudian.', 'ARSIP RAHASIA'],
    ['Isinya membuat pengadilan gempar.', ''],
];

// Rencana shot per style: [bahan, panjang shot (detik), 'photo' opsional]
$plans = [
    'berita' => [['soldier', 1.5], ['archive', 1.4], ['library', 1.6], ['book', 1.4], ['judge', 1.6]],
    'minimal' => [['soldier', 2.6], ['library', 2.6], ['judge', 2.4]],
    'sinematik' => [['soldier', 2.1, 'photo'], ['archive', 1.9], ['book', 2.0, 'photo'], ['judge', 1.9]],
    'langkah' => [['archive', 2.2], ['library', 2.0], ['book', 2.2], ['meeting', 2.0]],
];
// Style Penjelasan Langkah: naskah bertahap + penanda langkah / daftar langkah / label, dirender lewat ASS yang sama dengan editor
$stepDemo = [
    'steps' => ['Kumpulkan', 'Periksa', 'Simpan'],
    'scenes' => [
        ['text' => 'Ada tiga langkah.', 'step' => 0, 'label' => '', 'callout' => ''],
        ['text' => 'Satu, kumpulkan arsipnya.', 'step' => 1, 'label' => 'arsip asli 1944', 'callout' => ''],
        ['text' => 'Dua, periksa tiap halaman.', 'step' => 2, 'label' => '', 'callout' => '1.200 halaman'],
        ['text' => 'Tiga, simpan dengan aman.', 'step' => 3, 'label' => 'ruang suhu 18°C', 'callout' => ''],
    ],
];

$only = $argv[1] ?? '';
foreach ($plans as $id => $plan) {
    if ($only !== '' && $only !== $id) {
        continue;
    }
    $sty = nar_style($id);
    $xfN = $sty['trans'] ? max(2, (int) round($sty['tdur'] * PV_FPS)) : 0;
    $parts = [];
    $frames = [];
    $t = 0;
    foreach ($plan as $k => $p) {
        [$src, $ss] = $pool[$p[0]];
        $fr = (int) round($p[1] * PV_FPS);
        $frames[] = $fr;
        $outF = $fr + ($k < count($plan) - 1 ? $xfN : 0);
        $post = '';   // sama dengan render sungguhan: footage video tanpa zoom / grain (zoom pelan hanya untuk foto)
        $out = "$tmp/{$id}_$k.mp4";
        if (($p[2] ?? '') === 'photo') {
            // Foto diam (frame HD) + zoom pelan, seperti foto artikel / Wikimedia di build sungguhan
            $jpg = "$tmp/{$id}_$k.jpg";
            sh_exec(sh_arg(FFMPEG) . ' -hide_banner -loglevel error -y -ss ' . $ss . ' -i ' . sh_arg($src) . ' -frames:v 1 -q:v 2 ' . sh_arg($jpg));
            $in = '-loop 1 -framerate ' . PV_FPS . ' -t ' . (($outF / PV_FPS) + 1) . ' -i ' . sh_arg($jpg);
        } else {
            $in = '-ss ' . $ss . ' -i ' . sh_arg($src);
        }
        $vf = 'fps=' . PV_FPS . ',scale=' . PV_W . ':' . PV_H . ':force_original_aspect_ratio=increase:flags=lanczos,crop=' . PV_W . ':' . PV_H
            . ",setsar=1,tpad=stop_mode=clone:stop_duration=2,trim=end_frame=$outF$post,setsar=1,format=yuv420p";
        sh_exec(sh_arg(FFMPEG) . ' -hide_banner -loglevel error -y ' . $in . ' -vf ' . sh_arg($vf) . " -an -frames:v $outF -c:v libx264 -preset veryfast -crf 20 -r " . PV_FPS . ' ' . sh_arg($out), $o, $code);
        if ($code !== 0) {
            fwrite(STDERR, "Gagal shot $id #$k: " . implode("\n", $o) . "\n");
            exit(1);
        }
        $parts[] = $out;
    }
    $joined = "$tmp/{$id}_joined.mp4";
    if ($xfN) {
        nar_xfade_join($parts, $frames, $sty, PV_FPS, $joined, '/nonexistent');
    } else {
        file_put_contents("$tmp/list.txt", implode("\n", array_map(fn($p) => "file '$p'", $parts)));
        sh_exec(sh_arg(FFMPEG) . ' -hide_banner -loglevel error -y -f concat -safe 0 -i ' . sh_arg("$tmp/list.txt") . ' -c copy ' . sh_arg($joined));
    }
    $total = array_sum($frames) / PV_FPS;

    if (!empty($sty['steps'])) {
        // Waktu scene = panjang shot; kata dibagi rata dalam scene
        $times = [];
        $words = [];
        $acc = 0;
        foreach ($stepDemo['scenes'] as $k => $scn) {
            $len = $frames[$k] / PV_FPS;
            $times[$k] = [$acc, $acc + $len];
            $ws = explode(' ', $scn['text']);
            foreach ($ws as $i => $w) {
                $words[] = [$acc + 0.15 + $i * ($len - 0.4) / count($ws), $acc + 0.15 + ($i + 1) * ($len - 0.4) / count($ws), $w];
            }
            $acc += $len;
        }
        [$texts] = nar_step_texts($stepDemo['scenes'], $stepDemo['steps'], $times, 'full');
        foreach ($stepDemo['scenes'] as $k => $scn) {
            if ($scn['callout'] !== '') {
                $texts[] = ['id' => "co$k", 'text' => $scn['callout'], 's' => $times[$k][0] + 0.15, 'e' => $times[$k][1] - 0.1, 'x' => 0.5, 'y' => 0.2,
                    'font' => 'archivo-black', 'size' => 88, 'bold' => false, 'weight' => 400, 'italic' => false, 'underline' => false, 'spacing' => 0,
                    'align' => 'center', 'color' => '#111111', 'opacity' => 100, 'stroke' => '#000000', 'stroke_w' => 0, 'bg' => '#FFD400', 'bg_opacity' => 100,
                    'anim' => ['in' => 'pop', 'out' => 'fade', 'din' => 0.35, 'dout' => 0.25]];
            }
        }
        $texts = array_map(fn($t) => ['anim' => anim_sanitize($t['anim'])] + $t, $texts);
        $style = sub_style_clean(nar_step_sub_style() + ['pos' => 0.71]);
        $chunks = array_map(fn($l) => array_map(fn($w) => [$w['s'], $w['e'], $w['w']], $l['words']), sub_words_to_lines($words, 3));
        file_put_contents("$tmp/$id.ass", build_ass_lines($chunks, $style, 'full', ['enabled' => false], $total, $texts));
        sh_exec(sh_arg(FFMPEG_FULL) . ' -hide_banner -loglevel error -y -i ' . sh_arg($joined) . ' -vf ' . sh_arg('ass=filename=' . ff_path("$tmp/$id.ass") . ':fontsdir=' . ff_path(SUB_FONTS_DIR))
            . ' -an -c:v libx264 -preset slow -crf 24 -pix_fmt yuv420p -movflags +faststart ' . sh_arg("$dir/$id.mp4"), $o, $code);
        if ($code !== 0) {
            fwrite(STDERR, "Gagal render $id: " . implode("\n", $o) . "\n");
            exit(1);
        }
        sh_exec(sh_arg(FFMPEG) . ' -hide_banner -loglevel error -y -ss ' . sprintf('%.2f', $times[1][0] + 1.2) . ' -i ' . sh_arg("$dir/$id.mp4") . ' -frames:v 1 -q:v 4 ' . sh_arg("$dir/$id.jpg"));
        @chmod("$dir/$id.mp4", 0666);
        @chmod("$dir/$id.jpg", 0666);
        printf("%s: %.1f dtk, %d shot, %.0f KB\n", $id, $total, count($plan), filesize("$dir/$id.mp4") / 1024);
        continue;
    }

    // Teks: subtitle per kalimat (dibagi rata sepanjang video) + label kuning (style dengan callout)
    $ovl = [];
    $per = $total / count($lines);
    foreach ($lines as $i => [$sub, $callout]) {
        $png = "$tmp/{$id}_sub$i.png";
        pv_text_png($png, $sub, $id === 'berita' ? 'big' : 'small');
        $ovl[] = [$png, $i * $per + 0.05, ($i + 1) * $per - 0.05, $id === 'berita' ? 0.64 : 0.72];
        if ($sty['callout'] && $callout !== '') {
            $png = "$tmp/{$id}_co$i.png";
            pv_label_png($png, $callout);
            $ovl[] = [$png, $i * $per + 0.25, ($i + 1) * $per - 0.15, 0.2];
        }
    }
    $in = ' -i ' . sh_arg($joined);
    $fc = [];
    $prev = '[0:v]';
    foreach ($ovl as $j => [$png, $a, $b, $y]) {
        $in .= ' -i ' . sh_arg($png);
        $lbl = $j === count($ovl) - 1 ? '[v]' : "[o$j]";
        $fc[] = sprintf("%s[%d:v]overlay=x=(W-w)/2:y=H*%.2f-h/2:enable='between(t,%.2f,%.2f)'%s", $prev, $j + 1, $y, $a, $b, $lbl);
        $prev = $lbl;
    }
    sh_exec(sh_arg(FFMPEG) . ' -hide_banner -loglevel error -y' . $in . ' -filter_complex ' . sh_arg(implode(';', $fc))
        . " -map '[v]' -an -c:v libx264 -preset slow -crf 24 -pix_fmt yuv420p -movflags +faststart " . sh_arg("$dir/$id.mp4"), $o, $code);
    sh_exec(sh_arg(FFMPEG) . ' -hide_banner -loglevel error -y -ss ' . sprintf('%.2f', $per * 0.5) . ' -i ' . sh_arg("$dir/$id.mp4") . ' -frames:v 1 -q:v 4 ' . sh_arg("$dir/$id.jpg"));
    @chmod("$dir/$id.mp4", 0666);
    @chmod("$dir/$id.jpg", 0666);
    printf("%s: %.1f dtk, %d shot, %.0f KB\n", $id, $total, count($plan), filesize("$dir/$id.mp4") / 1024);
}
sh_exec('rm -rf ' . sh_arg($tmp));

/** Subtitle putih bergaris hitam (PNG transparan), dibungkus maks. 2 baris. */
function pv_text_png(string $out, string $text, string $size): void
{
    $font = APP_DIR . '/assets/fonts/' . ($size === 'big' ? 'archivo-black.ttf' : 'anton.ttf');
    $pt = $size === 'big' ? 25 : 24;
    if ($size === 'big') {
        $text = mb_strtoupper($text);
    }
    $lines = pv_wrap($text, $font, $pt, PV_W - 70);
    $lh = (int) ($pt * 1.45);
    $im = imagecreatetruecolor(PV_W, $lh * count($lines) + 20);
    imagesavealpha($im, true);
    imagefill($im, 0, 0, imagecolorallocatealpha($im, 0, 0, 0, 127));
    $white = imagecolorallocate($im, 255, 255, 255);
    $black = imagecolorallocate($im, 0, 0, 0);
    foreach ($lines as $i => $l) {
        $bb = imagettfbbox($pt, 0, $font, $l);
        $x = (int) ((PV_W - ($bb[2] - $bb[0])) / 2);
        $y = 10 + $lh * $i + $pt + 4;
        $s = $size === 'big' ? 3 : 2;
        for ($dx = -$s; $dx <= $s; $dx++) {
            for ($dy = -$s; $dy <= $s; $dy++) {
                imagettftext($im, $pt, 0, $x + $dx, $y + $dy, $black, $font, $l);
            }
        }
        imagettftext($im, $pt, 0, $x, $y, $white, $font, $l);
    }
    imagepng($im, $out);
}

/** Label kuning (seperti callout di editor). */
function pv_label_png(string $out, string $text): void
{
    $font = APP_DIR . '/assets/fonts/archivo-black.ttf';
    $pt = 30;
    $bb = imagettfbbox($pt, 0, $font, $text);
    [$w, $h] = [$bb[2] - $bb[0] + 36, $pt + 28];
    $im = imagecreatetruecolor($w, $h);
    imagefill($im, 0, 0, imagecolorallocate($im, 0xFF, 0xD4, 0x00));
    imagettftext($im, $pt, 0, 18, $pt + 13, imagecolorallocate($im, 0x11, 0x11, 0x11), $font, $text);
    imagepng($im, $out);
}

function pv_wrap(string $text, string $font, int $pt, int $max): array
{
    $out = [];
    $cur = '';
    foreach (explode(' ', $text) as $w) {
        $try = trim("$cur $w");
        $bb = imagettfbbox($pt, 0, $font, $try);
        if ($bb[2] - $bb[0] > $max && $cur !== '') {
            $out[] = $cur;
            $cur = $w;
        } else {
            $cur = $try;
        }
    }
    return array_merge($out, [$cur]);
}
