<?php
// Cari bahan: temukan video YouTube yang cocok jadi bahan clip untuk satu "profil" akun (mis. clip motivasi gaya quote).
// Alur: AI + Google Search mencari channel / podcast sejenis & kata kunci → yt-dlp mengambil video terbaru tiap channel & hasil
// pencarian (tanpa unduh) → disaring (durasi, umur, sudah pernah tampil / disembunyikan / channel diblokir / sudah di-clip) → AI
// menilai & menulis alasan singkat. Data per profil di storage/bahan/. API: bahan_* di api.php, halaman: bahan.php.

const BH_LANGS = ['en', 'id', 'any'];
const BH_FORMATS = ['long', 'shorts', 'any'];   // video panjang / Shorts saja / keduanya
const BH_SHORT_MAX = 180;                  // Shorts: maks. 3 menit
const BH_DURS = [10, 20, 30, 40, 60];          // durasi minimal (menit)
const BH_AGES = [1, 2, 3, 7, 14, 30, 90, 180, 365, 0]; // umur maksimal (hari, 0 = semua)
const BH_SUBS = [0, 1000, 10000, 100000, 300000, 500000, 750000, 1000000];   // subscriber minimal channel sumber
const BH_VIEWS = [0, 1000, 10000, 50000, 100000, 500000, 1000000];   // views minimal per video (mode clipper)
const BH_EX_MAX = 20;
// Jenis konten Shorts: edit "[tokoh] core" / momen tunggal / Top 5 & kompilasi / semua
const BH_KINDS = ['any', 'core', 'moment', 'top'];
const BH_KIND_TXT = [
    'core' => 'video EDIT "[tokoh] core": montase cepat bergaya meme yang menyambung banyak potongan khas satu tokoh (biasanya diberi musik / efek), '
        . 'judulnya memakai pola "[tokoh] core", "[tokoh] core edit", atau "[tokoh] mentality". BUKAN video Top 5 / daftar bernomor, BUKAN satu momen tunggal',
    'moment' => 'MOMEN TUNGGAL: satu kejadian lucu / khas tokoh, 5–30 detik, tanpa daftar Top 5 dan bukan montase / kompilasi',
    'top' => 'video TOP 5 / KOMPILASI: beberapa momen tokoh disusun berurutan (mis. "Top 5 momen lucu X", "kompilasi X ngakak")',
];                      // contoh video maks. per profil
const BH_TAG_SKIP = ['shorts', 'short', 'viral', 'viralvideo', 'viralshorts', 'trending', 'trendingshorts', 'fyp', 'foryou', 'foryoupage', 'funny',
    'shortvideo', 'shortsvideo', 'masukberanda', 'core', 'meme', 'memes', 'lucu', 'ngakak', 'youtubeshorts', 'reels', 'tiktok', 'xyzbca', 'explore'];
const BH_SUBS_TTL = 30 * 86400;            // jumlah subscriber channel dibaca ulang tiap 30 hari
const BH_CH_PER_RUN = 6;                   // channel yang diambil video terbarunya per pencarian (bergiliran)
const BH_Q_PER_RUN = 3;                    // kata kunci per pencarian (bergiliran)

function bh_dir(): string
{
    $d = STORAGE_DIR . '/bahan';
    if (!is_dir($d)) {
        @mkdir($d, 0777, true);
        @chmod($d, 0777);
    }
    return $d;
}

function bh_read(string $file, array $def = []): array
{
    $p = bh_dir() . "/$file.json";
    $d = is_file($p) ? json_decode((string) file_get_contents($p), true) : null;
    return is_array($d) ? $d : $def;
}

function bh_write(string $file, array $data): void
{
    $p = bh_dir() . "/$file.json";
    $tmp = $p . '.' . getmypid() . '.tmp';
    file_put_contents($tmp, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    @chmod($tmp, 0666);
    rename($tmp, $p);
}

function bh_valid_id(string $id): bool
{
    return (bool) preg_match('/^[a-f0-9]{12}$/', $id);
}

function bh_profiles(): array
{
    return array_values(bh_read('profiles', ['list' => []])['list'] ?? []);
}

function bh_profile(string $id): ?array
{
    foreach (bh_profiles() as $p) {
        if ($p['id'] === $id) {
            return $p;
        }
    }
    return null;
}

/** Profil boleh mengambil bahan dari channel clipper / fan (bukan hanya channel asli)? */
function bh_clipper(?array $p): bool
{
    return ($p['source'] ?? 'asli') === 'clipper';
}

/** Link / ID video YouTube (watch, shorts, youtu.be) → daftar ID unik. */
function bh_parse_examples($in): array
{
    $txt = is_array($in) ? implode("\n", array_map('strval', $in)) : (string) $in;
    preg_match_all('~(?:youtube\.com/(?:watch\?(?:[^\s]*&)?v=|shorts/|live/|embed/)|youtu\.be/)([A-Za-z0-9_-]{11})|^\s*([A-Za-z0-9_-]{11})\s*$~m', $txt, $m, PREG_SET_ORDER);
    $ids = [];
    foreach ($m as $x) {
        $id = ($x[1] ?? '') !== '' ? $x[1] : ($x[2] ?? '');
        if ($id !== '' && !in_array($id, $ids, true)) {
            $ids[] = $id;
        }
    }
    return array_slice($ids, 0, BH_EX_MAX);
}

/**
 * Data contoh video profil (judul, channel, views, hashtag), dibaca sekali dari YouTube lalu diingat di $st['ex'].
 * Contohnya sendiri ditandai "sudah dilihat" supaya tidak muncul lagi sebagai bahan.
 */
function bh_examples(array $p, array &$st): array
{
    $st['ex'] ??= [];
    $cmds = [];
    foreach ($p['examples'] ?? [] as $id) {
        if (!isset($st['ex'][$id])) {
            $cmds[$id] = ytdlp_cmd() . ' --skip-download --no-warnings --socket-timeout 15 --print '
                . sh_arg('%(channel_id)s|%(view_count)s|%(duration)s|%(channel_follower_count)s|%(channel)s|%(title)s')
                . ' -- ' . sh_arg("https://www.youtube.com/watch?v=$id");
        }
    }
    foreach (array_chunk($cmds, 8, true) as $chunk) {
        foreach (bh_parallel($chunk, 40) as $id => $out) {
            $f = explode('|', trim((string) $out), 6);
            if (count($f) === 6 && preg_match('/^UC[\w-]{22}$/', $f[0])) {
                $st['ex'][$id] = ['cid' => $f[0], 'views' => (int) $f[1], 'dur' => (int) $f[2], 'subs' => ctype_digit($f[3]) ? (int) $f[3] : -1,
                    'channel' => mb_substr($f[4], 0, 80), 'title' => mb_substr($f[5], 0, 200)];
            }
        }
    }
    $out = [];
    foreach ($p['examples'] ?? [] as $id) {
        if (isset($st['ex'][$id])) {
            $out[$id] = $st['ex'][$id];
            $st['seen'][$id] = time();
        }
    }
    return $out;
}

/** Hashtag khas dari judul contoh (mis. #aloy, #drtirta), tanpa hashtag umum seperti #viral / #shorts. */
function bh_example_tags(array $ex): array
{
    $cnt = [];
    foreach ($ex as $e) {
        preg_match_all('/#([\p{L}\p{N}_]{3,30})/u', $e['title'], $m);
        foreach (array_unique(array_map('mb_strtolower', $m[1])) as $t) {
            if (!in_array($t, BH_TAG_SKIP, true)) {
                $cnt[$t] = ($cnt[$t] ?? 0) + 1;
            }
        }
    }
    arsort($cnt);
    return array_slice(array_keys($cnt), 0, 6);
}

/** Baris contoh untuk prompt AI. */
function bh_example_lines(array $ex, int $max = 14): string
{
    $l = [];
    foreach (array_slice($ex, 0, $max) as $e) {
        $l[] = "- {$e['title']} — {$e['channel']}" . ($e['views'] ? ' · ' . number_format($e['views']) . ' views' : '') . ($e['dur'] ? " · {$e['dur']} dtk" : '');
    }
    return implode("\n", $l);
}

/**
 * Pencarian Shorts langsung ke API pencarian YouTube (filter "Shorts"). yt-dlp tidak membaca rak Shorts di hasil pencarian,
 * jadi untuk profil Shorts hasil pencarian diambil dari sini. Mengembalikan [kunci => [entri mirip yt-dlp: id, title, view_count, timestamp, url]].
 */
function bh_shorts_search(array $queries, int $pages = 2): array
{
    $out = array_fill_keys(array_keys($queries), []);
    $cont = [];
    for ($pg = 0; $pg < $pages; $pg++) {
        $mh = curl_multi_init();
        $hs = [];
        foreach ($queries as $k => $q) {
            if ($pg > 0 && empty($cont[$k])) {
                continue;
            }
            $body = ['context' => ['client' => ['clientName' => 'WEB', 'clientVersion' => '2.20251201.00.00', 'hl' => 'en', 'gl' => 'ID']]]
                + ($pg === 0 ? ['query' => ltrim((string) $q, '#'), 'params' => 'EgIQCQ=='] : ['continuation' => $cont[$k]]);
            $h = http_init('https://www.youtube.com/youtubei/v1/search?prettyPrint=false');
            curl_setopt_array($h, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($body), CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 25,
                CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'User-Agent: Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36']]);
            curl_multi_add_handle($mh, $h);
            $hs[$k] = $h;
        }
        if (!$hs) {
            break;
        }
        do {
            curl_multi_exec($mh, $run);
            curl_multi_select($mh, 1);
        } while ($run > 0);
        foreach ($hs as $k => $h) {
            $d = json_decode((string) curl_multi_getcontent($h), true);
            curl_multi_remove_handle($mh, $h);
            curl_close($h);
            $cont[$k] = '';
            if (!is_array($d)) {
                continue;
            }
            $walk = function ($o) use (&$walk, &$out, &$cont, $k) {
                if (!is_array($o)) {
                    return;
                }
                if (isset($o['shortsLockupViewModel'])) {
                    $v = $o['shortsLockupViewModel'];
                    $id = $v['onTap']['innertubeCommand']['reelWatchEndpoint']['videoId'] ?? '';
                    $title = (string) ($v['overlayMetadata']['primaryText']['content'] ?? '');
                    $acc = (string) ($v['accessibilityText'] ?? '');
                    if (preg_match('/^[A-Za-z0-9_-]{11}$/', $id) && $title !== '') {
                        $views = 0;
                        $ts = 0;
                        if (preg_match('/,\s*([\d.,]+)\s*(thousand|million|billion|K|M|B)?\s*views?,\s*(\d+)\s+(second|minute|hour|day|week|month|year)s?\s+ago/iu', $acc, $m)) {
                            $mul = ['thousand' => 1e3, 'k' => 1e3, 'million' => 1e6, 'm' => 1e6, 'billion' => 1e9, 'b' => 1e9][mb_strtolower($m[2] ?? '')] ?? 1;
                            $views = (int) round((float) str_replace(',', '', $m[1]) * $mul);
                            $sec = ['second' => 1, 'minute' => 60, 'hour' => 3600, 'day' => 86400, 'week' => 604800, 'month' => 2592000, 'year' => 31536000][mb_strtolower($m[4])];
                            $ts = time() - (int) $m[3] * $sec;
                        }
                        $out[$k][$id] = ['id' => $id, 'title' => $title, 'view_count' => $views, 'timestamp' => $ts, 'url' => "https://www.youtube.com/shorts/$id"];
                    }
                    return;
                }
                if (isset($o['continuationItemRenderer']) && empty($cont[$k])) {
                    $cont[$k] = (string) ($o['continuationItemRenderer']['continuationEndpoint']['continuationCommand']['token'] ?? '');
                }
                foreach ($o as $x) {
                    $walk($x);
                }
            };
            $walk($d);
        }
        curl_multi_close($mh);
    }
    return array_map('array_values', $out);
}

/** Teks di thumbnail Shorts (OCR tesseract), huruf kecil. Untuk jenis "core": kata core / mentality sering hanya ada di layar. */
function bh_thumb_text(array $ids): array
{
    $tess = trim((string) @sh_out('command -v tesseract || ls /opt/homebrew/bin/tesseract 2>/dev/null'));
    if ($tess === '' || !$ids) {
        return [];
    }
    $dir = sys_get_temp_dir() . '/bh_ocr_' . bin2hex(random_bytes(4));
    @mkdir($dir);
    $mh = curl_multi_init();
    $hs = [];
    foreach ($ids as $id) {
        $h = http_init("https://i.ytimg.com/vi/$id/oardefault.jpg");
        curl_setopt_array($h, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15]);
        curl_multi_add_handle($mh, $h);
        $hs[$id] = $h;
    }
    do {
        curl_multi_exec($mh, $run);
        curl_multi_select($mh, 1);
    } while ($run > 0);
    $cmds = [];
    foreach ($hs as $id => $h) {
        $img = curl_multi_getcontent($h);
        if (curl_getinfo($h, CURLINFO_HTTP_CODE) === 200 && strlen((string) $img) > 2000) {
            file_put_contents("$dir/$id.jpg", $img);
            $cmds[$id] = sh_arg($tess) . ' ' . sh_arg("$dir/$id.jpg") . ' stdout --psm 11 -l eng 2>/dev/null';
        }
        curl_multi_remove_handle($mh, $h);
        curl_close($h);
    }
    curl_multi_close($mh);
    $txt = [];
    foreach (array_chunk($cmds, 8, true) as $chunk) {
        foreach (bh_parallel($chunk, 30) as $id => $o) {
            $txt[$id] = mb_strtolower(preg_replace('/\s+/u', ' ', (string) $o));
        }
    }
    array_map('unlink', glob("$dir/*") ?: []);
    @rmdir($dir);
    return $txt;
}

/** Judul video cocok dengan jenis konten profil? (penyaring pasti, sebelum dinilai AI) */
function bh_kind_ok(array $it, string $kind): bool
{
    $title = (string) ($it['title'] ?? '');
    // Shorts dari halaman hashtag "#Xcore" / "#Xmentality": hashtag-nya ada di deskripsi, judulnya sering tanpa kata "core"
    $coreTag = !empty($it['coretag']) || (bool) preg_match('/core\b|mentalit/iu', (string) ($it['ocr'] ?? ''));
    $isTop = (bool) preg_match('/\btop\s*\d+|\bkompilasi\b|\bcompilation\b|\bpart\s*\d+/iu', $title);
    return match ($kind) {
        'core' => !$isTop && ($coreTag || (bool) preg_match('/\bcore\b|#\w*core\b|mentality/iu', $title)),
        'moment' => !$isTop && !$coreTag && !preg_match('/\bcore\b|#\w*core\b|mentality/iu', $title),
        'top' => $isTop,
        default => true,
    };
}

/** Profil dari input user (dibersihkan). */
function bh_profile_clean(array $in, ?array $cur = null): array
{
    $cut = fn($s, $n) => mb_substr(trim(preg_replace('/\s+/u', ' ', (string) $s)), 0, $n);
    $kws = [];
    foreach ((array) ($in['keywords'] ?? []) as $r) {
        $r = $cut($r, 80);
        if ($r !== '' && !in_array(mb_strtolower($r), array_map('mb_strtolower', $kws), true)) {
            $kws[] = $r;
        }
    }
    $refs = [];
    foreach ((array) ($in['refs'] ?? []) as $r) {
        $r = $cut($r, 80);
        if ($r !== '' && !in_array(mb_strtolower($r), array_map('mb_strtolower', $refs), true)) {
            $refs[] = $r;
        }
    }
    $p = [
        'id' => $cur['id'] ?? bin2hex(random_bytes(6)),
        'name' => $cut($in['name'] ?? '', 60),
        'desc' => mb_substr(trim((string) ($in['desc'] ?? '')), 0, 600),
        'refs' => array_slice($refs, 0, 8),
        'lang' => in_array($in['lang'] ?? '', BH_LANGS, true) ? $in['lang'] : 'en',
        'min_dur' => in_array((int) ($in['min_dur'] ?? 0), BH_DURS, true) ? (int) $in['min_dur'] : 20,
        'max_age' => in_array((int) ($in['max_age'] ?? -1), BH_AGES, true) ? (int) $in['max_age'] : 365,
        'min_subs' => in_array((int) ($in['min_subs'] ?? -1), BH_SUBS, true) ? (int) $in['min_subs'] : 10000,
        'format' => in_array($in['format'] ?? '', BH_FORMATS, true) ? $in['format'] : 'long',
        'source' => in_array($in['source'] ?? '', ['asli', 'clipper'], true) ? $in['source'] : 'asli',
        'examples' => bh_parse_examples($in['examples'] ?? []),
        'keywords' => array_slice($kws, 0, 10),
        'kind' => in_array($in['kind'] ?? '', BH_KINDS, true) ? $in['kind'] : 'any',
        'min_views' => in_array((int) ($in['min_views'] ?? -1), BH_VIEWS, true) ? (int) $in['min_views'] : 10000,
        'created' => $cur['created'] ?? time(),
    ];
    if ($p['name'] === '') {
        throw new InvalidArgumentException('Isi nama profil dulu.');
    }
    if (mb_strlen($p['desc']) < 8 && !$p['refs'] && !$p['examples'] && !$p['keywords']) {
        throw new InvalidArgumentException('Tulis gaya kontennya, atau isi kata kunci / channel referensi / contoh video.');
    }
    return $p;
}

function bh_profile_save(array $in): array
{
    $list = bh_profiles();
    $cur = null;
    foreach ($list as $i => $x) {
        if ($x['id'] === ($in['id'] ?? '')) {
            $cur = $x;
            $idx = $i;
        }
    }
    $p = bh_profile_clean($in, $cur);
    if ($cur) {
        // Gaya / referensi / bahasa berubah: channel & kata kunci dicari ulang di pencarian berikutnya
        if ($cur['desc'] !== $p['desc'] || $cur['refs'] !== $p['refs'] || $cur['lang'] !== $p['lang'] || ($cur['format'] ?? 'long') !== $p['format'] || bh_clipper($cur) !== bh_clipper($p) || ($cur['examples'] ?? []) !== $p['examples'] || ($cur['keywords'] ?? []) !== $p['keywords'] || ($cur['kind'] ?? 'any') !== $p['kind']) {
            $st = bh_state($p['id']);
            $st['plan'] = null;
            bh_state_save($p['id'], $st);
        }
        $list[$idx] = $p;
    } else {
        $list[] = $p;
    }
    bh_write('profiles', ['list' => array_values($list)]);
    return $p;
}

function bh_profile_delete(string $id): void
{
    bh_write('profiles', ['list' => array_values(array_filter(bh_profiles(), fn($p) => $p['id'] !== $id))]);
    @unlink(bh_dir() . "/state-$id.json");
}

/** State per profil: hasil, video yang pernah tampil / disembunyikan, channel diblokir, rencana pencarian (channel + kata kunci). */
function bh_state(string $id): array
{
    $s = bh_read("state-$id");
    return $s + ['results' => [], 'seen' => [], 'hidden' => [], 'blocked' => [], 'plan' => null, 'cursor' => ['ch' => 0, 'q' => 0], 'last' => 0];
}

function bh_state_save(string $id, array $s): void
{
    bh_write("state-$id", $s);
}

/** ID video YouTube yang sudah pernah dibuat clip-nya (dari data analisa). */
function bh_clipped_ids(): array
{
    $ids = [];
    foreach (glob(STORAGE_DIR . '/analyses/*.json') ?: [] as $f) {
        // Cukup baca awal file: id video ada di bagian depan
        $head = (string) file_get_contents($f, false, null, 0, 600);
        if (preg_match('/"video":\{"id":"([A-Za-z0-9_-]{11})"/', $head, $m)) {
            $ids[$m[1]] = true;
        }
    }
    foreach (glob(STORAGE_DIR . '/jobs/*.json') ?: [] as $f) {
        $j = (string) file_get_contents($f, false, null, 0, 900);
        if (str_contains($j, '"kind":"analyze"') && preg_match('/watch\?v=([A-Za-z0-9_-]{11})/', $j, $m)) {
            $ids[$m[1]] = true;
        }
    }
    // Video yang dikirim ke "Lanjut clip" dari halaman Cari bahan
    return $ids + array_fill_keys(array_keys(bh_read('used')), true);
}

/** Jalankan beberapa perintah sekaligus, kembalikan stdout tiap perintah (key sama dengan $cmds). */
function bh_parallel(array $cmds, int $timeout = 40): array
{
    if (IS_WIN) {
        return bh_parallel_win($cmds, $timeout);
    }
    $procs = $pipes = $out = [];
    foreach ($cmds as $k => $cmd) {
        $p = proc_open('exec ' . $cmd . ' 2>/dev/null', [1 => ['pipe', 'w']], $pp);
        if (!is_resource($p)) {
            $out[$k] = '';
            continue;
        }
        stream_set_blocking($pp[1], false);
        $procs[$k] = $p;
        $pipes[$k] = $pp[1];
        $out[$k] = '';
    }
    $deadline = microtime(true) + $timeout;
    while ($pipes && microtime(true) < $deadline) {
        $read = array_values($pipes);
        $w = $e = null;
        if (@stream_select($read, $w, $e, 0, 300000) > 0) {
            foreach ($pipes as $k => $s) {
                if (in_array($s, $read, true)) {
                    $c = fread($s, 1 << 20);
                    if ($c !== false && $c !== '') {
                        $out[$k] .= $c;
                    }
                    if (feof($s)) {
                        fclose($s);
                        unset($pipes[$k]);
                        proc_close($procs[$k]);
                        unset($procs[$k]);
                    }
                }
            }
        }
    }
    foreach ($procs as $k => $p) {
        proc_kill($p, 9);
        @fclose($pipes[$k]);
        proc_close($p);
    }
    return $out;
}

/** bh_parallel() untuk Windows asli: pipe proses tidak bisa di-select, jadi output tiap perintah ditulis ke file. */
function bh_parallel_win(array $cmds, int $timeout): array
{
    @mkdir(TMP_DIR, 0777, true);
    $procs = $files = $out = [];
    foreach ($cmds as $k => $cmd) {
        $files[$k] = TMP_DIR . '/bhp-' . getmypid() . '-' . bin2hex(random_bytes(4)) . '.out';
        $p = sh_start('{ ' . $cmd . '; } > ' . sh_arg($files[$k]) . ' 2>/dev/null');
        if (is_resource($p)) {
            $procs[$k] = $p;
        }
        $out[$k] = '';
    }
    $deadline = microtime(true) + $timeout;
    while ($procs && microtime(true) < $deadline) {
        foreach ($procs as $k => $p) {
            if (!proc_get_status($p)['running']) {
                proc_close($p);
                unset($procs[$k]);
            }
        }
        usleep(200000);
    }
    foreach ($procs as $p) {
        proc_kill($p, 9);
        proc_close($p);
    }
    foreach ($files as $k => $f) {
        $out[$k] = (string) @file_get_contents($f);
        @unlink($f);
    }
    return $out;
}

/** Jawaban teks Gemini yang benar-benar memakai Google Search. */
function bh_grounded(string $prompt): string
{
    require_once __DIR__ . '/gemini.php';
    $payload = json_encode(['contents' => [['role' => 'user', 'parts' => [['text' => $prompt]]]], 'tools' => [['google_search' => new stdClass()]],
        'generationConfig' => ['temperature' => 0.6]], JSON_UNESCAPED_UNICODE);
    $blocked = gemini_quota_blocked();
    foreach (array_slice(GEMINI_MODELS, 0, 6) as $model) {
        if (isset($blocked[$model])) {
            continue;
        }
        try {
            [$code, $body] = gemini_http('POST', GEMINI_BASE . "/v1beta/models/$model:generateContent", ['Content-Type: application/json'], $payload, '', 90);
        } catch (Throwable $e) {
            continue;
        }
        $d = json_decode($body, true);
        $text = '';
        foreach ($d['candidates'][0]['content']['parts'] ?? [] as $p) {
            $text .= empty($p['thought']) ? ($p['text'] ?? '') : '';
        }
        if ($code === 200 && trim($text) !== '') {
            return trim($text);
        }
    }
    throw new RuntimeException('AI sedang sibuk, coba lagi sebentar.');
}

function bh_lang_name(string $l): string
{
    return ['en' => 'Inggris', 'id' => 'Indonesia', 'any' => 'bahasa apa saja'][$l] ?? 'Inggris';
}

/**
 * Rencana pencarian: channel / podcast YouTube sejenis + kata kunci, dicari AI lewat Google.
 * $more = true: minta channel tambahan di luar yang sudah ada.
 */
function bh_plan(array $p, array $st, bool $more = false): array
{
    require_once __DIR__ . '/gemini.php';
    $known = array_map(fn($c) => $c['name'], $st['plan']['channels'] ?? []);
    $blocked = array_values($st['blocked']);
    $fmt = $p['format'] ?? 'long';
    $ex = array_intersect_key($st['ex'] ?? [], array_flip($p['examples'] ?? []));
    $prompt = "Kamu membantu kreator akun clip (TikTok / Reels / Shorts) mencari BAHAN video YouTube "
        . ['long' => 'long-form untuk dipotong jadi clip', 'shorts' => 'format SHORTS (video pendek vertikal) untuk diolah / di-remix jadi konten, mis. kompilasi meme "[tokoh] core"', 'any' => 'long-form maupun Shorts untuk diolah jadi konten'][$fmt] . ".\n"
        . 'Gaya akun: ' . ($p['desc'] ?: '-') . "\n"
        . ($p['refs'] ? 'Channel yang biasa dipakai sebagai bahan: ' . implode(', ', $p['refs']) . "\n" : '')
        . (!empty($p['keywords']) ? 'KATA KUNCI dari user (ini maksud user yang paling tepat, WAJIB diikuti): ' . implode(' | ', $p['keywords']) . "\n"
            . "Pahami kata kunci itu sebagai FORMAT konten + TOKOH / TOPIK. Contoh: \"kompilasi core moment A B\" (A dan B nama tokoh) = konten pendek tentang momen khas TIAP tokoh (A dan B), yang biasanya dibuat akun clipper, bukan video resmi tokohnya; "
            . "bentuk videonya mengikuti JENIS KONTEN di bawah kalau ditentukan. Nama tokoh bisa ditulis tanpa spasi (mis. \"radityadika\" = Raditya Dika).\n" : '')
        . ($ex ? "CONTOH VIDEO yang persis dicari user (cari video LAIN yang format & isinya seperti ini, jangan menafsirkan sendiri):\n" . bh_example_lines($ex) . "\n" : '')
        . 'Bahasa video bahan: ' . bh_lang_name($p['lang']) . "\n"
        . "WAJIB cari di Google / YouTube dulu. Sebutkan 14 channel YouTube yang MASIH AKTIF upload dan isinya cocok jadi bahan clip dengan gaya itu "
        . ($fmt === 'shorts' ? '(channel yang rutin upload Shorts dengan isi sesuai gaya akun, mis. channel resmi tokoh / acara yang potongan momennya lucu & khas). Jangan sebut channel yang sama dengan referensi'
            : '(mis. podcast / wawancara / ceramah / talk panjang yang banyak kalimat kuat). Jangan sebut channel yang sama dengan referensi')
        . ($known && $more ? ', dan jangan sebut channel ini: ' . implode(', ', $known) : '')
        . ($blocked ? '. Jangan sebut channel ini juga: ' . implode(', ', $blocked) : '') . ".\n"
        . ($p['min_subs'] ?? 10000 ? 'Channel harus sudah punya audiens: minimal sekitar ' . number_format($p['min_subs'] ?? 10000, 0, ',', '.') . " subscriber. Jangan sebut channel kecil / baru.\n" : '')
        . (bh_clipper($p)
            ? "Boleh channel CLIPPER / fan page yang rutin upload potongan momen dengan gaya itu (mis. channel yang khusus memotong momen lucu tokoh tertentu), "
                . "selain channel resmi. Utamakan clipper yang aktif dan sudah besar. JANGAN sebut channel AI voice-over, slideshow, atau spam.\n"
                . "Kalau gaya akun menyebut TOKOH tertentu (mis. \"dr. Tirta core\"), sebutkan channel resmi tokoh itu DAN clipper yang paling sering memotong momen tokoh itu; "
                . "semua kata kunci juga harus memuat nama tokoh itu.\n"
            : "HANYA channel RESMI milik acara / podcast / tokohnya sendiri (atau channel clip resmi acara itu). "
                . "JANGAN sebut channel reupload / kompilasi / motivasi yang memotong video orang lain (mis. channel yang isinya potongan Andrew Huberman, Jordan Peterson, dll. tapi bukan milik mereka).\n"
                . "Kalau gaya akun menyebut TOKOH tertentu (mis. \"dr. Tirta core\"), WAJIB sertakan channel resmi tokoh itu sendiri di urutan pertama, "
                . "lalu channel acara / podcast tempat tokoh itu sering tampil; semua kata kunci juga harus memuat nama tokoh itu.\n")
        . "Untuk tiap channel: nama channel persis seperti di YouTube, handle @ kalau tahu, dan alasan singkat kenapa cocok.\n"
        . (($k = $p['kind'] ?? 'any') !== 'any' ? 'JENIS KONTEN yang dicari (WAJIB, jangan ditafsirkan lain): ' . BH_KIND_TXT[$k] . ".\n"
            . ($k === 'core' ? "Kata kunci WAJIB berpola \"[nama tokoh] core\", \"[nama tokoh] core edit\", atau \"[nama tokoh] mentality\"; JANGAN pakai kata top 5 / kompilasi / momen lucu.\n" : '') : '')
        . (!empty($p['keywords']) ? "Kata kunci pencarian WAJIB memuat format + nama tokoh / topik dari kata kunci user, dengan variasi judul yang biasa dipakai pembuat konten sejenis. Kalau ada beberapa tokoh / topik, buat kata kunci untuk SETIAP tokoh dan urutkan BERGANTIAN antar tokoh. "
            . "Channel yang disebut: akun yang rutin membuat konten seperti itu.\n" : '')
        . ($ex ? "Karena ada contoh video: channel yang disebut harus channel yang membuat video SEPERTI CONTOH (mis. clipper / akun kompilasi yang sejenis), "
            . "dan kata kunci WAJIB meniru pola judul contoh (frasa khas + nama tokoh / topik yang sama, mis. kalau contohnya \"Top 5 Ngakak X Core\" maka \"X core\", \"top 5 ngakak X\", \"momen lucu X\"), bukan topik umum.\n" : '')
        . 'Lalu beri 12 kata kunci pencarian YouTube (dalam bahasa video bahan) untuk menemukan episode / video bahan yang cocok, '
        . 'misalnya tema yang sering jadi clip viral di gaya ini. Kata kunci PENDEK: 2–4 kata, seperti yang diketik orang di kolom cari YouTube.'
        . "\nSebutkan juga nama TOKOH yang dimaksud user (kalau ada), ditulis seperti orang biasa mengetiknya di YouTube (mis. \"dr tirta\", \"aloy\", \"raditya dika\")."
        . ($fmt !== 'long' ? "\nTerakhir, beri sampai 6 hashtag YouTube yang KHAS dipakai konten sejenis (mis. nama tokoh digabung tanpa spasi, nama acara / event), tanpa tanda #, bukan hashtag umum seperti viral / shorts / fyp / lucu." : '');
    $report = bh_grounded($prompt);
    $r = gemini_quick("Laporan:\n$report\n\nUbah laporan di atas jadi data, tanpa menambah informasi. why: Bahasa Indonesia, maks. 90 karakter.",
        ['type' => 'OBJECT', 'properties' => [
            'channels' => ['type' => 'ARRAY', 'items' => ['type' => 'OBJECT', 'properties' => [
                'name' => ['type' => 'STRING'], 'handle' => ['type' => 'STRING'], 'why' => ['type' => 'STRING']], 'required' => ['name', 'handle', 'why']]],
            'queries' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING']],
            'hashtags' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING']],
            'figures' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING']],
        ], 'required' => ['channels', 'queries']], 0.2);
    if (!$r || empty($r['channels'])) {
        throw new RuntimeException('AI tidak berhasil menemukan channel. Coba lagi sebentar.');
    }
    $cut = fn($s, $n) => mb_substr(trim((string) $s), 0, $n);
    $chs = $more ? ($st['plan']['channels'] ?? []) : [];
    $have = array_map(fn($c) => mb_strtolower($c['name']), $chs);
    // Channel referensi user selalu ikut dipantau (episode barunya juga bahan)
    foreach ($more ? [] : $p['refs'] as $ref) {
        $chs[] = ['name' => $ref, 'handle' => str_starts_with($ref, '@') ? $ref : '', 'why' => 'Channel referensi', 'ref' => true];
        $have[] = mb_strtolower($ref);
    }
    foreach ((array) $r['channels'] as $c) {
        $n = $cut($c['name'] ?? '', 80);
        if ($n === '' || in_array(mb_strtolower($n), $have, true) || in_array(mb_strtolower($n), array_map('mb_strtolower', $blocked), true)) {
            continue;
        }
        $h = $cut($c['handle'] ?? '', 60);
        $chs[] = ['name' => $n, 'handle' => preg_match('/^@[\w.\-]{2,}$/u', $h = rtrim($h, '.')) ? $h : '', 'why' => $cut($c['why'] ?? '', 120)];
        $have[] = mb_strtolower($n);
    }
    // Channel pembuat contoh video juga dipantau (mereka rutin membuat konten sejenis)
    foreach ($more ? [] : $ex as $e) {
        if (!in_array(mb_strtolower($e['channel']), $have, true)) {
            $chs[] = ['name' => $e['channel'], 'handle' => '', 'cid' => $e['cid'], 'why' => 'Pembuat contoh video', 'ref' => true];
            $have[] = mb_strtolower($e['channel']);
        }
    }
    $qs = array_values(array_unique(array_filter(array_map(fn($q) => $cut($q, 80), (array) $r['queries']))));
    // Kata kunci user yang pendek dipakai apa adanya juga (yang panjang / campur beberapa tokoh hanya lewat versi AI)
    $own = array_values(array_filter($p['keywords'] ?? [], fn($k) => count(preg_split('/\s+/u', trim($k))) <= 4));
    if ($own) {
        $qs = array_values(array_unique([...$own, ...$qs]));
    }
    // Hashtag khas dari contoh (mis. #aloy) diselipkan di depan: halaman hashtag-nya berisi Shorts sejenis
    // Jenis "core": kata kunci pasti per tokoh ("X core", "X core edit", "X mentality", "#Xcore") di depan
    if (($p['kind'] ?? 'any') === 'core') {
        $core = [];
        $figs = (array) ($r['figures'] ?? []);
        if (!$figs) {   // AI tidak menyebut tokoh: pakai kata kunci user yang pendek (tanpa kata format)
            foreach ($p['keywords'] ?? [] as $kw) {
                $kw = trim(preg_replace('/\b(core|moment|momen|kompilasi|compilation|lucu|ngakak|edit|mentality|top\s*\d*)\b/iu', ' ', $kw));
                if ($kw !== '' && count(preg_split('/\s+/u', $kw)) <= 3) {
                    $figs[] = $kw;
                }
            }
        }
        foreach (array_slice($figs, 0, 6) as $f) {
            $f = mb_strtolower(trim(preg_replace('/\s+/u', ' ', (string) $f)));
            if ($f !== '' && mb_strlen($f) <= 40) {
                $core[] = ["$f core", '#' . preg_replace('/[^\p{L}\p{N}]+/u', '', $f) . 'core', "$f core edit", "$f mentality"];
            }
        }
        $mixC = [];
        for ($i = 0; $i < 4; $i++) {
            foreach ($core as $c) {
                $mixC[] = $c[$i];
            }
        }
        $qs = array_values(array_unique([...$mixC, ...array_filter($qs, fn($q) => preg_match('/core|mentality/iu', $q))]));
    }
    $aiTags = [];
    foreach ((array) ($r['hashtags'] ?? []) as $t) {
        $t = mb_strtolower(preg_replace('/[^\p{L}\p{N}_]+/u', '', (string) $t));
        if (mb_strlen($t) >= 3 && mb_strlen($t) <= 30 && !in_array($t, BH_TAG_SKIP, true)) {
            $aiTags[] = $t;
        }
    }
    $tags = ($p['kind'] ?? 'any') === 'core' ? [] : array_map(fn($t) => "#$t", array_slice(array_values(array_unique([...bh_example_tags($ex), ...$aiTags])), 0, 8));
    $mix = [];
    for ($i = 0; $i < max(count($qs), count($tags)); $i++) {
        array_push($mix, ...array_filter([$tags[$i] ?? null, $qs[$i] ?? null]));
    }
    $qs = array_values(array_unique($mix));
    return ['channels' => array_slice($chs, 0, 40), 'queries' => array_slice($qs ?: ($st['plan']['queries'] ?? []), 0, 20), 'at' => time()];
}

/**
 * URL pencarian YouTube dengan filter bawaan YouTube: tanggal upload (minggu / bulan / tahun ini) & durasi panjang (> 20 menit),
 * supaya hasil pencarian kata kunci sudah sesuai umur & durasi profil sebelum disaring lagi di sini.
 */
function bh_search_url(string $q, int $maxAge, int $minDur): string
{
    $f = '';
    if ($maxAge) {
        $f .= "\x08" . chr($maxAge <= 1 ? 2 : ($maxAge <= 7 ? 3 : ($maxAge <= 31 ? 4 : 5))); // 2 = hari ini, 3 = minggu ini, 4 = bulan ini, 5 = tahun ini
    }
    $f .= "\x10\x01"; // hanya video
    if ($minDur >= 20) {
        $f .= "\x18\x02"; // durasi > 20 menit
    }
    $sp = base64_encode("\x12" . chr(strlen($f)) . $f);
    return 'https://www.youtube.com/results?search_query=' . rawurlencode($q) . '&sp=' . rawurlencode($sp);
}

/** Ubah entri flat yt-dlp jadi item kandidat. */
function bh_item(array $e, string $src, string $via, array $ch = []): ?array
{
    $id = (string) ($e['id'] ?? '');
    if (!preg_match('/^[A-Za-z0-9_-]{11}$/', $id) || ($e['live_status'] ?? '') === 'is_upcoming' || ($e['live_status'] ?? '') === 'is_live') {
        return null;
    }
    return [
        'id' => $id, 'url' => "https://www.youtube.com/watch?v=$id", 'title' => mb_substr(trim((string) ($e['title'] ?? '')), 0, 200),
        'channel' => mb_substr((string) ($e['channel'] ?? $e['uploader'] ?? $ch['name'] ?? ''), 0, 80),
        'channel_id' => (string) ($e['channel_id'] ?? $ch['cid'] ?? ''),
        'duration' => (int) ($e['duration'] ?? 0), 'views' => (int) ($e['view_count'] ?? 0), 'ts' => ($t = (int) ($e['timestamp'] ?? 0)) > 1e9 ? $t : 0,
        'thumb' => "https://i.ytimg.com/vi/$id/mqdefault.jpg", 'src' => $src, 'via' => $via,
        'verified' => !empty($e['channel_is_verified']) || !empty($ch['verified']),
        'short' => str_contains((string) ($e['url'] ?? ''), '/shorts/') || (!empty($e['duration']) && (int) $e['duration'] <= 60),
    ];
}

/** Lengkapi tanggal upload yang belum diketahui (dibaca per video dari YouTube, paralel). */
function bh_fill_dates(array &$items): void
{
    $cmds = [];
    foreach ($items as $k => $it) {
        if (empty($it['ts'])) {
            $cmds[$k] = ytdlp_cmd() . ' --skip-download --no-warnings --socket-timeout 15 --print "%(timestamp)s %(upload_date)s" -- ' . sh_arg($it['url']);
        }
    }
    foreach (array_chunk($cmds, 8, true) as $chunk) {
        foreach (bh_parallel($chunk, 40) as $k => $out) {
            // Video premiere / live kadang tanpa jam upload, hanya tanggal (YYYYMMDD): pakai tanggalnya
            [$t, $d] = array_pad(preg_split('/\s+/', trim((string) $out)), 2, '');
            $ts = ctype_digit($t) ? (int) $t : (preg_match('/^\d{8}$/', $d) ? (int) strtotime($d . ' 12:00') : 0);
            if ($ts > 1e9) {
                $items[$k]['ts'] = $ts;
            }
        }
    }
}

/** Cocok dengan format profil? $loose = durasi belum diketahui (dilengkapi nanti) dianggap lolos dulu. */
function bh_format_ok(array $it, string $fmt, int $minDur, bool $loose = false): bool
{
    $d = (int) $it['duration'];
    if ($loose && !$d) {
        return true;
    }
    $short = !empty($it['short']) || ($d && $d <= 60);
    if ($fmt === 'shorts') {
        return $short || ($d && $d <= BH_SHORT_MAX);
    }
    if ($fmt === 'long') {
        return !$short && $d >= $minDur;
    }
    return $short || $d >= $minDur;
}

/** Lengkapi data video yang belum lengkap (durasi, views, tanggal, channel, subscriber) per video, paralel 8 sekaligus, maks. 48. */
function bh_fill_meta(array &$items, array &$st): void
{
    $cmds = [];
    foreach ($items as $k => $it) {
        if ((empty($it['duration']) || $it['channel_id'] === '' || trim((string) $it['title']) === '') && count($cmds) < 48) {
            $cmds[$k] = ytdlp_cmd() . ' --skip-download --no-warnings --socket-timeout 15 --print '
                . sh_arg('%(duration)s|%(view_count)s|%(timestamp)s|%(upload_date)s|%(channel_id)s|%(channel_is_verified)s|%(channel_follower_count)s|%(channel)s|%(title)s')
                . ' -- ' . sh_arg($it['url']);
        }
    }
    foreach (array_chunk($cmds, 8, true) as $chunk) {
        foreach (bh_parallel($chunk, 40) as $k => $out) {
            $f = explode('|', trim((string) $out), 9);
            if (count($f) < 8 || !preg_match('/^UC[\w-]{22}$/', $f[4])) {
                continue;
            }
            $it = &$items[$k];
            $it['duration'] = ctype_digit($f[0]) ? (int) $f[0] : $it['duration'];
            $it['views'] = ctype_digit($f[1]) ? (int) $f[1] : $it['views'];
            $ts = ctype_digit($f[2]) ? (int) $f[2] : (preg_match('/^\d{8}$/', $f[3]) ? (int) strtotime($f[3] . ' 12:00') : 0);
            $it['ts'] = $ts > 1e9 ? $ts : $it['ts'];
            $it['channel_id'] = $f[4];
            $it['verified'] = $f[5] === 'True';
            $it['channel'] = mb_substr($f[7], 0, 80);
            if (trim((string) $it['title']) === '' && ($f[8] ?? '') !== '' && $f[8] !== 'NA') {
                $it['title'] = mb_substr(trim($f[8]), 0, 200);
            }
            if (ctype_digit($f[6])) {
                $st['subs'][$f[4]] = [(int) $f[6], time()];
            }
            unset($it);
        }
    }
}

/** Cocokkan nama channel dari AI dengan channel sungguhan di YouTube → channel_id (disimpan di rencana). */
function bh_resolve_channels(array &$chs): void
{
    $cmds = [];
    foreach ($chs as $i => $c) {
        if (empty($c['cid']) && empty($c['bad'])) {
            $cmds[$i] = ytdlp_cmd() . ' --flat-playlist -J --no-warnings --socket-timeout 15 -- ' . sh_arg('ytsearch6:' . ($c['handle'] ?: $c['name']));
        }
    }
    if (!$cmds) {
        return;
    }
    $norm = fn($s) => preg_replace('/[^a-z0-9]/', '', mb_strtolower((string) $s));
    foreach (bh_parallel($cmds, 40) as $i => $raw) {
        $d = json_decode($raw, true);
        $want = $norm($chs[$i]['name']);
        $wantH = $norm($chs[$i]['handle']);
        $best = null;
        foreach ($d['entries'] ?? [] as $e) {
            $n = $norm($e['channel'] ?? '');
            $h = $norm($e['uploader_id'] ?? '');
            if (empty($e['channel_id']) || $n === '') {
                continue;
            }
            if (($wantH !== '' && $h === $wantH) || $n === $want || ($want !== '' && strlen($want) >= 5 && (str_contains($n, $want) || str_contains($want, $n)))) {
                $best = $e;
                break;
            }
        }
        if ($best) {
            $chs[$i]['cid'] = $best['channel_id'];
            $chs[$i]['name'] = mb_substr((string) $best['channel'], 0, 80);
            $chs[$i]['handle'] = (string) ($best['uploader_id'] ?? $chs[$i]['handle']);
            $chs[$i]['verified'] = !empty($best['channel_is_verified']);
        } else {
            $chs[$i]['bad'] = true; // tidak ketemu di YouTube: tidak dipakai
        }
    }
}

/**
 * Jumlah subscriber tiap channel (dibaca dari halaman channel lewat yt-dlp, paralel), disimpan di $st['subs'][cid] = [jumlah, waktu].
 * Mengembalikan [cid => jumlah]; -1 = tidak terbaca (tidak ikut disaring).
 */
function bh_fill_subs(array $cids, array &$st): array
{
    $st['subs'] ??= [];
    $cmds = [];
    foreach (array_unique($cids) as $cid) {
        if (preg_match('/^UC[A-Za-z0-9_-]{22}$/', $cid) && (($st['subs'][$cid][1] ?? 0) < time() - BH_SUBS_TTL)) {
            // Halaman channel (--flat-playlist) tidak lagi membawa jumlah subscriber (selalu kosong sejak akhir 2026):
            // dibaca dari halaman video terbaru channel itu, yang masih menyertakan channel_follower_count
            $cmds[$cid] = ytdlp_cmd() . ' --playlist-items 1 --skip-download --no-warnings --socket-timeout 15 --print '
                . sh_arg('%(channel_follower_count)s') . ' -- ' . sh_arg("https://www.youtube.com/channel/$cid/videos");
        }
    }
    foreach (array_chunk(array_slice($cmds, 0, 60, true), 12, true) as $chunk) {
        foreach (bh_parallel($chunk, 45) as $cid => $raw) {
            $lines = preg_split('/\R/', trim((string) $raw));
            $n = trim((string) end($lines));   // baris terakhir (sebelumnya bisa ada pesan yt-dlp)
            if (ctype_digit($n)) {
                $st['subs'][$cid] = [(int) $n, time()];
            }
        }
    }
    $out = [];
    foreach ($cids as $cid) {
        $out[$cid] = $st['subs'][$cid][0] ?? -1;
    }
    return $out;
}

/**
 * Pastikan bahan dari SUMBER ASLI: tiap channel dinilai sekali oleh AI (lalu diingat di $st['src']):
 *   ok = channel milik acara / podcast / tokohnya sendiri (termasuk channel clip resmi acara, atau acara yang mengundang tamu itu);
 *   re = reupload / kompilasi / channel motivasi / fan page yang memotong konten orang lain.
 * Kalau AI tidak yakin: channel terverifikasi dianggap asli, yang tidak terverifikasi dibuang.
 * $chans: [cid => ['name' => , 'verified' => bool, 'titles' => [...]]]. Mengembalikan [cid => 'ok'|'re'].
 */
function bh_check_sources(array $chans, array &$st, array $trusted = []): array
{
    $st['src'] ??= [];
    $ask = [];
    foreach ($chans as $cid => $c) {
        if (isset($trusted[$cid])) {
            $st['src'][$cid] = 'ok';
        } elseif (!isset($st['src'][$cid])) {
            $ask[$cid] = $c;
        }
    }
    if ($ask) {
        $ids = array_keys($ask);
        $lines = [];
        foreach ($ids as $i => $cid) {
            $c = $ask[$cid];
            $lines[] = "$i. {$c['name']}" . ($c['verified'] ? ' (terverifikasi)' : ' (tidak terverifikasi)')
                . ' — contoh judul: ' . implode(' | ', array_slice(array_map(fn($t) => mb_substr($t, 0, 90), $c['titles']), 0, 3));
        }
        $r = gemini_quick("Tentukan apakah tiap channel YouTube di bawah ini SUMBER ASLI kontennya atau REUPLOADER.\n"
            . "ok = channel resmi milik podcast / acara / tokoh itu sendiri, channel clip resmi acara itu, media yang memproduksi wawancaranya, "
            . "atau acara lain yang memang mengundang tokoh itu sebagai tamu (mis. Andrew Huberman jadi tamu di podcast Chris Williamson = ok).\n"
            . "re = channel yang memotong / mengompilasi / mengunggah ulang video orang lain: channel motivasi, quotes, fan page, kompilasi, "
            . "\"best of\", channel AI voice-over, terjemahan / subtitle ulang (mis. \"Inspire With Selva\" yang mengunggah potongan Andrew Huberman = re).\n"
            . "unsure = benar-benar tidak tahu.\n\n" . implode("\n", $lines),
            ['type' => 'OBJECT', 'properties' => ['items' => ['type' => 'ARRAY', 'items' => ['type' => 'OBJECT', 'properties' => [
                'i' => ['type' => 'INTEGER'], 'v' => ['type' => 'STRING', 'enum' => ['ok', 're', 'unsure']]], 'required' => ['i', 'v']]]],
             'required' => ['items']], 0.1);
        if (!$r) {
            throw new RuntimeException('AI sedang sibuk, coba lagi sebentar.');
        }
        $got = [];
        foreach ((array) $r['items'] as $x) {
            $cid = $ids[(int) ($x['i'] ?? -1)] ?? null;
            if ($cid !== null) {
                $got[$cid] = (string) $x['v'];
            }
        }
        foreach ($ask as $cid => $c) {
            $v = $got[$cid] ?? 'unsure';
            $st['src'][$cid] = $v === 'unsure' ? ($c['verified'] ? 'ok' : 're') : $v;
        }
    }
    return array_intersect_key($st['src'], $chans);
}

/**
 * Cari bahan baru untuk profil. $moreChannels = minta AI mencari channel tambahan.
 * Hasil baru ditaruh paling atas; video yang sudah pernah tampil tidak muncul lagi.
 */
function bh_search(string $pid, bool $moreChannels = false): array
{
    require_once __DIR__ . '/gemini.php';
    $p = bh_profile($pid);
    if (!$p) {
        throw new InvalidArgumentException('Profil tidak ditemukan.');
    }
    $st = bh_state($pid);
    $ex = bh_examples($p, $st);
    if (!$st['plan'] || $moreChannels || ($st['plan']['at'] ?? 0) < time() - 14 * 86400) {
        $st['plan'] = bh_plan($p, $st, $moreChannels && $st['plan']);
    }
    $chs = &$st['plan']['channels'];
    bh_resolve_channels($chs);
    $refIds = [];
    $planSrc = [];
    foreach ($chs as $c) {
        if (!empty($c['cid'])) {
            if (!empty($c['ref'])) {
                $refIds[$c['cid']] = true;   // referensi pilihan user selalu dipercaya
            }
            $planSrc[$c['cid']] = ['name' => $c['name'], 'verified' => !empty($c['verified']), 'titles' => [$c['why'] ?? '']];
        }
    }
    // Channel yang disarankan AI tapi audiensnya masih kecil tidak dipantau (referensi user tetap dipakai)
    $minSubs = bh_clipper($p) ? 0 : (int) ($p['min_subs'] ?? 10000);   // clipper: channel kecil boleh, yang dinilai views videonya
    $subs = bh_fill_subs(array_keys(array_diff_key($planSrc, $refIds)), $st);
    foreach ($chs as &$c) {
        if (!empty($c['cid']) && empty($c['ref'])) {
            $c['subs'] = $subs[$c['cid']] ?? -1;
            if ($minSubs && $c['subs'] < $minSubs) {   // tidak terbaca (-1) juga tidak dipantau
                $c['bad'] = true;
                $c['small'] = true;
            } elseif (!empty($c['small'])) {
                unset($c['bad'], $c['small']);
            }
        }
    }
    unset($c);
    $planSrc = array_filter($planSrc, fn($k) => isset($refIds[$k]) || !($minSubs && ($subs[$k] ?? -1) < $minSubs), ARRAY_FILTER_USE_KEY);
    $verdict = bh_clipper($p) ? [] : bh_check_sources($planSrc, $st, $refIds);
    foreach ($chs as &$c) {
        if (!empty($c['cid']) && ($verdict[$c['cid']] ?? 'ok') === 're') {
            $c['bad'] = true;
            $c['reup'] = true;
        }
    }
    unset($c);
    $blockedIds = array_keys($st['blocked']);
    $usable = array_keys(array_filter($chs, fn($c) => !empty($c['cid']) && empty($c['bad']) && !in_array($c['cid'], $blockedIds, true)));
    if (!$usable && !$st['plan']['queries']) {
        throw new RuntimeException('Channel yang disarankan AI tidak ditemukan di YouTube. Coba ubah gaya / referensi, lalu cari lagi.');
    }
    // Giliran: tiap pencarian mengambil channel & kata kunci berikutnya, supaya "Cari lagi" memberi bahan berbeda
    $pickCh = [];
    // Batas umur pendek (mingguan): tiap channel hanya punya sedikit video baru, jadi semua channel diperiksa sekaligus
    $perRun = $p['max_age'] && $p['max_age'] <= 14 ? count($usable) : BH_CH_PER_RUN;
    for ($i = 0; $i < min($perRun, count($usable)); $i++) {
        $pickCh[] = $usable[($st['cursor']['ch'] + $i) % count($usable)];
    }
    $st['cursor']['ch'] = $usable ? ($st['cursor']['ch'] + count($pickCh)) % count($usable) : 0;
    $qs = $st['plan']['queries'];
    $pickQ = [];
    // Shorts dari clipper: tiap kata kunci hanya memberi sedikit Shorts, jadi lebih banyak kata kunci per pencarian
    $qPer = bh_clipper($p) && ($p['format'] ?? 'long') !== 'long' ? 6 : BH_Q_PER_RUN;
    for ($i = 0; $i < min($qPer, count($qs)); $i++) {
        $pickQ[] = $qs[($st['cursor']['q'] + $i) % count($qs)];
    }
    $st['cursor']['q'] = $qs ? ($st['cursor']['q'] + count($pickQ)) % count($qs) : 0;

    $cmds = [];
    $fmt = $p['format'] ?? 'long';
    $flat = ytdlp_cmd() . ' --flat-playlist -J --no-warnings --socket-timeout 15 ';
    foreach ($pickCh as $i) {
        if ($fmt !== 'shorts') {
            $cmds["c{$i}_v"] = $flat . '--playlist-end 30 --extractor-args youtubetab:approximate_date -- ' . sh_arg("https://www.youtube.com/channel/{$chs[$i]['cid']}/videos");
        }
        if ($fmt !== 'long') {
            $cmds["c{$i}_s"] = $flat . '--playlist-end 15 -- ' . sh_arg("https://www.youtube.com/channel/{$chs[$i]['cid']}/shorts");
        }
    }
    foreach ($pickQ as $j => $q) {
        if ($fmt !== 'shorts') {
            $cmds["q{$j}_v"] = $flat . '--playlist-end 25 --extractor-args youtube:approximate_date -- ' . sh_arg(bh_search_url($q, $p['max_age'], $p['min_dur']));
        }
        if ($fmt !== 'long') {
            // Shorts: pencarian biasa + "#shorts" (Shorts ikut muncul) & halaman hashtag (isinya Shorts semua)
            // Pencarian Shorts lewat API pencarian YouTube (bh_shorts_search, di bawah); yt-dlp tidak membaca rak Shorts
            $tag = preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtolower($q));
            if ($tag !== '' && mb_strlen($tag) <= 30 && (str_starts_with($q, '#') || !str_contains(trim($q), ' '))) {   // halaman hashtag hanya untuk hashtag / 1 kata
                $cmds["q{$j}_h"] = $flat . '--playlist-end 36 -- ' . sh_arg('https://www.youtube.com/hashtag/' . rawurlencode($tag) . '/shorts');
            }
        }
    }
    $raw = bh_parallel($cmds, 45);
    if ($fmt !== 'long' && $pickQ) {
        foreach (bh_shorts_search(array_combine(array_map(fn($j) => "q{$j}_s", array_keys($pickQ)), $pickQ)) as $k => $ents) {
            $raw[$k] = json_encode(['entries' => $ents]);
        }
    }

    $clipped = bh_clipped_ids();
    $minDur = $p['min_dur'] * 60;
    $minTs = $p['max_age'] ? time() - $p['max_age'] * 86400 : 0;
    $cands = [];
    $perCh = [];
    $inRes = array_flip(array_column($st['results'], 'id'));
    foreach ($raw as $k => $out) {
        $d = json_decode($out, true);
        $isCh = $k[0] === 'c';
        $n = (int) substr($k, 1);
        $ch = $isCh ? $chs[$n] : [];
        foreach ($d['entries'] ?? [] as $e) {
            $it = bh_item($e, $isCh ? 'channel' : 'search', $isCh ? $ch['name'] : $pickQ[$n], $isCh ? $ch : []);
            if ($it && str_ends_with($k, '_s') || $it && str_ends_with($k, '_h')) {
                if ($k[0] === 'q' && str_ends_with($k, '_s') && !$it['short'] && (!$it['duration'] || $it['duration'] > BH_SHORT_MAX)) {
                    continue;   // pencarian "#shorts": hanya Shorts-nya yang diambil
                }
                $it['short'] = true;
                if (str_ends_with($k, '_h')) {
                    $tg = mb_strtolower(preg_replace('/[^\p{L}\p{N}]+/u', '', $pickQ[$n]));
                    $it['tag'] = $tg;
                    $it['coretag'] = (bool) preg_match('/core|mentality/u', $tg);
                }
            }
            // Video channel referensi yang dulu sempat ditolak AI (tercatat "seen") boleh dinilai lagi, selama belum ada di daftar
            $seen = isset($st['seen'][$it['id'] ?? '']) && !($it && isset($refIds[$it['channel_id']]) && !isset($inRes[$it['id']]));
            if (!$it || isset($cands[$it['id']]) || $seen || isset($st['hidden'][$it['id']]) || isset($clipped[$it['id']])
                || ($it['channel_id'] !== '' && in_array($it['channel_id'], $blockedIds, true)) || ($minTs && $it['ts'] && $it['ts'] < $minTs)
                || !bh_format_ok($it, $fmt, $minDur, true)) {
                continue;
            }
            $key = $it['channel_id'] ?: ($it['channel'] ?: $it['id']);
            if (($perCh[$key] = ($perCh[$key] ?? 0) + 1) > 5) {
                continue; // maks. 5 kandidat per channel supaya bervariasi
            }
            $cands[$it['id']] = $it;
        }
    }
    // Jenis "core": judul tanpa kata core / mentality → teks di thumbnail dibaca (OCR) dulu sebelum dibuang
    if (($p['kind'] ?? 'any') === 'core') {
        $need = array_slice(array_keys(array_filter($cands, fn($c) => !bh_kind_ok($c, 'core') && !preg_match('/\btop\s*\d+|\bkompilasi\b/iu', $c['title']))), 0, 40);
        foreach (bh_thumb_text($need) as $id => $t) {
            $cands[$id]['ocr'] = mb_substr($t, 0, 200);
        }
    }
    // Jenis konten (core / momen / top 5): judul yang jelas bukan jenisnya dibuang sebelum dinilai AI
    $wrongKind = 0;
    foreach (($p['kind'] ?? 'any') !== 'any' ? $cands : [] as $id => $c) {
        if (!bh_kind_ok($c, $p['kind'])) {
            $st['seen'][$id] = time();
            unset($cands[$id]);
            $wrongKind++;
        }
    }
    // Shorts dari tab Shorts / hashtag tidak membawa durasi, views, tanggal & channel: dilengkapi per video (maks. 48), lalu disaring lagi
    bh_fill_meta($cands, $st);
    foreach ($cands as $id => $it) {
        if (($it['channel_id'] !== '' && in_array($it['channel_id'], $blockedIds, true)) || ($minTs && $it['ts'] && $it['ts'] < $minTs) || !bh_format_ok($it, $fmt, $minDur)) {
            $st['seen'][$id] = time();
            unset($cands[$id]);
        }
    }
    // Audiens minimal: channel dari hasil pencarian yang subscribernya di bawah batas profil dibuang (referensi user dikecualikan)
    $cidList = array_values(array_unique(array_filter(array_column($cands, 'channel_id'))));
    $oldCids = array_values(array_unique(array_filter(array_column($st['results'], 'channel_id'))));
    $subs = bh_fill_subs(array_values(array_unique([...$cidList, ...$oldCids])), $st);
    $small = 0;
    foreach ($cands as $id => $c) {
        $n = $subs[$c['channel_id']] ?? -1;
        $cands[$id]['subs'] = $n;
        if ($minSubs && !isset($refIds[$c['channel_id']]) && $n < $minSubs) {   // tidak terbaca (-1) juga dibuang
            $st['seen'][$id] = time();
            unset($cands[$id]);
            $small++;
        }
    }
    // Mode clipper: video dengan views di bawah batas dilewati (channel clipper sering kecil, tapi videonya harus sudah terbukti ditonton)
    $lowViews = 0;
    $minViews = bh_clipper($p) ? (int) ($p['min_views'] ?? 0) : 0;
    foreach ($minViews ? $cands : [] as $id => $c) {
        if ($c['views'] && $c['views'] < $minViews) {
            $st['seen'][$id] = time();
            unset($cands[$id]);
            $lowViews++;
        }
    }
    // Sumber asli saja: channel dari hasil pencarian kata kunci dinilai dulu (sekali per channel), reuploader dibuang
    $srcCh = [];
    foreach ($cands as $c) {
        if ($c['channel_id'] !== '') {
            $srcCh[$c['channel_id']] ??= ['name' => $c['channel'], 'verified' => $c['verified'], 'titles' => []];
            $srcCh[$c['channel_id']]['titles'][] = $c['title'];
        }
    }
    // Bahan lama (dari sebelum pengecekan sumber) ikut dinilai, supaya reuploader lama juga hilang dari daftar
    foreach ($st['results'] as $c) {
        if (($c['channel_id'] ?? '') !== '' && !isset($st['src'][$c['channel_id']])) {
            $srcCh[$c['channel_id']] ??= ['name' => $c['channel'], 'verified' => !empty($c['verified']), 'titles' => []];
            $srcCh[$c['channel_id']]['titles'][] = $c['title'];
        }
    }
    $trust = $refIds;
    foreach ($chs as $c) {
        if (!empty($c['cid']) && empty($c['bad'])) {
            $trust[$c['cid']] = true;
        }
    }
    $verdict = $srcCh && !bh_clipper($p) ? bh_check_sources($srcCh, $st, $trust) : [];
    $dropped = 0;
    foreach (bh_clipper($p) ? [] : $cands as $id => $c) {
        if ($c['channel_id'] === '' || ($verdict[$c['channel_id']] ?? 're') !== 'ok') {
            $st['seen'][$id] = time();
            unset($cands[$id]);
            $dropped++;
        }
    }
    // Video dari channel referensi pilihan user didahulukan (tidak ikut terpotong batas 70 kandidat)
    uasort($cands, fn($a, $b) => isset($refIds[$b['channel_id']]) <=> isset($refIds[$a['channel_id']]));
    $cands = array_values($cands);
    $new = [];
    if ($cands) {
        $cands = array_slice($cands, 0, 70);
        $lines = [];
        foreach ($cands as $i => $c) {
            $lines[] = "$i. {$c['title']} — {$c['channel']} · " . (!empty($c['short']) ? 'Shorts ' . $c['duration'] . ' dtk' : round($c['duration'] / 60) . ' mnt')
                . ($c['views'] ? ' · ' . number_format($c['views']) . ' views' : '') . ($c['ts'] ? ' · ' . date('M Y', $c['ts']) : '')
                . (!empty($c['tag']) ? " · diberi hashtag #{$c['tag']}" : '');
        }
        $r = gemini_quick("Kamu kurator bahan untuk akun clip (TikTok / Reels / Shorts).\nGaya akun: " . ($p['desc'] ?: '-') . "\n"
            . ($p['refs'] ? 'Referensi bahan yang biasa dipakai: ' . implode(', ', $p['refs']) . "\n" : '')
            . (($k = $p['kind'] ?? 'any') !== 'any' ? 'JENIS KONTEN yang dicari: ' . BH_KIND_TXT[$k] . ". Nilai maks. 3 untuk kandidat yang jenisnya lain.\n"
                . ($k === 'core' ? "Kandidat dengan keterangan \"diberi hashtag #…core / #…mentality\" memang diunggah pembuatnya sebagai konten core (judulnya sering hanya caption), jadi nilai berdasarkan tokohnya.\n" : '') : '')
            . (!empty($p['keywords']) ? 'KATA KUNCI dari user (maksud yang paling tepat): ' . implode(' | ', $p['keywords']) . "\n"
                . "Nilai tinggi (8–10) hanya untuk kandidat yang format & tokoh / topiknya sesuai kata kunci itu. Nilai maks. 3 untuk video yang tokohnya cocok tapi formatnya beda "
                . "(mis. vlog / olahraga / edukasi / promosi / opini serius).\n" : '')
            . ($ex ? "CONTOH VIDEO yang persis dicari user:\n" . bh_example_lines($ex, 10) . "\n"
                . "Nilai tinggi (8–10) hanya untuk kandidat yang format & isinya SEPERTI CONTOH (judul / gaya serupa, tokoh / topik sama). "
                . "Nilai maks. 3 untuk video yang hanya menampilkan tokoh / topiknya tapi formatnya beda dari contoh (mis. vlog, olahraga, edukasi, promosi, opini serius kalau contohnya momen lucu).\n" : '')
            . 'Bahasa video yang dicari: ' . bh_lang_name($p['lang']) . "\n"
            . "Kandidat video YouTube:\n" . implode("\n", $lines) . "\n\n"
            . ($fmt === 'shorts'
                ? 'Semua kandidat adalah video Shorts. Nilai tiap kandidat 1–10: seberapa cocok jadi bahan konten dengan gaya akun di atas '
                    . '(mis. momen lucu / khas / ikonik tokohnya, reaksi, kalimat yang bisa jadi meme; bukan iklan / promosi / trailer / musik). '
                : 'Nilai tiap kandidat 1–10: seberapa besar kemungkinan video itu berisi banyak momen yang bisa dipotong jadi clip dengan gaya akun di atas '
                    . '(topik cocok, format obrolan / talk yang kalimatnya kuat, bukan kompilasi / reupload / trailer / musik / berita singkat). ')
            . (bh_clipper($p)
                ? 'Video dari channel clipper / fan BOLEH dan dinilai sama seperti channel resmi, asalkan isinya rekaman asli tokoh / acaranya. '
                    . 'Beri nilai maks. 4 untuk video AI voice-over, slideshow foto, atau video belajar bahasa. '
                : 'Utamakan video ASLI dari channel pemilik acara / podcast. Beri nilai maks. 5 untuk video yang kelihatannya reupload / kompilasi '
                    . 'potongan tokoh terkenal oleh channel lain (mis. "Jordan Peterson on …" atau "Carl Jung …" dari channel fan / motivasi), '
                    . 'video AI voice-over, atau video belajar bahasa. ')
            . 'Kalau gaya akun menyebut TOKOH tertentu, beri nilai maks. 3 untuk video yang judul / channel-nya tidak menunjukkan tokoh itu tampil. '
            . 'Beri nilai 1 kalau bahasanya jelas bukan ' . bh_lang_name($p['lang']) . '. '
            . 'Kembalikan hanya kandidat dengan nilai 6 ke atas. why: 1 kalimat Bahasa Indonesia (maks. 90 karakter) kenapa cocok, sebut tema / momen spesifik yang kemungkinan ada.',
            ['type' => 'OBJECT', 'properties' => ['picks' => ['type' => 'ARRAY', 'items' => ['type' => 'OBJECT', 'properties' => [
                'i' => ['type' => 'INTEGER'], 'score' => ['type' => 'INTEGER'], 'why' => ['type' => 'STRING']], 'required' => ['i', 'score', 'why']]]],
             'required' => ['picks']], 0.3);
        if (!$r) {
            throw new RuntimeException('AI sedang sibuk, coba lagi sebentar.');
        }
        foreach ((array) $r['picks'] as $x) {
            $c = $cands[(int) ($x['i'] ?? -1)] ?? null;
            if ($c && (int) $x['score'] >= 6 && !isset($new[$c['id']])) {
                $new[$c['id']] = $c + ['score' => min(10, (int) $x['score']), 'why' => mb_substr(trim((string) $x['why']), 0, 140), 'at' => time()];
            }
        }
        // Video baru dari channel referensi user selalu masuk, walau nilai AI-nya rendah (judulnya sering tidak menjelaskan isi,
        // mis. "Apa Kabar Joshua?"). Kalau tidak, video itu ditandai "sudah dilihat" dan tidak pernah muncul.
        foreach ($cands as $c) {
            if (isset($refIds[$c['channel_id']]) && !isset($new[$c['id']])) {
                $new[$c['id']] = $c + ['score' => 6, 'why' => 'Video baru dari channel referensi kamu.', 'at' => time()];
            }
        }
        bh_fill_meta($new, $st);   // bahan terpilih yang belum punya channel / durasi (mis. dari pencarian Shorts) dilengkapi
        usort($new, fn($a, $b) => $b['score'] <=> $a['score'] ?: $b['views'] <=> $a['views']);
        $new = array_slice($new, 0, 24 + count(array_filter($new, fn($x) => isset($refIds[$x['channel_id']]))));
        bh_fill_dates($new);
        // Tanggal baru ketahuan setelah dilengkapi: yang ternyata lebih tua dari batas umur profil dibuang
        $new = array_values(array_filter($new, fn($x) => !$minTs || !$x['ts'] || $x['ts'] >= $minTs));
        // Semua kandidat yang sudah dinilai dianggap sudah tampil: yang tidak lolos juga tidak diulang
        foreach ($cands as $c) {
            $st['seen'][$c['id']] = time();
        }
    }
    if (count($st['seen']) > 4000) {
        asort($st['seen']);
        $st['seen'] = array_slice($st['seen'], -3000, null, true);
    }
    $st['results'] = array_slice([...$new, ...$st['results']], 0, 240);
    // Bahan lama yang belum punya tanggal upload ikut dilengkapi (maks. 16 per pencarian)
    $miss = array_slice(array_filter($st['results'], fn($x) => empty($x['ts'])), 0, 16, true);
    if ($miss) {
        bh_fill_dates($miss);
        foreach ($miss as $k => $x) {
            $st['results'][$k]['ts'] = $x['ts'];
        }
    }
    $st['last'] = time();
    unset($chs);
    bh_state_save($pid, $st);
    return ['added' => count($new), 'checked' => count($cands) + $dropped + $small + $lowViews, 'reupload' => $dropped, 'small' => $small, 'lowviews' => $lowViews, 'wrongkind' => $wrongKind];
}

/** Data untuk halaman: profil + hasil (tandai yang sudah di-clip) + channel yang dipantau. */
function bh_view(string $pid): array
{
    $st = bh_state($pid);
    $clipped = bh_clipped_ids();
    // Batas umur profil berlaku juga untuk bahan lama (mis. setelah batasnya diperketat)
    $age = (int) (bh_profile($pid)['max_age'] ?? 0);
    $minSubs = (int) (bh_profile($pid)['min_subs'] ?? 10000);
    $clip = bh_clipper(bh_profile($pid));
    $kind = bh_profile($pid)['kind'] ?? 'any';
    $minViews = $clip ? (int) (bh_profile($pid)['min_views'] ?? 0) : 0;
    if ($clip) {
        $minSubs = 0;
    }
    $refIds = [];
    foreach ($st['plan']['channels'] ?? [] as $c) {
        if (!empty($c['ref']) && !empty($c['cid'])) {
            $refIds[$c['cid']] = true;
        }
    }
    $minTs = $age ? time() - $age * 86400 : 0;
    $res = [];
    foreach ($st['results'] as $r) {
        if (!isset($st['hidden'][$r['id']]) && !in_array($r['channel_id'], array_keys($st['blocked']), true) && (!$minTs || !$r['ts'] || $r['ts'] >= $minTs)
            && ($clip || ($st['src'][$r['channel_id']] ?? 'ok') !== 're') && !($minViews && $r['views'] && $r['views'] < $minViews) && bh_kind_ok($r, $kind)
            && !($minSubs && !isset($refIds[$r['channel_id']]) && ($st['subs'][$r['channel_id']][0] ?? -1) < $minSubs)) {
            $res[] = ['subs' => $st['subs'][$r['channel_id']][0] ?? -1] + $r + ['clipped' => isset($clipped[$r['id']])];
        }
    }
    $chs = array_values(array_map(fn($c) => ['name' => $c['name'], 'handle' => $c['handle'] ?? '', 'cid' => $c['cid'] ?? '', 'why' => $c['why'] ?? '', 'ref' => !empty($c['ref'])],
        array_filter($st['plan']['channels'] ?? [], fn($c) => !empty($c['cid']) && empty($c['bad']) && !isset($st['blocked'][$c['cid']]))));
    // Channel yang dilewati karena dinilai reupload (bisa dipulihkan user kalau AI salah)
    $reup = [];
    foreach ([...$st['results'], ...array_map(fn($c) => ['channel_id' => $c['cid'] ?? '', 'channel' => $c['name']], $st['plan']['channels'] ?? [])] as $r) {
        if (!$clip && ($r['channel_id'] ?? '') !== '' && ($st['src'][$r['channel_id']] ?? '') === 're' && !isset($st['blocked'][$r['channel_id']])) {
            $reup[$r['channel_id']] = $r['channel'];
        }
    }
    return ['results' => $res, 'channels' => $chs, 'queries' => $st['plan']['queries'] ?? [], 'blocked' => $st['blocked'], 'reup' => $reup,
        'hidden' => count($st['hidden']), 'last' => $st['last']];
}

function bh_hide(string $pid, string $vid, bool $on): void
{
    $st = bh_state($pid);
    if ($on) {
        $st['hidden'][$vid] = time();
    } else {
        unset($st['hidden'][$vid]);
    }
    bh_state_save($pid, $st);
}

function bh_block(string $pid, string $cid, string $name, bool $on): void
{
    $st = bh_state($pid);
    if ($on) {
        $st['blocked'][$cid] = mb_substr($name, 0, 80);
    } else {
        unset($st['blocked'][$cid]);
        if (($st['src'][$cid] ?? '') === 're') {
            $st['src'][$cid] = 'ok';   // user menyatakan channel ini bukan reupload
            foreach ($st['plan']['channels'] ?? [] as $i => $c) {
                if (($c['cid'] ?? '') === $cid && !empty($c['reup'])) {
                    unset($st['plan']['channels'][$i]['bad'], $st['plan']['channels'][$i]['reup']);
                }
            }
        }
    }
    bh_state_save($pid, $st);
}

function bh_mark_used(array $vids): void
{
    $u = bh_read('used');
    foreach ($vids as $v) {
        if (is_string($v) && preg_match('/^[A-Za-z0-9_-]{11}$/', $v)) {
            $u[$v] = time();
        }
    }
    bh_write('used', array_slice($u, -5000, null, true));
}

function bh_clear(string $pid): void
{
    $st = bh_state($pid);
    $st['results'] = [];
    bh_state_save($pid, $st);
}
