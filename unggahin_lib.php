<?php
// Unggahin (unggahin.com): penjadwal TikTok. API key "ugh_..." (Pengaturan → API key), REST https://unggahin.com/api/v1.
// Lewat API, posting baru selalu DRAFT: pengaturan TikTok (privasi, komentar, duet, stitch, pengungkapan konten) & jadwalnya
// dipilih manusia di aplikasi Unggahin lewat editUrl. Alur kirim clip: POST /media (isi file mentah) → POST /posts (draft).
// Catatan kiriman per clip: storage/unggahin_posts.json { job_id: [ {post, account, name, edit, at} ] }.

define('UGH_BASE', 'https://unggahin.com/api/v1');
define('UGH_KEY_FILE', STORAGE_DIR . '/unggahin.key');
define('UGH_POSTS_FILE', STORAGE_DIR . '/unggahin_posts.json');

function ugh_key(): string
{
    return trim((string) @file_get_contents(UGH_KEY_FILE));
}

/** Panggil API Unggahin. $body array = JSON; string = isi mentah (pakai $file untuk mengalirkan file besar). Hasil [kode, data]. */
function ugh_http(string $method, string $path, ?array $body = null, int $timeout = 30, ?string $key = null, ?string $file = null, array $hdr = []): array
{
    $key ??= ugh_key();
    if ($key === '') {
        throw new RuntimeException('Isi API key Unggahin dulu di Pengaturan → API key.');
    }
    $ch = http_init(UGH_BASE . $path);
    $headers = array_merge(['Authorization: Bearer ' . $key, 'Accept: application/json'], $hdr);
    $opt = [CURLOPT_RETURNTRANSFER => true, CURLOPT_CUSTOMREQUEST => $method, CURLOPT_TIMEOUT => $timeout, CURLOPT_CONNECTTIMEOUT => 15];
    $fh = null;
    if ($file !== null) {
        // Unggah video: isi file dialirkan (tidak dimuat ke memori); CUSTOMREQUEST membuat metodenya tetap POST
        $fh = fopen($file, 'rb');
        $opt += [CURLOPT_UPLOAD => true, CURLOPT_INFILE => $fh, CURLOPT_INFILESIZE => filesize($file)];
        $headers[] = 'Expect:';
    } elseif ($body !== null) {
        $opt[CURLOPT_POSTFIELDS] = json_encode($body, JSON_UNESCAPED_UNICODE);
        $headers[] = 'Content-Type: application/json';
    }
    $opt[CURLOPT_HTTPHEADER] = $headers;
    curl_setopt_array($ch, $opt);
    $raw = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    if ($fh) {
        fclose($fh);
    }
    if ($raw === false) {
        throw new RuntimeException('Tidak bisa menghubungi Unggahin (' . $err . '). Periksa internet lalu coba lagi.');
    }
    return [$code, json_decode((string) $raw, true)];
}

/** Pesan error Unggahin yang bisa dibaca user. */
function ugh_error_text(int $code, $d): string
{
    $msg = trim((string) ($d['error']['message'] ?? ''));
    return match (true) {
        $code === 401 => 'API key Unggahin ditolak. Pastikan key yang disalin benar, masih aktif, dan belum kedaluwarsa.',
        $code === 403 => 'API key Unggahin tidak punya izin untuk ini' . ($msg !== '' ? " ($msg)" : '') . '. Buat key dengan izin read & write.',
        $code === 413 => 'Video terlalu besar untuk Unggahin (maks. 1 GB).',
        $code === 429 => 'Terlalu banyak permintaan ke Unggahin. Tunggu sebentar lalu coba lagi.',
        $msg !== '' => 'Unggahin: ' . $msg,
        default => "Unggahin membalas kode $code. Coba lagi sebentar lagi.",
    };
}

/** GET yang hasilnya data (error → exception). */
function ugh_get(string $path, int $timeout = 30, ?string $key = null): array
{
    [$code, $d] = ugh_http('GET', $path, null, $timeout, $key);
    if ($code !== 200) {
        throw new RuntimeException(ugh_error_text($code, $d));
    }
    return (array) ($d['data'] ?? []);
}

/** Info untuk Pengaturan & dialog kirim: workspace + akun TikTok (tanpa key). */
function ugh_info(?string $key = null): array
{
    $w = ugh_get('/workspace', 20, $key);
    $accs = array_map(fn($a) => ['id' => (string) $a['id'], 'name' => (string) ($a['name'] ?? ''), 'platform' => (string) ($a['platform'] ?? 'TIKTOK'),
        'avatar' => (string) ($a['avatarUrl'] ?? ''), 'reconnect' => !empty($a['needsReconnect']), 'paused' => !empty($a['paused'])],
        (array) (ugh_get('/accounts', 20, $key)['accounts'] ?? []));
    return ['workspace' => (string) ($w['name'] ?? ''), 'role' => (string) ($w['you']['role'] ?? ''), 'scopes' => (array) ($w['key']['scopes'] ?? []),
        'per_day' => (int) ($w['limits']['postsPerAccountPerDay'] ?? 0), 'app' => (string) ($w['appUrl'] ?? 'https://unggahin.com'), 'accounts' => $accs];
}

function ugh_posts(): array
{
    return (array) (json_decode((string) @file_get_contents(UGH_POSTS_FILE), true) ?: []);
}

/**
 * Kirim clip (job render) ke Unggahin sebagai draft di akun $accIds dengan $caption. Video diunggah sekali, satu draft per akun.
 * Hasil: daftar draft [{post, account, name, edit, at}] (juga dicatat di unggahin_posts.json).
 */
function ugh_send(array $job, array $accIds, string $caption): array
{
    $file = DOWNLOAD_DIR . '/' . ($job['file'] ?? '');
    if (($job['status'] ?? '') !== 'done' || empty($job['file']) || !is_file($file)) {
        throw new RuntimeException('Clip belum selesai dirender atau filenya tidak ada.');
    }
    if (filesize($file) > 1073741824) {
        throw new RuntimeException('Video terlalu besar untuk Unggahin (maks. 1 GB).');
    }
    @set_time_limit(0);
    $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
    $type = ['mov' => 'video/quicktime', 'webm' => 'video/webm'][$ext] ?? 'video/mp4';
    $name = preg_replace('/[^\w.-]+/', '-', (string) ($job['title'] ?? '')) ?: 'clip';
    [$code, $d] = ugh_http('POST', '/media', null, 900, null, $file, ['Content-Type: ' . $type, 'X-File-Name: ' . rawurlencode(mb_substr($name, 0, 80) . '.' . ($ext ?: 'mp4'))]);
    if ($code !== 201 && $code !== 200) {
        throw new RuntimeException(ugh_error_text($code, $d));
    }
    // Bentuk balasan unggah tidak dirinci di dokumentasi: data.media (objek / list) atau data.id
    $md = $d['data']['media'] ?? $d['data'] ?? [];
    $mid = (string) (is_array($md) && array_is_list($md) ? ($md[0]['id'] ?? '') : ($md['id'] ?? ''));
    if ($mid === '') {
        throw new RuntimeException('Unggahin tidak mengembalikan id video. Coba lagi.');
    }
    [$code, $d] = ugh_http('POST', '/posts', ['mediaId' => $mid, 'accountIds' => array_values($accIds), 'caption' => mb_substr($caption, 0, 2200)], 60);
    if ($code !== 201 && $code !== 200) {
        throw new RuntimeException(ugh_error_text($code, $d));
    }
    $out = [];
    foreach ((array) ($d['data']['posts'] ?? []) as $p) {
        $out[] = ['post' => (string) ($p['id'] ?? ''), 'account' => (string) ($p['account']['id'] ?? ''), 'name' => (string) ($p['account']['name'] ?? ''),
            'edit' => (string) ($p['editUrl'] ?? ''), 'at' => time()];
    }
    $all = ugh_posts();
    $all[$job['id']] = array_merge(array_values(array_filter((array) ($all[$job['id']] ?? []), fn($x) => !in_array($x['account'], $accIds, true))), $out);
    file_put_contents(UGH_POSTS_FILE . '.tmp', json_encode($all, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    rename(UGH_POSTS_FILE . '.tmp', UGH_POSTS_FILE);
    return $out;
}

/** Zona waktu workspace Unggahin (jadwal reschedule memakai jam lokal workspace); disimpan sebentar supaya tidak tiap clip ditanya. */
function ugh_tz(): string
{
    static $tz = null;
    if ($tz === null) {
        try {
            $tz = (string) (ugh_get('/workspace', 20)['timezone'] ?? '') ?: APP_TZ;
        } catch (Throwable $e) {
            $tz = APP_TZ;
        }
    }
    return $tz;
}

/** Slot yang sudah terisi jadwal Unggahin: { ts dibulatkan 10 menit: [id akun] } (format sama dengan repliz_taken). */
function ugh_taken(): array
{
    $taken = [];
    try {
        foreach ((array) (ugh_get('/posts?status=SCHEDULED&limit=200', 20)['posts'] ?? []) as $p) {
            $ts = strtotime((string) ($p['scheduledAt'] ?? ''));
            if ($ts) {
                $taken[(int) (round($ts / 600) * 600)][] = (string) ($p['account']['id'] ?? '');
            }
        }
    } catch (Throwable $e) {
    }
    return $taken;
}

/**
 * Jadwalkan draft ke waktu $at lewat POST /posts/{id}/reschedule {date, hour} (jam bulat, zona waktu workspace; key admin / owner).
 * Hasil [berhasil, pesan]. Gagal (mis. pengaturan TikTok belum dipilih) → draft tetap ada, dijadwalkan manual lewat editUrl.
 */
function ugh_reschedule(string $postId, int $at): array
{
    $d = new DateTime('@' . $at);
    $d->setTimezone(new DateTimeZone(ugh_tz()));
    [$code, $r] = ugh_http('POST', '/posts/' . rawurlencode($postId) . '/reschedule', ['date' => $d->format('Y-m-d'), 'hour' => (int) $d->format('G')], 30);
    return $code >= 200 && $code < 300 ? [true, ''] : [false, ugh_error_text($code, $r)];
}

/** Catat hasil jadwal pada draft yang sudah tercatat (job → post). */
function ugh_mark(string $jobId, string $postId, array $patch): void
{
    $all = ugh_posts();
    foreach ($all[$jobId] ?? [] as $i => $p) {
        if ($p['post'] === $postId) {
            $all[$jobId][$i] = $patch + $p;
        }
    }
    file_put_contents(UGH_POSTS_FILE . '.tmp', json_encode($all, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    rename(UGH_POSTS_FILE . '.tmp', UGH_POSTS_FILE);
}
