<?php
// Data editor clip ("resep edit"): disiapkan sekali per clip proyek, lalu dipakai editor & render.
// Fungsi run(), error_from(), probe(), class Cancelled dari worker.php; clip_streams() dll dari clip.php.

require_once __DIR__ . '/source.php';
require_once __DIR__ . '/subtitles.php';
require_once __DIR__ . '/kinetic.php';
require_once __DIR__ . '/hook_intro.php';

define('OVERLAY_DIR', DATA_DIR . '/previews/overlays'); // gambar overlay / lower third unggahan user
define('MUSIC_DIR', DATA_DIR . '/previews/music');       // pustaka musik (dipakai ulang di semua proyek)
define('SFX_DIR', DATA_DIR . '/previews/sfx');           // pustaka sound effect: bawaan (tools/sfx_gen.py) + unggahan user
const OVERLAY_MARGIN = 115;

/**
 * Efek transisi overlay (panel Efek). Dibuat prosedural, tanpa file video:
 * - leak  : beberapa gumpalan cahaya berwarna yang bergerak, dicampur ke video dengan mode screen
 * - flash : kilatan putih (mode screen)
 * - dip   : fade ke hitam lalu kembali
 * - sweep : pita cahaya miring yang menyapu layar (angle = arah, radian)
 * - anamorphic : garis flare horizontal ala lensa anamorphic + inti, halo & ghost
 * - glow  : video diberi cahaya lembut (bloom) dari salinan blur-nya
 * - zoom  : gerak kamera (amt = perbesaran maks. di intensitas 100%), mode: punch (cepat masuk lalu kembali), hold (masuk lalu
 *           bertahan, lepas halus di akhir), out (mulai dekat lalu mundur), push (maju pelan sepanjang efek). Titik fokus per efek: fx, fy.
 *   shake: guncangan kamera yang mereda; vignette: tepi layar menggelap
 * blobs: [x0, y0, x1, y1, radius, R, G, B] — posisi awal/akhir & radius dalam pecahan lebar layar.
 * color: [R, G, B] untuk flash, sweep & anamorphic.
 * Rumus yang sama dipakai preview di editor (drawEffects) supaya hasil render sama.
 */
const EFFECT_PRESETS = [
    'leak_warm' => ['label' => 'Light Leak Hangat', 'kind' => 'leak', 'dur' => 1.6, 'blobs' => [
        [-0.25, 0.2, 0.85, 0.38, 0.55, 255, 110, 25], [1.2, 0.72, 0.25, 0.52, 0.5, 255, 185, 60], [0.45, 1.15, 0.65, 0.68, 0.42, 255, 55, 85]]],
    'leak_gold' => ['label' => 'Light Leak Emas', 'kind' => 'leak', 'dur' => 1.6, 'blobs' => [
        [1.2, 0.15, 0.2, 0.42, 0.6, 255, 205, 90], [-0.2, 0.8, 0.7, 0.55, 0.5, 255, 150, 40], [0.5, -0.15, 0.5, 0.3, 0.4, 255, 235, 170]]],
    'leak_cool' => ['label' => 'Light Leak Dingin', 'kind' => 'leak', 'dur' => 1.6, 'blobs' => [
        [-0.2, 0.3, 0.9, 0.45, 0.55, 70, 130, 255], [1.2, 0.8, 0.3, 0.55, 0.5, 170, 90, 255], [0.5, 1.15, 0.55, 0.7, 0.42, 40, 215, 255]]],
    'leak_pink' => ['label' => 'Light Leak Pink', 'kind' => 'leak', 'dur' => 1.6, 'blobs' => [
        [1.2, 0.25, 0.15, 0.4, 0.55, 255, 70, 160], [-0.2, 0.75, 0.75, 0.6, 0.5, 255, 120, 90], [0.5, 1.15, 0.45, 0.65, 0.4, 200, 80, 255]]],
    'leak_sunset' => ['label' => 'Light Leak Senja', 'kind' => 'leak', 'dur' => 1.8, 'blobs' => [
        [-0.3, 0.1, 0.9, 0.5, 0.6, 255, 95, 40], [1.25, 0.62, 0.2, 0.32, 0.55, 230, 45, 140], [0.4, 1.2, 0.6, 0.78, 0.45, 255, 170, 60]]],
    'leak_prism' => ['label' => 'Prisma', 'kind' => 'leak', 'dur' => 1.4, 'blobs' => [
        [-0.35, 0.25, 0.65, 0.35, 0.3, 255, 40, 80], [-0.25, 0.35, 0.8, 0.45, 0.3, 255, 190, 40], [-0.15, 0.45, 0.95, 0.55, 0.3, 60, 220, 120],
        [-0.05, 0.55, 1.1, 0.65, 0.3, 60, 120, 255], [0.05, 0.65, 1.25, 0.75, 0.3, 170, 70, 255]]],
    'bokeh' => ['label' => 'Bokeh Emas', 'kind' => 'leak', 'dur' => 2.2, 'blobs' => [
        [0.2, 0.25, 0.3, 0.15, 0.09, 255, 200, 110], [0.75, 0.35, 0.68, 0.22, 0.12, 255, 170, 80], [0.4, 0.7, 0.48, 0.58, 0.1, 255, 220, 150],
        [0.85, 0.8, 0.8, 0.68, 0.08, 255, 190, 100], [0.1, 0.85, 0.18, 0.72, 0.11, 255, 160, 70], [0.55, 0.12, 0.6, 0.04, 0.07, 255, 230, 170]]],
    'sweep' => ['label' => 'Light Sweep', 'kind' => 'sweep', 'dur' => 1.2, 'color' => [255, 236, 200], 'angle' => 0.45],
    'sweep_cool' => ['label' => 'Kilau Biru', 'kind' => 'sweep', 'dur' => 1.2, 'color' => [160, 210, 255], 'angle' => -0.45],
    'flare_blue' => ['label' => 'Anamorphic Flare', 'kind' => 'anamorphic', 'dur' => 1.6, 'color' => [70, 150, 255]],
    'flare_gold' => ['label' => 'Flare Emas', 'kind' => 'anamorphic', 'dur' => 1.6, 'color' => [255, 165, 55]],
    'glow' => ['label' => 'Glow Lembut', 'kind' => 'glow', 'dur' => 1.5],
    'flash' => ['label' => 'Flash Putih', 'kind' => 'flash', 'dur' => 0.6, 'color' => [255, 255, 255]],
    'flash_warm' => ['label' => 'Flash Hangat', 'kind' => 'flash', 'dur' => 0.6, 'color' => [255, 196, 135]],
    'dip' => ['label' => 'Fade Hitam', 'kind' => 'dip', 'dur' => 0.8],
    'zoom' => ['label' => 'Zoom Punch', 'kind' => 'zoom', 'mode' => 'punch', 'amt' => 0.18, 'dur' => 0.6],
    'zoom_hold' => ['label' => 'Zoom In Tahan', 'kind' => 'zoom', 'mode' => 'hold', 'amt' => 0.2, 'dur' => 2.0],
    'zoom_out' => ['label' => 'Zoom Out', 'kind' => 'zoom', 'mode' => 'out', 'amt' => 0.22, 'dur' => 0.8],
    'zoom_push' => ['label' => 'Push-in Pelan', 'kind' => 'zoom', 'mode' => 'push', 'amt' => 0.12, 'dur' => 4.0],
    'shake' => ['label' => 'Guncangan', 'kind' => 'shake', 'dur' => 0.5],
    'vignette' => ['label' => 'Vignette', 'kind' => 'vignette', 'dur' => 2],
    // Filter (color grading): eq = [kecerahan, kontras, saturasi], tint = [R, G, B, kekuatan] dicampur mode soft light.
    // dur 0 = otomatis sepanjang clip saat ditambahkan.
    // mul = pengali kecerahan RGB (redup tanpa menghancurkan detail gelap), k = intensitas bawaan (%)
    'grade_moody' => ['label' => 'Dark Moody', 'kind' => 'grade', 'dur' => 0, 'mul' => 0.58, 'eq' => [0.0, 1.06, 0.4], 'tint' => [18, 22, 30, 0.25], 'k' => 100],
    'grade_mono' => ['label' => 'Dark Mono', 'kind' => 'grade', 'dur' => 0, 'mul' => 0.56, 'eq' => [0.0, 1.1, 0.0], 'tint' => null, 'k' => 100],
    'grade_dark' => ['label' => 'Dark', 'kind' => 'grade', 'dur' => 0, 'eq' => [-0.06, 1.15, 0.82], 'tint' => [20, 32, 64, 0.35]],
    'grade_warm' => ['label' => 'Warm', 'kind' => 'grade', 'dur' => 0, 'eq' => [0.0, 1.05, 1.1], 'tint' => [255, 150, 60, 0.4]],
    'grade_cold' => ['label' => 'Cold', 'kind' => 'grade', 'dur' => 0, 'eq' => [0.0, 1.05, 0.92], 'tint' => [70, 140, 255, 0.4]],
    'grade_cine' => ['label' => 'Cinematic', 'kind' => 'grade', 'dur' => 0, 'eq' => [-0.02, 1.12, 1.08], 'tint' => [0, 150, 165, 0.3]],
    'grade_vintage' => ['label' => 'Vintage', 'kind' => 'grade', 'dur' => 0, 'eq' => [0.02, 0.92, 0.7], 'tint' => [235, 190, 120, 0.45]],
    'grade_fade' => ['label' => 'Fade', 'kind' => 'grade', 'dur' => 0, 'eq' => [0.05, 0.84, 0.85], 'tint' => null],
    'grade_vivid' => ['label' => 'Vivid', 'kind' => 'grade', 'dur' => 0, 'eq' => [0.02, 1.08, 1.4], 'tint' => null],
    'grade_bw' => ['label' => 'Hitam Putih', 'kind' => 'grade', 'dur' => 0, 'eq' => [0.0, 1.12, 0.0], 'tint' => null],
];

/** Rasio bingkai video (lebar / tinggi) di layar 1080x1920; selain "full", video berada di tengah layar hitam (atau background blur). */
const FRAME_RATIOS = ['full' => 9 / 16, '1:1' => 1.0, '4:5' => 0.8, '3:4' => 0.75, '4:3' => 4 / 3, '16:9' => 16 / 9];

/** Overlay gelap di area video: sisi gelap (gradasi memudar ke arah tengah) atau full (rata). */
const FRAME_DARK_SIDES = ['none', 'left', 'right', 'top', 'bottom', 'full'];
/** Panjang gradasi overlay gelap, bagian dari lebar / tinggi area video (sama dengan DARK_SPAN di editor.php). */
const FRAME_DARK_SPAN = 0.7;

/** Geometri bingkai: [rasio, tinggi area video, y atas, radius sudut, layout aktif?] */
function frame_geom(array $edit): array
{
    $f = ($edit['layout'] ?? '') === 'gaming' ? [] : ($edit['frame'] ?? []); // streaming game selalu layar penuh
    $ratio = ($edit['layout'] ?? '') === 'letterbox' && empty($f['ratio']) ? '3:4' : ($f['ratio'] ?? 'full');
    $ratio = $ratio === 'split' ? 'full' : $ratio; // split screen selalu layar penuh
    if ($ratio === 'mix') {
        // Split mix: area video = panel atas, panel bawah diisi media user (lihat mix_graph di clip.php)
        $h = split_top($edit);
        $r = (int) ($f['radius'] ?? 0);
        return [1080 / $h, $h, 0, $r, true];
    }
    if ($ratio === 'mix3') {
        // Split 3: clip di salah satu dari 3 panel 640 px (atas / tengah / bawah), dua panel lain media user (mix_graph di clip.php)
        $y0 = (MIX3_POS[$f['mix3']['pos'] ?? 'mid'] ?? 1) * MIX3_H;
        return [1080 / MIX3_H, MIX3_H, $y0, (int) ($f['radius'] ?? 0), true];
    }
    $a = FRAME_RATIOS[$ratio] ?? 9 / 16;
    $h = $ratio === 'full' ? 1920 : (int) round(1080 / $a / 2) * 2;
    $r = (int) ($f['radius'] ?? 0);
    return [$a, $h, (int) ((1920 - $h) / 2), $r, $ratio !== 'full' || $r > 0];
}

/** Masker PNG 1080x1920: hitam di luar area video bersudut membulat, transparan di dalamnya (dibuat sekali per ukuran). */
function frame_mask(array $edit): ?string
{
    [, $h, $y0, $r, $on] = frame_geom($edit);
    if (!$on) {
        return null;
    }
    $dir = TMP_DIR . '/masks';
    if (!is_dir($dir)) {
        @mkdir($dir, 0777, true);
    }
    $file = "$dir/frame_{$h}_{$y0}_{$r}.png";   // y0: panel clip Split 3 bisa di atas / tengah / bawah
    if (!is_file($file)) {
        $y1 = $y0 + $h - 1;
        $d = "hypot(max(0,max($r-X,X-(1079-$r))),max(0,max($y0+$r-Y,Y-($y1-$r))))";
        $a = $r > 0 ? "if(between(Y,$y0,$y1),clip(($d-$r+0.5)*255,0,255),255)" : "if(between(Y,$y0,$y1),0,255)";
        sh_out(sh_arg(FFMPEG) . ' -hide_banner -loglevel error -y -f lavfi -i color=c=black:s=1080x1920:d=1 -frames:v 1 -vf '
            . sh_arg("format=rgba,geq=r=0:g=0:b=0:a='$a'") . ' ' . sh_arg($file));
        @chmod($file, 0666);
    }
    return is_file($file) ? $file : null;
}

function frame_dark_sanitize($d): array
{
    $d = is_array($d) ? $d : [];
    return ['side' => in_array($d['side'] ?? '', FRAME_DARK_SIDES, true) ? $d['side'] : 'none',
        'op' => (int) max(0, min(100, (int) ($d['op'] ?? 60)))];
}

/** PNG 1080x1920 overlay gelap: hitam dengan alpha gradasi di dalam area video (sudut membulat ikut), transparan di luar. */
function frame_dark(array $edit): ?string
{
    if (($edit['layout'] ?? '') === 'gaming') {
        return null;
    }
    $d = frame_dark_sanitize($edit['frame']['dark'] ?? null);
    if ($d['side'] === 'none' || $d['op'] <= 0) {
        return null;
    }
    [, $h, $y0, $r] = frame_geom($edit);
    $dir = TMP_DIR . '/masks';
    if (!is_dir($dir)) {
        @mkdir($dir, 0777, true);
    }
    $file = "$dir/dark_{$d['side']}_{$d['op']}_{$h}_{$y0}_{$r}.png";
    if (!is_file($file)) {
        $y1 = $y0 + $h - 1;
        $A = round($d['op'] * 2.55, 2);
        $Lx = round(1080 * FRAME_DARK_SPAN, 2);
        $Ly = round($h * FRAME_DARK_SPAN, 2);
        $v = match ($d['side']) {
            'left' => "$A*clip(1-X/$Lx,0,1)",
            'right' => "$A*clip(1-(1080-X)/$Lx,0,1)",
            'top' => "$A*clip(1-(Y-$y0)/$Ly,0,1)",
            'bottom' => "$A*clip(1-($y0+$h-Y)/$Ly,0,1)",
            default => "$A",
        };
        $c = "hypot(max(0,max($r-X,X-(1079-$r))),max(0,max($y0+$r-Y,Y-($y1-$r))))";
        $in = $r > 0 ? "between(Y,$y0,$y1)*lte($c,$r)" : "between(Y,$y0,$y1)";
        sh_out(sh_arg(FFMPEG) . ' -hide_banner -loglevel error -y -f lavfi -i color=c=black:s=1080x1920:d=1 -frames:v 1 -vf '
            . sh_arg("format=rgba,geq=r=0:g=0:b=0:a='if($in,$v,0)'") . ' ' . sh_arg($file));
        @chmod($file, 0666);
    }
    return is_file($file) ? $file : null;
}

/**
 * Clip film: isi awal resep editor dari pengaturan halaman Clip film — rasio bingkai, footage hook di awal (volume sendiri),
 * transisi Light leak ke clip utama + SFX whoosh di sambungannya. Kosong untuk clip biasa.
 */
function film_edit_extras($film, float $t0 = 0, float $t1 = 0): array
{
    if (!is_array($film)) {
        return [];
    }
    // Clip film: tanpa deteksi pembicara, visual dipotong di tengah sesuai layout (bisa diubah di menu Layout editor)
    $out = ['follow' => false];
    $ratio = (string) ($film['ratio'] ?? 'full');
    if (isset(FRAME_RATIOS[$ratio])) {
        $out['frame'] = ['ratio' => $ratio, 'radius' => 0, 'bg' => ($film['bg'] ?? '') === 'solid' ? 'solid' : 'blur'];
    }
    // Suara asli footage clip: track Musik sendiri (waktu sama dengan video sumber) supaya volumenya bisa diatur di editor
    $amb = $film['ambience'] ?? null;
    if (is_array($amb) && music_file_ok($amb['file'] ?? null) && $t1 > $t0) {
        $out['music'] = [['id' => 'amb' . substr(sha1($amb['file'] . $t0), 0, 6), 'file' => $amb['file'], 'name' => 'Suara footage clip',
            'dur' => (float) $amb['dur'], 's' => round($t0, 3), 'e' => round(min($t1, (float) $amb['dur']), 3), 'off' => round($t0, 3),
            'vol' => (int) max(0, min(100, (int) ($amb['vol'] ?? 20))), 'fin' => 0, 'fout' => 0.3, 'kf' => [], 'role' => 'ambience']];
    }
    // Clip artikel: musik latar dari pustaka, teks callout angka per scene, SFX swoosh di pergantian scene
    $bgm = $film['bgm'] ?? null;
    if (is_array($bgm) && music_file_ok($bgm['file'] ?? null) && $t1 > $t0) {
        $out['music'][] = ['id' => 'bgm' . substr(sha1($bgm['file'] . $t0), 0, 6), 'file' => $bgm['file'], 'name' => mb_substr((string) ($bgm['name'] ?? 'Musik'), 0, 80),
            'dur' => (float) $bgm['dur'], 's' => round($t0, 3), 'e' => round(min($t1, $t0 + (float) $bgm['dur']), 3), 'off' => 0,
            'vol' => (int) max(0, min(100, (int) ($bgm['vol'] ?? 15))), 'fin' => 0.5, 'fout' => 1.5, 'kf' => []];
    }
    foreach (array_slice((array) ($film['texts'] ?? []), 0, 60) as $tx) {
        if (is_array($tx) && trim((string) ($tx['text'] ?? '')) !== '') {
            $out['texts'][] = ['anim' => anim_sanitize($tx['anim'] ?? null)] + $tx;
        }
    }
    $lib = null;
    foreach (array_slice((array) ($film['cut_sfx'] ?? []), 0, 40) as $k => $x) {
        $lib ??= array_column(sfx_library(), null, 'file');
        if (isset($lib[$x['file'] ?? ''])) {
            $out['sfx'][] = ['id' => 'cs' . $k . substr(sha1($x['file'] . $x['at']), 0, 4), 'file' => $x['file'], 'name' => $lib[$x['file']]['name'],
                'dur' => (float) $lib[$x['file']]['dur'], 'ref' => 'main', 'at' => round(max($t0, (float) $x['at']), 3), 'vol' => (int) ($x['vol'] ?? 50)];
        }
    }
    // Clip narasi: tiap footage jadi lapisan video sendiri di track Media (bisa dipilih, digeser, diperbesar / diperkecil, dihapus)
    foreach (array_slice((array) ($film['layers'] ?? []), 0, 150) as $L) {
        if (is_array($L) && media_video_ok($L['file'] ?? null)) {
            $out['media'][] = ['video' => true, 'gfx' => null, 'opacity' => 100, 'anim' => anim_sanitize($L['anim'] ?? null), 'main' => true] + $L;
        }
    }
    $h = $film['hook'] ?? null;
    if (is_array($h) && footage_file_ok($h['file'] ?? null)) {
        $fid = 'hook' . substr(sha1($h['file']), 0, 6);
        $dur = round(max(0.5, min(3.5, (float) ($h['dur'] ?? 3.5))), 3); // seperti hook: maks. 3,5 detik lalu langsung transisi
        $out['footage'] = [['id' => $fid, 'file' => $h['file'], 'name' => mb_substr((string) ($h['name'] ?? 'Footage hook'), 0, 80), 'kind' => 'video',
            'pos' => 'pre', 'dur' => $dur, 'vol' => (int) max(0, min(200, (int) ($h['vol'] ?? 100))), 'role' => 'hook']];
        $td = 0.8;
        $out['transitions'] = ['main' => ['type' => 'leak', 'dur' => $td]];
        // SFX sambungan (bawaan whoosh, bisa dipilih di halaman Clip film): puncak suaranya jatuh di tengah transisi = ujung footage hook
        $want = (string) ($film['tr_sfx'] ?? 'whoosh');
        $lib = $want !== 'none' ? current(array_filter(sfx_library(), fn($x) => $x['file'] === "$want.wav")) : null;
        if ($lib) {
            $out['sfx'] = [['id' => 'trsfx' . substr(sha1($h['file']), 0, 4), 'file' => $lib['file'], 'name' => $lib['name'], 'dur' => (float) $lib['dur'],
                'ref' => $fid, 'at' => round(max(0, $dur - (float) ($lib['peak'] ?? 0)), 3), 'vol' => 100]];
        }
    }
    return $out;
}

/** Template transisi antar footage / clip: label & nama transisi xfade ffmpeg. */
const TRANSITION_PRESETS = [
    'fade' => ['label' => 'Fade', 'xf' => 'fade'],
    'fadeblack' => ['label' => 'Fade hitam', 'xf' => 'fadeblack'],
    'fadewhite' => ['label' => 'Fade putih', 'xf' => 'fadewhite'],
    'slideleft' => ['label' => 'Geser kiri', 'xf' => 'slideleft'],
    'slideright' => ['label' => 'Geser kanan', 'xf' => 'slideright'],
    'wipeleft' => ['label' => 'Wipe', 'xf' => 'wipeleft'],
    'circleopen' => ['label' => 'Lingkaran', 'xf' => 'circleopen'],
    'zoomin' => ['label' => 'Zoom', 'xf' => 'zoomin'],
    // Crossfade + kilatan cahaya hangat (gumpalan EFFECT_PRESETS['leak_warm'], mode screen) yang memuncak di tengah transisi
    'leak' => ['label' => 'Light leak', 'xf' => 'leak'],
    // Bukan xfade: gumpalan kertas lalu robek membuka item berikutnya (aset tools/paper_tear.py, durasi tetap)
    'paper' => ['label' => 'Kertas robek', 'xf' => 'paper'],
];

/*
 * Animasi opening di detik pertama video (menu Transisi → Opening). Sama dengan OPENINGS / openingAt() di editor.
 * bars: shape hitam atas-bawah membuka secara vertikal ('open' = terbuka penuh, 'letter' = berhenti sebagai letterbox lalu hilang)
 * zoom: skala awal yang mengecil ke 1 (zoom out), fade: muncul dari hitam. ease: kurva gerak.
 */
const OPENING_PRESETS = [
    'cine_open' => ['label' => 'Cinematic buka', 'cat' => 'cine', 'dur' => 1.2, 'ease' => 'inout', 'bars' => 'open'],
    'cine_fast' => ['label' => 'Cinematic cepat', 'cat' => 'cine', 'dur' => 0.6, 'ease' => 'out3', 'bars' => 'open'],
    'cine_letter' => ['label' => 'Letterbox', 'cat' => 'cine', 'dur' => 2.4, 'ease' => 'inout', 'bars' => 'letter'],
    'cine_zoom' => ['label' => 'Cinematic + zoom', 'cat' => 'cine', 'dur' => 1.6, 'ease' => 'inout', 'bars' => 'open', 'zoom' => 1.25],
    'zoom_fast' => ['label' => 'Zoom out cepat', 'cat' => 'zoom', 'dur' => 0.5, 'ease' => 'out3', 'zoom' => 1.35],
    'zoom_smooth' => ['label' => 'Zoom out halus', 'cat' => 'zoom', 'dur' => 1.4, 'ease' => 'inout', 'zoom' => 1.2],
    'zoom_punch' => ['label' => 'Zoom out punch', 'cat' => 'zoom', 'dur' => 0.35, 'ease' => 'out4', 'zoom' => 1.6],
    'zoom_slow' => ['label' => 'Zoom out pelan', 'cat' => 'zoom', 'dur' => 3.0, 'ease' => 'out2', 'zoom' => 1.12],
    'fade_black' => ['label' => 'Fade dari hitam', 'cat' => 'fade', 'dur' => 0.8, 'ease' => 'inout', 'fade' => true],
];
const OPENING_LETTERBOX = 0.12; // tebal tiap bar letterbox (bagian dari tinggi layar)

/** Kurva gerak opening sebagai ekspresi ffmpeg dari progres $p (0..1). Sama dengan OP_EASE di editor. */
function opening_ease(string $ease, string $p): string
{
    return match ($ease) {
        'out2' => "(1-pow(1-($p),2))",
        'out3' => "(1-pow(1-($p),3))",
        'out4' => "(1-pow(1-($p),4))",
        default => "(($p)*($p)*(3-2*($p)))",
    };
}

/**
 * Filtergraph opening dari label [$in] ke [$out] (t=0 = awal video). Zoom memakai perspective (posisi sub-piksel, halus),
 * bar hitam memakai overlay kotak hitam yang bergeser. Semua filter mati setelah durasi opening, jadi sisa video tidak tersentuh.
 */
function opening_graph(array $op, string $in, string $out, float $fps): string
{
    $pr = OPENING_PRESETS[$op['type']];
    $D = sprintf('%.3f', $op['dur']);
    $en = "enable='lt(t,$D)'";
    $parts = [];
    $cur = $in;
    if (!empty($pr['zoom'])) {
        // Progres dari nomor frame (perspective tidak punya variabel waktu)
        $e = opening_ease($pr['ease'], sprintf('clip(in/%.4f/%s,0,1)', $fps ?: 30, $D));
        $z = sprintf('(%.4f-%.4f*%s)', $pr['zoom'], $pr['zoom'] - 1, $e);
        $c = fn($axis, $sign) => "'$axis/2{$sign}$axis/2/$z'";
        $parts[] = "[$cur]perspective=x0={$c('W', '-')}:y0={$c('H', '-')}:x1={$c('W', '+')}:y1={$c('H', '-')}"
            . ":x2={$c('W', '-')}:y2={$c('H', '+')}:x3={$c('W', '+')}:y3={$c('H', '+')}:interpolation=cubic:eval=frame:{$en}[opz]";
        $cur = 'opz';
    }
    if (!empty($pr['bars'])) {
        // C = bagian layar yang masih tertutup di tiap sisi (0,5 = tertutup penuh)
        $p = "clip(t/$D,0,1)";
        $L = OPENING_LETTERBOX;
        $C = $pr['bars'] === 'letter'
            ? sprintf('if(lt(%1$s,0.45),0.5-%2$.3f*%3$s,if(lt(%1$s,0.75),%4$.3f,%4$.3f*(1-%5$s)))', $p, 0.5 - $L,
                opening_ease($pr['ease'], "$p/0.45"), $L, opening_ease($pr['ease'], "($p-0.75)/0.25"))
            : '0.5*(1-' . opening_ease($pr['ease'], $p) . ')';
        $parts[] = sprintf('color=c=black:s=4096x4096:r=%.4f:d=%.3f,format=yuv420p,split[opb1][opb2]', $fps ?: 30, $op['dur'] + 0.1);
        $parts[] = "[$cur][opb1]overlay=x=0:y='$C*H-h':eof_action=pass:{$en}[opt]";
        $parts[] = "[opt][opb2]overlay=x=0:y='H-$C*H':eof_action=pass:{$en}[opbars]";
        $cur = 'opbars';
    }
    if (!empty($pr['fade'])) {
        $parts[] = "[$cur]fade=t=in:st=0:d={$D}[opf]";
        $cur = 'opf';
    }
    $parts[] = "[$cur]format=yuv420p[$out]";
    return implode(";\n", $parts);
}

/** Tambahkan opening di ujung filtergraph yang keluarannya [v]. */
function graph_with_opening(string $graph, ?array $op, float $fps): string
{
    $g = rtrim($graph);
    if (!$op || !isset(OPENING_PRESETS[$op['type'] ?? '']) || !str_ends_with($g, '[v]')) {
        return $graph;
    }
    return substr($g, 0, -3) . "[vop0];\n" . opening_graph($op, 'vop0', 'v', $fps);
}

/** Ekspresi ffmpeg (waktu lokal $v, durasi $d) untuk kurva intensitas efek. Sama dengan fxEnv() di editor. */
function effect_env_expr(string $kind, float $d, string $v = 'T'): string
{
    $p = "min(1,max(0,$v/$d))";
    return match ($kind) {
        'leak', 'sweep', 'anamorphic', 'glow' => "sin(PI*$p)",
        'flash' => "if(lt($p,0.3),$p/0.3,(1-$p)/0.7)",
        'zoom' => "if(lt($p,0.3),sin($p/0.3*PI/2),cos(($p-0.3)/0.7*PI/2))",
        'shake' => "(1-$p)",
        default => "min(1,2.5*min($p,1-$p))",
    };
}

/** Kurva gerak zoom (0 = normal, 1 = perbesaran penuh) menurut mode preset; waktu lokal $v detik, durasi $d. Sama dengan zoomEnv() di editor. */
function zoom_env_expr(array $pre, float $d, string $v = 't'): string
{
    $p = "min(1,max(0,$v/$d))";
    $T = "max(0,$v)";
    switch ($pre['mode'] ?? 'punch') {
        case 'hold':
            $a = round(min(0.35, $d * 0.35), 3);
            $r = round(min(0.25, $d * 0.2), 3);
            $h = round($d - $r, 3);
            return "if(lt($T,$a),sin($T/$a*PI/2),if(gt($T,$h),cos(min(1,($T-$h)/$r)*PI/2),1))";
        case 'out':
            return "pow(1-$p,3)";
        case 'push':
            return "(1-cos(PI*$p))/2";
    }
    return effect_env_expr('zoom', $d, $v);
}

/**
 * Cahaya sweep / anamorphic per piksel (koordinat x = X/W, y = Y/W dalam satuan lebar layar, P = progres 0..1).
 * Mengembalikan [bagian berwarna, bagian putih]. Rumus sama dengan lightTerms() di editor.
 */
function effect_light_terms(array $pre, string $P): array
{
    $f = fn($n) => sprintf('%.4f', $n);
    if ($pre['kind'] === 'sweep') {
        $c = cos($pre['angle']);
        $s = sin($pre['angle']);
        $us = [0, $c, 16 / 9 * $s, $c + 16 / 9 * $s];
        $u0 = min($us) - 0.3;
        $u1 = max($us) + 0.3;
        $q = "((X/W*{$f($c)}+Y/W*{$f($s)})-({$f($u0)}+{$f($u1 - $u0)}*$P))";
        $q = "($q*$q)";
        return ["(exp(-$q/0.01)+0.35*exp(-$q/0.1225))", "0.6*exp(-$q/0.0016)"];
    }
    $dx = "(X/W-(0.22+0.56*$P))";
    $dy = '(Y/W-0.7467)';
    $r2 = "($dx*$dx+$dy*$dy)";
    $gx = "(X/W-(0.78-0.56*$P))";
    $streak = "exp(-$dy*$dy/0.0002)*exp(-$dx*$dx/0.64)";
    $ghost = "exp(-($gx*$gx+($dy-0.06)*($dy-0.06))/0.0012)+0.6*exp(-($gx*$gx*2.2+($dy-0.12)*($dy-0.12))/0.004)";
    return ["($streak+0.35*exp(-$r2/0.09)+0.45*($ghost))", "(exp(-$r2/0.0025)+0.25*$streak)"];
} // jarak overlay posisi atas/bawah dari tepi layar (px pada tinggi 1920)

const EDIT_PAD = 10; // detik tambahan di kiri & kanan clip supaya trim bisa diperpanjang di editor

function edit_dir(string $pid): string
{
    $dir = STORAGE_DIR . "/projects/$pid";
    if (!is_dir($dir)) {
        @mkdir($dir, 0777, true);
        @chmod($dir, 0777); // umask Apache membuat folder 0755; buka supaya bisa dikelola dari luar Apache
    }
    return $dir;
}

function edit_path(string $pid, string $iid): string
{
    return edit_dir($pid) . "/$iid.json";
}

/** Tinggi video preview editor (proxy). 720p supaya preview 9:16 (potongan sempit video landscape) tetap tajam. */
const PROXY_H = 720;
const PROXY_ENC = ['-c:v h264_videotoolbox -b:v 3500k', '-c:v libx264 -preset veryfast -crf 22'];

function proxy_rel(string $pid, string $iid): string
{
    return "previews/proj_$pid/$iid.mp4";
}

function read_edit(string $pid, string $iid): ?array
{
    $data = json_decode((string) @file_get_contents(edit_path($pid, $iid)), true);
    return is_array($data) ? upgrade_layout($data) : null;
}

/**
 * Konsep layout baru: jenis clip (podcast / streaming game), toggle ikuti pembicara, dan layout bingkai
 * (rasio, split screen + rasio atas:bawah, background solid / blur). Resep lama dikonversi:
 * crop tengah → ikuti pembicara mati, background blur → bingkai 16:9 + background blur, letterbox → bingkai 3:4,
 * streaming game → jenis streaming game + split 70:30, split screen otomatis → split 50:50.
 */
function upgrade_layout(array $edit): array
{
    $l = (string) ($edit['layout'] ?? 'speaker');
    $f = is_array($edit['frame'] ?? null) ? $edit['frame'] : [];
    $ratio = $f['ratio'] ?? 'full';
    if ($l === 'blur') {
        $f['ratio'] = $ratio === 'full' ? '16:9' : $ratio;
        $f['bg'] = 'blur';
    } elseif ($l === 'letterbox' && $ratio === 'full') {
        $f['ratio'] = '3:4';
    } elseif ($l === 'crop_center') {
        $edit['follow'] = false;
    } elseif ($l === 'gaming' && $ratio !== 'split') {
        [$f['ratio'], $f['split'], $edit['kind']] = ['split', 70, 'gaming'];
    } elseif ($l === 'split' || ($ratio === 'split' && $l !== 'gaming' && ($edit['kind'] ?? '') !== 'gaming')) {
        // Split 2 orang versi lama (layout / bingkai Split di clip podcast) → layout Full + Auto split
        $f['ratio'] = 'full';
        $edit['split'] = ['enabled' => true] + (array) ($edit['split'] ?? []);
    }
    $edit['kind'] ??= $l === 'gaming' ? 'gaming' : 'podcast';
    $edit['frame'] = $f + ['ratio' => 'full', 'radius' => 0];
    // Bingkai "split" = Split game (gameplay atas + webcam bawah); "mix" = Split mix (clip atas + media user bawah)
    $edit['layout'] = $edit['frame']['ratio'] === 'split' ? 'gaming' : 'speaker';
    return $edit;
}

/** Split 3: tinggi tiap panel (3 panel sama tinggi) & posisi panel clip → urutan panel dari atas. */
const MIX3_H = 640;
const MIX3_POS = ['top' => 0, 'mid' => 1, 'bot' => 2];

/** Pilihan rasio split screen: persen tinggi panel atas (game / orang pertama). */
const SPLIT_RATIOS = [50, 40, 60, 30, 70];

/** Pilihan rasio Auto split 3 layar: persen tinggi panel atas : tengah : bawah (urutan pertama = bawaan, sama tinggi). */
const SPLIT3_RATIOS = ['33:33:33', '25:50:25', '40:30:30', '30:40:30', '30:30:40'];

/** Tinggi 3 panel Auto split 3 layar dalam px (genap, total 1920) dari kunci rasio. */
function split3_heights(string $key): array
{
    $w = array_map('intval', explode(':', in_array($key, SPLIT3_RATIOS, true) ? $key : SPLIT3_RATIOS[0]));
    $sum = array_sum($w);
    $a = (int) (round(1920 * $w[0] / $sum / 2) * 2);
    $b = (int) (round(1920 * $w[1] / $sum / 2) * 2);
    return [$a, $b, 1920 - $a - $b];
}

/** Tinggi panel atas split screen dalam px (dari 1920). */
function split_top(array $edit): int
{
    $p = (int) ($edit['frame']['split'] ?? 0);
    if (!in_array($p, SPLIT_RATIOS, true)) {
        $p = ($edit['layout'] ?? '') === 'gaming' ? 70 : 50;
    }
    return (int) (round(1920 * $p / 100 / 2) * 2);
}

function write_edit(string $pid, string $iid, array $edit): void
{
    $path = edit_path($pid, $iid);
    file_put_contents("$path.tmp", json_encode($edit, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    @chmod("$path.tmp", 0666);
    rename("$path.tmp", $path);
}

/** Gaya subtitle bawaan (Bold Kuning). pos = posisi bawah teks, pecahan tinggi layar dari atas. */
function default_sub_style(string $layout): array
{
    return [
        'size' => 98,
        'color' => '#FFFFFF',
        'highlight' => '#FFD400',
        'pos' => $layout === 'blur' ? 0.78 : 0.71,
        'uppercase' => true,
        'font' => 'arial-black',
    ];
}

/** Ubah kata [[s,e,w],...] (relatif) menjadi baris subtitle dengan waktu absolut. */
function words_to_lines(array $words, float $offset): array
{
    $lines = [];
    foreach (subtitle_chunks($words) as $chunk) {
        $ws = array_map(fn($w) => ['s' => round($w[0] + $offset, 3), 'e' => round($w[1] + $offset, 3), 'w' => $w[2]], $chunk);
        $lines[] = ['s' => $ws[0]['s'], 'e' => end($ws)['e'], 'words' => $ws];
    }
    return $lines;
}

/**
 * Unduh rentang video sebagai proxy 480p secara paralel (beberapa koneksi), lalu gabungkan.
 * Setiap bagian di-encode ulang dengan seek presisi, jadi sambungannya pas.
 */
function make_proxy_parallel(array $v, ?array $a, float $start, float $dur, string $out, string $tmpDir, string $cancelFlag): bool
{
    $n = (int) max(1, min(8, ceil($dur / 15)));
    $len = $dur / $n;
    $script = "#!/bin/sh\n";
    $list = '';
    // Hingga 8 bagian di-encode bersamaan: di NVIDIA memakai CPU (proxy 480p ringan) supaya tidak menghabiskan
    // jatah sesi NVENC GeForce yang dibutuhkan render
    $enc = IS_MAC ? PROXY_ENC[0] : PROXY_ENC[1];
    for ($k = 0; $k < $n; $k++) {
        $part = "$tmpDir/proxy_$k.mp4";
        @unlink($part);
        [$inputs, $vi, $ai] = clip_inputs($v, $a, $start + $k * $len);
        $amap = $ai !== null ? "-map $ai:a:0 -c:a aac -b:a 128k" : '-an';
        // Bagian terakhir dibiarkan sampai akhir rentang supaya tidak ada sisa karena pembulatan
        $t = $k === $n - 1 ? $dur - $k * $len : $len;
        $script .= sh_arg(FFMPEG) . ' -hide_banner -nostdin -y -loglevel error' . $inputs
            . ' -t ' . number_format($t, 3, '.', '') . " -map $vi:v:0 -vf scale=-2:" . PROXY_H . " -pix_fmt yuv420p $amap"
            . " $enc " . sh_arg($part) . " &\n";
        $list .= "file '" . str_replace("'", "'\\''", $part) . "'\n";
    }
    $script .= "wait\n";
    file_put_contents("$tmpDir/proxy.sh", $script);
    file_put_contents("$tmpDir/proxy_list.txt", $list);
    run('/bin/sh ' . sh_arg("$tmpDir/proxy.sh"), fn() => null, $cancelFlag, 300);
    clearstatcache();
    for ($k = 0; $k < $n; $k++) {
        if (!is_file("$tmpDir/proxy_$k.mp4") || filesize("$tmpDir/proxy_$k.mp4") === 0) {
            return false;
        }
    }
    [$code] = run(sh_arg(FFMPEG) . ' -hide_banner -nostdin -y -loglevel error -f concat -safe 0 -i '
        . sh_arg("$tmpDir/proxy_list.txt") . ' -c copy -movflags +faststart ' . sh_arg($out),
        fn() => null, $cancelFlag, 120);
    clearstatcache();
    return $code === 0 && is_file($out) && filesize($out) > 0;
}

/**
 * Pastikan resep edit clip tersedia. Dikunci per clip supaya job persiapan dan job render
 * tidak menyiapkan clip yang sama bersamaan; yang datang belakangan cukup menunggu hasilnya.
 */
function ensure_edit(string $jobId, array $job, string $cancelFlag): array
{
    $lockPath = edit_path($job['project_id'], $job['item_id']) . '.lock';
    $lock = fopen($lockPath, 'c');
    @chmod($lockPath, 0666);
    while (!flock($lock, LOCK_EX | LOCK_NB)) {
        if (file_exists($cancelFlag)) {
            fclose($lock);
            throw new Cancelled();
        }
        update_job($jobId, ['stage' => 'Menunggu persiapan editor clip ini…']);
        sleep(1);
    }
    try {
        $edit = read_edit($job['project_id'], $job['item_id']);
        return $edit && empty($edit['pending']) ? $edit : prepare_edit($jobId, $job, $cancelFlag);
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}

/**
 * Siapkan resep edit untuk satu clip proyek: proxy video 480p (rentang ±10 detik),
 * transkrip per kata (Whisper) dan segmen kamera (pelacak wajah), semuanya dari proxy lokal.
 */
function prepare_edit(string $jobId, array $job, string $cancelFlag): array
{
    $pid = $job['project_id'];
    $iid = $job['item_id'];
    $tmpDir = TMP_DIR . "/$jobId";
    $duration = (float) ($job['video_duration'] ?? 0);
    $padStart = max(0, (float) $job['start'] - EDIT_PAD);
    $padEnd = (float) $job['end'] + EDIT_PAD;
    if ($duration > 0) {
        $padEnd = min($duration, $padEnd);
    }
    $padDur = $padEnd - $padStart;
    // Persiapan clip yang tidak sedang dibuka di editor berjalan dengan prioritas CPU rendah
    $nice = empty($job['priority']) && !IS_WIN ? 'nice -n 15 ' : ''; // Windows: tanpa nice (proses .exe)

    // Pakai video sumber lokal kalau ada (tunggu kalau masih diunduh); kalau tidak ada, ambil lewat link
    $local = !empty($job['analysis_id']) ? wait_local_source($job['analysis_id'], $jobId, $cancelFlag, $padStart, $padEnd) : null;
    update_job($jobId, ['status' => 'converting', 'stage' => 'Menyiapkan editor: membaca video…', 'progress' => 0]);
    if ($local) {
        [$srcW, $srcH] = [$local['w'], $local['h']];
    } else {
        [$hi] = clip_streams($job['url'], $cancelFlag);
        $srcW = (int) ($hi['width'] ?? 1920);
        $srcH = (int) ($hi['height'] ?? 1080);
    }

    // 1. Proxy (PROXY_H) + audio. YouTube membatasi kecepatan per koneksi, jadi rentangnya dibagi
    //    menjadi beberapa bagian (±15 detik) yang diunduh paralel, lalu digabung. Diulang kalau stream ditolak.
    $proxyRel = proxy_rel($pid, $iid);
    $proxy = DATA_DIR . '/' . $proxyRel;
    if (!is_dir(dirname($proxy))) {
        @mkdir(dirname($proxy), 0777, true);
        @chmod(dirname($proxy), 0777);
    }
    $ok = false;
    if ($local) {
        update_job($jobId, ['stage' => 'Menyiapkan editor: membuat video preview…', 'progress' => 0]);
        [$inputs] = clip_inputs(local_format($local), null, $padStart);
        foreach (venc_list(PROXY_ENC) as $enc) {
            [$code] = run(sh_arg(FFMPEG) . ' -hide_banner -nostdin -y -loglevel error' . $inputs
                . ' -t ' . number_format($padDur, 3, '.', '') . " -map 0:v:0 -map '0:a:0?' -vf scale=-2:" . PROXY_H . " -pix_fmt yuv420p"
                . " -c:a aac -b:a 128k $enc -movflags +faststart " . sh_arg($proxy), fn() => null, $cancelFlag, 300);
            clearstatcache();
            if ($ok = $code === 0 && is_file($proxy) && filesize($proxy) > 0) {
                break;
            }
        }
    }
    for ($try = 1; $try <= 3 && !$ok; $try++) {
        update_job($jobId, ['stage' => $try === 1 ? 'Menyiapkan editor: mengunduh video preview…' : "Mengunduh video preview (percobaan $try/3)…",
            'progress' => 0]);
        if ($try > 1) {
            sleep(2);
        }
        $raw = '';
        run(ytdlp_cmd() . ' -j --no-playlist --no-warnings'
            . ' -f ' . sh_arg('bv*[height<=' . PROXY_H . '][protocol=https]+ba[protocol=https]/b[height<=' . PROXY_H . ']/bv*[height<=' . PROXY_H . ']+ba')
            . ' -S ' . sh_arg('res,fps') . ' --socket-timeout 20 -- ' . sh_arg($job['url']),
            function ($line) use (&$raw) {
                if ($line !== '' && $line[0] === '{') {
                    $raw = $line;
                }
            }, $cancelFlag, 90);
        $info = json_decode($raw, true);
        if (!is_array($info)) {
            continue;
        }
        $v = $a = null;
        foreach ($info['requested_formats'] ?? [$info] as $f) {
            if (($f['vcodec'] ?? 'none') !== 'none' && !$v) {
                $v = $f;
            }
            if (($f['acodec'] ?? 'none') !== 'none' && !$a) {
                $a = $f;
            }
        }
        if (!$v) {
            continue;
        }
        $ok = make_proxy_parallel($v, $a, $padStart, $padDur, $proxy, $tmpDir, $cancelFlag);
    }
    if (!$ok) {
        throw new RuntimeException('Gagal membuat video preview untuk editor.');
    }
    @chmod($proxy, 0666);
    $proxyDur = (float) (probe($proxy)['duration'] ?: $padDur);

    // Resep sementara: editor sudah bisa dibuka (video, trim, gaya) sambil subtitle & wajah diproses
    $layout = (string) ($job['layout'] ?? 'speaker');
    $edit = [
        'version' => 1,
        'pending' => true,
        'pad' => [round($padStart, 3), round($padStart + $proxyDur, 3)],
        'trim' => [round((float) $job['start'], 3), round((float) $job['end'], 3)],
        'src' => ['w' => $srcW, 'h' => $srcH],
        'layout' => $layout,
        'subtitles' => !empty($job['subtitles']),
        // Clip narasi style tertentu membawa gaya subtitle sendiri (mis. kotak kuning per kata), sisanya gaya bawaan
        'style' => (is_array($job['film']['sub_style'] ?? null) ? $job['film']['sub_style'] : []) + default_sub_style($layout),
        'lines' => [],
        'segments' => [],
        'hook' => ['enabled' => trim((string) ($job['hook_text'] ?? '')) !== '', 'text' => (string) ($job['hook_text'] ?? ''), 'duration' => 3.5, 'font' => 'arial-black'],
        'updated_at' => time(),
    ] + film_edit_extras($job['film'] ?? null, (float) $job['start'], (float) $job['end']);
    write_edit($pid, $iid, $edit);

    // 2. Transkrip per kata dari audio proxy (lokal, cepat)
    $words = [];
    $wav = "$tmpDir/audio.wav";
    update_job($jobId, ['stage' => 'Menyiapkan editor: transkrip subtitle (Whisper)…', 'progress' => 0]);
    run(sh_arg(FFMPEG) . ' -hide_banner -nostdin -y -loglevel error -i ' . sh_arg($proxy)
        . ' -vn -ac 1 -ar 16000 -c:a pcm_s16le ' . sh_arg($wav), fn() => null, $cancelFlag, 120);
    if (is_file($wav)) {
        try {
            $words = whisper_words($wav, (string) ($job['language'] ?? ''), $tmpDir, $cancelFlag, $nice);
            // Bagian ucapan yang terlewat Whisper (sering di detik awal clip) ditranskrip ulang terpisah
            $words = whisper_fill_gaps(array_map(fn($w) => [$w[0], $w[1], $w[2]], $words), $wav, (string) ($job['language'] ?? ''), $tmpDir, $cancelFlag, $nice,
                max(0, (float) $job['start'] - $padStart - 1), (float) $job['end'] - $padStart + 1, 1.2, 20); // celah ≥1,2 dtk yang bersuara
        } catch (Cancelled $e) {
            throw $e;
        } catch (Throwable $e) {
            $words = []; // subtitle kosong, tetap bisa diisi manual di editor
        }
    }
    // Clip film: dialog dari footage clip yang dipakai (track suara footage clip, waktu sama dengan video sumber) ikut jadi subtitle.
    // Kata yang bertabrakan dengan ucapan footage utama dibuang (suara utama diutamakan).
    $amb = $job['film']['ambience'] ?? null;
    if (is_array($amb) && music_file_ok($amb['file'] ?? null)) {
        $awav = "$tmpDir/ambience.wav";
        update_job($jobId, ['stage' => 'Menyiapkan editor: transkrip dialog footage clip…', 'progress' => 0]);
        run(sh_arg(FFMPEG) . ' -hide_banner -nostdin -y -loglevel error -ss ' . sprintf('%.3f', $padStart) . ' -t ' . sprintf('%.3f', $proxyDur)
            . ' -i ' . sh_arg(MUSIC_DIR . '/' . $amb['file']) . ' -vn -ac 1 -ar 16000 -c:a pcm_s16le ' . sh_arg($awav), fn() => null, $cancelFlag, 120);
        $extra = [];
        if (is_file($awav)) {
            try {
                $extra = whisper_words($awav, (string) ($job['language'] ?? ''), $tmpDir, $cancelFlag, $nice);
            } catch (Cancelled $e) {
                throw $e;
            } catch (Throwable $e) {
                $extra = [];
            }
        }
        $busy = fn($w) => (bool) array_filter($words, fn($m) => $w[0] < $m[1] + 0.3 && $w[1] > $m[0] - 0.3);
        $extra = array_values(array_filter($extra, fn($w) => !$busy($w)));
        if ($extra) {
            $words = array_merge($words, $extra);
            usort($words, fn($a, $b) => $a[0] <=> $b[0]);
        }
    }
    file_put_contents("$tmpDir/words_clip.json", json_encode($words));
    merge_prepared($pid, $iid, ['lines' => words_to_lines($words, $padStart)], true);

    // Clip film: visual b-roll tanpa pembicara, jadi deteksi wajah dilewati (lebih cepat, kamera tetap di tengah)
    if (!empty($job['film'])) {
        return merge_prepared($pid, $iid, ['segments' => [], 'shots' => [], 'cam' => null, 'precise' => TRACK_VERSION], false);
    }
    // 3. Segmen kamera dari proxy
    update_job($jobId, ['stage' => 'Menyiapkan editor: mendeteksi wajah & pembicara…', 'progress' => 0]);
    $pp = probe($proxy);
    $pw = TRACK_W;
    $ph = $pp['width'] ? (int) (round(TRACK_W * $pp['height'] / $pp['width'] / 2) * 2) : (int) (TRACK_W * 9 / 16);
    $trackOut = "$tmpDir/track.json";
    run(sh_arg(FFMPEG) . ' -hide_banner -nostdin -loglevel error -i ' . sh_arg($proxy)
        . " -an -vf fps=10,scale=$pw:$ph -f rawvideo -pix_fmt bgr24 - | $nice" . sh_arg(PYTHON) . ' '
        . sh_arg(APP_DIR . '/tools/speaker_track.py') . " --width $pw --height $ph --fps 10"
        . ' --model ' . sh_arg(FACE_MODEL) . ' --words ' . sh_arg("$tmpDir/words_clip.json")
        . ' --out ' . sh_arg($trackOut), fn() => null, $cancelFlag, 300);
    $track = json_decode((string) @file_get_contents($trackOut), true);
    [$segments, $shots, $cam] = track_to_edit($track, $padStart, precise_cuts($proxy));
    return merge_prepared($pid, $iid, ['segments' => $segments, 'shots' => $shots, 'cam' => $cam, 'precise' => TRACK_VERSION], false);
}

/**
 * Whisper kadang melewatkan sebagian ucapan (sering di detik-detik awal clip, atau setelah musik / tawa), jadi subtitle baru
 * muncul di pertengahan. Celah tanpa kata di rentang [from, to] (detik relatif WAV) yang ternyata berisi suara ditranskrip ulang
 * sendiri-sendiri, lalu katanya disisipkan. Masukan & keluaran: [[mulai, akhir, teks], …] relatif WAV, urut waktu.
 */
function whisper_fill_gaps(array $words, string $wav, string $lang, string $tmpDir, string $cancelFlag, string $nice, float $from, float $to, float $midMin = 2.0, int $maxGaps = 12): array
{
    $db = wav_energy_db($wav);
    if (count($db) < 100) {
        return $words;
    }
    $sorted = $db;
    sort($sorted);
    $floor = $sorted[(int) (count($sorted) * 0.1)];
    $peak = $sorted[(int) (count($sorted) * 0.95)];
    $th = $floor + max(6, ($peak - $floor) * 0.35);
    $voiced = function (float $a, float $b) use ($db, $th): float {
        [$i0, $i1] = [max(0, (int) ($a * 100)), min(count($db), (int) ($b * 100))];
        if ($i1 <= $i0) {
            return 0;
        }
        $n = 0;
        for ($i = $i0; $i < $i1; $i++) {
            $n += $db[$i] >= $th ? 1 : 0;
        }
        return $n / ($i1 - $i0);
    };
    // Celah: awal rentang → kata pertama, antar kata, kata terakhir → akhir rentang
    $inside = array_values(array_filter($words, fn($w) => $w[1] > $from && $w[0] < $to));
    $edges = [$from, ...array_merge(...array_map(fn($w) => [$w[0], $w[1]], $inside)), $to];
    $gaps = [];
    for ($k = 0; $k + 1 < count($edges); $k += 2) {
        [$a, $b] = [$edges[$k], $edges[$k + 1]];
        $min = $k === 0 || $k + 2 === count($edges) ? min(1.0, $midMin) : $midMin; // celah di ujung clip lebih dicurigai
        if ($b - $a >= $min && $voiced($a, $b) >= 0.2) {
            $gaps[] = [$a, $b];
        }
    }
    $dur = count($db) / 100;
    foreach (array_slice($gaps, 0, $maxGaps) as $g => [$a, $b]) {
        // Sedikit konteks di kiri-kanan supaya Whisper tidak memotong kata di batas celah (minimal 2 detik audio)
        $s = max(0, $a - 0.6);
        $e = min($dur, max($b + 0.6, $s + 2));
        $dir = "$tmpDir/gap$g";
        @mkdir($dir, 0777, true);
        $part = "$dir/gap.wav";
        run(sh_arg(FFMPEG) . ' -hide_banner -nostdin -y -loglevel error -ss ' . sprintf('%.3f', $s) . ' -t ' . sprintf('%.3f', $e - $s)
            . ' -i ' . sh_arg($wav) . ' -c:a pcm_s16le ' . sh_arg($part), fn() => null, $cancelFlag, 60);
        try {
            $found = is_file($part) ? whisper_words($part, $lang, $dir, $cancelFlag, $nice) : [];
        } catch (Cancelled $ex) {
            throw $ex;
        } catch (Throwable $ex) {
            $found = [];
        }
        $inGap = array_values(array_filter($found, fn($w) => $w[0] + $s >= $a - 0.15 && $w[0] + $s < $b));
        if ($inGap && whisper_junk_text($inGap)) {
            continue; // tawa / musik yang "didengar" sebagai kalimat penutup video
        }
        foreach ($found as $w) {
            $w = [$w[0] + $s, $w[1] + $s, $w[2]];
            // Hanya kata yang memang jatuh di celah & tidak menumpuk dengan kata yang sudah ada
            if ($w[0] >= $a - 0.15 && $w[0] < $b && !array_filter($words, fn($m) => $w[0] < $m[1] - 0.05 && $w[1] > $m[0] + 0.05)) {
                $words[] = $w;
            }
        }
    }
    usort($words, fn($x, $y) => $x[0] <=> $y[0]);
    return $words;
}

/**
 * Sisipkan kata dari transkrip lain ($extra) yang jatuh di celah ≥ 0,8 dtk antar kata $words dan tidak menumpuk kata yang ada.
 * Masukan & keluaran: [[mulai, akhir, teks], …] urut waktu.
 */
/**
 * Kalimat karangan khas Whisper saat mendengar tawa / musik / hening (bukan ucapan sungguhan). Hanya dipakai untuk hasil
 * transkrip tambahan (isi celah & pembanding): di transkrip utama kalimat ini bisa saja benar-benar diucapkan kreator.
 */
function whisper_junk_text(array $words): bool
{
    $t = mb_strtolower(implode(' ', array_column($words, 2)));
    return (bool) preg_match('/jangan lupa (like|subscribe|share|komen)|like,? (share|comment|dan subscribe)|subscribe|terima ?kasih (sudah|telah|udah) (menonton|nonton)|'
        . 'thanks? (you )?for watching|please subscribe|subtitle[s]? (by|oleh)|amara\.org|sampai jumpa (lagi )?di video (selanjutnya|berikutnya)/u', $t);
}

function whisper_merge_missing(array $words, array $extra): array
{
    if (!$extra) {
        return $words;
    }
    if (!$words) {
        return array_map(fn($w) => [$w[0], $w[1], $w[2]], $extra);
    }
    $add = [];
    foreach ($extra as $w) {
        $prevEnd = -INF;
        $nextStart = INF;
        foreach ($words as $m) {
            if ($m[1] <= $w[0] + 0.05) {
                $prevEnd = max($prevEnd, $m[1]);
            }
            if ($m[0] >= $w[1] - 0.05) {
                $nextStart = min($nextStart, $m[0]);
            }
        }
        $overlap = (bool) array_filter($words, fn($m) => $w[0] < $m[1] - 0.05 && $w[1] > $m[0] + 0.05);
        if (!$overlap && $nextStart - $prevEnd >= 0.8) {
            $add[] = [$w[0], $w[1], $w[2]];
        }
    }
    // Tambahan yang berurutan (jarak < 0,6 dtk) dinilai per rangkaian: kalimat karangan Whisper dibuang
    $keep = [];
    $run = [];
    foreach ([...$add, null] as $w) {
        if ($run && ($w === null || $w[0] - end($run)[1] > 0.6)) {
            if (!whisper_junk_text($run)) {
                array_push($keep, ...$run);
            }
            $run = [];
        }
        if ($w !== null) {
            $run[] = $w;
        }
    }
    $words = array_merge($words, $keep);
    usort($words, fn($x, $y) => $x[0] <=> $y[0]);
    return $words;
}

/**
 * Buat ulang subtitle satu clip dari audio proxy editor (tanpa memotong / merender ulang clip). Gaya subtitle tetap,
 * baris & kata diganti hasil transkrip baru (dengan perbaikan celah yang terlewat Whisper).
 */
function resub_edit(string $jobId, array $job, string $cancelFlag): void
{
    [$pid, $iid] = [$job['project_id'], $job['item_id']];
    $edit = read_edit($pid, $iid);
    $proxy = DATA_DIR . '/' . proxy_rel($pid, $iid);
    if (!$edit || !is_file($proxy)) {
        throw new RuntimeException('Data editor clip ini tidak ditemukan. Buka clip di editor dulu.');
    }
    $tmpDir = TMP_DIR . "/$jobId";
    @mkdir($tmpDir, 0777, true);
    $p0 = (float) $edit['pad'][0];
    $lang = (string) ($job['language'] ?? '');
    update_job($jobId, ['status' => 'converting', 'stage' => 'Membaca audio clip…', 'progress' => 10]);
    $wav = "$tmpDir/audio.wav";
    run(sh_arg(FFMPEG) . ' -hide_banner -nostdin -y -loglevel error -i ' . sh_arg($proxy)
        . ' -vn -ac 1 -ar 16000 -c:a pcm_s16le ' . sh_arg($wav), fn() => null, $cancelFlag, 120);
    if (!is_file($wav)) {
        throw new RuntimeException('Audio clip tidak bisa dibaca.');
    }
    update_job($jobId, ['stage' => 'Transkrip ulang subtitle (Whisper)…', 'progress' => 30]);
    $words = array_map(fn($w) => [$w[0], $w[1], $w[2]], whisper_words($wav, $lang, $tmpDir, $cancelFlag));
    // Ulang subtitle harus lebih teliti dari persiapan pertama (kalau sama persis, hasilnya juga sama persis):
    // 1) transkrip pembanding tanpa konteks teks sebelumnya (-mc 0). Whisper dengan konteks kadang "melompati" satu kalimat;
    //    kata pembanding yang jatuh di celah & tidak menumpuk kata yang ada ikut dipakai.
    update_job($jobId, ['stage' => 'Transkrip pembanding…', 'progress' => 50]);
    @mkdir("$tmpDir/alt", 0777, true);
    try {
        $alt = whisper_words($wav, $lang, "$tmpDir/alt", $cancelFlag, '', '-mc 0');
    } catch (Cancelled $ex) {
        throw $ex;
    } catch (Throwable $ex) {
        $alt = [];
    }
    $words = whisper_merge_missing($words, $alt);
    // 2) celah antar kata yang bersuara diperiksa mulai 1 dtk (persiapan pertama: 2 dtk), lebih banyak celah
    update_job($jobId, ['stage' => 'Memeriksa bagian yang terlewat…', 'progress' => 75]);
    $from = max(0, (float) $edit['trim'][0] - $p0 - 1);
    $to = (float) $edit['trim'][1] - $p0 + 1;
    $words = whisper_fill_gaps($words, $wav, $lang, $tmpDir, $cancelFlag, '', $from, $to, 1.0, 30);
    // Clip film: dialog dari track suara footage clip ikut jadi subtitle (sama dengan prepare_edit)
    foreach ($edit['music'] ?? [] as $m) {
        if (($m['role'] ?? '') !== 'ambience' || !music_file_ok($m['file'] ?? null)) {
            continue;
        }
        $awav = "$tmpDir/ambience.wav";
        run(sh_arg(FFMPEG) . ' -hide_banner -nostdin -y -loglevel error -ss ' . sprintf('%.3f', $p0) . ' -t ' . sprintf('%.3f', (float) $edit['pad'][1] - $p0)
            . ' -i ' . sh_arg(MUSIC_DIR . '/' . $m['file']) . ' -vn -ac 1 -ar 16000 -c:a pcm_s16le ' . sh_arg($awav), fn() => null, $cancelFlag, 120);
        try {
            $extra = is_file($awav) ? whisper_words($awav, $lang, "$tmpDir", $cancelFlag) : [];
        } catch (Cancelled $ex) {
            throw $ex;
        } catch (Throwable $ex) {
            $extra = [];
        }
        $extra = array_values(array_filter($extra, fn($w) => !array_filter($words, fn($x) => $w[0] < $x[1] + 0.3 && $w[1] > $x[0] - 0.3)));
        $words = array_merge($words, $extra);
        usort($words, fn($a, $b) => $a[0] <=> $b[0]);
        break;
    }
    if (!$words) {
        throw new RuntimeException('Tidak ada ucapan yang terdeteksi di clip ini.');
    }
    // Resep terbaru dibaca lagi supaya editan lain yang tersimpan selama proses tidak tertimpa; hanya baris subtitle yang diganti
    $edit = read_edit($pid, $iid) ?? $edit;
    $edit['lines'] = words_to_lines($words, $p0);
    $edit['updated_at'] = time();
    write_edit($pid, $iid, $edit);
    update_job($jobId, ['line_count' => count($edit['lines'])]);
}

/**
 * Titik pergantian kamera presisi per frame (detik relatif proxy), dari deteksi scene ffmpeg.
 * Pelacak wajah hanya memeriksa 10 frame/detik sehingga batas shot-nya bisa meleset ±1 frame
 * (terlihat sebagai kedipan saat berganti antara split dan satu orang).
 */
function precise_cuts(string $proxy): array
{
    $out = (string) sh_out(sh_arg(FFMPEG) . ' -hide_banner -nostdin -i ' . sh_arg($proxy)
        . " -an -vf \"scale=160:-2,select='gt(scene,0.1)',metadata=print:file=-\" -f null - 2>/dev/null");
    preg_match_all('/pts_time:([\d.]+)/', $out, $m);
    return array_map('floatval', $m[1]);
}

/** Geser batas yang dekat (≤0,25 dtk) dengan cut presisi ke titik cut tersebut. */
function snap_to_cut(float $t, array $cuts): float
{
    foreach ($cuts as $c) {
        if (abs($c - $t) <= 0.25) {
            return $c;
        }
    }
    return $t;
}

/** Ubah hasil speaker_track.py (waktu relatif proxy) menjadi segmen, shot (waktu absolut) & posisi webcam streamer. */
function track_to_edit(?array $track, float $padStart, array $cuts = []): array
{
    if ($cuts) {
        foreach (['segments', 'shots'] as $k) {
            foreach ($track[$k] ?? [] as $i => $s) {
                $track[$k][$i]['start'] = $i === 0 ? $s['start'] : snap_to_cut($s['start'], $cuts);
                $track[$k][$i]['end'] = snap_to_cut($s['end'], $cuts);
            }
        }
    }
    $segments = [];
    foreach ($track['segments'] ?? [] as $s) {
        $segments[] = ['s' => round($s['start'] + $padStart, 3), 'e' => round($s['end'] + $padStart, 3),
            'cx' => round($s['cx'], 4), 'cy' => round($s['cy'], 4), 'fh' => round($s['fh'], 4), 'tr' => (int) ($s['track'] ?? -1)];
    }
    $shots = [];
    foreach ($track['shots'] ?? [] as $s) {
        $shots[] = ['s' => round($s['start'] + $padStart, 3), 'e' => round($s['end'] + $padStart, 3),
            'people' => array_map(fn($p) => ['cx' => round($p['cx'], 4), 'cy' => round($p['cy'], 4), 'fh' => round($p['fh'], 4)], $s['people'])];
    }
    $c = $track['cam'] ?? null;
    $cam = $c ? ['cx' => round($c['cx'], 4), 'cy' => round($c['cy'], 4), 'fh' => round($c['fh'], 4)] : null;
    return [$segments, $shots, $cam];
}

/** Tinggi video proxy (px), 0 kalau tidak terbaca. */
function proxy_height(string $file): int
{
    $s = json_decode((string) sh_out(sh_arg(FFPROBE) . ' -v error -select_streams v:0 -show_entries stream=height -of json ' . sh_arg($file)), true);
    return (int) ($s['streams'][0]['height'] ?? 0);
}

/**
 * Proxy lama (480p) dibuat ulang jadi PROXY_H dari video sumber lokal, supaya preview editor tajam. Resep edit tidak berubah
 * (rentang proxy = pad yang sama). Mengembalikan true kalau proxy diganti; false kalau sudah tajam / sumber lokal tidak ada.
 */
function upgrade_proxy(array $project, string $iid): bool
{
    $edit = read_edit($project['id'], $iid);
    $proxy = DATA_DIR . '/' . proxy_rel($project['id'], $iid);
    if (!$edit || !empty($edit['pending']) || !is_file($proxy) || proxy_height($proxy) >= PROXY_H) {
        return false;
    }
    [$p0, $p1] = $edit['pad'];
    $local = local_source($project['analysis_id'], $p0, $p1);
    if (!$local || $local['h'] <= 480) {
        return false;
    }
    $lock = fopen("$proxy.lock", 'c');
    if (!flock($lock, LOCK_EX | LOCK_NB)) {
        return false; // sedang dibuat ulang oleh permintaan lain
    }
    $tmp = "$proxy.hd.mp4";
    // Sama dengan clip_inputs() untuk sumber lokal (dipanggil dari API, clip.php tidak dimuat): posisi relatif ke awal potongan
    $inputs = ' -ss ' . number_format(max(0, $p0 - (float) $local['shift']), 3, '.', '') . ' -i ' . sh_arg($local['path']);
    $ok = false;
    foreach (venc_list(PROXY_ENC) as $enc) {
        @unlink($tmp);
        [$code] = run_with_timeout(sh_arg(FFMPEG) . ' -hide_banner -nostdin -y -loglevel error' . $inputs
            . ' -t ' . number_format($p1 - $p0, 3, '.', '') . " -map 0:v:0 -map '0:a:0?' -vf scale=-2:" . PROXY_H . ' -pix_fmt yuv420p'
            . " -c:a aac -b:a 128k $enc -movflags +faststart " . sh_arg($tmp), 300);
        clearstatcache();
        if ($ok = $code === 0 && is_file($tmp) && filesize($tmp) > 0) {
            break;
        }
    }
    if ($ok) {
        @chmod($tmp, 0666);
        rename($tmp, $proxy);
    }
    @unlink($tmp);
    flock($lock, LOCK_UN);
    fclose($lock);
    @unlink("$proxy.lock");
    return $ok;
}

/**
 * Hitung ulang segmen kamera & shot dari video preview lokal (untuk resep lama yang belum punya data shot).
 * Dipanggil langsung dari API; butuh ±5–15 detik.
 */
function retrack_edit(string $pid, string $iid): array
{
    $edit = read_edit($pid, $iid);
    $proxy = DATA_DIR . '/' . proxy_rel($pid, $iid);
    if (!$edit || !is_file($proxy)) {
        throw new RuntimeException('Data editor belum siap.');
    }
    $tmp = TMP_DIR . '/track_' . $pid . '_' . $iid;
    @mkdir($tmp, 0777, true);
    // Waktu bicara dari subtitle (relatif terhadap awal proxy) membantu memilih pembicara
    $words = [];
    foreach ($edit['lines'] as $l) {
        foreach ($l['words'] as $w) {
            $words[] = [$w['s'] - $edit['pad'][0], $w['e'] - $edit['pad'][0], $w['w']];
        }
    }
    file_put_contents("$tmp/words.json", json_encode($words));
    $pp = json_decode((string) sh_out(sh_arg(FFPROBE) . ' -v error -select_streams v:0 -show_entries stream=width,height -of json '
        . sh_arg($proxy)), true)['streams'][0] ?? ['width' => 854, 'height' => 480];
    $h = (int) (round(TRACK_W * $pp['height'] / $pp['width'] / 2) * 2);
    [$code] = run_with_timeout(sh_arg(FFMPEG) . ' -hide_banner -nostdin -loglevel error -i ' . sh_arg($proxy)
        . " -an -vf fps=10,scale=" . TRACK_W . ":$h -f rawvideo -pix_fmt bgr24 - | " . sh_arg(PYTHON) . ' '
        . sh_arg(APP_DIR . '/tools/speaker_track.py') . ' --width ' . TRACK_W . " --height $h --fps 10"
        . ' --model ' . sh_arg(FACE_MODEL) . ' --words ' . sh_arg("$tmp/words.json")
        . ' --out ' . sh_arg("$tmp/track.json"), 120);
    $track = json_decode((string) @file_get_contents("$tmp/track.json"), true);
    rrmdir($tmp);
    if (!is_array($track)) {
        throw new RuntimeException('Deteksi wajah gagal.');
    }
    [$segments, $shots, $cam] = track_to_edit($track, $edit['pad'][0], precise_cuts($proxy));
    // Simpan ke resep terbaru tanpa mengubah editan lain
    $latest = read_edit($pid, $iid);
    $latest['segments'] = $segments;
    $latest['shots'] = $shots;
    $latest['cam'] = $cam;
    $latest['precise'] = TRACK_VERSION; // batas shot dipresisikan ke cut per frame, poster / wajah diam dibuang
    write_edit($pid, $iid, $latest);
    return $latest;
}

/** Media panel bawah Split mix: file gambar / video di folder overlay; null kalau tidak valid. */
function mix_sanitize($m): ?array
{
    $file = (string) ($m['file'] ?? '');
    if (!preg_match('/^[a-f0-9]{40}\.(png|jpg|webp|mp4|mov|webm|m4v)$/', $file) || !is_file(OVERLAY_DIR . "/$file")) {
        return null;
    }
    $f = fn($k, $lo, $hi, $d) => round(max($lo, min($hi, is_numeric($m[$k] ?? null) ? (float) $m[$k] : $d)), 4);
    return ['file' => $file, 'kind' => preg_match('/\.(png|jpg|webp)$/', $file) ? 'image' : 'video', 'name' => mb_substr((string) ($m['name'] ?? ''), 0, 80),
        // Ukuran (skala dari "memenuhi panel") & titik tengah (pecahan panel) hasil seret / tarik sudut di editor
        's' => $f('s', 0.2, 4, 1), 'cx' => $f('cx', -1, 2, 0.5), 'cy' => $f('cy', -1, 2, 0.5)];
}

/** Split 3: posisi panel clip + media dua panel lainnya (urut dari atas); panel kosong = null. */
function mix3_sanitize($m): array
{
    $m = (array) $m;
    $pos = (string) ($m['pos'] ?? '');
    $p = array_values((array) ($m['panels'] ?? []));
    return ['pos' => isset(MIX3_POS[$pos]) ? $pos : 'mid', 'panels' => [mix_sanitize($p[0] ?? null), mix_sanitize($p[1] ?? null)]];
}

/** Split manual: [{s, e, n}] waktu absolut di dalam pad, n = 2 / 3 layar, urut & tidak saling tumpuk (maks. 50). */
function split_manual_sanitize($list, float $p0, float $p1): array
{
    $out = [];
    foreach (array_slice((array) $list, 0, 50) as $m) {
        if (!is_array($m) || !is_numeric($m['s'] ?? null) || !is_numeric($m['e'] ?? null)) {
            continue;
        }
        $a = round(max($p0, min($p1, (float) $m['s'])), 3);
        $b = round(max($p0, min($p1, (float) $m['e'])), 3);
        if ($b - $a >= 0.5) {
            $out[] = ['s' => $a, 'e' => $b, 'n' => (int) ($m['n'] ?? 2) === 3 ? 3 : 2];
        }
    }
    usort($out, fn($x, $y) => $x['s'] <=> $y['s']);
    $res = [];
    foreach ($out as $m) {
        $n = count($res);
        if ($n && $m['s'] < $res[$n - 1]['e']) {
            $m['s'] = $res[$n - 1]['e'];
        }
        if ($m['e'] - $m['s'] >= 0.5) {
            $res[] = $m;
        }
    }
    return $res;
}

/** Pengaturan split screen: Auto split (momen obrolan) dan/atau split manual (resep lama dengan layout "split" = Auto split aktif). */
function split_cfg(array $edit): array
{
    // Split screen hanya berlaku di layout Full
    $e = upgrade_layout($edit);
    $cfg = $e['split'] ?? [];
    $full = ($e['frame']['ratio'] ?? 'full') === 'full' && $e['layout'] !== 'gaming';
    $manual = array_values(array_filter((array) ($cfg['manual'] ?? []), fn($m) => is_array($m) && isset($m['s'], $m['e'])));
    return [
        // enabled = ada split apa pun (otomatis / manual) → clip dirender lewat jalur split
        'enabled' => $full && (!empty($cfg['enabled']) || $manual),
        'auto' => $full && !empty($cfg['enabled']),
        'manual' => $full ? $manual : [],
        // Toleransi = split muncul sekian detik LEBIH AWAL dari shot 2 orang yang terdeteksi AI
        'early' => max(0, min(5, (float) ($cfg['early'] ?? 0))),
        // Rasio panel atas : tengah : bawah untuk bagian 3 orang
        'ratio3' => in_array($cfg['ratio3'] ?? '', SPLIT3_RATIOS, true) ? $cfg['ratio3'] : SPLIT3_RATIOS[0],
        // Momen split yang dimatikan user (kunci = split_key(awal momen))
        'off' => array_values(array_map('strval', (array) ($cfg['off'] ?? []))),
    ];
}

/** Framing dasar (dipakai di luar bagian split). */
function base_layout(array $edit): string
{
    $e = upgrade_layout($edit);
    return $e['layout'] === 'gaming' ? 'gaming' : (($e['follow'] ?? true) === false ? 'crop_center' : 'speaker');
}

/**
 * Versi data deteksi orang: 2 = poster / wajah diam dibuang, 3 = pembicara dipilih per shot utuh (melihat ke depan) &
 * gerak mulut diukur setelah wajah disejajarkan (poster yang ikut goyang bersama kamera tidak terbaca bicara),
 * 4 = frame pertama setelah cut tidak dihitung, wajah latar belakang (poster kecil) tidak dipilih kamera.
 * Resep dengan versi lebih lama dideteksi ulang sekali (editor dibuka / render).
 */
const TRACK_VERSION = 6;
/** Lebar frame untuk deteksi wajah (px). 1280: wajah kecil di shot lebar (±4% tinggi layar) masih terbaca. */
const TRACK_W = 1280;

/** Momen split: detik sebelum & sesudah pergantian pembicara, jarak gabung antar momen, durasi minimal. */
const SPLIT_CTX = 3.0;
const SPLIT_MERGE = 1.5;
const SPLIT_MIN = 1.5;

/**
 * Jatah area horizontal tiap panel (lo / hi, pecahan lebar video): batasnya di tengah antar orang yang berurutan
 * (sudah urut kiri ke kanan), supaya potongan panel tidak saling tumpuk dan isi tiap layar berbeda.
 */
function split_bounds(array $pp): array
{
    $n = count($pp);
    foreach ($pp as $i => $p) {
        $pp[$i]['lo'] = round($i > 0 ? ($pp[$i - 1]['cx'] + $p['cx']) / 2 : 0, 4);
        $pp[$i]['hi'] = round($i < $n - 1 ? ($p['cx'] + $pp[$i + 1]['cx']) / 2 : 1, 4);
        // Wajah tetangga kiri / kanan [cx, fh]: half_crop() memusatkan potongan di wajah dan hanya memperkecil
        // (zoom) potongan supaya wajah tetangga tidak ikut masuk, bukan menggeser wajah ke pinggir panel
        $pp[$i]['nb'] = array_values(array_map(fn($q) => [$q['cx'], $q['fh']],
            array_filter([$pp[$i - 1] ?? null, $pp[$i + 1] ?? null])));
    }
    return $pp;
}

/** Kunci momen split = awal momen dalam persepuluh detik (sama persis dengan splitKey() di editor.php). */
function split_key(float $s): string
{
    return (string) (int) floor($s * 10 + 1e-6);
}

/**
 * Semua kandidat momen split (waktu absolut, sebelum toleransi): hanya saat obrolan berpindah antar narasumber yang
 * tampil bersama dalam satu shot, ±SPLIT_CTX detik di sekitar pergantian pembicara. Shot lebar yang diam sepanjang
 * clip tidak lagi dibelah penuh. Panel = narasumber yang bicara di momen itu: 2 orang → 2 layar, 3+ → 3 layar
 * (3 wajah terbesar), urut kiri ke kanan = atas ke bawah. Hasil: [['k' => kunci, 's', 'e', 'pp' => [...]], ...]
 */
function split_moments(array $edit): array
{
    $out = [];
    foreach ($edit['shots'] ?? [] as $sh) {
        $people = $sh['people'] ?? [];
        if (count($people) < 2) {
            continue;
        }
        // Siapa yang bicara sepanjang shot: segmen pembicara → orang terdekat di shot ini
        $runs = [];
        foreach ($edit['segments'] ?? [] as $sg) {
            $a = max($sh['s'], $sg['s']);
            $b = min($sh['e'], $sg['e']);
            if ($b - $a <= 0.05) {
                continue;
            }
            $best = null;
            $bd = 0.15;
            foreach ($people as $i => $p) {
                $d = hypot($p['cx'] - $sg['cx'], $p['cy'] - $sg['cy']);
                if ($d < $bd) {
                    [$best, $bd] = [$i, $d];
                }
            }
            if ($best === null) {
                continue;
            }
            $n = count($runs);
            if ($n && $runs[$n - 1][2] === $best && $a - $runs[$n - 1][1] < SPLIT_MERGE) {
                $runs[$n - 1][1] = $b;
            } else {
                $runs[] = [$a, $b, $best];
            }
        }
        // Jendela di sekitar tiap pergantian pembicara, digabung kalau berdekatan
        $wins = [];
        for ($i = 0; $i + 1 < count($runs); $i++) {
            [$a0, $b0, $p0] = $runs[$i];
            [$a1, $b1, $p1] = $runs[$i + 1];
            if ($p0 === $p1 || $a1 - $b0 > SPLIT_MERGE) {
                continue;
            }
            $s = max($a0, $b0 - SPLIT_CTX);
            $e = min($b1, $a1 + SPLIT_CTX);
            $n = count($wins);
            if ($n && $s - $wins[$n - 1][1] < SPLIT_MERGE) {
                $wins[$n - 1][1] = max($wins[$n - 1][1], $e);
            } else {
                $wins[] = [$s, $e];
            }
        }
        foreach ($wins as [$s, $e]) {
            if ($e - $s < SPLIT_MIN) {
                continue;
            }
            $who = [];
            foreach ($runs as [$a, $b, $p]) {
                if ($b > $s + 0.05 && $a < $e - 0.05) {
                    $who[$p] = $people[$p];
                }
            }
            $pp = array_values($who);
            usort($pp, fn($x, $y) => $y['fh'] <=> $x['fh']);
            $pp = array_slice($pp, 0, 3);
            usort($pp, fn($x, $y) => $x['cx'] <=> $y['cx']);
            $out[] = ['k' => split_key($s), 's' => round($s, 3), 'e' => round($e, 3), 'pp' => split_bounds($pp)];
        }
    }
    usort($out, fn($x, $y) => $x['s'] <=> $y['s']);
    return $out;
}

/**
 * Bagian split screen yang dipakai (waktu absolut): momen split yang tidak dimatikan user, dimulai lebih awal sebesar
 * toleransi (tidak melewati akhir bagian split sebelumnya). Hasil: [[s, e, [orangAtas, (orangTengah,) orangBawah]], ...]
 */
function split_parts(array $edit): array
{
    $cfg = split_cfg($edit);
    $parts = [];
    if ($cfg['auto']) {
        foreach (split_moments($edit) as $m) {
            if (!in_array($m['k'], $cfg['off'], true)) {
                $parts[] = [$m['s'], $m['e'], $m['pp']];
            }
        }
        $prevEnd = 0.0;
        foreach ($parts as $k => [$s, $e]) {
            $parts[$k][0] = max($prevEnd, $s - $cfg['early'], 0);
            $prevEnd = $e;
        }
    }
    if (!$cfg['manual']) {
        return $parts;
    }
    // Split manual menang atas momen otomatis: bagian otomatis yang beririsan dipotong
    foreach ($cfg['manual'] as $m) {
        $next = [];
        foreach ($parts as [$s, $e, $pp]) {
            if ($e <= $m['s'] || $s >= $m['e']) {
                $next[] = [$s, $e, $pp];
                continue;
            }
            if ($m['s'] - $s >= 0.3) {
                $next[] = [$s, $m['s'], $pp];
            }
            if ($e - $m['e'] >= 0.3) {
                $next[] = [$m['e'], $e, $pp];
            }
        }
        $parts = $next;
    }
    foreach ($cfg['manual'] as $m) {
        array_push($parts, ...split_manual_parts($edit, $m));
    }
    usort($parts, fn($x, $y) => $x[0] <=> $y[0]);
    return $parts;
}

/**
 * Potongan satu split manual, dipecah per shot kamera: tiap shot memakai n wajah terbesar yang terdeteksi di shot itu
 * (urut kiri ke kanan = atas ke bawah). Kalau orangnya kurang dari n, panel diisi kolom kiri / tengah / kanan gambar.
 */
function split_manual_parts(array $edit, array $m): array
{
    $n = (int) $m['n'] === 3 ? 3 : 2;
    // Kolom kiri / tengah / kanan selebar 1/n gambar (tidak saling tumpuk), setinggi wajah yang terdeteksi kalau ada
    $colsAt = function (array $people) use ($n) {
        $cys = array_column($people, 'cy');
        sort($cys);
        $cy = $cys ? $cys[intdiv(count($cys), 2)] : 0.45;
        return split_bounds(array_map(fn($i) => ['cx' => ($i + 0.5) / $n, 'cy' => $cy, 'fh' => 0], range(0, $n - 1)));
    };
    $cols = $colsAt([]);
    $pick = function (array $people) use ($n, $colsAt) {
        if (count($people) < $n) {
            return $colsAt($people);
        }
        usort($people, fn($x, $y) => $y['fh'] <=> $x['fh']);
        $pp = array_slice($people, 0, $n);
        usort($pp, fn($x, $y) => $x['cx'] <=> $y['cx']);
        return split_bounds($pp);
    };
    $out = [];
    $cursor = $m['s'];
    foreach ($edit['shots'] ?? [] as $sh) {
        $a = max($cursor, $sh['s']);
        $b = min($m['e'], $sh['e']);
        if ($b - $a <= 0.05) {
            continue;
        }
        if ($a > $cursor + 0.05) {
            $out[] = [$cursor, $a, $cols];
        }
        $out[] = [$a, $b, $pick($sh['people'] ?? [])];
        $cursor = $b;
    }
    if ($m['e'] - $cursor > 0.05) {
        $out[] = [$cursor, $m['e'], $cols];
    }
    // Potongan sangat pendek (< 0,4 dtk, mis. ujung split yang melewati pergantian kamera) memakai susunan panel tetangganya
    // supaya tidak berkedip
    foreach ($out as $i => [$a, $b]) {
        if ($b - $a < 0.4 && count($out) > 1) {
            $out[$i][2] = ($out[$i + 1] ?? $out[$i - 1])[2];
        }
    }
    return $out;
}

/**
 * Potongan render relatif ke awal clip. Bagian split = mode split; sisanya mengikuti framing dasar
 * (speaker = segmen pembicara, crop_center = crop tengah, blur = background blur).
 */
function edit_split_relative(array $edit): array
{
    [$t0, $t1] = $edit['trim'];
    $base = base_layout($edit);
    $out = [];
    $fill = function (float $a, float $b) use (&$out, $edit, $base, $t0) {
        if ($b - $a <= 0.05) {
            return;
        }
        if ($base !== 'speaker') {
            $out[] = ['mode' => $base, 'start' => $a - $t0, 'end' => $b - $t0];
            return;
        }
        $covered = false;
        foreach ($edit['segments'] as $s) {
            $sa = max($a, $s['s']);
            $sb = min($b, $s['e']);
            if ($sb - $sa > 0.05) {
                $out[] = ['mode' => 'single', 'start' => $sa - $t0, 'end' => $sb - $t0, 'cx' => $s['cx'], 'cy' => $s['cy'], 'fh' => $s['fh']];
                $covered = true;
            }
        }
        if (!$covered) {
            $out[] = ['mode' => 'crop_center', 'start' => $a - $t0, 'end' => $b - $t0];
        }
    };
    $cursor = $t0;
    $hs3 = split3_heights(split_cfg($edit)['ratio3']);
    foreach (split_parts($edit) as [$s, $e, $pp]) {
        $a = max($t0, $s, $cursor);
        $b = min($t1, $e);
        if ($b - $a <= 0.05) {
            continue;
        }
        $fill($cursor, $a);
        $out[] = ['mode' => 'split', 'start' => $a - $t0, 'end' => $b - $t0, 'a' => $pp[0], 'b' => $pp[1], 'pp' => $pp]
            + (count($pp) >= 3 ? ['hs' => $hs3] : []);
        $cursor = $b;
    }
    $fill($cursor, $t1);
    // Rapatkan celah antar potongan supaya tidak ada frame yang hilang
    usort($out, fn($x, $y) => $x['start'] <=> $y['start']);
    foreach ($out as $k => $it) {
        if (isset($out[$k + 1])) {
            $out[$k]['end'] = $out[$k + 1]['start'];
        }
    }
    if ($out) {
        $out[0]['start'] = 0;
    }
    return $out;
}

/**
 * Masukkan hasil persiapan (baris subtitle / segmen kamera) ke resep terbaru tanpa menimpa
 * perubahan trim, gaya, atau hook yang mungkin sudah disimpan pengguna selama persiapan berjalan.
 */
function merge_prepared(string $pid, string $iid, array $fields, bool $stillPending): array
{
    $edit = read_edit($pid, $iid) ?? [];
    foreach ($fields as $k => $v) {
        $edit[$k] = $v;
    }
    if ($stillPending) {
        $edit['pending'] = true;
    } else {
        unset($edit['pending']);
    }
    $edit['updated_at'] = time();
    write_edit($pid, $iid, $edit);
    return $edit;
}

/** Bersihkan & validasi resep edit dari editor (input pengguna). */
function sanitize_edit(array $in, array $current): array
{
    $num = fn($v, $min, $max) => max($min, min($max, round((float) $v, 3)));
    [$p0, $p1] = $current['pad'];
    $edit = $current;
    $edit['edited'] = true; // pernah disimpan dari editor (label "Sudah diedit" di Studio)
    $t0 = $num($in['trim'][0] ?? $current['trim'][0], $p0, $p1);
    $t1 = $num($in['trim'][1] ?? $current['trim'][1], $p0, $p1);
    if ($t1 - $t0 < 1) {
        throw new RuntimeException('Durasi clip minimal 1 detik.');
    }
    $edit['trim'] = [$t0, $t1];
    // Titik potong video & bagian video yang dihapus (waktu absolut, di dalam trim)
    $cuts = [];
    foreach (array_slice((array) ($in['cuts'] ?? []), 0, 100) as $c) {
        if (is_numeric($c) && $c > $t0 + 0.05 && $c < $t1 - 0.05) {
            $cuts[] = round((float) $c, 3);
        }
    }
    $cuts = array_values(array_unique($cuts));
    sort($cuts);
    $edit['cuts'] = $cuts;
    $edit['gaps'] = [];
    foreach (array_slice((array) ($in['gaps'] ?? []), 0, 50) as $g) {
        $a = max($t0, (float) ($g[0] ?? 0));
        $b = min($t1, (float) ($g[1] ?? 0));
        if ($b - $a >= 0.05) {
            $edit['gaps'][] = [round($a, 3), round($b, 3)];
        }
    }
    // Jenis clip, ikuti pembicara, layout bingkai (rasio / split screen, sudut membulat, background solid / blur).
    // layout & split.enabled diturunkan dari situ: split screen streaming game = game + webcam, podcast = split 2 orang otomatis.
    $cur = upgrade_layout($current);
    $up = upgrade_layout(['layout' => (string) ($in['layout'] ?? $cur['layout']), 'frame' => (array) ($in['frame'] ?? $cur['frame']),
        'split' => (array) ($in['split'] ?? []), 'kind' => $in['kind'] ?? $cur['kind'], 'follow' => $in['follow'] ?? $cur['follow'] ?? true]);
    $fr = (array) $up['frame'];
    $ratio = in_array($fr['ratio'] ?? '', [...array_keys(FRAME_RATIOS), 'split', 'mix', 'mix3'], true) ? $fr['ratio'] : 'full';
    $edit['kind'] = $up['kind'] === 'gaming' ? 'gaming' : 'podcast';
    $edit['follow'] = $up['follow'] !== false;
    $edit['frame'] = [
        'ratio' => $ratio,
        'radius' => (int) max(0, min(120, (int) ($fr['radius'] ?? 0))),
        'bg' => ($fr['bg'] ?? '') === 'blur' ? 'blur' : 'solid',
        'split' => in_array((int) ($fr['split'] ?? 0), SPLIT_RATIOS, true) ? (int) $fr['split'] : ($ratio === 'split' ? 70 : 50),
        'mix' => mix_sanitize($fr['mix'] ?? null),   // Split mix: media panel bawah
        'mix3' => mix3_sanitize($fr['mix3'] ?? null), // Split 3: posisi clip + media 2 panel lain
        'dark' => frame_dark_sanitize($fr['dark'] ?? null), // overlay gelap: sisi + opacity
    ];
    $edit['layout'] = $ratio === 'split' ? 'gaming' : 'speaker';
    // Gaya teks ucapan: subtitle biasa atau teks kinetik (beat bertumpuk)
    $edit['caption'] = ($in['caption'] ?? '') === 'kinetic' ? 'kinetic' : 'subtitle';
    $edit['kinetic'] = kinetic_sanitize($in['kinetic'] ?? null, $p0, $p1);
    // Kualitas render: standard | hd (dipertajam) | ultra (sumber resolusi tertinggi)
    $edit['quality'] = in_array($in['quality'] ?? '', ['standard', 'hd', 'ultra'], true) ? $in['quality'] : ($current['quality'] ?? 'hd');
    $sp = (array) ($up['split'] ?? []);
    // Auto split (toggle): split 2 orang otomatis, hanya untuk layout Full
    $edit['split'] = ['enabled' => !empty($sp['enabled']) && $ratio === 'full', 'early' => round($num($sp['early'] ?? 0, 0, 5), 2),
        'ratio3' => in_array($sp['ratio3'] ?? '', SPLIT3_RATIOS, true) ? $sp['ratio3'] : SPLIT3_RATIOS[0],
        'off' => array_values(array_unique(array_map(fn($k) => (string) (int) $k, array_filter(array_slice((array) ($sp['off'] ?? []), 0, 200), 'is_numeric')))),
        // Split manual: rentang pilihan user (2 / 3 layar), berlaku walau Auto split mati (tetap hanya di layout Full)
        'manual' => $ratio === 'full' ? split_manual_sanitize($sp['manual'] ?? [], $p0, $p1) : []];
    $edit['subtitles'] = !empty($in['subtitles']);
    $edit['volume'] = (int) $num($in['volume'] ?? 100, 0, 200); // volume audio clip, persen
    $edit['volKf'] = kf_sanitize($in['volKf'] ?? [], $p0, $p1, 200); // keyframe volume audio clip (kosong = volume tetap)
    $edit['pan'] = pan_sanitize($in['pan'] ?? ($current['pan'] ?? []), $p0, $p1); // posisi manual footage utama (keyframe)

    $st = $in['style'] ?? [];
    $hex = fn($v, $d) => preg_match('/^#[0-9A-Fa-f]{6}$/', (string) $v) ? strtoupper($v) : $d;
    $edit['style'] = [
        'size' => (int) $num($st['size'] ?? 98, 40, 180),
        'color' => $hex($st['color'] ?? '', '#FFFFFF'),
        'highlight' => $hex($st['highlight'] ?? '', '#FFD400'),
        'pos' => $num($st['pos'] ?? 0.71, 0.1, 0.95),
        'x' => round($num($st['x'] ?? 0.5, 0.03, 0.97), 4),
        // Pengaturan teks (panel "Teks" di editor)
        'bold' => !empty($st['bold']),
        'weight' => sub_font_weight($st), // ketebalan asli (0 = font bawaan)
        'italic' => !empty($st['italic']),
        'underline' => !empty($st['underline']),
        'spacing' => round($num($st['spacing'] ?? 1, -5, 30), 1),
        'align' => in_array($st['align'] ?? '', ['left', 'center', 'right'], true) ? $st['align'] : 'center',
        'opacity' => (int) $num($st['opacity'] ?? 100, 0, 100),
        'stroke' => $hex($st['stroke'] ?? '', '#000000'),
        'stroke_w' => round($num($st['stroke_w'] ?? 7, 0, 20), 1),
        'uppercase' => !empty($st['uppercase']),
        'font' => sub_font_key($st['font'] ?? null),
        'chunk' => (int) $num($st['chunk'] ?? 0, 0, 4), // kata per tampilan subtitle: 0 = sesuai baris, 1-4 kata
        'tpl' => preg_match('/^[a-z0-9-]{1,30}$/', (string) ($st['tpl'] ?? '')) ? $st['tpl'] : '', // template subtitle terakhir dipakai
        // Highlight kata yang sedang diucapkan & efek teks subtitle (mengikuti waktu ucapan); resep lama dikonversi oleh sub_hl_cfg()
    ] + sub_hl_cfg($st);

    $lines = [];
    foreach (array_slice((array) ($in['lines'] ?? []), 0, 3000) as $l) {
        $words = [];
        foreach (array_slice((array) ($l['words'] ?? []), 0, 40) as $w) {
            $text = trim(mb_substr((string) ($w['w'] ?? ''), 0, 60));
            if ($text === '') {
                continue;
            }
            $s = $num($w['s'] ?? 0, $p0, $p1);
            $e = $num($w['e'] ?? $s, $s, $p1);
            $words[] = ['s' => $s, 'e' => $e, 'w' => $text];
        }
        if ($words) {
            usort($words, fn($a, $b) => $a['s'] <=> $b['s']);
            $lines[] = ['s' => $words[0]['s'], 'e' => max(array_column($words, 'e')), 'words' => $words];
        }
    }
    usort($lines, fn($a, $b) => $a['s'] <=> $b['s']);
    // Selama persiapan berjalan, baris subtitle & segmen milik proses persiapan (belum bisa diedit)
    if (empty($current['pending'])) {
        $edit['lines'] = $lines;
    }

    $hk = $in['hook'] ?? [];
    $edit['hook'] = [
        'enabled' => !empty($hk['enabled']),
        'text' => trim(mb_substr((string) ($hk['text'] ?? ''), 0, 120)),
        'duration' => $num($hk['duration'] ?? 3.5, 0.5, 15),
        'font' => sub_font_key($hk['font'] ?? null),
        'size' => (int) $num($hk['size'] ?? 68, 30, 140),
        'bold' => !empty($hk['bold']),
        'weight' => sub_font_weight($hk),
        'italic' => !empty($hk['italic']),
        'underline' => !empty($hk['underline']),
        'spacing' => round($num($hk['spacing'] ?? 0, -5, 30), 1),
        'align' => in_array($hk['align'] ?? '', ['left', 'center', 'right'], true) ? $hk['align'] : 'center',
        'color' => $hex($hk['color'] ?? '', '#111111'),
        'opacity' => (int) $num($hk['opacity'] ?? 100, 0, 100),
        'bg' => $hex($hk['bg'] ?? '', '#FFFFFF'),
        'bg_opacity' => (int) $num($hk['bg_opacity'] ?? 100, 0, 100),
        'anim' => anim_sanitize($hk['anim'] ?? null, HOOK_ANIM),
        'rot' => round($num($hk['rot'] ?? 0, -180, 180), 1),
    ];
    // Rotasi: titik tengah kotak teks relatif ke titik jangkar (diukur di preview), untuk titik putar render
    $rc = fn(array $x) => abs((float) ($x['rot'] ?? 0)) >= 0.05 && is_array($x['rc'] ?? null)
        ? ['rc' => [(int) $num($x['rc'][0] ?? 0, -2000, 2000), (int) $num($x['rc'][1] ?? 0, -2000, 2000)]] : [];
    $edit['hook'] += $rc($edit['hook'] + ['rc' => $hk['rc'] ?? null]);
    // Posisi hook hasil geser di preview (null = posisi bawaan sesuai layout)
    if (isset($hk['x']) && is_numeric($hk['x'])) {
        $edit['hook']['x'] = round($num($hk['x'], 0.03, 0.97), 4);
    }
    if (isset($hk['y']) && is_numeric($hk['y'])) {
        $edit['hook']['y'] = round($num($hk['y'], 0.02, 0.95), 4);
    }
    // Item timeline (media, teks, efek, musik) biasanya memakai detik video asli (rentang editor p0..p1).
    // Item yang digeser ke bagian footage / intro menempel ke footage itu: ref = id footage, s/e = detik dari awal footage itu
    // di video akhir (boleh berlanjut melewati sambungan ke clip). Footage-nya dicek setelah daftar footage disanitasi.
    $refRange = fn(array $it) => !empty($it['ref']) && is_string($it['ref']) && $it['ref'] !== 'main'
        ? [['ref' => preg_replace('/[^a-z0-9]/', '', $it['ref'])], -600.0, 3600.0] : [[], $p0 - 600.0, $p1 + 600.0];   // item clip boleh memanjang ke footage tambahan (lihat edit_spill_main)
    // Media (gambar) di timeline: waktu tampil absolut, posisi titik tengah & lebar sebagai pecahan layar 1080x1920
    $edit['media'] = [];
    foreach (array_slice((array) ($in['media'] ?? []), 0, 150) as $m) {
        $isVid = media_video_ok($m['file'] ?? null);
        if (!$isVid && !overlay_file_ok($m['file'] ?? null)) {
            continue;
        }
        [$ref, $lo, $hi] = $refRange($m);
        $s = $num($m['s'] ?? $lo, $lo, $hi);
        if ($isVid) {
            // Lapisan video (mis. footage clip narasi): diputar dari detik vin file-nya, boleh lebih besar dari layar (dipotong di tepi)
            // & dibatasi kotak 'box' (area video bingkai, pecahan layar [kiri, atas, kanan, bawah])
            $vdur = $num($m['vdur'] ?? 0, 0, 3600);
            $vin = $num($m['vin'] ?? 0, 0, max(0, $vdur - 0.2));
            $b = array_map(fn($v) => (float) $v, array_slice(array_values((array) ($m['box'] ?? [])), 0, 4));
            $box = count($b) === 4 && $b[2] - $b[0] > 0.05 && $b[3] - $b[1] > 0.05 && min($b) >= 0 && max($b) <= 1 ? array_map(fn($v) => round($v, 4), $b) : null;
            $edit['media'][] = $ref + [
                'id' => preg_replace('/[^a-z0-9]/', '', (string) ($m['id'] ?? '')) ?: bin2hex(random_bytes(4)),
                'file' => $m['file'],
                'name' => mb_substr((string) ($m['name'] ?? ''), 0, 80),
                's' => round($s, 3),
                'e' => round($num($m['e'] ?? $s + 3, $s + 0.2, $vdur > 0 ? min($hi, $s + max(0.2, $vdur - $vin)) : $hi), 3),
                'x' => round($num($m['x'] ?? 0.5, -3, 4), 4),
                'y' => round($num($m['y'] ?? 0.5, -3, 4), 4),
                'w' => round($num($m['w'] ?? 1, 0.05, 6), 4),
                'opacity' => (int) $num($m['opacity'] ?? 100, 0, 100),
                'anim' => anim_sanitize($m['anim'] ?? null),
                'gfx' => null,
                'video' => true,
                'vin' => round($vin, 3),
                'vdur' => round($vdur, 3),
                'ar' => round($num($m['ar'] ?? 0.5625, 0.1, 10), 5),   // tinggi / lebar
            ] + ($box ? ['box' => $box] : []) + (isset($m['scene']) ? ['scene' => (int) $num($m['scene'] ?? 0, 0, 999)] : [])
                + (media_is_main($m) ? ['main' => true] : []);
            continue;
        }
        $edit['media'][] = $ref + [
            'id' => preg_replace('/[^a-z0-9]/', '', (string) ($m['id'] ?? '')) ?: bin2hex(random_bytes(4)),
            'file' => $m['file'],
            'name' => mb_substr((string) ($m['name'] ?? ''), 0, 80),
            's' => round($s, 3),
            'e' => round($num($m['e'] ?? $s + 3, $s + 0.2, $hi), 3),
            'x' => round($num($m['x'] ?? 0.5, -0.5, 1.5), 4),
            'y' => round($num($m['y'] ?? 0.5, -0.5, 1.5), 4),
            'w' => round($num($m['w'] ?? 0.6, 0.05, 1.5), 4),
            'opacity' => (int) $num($m['opacity'] ?? 100, 0, 100), // transparansi gambar / grafik, persen
            'anim' => anim_sanitize($m['anim'] ?? null),
            'gfx' => gfx_sanitize($m['gfx'] ?? null),
        ] + (in_array($m['fill'] ?? '', ['cover', 'blur'], true) && empty($m['gfx']) ? ['fill' => $m['fill']] : []); // isi layar: penuh / blur
    }
    // Footage utama (clip narasi) selalu paling bawah: di depan array media (urutan array = urutan tumpuk)
    usort($edit['media'], fn($a, $b) => (int) empty($a['main']) <=> (int) empty($b['main']));
    // Teks tambahan bebas (panel Teks): waktu absolut, posisi jangkar x & tepi atas y (pecahan layar), gaya teks sendiri
    $edit['texts'] = [];
    foreach (array_slice((array) ($in['texts'] ?? []), 0, 60) as $tx) {
        $text = trim(mb_substr((string) ($tx['text'] ?? ''), 0, 200));
        if ($text === '') {
            continue;
        }
        [$ref, $lo, $hi] = $refRange($tx);
        $s = $num($tx['s'] ?? $lo, $lo, $hi);
        $edit['texts'][] = $ref + [
            'id' => preg_replace('/[^a-z0-9]/', '', (string) ($tx['id'] ?? '')) ?: bin2hex(random_bytes(4)),
            'text' => $text,
            's' => round($s, 3),
            'e' => round($num($tx['e'] ?? $s + 3, $s + 0.2, $hi), 3),
            'x' => round($num($tx['x'] ?? 0.5, -0.2, 1.2), 4),
            'y' => round($num($tx['y'] ?? 0.45, 0, 0.98), 4),
            'font' => sub_font_key($tx['font'] ?? null),
            'size' => (int) $num($tx['size'] ?? 64, 20, 200),
            'bold' => !empty($tx['bold']),
            'weight' => sub_font_weight($tx),
            'italic' => !empty($tx['italic']),
            'underline' => !empty($tx['underline']),
            'spacing' => round($num($tx['spacing'] ?? 0, -5, 30), 1),
            'align' => in_array($tx['align'] ?? '', ['left', 'center', 'right'], true) ? $tx['align'] : 'center',
            'color' => $hex($tx['color'] ?? '', '#FFFFFF'),
            'opacity' => (int) $num($tx['opacity'] ?? 100, 0, 100),
            'stroke' => $hex($tx['stroke'] ?? '', '#000000'),
            'stroke_w' => round($num($tx['stroke_w'] ?? 0, 0, 20), 1),
            'bg' => $hex($tx['bg'] ?? '', '#000000'),
            'bg_opacity' => (int) $num($tx['bg_opacity'] ?? 0, 0, 100),
            'anim' => anim_sanitize($tx['anim'] ?? null),
            'rot' => round($num($tx['rot'] ?? 0, -180, 180), 1),
        ] + $rc(['rot' => $tx['rot'] ?? 0, 'rc' => $tx['rc'] ?? null]);
    }
    // Efek transisi overlay: jenis preset, waktu absolut, intensitas (persen)
    $edit['effects'] = [];
    foreach (array_slice((array) ($in['effects'] ?? []), 0, 30) as $fx) {
        if (!isset(EFFECT_PRESETS[$fx['type'] ?? ''])) {
            continue;
        }
        [$ref, $lo, $hi] = $refRange($fx);
        $s = $num($fx['s'] ?? $lo, $lo, $hi);
        $edit['effects'][] = $ref + [
            'id' => preg_replace('/[^a-z0-9]/', '', (string) ($fx['id'] ?? '')) ?: bin2hex(random_bytes(4)),
            'type' => $fx['type'],
            's' => round($s, 3),
            'e' => round($num($fx['e'] ?? $s + 1, $s + 0.2, $hi), 3),
            'intensity' => (int) $num($fx['intensity'] ?? 100, 0, 100),
        ] + (EFFECT_PRESETS[$fx['type']]['kind'] === 'zoom'
            ? ['fx' => round($num($fx['fx'] ?? 0.5, 0, 1), 3), 'fy' => round($num($fx['fy'] ?? 0.42, 0, 1), 3)] : []);
    }
    $ov = (array) ($in['overlay'] ?? []);
    $file = overlay_file_ok($ov['file'] ?? null) ? $ov['file'] : '';
    $edit['overlay'] = [
        'enabled' => $file !== '' && !empty($ov['enabled']),
        'file' => $file,
        'pos' => in_array($ov['pos'] ?? '', ['top', 'center', 'bottom'], true) ? $ov['pos'] : 'bottom',
        'size' => round($num($ov['size'] ?? 0.9, 0.1, 1), 3),
        'offset' => (int) $num($ov['offset'] ?? 0, -600, 600),
    ];
    // Footage tambahan di awal (pre) / akhir (post) clip: gambar (durasi bebas, bawaan 5 dtk) atau video (durasi videonya)
    $edit['footage'] = [];
    foreach (array_slice((array) ($in['footage'] ?? []), 0, 20) as $f) {
        if (!footage_file_ok($f['file'] ?? null)) {
            continue;
        }
        $isVideo = footage_is_video($f['file']);
        $edit['footage'][] = [
            'id' => preg_replace('/[^a-z0-9]/', '', (string) ($f['id'] ?? '')) ?: bin2hex(random_bytes(4)),
            'file' => $f['file'],
            'name' => mb_substr((string) ($f['name'] ?? ''), 0, 80),
            'kind' => $isVideo ? 'video' : 'image',
            'pos' => in_array($f['pos'] ?? '', ['pre', 'mid'], true) ? $f['pos'] : 'post',
            'dur' => round($num($f['dur'] ?? 5, 0.5, $isVideo ? 600 : 60), 3),
            'vol' => (int) $num($f['vol'] ?? 100, 0, 200), // volume suara footage video (100 = asli, 0 = senyap)
        ] + (!empty($f['mute']) ? ['mute' => true] : []) // dibisukan per item lewat tombol suara track + (is_array($f['lay'] ?? null) ? ['lay' => foot_lay_sanitize($f['lay'], $num)] : []) // layout footage (lihat footage_fit() di clip.php)
 + (($f['role'] ?? '') === 'hook' ? ['role' => 'hook'] : []) // footage hook dari Clip film: headline AI menempel di sini
          + (!$isVideo && is_array($f['intro'] ?? null) ? intro_sanitize($f, $num, $p0, $p1) : [])
          + (($f['pos'] ?? '') === 'mid' ? ['at' => round($num($f['at'] ?? $p0, $p0, $p1), 3)] : []); // footage sisipan: detik video asli titik sisipnya
    }
    // Sound effect (track SFX): menempel ke clip utama (ref 'main', at = detik video asli) atau ke footage (ref = id, at = detik di footage)
    $feet = array_column($edit['footage'], 'dur', 'id');
    $edit['sfx'] = [];
    foreach (array_slice((array) ($in['sfx'] ?? []), 0, 60) as $x) {
        $ref = (string) ($x['ref'] ?? 'main');
        if (!sfx_file_ok($x['file'] ?? null) || ($ref !== 'main' && !isset($feet[$ref]))) {
            continue;
        }
        $edit['sfx'][] = [
            'id' => preg_replace('/[^a-z0-9]/', '', (string) ($x['id'] ?? '')) ?: bin2hex(random_bytes(4)),
            'file' => $x['file'],
            'name' => mb_substr((string) ($x['name'] ?? ''), 0, 80),
            'dur' => round($num($x['dur'] ?? 1, 0.02, 60), 3),
            'ref' => $ref,
            'at' => round($ref === 'main' ? $num($x['at'] ?? $p0, $p0, $p1) : $num($x['at'] ?? 0, 0, $feet[$ref]), 3),
            'vol' => (int) $num($x['vol'] ?? 100, 0, 200),
        ] + (!empty($x['mute']) ? ['mute' => true] : []) + (!empty($x['tr']) ? ['tr' => preg_replace('/[^a-z0-9]/', '', (string) $x['tr'])] : []); // terikat ke transisi (posisi ikut durasinya)
    }
    // Musik latar dari pustaka musik: waktu absolut (s..e), off = detik lagu yang diputar di s, volume & fade
    $edit['music'] = [];
    foreach (array_slice((array) ($in['music'] ?? []), 0, 10) as $m) {
        if (!music_file_ok($m['file'] ?? null)) {
            continue;
        }
        [$ref, $lo, $hi] = $refRange($m);
        $s = $num($m['s'] ?? $lo, $lo, $hi);
        $len = $num($m['dur'] ?? 600, 0.2, 3600);
        $edit['music'][] = $ref + [
            'id' => preg_replace('/[^a-z0-9]/', '', (string) ($m['id'] ?? '')) ?: bin2hex(random_bytes(4)),
            'file' => $m['file'],
            'name' => mb_substr((string) ($m['name'] ?? ''), 0, 80),
            'dur' => $len,
            's' => round($s, 3),
            // Tidak lebih panjang dari sisa lagu (durasi file − off)
            'e' => round($num($m['e'] ?? $s + $len, $s + 0.2, max($s + 0.2, min($hi, $s + $len - $num($m['off'] ?? 0, 0, $len)))), 3),
            'off' => $num($m['off'] ?? 0, 0, $len),
            'vol' => (int) $num($m['vol'] ?? 40, 0, 100),
            'mute' => !empty($m['mute']),
            'fin' => round($num($m['fin'] ?? 0, 0, 10), 1),
            'fout' => round($num($m['fout'] ?? 1.5, 0, 10), 1),
            'kf' => kf_sanitize($m['kf'] ?? [], $lo, $hi, 100), // keyframe volume musik
        ] + (($m['role'] ?? '') === 'ambience' ? ['role' => 'ambience'] : []); // Clip film: suara asli footage clip
    }
    // Item yang menempel ke footage yang sudah tidak ada dibuang
    foreach (['media', 'texts', 'effects', 'music'] as $k) {
        $edit[$k] = array_values(array_filter($edit[$k], fn($it) => !isset($it['ref']) || isset($feet[$it['ref']])));
    }
    // Kontrol track timeline: sembunyikan / kunci (+ bisukan untuk video & musik). Subtitle memakai saklar 'subtitles'.
    $tr = (array) ($in['tracks'] ?? []);
    $edit['tracks'] = [];
    foreach (['media', 'gfx', 'text', 'fx', 'sub', 'video', 'split', 'music', 'sfx'] as $k) {
        $t = (array) ($tr[$k] ?? []);
        // Track Split: hanya kunci (pita momen split tidak bisa diseret)
        $edit['tracks'][$k] = ['lock' => !empty($t['lock'])] + (!in_array($k, ['sub', 'split', 'music', 'sfx'], true) ? ['hide' => !empty($t['hide'])] : [])
            + (in_array($k, ['video', 'music', 'sfx'], true) ? ['mute' => !empty($t['mute'])] : []);
    }
    // Urutan lapisan di atas video (paling atas dulu)
    $edit['layers'] = edit_layer_order(['layers' => $in['layers'] ?? []]);
    // Transisi di sambungan menuju item (id footage / 'main'): jenis template & durasi
    $ids = array_merge(['main'], array_column($edit['footage'], 'id'));
    $edit['transitions'] = [];
    foreach ((array) ($in['transitions'] ?? []) as $k => $tr) {
        $k = (string) $k;
        if (in_array($k, $ids, true) && isset(TRANSITION_PRESETS[$tr['type'] ?? ''])) {
            $edit['transitions'][$k] = ['type' => $tr['type'], 'dur' => round($num($tr['dur'] ?? 0.5, 0.2, 2), 2)];
        }
    }
    // Animasi opening di awal video (null = tanpa opening)
    $op = $in['opening'] ?? null;
    $edit['opening'] = is_array($op) && isset(OPENING_PRESETS[$op['type'] ?? ''])
        ? ['type' => $op['type'], 'dur' => round($num($op['dur'] ?? OPENING_PRESETS[$op['type']]['dur'], 0.2, 5), 2)] : null;
    unset($edit['hook_intro']); // intro lama (dirakit saat render) diganti footage intro
    $edit['updated_at'] = time();
    return $edit;
}

/**
 * Data footage intro (menu Intro di editor): screenshot clip + grafik hook + suara AI yang membacakan hook.
 * Gambar akhirnya sudah jadi file footage biasa; data ini disimpan supaya intro bisa diedit & dibuat ulang.
 * vo = file suara (hookvo_*.wav di folder voice proyek) yang menjadi audio footage ini saat render.
 */
function intro_sanitize(array $f, callable $num, float $p0, float $p1): array
{
    $in = $f['intro'];
    $vo = (string) ($f['vo'] ?? '');
    return [
        'vo' => preg_match('/^hookvo_[a-f0-9]{32}\.wav$/', $vo) ? $vo : '',
        'intro' => [
            't' => round($num($in['t'] ?? $p0, $p0, $p1), 3),           // detik screenshot (waktu video asli)
            'gfx' => gfx_sanitize($in['gfx'] ?? null),
            'y' => round($num($in['y'] ?? 0.7, 0.05, 0.95), 4),          // posisi tengah grafik (bagian tinggi layar)
            'w' => round($num($in['w'] ?? 0.87, 0.3, 1), 4),
            'voice' => hook_voice_ok($in['voice'] ?? null) ? $in['voice'] : 'Puck',
            'style' => isset(TTS_STYLES[$in['style'] ?? '']) ? $in['style'] : 'auto',   // gaya baca suara AI
            'script' => mb_substr(trim((string) ($in['script'] ?? '')), 0, 300),       // naskah suara buatan user (kosong = dirapikan AI)
        ],
    ];
}

/** Layout footage tambahan: rasio bingkai (fit = utuh), background di luar bingkai, sudut, & posisi potongan. */
function foot_lay_sanitize(array $l, callable $num): array
{
    $ratio = (string) ($l['ratio'] ?? 'fit');
    return [
        'ratio' => $ratio === 'fit' || isset(FRAME_RATIOS[$ratio]) ? $ratio : 'fit',
        'bg' => ($l['bg'] ?? '') === 'solid' ? 'solid' : 'blur',
        'radius' => (int) $num($l['radius'] ?? 0, 0, 120),
        'fx' => round($num($l['fx'] ?? 0.5, 0, 1), 3),
        'fy' => round($num($l['fy'] ?? 0.5, 0, 1), 3),
    ];
}

/** File pustaka media: gambar (overlay/footage) atau video (footage). */
function footage_file_ok($file): bool
{
    return is_string($file) && preg_match('/^[a-f0-9]{40}\.(png|jpg|webp|mp4|mov|webm|m4v)$/', $file) && is_file(OVERLAY_DIR . "/$file");
}

/** File pustaka musik: nama sha1 + ekstensi audio di MUSIC_DIR. */
function music_file_ok($file): bool
{
    return is_string($file) && preg_match('/^[a-f0-9]{40}\.(mp3|m4a|aac|wav|ogg|flac)$/', $file) && is_file(MUSIC_DIR . "/$file");
}

/* ---------- Keyframe volume (audio clip & musik): [{t: detik absolut, v: persen, e: transisi ke keyframe berikutnya}] ---------- */
const KF_EASES = ['linear', 'ease', 'in', 'out', 'hold'];

function kf_sanitize($list, float $p0, float $p1, int $maxV): array
{
    $out = [];
    foreach (array_slice((array) $list, 0, 50) as $k) {
        if (!is_array($k) || !is_numeric($k['t'] ?? null)) {
            continue;
        }
        $out[] = ['t' => round(max($p0, min($p1, (float) $k['t'])), 3), 'v' => (int) max(0, min($maxV, (int) round((float) ($k['v'] ?? 100)))),
            'e' => in_array($k['e'] ?? '', KF_EASES, true) ? $k['e'] : 'ease'];
    }
    usort($out, fn($a, $b) => $a['t'] <=> $b['t']);
    // Keyframe di waktu yang sama: yang terakhir dipakai
    $uniq = [];
    foreach ($out as $k) {
        $uniq[(string) $k['t']] = $k;
    }
    return array_values($uniq);
}

/**
 * Ekspresi ffmpeg (filter volume, eval=frame) untuk kurva keyframe. $t0 = waktu absolut yang menjadi t=0 di filter.
 * Antar keyframe: linear, ease (pelan di awal & akhir), in (makin cepat), out (makin pelan), hold (tetap lalu lompat).
 * Sebelum keyframe pertama / sesudah terakhir: nilai keyframe itu. Sama dengan kfValue() di editor.
 */
function volume_kf_expr(array $kfs, float $t0): string
{
    usort($kfs, fn($a, $b) => $a['t'] <=> $b['t']);
    $n = count($kfs);
    $f = fn($i) => sprintf('%.4f', $kfs[$i]['v'] / 100);
    $T = fn($i) => sprintf('%.3f', $kfs[$i]['t'] - $t0);
    $expr = $f($n - 1);
    for ($i = $n - 2; $i >= 0; $i--) {
        $len = max(0.001, $kfs[$i + 1]['t'] - $kfs[$i]['t']);
        $p = sprintf('clip((t-%s)/%.3f,0,1)', $T($i), $len);
        $ease = match ($kfs[$i]['e']) {
            'hold' => '0',
            'in' => "($p)*($p)",
            'out' => "(1-(1-$p)*(1-$p))",
            'ease' => "($p)*($p)*(3-2*($p))",
            default => $p,
        };
        $seg = sprintf('%s+(%s-%s)*%s', $f($i), $f($i + 1), $f($i), $ease);
        $expr = sprintf('if(lt(t,%s),%s,%s)', $T($i + 1), $seg, $expr);
    }
    return $expr;
}

/** Pustaka musik bersama untuk semua proyek (storage/music.json), terbaru dulu. */
function read_music_library(): array
{
    $lib = json_decode((string) @file_get_contents(STORAGE_DIR . '/music.json'), true);
    return array_values(array_filter(is_array($lib) ? $lib : [], fn($m) => music_file_ok($m['file'] ?? null)));
}

function write_music_library(array $lib): void
{
    file_put_contents(STORAGE_DIR . '/music.json', json_encode(array_slice($lib, 0, 500), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX);
    @chmod(STORAGE_DIR . '/music.json', 0666);
}

/** Taruh lagu (file sudah ada di MUSIC_DIR) paling atas di pustaka; lagu yang sama tidak dobel. Sumber: upload | download. */
function music_library_put(string $file, string $name, float $dur, string $from): array
{
    $lib = array_values(array_filter(read_music_library(), fn($m) => $m['file'] !== $file));
    array_unshift($lib, ['file' => $file, 'name' => mb_substr(trim($name) ?: 'Musik', 0, 80), 'dur' => round($dur, 3), 'added' => time(), 'from' => $from]);
    write_music_library($lib);
    return $lib;
}

/**
 * Masukkan hasil unduhan audio (MP3/WAV di folder downloads) ke pustaka musik.
 * Memakai hard link supaya tidak memakan ruang disk dua kali (salin biasa kalau link gagal).
 */
function music_library_import(string $path, string $name): void
{
    $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
    $dur = (float) trim((string) sh_out(sh_arg(FFPROBE) . ' -v error -show_entries format=duration -of csv=p=0 ' . sh_arg($path)));
    if (!in_array($ext, ['mp3', 'm4a', 'aac', 'wav', 'ogg', 'flac'], true) || $dur < 1) {
        return;
    }
    if (!is_dir(MUSIC_DIR)) {
        @mkdir(MUSIC_DIR, 0777, true);
        @chmod(MUSIC_DIR, 0777);
    }
    $file = sha1_file($path) . ".$ext";
    $dest = MUSIC_DIR . "/$file";
    if (!is_file($dest) && !@link($path, $dest) && !copy($path, $dest)) {
        return;
    }
    @chmod($dest, 0666);
    music_library_put($file, $name, $dur, 'download');
}

/**
 * Potongan musik yang masuk ke clip, waktunya relatif ke awal clip:
 * [file, mulai di clip, panjang, mulai di lagu, volume 0..1, fade in, fade out]. Kosong kalau track musik dibisukan.
 */
function edit_music_relative(array $edit): array
{
    if (!empty($edit['tracks']['music']['mute'])) {
        return [];
    }
    [$t0, $t1] = $edit['trim'];
    $out = [];
    foreach ($edit['music'] ?? [] as $m) {
        $s = max((float) $m['s'], $t0);
        $e = min((float) $m['e'], $t1);
        if ($e - $s < 0.1 || $m['vol'] <= 0 || !empty($m['mute']) || !music_file_ok($m['file'])) {
            continue;
        }
        $len = $e - $s;
        $out[] = ['file' => MUSIC_DIR . '/' . $m['file'], 'at' => $s - $t0, 'len' => $len, 'off' => $m['off'] + ($s - $m['s']),
            'vol' => $m['vol'] / 100, 'fin' => min($m['fin'], $len / 2), 'fout' => min($m['fout'], $len / 2),
            // Keyframe: t=0 filter = awal potongan musik di clip
            'kfexpr' => !empty($m['kf']) ? volume_kf_expr($m['kf'], $s) : null];
    }
    return $out;
}

/** File sound effect di pustaka SFX: bawaan (paper_rip.wav) atau unggahan (sha1.ext). */
function sfx_file_ok($file): bool
{
    return is_string($file) && preg_match('/^[a-z0-9_]{3,64}\.(wav|mp3|m4a|aac|ogg|flac)$/', $file) && is_file(SFX_DIR . "/$file");
}

/** Pustaka SFX: bawaan (dibuat sekali oleh tools/sfx_gen.py) lalu unggahan user. [{file, name, dur, builtin}] */
function sfx_library(): array
{
    $manifest = SFX_DIR . '/manifest.json';
    // Dibuat ulang saat belum ada / saat SFX bawaan baru ditambahkan (kamera shutter dkk.)
    if (!is_file($manifest) || !is_file(SFX_DIR . '/camera_shutter.wav')) {
        @mkdir(SFX_DIR, 0777, true);
        @chmod(SFX_DIR, 0777);
        sh_exec(sh_arg(PYTHON) . ' ' . sh_arg(APP_DIR . '/tools/sfx_gen.py') . ' --out ' . sh_arg(SFX_DIR) . ' 2>&1');
    }
    $built = (array) json_decode((string) @file_get_contents($manifest), true);
    // Detik puncak tiap SFX bawaan dihitung sekali lalu disimpan di manifest
    if ($built && !isset($built[0]['peak'])) {
        $built = array_map(fn($s) => $s + ['peak' => audio_peak(SFX_DIR . '/' . $s['file'])], $built);
        @file_put_contents($manifest, json_encode($built, JSON_UNESCAPED_UNICODE));
    }
    $built = array_map(fn($s) => $s + ['builtin' => true] + ($s['file'] === 'paper_rip.wav' ? ['tag' => 'paper'] : []), $built);
    $user = json_decode((string) @file_get_contents(STORAGE_DIR . '/sfx.json'), true);
    return array_values(array_filter([...$built, ...(is_array($user) ? $user : [])], fn($s) => sfx_file_ok($s['file'] ?? null)));
}

/** API key ElevenLabs (storage/elevenlabs.key, tidak bisa diakses lewat web); kosong = fitur SFX AI tidak aktif. */
function elevenlabs_key(): string
{
    return trim((string) @file_get_contents(STORAGE_DIR . '/elevenlabs.key'));
}

/**
 * Detik puncak (bagian paling keras) sebuah file audio: dipakai menyelaraskan SFX dengan momen visual,
 * mis. bunyi robekan dengan saat kertas mulai robek di transisi. Jendela RMS 40 ms.
 */
function audio_peak(string $path): float
{
    $pcm = (string) sh_out(sh_arg(FFMPEG) . ' -hide_banner -nostdin -loglevel error -i ' . sh_arg($path)
        . ' -ac 1 -ar 8000 -f s16le - 2>/dev/null');
    $s = $pcm !== '' ? array_values(unpack('s*', $pcm)) : [];
    $win = 320;
    [$best, $at] = [-1.0, 0];
    for ($i = 0; $i + $win <= count($s); $i += 80) {
        $e = 0.0;
        for ($k = $i; $k < $i + $win; $k += 4) {
            $e += $s[$k] * $s[$k];
        }
        if ($e > $best) {
            [$best, $at] = [$e, $i];
        }
    }
    return round(($at + $win / 2) / 8000, 3);
}

/**
 * Buat sound effect dari deskripsi teks lewat ElevenLabs Sound Effects, simpan ke pustaka SFX.
 * $dur null = durasi ditentukan AI. $tag mis. 'paper' = SFX kertas robek untuk transisi kertas.
 */
function sfx_generate_ai(string $text, ?float $dur, string $name, string $tag = ''): array
{
    $key = elevenlabs_key();
    if ($key === '') {
        throw new RuntimeException('API key ElevenLabs belum diatur.');
    }
    $body = ['text' => $text, 'prompt_influence' => 0.5] + ($dur ? ['duration_seconds' => max(0.5, min(22, $dur))] : []);
    $ch = http_init('https://api.elevenlabs.io/v1/sound-generation?output_format=mp3_44100_128');
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($body, JSON_UNESCAPED_UNICODE),
        CURLOPT_HTTPHEADER => ['xi-api-key: ' . $key, 'Content-Type: application/json', 'Accept: audio/mpeg'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 120,
    ]);
    $res = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $type = (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
    curl_close($ch);
    if ($res === false) {
        throw new RuntimeException('Tidak bisa terhubung ke ElevenLabs. Periksa internet lalu coba lagi.');
    }
    if ($code !== 200 || !str_contains($type, 'audio')) {
        $err = json_decode((string) $res, true)['detail'] ?? [];
        $status = is_array($err) ? (string) ($err['status'] ?? '') : '';
        throw new RuntimeException(match (true) {
            $status === 'missing_permissions' => 'API key ElevenLabs belum punya izin Sound Effects. Buka elevenlabs.io → Developers → API Keys, edit key ini, lalu aktifkan izin "Sound Effects".',
            $status === 'quota_exceeded' || $code === 402 => 'Kredit ElevenLabs habis. Isi ulang kredit atau tunggu periode berikutnya.',
            $code === 401 => 'API key ElevenLabs tidak valid.',
            $code === 429 => 'ElevenLabs sedang sibuk / batas pemakaian tercapai. Coba lagi sebentar.',
            default => 'ElevenLabs gagal membuat sound effect' . (is_array($err) && !empty($err['message']) ? ': ' . $err['message'] : " (HTTP $code)."),
        });
    }
    sfx_library(); // pastikan folder pustaka ada
    $file = sha1((string) $res) . '.mp3';
    file_put_contents(SFX_DIR . "/$file", $res);
    @chmod(SFX_DIR . "/$file", 0666);
    $len = (float) trim((string) sh_out(sh_arg(FFPROBE) . ' -v error -show_entries format=duration -of csv=p=0 ' . sh_arg(SFX_DIR . "/$file")));
    $user = json_decode((string) @file_get_contents(STORAGE_DIR . '/sfx.json'), true) ?: [];
    $user[] = ['file' => $file, 'name' => mb_substr($name, 0, 80), 'dur' => round($len, 3), 'ai' => true, 'prompt' => mb_substr($text, 0, 300),
        'peak' => audio_peak(SFX_DIR . "/$file")] + ($tag !== '' ? ['tag' => $tag] : []);
    write_sfx_uploads($user);
    return end($user);
}

/** Simpan daftar SFX unggahan user (bawaan tidak disimpan di sini). */
function write_sfx_uploads(array $list): void
{
    $path = STORAGE_DIR . '/sfx.json';
    file_put_contents($path, json_encode(array_values($list), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX);
    @chmod($path, 0666);
}

/**
 * Detik awal tiap potongan di video akhir (footage awal, clip yang dipertahankan, footage akhir; sama dengan footage_concat()):
 * [[id footage | 'main' => detik], panjang total, rentang clip yang dipertahankan (relatif awal trim)].
 */
function edit_output_starts(array $edit): array
{
    [$t0, $t1] = $edit['trim'];
    $keep = edit_keep_ranges($edit) ?: [[0, $t1 - $t0]];
    $mainLen = array_sum(array_map(fn($r) => $r[1] - $r[0], $keep));
    $start = [];
    $pos = 0.0;
    foreach (edit_footage_sequence($edit) ?: ['main'] as $it) {
        $start[$it === 'main' ? 'main' : $it['id']] = $pos;
        $pos += $it === 'main' ? $mainLen : (isset($it['main']) ? $it['main'][1] - $it['main'][0] : (float) $it['dur']);
    }
    return [$start, $pos, $keep];
}

/**
 * Item clip (tanpa ref) yang memanjang melewati awal / akhir clip ke footage tambahan: dijadikan item video akhir (ref 'main',
 * s/e = detik dari awal clip di video akhir) supaya ikut tampil di atas footage. Sebelum awal clip = footage awal, sesudah akhir
 * clip = footage akhir (sama dengan timeline editor). Tanpa footage di sisi itu, item tetap terpotong di batas clip seperti biasa.
 */
function edit_spill_main(array $edit): array
{
    $seq = edit_footage_sequence($edit) ?: ['main'];
    $mainIdx = array_keys(array_filter($seq, 'seq_is_main'));
    $hasPre = $mainIdx[0] > 0;
    $hasPost = end($mainIdx) < count($seq) - 1;
    $mids = edit_mid_footage($edit);
    $M = array_sum(array_map(fn($f) => (float) $f['dur'], $mids));
    if (!$hasPre && !$hasPost) {
        return $edit;
    }
    [$p0, $p1] = $edit['pad'];
    [$t0, $t1] = $edit['trim'];
    [, , $keep] = edit_output_starts($edit);
    $K = array_sum(array_map(fn($r) => $r[1] - $r[0], $keep));
    $map = function (float $x) use ($p0, $p1, $t0, $t1, $keep, $K, $mids, $M): float {
        if ($x < $p0) {
            return $x - $p0;
        }
        if ($x > $p1) {
            return $K + $M + $x - $p1;
        }
        $rel = max($t0, min($t1, $x)) - $t0;
        $acc = 0.0;
        foreach ($keep as [$a, $b]) {
            if ($rel < $b) {
                return $acc + max(0, $rel - $a) + edit_mids_before($mids, $x);
            }
            $acc += $b - $a;
        }
        return $K + $M;
    };
    foreach (['media', 'texts', 'effects', 'music'] as $k) {
        foreach ($edit[$k] ?? [] as $i => $it) {
            if (!empty($it['ref']) || !(($hasPre && $it['s'] < $p0 - 0.001) || ($hasPost && $it['e'] > $p1 + 0.001))) {
                continue;
            }
            $s = $map((float) $it['s']);
            $d = $s - (float) $it['s'];
            $it = ['ref' => 'main', 's' => round($s, 3), 'e' => round($map((float) $it['e']), 3)] + $it;
            if (!empty($it['kf'])) {   // keyframe ikut bergeser ke satuan item yang baru
                $it['kf'] = array_map(fn($p) => ['t' => round($p['t'] + $d, 3)] + $p, $it['kf']);
            }
            $edit[$k][$i] = $it;
        }
    }
    return $edit;
}

/** Resep edit tanpa item yang menempel ke footage (dirender seperti biasa di clip), dan daftar item yang menempel ke footage. */
function edit_split_ref(array $edit): array
{
    $edit = edit_spill_main($edit);
    $ref = [];
    foreach (['media', 'texts', 'effects', 'music'] as $k) {
        $ref[$k] = array_values(array_filter($edit[$k] ?? [], fn($it) => !empty($it['ref'])));
        $edit[$k] = array_values(array_filter($edit[$k] ?? [], fn($it) => empty($it['ref'])));
    }
    return [$edit, $ref];
}

/**
 * Item yang menempel ke footage dipindah ke waktu video akhir (detik dari awal video), untuk dirender di lapisan paling akhir.
 * Mengembalikan resep "video akhir" (trim = [0, total]) berisi item-item itu saja, atau null kalau tidak ada.
 */
function edit_ref_output(array $edit, array $ref): ?array
{
    if (!array_filter($ref)) {
        return null;
    }
    [$start, $total] = edit_output_starts($edit);
    $g = ['trim' => [0.0, $total], 'pad' => [0.0, $total], 'tracks' => $edit['tracks'] ?? [], 'layers' => $edit['layers'] ?? [],
        'layout' => $edit['layout'] ?? 'speaker', 'style' => $edit['style'] ?? [], 'hook' => ['enabled' => false] + ($edit['hook'] ?? []),
        'overlay' => ['enabled' => false], 'media' => [], 'texts' => [], 'effects' => [], 'music' => []];
    foreach ($ref as $k => $items) {
        foreach ($items as $it) {
            if (!isset($start[$it['ref']])) {
                continue;
            }
            $o = $start[$it['ref']];
            $s = max(0, $o + $it['s']);
            $e = min($total, $o + $it['e']);
            if ($e - $s < 0.05) {
                continue;
            }
            // Musik: bagian lagu yang terpotong di depan (s < 0) dilewati; keyframe ikut digeser ke waktu video akhir
            $extra = $k === 'music' ? ['off' => $it['off'] + ($s - ($o + $it['s'])),
                'kf' => array_map(fn($p) => ['t' => $p['t'] + $o] + $p, $it['kf'] ?? [])] : [];
            $g[$k][] = ['s' => $s, 'e' => $e] + $extra + $it;
        }
    }
    return $g;
}

/**
 * Sound effect di video akhir (setelah bagian terhapus dibuang & footage disambung): [file, detik di video akhir, panjang, volume].
 * Urutan video akhir = footage awal, clip (bagian yang dipertahankan), footage akhir, sama dengan footage_concat().
 */
function edit_sfx_output(array $edit): array
{
    if (empty($edit['sfx']) || !empty($edit['tracks']['sfx']['mute'])) {
        return [];
    }
    [$t0] = $edit['trim'];
    [$start, , $keep] = edit_output_starts($edit);
    $mids = edit_mid_footage($edit);
    $out = [];
    foreach ($edit['sfx'] as $x) {
        if (!isset($start[$x['ref']]) || $x['vol'] <= 0 || !empty($x['mute']) || !sfx_file_ok($x['file'])) {
            continue;
        }
        if ($x['ref'] === 'main') {
            // Detik video asli → detik clip yang dipertahankan; SFX di luar trim / di bagian terhapus tidak dipakai
            $rel = $x['at'] - $t0;
            $at = null;
            $acc = 0.0;
            foreach ($keep as [$a, $b]) {
                if ($rel >= $a - 0.001 && $rel < $b) {
                    $at = $acc + max(0, $rel - $a);
                    break;
                }
                $acc += $b - $a;
            }
            if ($at === null) {
                continue;
            }
            $at += edit_mids_before($mids, (float) $x['at']);   // footage sisipan sebelum titik ini ikut menggeser
        } else {
            $at = (float) $x['at'];
        }
        $out[] = ['file' => SFX_DIR . '/' . $x['file'], 'at' => $start[$x['ref']] + $at, 'len' => (float) $x['dur'], 'off' => 0,
            'vol' => $x['vol'] / 100, 'fin' => 0, 'fout' => 0];
    }
    return $out;
}

function footage_is_video(string $file): bool
{
    return (bool) preg_match('/\.(mp4|mov|webm|m4v)$/', $file);
}

/**
 * Urutan potongan video akhir: footage awal, 'main' (clip hasil render), footage akhir. Kosong kalau tidak ada footage.
 * Ada footage sisipan (pos 'mid', di sambungan potongan clip): clip dipecah jadi potongan ['id' => 'main' | 'main.N',
 * 'main' => [detik awal, detik akhir] di clip hasil render] dengan footage sisipan di antaranya.
 */
function edit_footage_sequence(array $edit): array
{
    $items = array_values(array_filter($edit['footage'] ?? [], fn($f) => footage_file_ok($f['file'] ?? null)));
    if (!$items) {
        return [];
    }
    $mids = edit_mid_footage($edit, $items);
    $main = ['main'];
    if ($mids) {
        [$t0, $t1] = $edit['trim'];
        $keep = edit_keep_ranges($edit) ?: [[0, $t1 - $t0]];
        $K = array_sum(array_map(fn($r) => $r[1] - $r[0], $keep));
        $main = [];
        $a = 0.0;
        $n = 0;
        foreach ($mids as $f) {
            if ($f['k'] - $a > 0.04) {
                $main[] = ['id' => $n++ ? "main.$n" : 'main', 'main' => [round($a, 3), round($f['k'], 3)]];
            }
            $main[] = $f;
            $a = $f['k'];
        }
        $main[] = ['id' => $n ? 'main.' . ($n + 1) : 'main', 'main' => [round($a, 3), round($K, 3)]];
    }
    return [...array_filter($items, fn($f) => $f['pos'] === 'pre'), ...$main, ...array_filter($items, fn($f) => !in_array($f['pos'], ['pre', 'mid'], true))];
}

/** Potongan sequence ini bagian dari clip utama? ('main' atau potongan clip di antara footage sisipan) */
function seq_is_main($it): bool
{
    return $it === 'main' || (is_array($it) && isset($it['main']));
}

/**
 * Footage sisipan yang dipakai (titik sisip di dalam bagian clip yang dipertahankan), urut menurut titik sisip.
 * k = detik clip hasil render (bagian dipertahankan) tempat footage itu disisipkan.
 */
function edit_mid_footage(array $edit, ?array $items = null): array
{
    [$t0, $t1] = $edit['trim'];
    $keep = edit_keep_ranges($edit) ?: [[0, $t1 - $t0]];
    $out = [];
    foreach ($items ?? ($edit['footage'] ?? []) as $i => $f) {
        if (($f['pos'] ?? '') !== 'mid' || !isset($f['at']) || $f['at'] <= $t0 + 0.01 || $f['at'] >= $t1 - 0.01 || !footage_file_ok($f['file'] ?? null)) {
            continue;
        }
        $rel = (float) $f['at'] - $t0;
        $k = 0.0;
        foreach ($keep as [$a, $b]) {
            $k += max(0, min($rel, $b) - $a);
        }
        $out[] = $f + ['k' => round($k, 3), '_i' => $i];
    }
    usort($out, fn($x, $y) => [$x['at'], $x['_i']] <=> [$y['at'], $y['_i']]);
    return $out;
}

/** Durasi footage sisipan yang tampil sebelum (atau tepat di) detik video asli $t. */
function edit_mids_before(array $mids, float $t): float
{
    return array_sum(array_map(fn($f) => $f['at'] <= $t + 1e-6 ? (float) $f['dur'] : 0, $mids));
}

/**
 * Parameter template grafik (judul berita ala clipper). Gambarnya dibuat di editor (canvas → PNG) dan dipakai sebagai media;
 * parameter disimpan supaya grafik bisa diedit lagi.
 */
function gfx_sanitize($g): ?array
{
    // kit_<id> = template gambar Brand kit lama; bk_* = template headline khas brand (kode, assets/gfx.js)
    if (!is_array($g) || !preg_match('/^(kit_[a-f0-9]{10}|bk_[a-z0-9_]{1,40})$/', (string) ($g['type'] ?? '')) && !in_array($g['type'] ?? '', ['hook', 'hook_dark', 'hook_yellow', 'hook_red', 'hook_grad', 'hook_outline', 'clipnews', 'news', 'viral', 'breaking', 'minimal', 'banner', 'banner_blue', 'banner_dark', 'banner_yellow', 'banner_white', 'banner_square', 'banner_pill', 'quote', 'quote_dark', 'quote_blue', 'quote_yellow', 'tab_orange', 'tab_blue', 'bk_sudutgaya', 'bk_ruanghealing', 'bk_hidupbercerita', 'bk_dailyvibez', 'bk_dailypleasure', 'bk_buzzdit', 'bk_trendloop', 'bk_nextupdaily', 'bk_daybrief', 'bk_beatverse', 'bk_dailyspill', 'bk_popgroove', 'bk_audiosphere', 'bk_reffroom', 'bk_soundspill', 'bk_temponesia', 'bk_bedabeat', 'bk_genretika', 'bk_kabarmusik', 'bk_nadaalternatif', 'bk_funclip', 'txt_title', 'txt_body', 'txt_box'], true)) {
        return null;
    }
    $hex = fn($v, $d) => preg_match('/^#[0-9a-f]{6}$/i', (string) $v) ? strtoupper((string) $v) : $d;
    return [
        'type' => $g['type'],
        'label' => mb_substr(trim((string) ($g['label'] ?? '')), 0, 40),
        'text' => mb_substr(trim((string) ($g['text'] ?? '')), 0, 200),
        'src' => isset($g['src']) ? mb_substr(trim((string) $g['src']), 0, 60) : null,   // baris sumber (template dengan isian src); null = bawaan
        'c1' => $hex($g['c1'] ?? '', '#E5432E'),
        'c2' => $hex($g['c2'] ?? '', '#FFFFFF'),
        'c3' => $hex($g['c3'] ?? '', '#111111'),
        'c4' => $hex($g['c4'] ?? '', ''),   // latar label (banner); kosong = ikut warna kartu
        'c5' => $hex($g['c5'] ?? '', ''),   // teks label (banner); kosong = ikut warna judul
        'hc' => $hex($g['hc'] ?? '', ''),   // warna sorotan teks *kata*; kosong = bawaan template
        'ls' => (int) max(60, min(200, (int) ($g['ls'] ?? 100))), // ukuran label, persen
        'ts' => (int) max(60, min(160, (int) ($g['ts'] ?? 100))), // ukuran teks utama, persen
        'lh' => (int) max(70, min(160, (int) ($g['lh'] ?? 100))), // jarak baris teks utama, persen
        'bw' => (int) max(0, min(250, (int) ($g['bw'] ?? 100))),  // tebal garis kartu (Kartu tab), persen
        'tw' => in_array((string) ($g['tw'] ?? ''), ['400', '500', '600', '700', '800', '900'], true) ? (string) $g['tw'] : '',
        'ta' => in_array((string) ($g['ta'] ?? ''), ['left', 'center', 'right'], true) ? (string) $g['ta'] : '',
        'tf' => isset(SUB_FONT_LIST[(string) ($g['tf'] ?? '')]) ? (string) $g['tf'] : '', // font teks utama; kosong = bawaan template
        'fill' => ($g['fill'] ?? true) !== false,                  // banner: pita sampai bawah layar
        'ext' => (int) max(0, min(4000, (int) ($g['ext'] ?? 0))),  // panjang tambahan pita (px desain)
    ];
}

/** Versi ekspresi ffmpeg dari anim_phase() (tanpa alpha; alpha memakai filter fade): [geser x, geser y, skala]. */
function anim_expr(string $kind, string $phase, string $p): array
{
    $D = ANIM_DIST;
    if ($phase === 'in') {
        $e = "(1-pow(1-$p,3))";
        return match ($kind) {
            'up' => ['0', "$D*(1-$e)", '1'],
            'down' => ['0', "-$D*(1-$e)", '1'],
            'left' => ["$D*(1-$e)", '0', '1'],
            'right' => ["-$D*(1-$e)", '0', '1'],
            'zoom' => ['0', '0', "(0.6+0.4*$e)"],
            'pop' => ['0', '0', "if(lt($p,0.6),max(0.05,1.12*sin($p/0.6*PI/2)),1.12-0.12*sin(($p-0.6)/0.4*PI/2))"],
            default => ['0', '0', '1'],
        };
    }
    $i = "pow($p,3)";
    return match ($kind) {
        'up' => ['0', "-$D*$i", '1'],
        'down' => ['0', "$D*$i", '1'],
        'left' => ["-$D*$i", '0', '1'],
        'right' => ["$D*$i", '0', '1'],
        'zoom' => ['0', '0', "(1-0.4*$i)"],
        'pop' => ['0', '0', "if(lt($p,0.35),1+0.1*sin($p/0.35*PI/2),max(0.05,1.1*(1-sin(($p-0.35)/0.65*PI/2))))"],
        default => ['0', '0', '1'],
    };
}

function overlay_file_ok($file): bool
{
    return is_string($file) && preg_match('/^[a-f0-9]{40}\.(png|jpg|webp)$/', $file) && is_file(OVERLAY_DIR . "/$file");
}

/** Lapisan video di track Media (footage clip narasi): MP4 nama sha1 di OVERLAY_DIR. */
function media_video_ok($file): bool
{
    return is_string($file) && preg_match('/^[a-f0-9]{40}\.mp4$/', $file) && is_file(OVERLAY_DIR . "/$file");
}

/** Ukuran file lapisan video [lebar, tinggi] (disimpan sementara per proses). */
function media_video_dims(string $file): array
{
    static $memo = [];
    if (!isset($memo[$file])) {
        $i = cprobe_lite(OVERLAY_DIR . "/$file");
        $memo[$file] = [$i[0] ?: 1080, $i[1] ?: 1920];
    }
    return $memo[$file];
}

function cprobe_lite(string $path): array
{
    $j = json_decode((string) sh_out(sh_arg(FFPROBE) . ' -v error -select_streams v:0 -show_entries stream=width,height -of json ' . sh_arg($path)), true);
    return [(int) ($j['streams'][0]['width'] ?? 0), (int) ($j['streams'][0]['height'] ?? 0)];
}

/**
 * Lapisan video [$cur] -> [$outLabel]: bagian file yang terlihat (di dalam layar & kotak 'box') saja yang dipotong lalu diskalakan,
 * jadi footage yang jauh lebih besar dari layar tetap ringan dirender. Animasi masuk / keluar = fade (sama dengan pratinjau editor).
 */
function media_video_graph(array $m, int $i, string $cur, string $outLabel, float $s, float $e, float $k, string $tag): array
{
    $CW = 1080 * $k;
    $CH = 1920 * $k;
    [$iw, $ih] = media_video_dims($m['file']);
    $lw = $CW * (float) $m['w'];
    $lh = $lw * $ih / max(1, $iw);
    $lx = $CW * (float) $m['x'] - $lw / 2;
    $ly = $CH * (float) $m['y'] - $lh / 2;
    $b = $m['box'] ?? [0, 0, 1, 1];
    $vx0 = max($lx, $b[0] * $CW, 0);
    $vy0 = max($ly, $b[1] * $CH, 0);
    $vx1 = min($lx + $lw, $b[2] * $CW, $CW);
    $vy1 = min($ly + $lh, $b[3] * $CH, $CH);
    // Dibulatkan ke piksel genap terdekat (tepi yang menempel ke tepi layar / kotak tetap menempel, tanpa celah 1–2 px)
    $ev = fn($v) => (int) round($v / 2) * 2;
    [$vx0, $vy0, $vx1, $vy1] = [$ev($vx0), $ev($vy0), min($ev($vx1), (int) floor($CW / 2) * 2), min($ev($vy1), (int) floor($CH / 2) * 2)];
    $ow = $vx1 - $vx0;
    $oh = $vy1 - $vy0;
    if ($ow < 4 || $oh < 4) {
        return [];
    }
    $sx = max(0, ($vx0 - $lx) / $lw * $iw);
    $sy = max(0, ($vy0 - $ly) / $lh * $ih);
    $sw = min($iw - $sx, $ow / $lw * $iw);
    $sh = min($ih - $sy, $oh / $lh * $ih);
    $vin = (float) ($m['vin'] ?? 0);
    $anim = $m['anim'] ?? null;
    [$din, $dout] = anim_durations($anim, $e - $s);
    $op = (int) ($m['opacity'] ?? 100);
    $chain = 'movie=' . ff_path(OVERLAY_DIR . '/' . $m['file']) . sprintf(',trim=start=%.3f:duration=%.3f,setpts=PTS-STARTPTS+%.3f/TB', $vin, $e - $s + 0.05, $s)
        . sprintf(',crop=%.2f:%.2f:%.2f:%.2f,scale=%d:%d:flags=lanczos,setsar=1', $sw, $sh, $sx, $sy, $ow, $oh)
        . ($ow / max(1, $sw) > 1.6 ? ',unsharp=5:5:0.8:5:5:0' : ($ow / max(1, $sw) > 1.15 ? ',unsharp=5:5:0.5:5:5:0' : ''));   // diperbesar: dipertajam tipis
    if ($din > 0 || $dout > 0 || $op < 100) {
        $chain .= ',format=rgba' . ($op < 100 ? sprintf(',colorchannelmixer=aa=%.3f', max(0, $op) / 100) : '');
        if ($din > 0) {
            $chain .= sprintf(',fade=t=in:st=%.3f:d=%.3f:alpha=1', $s, $din);
        }
        if ($dout > 0) {
            $chain .= sprintf(',fade=t=out:st=%.3f:d=%.3f:alpha=1', $e - $dout, $dout);
        }
    }
    return [
        "{$chain}[mvid$tag$i]",
        sprintf("[$cur][mvid$tag$i]overlay=x=%d:y=%d:eof_action=pass:enable='between(t,%.3f,%.3f)':format=auto[$outLabel]", $vx0, $vy0, $s, $e),
    ];
}

/**
 * Potongan filtergraph untuk menempel gambar overlay (lower third) di video 1080x1920 berlabel [$in] -> [$out].
 * Mengembalikan '' kalau overlay tidak aktif. Posisi sama dengan pratinjau di editor.
 */
/**
 * $part: 'base' = efek yang mengubah gambar video (gerak kamera, filter, glow, vignette), dipasang di bawah lapisan media / teks /
 * subtitle; 'top' = efek overlay cahaya & transisi (light leak, flash, sweep, flare, fade hitam), selalu paling atas di layar.
 */
function overlay_graph(array $edit, string $in, string $out, bool $withMedia = true, string $part = 'base'): string
{
    $parts = [];
    $cur = $in;
    $t0 = (float) $edit['trim'][0];
    $dur = (float) $edit['trim'][1] - $t0;
    // Track video disembunyikan: layar hitam (efek, media & teks tetap tampil)
    if ($part === 'base' && !empty($edit['tracks']['video']['hide'])) {
        $parts[] = "[$cur]drawbox=c=black:t=fill[vhid]";
        $cur = 'vhid';
    }
    // Efek aktif (waktu relatif ke awal clip), dikelompokkan menurut cara render
    $groups = ['move' => [], 'grade' => [], 'glow' => [], 'screen' => [], 'dark' => []];
    foreach (empty($edit['tracks']['fx']['hide']) ? array_values($edit['effects'] ?? []) : [] as $fx) {
        $s = max(0, $fx['s'] - $t0);
        $e = min($dur, $fx['e'] - $t0);
        $pre = EFFECT_PRESETS[$fx['type']] ?? null;
        if (!$pre || $e - $s < 0.05 || $fx['intensity'] <= 0) {
            continue;
        }
        $item = ['s' => round($s, 3), 'e' => round($e, 3), 'd' => round($e - $s, 3), 'k' => $fx['intensity'] / 100, 'pre' => $pre,
            'fx' => (float) ($fx['fx'] ?? 0.5), 'fy' => (float) ($fx['fy'] ?? 0.42)];
        $top = !in_array($pre['kind'], ['zoom', 'shake', 'grade', 'glow', 'vignette'], true);
        if ($top !== ($part === 'top')) {
            continue;
        }
        $groups[match ($pre['kind']) { 'zoom', 'shake' => 'move', 'grade' => 'grade', 'glow' => 'glow', 'dip', 'vignette' => 'dark', default => 'screen' }][] = $item;
    }
    // 1. Gerak kamera (zoom punch / guncangan): potongan video di rentang efek diubah lalu ditempel kembali
    foreach ($groups['move'] as $j => $fx) {
        [$s, $e, $d, $k] = [$fx['s'], $fx['e'], $fx['d'], $fx['k']];
        if ($fx['pre']['kind'] === 'zoom') {
            // Perbesar di sekitar titik fokus (fx, fy = pecahan layar): titik itu tetap di tempatnya selama zoom
            $env = zoom_env_expr($fx['pre'], $d, 't');
            $z = '(1+' . ($fx['pre']['amt'] ?? 0.18) . "*$k*$env)";
            $tf = "scale=w='trunc(1080*$z/2)*2':h='trunc(1920*$z/2)*2':eval=frame:flags=bicubic,"
                . sprintf("crop=1080:1920:x='(iw-ow)*%.3f':y='(ih-oh)*%.3f'", $fx['fx'], $fx['fy']);
        } else {
            $env = effect_env_expr($fx['pre']['kind'], $d, 't');
            // Sedikit diperbesar (ikut mereda) supaya geseran tidak memperlihatkan tepi frame
            $z = "(1+0.06*$env)";
            $a = round(30 * $k, 1);
            $tf = "scale=w='trunc(1080*$z/2)*2':h='trunc(1920*$z/2)*2':eval=frame:flags=bicubic,"
                . "crop=1080:1920:x='(iw-ow)/2+$a*$env*sin(2*PI*13*t)':y='(ih-oh)/2+$a*$env*cos(2*PI*11*t)'";
        }
        $parts[] = "[$cur]split[mva$j][mvb$j]";
        $parts[] = "[mvb$j]trim=start=$s:end=$e,setpts=PTS-STARTPTS,$tf,setpts=PTS+$s/TB[mvc$j]";
        $parts[] = "[mva$j][mvc$j]overlay=eof_action=pass:enable='between(t,$s,$e)'[mvo$j]";
        $cur = "mvo$j";
    }
    // 1b. Filter (color grading): eq lalu lapisan warna mode soft light, hanya di rentang filter. Sama dengan drawEffects() di editor.
    foreach ($groups['grade'] as $j => $fx) {
        [$s, $e, $k] = [$fx['s'], $fx['e'], $fx['k']];
        [$b, $c, $sa] = $fx['pre']['eq'];
        if (($mul = $fx['pre']['mul'] ?? 1) < 1) {
            $m = round(1 - (1 - $mul) * $k, 3);
            $parts[] = "[$cur]colorchannelmixer=rr=$m:gg=$m:bb=$m:enable='between(t,$s,$e)'[grm$j]";
            $cur = "grm$j";
        }
        $parts[] = sprintf("[$cur]eq=brightness=%.3f:contrast=%.3f:saturation=%.3f:enable='between(t,%.3f,%.3f)'[gre$j]",
            $b * $k, 1 + ($c - 1) * $k, 1 + ($sa - 1) * $k, $s, $e);
        $cur = "gre$j";
        if ($tint = $fx['pre']['tint'] ?? null) {
            $parts[] = sprintf('color=c=0x%02X%02X%02X:s=1080x1920:r=30:d=%.3f,format=gbrp[grc%d]', $tint[0], $tint[1], $tint[2], $dur + 1, $j);
            $parts[] = "[$cur]format=gbrp[grb$j]";
            $parts[] = sprintf("[grb$j][grc$j]blend=all_mode=softlight:all_opacity=%.3f:shortest=1:enable='between(t,%.3f,%.3f)',format=yuv420p[grt$j]",
                $tint[3] * $k, $s, $e);
            $cur = "grt$j";
        }
    }
    // 2. Glow lembut: salinan blur dicampur mode screen
    foreach ($groups['glow'] as $j => $fx) {
        [$s, $e, $d] = [$fx['s'], $fx['e'], $fx['d']];
        $env = effect_env_expr('glow', $d, "(T-$s)");
        $parts[] = "[$cur]split[gla$j][glb$j]";
        $parts[] = "[glb$j]gblur=sigma=26:enable='between(t,$s,$e)',format=gbrp[glc$j]";
        $parts[] = "[gla$j]format=gbrp[gld$j]";
        $parts[] = "[gld$j][glc$j]blend=all_expr='A+(B-A*B/255)*" . round(0.85 * $fx['k'], 3) . "*$env':enable='between(t,$s,$e)',format=yuv420p[glo$j]";
        $cur = "glo$j";
    }
    $ov = $edit['overlay'] ?? [];
    if (!empty($ov['enabled']) && overlay_file_ok($ov['file'] ?? null)) {
        $w = (int) round(1080 * $ov['size']);
        $m = OVERLAY_MARGIN;
        $y = match ($ov['pos']) { 'top' => "$m", 'center' => '(H-h)/2', default => "H-h-$m" } . sprintf('%+d', (int) $ov['offset']);
        $parts[] = 'movie=' . ff_path(OVERLAY_DIR . '/' . $ov['file']) . ",scale=$w:-1,format=rgba[ovimg]";
        $parts[] = "[$cur][ovimg]overlay=x=(W-w)/2:y=$y:format=auto[ov0]";
        $cur = 'ov0';
    }
    // 3. Cahaya (light leak, bokeh, sweep, flare, flash): satu lapisan hitam selebar clip, dicampur mode screen
    if ($groups['screen']) {
        $parts[] = sprintf('color=c=black:s=1080x1920:r=30:d=%.3f,format=gbrp[fxbase]', $dur + 1);
        $layer = 'fxbase';
        foreach ($groups['screen'] as $j => $fx) {
            $d = $fx['d'];
            $kind = $fx['pre']['kind'];
            $env = effect_env_expr($kind, $d);
            $P = "min(1,T/$d)";
            $ch = [];
            if ($kind === 'leak') {
                // Jumlah gumpalan gaussian yang bergerak (koordinat dalam lebar layar, frame kecil lalu diperbesar)
                foreach ([5 => 'r', 6 => 'g', 7 => 'b'] as $ci => $name) {
                    $terms = [];
                    foreach ($fx['pre']['blobs'] as $bl) {
                        $c = round($bl[$ci] / 255, 3);
                        $x = "({$bl[0]}+(" . ($bl[2] - $bl[0]) . ")*$P)";
                        $y = "({$bl[1]}+(" . ($bl[3] - $bl[1]) . ")*$P)";
                        $terms[] = "$c*exp(-((X/W-$x)*(X/W-$x)+(Y/H-$y)*(Y/H-$y)*(H/W)*(H/W))/({$bl[4]}*{$bl[4]}))";
                    }
                    $ch[] = "$name='clip(255*{$fx['k']}*$env*(" . implode('+', $terms) . "),0,255)'";
                }
            } elseif ($kind === 'flash') {
                foreach (['r', 'g', 'b'] as $ci => $name) {
                    $ch[] = "$name='clip(" . round($fx['pre']['color'][$ci] * $fx['k'], 2) . "*$env,0,255)'";
                }
            } else {
                [$col, $white] = effect_light_terms($fx['pre'], $P);
                foreach (['r', 'g', 'b'] as $ci => $name) {
                    $ch[] = "$name='clip(255*{$fx['k']}*$env*($col*" . round($fx['pre']['color'][$ci] / 255, 3) . "+$white),0,255)'";
                }
            }
            $parts[] = "color=c=black:s=270x480:r=30:d=$d,format=gbrp,geq=" . implode(':', $ch) . ",scale=1080:1920:flags=bicubic,setpts=PTS+"
                . $fx['s'] . "/TB[fxs$j]";
            $parts[] = "[$layer][fxs$j]overlay=eof_action=pass:format=gbrp[fxl$j]";
            $layer = "fxl$j";
        }
        $parts[] = "[$cur]format=gbrp[fxa]";
        $parts[] = "[$layer]format=gbrp[fxb]";
        $parts[] = '[fxa][fxb]blend=all_mode=screen:shortest=1,format=yuv420p[fxo]';
        $cur = 'fxo';
    }
    // 4. Gelap: fade hitam ditempel dengan alpha, vignette memakai filter vignette
    foreach ($groups['dark'] as $j => $fx) {
        $d = $fx['d'];
        if ($fx['pre']['kind'] === 'vignette') {
            $env = effect_env_expr('vignette', $d, "(t-{$fx['s']})");
            $parts[] = "[$cur]vignette=angle='0.12+" . round(0.95 * $fx['k'], 3) . "*$env':eval=frame:enable='between(t,{$fx['s']},{$fx['e']})'[fxk$j]";
        } else {
            $parts[] = "color=c=black:s=64x112:r=30:d=$d,format=rgba,geq=r=0:g=0:b=0:a='clip(255*{$fx['k']}*"
                . effect_env_expr('dip', $d) . ",0,255)',scale=1080:1920,setpts=PTS+" . $fx['s'] . "/TB[fxd$j]";
            $parts[] = "[$cur][fxd$j]overlay=eof_action=pass:format=auto[fxk$j]";
        }
        $cur = "fxk$j";
    }
    // Media & grafik (bisa dilewati: urutannya diatur lewat lapisan, lihat media_graph() & layers_chain())
    if ($withMedia) {
        $mg = media_graph($edit, $cur, 'medo');
        if ($mg !== '') {
            $parts[] = $mg;
            $cur = 'medo';
        }
    }
    if (!$parts) {
        return '';
    }
    $parts[] = "[$cur]null[$out]";
    $g = implode(";\n", $parts);
    // Label bagian atas dibedakan supaya tidak bentrok dengan bagian dasar di filtergraph yang sama
    return $part === 'top' ? preg_replace('/\[(fx[a-z]*\d*)\]/', '[t$1]', $g) : $g;
}

/**
 * Gambar media "isi layar" 1080x1920 (dibuat sekali, disimpan di previews/overlays/fill/): cover = menutupi layar (terpotong),
 * blur = gambar utuh di tengah dengan latar blur dari gambar yang sama (seperti preview editor). null kalau gagal.
 */
function media_fill_file(string $file, string $mode): ?string
{
    $dir = OVERLAY_DIR . '/fill';
    $out = "$dir/" . pathinfo($file, PATHINFO_FILENAME) . "-$mode.png";
    if (is_file($out) && filesize($out) > 0) {
        return $out;
    }
    @mkdir($dir, 0777, true);
    $in = sh_arg(OVERLAY_DIR . "/$file");
    $graph = $mode === 'blur'
        ? '[0:v]scale=1080:1920:force_original_aspect_ratio=increase,crop=1080:1920,boxblur=40:3,eq=brightness=-0.08,setsar=1[bg];'
          . '[0:v]scale=1080:1920:force_original_aspect_ratio=decrease,setsar=1[fg];[bg][fg]overlay=(W-w)/2:(H-h)/2,format=rgba'
        : '[0:v]scale=1080:1920:force_original_aspect_ratio=increase,crop=1080:1920,setsar=1,format=rgba';
    sh_exec(sh_arg(FFMPEG) . " -hide_banner -nostdin -y -loglevel error -i $in -filter_complex " . sh_arg($graph)
        . ' -frames:v 1 ' . sh_arg($out) . ' 2>&1', $o, $code);
    @chmod($out, 0666);
    return $code === 0 && is_file($out) && filesize($out) > 0 ? $out : null;
}

/**
 * Media & grafik di timeline sebagai overlay [$in] -> [$out]. $k = faktor skala layar (1 = 1080x1920, 4/3 = 2K).
 * Mengembalikan '' kalau tidak ada media. Track Media (gambar) & Grafik (template grafik) bisa disembunyikan sendiri-sendiri.
 */
function media_graph(array $edit, string $in, string $out, float $k = 1.0, string $tag = ''): string
{
    $hideMed = !empty($edit['tracks']['media']['hide']);
    $hideGfx = !empty($edit['tracks']['gfx']['hide']);
    $t0 = (float) $edit['trim'][0];
    $dur = (float) $edit['trim'][1] - $t0;
    $kx = fn($e) => $e === '0' || abs($k - 1) < 1e-6 ? $e : sprintf('%.4f*(%s)', $k, $e);
    $parts = [];
    $cur = $in;
    // Tiap gambar tampil hanya di rentang waktunya (relatif ke awal clip); urutan array = urutan tumpuk
    foreach (array_values($edit['media'] ?? []) as $i => $m) {
        $s = max(0, $m['s'] - $t0);
        $e = min($dur, $m['e'] - $t0);
        if (!empty($m['video'])) {
            $hid = media_is_main($m) ? !empty($edit['tracks']['video']['hide']) : $hideMed;
            if ($e - $s < 0.05 || $hid || !media_video_ok($m['file'] ?? null)) {
                continue;
            }
            $vg = media_video_graph($m, $i, $cur, "med$tag$i", $s, $e, $k, $tag);
            if ($vg) {
                array_push($parts, ...$vg);
                $cur = "med$tag$i";
            }
            continue;
        }
        if ($e - $s < 0.05 || !overlay_file_ok($m['file'] ?? null) || (!empty($m['gfx']) ? $hideGfx : $hideMed)) {
            continue;
        }
        // Isi layar (penuh / blur): gambar 1080x1920 siap pakai dipasang selebar layar di tengah
        $src = OVERLAY_DIR . '/' . $m['file'];
        if (!empty($m['fill']) && empty($m['gfx']) && ($fs = media_fill_file($m['file'], $m['fill']))) {
            $src = $fs;
            [$m['x'], $m['y'], $m['w']] = [0.5, 0.5, 1.0];
        }
        $w = max(2, (int) round(1080 * $k * $m['w'] / 2) * 2);
        $X = (int) round(1080 * $k * $m['x']);
        $Y = (int) round(1920 * $k * $m['y']);
        $anim = $m['anim'] ?? null;
        [$din, $dout] = anim_durations($anim, $e - $s);
        // Opacity < 100%: kanal alpha gambar dikalikan (transparansi asli PNG tetap terjaga)
        $op = (int) ($m['opacity'] ?? 100);
        $alpha = $op < 100 ? sprintf(',colorchannelmixer=aa=%.3f', max(0, $op) / 100) : '';
        if ($din <= 0 && $dout <= 0) {
            $parts[] = 'movie=' . ff_path($src) . ",scale=$w:-1,format=rgba{$alpha}[mimg$tag$i]";
            $parts[] = sprintf("[$cur][mimg$tag$i]overlay=x=%d-w/2:y=%d-h/2:enable='between(t,%.3f,%.3f)':format=auto[med$tag$i]", $X, $Y, $s, $e);
        } else {
            // Animasi: gambar dijadikan stream (loop) supaya alpha (fade), skala, dan posisi bisa berubah per frame
            $p = sprintf('clip((t-%.3f)/%.3f,0,1)', $s, max(0.01, $din));
            $q = sprintf('clip((t-%.3f)/%.3f,0,1)', $e - $dout, max(0.01, $dout));
            [$dxi, $dyi, $sci] = $din > 0 ? anim_expr($anim['in'], 'in', $p) : ['0', '0', '1'];
            [$dxo, $dyo, $sco] = $dout > 0 ? anim_expr($anim['out'], 'out', $q) : ['0', '0', '1'];
            $scaled = $sci !== '1' || $sco !== '1';
            $chain = 'movie=' . ff_path($src) . ',scale=' . ($scaled ? (int) round($w * 1.12 / 2) * 2 : $w) . ':-1,format=rgba' . $alpha . ',loop=loop=-1:size=1,setpts=N/30/TB'
                . sprintf(',trim=end=%.3f', $dur + 0.5);
            if ($din > 0) {
                $pop = $anim['in'] === 'pop';
                $chain .= sprintf(',fade=t=in:st=%.3f:d=%.3f:alpha=1', $s, $pop ? $din / 3 : $din);
            }
            if ($dout > 0) {
                $pop = $anim['out'] === 'pop';
                $chain .= sprintf(',fade=t=out:st=%.3f:d=%.3f:alpha=1', $pop ? $e - 0.4 * $dout : $e - $dout, $pop ? 0.4 * $dout : $dout);
            }
            if ($scaled) {
                $chain .= ",scale=w='max(2,trunc($w*($sci)*($sco)/2)*2)':h=-2:eval=frame";
            }
            $parts[] = "{$chain}[mimg$tag$i]";
            $parts[] = sprintf("[$cur][mimg$tag$i]overlay=x='%d-w/2+(%s)+(%s)':y='%d-h/2+(%s)+(%s)':enable='between(t,%.3f,%.3f)':format=auto[med$tag$i]",
                $X, $kx($dxi), $kx($dxo), $Y, $kx($dyi), $kx($dyo), $s, $e);
        }
        $cur = "med$tag$i";
    }
    if (!$parts) {
        return '';
    }
    $parts[] = "[$cur]null[$out]";
    return implode(";\n", $parts);
}

/**
 * Footage utama clip narasi: potongan footage di track Video (lapisan video di E.media dengan main = true; resep lama dikenali dari id 'nl…').
 * Selalu paling bawah di tumpukan, ikut tombol sembunyikan track Video. Sama dengan isShot() di editor.
 */
function media_is_main(array $m): bool
{
    return !empty($m['video']) && empty($m['gfx'])
        && (!empty($m['main']) || (!array_key_exists('main', $m) && preg_match('/^nl\d/', (string) ($m['id'] ?? ''))));
}

/** Simpanan urutan lapisan dari editor: hanya kunci yang dikenal ('sub', 'hook', 'm:<id>', 't:<id>', atau nama kelompok lama). */
function edit_layer_order(array $edit): array
{
    return array_values(array_unique(array_filter(array_map('strval', array_slice((array) ($edit['layers'] ?? []), 0, 200)),
        fn($x) => in_array($x, ['media', 'text', 'sub', 'hook'], true) || preg_match('/^[mt]:[a-z0-9]{1,32}$/', $x))));
}

/**
 * Urutan tumpuk semua elemen di atas video, PALING ATAS DULU: 'm:<id>' (media & grafik), 't:<id>' (teks tambahan),
 * 'hook' (hook teks lama), 'sub' (subtitle / teks kinetik). Sama persis dengan layerKeys() di editor.
 * Format lama (kelompok 'text', 'sub', 'media') diurai per elemen. Elemen baru yang belum ada di urutan disisipkan
 * di atas elemen sejenis teratas (bawaan: teks paling atas, lalu subtitle, media paling bawah).
 */
function edit_layer_keys(array $edit): array
{
    $media = array_map(fn($m) => 'm:' . $m['id'], array_values($edit['media'] ?? []));
    $texts = array_map(fn($t) => 't:' . $t['id'], array_values($edit['texts'] ?? []));
    $hook = !empty($edit['hook']['enabled']) && trim((string) ($edit['hook']['text'] ?? '')) !== '' ? ['hook'] : [];
    $all = array_merge($media, $texts, $hook, ['sub']);
    $out = [];
    foreach (edit_layer_order($edit) as $k) {
        if ($k === 'media') {
            array_push($out, ...array_reverse($media));
        } elseif ($k === 'text') {
            array_push($out, ...array_reverse($texts), ...$hook);
        } else {
            $out[] = $k;
        }
    }
    $out = array_values(array_unique(array_filter($out, fn($k) => in_array($k, $all, true))));
    $type = fn($k) => $k === 'sub' ? 's' : ($k === 'hook' ? 't' : $k[0]);
    foreach ($all as $k) {
        if (in_array($k, $out, true)) {
            continue;
        }
        $at = null;
        foreach ($out as $i => $x) {
            if ($type($x) === $type($k)) { $at = $i; break; }
        }
        if ($at === null) {
            if ($type($k) === 't') {
                $at = 0;
            } elseif ($k === 'sub') {
                $at = 0;
                foreach ($out as $i => $x) {
                    if ($type($x) === 't') { $at = $i + 1; }
                }
            } else {
                $at = count($out);
            }
        }
        array_splice($out, $at, 0, [$k]);
    }
    $shot = [];
    foreach ($edit['media'] ?? [] as $m) {
        if (media_is_main($m)) {
            $shot[] = 'm:' . $m['id'];
        }
    }
    return $shot ? [...array_values(array_diff($out, $shot)), ...array_values(array_intersect($out, $shot))] : $out;
}

/**
 * Urutan tumpuk dikelompokkan per jenis yang berurutan, PALING BAWAH DULU (urutan render):
 * ['k' => 'media', 'ids' => [...]] / ['k' => 'text', 'n' => indeks, 'ids' => [...], 'hook' => bool] / ['k' => 'sub'].
 * Teks dalam satu kelompok memakai satu file ASS ('text' . n), lihat edit_text_ass().
 */
function edit_layer_runs(array $edit): array
{
    $runs = [];
    $n = 0;
    foreach (array_reverse(edit_layer_keys($edit)) as $k) {
        $kind = $k === 'sub' ? 'sub' : ($k[0] === 'm' ? 'media' : 'text');
        $last = count($runs) - 1;
        if ($kind !== 'sub' && $last >= 0 && $runs[$last]['k'] === $kind) {
            $i = $last;
        } else {
            $runs[] = ['k' => $kind, 'ids' => [], 'hook' => false] + ($kind === 'text' ? ['n' => $n++] : []);
            $i = count($runs) - 1;
        }
        if ($k === 'hook') {
            $runs[$i]['hook'] = true;
        } elseif ($kind !== 'sub') {
            $runs[$i]['ids'][] = substr($k, 2);
        }
    }
    return $runs;
}

/**
 * File ASS teks tambahan & hook per kelompok lapisan: ['text0' => path, 'text1' => path, ...].
 * $texts = edit_texts_relative(); $prefix = path tanpa akhiran (mis. TMP_DIR/<id>/text).
 */
function edit_text_ass(array $edit, array $texts, string $layout, float $dur, string $prefix): array
{
    $out = [];
    $byId = array_column($texts, null, 'id');
    $hookOn = !empty($edit['hook']['enabled']) && trim((string) ($edit['hook']['text'] ?? '')) !== '';
    foreach (edit_layer_runs($edit) as $r) {
        if ($r['k'] !== 'text') {
            continue;
        }
        $list = array_values(array_filter(array_map(fn($id) => $byId[$id] ?? null, $r['ids'])));
        $hook = $r['hook'] && $hookOn ? $edit['hook'] : ['enabled' => false] + ($edit['hook'] ?? []);
        if (!$list && empty($hook['enabled'])) {
            continue;
        }
        $file = $prefix . $r['n'] . '.ass';
        file_put_contents($file, build_ass_lines([], $edit['style'], $layout, $hook, $dur, $list));
        $out['text' . $r['n']] = $file;
    }
    return $out;
}

/**
 * Tumpuk semua lapisan (media & grafik, teks, subtitle) sesuai urutan per elemen dari editor di atas [$in] -> [$out] (yuv420p),
 * lalu efek overlay cahaya & transisi di paling atas. $ass = ['sub' => file ASS subtitle, 'text<n>' => file ASS kelompok teks]
 * (kunci lama 'text' = semua teks dalam satu file); $k = faktor skala layar.
 */
function layers_chain(array $edit, string $in, string $out, array $ass, float $k = 1.0): string
{
    $parts = [];
    $cur = $in;
    $runs = edit_layer_runs($edit);
    $textRuns = count(array_filter($runs, fn($r) => $r['k'] === 'text'));
    $legacyText = false;
    foreach ($runs as $n => $r) {
        if ($r['k'] === 'media') {
            $byId = array_column(array_values($edit['media'] ?? []), null, 'id');
            $sub = array_values(array_filter(array_map(fn($id) => $byId[$id] ?? null, $r['ids'])));
            $g = media_graph(['media' => $sub] + $edit, $cur, "lm$n", $k, "r{$n}_");
            if ($g !== '') {
                $parts[] = $g;
                $cur = "lm$n";
            }
            continue;
        }
        $file = $r['k'] === 'sub' ? ($ass['sub'] ?? null) : ($ass['text' . $r['n']] ?? null);
        // Pemanggil lama: satu file 'text' untuk semua teks, dipasang di kelompok teks teratas
        if ($r['k'] === 'text' && !$file && !empty($ass['text']) && !$legacyText && $r['n'] === $textRuns - 1) {
            $file = $ass['text'];
            $legacyText = true;
        }
        if ($file) {
            $parts[] = "[$cur]ass=filename=" . ff_path($file) . ":fontsdir=" . ff_path(SUB_FONTS_DIR) . "[la$n]";
            $cur = "la$n";
        }
    }
    // Efek overlay (light leak, flash, sweep, flare, fade hitam): selalu paling atas
    $top = overlay_graph($edit, $cur, 'ltop', false, 'top');
    if ($top !== '') {
        if (abs($k - 1) > 1e-6) {
            $W = (int) round(1080 * $k / 2) * 2;
            $H = (int) round(1920 * $k / 2) * 2;
            $top = str_replace(['s=1080x1920', 'scale=1080:1920'], ["s={$W}x{$H}", "scale=$W:$H"], $top);
        }
        $parts[] = $top;
        $cur = 'ltop';
    }
    $parts[] = "[$cur]format=yuv420p[$out]";
    return implode(";\n", $parts);
}

/**
 * Rentang video yang DIPERTAHANKAN (relatif ke awal clip) setelah bagian hasil potong dihapus.
 * Mengembalikan [] kalau tidak ada bagian yang dihapus.
 */
function edit_keep_ranges(array $edit): array
{
    [$t0, $t1] = $edit['trim'];
    $gaps = array_filter($edit['gaps'] ?? [], fn($g) => $g[1] > $t0 && $g[0] < $t1);
    if (!$gaps) {
        return [];
    }
    usort($gaps, fn($x, $y) => $x[0] <=> $y[0]);
    $keep = [];
    $cur = $t0;
    foreach ($gaps as [$a, $b]) {
        if ($a - $cur >= 0.05) {
            $keep[] = [$cur - $t0, $a - $t0];
        }
        $cur = max($cur, $b);
    }
    if ($t1 - $cur >= 0.05) {
        $keep[] = [$cur - $t0, $t1 - $t0];
    }
    return $keep;
}

/** Teks tambahan di dalam rentang trim, waktunya relatif ke awal clip. */
function edit_texts_relative(array $edit): array
{
    if (!empty($edit['tracks']['text']['hide'])) {
        return [];
    }
    [$t0, $t1] = $edit['trim'];
    $out = [];
    foreach ($edit['texts'] ?? [] as $tx) {
        $s = max(0, $tx['s'] - $t0);
        $e = min($t1 - $t0, $tx['e'] - $t0);
        if ($e - $s >= 0.05) {
            $out[] = ['s' => $s, 'e' => $e] + $tx;
        }
    }
    return $out;
}

/** Baris subtitle di dalam rentang trim, waktunya digeser supaya relatif ke awal clip. */
function edit_lines_relative(array $edit): array
{
    [$t0, $t1] = $edit['trim'];
    $out = [];
    foreach ($edit['lines'] as $l) {
        $words = [];
        foreach ($l['words'] as $w) {
            if ($w['e'] <= $t0 || $w['s'] >= $t1) {
                continue;
            }
            $words[] = [max(0, $w['s'] - $t0), min($t1, $w['e']) - $t0, $w['w']];
        }
        if (!$words) {
            continue;
        }
        // Kata per tampilan: baris dipecah per N kata. Potongan tetap tampil sampai potongan berikutnya mulai
        // (kata terakhirnya diperpanjang), sama seperti preview editor.
        $n = (int) ($edit['style']['chunk'] ?? 0);
        $parts = $n > 0 ? array_chunk($words, $n) : [$words];
        foreach ($parts as $k => $part) {
            if (isset($parts[$k + 1])) {
                $part[count($part) - 1][1] = max($part[count($part) - 1][1], $parts[$k + 1][0][0]);
            }
            $out[] = $part;
        }
    }
    return $out;
}

/** Segmen kamera di dalam rentang trim, relatif ke awal clip (format speaker_graph). */
/** Waktu cut di video sumber (awal tiap shot), relatif ke awal clip; null kalau resep belum punya data shot. */
function edit_cut_times(array $edit): ?array
{
    if (empty($edit['shots'])) {
        return null;
    }
    $t0 = (float) $edit['trim'][0];
    return array_values(array_map(fn($s) => round($s['s'] - $t0, 3), $edit['shots']));
}

/**
 * Keyframe posisi manual footage utama (editor: seret video di layar). t = detik sumber, x / y = titik tengah area yang tampil
 * (pecahan lebar / tinggi video sumber), z = zoom (1 = setinggi video), m = hold (langsung pindah) | ease (bergeser halus dari
 * keyframe sebelumnya) | auto (kembali ke kamera otomatis). Satu keyframe per waktu, urut waktu.
 */
const PAN_ZMAX = 4;
const PAN_MODES = ['hold', 'ease', 'auto'];

function pan_sanitize($list, float $p0, float $p1): array
{
    $out = [];
    foreach (array_slice((array) $list, 0, 200) as $k) {
        if (!is_array($k) || !is_numeric($k['t'] ?? null)) {
            continue;
        }
        $f = fn($v, $d, $lo, $hi) => round(max($lo, min($hi, is_numeric($v) ? (float) $v : $d)), 4);
        $out[(string) round((float) $k['t'], 3)] = ['t' => round(max($p0, min($p1, (float) $k['t'])), 3),
            'x' => $f($k['x'] ?? null, 0.5, 0, 1), 'y' => $f($k['y'] ?? null, 0.5, 0, 1), 'z' => $f($k['z'] ?? null, 1, 1, PAN_ZMAX),
            'm' => in_array($k['m'] ?? '', PAN_MODES, true) ? $k['m'] : 'hold'];
    }
    $out = array_values($out);
    usort($out, fn($a, $b) => $a['t'] <=> $b['t']);
    return $out;
}

/** Keyframe posisi dengan waktu relatif awal clip; keyframe terakhir sebelum awal clip berlaku mulai detik 0. */
function edit_pan_relative(array $edit): array
{
    [$t0, $t1] = $edit['trim'];
    $out = [];
    $before = null;
    foreach ((array) ($edit['pan'] ?? []) as $k) {
        if ($k['t'] <= $t0 + 0.001) {
            $before = $k;
        } elseif ($k['t'] < $t1) {
            $out[] = ['t' => round($k['t'] - $t0, 3)] + $k;
        }
    }
    if ($before) {
        array_unshift($out, ['t' => 0.0] + $before);
    }
    return $out;
}

function edit_segments_relative(array $edit): array
{
    [$t0, $t1] = $edit['trim'];
    $out = [];
    foreach ($edit['segments'] as $s) {
        if ($s['e'] <= $t0 || $s['s'] >= $t1) {
            continue;
        }
        $out[] = ['start' => max(0, $s['s'] - $t0), 'end' => min($t1, $s['e']) - $t0, 'cx' => $s['cx'], 'cy' => $s['cy'], 'fh' => $s['fh'], 'tr' => (int) ($s['tr'] ?? -1)];
    }
    return $out;
}
