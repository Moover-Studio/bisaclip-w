<?php
// Outro Clip narasi: "credit" ala akhir film berisi sumber yang dipakai (situs riset fakta, channel / foto / stock footage, bahan sendiri).
// Teks digambar ke PNG transparan (GD + font aplikasi), lalu bergulir dari bawah ke atas di atas frame terakhir video yang diburamkan.
// Kalau daftarnya pendek: tampil diam di tengah dengan fade. Hasil: video outro dengan codec yang sama → disambung tanpa encode ulang.

/** Isi credit: [[jenis, teks], …]. jenis: kicker | title | head | item | gap. */
function nar_outro_lines(string $title, array $research, array $sources, string $lang): array
{
    $en = $lang === 'en';
    $host = function (string $s): string {
        $s = trim($s);
        $h = parse_url($s, PHP_URL_HOST) ?: $s;
        return preg_replace('/^www\./', '', mb_strtolower($h));
    };
    $sites = [];
    foreach ((array) ($research['sources'] ?? []) as $s) {
        $t = trim((string) ($s['title'] ?? ''));
        $t = $t !== '' ? $t : $host((string) ($s['url'] ?? ''));
        // Judul sumber dari Google kadang berupa domain, kadang judul artikel: domain dirapikan, judul dipotong
        $t = preg_match('/^[\w.-]+\.[a-z]{2,}$/i', $t) ? $host($t) : mb_substr($t, 0, 60);
        if ($t !== '' && !str_contains($t, 'vertexaisearch')) {
            $sites[mb_strtolower($t)] = $t;
        }
    }
    $yt = $ph = $own = [];
    $mg = false;
    foreach ($sources as $s) {
        $ch = trim((string) ($s['channel'] ?? ''));
        if (!empty($s['user'])) {
            $own[(string) ($s['vid'] ?? $s['title'] ?? '')] = true;
        } elseif (!empty($s['photo']) || str_starts_with((string) ($s['vid'] ?? ''), 'ph_')) {
            $ph[] = trim((string) ($s['credit'] ?? '')) ?: $ch;
        } elseif (str_starts_with($ch, 'Magnific') || str_starts_with((string) ($s['vid'] ?? ''), 'mg_')) {
            $mg = true;
        } elseif ($ch !== '') {
            $yt[] = $ch . (!empty($s['cc']) ? ' (CC BY)' : '');
        }
    }
    $L = [['kicker', $en ? 'SOURCES' : 'SUMBER'], ['title', $title], ['gap', '']];
    $sec = function (string $h, array $items) use (&$L, $en) {
        $items = array_values(array_unique(array_filter(array_map('trim', $items))));
        if (!$items) {
            return;
        }
        $L[] = ['head', $h];
        foreach (array_slice($items, 0, 8) as $x) {   // maks. 8 per bagian supaya outro tidak terlalu panjang
            $L[] = ['item', $x];
        }
        if (count($items) > 8) {
            $L[] = ['item', '+' . (count($items) - 8) . ($en ? ' more' : ' lainnya')];
        }
        $L[] = ['gap', ''];
    };
    $sec($en ? 'Fact research' : 'Riset fakta', array_values($sites));
    $sec($en ? 'Footage' : 'Footage', $yt);
    $sec($en ? 'Photos' : 'Foto', $ph);
    if ($mg) {
        $sec('Stock footage', ['Magnific']);
    }
    if ($own) {
        $sec($en ? 'Own material' : 'Bahan sendiri', [count($own) . ($en ? ' file(s) from the creator' : ' file dari kreator')]);
    }
    if (count($L) <= 3) {
        return [];   // tidak ada sumber yang bisa ditulis
    }
    array_pop($L);
    return $L;
}

/** Gambar credit ke PNG transparan selebar $W. Hasil: tinggi gambar (px). */
function nar_outro_png(array $lines, int $W, string $out): int
{
    $F = APP_DIR . '/assets/fonts/';
    $u = $W / 1080;   // ukuran mengikuti lebar video (acuan 1080 px)
    $st = [
        'kicker' => [$F . 'inter-w600.ttf', 24 * $u, 1.9, [150, 180, 255], 10 * $u],
        'title' => [$F . 'cinzel-w700.ttf', 46 * $u, 1.35, [255, 255, 255], 0],
        'head' => [$F . 'inter-w600.ttf', 22 * $u, 2.2, [150, 160, 180], 8 * $u],
        'item' => [$F . 'inter-w500.ttf', 34 * $u, 1.55, [236, 238, 242], 0],
        'gap' => [null, 30 * $u, 1, [0, 0, 0], 0],
    ];
    $maxW = $W * 0.8;
    $wrap = function (string $t, string $font, float $pt) use ($maxW): array {
        $out = [];
        $cur = '';
        foreach (preg_split('/\s+/u', $t) as $w) {
            $try = $cur === '' ? $w : "$cur $w";
            $b = imagettfbbox($pt, 0, $font, $try);
            if ($cur !== '' && $b[2] - $b[0] > $maxW) {
                $out[] = $cur;
                $cur = $w;
            } else {
                $cur = $try;
            }
        }
        if ($cur !== '') {
            $out[] = $cur;
        }
        return $out;
    };
    // Tata letak dulu (hitung tinggi), lalu gambar
    $rows = [];
    $y = 0;
    foreach ($lines as [$kind, $text]) {
        [$font, $pt, $lh, $rgb, $track] = $st[$kind];
        if ($kind === 'gap') {
            $y += $pt;
            continue;
        }
        if ($kind === 'head') {
            $y += 10 * $u;
        }
        $text = in_array($kind, ['kicker', 'head'], true) ? mb_strtoupper($text) : $text;
        foreach ($wrap($text, $font, $pt) as $ln) {
            $y += $pt * $lh;
            $rows[] = [$ln, $font, $pt, $rgb, $track, $y];
        }
    }
    $H = (int) ceil($y + 40 * $u);
    $im = imagecreatetruecolor($W, $H);
    imagesavealpha($im, true);
    imagealphablending($im, false);
    imagefill($im, 0, 0, imagecolorallocatealpha($im, 0, 0, 0, 127));
    imagealphablending($im, true);
    foreach ($rows as [$ln, $font, $pt, $rgb, $track, $by]) {
        $col = imagecolorallocate($im, ...$rgb);
        $shadow = imagecolorallocatealpha($im, 0, 0, 0, 70);
        if ($track > 0) {
            // Huruf berjarak (judul bagian): gambar per huruf
            $chars = mb_str_split($ln);
            $ws = array_map(fn($c) => ($b = imagettfbbox($pt, 0, $font, $c)) ? $b[2] - $b[0] : 0, $chars);
            $x = ($W - (array_sum($ws) + $track * (count($chars) - 1))) / 2;
            foreach ($chars as $i => $c) {
                imagettftext($im, $pt, 0, (int) round($x), (int) round($by), $col, $font, $c);
                $x += $ws[$i] + $track;
            }
            continue;
        }
        $b = imagettfbbox($pt, 0, $font, $ln);
        $x = (int) round(($W - ($b[2] - $b[0])) / 2 - $b[0]);
        imagettftext($im, $pt, 0, $x + 2, (int) round($by) + 3, $shadow, $font, $ln);
        imagettftext($im, $pt, 0, $x, (int) round($by), $col, $font, $ln);
    }
    imagepng($im, $out);
    imagedestroy($im);
    return $H;
}

/**
 * Buat video outro credit untuk $src (lebar, tinggi, fps & audio mengikuti $src) lalu sambungkan ke $src (ditimpa).
 * Hasil: durasi outro (detik), 0 kalau tidak ada sumber yang bisa ditulis.
 */
function nar_append_outro(string $src, array $lines, string $tmpDir, string $cancelFlag): float
{
    if (!$lines) {
        return 0.0;
    }
    $info = cprobe($src);
    $W = (int) $info['width'];
    $H = (int) $info['height'];
    $fps = max(1, (int) round((float) ($info['fps'] ?? 30)));
    $dur = (float) $info['duration'];
    $png = "$tmpDir/outro_credits.png";
    $ch = nar_outro_png($lines, $W, $png);
    $last = "$tmpDir/outro_last.jpg";
    run(sh_arg(FFMPEG) . ' -hide_banner -nostdin -y -loglevel error -ss ' . max(0, $dur - 0.3) . ' -i ' . sh_arg($src)
        . ' -frames:v 1 ' . sh_arg($last), fn() => null, $cancelFlag, 60);
    $bg = is_file($last)
        ? '-loop 1 -framerate ' . $fps . ' -i ' . sh_arg($last)
        : '-f lavfi -i ' . sh_arg("color=c=0x0b0d12:s={$W}x{$H}:r=$fps");
    // Daftar panjang: bergulir dari bawah ke atas; pendek: diam di tengah
    $scroll = $ch > $H * 0.72;
    $D = $scroll ? min(16.0, max(8.0, ($H + $ch) / ($H * 0.17))) : 6.0;
    $y = $scroll ? sprintf("H-(t/%.3f)*(H+h)", $D) : '(H-h)/2';
    $fc = "[0:v]scale=$W:$H:force_original_aspect_ratio=increase,crop=$W:$H,boxblur=30:3,eq=brightness=-0.32:saturation=0.6,format=yuv420p[bg];"
        . "[1:v]format=rgba[cr];[bg][cr]overlay=x=(W-w)/2:y='$y':eval=frame:format=auto,"
        . sprintf('fade=t=in:st=0:d=0.6,fade=t=out:st=%.3f:d=0.7,format=yuv420p[v]', $D - 0.7);
    $out = "$tmpDir/outro.mp4";
    [$code, $tail] = run(sh_arg(FFMPEG) . " -hide_banner -nostdin -y -loglevel error $bg -loop 1 -i " . sh_arg($png)
        . ' -f lavfi -i anullsrc=channel_layout=stereo:sample_rate=48000 -filter_complex ' . sh_arg($fc)
        . " -map '[v]' -map 2:a -t " . sprintf('%.3f', $D) . " -c:v libx264 -preset veryfast -crf 18 -pix_fmt yuv420p -r $fps"
        . ' -c:a aac -b:a 256k -ar 48000 -ac 2 -movflags +faststart ' . sh_arg($out), fn() => null, $cancelFlag, 300);
    if ($code !== 0 || !is_file($out)) {
        throw new RuntimeException('Gagal membuat outro sumber: ' . error_from($tail));
    }
    // Sambung tanpa encode ulang (codec & timebase sama); kalau gagal, encode ulang sambungannya
    $list = "$tmpDir/outro_list.txt";
    file_put_contents($list, "file '" . str_replace("'", "'\\''", $src) . "'\nfile '" . str_replace("'", "'\\''", $out) . "'\n");
    $joined = "$tmpDir/with_outro.mp4";
    [$code] = run(sh_arg(FFMPEG) . ' -hide_banner -nostdin -y -loglevel error -f concat -safe 0 -i ' . sh_arg($list)
        . ' -c copy -movflags +faststart ' . sh_arg($joined), fn() => null, $cancelFlag, 300);
    $ok = $code === 0 && is_file($joined) && abs((float) cprobe($joined)['duration'] - ($dur + $D)) < 0.5;
    if (!$ok) {
        [$code, $tail] = run(sh_arg(FFMPEG) . ' -hide_banner -nostdin -y -loglevel error -i ' . sh_arg($src) . ' -i ' . sh_arg($out)
            . " -filter_complex '[0:v][0:a][1:v][1:a]concat=n=2:v=1:a=1[v][a]' -map '[v]' -map '[a]' -c:v libx264 -preset veryfast -crf 18 -pix_fmt yuv420p -r $fps"
            . ' -c:a aac -b:a 256k -ar 48000 -movflags +faststart ' . sh_arg($joined), fn() => null, $cancelFlag, 1800);
        if ($code !== 0 || !is_file($joined)) {
            throw new RuntimeException('Gagal menyambung outro sumber: ' . error_from($tail));
        }
    }
    rename($joined, $src);
    return $D;
}
