<?php
// Jadwalkan clip ke media sosial lewat Repliz (repliz.com, Public API — paket Premium+ untuk Schedule, Storage = add-on).
// Dimuat oleh config.php.
//
// Alur satu clip:
//   1. Antri: storage/repliz/queue/<id>.json per (job render, akun tujuan) — status queued.
//   2. Pengirim latar (tools/repliz_send.php): file clip diunggah SEKALI per job ke Repliz Storage (init → PUT ke URL presigned →
//      complete; hasil di storage/repliz/files/<job>.json), lalu satu jadwal dibuat per akun → status scheduled (+ scheduleId).
//   3. Sinkron status (repliz_sync(), dipanggil Studio / halaman Modal): status jadwal dari Repliz — pending / process / success / error.
//      success = sudah tayang → clip ditandai "Sudah upload" (tanggal tayang) & dicatat sebagai clip dipakai di catatan produksi.
// Waktu tayang bawaan: slot jam upload kosong berikutnya dari Kalender upload (repliz_next_slot()).

const REPLIZ_BASE = 'https://api.repliz.com';
const REPLIZ_DIR = STORAGE_DIR . '/repliz';
const REPLIZ_QUEUE = REPLIZ_DIR . '/queue';
const REPLIZ_KEY_FILE = STORAGE_DIR . '/repliz.key';              // akun Repliz utama (id 'main')
const REPLIZ_KEYS_FILE = STORAGE_DIR . '/repliz.keys.json';       // akun Repliz tambahan + nama tiap akun
const REPLIZ_TYPES = ['tiktok', 'instagram', 'youtube', 'facebook'];   // platform video yang dipakai BisaClip

/* ---------------- Kunci & HTTP ---------------- */

/*
 * Beberapa akun Repliz (mis. kantor & pribadi): tiap akun punya Access Key & Secret Key sendiri. Akun utama ('main') tetap di
 * storage/repliz.key (kompatibel dengan versi lama); akun tambahan di storage/repliz.keys.json. Semua fungsi Repliz bekerja
 * dengan "akun yang sedang dipakai" (repliz_use()); tanpa repliz_use() = akun pertama. Tiket menyimpan id akun Repliz-nya ('kid').
 */

/** Semua akun Repliz: kid => ['id', 'label', 'access', 'secret'], akun utama lebih dulu. */
function repliz_keys(): array
{
    $meta = json_decode((string) @file_get_contents(REPLIZ_KEYS_FILE), true) ?: [];
    $out = [];
    $k = json_decode((string) @file_get_contents(REPLIZ_KEY_FILE), true);
    if (!empty($k['access']) && !empty($k['secret'])) {
        $out['main'] = ['id' => 'main', 'label' => (string) ($meta['labels']['main'] ?? '') ?: 'Repliz utama', 'access' => $k['access'], 'secret' => $k['secret']];
    }
    foreach ((array) ($meta['extra'] ?? []) as $x) {
        if (!empty($x['id']) && !empty($x['access']) && !empty($x['secret']) && preg_match('/^k[a-f0-9]{6}$/', (string) $x['id'])) {
            $out[$x['id']] = ['id' => $x['id'], 'label' => (string) ($x['label'] ?? '') ?: 'Repliz', 'access' => $x['access'], 'secret' => $x['secret']];
        }
    }
    return $out;
}

/**
 * Akun Repliz default (dipilih di Pengaturan): yang ditampilkan di Jadwalkan post, Kalender upload, Arsip & room akun.
 * '' = semua akun Repliz. Belum dipilih = akun pertama. Kirim jadwal, cek status & bersih-bersih tetap jalan untuk semua akun.
 */
function repliz_default_kid(): string
{
    $keys = repliz_keys();
    if (count($keys) < 2) {
        return '';
    }
    $m = json_decode((string) @file_get_contents(REPLIZ_KEYS_FILE), true) ?: [];
    if (array_key_exists('default', $m)) {
        $d = (string) $m['default'];
        if ($d === '' || isset($keys[$d])) {
            return $d;
        }
    }
    return (string) array_key_first($keys);
}

function repliz_set_default(string $kid): void
{
    if ($kid !== '' && !isset(repliz_keys()[$kid])) {
        throw new InvalidArgumentException('Akun Repliz tidak ditemukan.');
    }
    repliz_keys_meta(function ($m) use ($kid) { $m['default'] = $kid; return $m; });
}

/** Akun Repliz yang ditampilkan (akun default saja, atau semua). */
function repliz_view_keys(): array
{
    $keys = repliz_keys();
    $d = repliz_default_kid();
    return $d !== '' && isset($keys[$d]) ? [$d => $keys[$d]] : $keys;
}

/** Ganti akun Repliz yang dipakai fungsi-fungsi berikutnya. Hasil: akun sebelumnya (untuk dikembalikan). */
function repliz_use(?string $kid): ?string
{
    $prev = $GLOBALS['REPLIZ_KID'] ?? null;
    $GLOBALS['REPLIZ_KID'] = $kid;
    return $prev;
}

/** Jalankan $fn($kid, $key) untuk tiap akun Repliz (akun aktif dikembalikan sesudahnya). Hasil: [kid => hasil]. */
function repliz_each(callable $fn, bool $viewOnly = false): array
{
    $out = [];
    foreach ($viewOnly ? repliz_view_keys() : repliz_keys() as $kid => $k) {
        $prev = repliz_use($kid);
        try {
            $out[$kid] = $fn($kid, $k);
        } finally {
            repliz_use($prev);
        }
    }
    return $out;
}

/** Jalankan $fn() dengan akun Repliz $kid. */
function repliz_with(string $kid, callable $fn)
{
    $prev = repliz_use($kid);
    try {
        return $fn();
    } finally {
        repliz_use($prev);
    }
}

/** Akun Repliz sebuah tiket (tiket lama sebelum ada beberapa akun = akun utama). */
function repliz_ticket_kid(array $t): string
{
    return (string) ($t['kid'] ?? '') ?: 'main';
}

/** Nama file cache per akun Repliz: akun utama memakai nama lama (tanpa akhiran). */
function repliz_kfile(string $base, ?string $kid = null): string
{
    $kid ??= repliz_cur_kid();
    return $kid === 'main' || $kid === '' ? $base : preg_replace('/(\.json)$/', "@$kid$1", $base);
}

function repliz_cur_kid(): string
{
    $kid = $GLOBALS['REPLIZ_KID'] ?? null;
    return $kid !== null ? $kid : (string) (array_key_first(repliz_keys()) ?? 'main');
}

/** Access Key & Secret Key akun Repliz yang sedang dipakai (Settings → Public API di repliz.com). null = belum diisi. */
function repliz_key(): ?array
{
    if (!empty($GLOBALS['REPLIZ_TRYKEY'])) {
        return $GLOBALS['REPLIZ_TRYKEY'];   // key yang sedang dicek sebelum disimpan
    }
    $keys = repliz_keys();
    $kid = $GLOBALS['REPLIZ_KID'] ?? null;
    return $kid !== null ? ($keys[$kid] ?? null) : (reset($keys) ?: null);
}

function repliz_key_check(string $access, string $secret): void
{
    if (!preg_match('/^[\w.\-]{6,200}$/', $access) || !preg_match('/^[\w.\-]{6,300}$/', $secret)) {
        throw new RuntimeException('Access Key / Secret Key Repliz tidak valid.');
    }
}

/** Simpan akun Repliz utama (kosong = hapus). */
function repliz_key_save(string $access, string $secret): void
{
    $access = trim($access);
    $secret = trim($secret);
    if ($access === '' && $secret === '') {
        @unlink(REPLIZ_KEY_FILE);
        return;
    }
    repliz_key_check($access, $secret);
    file_put_contents(REPLIZ_KEY_FILE, json_encode(['access' => $access, 'secret' => $secret]));
    @chmod(REPLIZ_KEY_FILE, 0600);
}

/** Baca / tulis data akun tambahan (storage/repliz.keys.json). */
function repliz_keys_meta(?callable $fn = null): array
{
    $m = json_decode((string) @file_get_contents(REPLIZ_KEYS_FILE), true) ?: [];
    $m += ['labels' => [], 'extra' => []];
    if ($fn) {
        $m = $fn($m);
        file_put_contents(REPLIZ_KEYS_FILE, json_encode($m, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        @chmod(REPLIZ_KEYS_FILE, 0600);
    }
    return $m;
}

/** Cek Access Key & Secret Key ke Repliz (daftar akun) sebelum disimpan; error yang jelas kalau ditolak. */
function repliz_key_test(string $access, string $secret): void
{
    repliz_key_check($access, $secret);
    $GLOBALS['REPLIZ_TRYKEY'] = ['id' => 'try', 'label' => '', 'access' => $access, 'secret' => $secret];
    try {
        [$code, $d] = repliz_http('GET', '/public/account?page=1&limit=1', null, 20);
    } finally {
        unset($GLOBALS['REPLIZ_TRYKEY']);
    }
    if ($code !== 200) {
        throw new RuntimeException(repliz_error_text($code, $d));
    }
}

/** Tambah akun Repliz (yang pertama jadi akun utama). Hasil: kid. */
function repliz_key_add(string $label, string $access, string $secret): string
{
    [$label, $access, $secret] = [trim(mb_substr($label, 0, 40)), trim($access), trim($secret)];
    foreach (repliz_keys() as $k) {
        if ($k['access'] === $access) {
            throw new RuntimeException('Akun Repliz ini sudah terpasang sebagai "' . $k['label'] . '".');
        }
    }
    repliz_key_test($access, $secret);
    if (!isset(repliz_keys()['main'])) {
        repliz_key_save($access, $secret);
        repliz_keys_meta(function ($m) use ($label) { $m['labels']['main'] = $label; return $m; });
        return 'main';
    }
    $kid = 'k' . bin2hex(random_bytes(3));
    repliz_keys_meta(function ($m) use ($kid, $label, $access, $secret) {
        $m['extra'][] = ['id' => $kid, 'label' => $label, 'access' => $access, 'secret' => $secret];
        return $m;
    });
    return $kid;
}

/** Hapus satu akun Repliz (ditolak kalau masih ada jadwal yang berjalan lewat akun itu). */
function repliz_key_remove(string $kid): void
{
    if ($n = repliz_kid_active($kid)) {
        throw new RuntimeException("Masih ada $n jadwal yang antri / terjadwal lewat akun Repliz ini. Batalkan atau tunggu sampai tayang dulu.");
    }
    if ($kid === 'main') {
        @unlink(REPLIZ_KEY_FILE);
    } else {
        repliz_keys_meta(function ($m) use ($kid) {
            $m['extra'] = array_values(array_filter($m['extra'], fn($x) => ($x['id'] ?? '') !== $kid));
            return $m;
        });
    }
    foreach (['accounts.json', 'remote_taken.json', 'remote_done.json'] as $f) {
        @unlink(repliz_kfile(REPLIZ_DIR . "/$f", $kid));
    }
}

/** Ganti nama akun Repliz (hanya untuk tampilan). */
function repliz_key_label(string $kid, string $label): void
{
    $label = trim(mb_substr($label, 0, 40));
    repliz_keys_meta(function ($m) use ($kid, $label) {
        if ($kid === 'main') {
            $m['labels']['main'] = $label;
        }
        foreach ($m['extra'] as &$x) {
            if (($x['id'] ?? '') === $kid) {
                $x['label'] = $label;
            }
        }
        return $m;
    });
}

/** Jadwal yang masih berjalan (antri / terjadwal / sedang tayang) di satu akun Repliz. */
function repliz_kid_active(string $kid): int
{
    return count(array_filter(repliz_tickets(), fn($t) => repliz_ticket_kid($t) === $kid && in_array($t['status'], ['queued', 'scheduled', 'process'], true)));
}

/** Akun Repliz (kid) pemilik akun media sosial $accId (dari cache daftar akun). */
function repliz_account_kid(string $accId): ?string
{
    foreach (repliz_accounts(false, true) as $a) {
        if ($a['id'] === $accId) {
            return $a['kid'];
        }
    }
    return null;
}

/**
 * Panggil Public API Repliz. Hasil: [kode HTTP, data JSON|null]. Error jaringan → RuntimeException (NET_ERROR_MSG).
 */
function repliz_http(string $method, string $path, ?array $body = null, int $timeout = 30): array
{
    // Baca data (GET) yang ditolak sesaat (429 dibatasi / 5xx Repliz sibuk / jaringan putus) diulang sampai 2x dengan jeda;
    // POST/PATCH/DELETE tidak diulang supaya jadwal tidak terbuat dua kali
    if ($method === 'GET') {
        for ($i = 0; ; $i++) {
            try {
                $r = repliz_http_once($method, $path, null, $timeout);
                if ($i >= 2 || !in_array($r[0], [0, 429, 500, 502, 503, 504], true)) {
                    return $r;
                }
            } catch (RuntimeException $e) {
                if ($i >= 2 || str_contains($e->getMessage(), 'API key')) {
                    throw $e;
                }
            }
            usleep(($i + 1) * 1200000);
        }
    }
    return repliz_http_once($method, $path, $body, $timeout);
}

function repliz_http_once(string $method, string $path, ?array $body = null, int $timeout = 30): array
{
    $k = repliz_key();
    if (!$k) {
        throw new RuntimeException('API key Repliz belum diisi. Buka Pengaturan → API key.');
    }
    // DNS di jaringan kantor kadang gagal ("name lookup timed out"): alamat IP terakhir yang berhasil diingat, dan kalau
    // pencarian nama gagal, permintaan langsung diulang ke IP itu (tanpa menunggu DNS lagi)
    $host = parse_url(REPLIZ_BASE, PHP_URL_HOST);
    $ipFile = REPLIZ_DIR . '/ip.txt';
    for ($try = 0; $try < 2; $try++) {
        $ch = http_init(REPLIZ_BASE . $path);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_CONNECTTIMEOUT => min(10, $timeout),
            CURLOPT_HTTPHEADER => array_merge(['Authorization: Basic ' . base64_encode($k['access'] . ':' . $k['secret']), 'Accept: application/json'],
                $body !== null ? ['Content-Type: application/json'] : []),
        ]);
        if ($try === 1) {
            curl_setopt($ch, CURLOPT_RESOLVE, ["$host:443:" . trim((string) @file_get_contents($ipFile))]);
        }
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        }
        $res = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        $errno = curl_errno($ch);
        $ip = (string) curl_getinfo($ch, CURLINFO_PRIMARY_IP);
        curl_close($ch);
        if ($res !== false) {
            if ($try === 0 && $ip !== '' && trim((string) @file_get_contents($ipFile)) !== $ip) {
                @mkdir(REPLIZ_DIR, 0777, true);
                @file_put_contents($ipFile, $ip);
                @chmod($ipFile, 0666);
            }
            return [$code, json_decode((string) $res, true)];
        }
        // Hanya gagal cari nama (6 = couldn't resolve host, 28 + "name lookup" = DNS timeout) yang diulang lewat IP tersimpan
        $dns = $errno === 6 || stripos($err, 'name lookup') !== false || stripos($err, 'resolve') !== false;
        if ($try === 0 && $dns && is_file($ipFile)) {
            continue;
        }
        break;
    }
    throw new RuntimeException(function_exists('is_net_error') && is_net_error($err) ? NET_ERROR_MSG : 'Repliz tidak bisa dihubungi: ' . $err);
}

/**
 * Statistik banyak postingan sekaligus (paralel, maks. 8 permintaan bersamaan), di-cache 15 menit per postingan
 * (Repliz sendiri hanya memperbarui angkanya tiap 15 menit). $items = [[postId, accountId], …]. Hasil: [postId => data | null].
 */
function repliz_post_stats(array $items, int $ttl = 900): array
{
    $dir = REPLIZ_DIR . '/stats';
    @mkdir($dir, 0777, true);
    $out = [];
    $todo = [];
    foreach ($items as [$post, $acc]) {
        $post = preg_replace('/[^\w.~-]/', '', (string) $post);
        $acc = preg_replace('/[^a-f0-9]/', '', (string) $acc);
        if ($post === '' || $acc === '') {
            continue;
        }
        $c = json_decode((string) @file_get_contents("$dir/$post.json"), true);
        if (is_array($c) && ($c['at'] ?? 0) >= time() - $ttl) {
            $out[$post] = $c['data'] + ['_at' => $c['at']];
        } else {
            $todo[$post] = [$acc, $c];
        }
    }
    $keys = repliz_keys();
    if (!$todo || !$keys) {
        return $out;
    }
    $kidOf = [];
    try {
        foreach (repliz_accounts(false, true) as $a) {
            $kidOf[$a['id']] = $a['kid'];
        }
    } catch (Throwable) {
    }
    $retry = [];
    $chunks = array_chunk($todo, 8, true);
    for ($ci = 0; $ci < count($chunks); $ci++) {
        $chunk = $chunks[$ci];
        $mh = curl_multi_init();
        $hs = [];
        foreach ($chunk as $post => [$acc]) {
            $k = $keys[$kidOf[$acc] ?? ''] ?? reset($keys);   // key akun Repliz pemilik akun media sosial ini
            $auth = 'Authorization: Basic ' . base64_encode($k['access'] . ':' . $k['secret']);
            $ch = http_init(REPLIZ_BASE . '/public/content/' . rawurlencode($post) . '/statistic?accountId=' . $acc);
            curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_CONNECTTIMEOUT => 8,
                CURLOPT_HTTPHEADER => [$auth, 'Accept: application/json']]);
            curl_multi_add_handle($mh, $ch);
            $hs[$post] = $ch;
        }
        do {
            $st = curl_multi_exec($mh, $running);
            if ($running) {
                curl_multi_select($mh, 1.0);
            }
        } while ($running && $st === CURLM_OK);
        foreach ($hs as $post => $ch) {
            $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $d = json_decode((string) curl_multi_getcontent($ch), true);
            curl_multi_remove_handle($mh, $ch);
            curl_close($ch);
            if ($code === 200 && is_array($d)) {
                repliz_write_json("$dir/$post.json", ['at' => time(), 'data' => $d]);
                $out[$post] = $d + ['_at' => time()];
                unset($retry[$post]);
            } elseif (in_array($code, [0, 429, 500, 502, 503, 504], true) && !isset($retry[$post])) {
                $retry[$post] = $chunk[$post];   // gagal sesaat: diulang sekali di akhir
                $out[$post] = null;
            } elseif (is_array($chunk[$post][1] ?? null)) {
                $out[$post] = $chunk[$post][1]['data'] + ['_at' => $chunk[$post][1]['at'], '_stale' => true];   // gagal: pakai angka terakhir
            } else {
                $out[$post] = null;
            }
        }
        curl_multi_close($mh);
        if ($ci === count($chunks) - 1 && $retry && !isset($retried)) {
            $retried = true;
            usleep(1500000);
            array_push($chunks, ...array_chunk($retry, 8, true));
        }
    }
    return $out;
}

/**
 * Thumbnail & link asli postingan per akun dari platform (Get Content, maks. 3 halaman), di-cache 1 jam per akun.
 * Dipakai Arsip: thumbnail di Repliz Storage dihapus setelah tayang (hemat kuota), dan room clip bisa sudah dibersihkan.
 * Hasil: [postId => ['t' => thumbnail, 'u' => url]].
 */
function repliz_account_media(string $acc): array
{
    $acc = preg_replace('/[^a-f0-9]/', '', $acc);
    $f = REPLIZ_DIR . "/media_$acc.json";
    $c = json_decode((string) @file_get_contents($f), true);
    if (is_array($c) && ($c['at'] ?? 0) >= time() - 3600) {
        return (array) $c['map'];
    }
    $map = [];
    $next = '';
    $prevKid = repliz_use(repliz_account_kid($acc) ?? $GLOBALS['REPLIZ_KID'] ?? null);
    for ($page = 0; $page < 3; $page++) {
        try {
            [$code, $d] = repliz_http('GET', '/public/content?accountId=' . $acc . ($next !== '' ? '&nextToken=' . rawurlencode($next) : ''), null, 20);
        } catch (Throwable $e) {
            repliz_use($prevKid);
            throw $e;
        }
        if ($code !== 200) {
            break;
        }
        foreach ((array) ($d['docs'] ?? []) as $it) {
            $id = (string) ($it['id'] ?? '');
            if ($id !== '') {
                $map[$id] = ['t' => (string) ($it['medias'][0]['thumbnail'] ?? ''), 'u' => (string) ($it['url'] ?? '')];
            }
        }
        $next = (string) ($d['nextToken'] ?? '');
        if ($next === '') {
            break;
        }
    }
    repliz_use($prevKid);
    if ($map || !is_array($c)) {
        repliz_write_json($f, ['at' => time(), 'map' => $map]);
    }
    return $map ?: (array) ($c['map'] ?? []);
}

/**
 * Akumulasi ALL-TIME satu akun media sosial: SEMUA video di akun itu (bukan hanya yang diunggah lewat Repliz), dibaca lewat
 * Get Content (semua halaman) + statistik tiap video, ditambah data akun (followers, jumlah video, total views YouTube).
 * Di-cache 6 jam per akun ($fresh = baca ulang). Hasil: ['followers', 'videos', 'posts', 'views', 'likes', 'comments', 'shares', 'saves', 'at'].
 */
function repliz_account_alltime(string $acc, bool $fresh = false): array
{
    $acc = preg_replace('/[^a-f0-9]/', '', $acc);
    $f = REPLIZ_DIR . "/alltime_$acc.json";
    $c = json_decode((string) @file_get_contents($f), true);
    if (!$fresh && is_array($c) && ($c['at'] ?? 0) >= time() - 6 * 3600) {
        return $c;
    }
    $prevKid = repliz_use(repliz_account_kid($acc) ?? $GLOBALS['REPLIZ_KID'] ?? null);
    try {
        // Data akun: followers / subscriber, jumlah video, total views channel (YouTube), total like (TikTok)
        [$code, $a] = repliz_http('GET', '/public/account/' . $acc . '/statistic', null, 30);
        $a = $code === 200 && is_array($a) ? $a : [];
        // Semua video di akun (maks. 60 halaman)
        $ids = [];
        $next = '';
        $partial = false;   // daftar video terputus di tengah (Repliz gagal) = data belum lengkap
        for ($page = 0; $page < 60; $page++) {
            try {
                [$code, $d] = repliz_http('GET', '/public/content?accountId=' . $acc . ($next !== '' ? '&nextToken=' . rawurlencode($next) : ''), null, 30);
            } catch (RuntimeException $e) {
                if (!$ids) {
                    throw $e;
                }
                $partial = true;
                break;
            }
            if ($code !== 200) {
                $partial = $page > 0;
                break;
            }
            foreach ((array) ($d['docs'] ?? []) as $it) {
                if (($id = (string) ($it['id'] ?? '')) !== '') {
                    $ids[$id] = true;
                }
            }
            $next = (string) ($d['nextToken'] ?? '');
            if ($next === '') {
                break;
            }
        }
    } finally {
        repliz_use($prevKid);
    }
    // Statistik tiap video (cache per video 6 jam; angka lama dipakai kalau Repliz gagal)
    $sum = ['views' => 0, 'likes' => 0, 'comments' => 0, 'shares' => 0, 'saves' => 0];
    $got = 0;
    $stats = repliz_post_stats(array_map(fn($id) => [$id, $acc], array_keys($ids)), $fresh ? 900 : 6 * 3600);
    foreach ($stats as $s) {
        if (!is_array($s)) {
            continue;
        }
        $got++;
        $y = (array) ($s['insight'] ?? []);
        $sum['views'] += (int) ($s['views'] ?? $y['views'] ?? 0);
        $sum['likes'] += max(0, (int) ($s['like'] ?? $s['likes'] ?? 0));
        $sum['comments'] += (int) ($s['comment'] ?? $s['comments'] ?? 0);
        $sum['shares'] += (int) ($s['share'] ?? $y['shares'] ?? 0);
        $sum['saves'] += (int) ($s['favourite'] ?? $s['saved'] ?? 0);
    }
    $out = $sum + [
        'followers' => (int) ($a['subscribersCount'] ?? $a['followersCount'] ?? 0),
        'videos' => max((int) ($a['videosCount'] ?? 0), count($ids)),
        'posts' => count($ids), 'counted' => $got, 'at' => time(),
    ];
    // Angka akun dari platform lebih lengkap (termasuk video lama / panjang yang tidak terbaca per video)
    $out['views'] = max($out['views'], (int) ($a['viewsCount'] ?? 0));
    $out['likes'] = max($out['likes'], (int) ($a['totalLikes'] ?? 0));
    // Hasil kurang lengkap (daftar terputus / banyak statistik gagal) tidak menimpa angka sebelumnya yang lebih lengkap
    if (is_array($c) && ($partial || $got < count($ids)) && ($c['views'] ?? 0) > $out['views']) {
        return $c + ['stale' => true];
    }
    if ($a || $ids) {
        repliz_write_json($f, $out);
    } elseif (is_array($c)) {
        return $c + ['stale' => true];
    }
    return $out;
}

/** Pesan error Repliz yang mudah dipahami. */
function repliz_error_text(int $code, $data): string
{
    $msg = is_array($data) ? (string) ($data['message'] ?? '') : '';
    return match (true) {
        $code === 401 => 'API key Repliz salah atau sudah dicabut. Periksa di Pengaturan → API key.',
        $code === 402 => 'Penyimpanan Repliz kosong / penuh. Beli add-on Storage di repliz.com (Rp 39.000 per 5 GB), lalu klik Coba lagi.',
        $code === 403 => 'Paket Repliz tidak mencakup fitur ini (jadwal posting butuh Premium / Gold).',
        default => 'Repliz: ' . ($msg ?: "error $code"),
    };
}

function repliz_write_json(string $path, array $data): void
{
    @mkdir(dirname($path), 0777, true);
    $tmp = $path . '.tmp' . getmypid();
    file_put_contents($tmp, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
    @chmod($tmp, 0666);
    rename($tmp, $path);
}

/* ---------------- Akun & pengaturan ---------------- */

/**
 * Akun media sosial yang terhubung di akun Repliz default ($all = semua akun Repliz; hanya platform video BisaClip), tiap akun diberi 'kid' & 'klabel'
 * (akun Repliz pemiliknya). Satu akun Repliz yang gagal dihubungi tidak menghilangkan akun dari akun Repliz lain.
 */
function repliz_accounts(bool $fresh = false, bool $all = false): array
{
    $out = [];
    $err = null;
    foreach (repliz_each(function ($kid, $k) use ($fresh, &$err) {
        try {
            return array_map(fn($a) => $a + ['kid' => $kid, 'klabel' => $k['label']], repliz_accounts_one($fresh));
        } catch (Throwable $e) {
            $err ??= $e;
            return [];
        }
    }, !$all) as $list) {
        array_push($out, ...$list);
    }
    if (!$out && $err) {
        throw $err;
    }
    return $out;
}

/** Akun media sosial di akun Repliz yang sedang dipakai, di-cache 2 menit. $fresh = ambil ulang. */
function repliz_accounts_one(bool $fresh = false): array
{
    $cache = repliz_kfile(REPLIZ_DIR . '/accounts.json');
    $c = json_decode((string) @file_get_contents($cache), true);
    // fresh: ambil ulang dari Repliz (akun baru langsung terbaca), tetap dibatasi sekali per 15 detik; biasa: cache 2 menit
    if (is_array($c) && ($c['at'] ?? 0) > time() - ($fresh ? 15 : 120)) {
        return $c['list'];
    }
    // Repliz membatasi 100 akun per halaman: baca semua halaman (akun Repliz bisa lebih dari 100)
    $q = 'limit=100&status=connected&' . implode('&', array_map(fn($t) => 'types[]=' . $t, REPLIZ_TYPES));
    $docs = [];
    for ($page = 1; $page <= 20; $page++) {
        try {
            [$code, $d] = repliz_http('GET', "/public/account?page=$page&" . $q, null, 12);
        } catch (Throwable $e) {
            if (is_array($c) && !empty($c['list'])) {
                return $c['list'];   // internet / DNS bermasalah: daftar akun terakhir
            }
            throw $e;
        }
        if ($code < 200 || $code >= 300) {
            throw new RuntimeException(repliz_error_text($code, $d));
        }
        $got = (array) ($d['docs'] ?? []);
        array_push($docs, ...$got);
        if (!$got || empty($d['hasNextPage'])) {
            break;
        }
    }
    $seen = [];
    $list = [];
    foreach ($docs as $a) {
        $id = (string) ($a['_id'] ?? '');
        if ($id === '' || isset($seen[$id])) {
            continue;
        }
        $seen[$id] = 1;
        $list[] = ['id' => $id, 'type' => (string) $a['type'], 'name' => (string) ($a['name'] ?? ''),
            'username' => (string) ($a['username'] ?? ''), 'picture' => (string) ($a['picture'] ?? '')];
    }
    repliz_write_json($cache, ['at' => time(), 'list' => $list]);
    return $list;
}

/** Pengaturan: akun tujuan bawaan (id), jadwalkan otomatis setelah render, privasi YouTube, label konten AI. */
function repliz_settings(?array $set = null): array
{
    $f = REPLIZ_DIR . '/settings.json';
    $cur = (json_decode((string) @file_get_contents($f), true) ?: []) + ['targets' => [], 'auto' => false, 'yt_privacy' => 'public', 'ai_label' => false];
    if ($set !== null) {
        $cur = [
            'targets' => array_values(array_unique(array_filter(array_map('strval', (array) ($set['targets'] ?? $cur['targets'])), fn($id) => preg_match('/^[a-f0-9]{24}$/', $id)))),
            'auto' => !empty($set['auto'] ?? $cur['auto']),
            'yt_privacy' => in_array($set['yt_privacy'] ?? $cur['yt_privacy'], ['public', 'unlisted', 'private'], true) ? ($set['yt_privacy'] ?? $cur['yt_privacy']) : 'public',
            'ai_label' => !empty($set['ai_label'] ?? $cur['ai_label']),
        ];
        repliz_write_json($f, $cur);
    }
    return $cur;
}

/* ---------------- Antrian ---------------- */

function repliz_tickets(): array
{
    $out = [];
    foreach (glob(REPLIZ_QUEUE . '/*.json') ?: [] as $f) {
        if (is_array($t = json_decode((string) @file_get_contents($f), true))) {
            $out[$t['id']] = $t;
        }
    }
    return $out;
}

function repliz_ticket_path(string $id): string
{
    return REPLIZ_QUEUE . '/' . preg_replace('/[^a-f0-9]/', '', $id) . '.json';
}

/** Teks posting: judul + caption + hashtag (YouTube: judul jadi judul video, deskripsi = caption + hashtag). */
function repliz_caption(array $item, string $lang = 'id'): array
{
    $src = $lang === 'en' && !empty($item['en']) ? (array) $item['en'] + $item : $item;
    $title = trim((string) ($src['title'] ?? ''));
    $caption = trim((string) ($src['caption'] ?? ''));
    $tags = trim(implode(' ', array_map(fn($h) => '#' . ltrim((string) $h, '#'), (array) ($src['hashtags'] ?? []))));
    if (!empty($item['own'])) {
        // Unggahan sendiri: caption dipakai apa adanya (judul hanya untuk YouTube)
        return ['title' => mb_substr($title, 0, 100), 'caption' => $caption, 'full' => $caption !== '' ? $caption : $title];
    }
    return ['title' => mb_substr($title, 0, 100), 'caption' => trim($caption . ($tags !== '' ? "\n\n" . $tags : '')),
        'full' => trim(($title !== '' ? $title . "\n\n" : '') . $caption . ($tags !== '' ? "\n\n" . $tags : ''))];
}

/**
 * Antrikan satu clip (job render) ke beberapa akun pada waktu $at (timestamp). $text = ['title', 'description'] (opsional:
 * bawaan dari repliz_caption). Satu tiket per akun; tiket yang sama (job + akun) yang belum tayang diganti.
 * Hasil: jumlah tiket dibuat.
 */
function repliz_enqueue(array $job, array $item, array $accounts, int $at, ?array $text = null, string $cover = ''): int
{
    if (($job['status'] ?? '') !== 'done' || empty($job['file']) || !is_file(DOWNLOAD_DIR . '/' . $job['file'])) {
        throw new RuntimeException('Clip belum selesai dirender atau file-nya sudah dihapus.');
    }
    $cap = repliz_caption($item);
    $n = 0;
    // Satu akun per platform dalam satu kali jadwal. Clip yang sudah dijadwalkan / tayang di akun lain boleh dijadwalkan lagi
    // ke akun lain di platform yang sama (permintaan tim 2026-12-24)
    foreach (repliz_one_per_platform($accounts) as $a) {
        $id = substr(sha1($job['id'] . '|' . $a['id'] . '|' . $at), 0, 16);
        // Jadwal lama clip ini ke akun yang sama yang belum dikirim: ganti dengan yang baru
        foreach (repliz_tickets() as $old) {
            if ($old['job'] === $job['id'] && $old['account']['id'] === $a['id'] && in_array($old['status'], ['queued', 'error'], true)) {
                @unlink(repliz_ticket_path($old['id']));
            }
        }
        $isYt = $a['type'] === 'youtube';
        repliz_write_json(repliz_ticket_path($id), [
            'id' => $id, 'job' => (string) $job['id'], 'project' => (string) ($job['project_id'] ?? ''), 'item' => (string) ($item['iid'] ?? ''),
            'account' => ['id' => $a['id'], 'type' => $a['type'], 'name' => $a['name'] ?: $a['username']],
            'kid' => (string) ($a['kid'] ?? repliz_account_kid($a['id']) ?? 'main'),   // akun Repliz yang mengirim jadwal ini
            'at' => $at,
            'title' => $isYt ? ($text['title'] ?? $cap['title']) : '',
            'description' => $isYt ? ($text['yt_description'] ?? $cap['caption']) : ($text['description'] ?? $cap['full']),
            'cover' => $cover,   // '' = frame detik 1,5; 'auto' = sampul pilihan platform; hash = gambar dari editor sampul
            'status' => 'queued', 'queued_at' => time(),
        ]);
        $n++;
    }
    repliz_spawn_sender();
    return $n;
}

/** Satu akun per platform (yang pertama di daftar), supaya satu clip tidak diposting ke banyak akun di platform yang sama. */
function repliz_one_per_platform(array $accounts): array
{
    $seen = [];
    return array_values(array_filter($accounts, function ($a) use (&$seen) {
        if (isset($seen[$a['type']])) {
            return false;
        }
        return $seen[$a['type']] = true;
    }));
}

/** Platform yang sudah dipakai satu clip (jadwal aktif / sudah tayang): platform => id akun. */
function repliz_clip_platforms(string $project, string $item): array
{
    $out = [];
    foreach (repliz_tickets() as $t) {
        if ($t['project'] === $project && $t['item'] === $item && $item !== '' && $t['status'] !== 'error') {
            $out[$t['account']['type']] ??= $t['account']['id'];
        }
    }
    return $out;
}

function repliz_spawn_sender(): void
{
    if (repliz_keys()) {
        spawn_php([APP_DIR . '/tools/repliz_send.php'], REPLIZ_DIR . '/send.log');
    }
}

/* ---------------- Unggah file & buat jadwal (dipakai tools/repliz_send.php) ---------------- */

/** Unggah satu file ke Repliz Storage (init → PUT ke URL presigned → complete). Hasil: [id file, URL publik]. */
function repliz_put_file(string $path, string $filename, string $mime, ?callable $onProgress = null): array
{
    $size = (int) filesize($path);
    [$code, $init] = repliz_http('POST', '/public/storage/file/init', ['filename' => $filename, 'size' => $size, 'mimetype' => $mime]);
    if (($code < 200 || $code >= 300) || empty($init['upload'])) {
        throw new RuntimeException(repliz_error_text($code, $init));
    }
    $fh = fopen($path, 'rb');
    $ch = http_init($init['upload']);
    curl_setopt_array($ch, [
        CURLOPT_PUT => true, CURLOPT_INFILE => $fh, CURLOPT_INFILESIZE => $size, CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => ['Content-Type: ' . $mime], CURLOPT_TIMEOUT => 3600, CURLOPT_CONNECTTIMEOUT => 20,
        CURLOPT_NOPROGRESS => false,
        CURLOPT_XFERINFOFUNCTION => function ($ch, $dlT, $dl, $ulT, $ul) use ($onProgress, $size) {
            static $last = 0;
            if ($onProgress && $size > 0 && microtime(true) - $last >= 1) {
                $last = microtime(true);
                $onProgress((int) floor($ul / $size * 100));
            }
            return 0;
        },
    ]);
    $res = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    fclose($fh);
    if ($res === false || $code < 200 || $code >= 300) {
        // Sesi unggah yang gagal dibuang supaya tidak memakan kuota penyimpanan
        try { repliz_http('DELETE', '/public/storage/file/' . rawurlencode($init['id']), null, 15); } catch (Throwable) {}
        throw new RuntimeException($res === false && function_exists('is_net_error') && is_net_error($err) ? NET_ERROR_MSG
            : 'Upload ke Repliz gagal' . ($err ? ": $err" : " (HTTP $code)"));
    }
    [$code, $d] = repliz_http('POST', '/public/storage/file/' . rawurlencode($init['id']) . '/complete');
    if ($code >= 300) {
        throw new RuntimeException(repliz_error_text($code, $d));
    }
    return [(string) $init['id'], (string) $init['url']];
}

/**
 * Unggah file clip ke Repliz Storage sekali per job (dipakai ulang untuk semua akun). Hasil: URL publik file.
 * $onProgress(persen) selama unggah.
 */
function repliz_upload_file(string $jobId, string $path, ?callable $onProgress = null): string
{
    $cacheF = repliz_kfile(REPLIZ_DIR . "/files/$jobId.json");   // file ada di penyimpanan akun Repliz yang sedang dipakai
    $c = json_decode((string) @file_get_contents($cacheF), true);
    if (!empty($c['url']) && ($c['size'] ?? 0) === filesize($path)) {
        return $c['url'];
    }
    $name = preg_replace('/[^\w.\- ]+/u', '', pathinfo($path, PATHINFO_FILENAME));
    $name = trim(mb_substr(preg_replace('/\s+/', '-', $name), 0, 80), '-') ?: 'clip';
    [$id, $url] = repliz_put_file($path, "$name.mp4", 'video/mp4', $onProgress);
    repliz_write_json($cacheF, ['id' => $id, 'url' => $url, 'size' => (int) filesize($path), 'at' => time()] + array_intersect_key((array) $c, ['thumb_id' => 1, 'thumb' => 1, 'covers' => 1]));
    return $url;
}

/**
 * Thumbnail clip (gambar sampul untuk pratinjau di Repliz, dan untuk WhatsApp / Telegram / Pinterest): frame detik ke-1,5
 * (hook & subtitle sudah tampil), 720 px, diunggah sekali per job. Hasil: URL, atau '' kalau gagal (jadwal tetap jalan).
 */
function repliz_upload_thumb(string $jobId, string $videoPath): string
{
    $cacheF = repliz_kfile(REPLIZ_DIR . "/files/$jobId.json");   // file ada di penyimpanan akun Repliz yang sedang dipakai
    $c = json_decode((string) @file_get_contents($cacheF), true) ?: [];
    if (!empty($c['thumb'])) {
        return $c['thumb'];
    }
    @mkdir(TMP_DIR, 0777, true);
    $jpg = TMP_DIR . "/rz-thumb-$jobId.jpg";
    sh_exec(sh_arg(FFMPEG) . ' -hide_banner -loglevel error -y -ss 1.5 -i ' . sh_arg($videoPath)
        . " -frames:v 1 -vf 'scale=720:-2' -q:v 3 " . sh_arg($jpg) . ' 2>&1', $o, $code);
    if ($code !== 0 || !is_file($jpg) || filesize($jpg) < 1000) {
        return '';
    }
    try {
        [$id, $url] = repliz_put_file($jpg, "thumb-$jobId.jpg", 'image/jpeg');
    } catch (Throwable) {
        return '';
    } finally {
        @unlink($jpg);
    }
    $c = json_decode((string) @file_get_contents($cacheF), true) ?: [];
    repliz_write_json($cacheF, ['thumb_id' => $id, 'thumb' => $url] + $c);
    return $url;
}

/**
 * Sampul pilihan user (dari editor sampul di dialog Jadwalkan): JPEG 9:16 disimpan lokal di storage/repliz/covers/<hash>.jpg,
 * diunggah ke Repliz sekali per job (cache di files/<job>.json → covers). Hasil: URL, atau '' kalau gagal.
 */
function repliz_upload_cover(string $jobId, string $hash): string
{
    $jpg = REPLIZ_DIR . "/covers/$hash.jpg";
    $cacheF = repliz_kfile(REPLIZ_DIR . "/files/$jobId.json");   // file ada di penyimpanan akun Repliz yang sedang dipakai
    $c = json_decode((string) @file_get_contents($cacheF), true) ?: [];
    if (!empty($c['covers'][$hash]['url'])) {
        return $c['covers'][$hash]['url'];
    }
    if (!preg_match('/^[a-f0-9]{16}$/', $hash) || !is_file($jpg)) {
        return '';
    }
    try {
        [$id, $url] = repliz_put_file($jpg, "cover-$jobId-$hash.jpg", 'image/jpeg');
    } catch (Throwable) {
        return '';
    }
    $c = json_decode((string) @file_get_contents($cacheF), true) ?: [];
    $c['covers'][$hash] = ['id' => $id, 'url' => $url];
    repliz_write_json($cacheF, $c);
    return $url;
}

/** Simpan sampul dari dialog (data URL JPEG). Hasil: hash file, atau '' kalau datanya tidak valid. */
function repliz_save_cover(string $dataUrl): string
{
    if (!preg_match('#^data:image/jpeg;base64,([A-Za-z0-9+/=]+)$#', $dataUrl, $m)) {
        return '';
    }
    $bin = base64_decode($m[1], true);
    if ($bin === false || strlen($bin) < 1000 || strlen($bin) > 8 * 1024 * 1024 || !@getimagesizefromstring($bin)) {
        return '';
    }
    $hash = substr(sha1($bin), 0, 16);
    @mkdir(REPLIZ_DIR . '/covers', 0777, true);
    @file_put_contents(REPLIZ_DIR . "/covers/$hash.jpg", $bin);
    return $hash;
}

/** Isi jadwal Repliz untuk satu tiket (sama untuk buat & ubah jadwal). */
function repliz_schedule_body(array $t, string $url, string $thumb = ''): array
{
    $s = repliz_settings();
    $type = $t['account']['type'];
    return [
        'title' => $type === 'youtube' ? mb_substr($t['title'] ?: 'Clip', 0, 100) : '',
        'description' => $t['description'],
        // Instagram & Facebook: Reel; TikTok & YouTube: video (YouTube vertikal ≤ 3 menit otomatis jadi Shorts)
        'type' => in_array($type, ['instagram', 'facebook'], true) ? 'reel' : 'video',
        // thumbnail = sampul video. customThumbnail true = TikTok / Instagram / Facebook / YouTube memakai gambar ini;
        // cover 'auto' = platform memilih sampulnya sendiri (thumbnail hanya pratinjau di Repliz)
        'medias' => [['type' => 'video', 'url' => $url, 'thumbnail' => $thumb, 'customThumbnail' => $thumb !== '' && ($t['cover'] ?? '') !== 'auto', 'alt' => '']],
        'additionalInfo' => array_filter([
            'isAiGenerated' => $s['ai_label'],
            'isShareToFeed' => $type === 'instagram' ? true : null,
            'privacy' => $type === 'youtube' ? $s['yt_privacy'] : null,
            'tags' => $type === 'youtube' ? array_slice(array_values(array_filter(array_map(fn($w) => ltrim($w, '#'),
                preg_split('/\s+/', (string) (preg_match_all('/#[\p{L}\p{N}_]+/u', $t['description'], $m) ? implode(' ', $m[0]) : ''))))), 0, 15) : null,
        ], fn($v) => $v !== null),
        'replies' => [],
        'topic' => '',
        'scheduleAt' => gmdate('Y-m-d\TH:i:s.000\Z', max(time() + 60, (int) $t['at'])),
    ];
}

/** Buat jadwal untuk satu tiket (file sudah di Repliz). Hasil: scheduleId. */
function repliz_create_schedule(array $t, string $url, string $thumb = ''): string
{
    [$code, $d] = repliz_http('POST', '/public/schedule', repliz_schedule_body($t, $url, $thumb) + ['accountId' => $t['account']['id']]);
    if (($code < 200 || $code >= 300) || empty($d['scheduleId'])) {
        throw new RuntimeException(repliz_error_text($code, $d));
    }
    return (string) $d['scheduleId'];
}

/** Ubah jadwal yang sudah ada (mis. menambahkan thumbnail). */
function repliz_update_schedule(array $t, string $url, string $thumb = ''): void
{
    [$code, $d] = repliz_http('PUT', '/public/schedule/' . rawurlencode($t['schedule_id']), repliz_schedule_body($t, $url, $thumb));
    if ($code < 200 || $code >= 300) {
        throw new RuntimeException(repliz_error_text($code, $d));
    }
}

/* ---------------- Status ---------------- */

/** Status jadwal per job render: job id => [ [akun, status, at, error, pct] ... ] untuk tampilan Studio & Rekap. */
function repliz_status_by_job(): array
{
    $out = [];
    $run = json_decode((string) @file_get_contents(REPLIZ_DIR . '/run.json'), true) ?: [];
    foreach (repliz_tickets() as $t) {
        $out[$t['job']][] = ['id' => $t['id'], 'account' => $t['account'], 'status' => $t['status'], 'at' => (int) $t['at'],
            'error' => $t['error'] ?? null, 'posted_at' => $t['posted_at'] ?? null, 'url' => $t['post_url'] ?? null,
            'pct' => ($run['job'] ?? '') === $t['job'] && !empty($run['running']) ? (int) ($run['pct'] ?? 0) : null];
    }
    return $out;
}

/* ---------------- Slot jam upload (sama dengan Kalender upload, assets/common.js UPLOAD_SLOTS "general") ---------------- */

/** Slot jam upload satu tanggal (WIB): [[jam 'HH:MM', nama slot]]. Hari libur = tanda manual / libur nasional / akhir pekan. */
function repliz_day_slots(string $date): array
{
    require_once APP_DIR . '/holidays.php';
    static $hol = null, $ovr = null;
    $hol ??= id_holidays();
    $ovr ??= day_overrides();
    $dow = (int) (new DateTime($date, new DateTimeZone(APP_TZ)))->format('w');
    $libur = ($ovr[$date] ?? '') === 'libur' ? true : (($ovr[$date] ?? '') === 'kerja' ? false : (isset($hol[$date]) || $dow === 0 || $dow === 6));
    if ($libur) {
        return [['09:00', 'Pagi santai'], ['19:30', 'Prime time']];
    }
    // Jumat siang banyak penonton pria sedang Jumatan: slot siang digeser ke 13.30
    return [['07:00', 'Pagi'], $dow === 5 ? ['13:30', 'Setelah Jumatan'] : ['12:00', 'Istirahat siang'], ['19:30', 'Prime time']];
}

/**
 * $n slot jam upload berikutnya yang masih kosong (belum dipakai jadwal BisaClip ke akun-akun $accountIds), mulai ≥ 15 menit lagi.
 * Hasil: [['at' => timestamp, 'label' => 'Prime time', 'date' => 'YYYY-MM-DD', 'time' => '19:30']].
 */
function repliz_next_slots(int $n, array $accountIds = [], ?int $after = null): array
{
    // Slot terisi = ada jadwal (laptop ini atau laptop lain lewat Repliz) ke salah satu akun yang dipilih
    $taken = [];
    foreach (repliz_taken() as $ts => $accs) {
        if (!$accountIds || array_intersect($accs, $accountIds)) {
            $taken[$ts] = true;
        }
    }
    $tz = new DateTimeZone(APP_TZ);
    $min = max(time() + 900, (int) $after);
    $out = [];
    $d = new DateTime('today', $tz);
    for ($i = 0; $i < 60 && count($out) < $n; $i++, $d->modify('+1 day')) {
        $date = $d->format('Y-m-d');
        foreach (repliz_day_slots($date) as [$time, $label]) {
            $ts = (new DateTime("$date $time:00", $tz))->getTimestamp();
            if ($ts >= $min && !isset($taken[$ts]) && count($out) < $n) {
                $out[] = ['at' => $ts, 'label' => $label, 'date' => $date, 'time' => $time];
            }
        }
    }
    return $out;
}

/**
 * Perbarui status jadwal dari Repliz (paling sering tiap 2 menit per tiket, maks. 20 tiket sekali jalan).
 * scheduled → process (sedang dipublikasikan) → posted (tayang) / error. Hasil: tiket yang baru tayang (untuk ditandai "Sudah upload").
 */
function repliz_sync(): array
{
    $keys = repliz_keys();
    if (!$keys) {
        return [];
    }
    $posted = [];
    $n = 0;
    $down = [];   // akun Repliz yang sedang tidak bisa dihubungi
    foreach (repliz_tickets() as $t) {
        $kid = repliz_ticket_kid($t);
        if (!in_array($t['status'], ['scheduled', 'process'], true) || empty($t['schedule_id']) || $n >= 20 || !isset($keys[$kid]) || isset($down[$kid])) {
            continue;
        }
        // Belum waktunya tayang: dicek tiap 10 menit saja (untuk tahu kalau jadwalnya dihapus / diubah di dasbor Repliz);
        // sudah waktunya / sedang tayang: tiap 2 menit
        $every = $t['status'] === 'scheduled' && $t['at'] > time() + 60 ? 600 : 120;
        if (($t['checked_at'] ?? 0) > time() - $every) {
            continue;
        }
        $n++;
        try {
            [$code, $d] = repliz_with($kid, fn() => repliz_http('GET', '/public/schedule/' . rawurlencode($t['schedule_id']), null, 15));
        } catch (Throwable) {
            $down[$kid] = true;   // internet putus: coba lagi nanti
            continue;
        }
        $t['checked_at'] = time();
        if ($code === 404) {
            $t = ['status' => 'error', 'error' => 'Jadwal dihapus di dasbor Repliz, tidak akan tayang. Klik Coba lagi untuk menjadwalkan ulang.'] + $t;
        } elseif ($code >= 200 && $code < 300) {
            $st = (string) ($d['status'] ?? '');
            if ($st === 'success') {
                $t = ['status' => 'posted', 'posted_at' => strtotime((string) ($d['updatedAt'] ?? '')) ?: time(), 'post_id' => (string) ($d['postId'] ?? '')] + $t;
                $posted[] = $t;
            } elseif ($st === 'error') {
                $t = ['status' => 'error', 'error' => 'Gagal tayang: ' . ((string) ($d['errorMessage'] ?? '') ?: 'ditolak platform')] + $t;
            } elseif ($st === 'process') {
                $t['status'] = 'process';
            }
        }
        repliz_write_json(repliz_ticket_path($t['id']), $t);
    }
    repliz_cleanup_files();
    return $posted;
}

/**
 * Hemat penyimpanan Repliz (add-on berbayar): file clip dihapus dari Repliz Storage setelah semua jadwalnya selesai
 * (tayang / gagal, tidak ada yang masih antri / terjadwal / sedang tayang). Postingan yang sudah tayang tidak terpengaruh.
 * Kalau clip dijadwalkan lagi nanti, file diunggah ulang otomatis.
 */
function repliz_cleanup_files(): void
{
    $byJob = [];
    foreach (repliz_tickets() as $t) {
        $byJob[$t['job'] . '@' . repliz_ticket_kid($t)][] = $t['status'];
    }
    $keys = repliz_keys();
    foreach (glob(REPLIZ_DIR . '/files/*.json') ?: [] as $f) {
        // files/<job>.json = akun Repliz utama, files/<job>@<kid>.json = akun Repliz lain
        [$jid, $kid] = array_pad(explode('@', basename($f, '.json'), 2), 2, 'main');
        $st = $byJob["$jid@$kid"] ?? [];
        if (!isset($keys[$kid]) || !in_array('posted', $st, true) || array_intersect($st, ['queued', 'scheduled', 'process'])) {
            continue;
        }
        $c = json_decode((string) @file_get_contents($f), true);
        $prevKid = repliz_use($kid);
        try {
            [$code] = !empty($c['id']) ? repliz_http('DELETE', '/public/storage/file/' . rawurlencode($c['id']), null, 15) : [204];
            if (!empty($c['thumb_id'])) {
                repliz_http('DELETE', '/public/storage/file/' . rawurlencode($c['thumb_id']), null, 15);   // thumbnail juga
            }
            foreach ((array) ($c['covers'] ?? []) as $h => $cv) {   // sampul pilihan user
                repliz_http('DELETE', '/public/storage/file/' . rawurlencode((string) $cv['id']), null, 15);
                @unlink(REPLIZ_DIR . '/covers/' . basename((string) $h) . '.jpg');
            }
        } catch (Throwable) {
            repliz_use($prevKid);
            return;   // internet putus: coba lagi nanti
        }
        repliz_use($prevKid);
        if ($code < 300 || $code === 404) {
            @unlink($f);
        }
    }
}

/** Batalkan satu jadwal (hapus di Repliz kalau sudah terkirim) & hapus tiketnya. */
function repliz_cancel(string $ticketId): void
{
    $t = repliz_tickets()[$ticketId] ?? null;
    if (!$t) {
        return;
    }
    if (in_array($t['status'], ['posted', 'process'], true)) {
        throw new RuntimeException('Sudah / sedang tayang, tidak bisa dibatalkan dari sini.');
    }
    if (!empty($t['schedule_id'])) {
        if (!isset(repliz_keys()[repliz_ticket_kid($t)])) {
            throw new RuntimeException('Akun Repliz jadwal ini sudah dihapus dari Pengaturan. Batalkan langsung di dasbor Repliz.');
        }
        [$code, $d] = repliz_with(repliz_ticket_kid($t), fn() => repliz_http('DELETE', '/public/schedule/' . rawurlencode($t['schedule_id'])));
        if ($code >= 300 && $code !== 404) {
            throw new RuntimeException(repliz_error_text($code, $d));
        }
    }
    @unlink(repliz_ticket_path($ticketId));
}

/**
 * Slot yang sudah terisi per akun: timestamp => [id akun]. Dari antrian laptop ini + jadwal yang menunggu / sedang tayang di
 * Repliz (dibuat dari laptop mana pun, di-cache 60 detik), supaya beberapa laptop tim tidak menjadwalkan dua clip di slot yang sama.
 */
function repliz_taken(bool $fresh = false): array
{
    $taken = [];
    foreach (repliz_tickets() as $t) {
        if (in_array($t['status'], ['queued', 'scheduled', 'process'], true)) {
            $taken[(int) $t['at']][] = $t['account']['id'];
        }
    }
    foreach (repliz_remote_pending($fresh) as [$ts, $acc]) {   // [ts, akun, id jadwal, status, teks] (lihat repliz_calendar_posts)
        // Jadwal yang dekat (±10 menit) dengan slot dianggap mengisi slot itu
        $taken[(int) (round($ts / 600) * 600)][] = $acc;
        $taken[(int) $ts][] = $acc;
    }
    return array_map(fn($l) => array_values(array_unique($l)), $taken);
}

/** Jadwal yang menunggu / sedang tayang di semua akun Repliz (di-cache 60 detik per akun). Baris: lihat repliz_schedule_list(). */
function repliz_remote_pending(bool $fresh = false): array
{
    $all = [];
    foreach (repliz_each(function () use ($fresh) {
        $cacheF = repliz_kfile(REPLIZ_DIR . '/remote_taken.json');
        $c = json_decode((string) @file_get_contents($cacheF), true);
        if (!$fresh && is_array($c) && ($c['at'] ?? 0) >= time() - 60) {
            return (array) $c['list'];
        }
        try {
            $remote = array_merge(repliz_schedule_list('pending', 20), repliz_schedule_list('process', 5));
            repliz_write_json($cacheF, ['at' => time(), 'list' => $remote]);
            return $remote;
        } catch (Throwable) {
            return (array) ($c['list'] ?? []);
        }
    }) as $list) {
        array_push($all, ...$list);
    }
    return $all;
}

/**
 * Semua jadwal di akun Repliz (yang sedang dipakai) dengan status $st (semua halaman, maks. $maxPages x 100) — termasuk yang dibuat anggota tim lain
 * dari laptop mereka atau dari dasbor Repliz. Baris: [ts, id akun, id jadwal, status, teks, thumbnail, media, url posting, nama akun, platform].
 */
function repliz_schedule_list(string $st, int $maxPages = 10): array
{
    $out = [];
    for ($page = 1; $page <= $maxPages; $page++) {
        [$code, $d] = repliz_http('GET', "/public/schedule?page=$page&limit=100&status=$st", null, 12);
        if ($code !== 200) {
            if ($page === 1) {
                throw new RuntimeException("Repliz HTTP $code");
            }
            break;
        }
        foreach ((array) ($d['docs'] ?? []) as $s) {
            if (($ts = strtotime((string) ($s['scheduleAt'] ?? ''))) && !empty($s['accountId'])) {
                $out[] = [$ts, (string) $s['accountId'], (string) ($s['_id'] ?? $s['id'] ?? ''), (string) ($s['status'] ?? $st),
                    mb_substr((string) (($s['title'] ?? '') ?: ($s['description'] ?? '')), 0, 400),
                    (string) ($s['medias'][0]['thumbnail'] ?? ''), (string) ($s['medias'][0]['url'] ?? ''),
                    (string) ($s['meta']['url'] ?? ''), (string) ($s['account']['name'] ?? $s['account']['username'] ?? ''), (string) ($s['account']['type'] ?? ''),
                    (string) ($s['postId'] ?? '')];   // [10] ID postingan di platform (untuk statistik)
            }
        }
        if (empty($d['hasNextPage'])) {
            break;
        }
    }
    return $out;
}

/** Jadwal Repliz yang sudah tayang / gagal (untuk Kalender & Arsip), di-cache 5 menit ($fresh = ambil ulang). */
function repliz_schedule_done(bool $fresh = false): array
{
    $all = [];
    foreach (repliz_each(function () use ($fresh) {
        $f = repliz_kfile(REPLIZ_DIR . '/remote_done.json');
        $c = json_decode((string) @file_get_contents($f), true);
        // Cache lama (sebelum ada postId) diabaikan
        if (!$fresh && is_array($c) && ($c['at'] ?? 0) >= time() - 300 && ($c['v'] ?? 0) >= 2) {
            return (array) $c['list'];
        }
        try {
            $list = array_merge(repliz_schedule_list('success', 20), repliz_schedule_list('error', 5));
            repliz_write_json($f, ['at' => time(), 'v' => 2, 'list' => $list]);
            return $list;
        } catch (Throwable) {
            return (array) ($c['list'] ?? []);
        }
    }) as $list) {
        array_push($all, ...$list);
    }
    return $all;
}

/** Kalender pilihan jadwal: $days hari mulai hari ini, tiap hari berisi slot jam upload (timestamp, jam, nama slot). */
function repliz_calendar(int $days = 14): array
{
    $tz = new DateTimeZone(APP_TZ);
    $d = new DateTime('today', $tz);
    $out = [];
    for ($i = 0; $i < $days; $i++, $d->modify('+1 day')) {
        $date = $d->format('Y-m-d');
        $dow = (int) $d->format('w');
        $slots = repliz_day_slots($date);
        $out[] = ['date' => $date, 'dow' => $dow, 'libur' => count($slots) === 2,
            'slots' => array_map(fn($s) => ['time' => $s[0], 'label' => $s[1], 'at' => (new DateTime("$date {$s[0]}:00", $tz))->getTimestamp()], $slots)];
    }
    return $out;
}

/**
 * Jadwal posting Repliz untuk Kalender upload (rentang tanggal lokal): tiket dari BisaClip + jadwal yang dibuat langsung di dasbor
 * Repliz (antri / sedang tayang). Hasil: [{id, at, date, time, status, platform, account, title, pid, iid, aid, start, end, source}].
 */
function repliz_calendar_posts(string $from, string $to, callable $readProject): array
{
    if (!repliz_keys()) {
        return [];
    }
    $tz = new DateTimeZone(APP_TZ);
    $day = fn(int $ts) => (new DateTime('@' . $ts))->setTimezone($tz);
    $out = [];
    $ours = [];
    $projects = [];
    $jobs = [];
    $view = repliz_view_keys();
    $onlyDefault = count($view) < count(repliz_keys());
    foreach (repliz_tickets() as $t) {
        $ours[(string) ($t['schedule_id'] ?? '')] = true;
        if (!isset($view[repliz_ticket_kid($t)])) {
            continue;   // jadwal lewat akun Repliz lain (bukan default)
        }
        $d = $day((int) $t['at']);
        if ($d->format('Y-m-d') < $from || $d->format('Y-m-d') > $to) {
            continue;
        }
        $p = $projects[$t['project']] ??= $readProject((string) $t['project']);
        $it = null;
        foreach ($p['items'] ?? [] as $x) {
            if (($x['iid'] ?? '') === $t['item']) { $it = $x; break; }
        }
        $out[] = ['id' => $t['id'], 'at' => (int) $t['at'], 'date' => $d->format('Y-m-d'), 'time' => $d->format('H:i'),
            'status' => $t['status'], 'error' => $t['error'] ?? null, 'url' => $t['post_url'] ?? null,
            'platform' => $t['account']['type'], 'account' => $t['account']['name'],
            'title' => (string) ($it['title'] ?? $t['title'] ?: strtok((string) $t['description'], "\n")),
            'pid' => (string) $t['project'], 'aid' => (string) ($p['analysis_id'] ?? ''),
            'start' => (float) ($it['start'] ?? 0), 'end' => (float) ($it['end'] ?? 0), 'source' => 'bisaclip',
            // Pratinjau di modal kalender: file clip (kalau masih ada) & caption yang diposting
            'job' => (string) $t['job'], 'file' => ($jobs[$t['job']] ??= (string) (read_job((string) $t['job'])['file'] ?? '')),
            'caption' => mb_substr((string) $t['description'], 0, 400)];
    }
    // Jadwal dari dasbor Repliz (bukan dari BisaClip)
    $accs = [];
    foreach (repliz_accounts() as $a) {
        $accs[$a['id']] = $a;
    }
    $seen = [];
    foreach (array_merge(repliz_remote_pending(), repliz_schedule_done()) as $r) {   // cache jadwal Repliz maks. sekali per menit
        [$ts, $acc, $sid, $st, $txt, $thumb, $media, $purl, $aname, $atype] = $r + [0, '', '', 'pending', '', '', '', '', '', ''];
        if (isset($seen[$sid])) {
            continue;
        }
        $seen[$sid] = true;
        if (!$sid || isset($ours[$sid]) || ($onlyDefault && !isset($accs[$acc]))) {
            continue;   // !isset($accs): akun milik akun Repliz lain (bukan default)
        }
        $d = $day((int) $ts);
        if ($d->format('Y-m-d') < $from || $d->format('Y-m-d') > $to) {
            continue;
        }
        $a = $accs[$acc] ?? null;
        $out[] = ['id' => 'r' . $sid, 'at' => (int) $ts, 'date' => $d->format('Y-m-d'), 'time' => $d->format('H:i'),
            'status' => ['process' => 'process', 'success' => 'posted', 'error' => 'error'][$st] ?? 'scheduled',
            'error' => $st === 'error' ? 'Gagal diposting oleh Repliz' : null, 'url' => preg_match('#^https://#', $purl) ? $purl : null,
            'platform' => (string) ($a['type'] ?? $atype), 'account' => (string) ($a['name'] ?? $a['username'] ?? ($aname ?: 'Akun Repliz')),
            'title' => strtok($txt, "\n") ?: 'Posting Repliz', 'pid' => '', 'aid' => '', 'start' => 0, 'end' => 0, 'source' => 'repliz',
            'job' => '', 'file' => '', 'caption' => trim((string) preg_replace('/^[^\n]*\n?/', '', $txt, 1)),
            'thumb' => preg_match('#^https://#', $thumb) ? $thumb : '', 'media' => preg_match('#^https://#', $media) ? $media : ''];
    }
    usort($out, fn($a, $b) => $a['at'] <=> $b['at']);
    return $out;
}
