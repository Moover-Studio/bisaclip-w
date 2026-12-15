<?php
// Magnific (dulu Freepik) Stock Video API: sumber footage tambahan untuk Clip narasi selain YouTube.
// Key: Pengaturan → API key (storage/magnific.key). Dokumentasi: https://docs.magnific.com/api-reference/videos/videos-api
// Unduhan bisa terhitung kuota akun, jadi hanya footage yang benar-benar terpilih yang diunduh, dan file aslinya disimpan
// (storage/magnific/<id>.*) supaya pemakaian ulang tidak mengunduh lagi.

const MAGNIFIC_BASE = 'https://api.magnific.com';
const MAGNIFIC_KEY_FILE = STORAGE_DIR . '/magnific.key';
const MAGNIFIC_DIR = STORAGE_DIR . '/magnific';

function magnific_key(): string
{
    return trim((string) @file_get_contents(MAGNIFIC_KEY_FILE));
}

/** GET ke API Magnific → [kode HTTP, data JSON|null]. */
function magnific_http(string $path, array $query = [], int $timeout = 20, string $key = ''): array
{
    $key = $key !== '' ? $key : magnific_key();
    if ($key === '') {
        return [0, null];
    }
    $ch = http_init(MAGNIFIC_BASE . $path . ($query ? '?' . http_build_query($query) : ''));
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => $timeout, CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_HTTPHEADER => ['x-magnific-api-key: ' . $key, 'Accept: application/json', 'Accept-Language: en-US']]);
    $body = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return [$code, is_string($body) ? json_decode($body, true) : null];
}

/** Pesan error yang bisa dibaca user. */
function magnific_error(int $code, ?array $d): string
{
    $msg = (string) ($d['message'] ?? $d['error'] ?? '');
    return match (true) {
        $code === 0 => 'Tidak bisa terhubung ke Magnific.',
        $code === 401 => 'API key Magnific tidak valid.',
        $code === 403 => 'Akun Magnific tidak punya akses ke item ini' . ($msg !== '' ? " ($msg)" : '') . '.',
        $code === 429 => 'Batas unduhan / permintaan Magnific tercapai. Coba lagi nanti.',
        default => "Magnific error $code" . ($msg !== '' ? ": $msg" : ''),
    };
}

/** "00:00:28" / "00:25" / 28 → detik. */
function magnific_dur($v): float
{
    if (is_numeric($v)) {
        return (float) $v;
    }
    $t = 0.0;
    foreach (explode(':', (string) $v) as $p) {
        $t = $t * 60 + (float) $p;
    }
    return $t;
}

/**
 * Cari stock footage (rekaman nyata, bukan AI / motion graphics). Hasil: [['id' => 'mg_123', 'mid', 'title', 'dur', 'thumb', 'preview', 'url', 'premium'], …].
 * Gagal / tanpa key = [] (Clip narasi tetap jalan dengan YouTube saja).
 */
function magnific_search(string $term, int $n = 4, bool $vertical = false): array
{
    if (magnific_key() === '' || trim($term) === '') {
        return [];
    }
    // $vertical (hasil 9:16): footage 9:16 diutamakan (filter aspect_ratio hanya menaikkan urutan, jadi disaring lagi di sini);
    // sisanya landscape 4K (bagian tengahnya tetap ±1200 px lebar setelah dipotong ke 9:16)
    [$code, $d] = magnific_http('/v1/videos', ['term' => $term, 'order' => 'relevance', 'filters' => [
        'category' => 'footage', 'ai-generated' => ['excluded' => 1], 'duration' => ['from' => 4, 'to' => 120],
    ] + ($vertical ? ['aspect_ratio' => ['9:16']] : [])]);
    if ($code !== 200 || !is_array($d['data'] ?? null)) {
        return [];
    }
    $data = $d['data'];
    if ($vertical) {
        $rank = fn($v) => (($v['aspect_ratio'] ?? '') === '9:16' ? 0 : (strtolower((string) ($v['quality'] ?? '')) === '4k' ? 1 : 3));
        $data = array_values(array_filter($data, fn($v) => $rank($v) < 3));
        usort($data, fn($a, $b) => $rank($a) <=> $rank($b));
    }
    $out = [];
    foreach ($data as $v) {
        $thumb = (string) ($v['thumbnails'][0]['url'] ?? '');
        if (empty($v['id']) || $thumb === '' || !empty($v['is_ai_generated'])) {
            continue;
        }
        // Thumbnail terbesar (lebih jelas untuk dinilai AI)
        foreach ((array) ($v['thumbnails'] ?? []) as $t) {
            if ((int) ($t['width'] ?? 0) > 0 && (int) ($t['width'] ?? 0) <= 800) {
                $thumb = (string) $t['url'];
            }
        }
        $out[] = ['id' => 'mg_' . (int) $v['id'], 'mid' => (int) $v['id'], 'title' => mb_substr((string) ($v['name'] ?? ''), 0, 120),
            'dur' => magnific_dur($v['duration'] ?? 0) ?: 10.0, 'thumb' => $thumb, 'preview' => (string) ($v['previews'][0]['url'] ?? ''),
            'url' => (string) ($v['url'] ?? ''), 'premium' => !empty($v['premium']), 'channel' => 'Magnific · ' . mb_substr((string) ($v['author']['name'] ?? ''), 0, 40)]
            + (($v['aspect_ratio'] ?? '') === '9:16' ? ['vertical' => true] : []);
        if (count($out) >= $n) {
            break;
        }
    }
    return $out;
}

/** File asli yang sudah pernah diunduh (null kalau belum). */
function magnific_cached(int $mid): ?string
{
    foreach (glob(MAGNIFIC_DIR . "/$mid.*") ?: [] as $f) {
        if (!str_ends_with($f, '.part') && filesize($f) > 10000) {
            return $f;
        }
    }
    return null;
}

/**
 * Siapkan unduhan: [file cache tujuan, URL unduhan, ambil penuh?]. URL null = sudah tersimpan di cache.
 * Endpoint download selalu memberi file ASLI (sering ProRes .mov 4K ratusan MB, dicek 9 Des 2026: tidak ada pilihan resolusi),
 * jadi file asli > MAGNIFIC_FULL_MAX MB tidak diunduh penuh: ffmpeg mengambil potongan yang dibutuhkan saja langsung dari URL.
 * Memanggil endpoint download (bisa terhitung kuota) hanya kalau belum ada di cache. Gagal → RuntimeException.
 */
const MAGNIFIC_FULL_MAX = 60;

function magnific_prepare(int $mid): array
{
    if ($f = magnific_cached($mid)) {
        return [$f, null, false];
    }
    $size = 0;
    [$c0, $info] = magnific_http("/v1/videos/$mid", [], 20);
    foreach ((array) ($info['data']['options'] ?? []) as $o) {
        if (!empty($o['is_original'])) {
            $size = (float) ($o['size'] ?? 0);   // MB
        }
    }
    [$code, $d] = magnific_http("/v1/videos/$mid/download", [], 30);
    $url = (string) ($d['data']['url'] ?? '');
    if ($code !== 200 || $url === '') {
        throw new RuntimeException(magnific_error($code, $d));
    }
    $ext = strtolower(pathinfo((string) ($d['data']['filename'] ?? ''), PATHINFO_EXTENSION));
    @mkdir(MAGNIFIC_DIR, 0777, true);
    @chmod(MAGNIFIC_DIR, 0777);
    return [MAGNIFIC_DIR . "/$mid." . (preg_match('/^(mp4|mov|webm|mkv|m4v)$/', $ext) ? $ext : 'mp4'), $url, $size > 0 && $size <= MAGNIFIC_FULL_MAX];
}

/**
 * Perintah shell: potong [a, b] tanpa suara, maks. 1080p, ke $out (mp4 H.264). Sumber: cache, file asli kecil (diunduh penuh &
 * disimpan), atau langsung dari URL (file asli besar: hanya bagian yang dibutuhkan yang diambil).
 * Dipakai bersama perintah yt-dlp di unduhan paralel Clip narasi.
 */
function magnific_segment_cmd(int $mid, float $a, float $b, string $out): string
{
    [$file, $url, $full] = magnific_prepare($mid);
    $get = '';
    $src = $file;
    if ($url !== null && $full) {
        $get = 'curl -sSL --fail --max-time 300 -o ' . sh_arg("$file.part") . ' ' . sh_arg($url) . ' && mv ' . sh_arg("$file.part") . ' ' . sh_arg($file) . ' && ';
    } elseif ($url !== null) {
        $src = $url;
    }
    return 'sh -c ' . sh_arg($get . sh_arg(FFMPEG) . ' -hide_banner -nostdin -y -loglevel error -rw_timeout 60000000 -ss ' . sprintf('%.2f', $a)
        . ' -i ' . sh_arg($src) . ' -t ' . sprintf('%.2f', max(0.5, $b - $a))
        . " -an -vf \"" . (function_exists('nar_vertical') && nar_vertical()
            // 9:16: sisi pendek s.d. 2160 (4K landscape tidak diperkecil dulu, supaya setelah dipotong ke 9:16 tetap tajam)
            ? "scale=w='if(gt(iw,ih),-2,min(1080,iw))':h='if(gt(iw,ih),min(2160,ih),-2)':flags=lanczos"
            : "scale=w='min(1920,iw)':h='min(1920,ih)':force_original_aspect_ratio=decrease:flags=lanczos")
        . ",scale=trunc(iw/2)*2:trunc(ih/2)*2,format=yuv420p\" -c:v libx264 -preset veryfast -crf 18 -movflags +faststart " . sh_arg($out));
}
