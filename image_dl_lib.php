<?php
// Download postingan FOTO (bukan video) dari TikTok, Instagram, dan YouTube.
//   - TikTok: postingan foto / slideshow (link /photo/…). yt-dlp tidak mendukung, jadi data dibaca dari halaman TikTok.
//   - Instagram: postingan foto & carousel (campuran foto + video). Data dari yt-dlp (--ignore-no-formats-error).
//   - YouTube: postingan komunitas (link /post/…), dibaca dari halaman YouTube.
// Hasil info: ['title','uploader','thumbnail','media' => [['type' => 'image'|'video','url','thumb','w','h','ext'], …],
//              'audio' => url musik (TikTok slideshow) | ''].
// Dipakai api.php (action info) & worker.php (mode 'images').

const IMG_UA = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/138.0 Safari/537.36';

/** GET sederhana (ikut redirect). Mengembalikan [isi, url akhir, content-type]. */
function img_http(string $url, int $timeout = 25, array $headers = [], ?string $saveTo = null): array
{
    $ch = http_init($url);
    $fh = $saveTo ? fopen($saveTo, 'wb') : null;
    curl_setopt_array($ch, [
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS => 6,
        CURLOPT_CONNECTTIMEOUT => 15,
        CURLOPT_TIMEOUT => $saveTo ? 300 : $timeout,
        CURLOPT_USERAGENT => IMG_UA,
        CURLOPT_ENCODING => '',
        CURLOPT_HTTPHEADER => array_merge(['Accept-Language: en-US,en;q=0.9'], $headers),
        CURLOPT_COOKIE => 'SOCS=CAI',  // YouTube: lewati halaman persetujuan cookie
    ] + ($fh ? [CURLOPT_FILE => $fh] : [CURLOPT_RETURNTRANSFER => true]));
    $body = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $final = (string) curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
    $type = strtolower((string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE));
    $err = curl_error($ch);
    curl_close($ch);
    if ($fh) {
        fclose($fh);
    }
    if ($body === false || $code >= 400) {
        throw new RuntimeException($err ?: "HTTP $code");
    }
    return [$fh ? '' : (string) $body, $final, $type];
}

function img_host(string $url): string
{
    return preg_replace('/^(www|m|vt|vm)\./', '', strtolower((string) parse_url($url, PHP_URL_HOST)));
}

/**
 * Apakah link ini (mungkin) postingan foto yang tidak bisa dibaca yt-dlp? Link pendek TikTok (vt./vm.) dibuka dulu.
 * Mengembalikan link lengkap yang siap dibaca img_post_info(), atau null kalau link video biasa.
 */
function img_post_url(string $url): ?string
{
    $host = strtolower((string) parse_url($url, PHP_URL_HOST));
    if (preg_match('/(^|\.)tiktok\.com$/', $host)) {
        if (preg_match('/^(vt|vm)\.tiktok\.com$/', $host) || str_contains((string) parse_url($url, PHP_URL_PATH), '/t/')) {
            try {
                $url = img_http($url, 15)[1] ?: $url;
            } catch (Throwable) {
                return null;
            }
        }
        return preg_match('#tiktok\.com/@[^/]*/photo/\d+#', $url) ? $url : null;
    }
    if (preg_match('/(^|\.)youtube\.com$/', $host)) {
        if (preg_match('#^/post/([\w-]+)#', (string) parse_url($url, PHP_URL_PATH), $m)) {
            return "https://www.youtube.com/post/{$m[1]}";
        }
        parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
        if (!empty($q['lb']) && preg_match('/^[\w-]+$/', (string) $q['lb'])) {   // …/community?lb=ID (link lama)
            return "https://www.youtube.com/post/{$q['lb']}";
        }
    }
    return null;
}

/** Info postingan foto (TikTok /photo/ atau YouTube /post/). */
function img_post_info(string $url): array
{
    return str_contains(img_host($url), 'tiktok.com') ? img_tiktok_info($url) : img_youtube_post_info($url);
}

function img_tiktok_info(string $url): array
{
    $item = null;
    // Halaman foto kadang kosong; halaman /video/ dengan id yang sama berisi data yang sama
    foreach (array_unique([$url, preg_replace('#/photo/#', '/video/', $url)]) as $u) {
        [$html] = img_http($u);
        if (preg_match('#<script id="__UNIVERSAL_DATA_FOR_REHYDRATION__"[^>]*>(.*?)</script>#s', $html, $m)) {
            $d = json_decode($m[1], true);
            $item = $d['__DEFAULT_SCOPE__']['webapp.video-detail']['itemInfo']['itemStruct'] ?? null;
            if (!empty($item['imagePost']['images'])) {
                break;
            }
        }
    }
    if (empty($item['imagePost']['images'])) {
        throw new RuntimeException('Foto TikTok ini tidak bisa dibaca (postingan dihapus, private, atau dibatasi wilayah).');
    }
    $pick = function (array $list) {
        foreach ($list as $u) {
            if (preg_match('/\.jpe?g|jpeg/i', $u)) {
                return $u;
            }
        }
        return $list[0] ?? '';
    };
    $media = [];
    foreach ($item['imagePost']['images'] as $img) {
        $u = $pick((array) ($img['imageURL']['urlList'] ?? []));
        if ($u) {
            $media[] = ['type' => 'image', 'url' => $u, 'thumb' => $u, 'w' => (int) ($img['imageWidth'] ?? 0), 'h' => (int) ($img['imageHeight'] ?? 0)];
        }
    }
    $title = trim((string) ($item['imagePost']['title'] ?? '')) ?: trim((string) ($item['desc'] ?? ''));
    $user = (string) ($item['author']['uniqueId'] ?? '');
    return [
        'url' => $url,
        'title' => mb_substr($title ?: "Foto TikTok $user", 0, 120),
        'uploader' => $user,
        'thumbnail' => $pick((array) ($item['imagePost']['cover']['imageURL']['urlList'] ?? [])) ?: ($media[0]['url'] ?? ''),
        'media' => $media,
        'audio' => (string) ($item['music']['playUrl'] ?? ''),
        'audio_title' => (string) ($item['music']['title'] ?? ''),
    ];
}

function img_youtube_post_info(string $url): array
{
    [$html] = img_http($url);
    if (!preg_match('/var ytInitialData = (\{.*?\});<\/script>/s', $html, $m) || !is_array($d = json_decode($m[1], true))) {
        throw new RuntimeException('Postingan YouTube ini tidak bisa dibaca.');
    }
    $find = function ($o, string $key, int $max) use (&$find) {
        $out = [];
        if (is_array($o)) {
            if (isset($o[$key])) {
                $out[] = $o[$key];
            }
            foreach ($o as $v) {
                if (count($out) >= $max) {
                    break;
                }
                if (is_array($v)) {
                    $out = array_merge($out, $find($v, $key, $max - count($out)));
                }
            }
        }
        return $out;
    };
    $post = $find($d, 'backstagePostRenderer', 1)[0] ?? null;
    if (!$post) {
        throw new RuntimeException('Postingan YouTube ini tidak ditemukan (dihapus atau khusus member).');
    }
    $media = [];
    foreach ($find($post['backstageAttachment'] ?? [], 'backstageImageRenderer', 50) as $r) {
        $t = end($r['image']['thumbnails']);
        if (empty($t['url'])) {
            continue;
        }
        // Ukuran & format asli: buang parameter ukuran/crop di belakang "=" terakhir
        $orig = preg_replace('/=[a-z][^\/=]*(=[^\/]*)?$/i', '', $t['url']) . '=s0';
        $media[] = ['type' => 'image', 'url' => $orig, 'thumb' => $t['url'], 'w' => (int) ($t['width'] ?? 0), 'h' => (int) ($t['height'] ?? 0)];
    }
    if (!$media) {
        throw new RuntimeException('Postingan YouTube ini tidak berisi gambar.');
    }
    $text = trim(implode('', array_column((array) ($post['contentText']['runs'] ?? []), 'text')));
    $user = (string) ($post['authorText']['runs'][0]['text'] ?? '');
    return [
        'url' => $url,
        'title' => mb_substr(preg_replace('/\s+/', ' ', $text) ?: "Postingan $user", 0, 120),
        'uploader' => $user,
        'thumbnail' => $media[0]['thumb'],
        'media' => $media,
        'audio' => '',
        'audio_title' => '',
    ];
}

/**
 * Instagram: info yt-dlp (--dump-single-json --ignore-no-formats-error) → daftar foto/video kalau postingannya foto
 * atau carousel. null = video tunggal biasa (pakai alur download video).
 */
function img_instagram_media(array $info): ?array
{
    $entries = ($info['_type'] ?? '') === 'playlist' ? (array) ($info['entries'] ?? []) : [$info];
    if (count($entries) === 1 && !empty($entries[0]['formats'])) {
        return null;
    }
    $media = [];
    foreach ($entries as $e) {
        $thumbs = array_values(array_filter((array) ($e['thumbnails'] ?? []), fn($t) => !empty($t['url'])));
        usort($thumbs, fn($a, $b) => ((int) ($a['width'] ?? 0)) <=> ((int) ($b['width'] ?? 0)));
        $big = end($thumbs) ?: ['url' => $e['thumbnail'] ?? ''];
        $small = $thumbs[(int) floor((count($thumbs) - 1) / 2)] ?? $big;
        // Video di carousel: file MP4 utuh (bukan potongan DASH). Instagram mengurutkan dari kualitas tertinggi;
        // yang ada suaranya diutamakan (video tanpa suara, mis. boomerang, tetap diambil).
        $vid = null;
        foreach ((array) ($e['formats'] ?? []) as $f) {
            if (empty($f['url']) || ($f['protocol'] ?? 'https') !== 'https' || ($f['vcodec'] ?? '') === 'none'
                || str_contains((string) ($f['format_id'] ?? ''), 'dash')) {
                continue;
            }
            $score = [($f['acodec'] ?? '') !== 'none' ? 1 : 0, (int) ($f['height'] ?? 0)];
            if (!$vid || $score > $vid[0]) {
                $vid = [$score, $f];
            }
        }
        $vid = $vid[1] ?? null;
        if (!empty($e['formats']) && $vid) {
            $media[] = ['type' => 'video', 'url' => $vid['url'], 'thumb' => $small['url'], 'w' => (int) ($vid['width'] ?? 0), 'h' => (int) ($vid['height'] ?? 0)];
        } elseif (!empty($big['url'])) {
            $media[] = ['type' => 'image', 'url' => $big['url'], 'thumb' => $small['url'], 'w' => (int) ($big['width'] ?? 0), 'h' => (int) ($big['height'] ?? 0)];
        }
    }
    return $media ?: null;
}

/** Ekstensi file dari content-type / isi file. */
function img_ext(string $file, string $type): string
{
    $head = (string) @file_get_contents($file, false, null, 0, 16);
    return match (true) {
        str_starts_with($head, "\xFF\xD8") => 'jpg',
        str_starts_with($head, "\x89PNG") => 'png',
        str_starts_with($head, 'GIF8') => 'gif',
        str_starts_with($head, 'RIFF') && substr($head, 8, 4) === 'WEBP' => 'webp',
        substr($head, 4, 4) === 'ftyp' && preg_match('/heic|heix|mif1/', substr($head, 8, 4)) => 'heic',
        substr($head, 4, 4) === 'ftyp' => 'mp4',
        str_contains($type, 'mpeg') || str_starts_with($head, 'ID3') => 'mp3',
        default => 'jpg',
    };
}

/** Thumbnail / cover video dengan resolusi tertinggi dari info yt-dlp (YouTube: maxresdefault). */
function img_best_thumb(array $info): string
{
    $best = null;
    foreach ((array) ($info['thumbnails'] ?? []) as $t) {
        if (empty($t['url']) || str_contains((string) $t['url'], '.webp')) {
            continue;   // utamakan JPG supaya langsung bisa dipakai di mana saja
        }
        $score = (int) ($t['width'] ?? 0) * (int) ($t['height'] ?? 0) + (int) ($t['preference'] ?? 0);
        if (!$best || $score >= $best[0]) {
            $best = [$score, $t['url']];
        }
    }
    return $best[1] ?? (string) ($info['thumbnail'] ?? '');
}

/** Daftar foto/video terbaru dari link postingan (link CDN TikTok/Instagram kedaluwarsa setelah beberapa jam). */
function img_refresh_media(array $job): array
{
    $url = (string) $job['url'];
    if ($u = img_post_url($url)) {
        return img_post_info($u)['media'];
    }
    if (preg_match('/(^|\.)instagram\.com$/', strtolower((string) parse_url($url, PHP_URL_HOST)))) {
        $cmd = ytdlp_cmd() . ' --dump-single-json --no-playlist --no-warnings --socket-timeout 20 --ignore-no-formats-error -- '
            . sh_arg($url);
        [, $raw] = run_with_timeout($cmd, 60);
        foreach (explode("\n", $raw) as $line) {
            if (str_starts_with($line, '{') && is_array($info = json_decode($line, true))) {
                return img_instagram_media($info) ?? [];
            }
        }
    }
    return [];
}

/**
 * Worker: unduh foto pilihan (job['media'] = [{type, url, i}], i = urutan di postingan). Satu file → langsung
 * downloads/<judul>.jpg; lebih dari satu (atau ada musik TikTok) → downloads/<judul>.zip berisi 01.jpg, 02.jpg, …
 * Foto WEBP/HEIC diubah ke JPG supaya bisa dibuka & diedit di mana saja.
 */
function run_image_download(string $id, array $job, string $tmpDir, string $cancelFlag): void
{
    rrmdir($tmpDir);
    mkdir($tmpDir, 0777, true);
    $media = array_values((array) ($job['media'] ?? []));
    $total = count($media) + (!empty($job['audio']) ? 1 : 0);
    $fresh = null;
    $files = [];
    $size = [0, 0];
    update_job($id, ['status' => 'downloading', 'stage' => 'Mengunduh foto…', 'progress' => 0]);

    foreach ($media as $n => $m) {
        if (file_exists($cancelFlag)) {
            throw new Cancelled();
        }
        $isVid = ($m['type'] ?? '') === 'video';
        update_job($id, ['stage' => ($isVid ? 'Mengunduh video' : 'Mengunduh foto') . ' (' . ($n + 1) . "/$total)",
            'progress' => round($n / $total * 100, 1)]);
        $tmp = "$tmpDir/m$n";
        $type = '';
        try {
            [, , $type] = img_http($m['url'], 0, [], $tmp);
        } catch (Throwable $e) {
            // Link CDN kedaluwarsa (mis. klik Coba lagi keesokan harinya): ambil daftar baru dari postingan, sekali saja
            $fresh ??= img_refresh_media($job);
            $alt = $fresh[(int) ($m['i'] ?? $n)]['url'] ?? '';
            if (($job['media_src'] ?? '') === 'thumb' || $alt === '') {
                throw new RuntimeException('Gagal mengunduh ' . ($isVid ? 'video' : 'foto') . ' ke-' . ($n + 1) . ': ' . $e->getMessage());
            }
            [, , $type] = img_http($alt, 0, [], $tmp);
        }
        $ext = img_ext($tmp, $type);
        if (in_array($ext, ['webp', 'heic'], true)) {
            $jpg = "$tmp.jpg";
            sh_exec(sh_arg(FFMPEG) . ' -hide_banner -loglevel error -y -i ' . sh_arg($tmp)
                . ' -frames:v 1 -q:v 2 ' . sh_arg($jpg) . ' 2>&1', $o, $code);
            if (($code !== 0 || !is_file($jpg) || !filesize($jpg)) && IS_MAC) {
                sh_exec('/usr/bin/sips -s format jpeg ' . sh_arg($tmp) . ' --out ' . sh_arg($jpg) . ' 2>&1', $o, $code);
            }
            if (is_file($jpg) && filesize($jpg) > 0) {
                @unlink($tmp);
                $tmp = $jpg;
                $ext = 'jpg';
            }
        }
        if ($n === 0 && !$isVid && ($dim = @getimagesize($tmp))) {
            $size = [$dim[0], $dim[1]];
        }
        $files[] = [$tmp, sprintf('%02d.%s', ($m['i'] ?? $n) + 1, $ext)];
    }
    if (!empty($job['audio'])) {
        update_job($id, ['stage' => "Mengunduh musik ($total/$total)", 'progress' => round(($total - 1) / $total * 100, 1)]);
        try {
            [, , $type] = img_http($job['audio'], 0, [], "$tmpDir/audio");
            $files[] = ["$tmpDir/audio", 'musik.' . (img_ext("$tmpDir/audio", $type) === 'mp4' ? 'm4a' : 'mp3')];
        } catch (Throwable) {
            // musik gagal tidak menggagalkan foto
        }
    }

    $title = safe_filename($job['title'] ?: 'foto');
    if (count($files) === 1) {
        [$src, $name] = $files[0];
        $output = unique_path(DOWNLOAD_DIR, $title, pathinfo($name, PATHINFO_EXTENSION));
        rename($src, $output);
    } else {
        update_job($id, ['status' => 'converting', 'stage' => 'Mengemas jadi ZIP…', 'progress' => 100]);
        $output = unique_path(DOWNLOAD_DIR, $title, 'zip');
        $zip = new ZipArchive();
        if ($zip->open($output, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Gagal membuat file ZIP.');
        }
        foreach ($files as [$src, $name]) {
            $zip->addFile($src, $name);
            $zip->setCompressionName($name, ZipArchive::CM_STORE);   // foto sudah terkompresi
        }
        $zip->close();
    }
    @chmod($output, 0666);
    rrmdir($tmpDir);
    $imgs = count(array_filter($media, fn($m) => ($m['type'] ?? '') !== 'video'));
    $vids = count($media) - $imgs;
    update_job($id, [
        'status' => 'done', 'stage' => 'Selesai', 'progress' => 100, 'speed' => '', 'eta' => '',
        'file' => basename($output),
        'path' => $output,
        'size' => filesize($output),
        'result' => [
            'resolution' => $size[0] ? "{$size[0]}×{$size[1]}" : null,
            'count' => implode(' + ', array_filter([$imgs ? "$imgs foto" : '', $vids ? "$vids video" : '',
                count($files) > count($media) ? 'musik' : ''])),
        ],
        'note' => '',
    ]);
}
