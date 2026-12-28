<?php
// Style video Clip narasi: satu style = satu "resep" tampilan. Menambah style baru cukup menambah satu entri di NAR_STYLES
// (lalu buat video contohnya: php tools/narasi_style_preview.php <id>). Dipakai narasi_lib.php (build) & narasi.php (pilihan + contoh).
//
// Isi resep:
//   name, desc, tags     tampilan di halaman Clip narasi
//   shot_min             panjang minimal satu shot (detik); kalimat yang lebih pendek menyambung shot sebelumnya
//   merge_max            shot sebelumnya hanya disambung selama totalnya ≤ ini (detik)
//   split                [batas 2 shot, batas 3 shot]: kalimat sepanjang ≥ split[0] detik dipecah 2 shot, ≥ split[1] dipecah 3
//   trans                transisi antar shot (nama xfade ffmpeg), dipakai bergiliran; [] = potong langsung
//   tdur                 lama transisi (detik)
//   tr_sfx               [transisi => file SFX] suara di tiap transisi ('' = tanpa suara)
//   push                 zoom pelan selama satu shot (0,05 = membesar 5%); 0 = diam
//   grain                butiran film (0 = tanpa, 6–10 = tipis)
//   callout              label kuning untuk angka / poin penting
//   photos               ikut memakai foto HD (artikel berita sumber riset, Wikimedia Commons) selain video
//   sfx_vol              volume SFX transisi
//   steps                naskah penjelasan bertahap ("Ada 5 langkah…"): penanda langkah di kiri atas, daftar langkah, label keterangan,
//                        subtitle kotak kuning per kata (semua jadi lapisan teks yang bisa diedit di editor)

const NAR_STYLES = [
    'berita' => [
        'name' => 'Berita / Dokumenter',
        'desc' => 'Footage liputan & stock, potongan cepat tiap 2–3 detik, label kuning untuk angka & poin penting.',
        'tags' => ['Potongan cepat', 'Label kuning', 'Subtitle'],
        'shot_min' => 2.2, 'merge_max' => 5.5, 'split' => [5.6, 9.5],
        'trans' => [], 'tdur' => 0, 'tr_sfx' => [], 'push' => 0, 'grain' => 0, 'callout' => true, 'photos' => false, 'sfx_vol' => 0,
    ],
    'minimal' => [
        'name' => 'Minimal Bersih',
        'desc' => 'Hanya footage bersih, shot lebih panjang 4–6 detik, crossfade halus hanya saat footage berganti. Tanpa label, cukup subtitle.',
        'tags' => ['Shot panjang', 'Crossfade', 'Tanpa label'],
        'shot_min' => 3.5, 'merge_max' => 7.5, 'split' => [8.5, 13.5],
        'trans' => ['fade'], 'tdur' => 0.5, 'tr_sfx' => [], 'push' => 0.04, 'grain' => 0, 'callout' => false, 'photos' => false, 'sfx_vol' => 0,
    ],
    'sinematik' => [
        'name' => 'Sinematik Foto',
        'desc' => 'Foto HD & video bersih, foto diberi zoom pelan, transisi geser / zoom / kilat dengan suara whoosh hanya saat footage berganti. Tanpa label.',
        'tags' => ['Foto HD', 'Zoom pelan di foto', 'Transisi + SFX'],
        'shot_min' => 3.0, 'merge_max' => 6.5, 'split' => [7.0, 11.5],
        'trans' => ['slideleft', 'zoomin', 'fadewhite'], 'tdur' => 0.35,
        'tr_sfx' => ['slideleft' => 'whoosh.wav', 'zoomin' => 'whoosh_rev.wav', 'fadewhite' => 'camera_shutter.wav'],
        'push' => 0.08, 'grain' => 0, 'callout' => false, 'photos' => true, 'sfx_vol' => 35,
    ],
    'langkah' => [
        'name' => 'Penjelasan Langkah',
        'desc' => 'Gaya explainer: naskah dipecah jadi langkah bernomor, penanda langkah di pojok, label keterangan & angka, subtitle kotak kuning.',
        'tags' => ['Langkah bernomor', 'Label & angka', 'Subtitle kotak'],
        'shot_min' => 2.6, 'merge_max' => 6.0, 'split' => [6.5, 10.5],
        'trans' => [], 'tdur' => 0, 'tr_sfx' => [], 'push' => 0.05, 'grain' => 0, 'callout' => true, 'photos' => false, 'sfx_vol' => 0,
        'steps' => true,
    ],
];
const NAR_STYLE_DEFAULT = 'berita';

function nar_style(string $id): array
{
    return (NAR_STYLES[$id] ?? NAR_STYLES[NAR_STYLE_DEFAULT]) + ['id' => isset(NAR_STYLES[$id]) ? $id : NAR_STYLE_DEFAULT];
}

/** Daftar style untuk halaman Clip narasi (tanpa detail teknis) + URL video contoh kalau sudah dibuat. */
function nar_styles_public(): array
{
    $out = [];
    foreach (NAR_STYLES as $id => $s) {
        $mp4 = "assets/narasi_styles/$id.mp4";
        $jpg = "assets/narasi_styles/$id.jpg";
        $out[] = ['id' => $id, 'name' => $s['name'], 'desc' => $s['desc'], 'tags' => $s['tags'],
            'video' => is_file(APP_DIR . "/$mp4") ? $mp4 . '?v=' . filemtime(APP_DIR . "/$mp4") : '',
            'poster' => is_file(APP_DIR . "/$jpg") ? $jpg . '?v=' . filemtime(APP_DIR . "/$jpg") : ''];
    }
    return $out;
}

/** Filter zoom pelan (push-in) untuk satu shot $frames frame di kanvas W×H. */
function nar_push_filter(float $push, int $frames, int $W, int $H, int $fps): string
{
    if ($push <= 0) {
        return '';
    }
    // Diperbesar dulu 2× supaya gerakan zoompan halus (tidak bergetar karena pembulatan piksel)
    return sprintf(",scale=%d:%d:flags=lanczos,zoompan=z='1+%.4f*on/%d':x='iw/2-(iw/zoom/2)':y='ih/2-(ih/zoom/2)':d=1:s=%dx%d:fps=%d",
        $W * 2, $H * 2, $push, max(1, $frames), $W, $H, $fps);
}

/** Filter butiran film. */
function nar_grain_filter(int $grain): string
{
    return $grain > 0 ? ",noise=alls=$grain:allf=t" : '';
}

/** Gaya Clip animasi: kunci = anim_style, juga nama gambar contoh di assets/anim-style. sketsa / kertas / sinematik = tampilan lain dari adegan 2D (anim/src/flat/looks.tsx). */
const NAR_ANIM_STYLES = [
    '2d' => ['2D motion graphic', 'Karakter, ikon, peta, dan grafik berwarna cerah. Cocok untuk semua topik.'],
    'sketsa' => ['Sketsa spidol', 'Seperti digambar spidol di kertas. Cocok untuk edukasi, tips, dan penjelasan langkah.'],
    'kertas' => ['Guntingan kertas', 'Kolase kertas dengan gerak stop-motion. Cocok untuk cerita ringan, viral, dan sejarah.'],
    'sinematik' => ['Sinematik gelap', 'Suasana malam dengan cahaya dramatis. Cocok untuk kriminal, hukum, dan misteri.'],
    '3d' => ['3D diorama', 'Dunia diorama 3D untuk topik bangunan, alam, dan infrastruktur. Langsung dirender tanpa cek storyboard.'],
];
