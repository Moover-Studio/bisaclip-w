<?php
// Clip narasi: topik (diketik user / ide dari AI) → beberapa judul hook (user pilih satu) → naskah per adegan →
// voice over AI → per adegan cari footage di YouTube (yt-dlp), AI menonton kandidat lewat link YouTube-nya lalu menunjuk
// detik yang cocok → hanya potongan itu yang diunduh → dirakit cut to cut mengikuti kalimat narasi → room + proyek Clip Studio
// (subtitle, headline, SFX & musik bisa diedit di editor). Data memakai mesin campaign dengan kind = 'narasi'.

require_once __DIR__ . '/campaign_lib.php';
require_once __DIR__ . '/article_lib.php';
require_once __DIR__ . '/narasi_styles.php';
require_once __DIR__ . '/narasi_outro.php';    // outro credit: daftar sumber ala akhir film
require_once __DIR__ . '/narasi_photos.php';   // foto HD (artikel sumber riset + Wikimedia Commons) untuk style bertanda 'photos'   // style video (resep tampilan: ritme shot, transisi, zoom, label…)
require_once __DIR__ . '/editor_lib.php';     // OVERLAY_DIR: lapisan footage terpisah untuk editor
require_once __DIR__ . '/magnific_lib.php';   // stock footage tambahan (opsional, kalau API key diisi)   // art_tts(), art_scene_times(), ART_VOICES

const NAR_DURS = [30, 45, 60, 90, 120, 150];
const NAR_RATIOS = ['1:1', 'full'];   // bentuk video: persegi (footage 16:9 tidak banyak terpotong) / 9:16 penuh
const NAR_FITS = ['crop', 'blur'];      // footage 16:9 di layar 9:16: dipotong penuh / utuh dengan latar blur
const NAR_MAX_VIDEOS = 10;              // kandidat video yang ditonton AI untuk video 30 dtk (bertambah untuk video lebih panjang, maks. 24)
const NAR_WATCH_MAX = 480;              // detik pertama tiap kandidat yang ditonton AI (hemat token)
const NAR_MIN_SCORE = 5;                // skor kecocokan minimal (1–10) supaya potongan dipakai untuk adegannya

function nar_defaults(): array
{
    return ['dur' => 150, 'ratio' => '1:1', 'lang' => 'id', 'voice' => 'auto', 'fit' => 'crop', 'music' => '', 'music_vol' => 15, 'sfx' => true, 'note' => '',
        'review' => true, 'style' => NAR_STYLE_DEFAULT, 'safe' => false, 'outro' => true, 'visual' => 'footage', 'anim_style' => '2d', 'anim_accent' => '#FFC531', 'anim_brand' => ''];
}

function nar_settings_clean($in, array $cur = []): array
{
    $in = is_array($in) ? $in : [];
    $d = $cur + nar_defaults();
    $v = fn($k) => $in[$k] ?? $d[$k];
    $music = (string) $v('music');
    return [
        'dur' => in_array((int) $v('dur'), NAR_DURS, true) ? (int) $v('dur') : 150,
        'ratio' => in_array($v('ratio'), NAR_RATIOS, true) ? $v('ratio') : '1:1',
        'lang' => $v('lang') === 'en' ? 'en' : 'id',
        'voice' => $v('voice') === 'auto' || hook_voice_ok($v('voice')) ? $v('voice') : 'auto',
        'fit' => in_array($v('fit'), NAR_FITS, true) ? $v('fit') : 'crop',
        'music' => $music !== '' && music_file_ok($music) ? $music : '',
        'music_vol' => max(0, min(100, (int) $v('music_vol'))),
        'sfx' => !empty($v('sfx')),
        'note' => mb_substr(trim((string) $v('note')), 0, 300),
        'review' => !empty($v('review')),   // berhenti sebelum render supaya user bisa mengecek / mengganti footage tiap potongan
        'style' => isset(NAR_STYLES[$v('style')]) ? $v('style') : NAR_STYLE_DEFAULT,
        // Mode aman hak cipta dihapus dari pilihan (footage dari semua sumber; potongan YouTube diberi label "Rawan klaim" di layar cek & hasil).
        // Kodenya tetap ada untuk build lama yang tersimpan dengan safe = true.
        'safe' => false,
        'outro' => !empty($v('outro')),   // outro credit ala akhir film: sumber riset & footage
        // Clip animasi: visual = animasi (Remotion, anim_lib.php) dengan warna aksen & teks merek sendiri, bukan footage
        'visual' => $v('visual') === 'anim' ? 'anim' : 'footage',
        'anim_style' => isset(NAR_ANIM_STYLES[$v('anim_style')]) ? $v('anim_style') : '2d',   // semua selain 3d memakai storyboard 2D (anim2d_lib.php)
        'anim_accent' => '#FFC531',   // warna aksen tetap (pilihannya dihapus dari Pengaturan)
        'anim_brand' => mb_substr(trim((string) $v('anim_brand')), 0, 14),
    ];
}

/* ---------- Bahan dari user (poster, foto, video sendiri) ---------- */
// Disimpan per pemilik: <cid> (video narasi yang sudah ada) atau d<draft> (diunggah di langkah Pengaturan sebelum video dibuat;
// dipindah ke <cid> saat video dibuat). assets.json: [{aid, kind: image|video, ext, name, note, w, h, dur}], thumbnail <aid>.jpg.
const NAR_ASSET_IMG = ['jpg', 'jpeg', 'png', 'webp'];
const NAR_ASSET_VID = ['mp4', 'mov', 'm4v', 'webm', 'mkv'];
const NAR_ASSET_MAX = 12;

function nar_asset_owner_ok(string $o): bool
{
    return (bool) preg_match('/^d?[a-f0-9]{16}$/', $o);
}

function nar_asset_dir(string $owner): string
{
    return STORAGE_DIR . "/narasi_assets/$owner";
}

function nar_assets(string $owner): array
{
    $d = json_decode((string) @file_get_contents(nar_asset_dir($owner) . '/assets.json'), true);
    return is_array($d) ? array_values(array_filter($d, fn($a) => is_file(nar_asset_file($owner, $a)))) : [];
}

function nar_assets_write(string $owner, array $list): void
{
    $dir = nar_asset_dir($owner);
    if (!is_dir($dir)) {
        @mkdir($dir, 0777, true);
        @chmod($dir, 0777);
    }
    file_put_contents("$dir/assets.json", json_encode(array_values($list), JSON_UNESCAPED_UNICODE));
    @chmod("$dir/assets.json", 0666);
}

function nar_asset_file(string $owner, array $a): string
{
    return nar_asset_dir($owner) . "/{$a['aid']}.{$a['ext']}";
}

/** File unggahan → bahan (cek format, ukuran, buat thumbnail). */
function nar_asset_add(string $owner, string $tmp, string $name): array
{
    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    $kind = in_array($ext, NAR_ASSET_IMG, true) ? 'image' : (in_array($ext, NAR_ASSET_VID, true) ? 'video' : '');
    if ($kind === '') {
        throw new RuntimeException('Format tidak didukung. Pakai gambar (JPG, PNG, WEBP) atau video (MP4, MOV, WEBM).');
    }
    if (count(nar_assets($owner)) >= NAR_ASSET_MAX) {
        throw new RuntimeException('Maksimal ' . NAR_ASSET_MAX . ' bahan per video.');
    }
    $info = cprobe($tmp);
    if (empty($info['width']) || empty($info['height'])) {
        throw new RuntimeException('File tidak bisa dibaca sebagai gambar / video.');
    }
    $aid = bin2hex(random_bytes(6));
    $dir = nar_asset_dir($owner);
    if (!is_dir($dir)) {
        @mkdir($dir, 0777, true);
        @chmod($dir, 0777);
    }
    $a = ['aid' => $aid, 'kind' => $kind, 'ext' => $ext === 'jpeg' ? 'jpg' : $ext, 'name' => mb_substr(basename($name), 0, 100), 'note' => '',
        'w' => (int) $info['width'], 'h' => (int) $info['height'], 'dur' => $kind === 'video' ? round((float) $info['duration'], 2) : 0];
    rename($tmp, nar_asset_file($owner, $a));
    @chmod(nar_asset_file($owner, $a), 0666);
    sh_exec(sh_arg(FFMPEG) . ' -hide_banner -nostdin -y -loglevel error' . ($kind === 'video' ? ' -ss ' . sprintf('%.2f', $a['dur'] / 2) : '')
        . ' -i ' . sh_arg(nar_asset_file($owner, $a)) . ' -frames:v 1 -vf ' . sh_arg('scale=640:640:force_original_aspect_ratio=decrease')
        . ' -q:v 4 ' . sh_arg("$dir/$aid.jpg"));
    @chmod("$dir/$aid.jpg", 0666);
    $list = nar_assets($owner);
    $list[] = $a;
    nar_assets_write($owner, $list);
    return $a;
}

/** Bahan draft (langkah Pengaturan) → milik video narasi. */
function nar_assets_claim(string $draft, string $cid): void
{
    $src = nar_asset_dir("d$draft");
    if (!preg_match('/^[a-f0-9]{16}$/', $draft) || !is_dir($src)) {
        return;
    }
    $dst = nar_asset_dir($cid);
    if (!is_dir($dst)) {
        @mkdir(dirname($dst), 0777, true);
        rename($src, $dst);
        return;
    }
    $list = nar_assets($cid);
    foreach (nar_assets("d$draft") as $a) {
        @rename(nar_asset_file("d$draft", $a), nar_asset_file($cid, $a));
        @rename("$src/{$a['aid']}.jpg", "$dst/{$a['aid']}.jpg");
        $list[] = $a;
    }
    nar_assets_write($cid, $list);
    rrmdir($src);
}

/* ---------- Ide topik & judul (cepat, langsung dari halaman) ---------- */

/** Ide topik video narasi (opsional diarahkan kata kunci / niche dari user). */
const NAR_IDEA_THEMES = ['sejarah', 'sains', 'teknologi', 'misteri', 'hewan', 'alam', 'luar angkasa', 'bisnis', 'ekonomi', 'militer', 'arsitektur',
    'kota', 'negara', 'budaya', 'makanan', 'transportasi', 'penemuan', 'bencana', 'olahraga', 'kriminal', 'psikologi', 'kesehatan', 'laut',
    'perang', 'otomotif', 'pertanian', 'kebiasaan aneh', 'proyek raksasa', 'rekor dunia', 'teori konspirasi'];
const NAR_IDEA_FLAVORS = ['fakta', 'kisah nyata', 'dokumenter', 'kenapa', 'bagaimana', 'terbaru', 'viral', 'jarang diketahui', 'misteri', 'explained'];

/** Judul video YouTube nyata untuk bahan ide: [[title, views, channel], …] (cepat, tanpa unduh). */
function nar_idea_sources(string $query, int $n = 30, bool $newest = false): array
{
    $cmd = ytdlp_cmd() . ' --flat-playlist -J --no-warnings --socket-timeout 15 -- ' . sh_arg(($newest ? "ytsearchdate$n:" : "ytsearch$n:") . $query);
    [$code, $raw] = run_with_timeout($cmd, 35);
    $d = json_decode((string) $raw, true);
    if ($code !== 0 || !is_array($d)) {
        return [];
    }
    $out = [];
    foreach ($d['entries'] ?? [] as $e) {
        $t = trim((string) ($e['title'] ?? ''));
        if ($t !== '' && (float) ($e['duration'] ?? 0) >= 20) {
            $out[] = ['title' => mb_substr($t, 0, 110), 'views' => (int) ($e['view_count'] ?? 0), 'channel' => mb_substr((string) ($e['channel'] ?? $e['uploader'] ?? ''), 0, 40)];
        }
    }
    return $out;
}

/**
 * Ide topik video narasi: cari dulu di YouTube (tema dari user atau acak) supaya idenya berangkat dari video nyata yang sedang
 * ada / ramai, lalu AI merangkum jadi ide. Ide yang sudah pernah tampil ($exclude) tidak diulang.
 */
function nar_ideas(string $hint, string $lang, array $exclude = []): array
{
    require_once __DIR__ . '/gemini.php';
    $themes = NAR_IDEA_THEMES;
    shuffle($themes);
    $flavor = NAR_IDEA_FLAVORS[array_rand(NAR_IDEA_FLAVORS)];
    $en = $lang === 'en';
    // Dua pencarian: populer & terbaru, kata kunci berganti tiap klik
    $queries = $hint !== '' ? ["$hint $flavor", $hint] : ["{$themes[0]} $flavor", "{$themes[1]} " . NAR_IDEA_FLAVORS[array_rand(NAR_IDEA_FLAVORS)]];
    $src = [];
    foreach ($queries as $i => $q) {
        foreach (nar_idea_sources($q . ($en ? '' : ' indonesia'), 25, $i === 1) as $v) {
            $src[mb_strtolower($v['title'])] = $v;
        }
    }
    $src = array_values($src);
    shuffle($src);
    $src = array_slice($src, 0, 40);
    $lines = implode("\n", array_map(fn($v) => '- ' . $v['title'] . ($v['views'] ? ' (' . number_format($v['views'], 0, ',', '.') . ' views)' : ''), $src));
    $exclude = array_slice(array_values(array_filter(array_map(fn($x) => mb_substr(trim((string) $x), 0, 120), $exclude))), -40);

    $prompt = 'Kamu adalah perencana konten video pendek faceless (TikTok / Reels / Shorts) bergaya narasi dokumenter: voice over + potongan footage. '
        . ($src
            ? "Ini hasil pencarian YouTube barusan untuk kata kunci \"" . implode('" & "', $queries) . "\":\n$lines\n"
              . 'Berangkat dari video-video nyata di atas (pilih yang paling menarik / banyak ditonton, boleh digabung atau diambil sudut yang lebih spesifik), '
            : '')
        . 'berikan 8 ide topik yang menarik, faktual, spesifik (sebut nama peristiwa / tempat / tokoh / angka, bukan topik umum), dan mudah dicarikan footage-nya di YouTube. '
        . 'Hindari topik yang hanya bisa divisualkan dengan wajah orang yang sedang bicara. '
        . ($hint !== '' ? "Tetap dalam tema / niche: \"$hint\". " : 'Campur beberapa tema berbeda. ')
        . ($exclude ? "JANGAN mengulang / memirip-miripkan ide yang sudah pernah diberikan ini:\n- " . implode("\n- ", $exclude) . "\n" : '')
        . 'Tulis topik dalam ' . ($en ? 'English' : 'Bahasa Indonesia') . ', masing-masing 1 kalimat singkat (maks. 90 karakter), plus alasan singkat kenapa menarik (maks. 80 karakter).';
    $r = gemini_quick($prompt, ['type' => 'OBJECT', 'properties' => ['ideas' => ['type' => 'ARRAY', 'items' => ['type' => 'OBJECT',
        'properties' => ['topic' => ['type' => 'STRING'], 'why' => ['type' => 'STRING']], 'required' => ['topic', 'why']]]], 'required' => ['ideas']], 0.95);
    if (!$r) {
        throw new RuntimeException('AI sedang sibuk, coba lagi sebentar.');
    }
    return array_values(array_filter(array_map(fn($x) => ['topic' => mb_substr(trim((string) ($x['topic'] ?? '')), 0, 160), 'why' => mb_substr(trim((string) ($x['why'] ?? '')), 0, 160)],
        array_slice((array) $r['ideas'], 0, 10)), fn($x) => $x['topic'] !== ''));
}

/* ---------- Mode Brand / Jualan (soft selling / hard selling) ---------- */
// Campaign narasi bisa punya 'brand' = {sell: soft|hard, brand, product, url, points, price, audience, cta, cta_text}. Tanpa 'brand' = topik bebas.
// Fakta naskah = isian user (sumber utama) + riset Google tentang produknya (opsional, kalau ketemu). Klaim di luar itu tidak boleh.
const NAR_SELL = ['soft', 'hard'];
const NAR_CTAS = ['cart' => 'Keranjang kuning', 'bio' => 'Link di bio', 'shopee' => 'Shopee', 'custom' => 'Tulis sendiri'];

function nar_brand_clean($in): ?array
{
    if (!is_array($in) || empty($in['on'])) {
        return null;
    }
    $t = fn($k, $n) => mb_substr(trim(preg_replace('/[ \t]+/u', ' ', (string) ($in[$k] ?? ''))), 0, $n);
    $b = ['sell' => in_array($in['sell'] ?? '', NAR_SELL, true) ? $in['sell'] : 'soft', 'brand' => $t('brand', 60), 'product' => $t('product', 100),
        'url' => preg_match('~^https?://\S+$~i', trim((string) ($in['url'] ?? ''))) ? mb_substr(trim((string) $in['url']), 0, 300) : '',
        'points' => $t('points', 800), 'price' => $t('price', 120), 'audience' => $t('audience', 120),
        'cta' => isset(NAR_CTAS[$in['cta'] ?? '']) ? $in['cta'] : 'cart', 'cta_text' => $t('cta_text', 120)];
    if ($b['cta'] === 'custom' && $b['cta_text'] === '') {
        $b['cta'] = 'cart';
    }
    return $b['product'] !== '' || $b['brand'] !== '' ? $b : null;
}

/** Nama yang disebut di video: "Produk dari Brand" / salah satunya. */
function nar_brand_name(array $b): string
{
    if ($b['product'] === '') {
        return $b['brand'];
    }
    return $b['brand'] !== '' && mb_stripos($b['product'], $b['brand']) === false ? "{$b['product']} dari {$b['brand']}" : $b['product'];
}

/** Kalimat ajakan (CTA) yang harus muncul di naskah. */
function nar_brand_cta(array $b, string $lang): string
{
    $en = $lang === 'en';
    return match ($b['cta']) {
        'bio' => $en ? 'check the link in bio' : 'cek link di bio',
        'shopee' => $en ? 'get it on Shopee (link in bio)' : 'checkout di Shopee, link-nya ada di bio',
        'custom' => $b['cta_text'],
        default => $en ? 'tap the yellow basket' : 'klik keranjang kuning',
    };
}

/** Topik default mode brand kalau user tidak menulis sudut konten. */
function nar_brand_topic(array $b, string $topic): string
{
    $topic = trim($topic);
    return $topic !== '' ? $topic : 'Konten ' . ($b['sell'] === 'hard' ? 'hard selling' : 'soft selling') . ' untuk ' . nar_brand_name($b);
}

/** Ringkasan brief brand untuk prompt. */
function nar_brand_brief(array $b, string $lang): string
{
    return "\nBRIEF BRAND:\n- Produk: " . ($b['product'] ?: '-') . "\n- Brand: " . ($b['brand'] ?: '-') . "\n"
        . ($b['audience'] !== '' ? "- Target pembeli: {$b['audience']}\n" : '')
        . ($b['price'] !== '' ? "- Harga / promo dari user: {$b['price']}\n" : "- Harga / promo: TIDAK ADA (jangan sebut harga, diskon, promo, atau stok terbatas)\n")
        . '- Ajakan (CTA) yang wajib dipakai: "' . nar_brand_cta($b, $lang) . "\"\n"
        . '- Gaya: ' . ($b['sell'] === 'hard' ? 'HARD SELLING' : 'SOFT SELLING') . "\n";
}

/** Aturan format soft / hard selling untuk naskah & judul. */
function nar_brand_rules(array $b, string $lang): string
{
    $name = nar_brand_name($b);
    $cta = nar_brand_cta($b, $lang);
    return $b['sell'] === 'hard'
        ? "FORMAT HARD SELLING: hook langsung menyebut produk / manfaat terbesar / promo (kalau ada) → 3–5 manfaat utama beruntun, konkret → harga / promo "
          . "(HANYA kalau ada di brief) → ajakan tegas. Sebut nama \"$name\" minimal 3 kali (termasuk di hook atau scene ke-2). Ajakan \"$cta\" muncul di "
          . "tengah naskah DAN sebagai kalimat penutup. Rasa mendesak hanya boleh kalau brief menyebut promo / batas waktu.\n"
        : "FORMAT SOFT SELLING: mulai dari masalah / cerita / edukasi yang relate dengan target pembeli (belum jualan) → bangun rasa penasaran → produk "
          . "\"$name\" baru muncul sebagai solusi di sekitar 50–70% naskah → 1–2 manfaat yang paling nyambung dengan masalahnya → penutup santai dengan ajakan "
          . "lembut \"$cta\" (mis. \"kalau penasaran, $cta ya\"). Sebut nama produk / brand 1–2 kali saja, jangan terasa iklan.\n";
}

/**
 * Fakta produk: isian user dulu (dianggap benar), ditambah riset Google tentang produk / brand kalau ketemu. Bentuk sama dengan nar_research().
 * ok = false kalau fakta terlalu sedikit untuk menulis naskah yang jujur.
 */
function nar_brand_research(array $b, string $lang): array
{
    $facts = [];
    $add = function (string $t) use (&$facts) {
        $facts[] = ['t' => mb_substr($t, 0, 300), 'src' => 'info brand'];
    };
    $name = nar_brand_name($b);
    $add("Produk yang dipromosikan: $name.");
    foreach (preg_split('/\r?\n|;|•/u', $b['points']) as $p) {
        $p = trim($p, " \t-*·");
        if (mb_strlen($p) >= 3) {
            $add($p);
        }
    }
    if ($b['price'] !== '') {
        $add("Harga / promo: {$b['price']}.");
    }
    if ($b['audience'] !== '') {
        $add("Cocok untuk: {$b['audience']}.");
    }
    $own = count($facts) - 1;   // tanpa baris nama produk
    $web = [];
    try {
        $web = nar_research("Produk $name" . ($b['url'] !== '' ? " ({$b['url']})" : '')
            . ': deskripsi resmi, kandungan / spesifikasi, keunggulan, cara pakai, harga', $lang);
    } catch (Throwable $e) {
    }
    $webOk = !empty($web['ok']);
    if ($webOk) {
        array_push($facts, ...$web['facts']);
    }
    $ok = $own >= 2 || $webOk;
    return ['ok' => $ok, 'brand' => true, 'subject' => $name, 'summary' => $webOk ? (string) $web['summary'] : '',
        'facts' => array_slice($facts, 0, 40), 'sources' => $webOk ? $web['sources'] : [],
        'missing' => $ok ? '' : 'info produk', 'suggest' => [], 'at' => time()];
}

/** Ide sudut konten untuk produk (mode brand). */
function nar_brand_ideas(array $b, string $lang, array $exclude = []): array
{
    require_once __DIR__ . '/gemini.php';
    $exclude = array_slice(array_values(array_filter(array_map(fn($x) => mb_substr(trim((string) $x), 0, 120), $exclude))), -40);
    $r = gemini_quick('Kamu perencana konten affiliate / brand untuk TikTok Shop & Reels (video faceless: voice over + footage).' . nar_brand_brief($b, $lang)
        . ($b['points'] !== '' ? "- Keunggulan dari user: {$b['points']}\n" : '')
        . 'Berikan 8 ide sudut konten ' . ($b['sell'] === 'hard' ? 'hard selling' : 'soft selling') . ' yang berbeda-beda (mis. masalah sehari-hari target pembeli, '
        . 'kesalahan umum, tips / edukasi, rutinitas, momen / musim, review jujur). Jangan mengarang klaim produk. '
        . ($exclude ? "JANGAN mengulang ide ini:\n- " . implode("\n- ", $exclude) . "\n" : '')
        . 'Tulis dalam ' . ($lang === 'en' ? 'English' : 'Bahasa Indonesia') . ': topic (1 kalimat, maks. 90 karakter) + why (maks. 80 karakter).',
        ['type' => 'OBJECT', 'properties' => ['ideas' => ['type' => 'ARRAY', 'items' => ['type' => 'OBJECT',
            'properties' => ['topic' => ['type' => 'STRING'], 'why' => ['type' => 'STRING']], 'required' => ['topic', 'why']]]], 'required' => ['ideas']], 0.95);
    if (!$r) {
        throw new RuntimeException('AI sedang sibuk, coba lagi sebentar.');
    }
    return array_values(array_filter(array_map(fn($x) => ['topic' => mb_substr(trim((string) ($x['topic'] ?? '')), 0, 160), 'why' => mb_substr(trim((string) ($x['why'] ?? '')), 0, 160)],
        array_slice((array) $r['ideas'], 0, 10)), fn($x) => $x['topic'] !== ''));
}

/* ---------- Riset fakta (Google Search) ---------- */

const NAR_WEAK_SRC = '/(^|\.)(quora|reddit|kaskus|youtube|youtu|tiktok|facebook|instagram|twitter|x|pinterest|medium|blogspot|wordpress)\.(com|be|net|co\.id)$/i';

/**
 * Riset fakta topik lewat Gemini + Google Search: semua naskah & judul HANYA boleh memakai fakta di sini (anti mengarang).
 * Hasil: ['ok' => bool, 'subject', 'summary', 'facts' => [['t' => fakta, 'src' => situs], …], 'sources' => [['title', 'url'], …],
 *         'missing' => yang tidak terbukti dari topik, 'suggest' => [topik nyata yang mirip], 'at'].
 * Disimpan 3 hari per topik + bahasa (riset ulang tiap build mahal & lambat). ok = false → jangan dibuat videonya.
 */
function nar_research(string $topic, string $lang, bool $fresh = false): array
{
    require_once __DIR__ . '/gemini.php';
    $dir = STORAGE_DIR . '/research';
    $fp = $dir . '/' . md5(mb_strtolower(trim($topic)) . "|$lang|v2") . '.json';   // v2: aturan topik daftar / ranking (hasil lama tidak dipakai)
    if (!$fresh && is_file($fp) && filemtime($fp) > time() - 3 * 86400 && is_array($c = json_decode((string) file_get_contents($fp), true))) {
        foreach ($c['facts'] as &$f) {
            $f['src'] = preg_match('/laporan riset|research report/i', $f['src']) ? '' : $f['src'];
        }
        unset($f);
        $c['sources'] = array_values(array_filter($c['sources'], fn($x) => !preg_match(NAR_WEAK_SRC, $x['title'])));
        $c['sources'] = array_values(array_intersect_key($c['sources'], array_unique(array_column($c['sources'], 'title'))));
        return $c;
    }
    $en = $lang === 'en';
    // Langkah 1: riset bebas dengan Google Search (teks biasa; dengan format JSON wajib, model sering melewatkan pencarian)
    $prompt = "Kamu adalah periset fakta untuk video dokumenter pendek. Topik dari user: \"$topic\".\n"
        . "WAJIB cari di Google dulu. Pakai sumber yang kredibel (media berita arus utama, situs resmi / pemerintah, jurnal, ensiklopedia). JANGAN memakai "
        . "forum / tanya-jawab (Quora, Reddit, Kaskus), media sosial, video YouTube / TikTok, atau blog pribadi sebagai sumber fakta.\n"
        . "Aturan:\n"
        . "- Tiap fakta harus benar-benar tertulis di sumber yang kamu temukan; jangan menyimpulkan, menebak, atau menambah detail (nama, angka, tanggal, kutipan, "
        . "motif, isi pikiran / perasaan orang) yang tidak ada di sumber. Kalau sumber berbeda pendapat, tulis apa adanya (mis. \"menurut polisi …\").\n"
        . "- Kalau topik menyebut peristiwa / kasus / klaim spesifik (mis. tahun, tempat, jumlah korban) yang TIDAK terbukti ada di sumber mana pun, tulis jelas "
        . "\"TIDAK DITEMUKAN\" beserta apa yang tidak ditemukan, lalu sebutkan 2–4 topik nyata terdokumentasi yang paling mirip (nama kasus, tempat, tahun). "
        . "Jangan menulis fakta dari kasus lain seolah-olah itu topiknya.\n"
        . "- Topik berbentuk daftar / ranking / kumpulan (mis. \"5 momen …\", \"top 10 …\", \"… terbaik / terburuk / paling …\") TIDAK butuh daftar resmi: "
        . "susun sendiri pilihannya dari peristiwa / hal yang masing-masing terdokumentasi di sumber kredibel dan paling sesuai kriterianya "
        . "(mis. diberitakan luas, dapat penghargaan, memecahkan rekor). Isi daftar sebanyak yang diminta kalau ada; kalau yang terdokumentasi lebih sedikit, "
        . "pakai yang ada. Untuk tiap poin daftar tulis 2–4 fakta (siapa, kapan, di laga / acara apa, apa yang terjadi, pengakuan / angkanya) supaya bisa dinarasikan. Jangan bilang \"tidak ditemukan\" hanya karena belum ada media yang membuat daftar yang sama persis. "
        . "Tetap tiap poin wajib punya fakta yang tertulis di sumber; \"TIDAK DITEMUKAN\" hanya kalau bahkan peristiwa-peristiwa penyusunnya tidak ada.\n"
        . "- Kalau ditemukan: tulis nama peristiwa / hal spesifik yang dibahas, ringkasan 2–3 kalimat, lalu 12–25 fakta singkat berdiri sendiri (1 kalimat), "
        . "urut kronologis kalau berupa peristiwa, tiap fakta diakhiri nama situs sumbernya dalam kurung.\n"
        . 'Tulis dalam ' . ($en ? 'English' : 'Bahasa Indonesia') . '.';
    $payload = json_encode(['contents' => [['role' => 'user', 'parts' => [['text' => $prompt]]]], 'tools' => [['google_search' => new stdClass()]],
        'generationConfig' => ['temperature' => 0.1]], JSON_UNESCAPED_UNICODE);
    $blocked = gemini_quota_blocked();
    $res = null;
    foreach (array_slice(GEMINI_MODELS, 0, 6) as $model) {
        if (isset($blocked[$model])) {
            continue;
        }
        try {
            [$code, $body] = gemini_http('POST', GEMINI_BASE . "/v1beta/models/$model:generateContent", ['Content-Type: application/json'], $payload, '', 240);   // riset Google Search bisa lama
        } catch (Throwable $e) {
            continue;
        }
        $d = json_decode($body, true);
        $text = '';
        foreach ($d['candidates'][0]['content']['parts'] ?? [] as $p) {
            $text .= empty($p['thought']) ? ($p['text'] ?? '') : '';
        }
        $gm = $d['candidates'][0]['groundingMetadata'] ?? [];
        // Hanya jawaban yang benar-benar hasil pencarian Google yang dipakai
        if ($code === 200 && trim($text) !== '' && (!empty($gm['groundingChunks']) || !empty($gm['webSearchQueries']))) {
            $res = [trim($text), $gm];
            break;
        }
    }
    if (!$res) {
        throw new RuntimeException('Riset fakta gagal (AI / Google Search sedang sibuk). Coba lagi sebentar.');
    }
    [$report, $gm] = $res;
    // Langkah 2: hasil riset → data terstruktur (tanpa menambah informasi apa pun)
    $schema = ['type' => 'OBJECT', 'properties' => [
        'ok' => ['type' => 'BOOLEAN'], 'subject' => ['type' => 'STRING'], 'summary' => ['type' => 'STRING'], 'missing' => ['type' => 'STRING'],
        'suggest' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING']],
        'facts' => ['type' => 'ARRAY', 'items' => ['type' => 'OBJECT', 'properties' => ['t' => ['type' => 'STRING'], 'src' => ['type' => 'STRING']], 'required' => ['t', 'src']]],
    ], 'required' => ['ok', 'subject', 'summary', 'missing', 'suggest', 'facts']];
    $r = gemini_quick("Topik user: \"$topic\".\nLaporan riset:\n$report\n\n"
        . 'Ubah laporan riset di atas menjadi data. JANGAN menambah, mengubah, atau menyimpulkan informasi apa pun di luar laporan. '
        . 'ok = true hanya kalau laporan menemukan fakta tentang topik user itu sendiri (bukan kasus lain yang mirip; untuk topik daftar / ranking, '
        . 'daftar yang disusun dari peristiwa terdokumentasi = ok); kalau laporan bilang tidak ditemukan, ok = false, '
        . 'missing = penjelasan apa yang tidak ditemukan, suggest = topik nyata mirip yang disebut laporan (lengkap), facts boleh kosong. '
        . 'facts: tiap fakta 1 kalimat (t) + src = nama situs persis seperti di tanda kurung laporan (kosongkan kalau laporan tidak menyebut sumbernya; '
        . 'jangan menulis "laporan riset").', $schema, 0.0);
    if (!$r) {
        throw new RuntimeException('Riset fakta gagal (AI sedang sibuk). Coba lagi sebentar.');
    }
    $cut = fn($s, $n) => mb_substr(trim((string) $s), 0, $n);
    $facts = array_values(array_filter(array_map(fn($f) => ['t' => $cut($f['t'] ?? '', 300),
        'src' => preg_match('/laporan riset|research report/i', (string) ($f['src'] ?? '')) ? '' : $cut($f['src'] ?? '', 60)], (array) ($r['facts'] ?? [])),
        fn($f) => $f['t'] !== ''));
    $sources = [];
    foreach ($gm['groundingChunks'] ?? [] as $ch) {
        // Sumber yang ditampilkan: tanpa forum / medsos / video (bukan sumber fakta), satu per situs
        if (!empty($ch['web']['uri']) && !preg_match(NAR_WEAK_SRC, (string) ($ch['web']['title'] ?? ''))
            && !in_array($ch['web']['title'] ?? '', array_column($sources, 'title'), true)) {
            $sources[$ch['web']['uri']] = ['title' => $cut($ch['web']['title'] ?? '', 80), 'url' => (string) $ch['web']['uri']];
        }
    }
    $out = ['ok' => !empty($r['ok']) && count($facts) >= 6, 'subject' => $cut($r['subject'] ?? '', 160), 'summary' => $cut($r['summary'] ?? '', 600),
        'facts' => array_slice($facts, 0, 30), 'sources' => array_slice(array_values($sources), 0, 15), 'missing' => $cut($r['missing'] ?? '', 400),
        'suggest' => array_slice(array_values(array_filter(array_map(fn($x) => $cut($x, 160), (array) ($r['suggest'] ?? [])))), 0, 4),
        'queries' => array_slice((array) ($gm['webSearchQueries'] ?? []), 0, 8), 'at' => time()];
    if ($out['ok'] || $out['suggest']) {
        @mkdir($dir, 0777, true);
        file_put_contents($fp, json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        @chmod($fp, 0666);
    }
    return $out;
}

/** Daftar fakta bernomor untuk prompt. */
function nar_facts_text(array $res): string
{
    $l = [];
    foreach ($res['facts'] as $i => $f) {
        $l[] = 'F' . ($i + 1) . '. ' . $f['t'];
    }
    return "Pokok bahasan: {$res['subject']}\nRingkasan: {$res['summary']}\n"
        . (!empty($res['brand']) ? "Fakta produk (\"info brand\" = isian brand sendiri; lainnya dari Google Search):\n" : "Fakta terverifikasi (dari Google Search):\n") . implode("\n", $l);
}

/** Pesan untuk user kalau riset tidak menemukan fakta. */
function nar_research_error(array $res): string
{
    return 'Fakta untuk topik ini tidak ditemukan di sumber yang kredibel, jadi video tidak dibuat (supaya tidak mengarang).'
        . ($res['missing'] !== '' ? ' Yang tidak ditemukan: ' . rtrim($res['missing'], '.') . '.' : '')
        . ($res['suggest'] ? ' Coba topik nyata yang mirip: ' . implode(' · ', $res['suggest']) : ' Tulis topik yang lebih spesifik (nama peristiwa, tempat, tahun).');
}

/** Topik → beberapa judul hook berbeda angle, user memilih satu. */
function nar_titles(string $topic, string $lang, ?array $research = null, ?array $brand = null): array
{
    require_once __DIR__ . '/gemini.php';
    $prompt = ($brand
        ? 'Kamu adalah penulis hook video jualan pendek (TikTok Shop / Reels) yang tidak terasa seperti iklan murahan. ' . nar_brand_brief($brand, $lang)
          . nar_brand_rules($brand, $lang) . ($brand['sell'] === 'hard'
            ? 'Judul hook HARD SELLING: langsung menyebut produk / manfaat / promo (kalau ada di brief), tegas, bikin ingin beli. '
            : 'Judul hook SOFT SELLING: berangkat dari masalah / rasa penasaran target pembeli, JANGAN menyebut nama produk di judul. ')
        : 'Kamu adalah penulis judul / hook video pendek viral (TikTok / Reels / Shorts) bergaya narasi dokumenter. ')
        . "Topik: \"$topic\".\n"
        . ($research ? nar_facts_text($research) . "\nJudul & gambaran isi HANYA boleh memuat hal yang ada di fakta di atas (nama, angka, tahun, tempat persis seperti di fakta); "
            . "jangan menambah klaim, misteri, atau dramatisasi yang tidak didukung fakta. Angka harus persis (fakta \"30.000 hingga hampir 100.000\" "
            . "tidak boleh jadi \"100.000\"; pakai \"hampir 100.000\" / \"puluhan ribu\").\n" : '')
        . 'Buat 6 judul hook yang BERBEDA angle-nya (mis. pertanyaan, angka mengejutkan, kontroversi, rasa penasaran, peringatan, cerita), '
        . 'masing-masing maks. 70 karakter, bikin orang berhenti scroll, tetap jujur (tidak menjanjikan hal yang tidak ada di topik). '
        . 'Bahasa: ' . ($lang === 'en' ? 'English' : 'Bahasa Indonesia santai') . '. Sertakan angle (2–4 kata) & gambaran isi video (1 kalimat).';
    $r = gemini_quick($prompt, ['type' => 'OBJECT', 'properties' => ['titles' => ['type' => 'ARRAY', 'items' => ['type' => 'OBJECT',
        'properties' => ['title' => ['type' => 'STRING'], 'angle' => ['type' => 'STRING'], 'outline' => ['type' => 'STRING']],
        'required' => ['title', 'angle', 'outline']]]], 'required' => ['titles']]);
    if (!$r) {
        throw new RuntimeException('AI sedang sibuk, coba lagi sebentar.');
    }
    $out = array_values(array_filter(array_map(fn($x) => ['title' => mb_substr(trim((string) ($x['title'] ?? '')), 0, 100),
        'angle' => mb_substr(trim((string) ($x['angle'] ?? '')), 0, 50), 'outline' => mb_substr(trim((string) ($x['outline'] ?? '')), 0, 220)],
        array_slice((array) $r['titles'], 0, 8)), fn($x) => $x['title'] !== ''));
    if ($research && $out) {
        // Cek fakta judul & gambaran isi: klaim / angka yang tidak persis sesuai fakta diperbaiki
        $list = implode("\n", array_map(fn($i, $x) => 'J' . ($i + 1) . ": \"{$x['title']}\" · isi: {$x['outline']}", array_keys($out), $out));
        $f = gemini_quick(nar_facts_text($research) . "\n\nJudul video:\n$list\n\n"
            . 'Kamu pemeriksa fakta yang ketat. Untuk tiap judul J, tulis ulang title & outline supaya SEMUA klaim, angka, nama, tahun persis sesuai fakta di atas '
            . '(mis. fakta "30.000 hingga hampir 100.000" → "hampir 100.000" / "puluhan ribu", bukan "100.000"). Kalau sudah benar, tulis sama persis. '
            . 'Gaya bahasa & panjang tetap (title maks. 70 karakter).',
            ['type' => 'OBJECT', 'properties' => ['titles' => ['type' => 'ARRAY', 'items' => ['type' => 'OBJECT', 'properties' => [
                'j' => ['type' => 'INTEGER'], 'title' => ['type' => 'STRING'], 'outline' => ['type' => 'STRING']], 'required' => ['j', 'title', 'outline']]]],
                'required' => ['titles']], 0.0);
        foreach ((array) ($f['titles'] ?? []) as $x) {
            $i = (int) ($x['j'] ?? 0) - 1;
            if (isset($out[$i]) && trim((string) $x['title']) !== '') {
                $out[$i]['title'] = mb_substr(trim((string) $x['title']), 0, 100);
                $out[$i]['outline'] = mb_substr(trim((string) $x['outline']), 0, 220) ?: $out[$i]['outline'];
            }
        }
    }
    return $out;
}

/* ---------- Naskah ---------- */

/**
 * Struktur naskah untuk "Versi lain". Versi pertama memakai alur bawaan (kunci 'base'); tiap versi berikutnya memakai struktur yang
 * belum pernah dipakai di video ini, supaya naskahnya benar-benar beda (bukan cuma ganti footage & suara). Tiga kelompok:
 * cerita biasa, penjelasan langkah (explainer / Clip animasi: langkahnya tetap ada, cara bercerita yang berubah), dan mode jualan.
 */
const NAR_STRUCTS = [
    'story' => [
        'mundur' => ['Mulai dari akhir', 'Alur MUNDUR: buka dengan hasil / momen paling mengejutkan dari fakta, lalu "semua berawal dari…" dan ceritakan dari awal sampai kembali ke momen itu, tutup dengan makna / dampaknya + ajakan ringan.'],
        'tanya' => ['Pertanyaan & jawaban', 'Alur PERTANYAAN: buka dengan pertanyaan besar yang bikin penasaran, lalu jawab lewat 3–4 poin bernomor ("Pertama…", "Kedua…"), tiap poin 1 fakta konkret, tutup dengan jawaban singkat + pertanyaan balik ke penonton.'],
        'mitos' => ['Anggapan vs fakta', 'Alur ANGGAPAN VS FAKTA: buka dengan anggapan umum / yang orang kira tentang topik ini, lalu bongkar satu per satu dengan fakta ("Banyak yang kira…, padahal…"), tutup dengan fakta paling tak terduga + ajakan ringan. Anggapan yang dibantah harus wajar, jangan mengarang kutipan orang.'],
        'angka' => ['Hitung angka', 'Alur ANGKA: bangun cerita dari angka / tanggal / ukuran penting di fakta, urut dari yang kecil ke yang paling besar / mengejutkan; tiap scene berporos pada satu angka (isi callout dengan angkanya), tutup dengan angka paling besar + ajakan ringan.'],
        'tokoh' => ['Dari sisi tokoh', 'Alur SUDUT PANDANG: ceritakan lewat satu tokoh / tempat / benda utama yang ada di fakta (bukan narator umum): apa yang terjadi padanya dari awal sampai akhir, tanpa mengarang isi pikiran / perasaan, tutup dengan nasibnya sekarang + ajakan ringan.'],
        'kontras' => ['Dulu vs sekarang', 'Alur KONTRAS: bandingkan dua keadaan dari fakta (dulu vs sekarang / harapan vs kenyataan / sini vs sana) bolak-balik scene demi scene, tutup dengan apa yang berubah + ajakan ringan.'],
    ],
    'steps' => [
        'mundur' => ['Hasil dulu', 'Buka dengan HASIL AKHIR yang mengejutkan (bukan pertanyaan paradoks), lalu "gimana caranya? Ada N langkah." dan bedah langkahnya; twist ditaruh sebelum langkah terakhir.'],
        'angka' => ['Angka besar dulu', 'Buka dengan SATU ANGKA paling mengejutkan dari fakta, lalu konteks, lalu langkahnya; tiap langkah dibuka dengan angka / ukurannya. Pakai analogi yang berbeda dari versi sebelumnya.'],
        'mitos' => ['Salah kaprah dulu', 'Buka dengan ANGGAPAN SALAH yang umum tentang cara kerjanya ("Kamu pasti kira…"), lalu langkah yang sebenarnya satu per satu; tutup dengan fakta yang membantah anggapan itu.'],
        'tanya' => ['Pertanyaan penonton', 'Buka dengan pertanyaan yang biasa ditanyakan orang awam, jawab lewat langkahnya; tiap langkah diberi analogi baru yang belum dipakai versi sebelumnya; tutup dengan pertanyaan lanjutan untuk penonton.'],
    ],
    'brand' => [
        'masalah' => ['Masalah → solusi', 'Pola MASALAH → SOLUSI: buka dengan situasi / keluhan sehari-hari target pembeli, perbesar sedikit, lalu kenalkan produk sebagai jawabannya.'],
        'alasan' => ['3 alasan', 'Pola DAFTAR ALASAN: "3 alasan kenapa…" lalu tiap alasan = 1 keunggulan dari info brand, bernomor.'],
        'momen' => ['Momen pemakaian', 'Pola MOMEN: ceritakan satu momen / rutinitas sehari-hari saat produk dipakai (tanpa testimoni karangan), keunggulan muncul di tengah cerita.'],
        'tanya' => ['Pertanyaan', 'Pola PERTANYAAN: buka dengan pertanyaan yang langsung kena ke target pembeli, jawab dengan keunggulan produk satu per satu.'],
    ],
];

/** Pilih struktur untuk versi berikutnya: versi pertama = bawaan, berikutnya struktur acak yang belum dipakai (habis = ulang dari awal). */
function nar_pick_struct(array $c, string $group): array
{
    $vs = $c['variants'] ?? [];
    if (!$vs) {
        return ['base', '', ''];
    }
    $pool = NAR_STRUCTS[$group];
    $used = array_column($vs, 'struct');
    $free = array_diff(array_keys($pool), $used) ?: array_diff(array_keys($pool), [end($used)]) ?: array_keys($pool);
    $k = $free[array_rand($free)];
    return [$k, $pool[$k][0], $pool[$k][1]];
}

function nar_script(array $c, array $set, callable $stage, string $cancelFlag, array $research = [], array $assets = []): array
{
    // Bahan dari user (poster / foto / video): wajib dinarasikan & ditampilkan. Isinya dari keterangan user + yang terlihat di gambar.
    $ua = '';
    $uaParts = [];
    foreach ($assets as $i => $a) {
        $ua .= 'U' . ($i + 1) . ' (' . ($a['kind'] === 'video' ? 'video' : 'gambar / poster') . ', file "' . $a['name'] . '")'
            . ($a['note'] !== '' ? ': keterangan dari user: "' . $a['note'] . '"' : ': tanpa keterangan, pakai hanya yang jelas terlihat di gambarnya') . "\n";
        if (is_file($a['thumb'] ?? '')) {
            $uaParts[] = ['text' => 'Gambar U' . ($i + 1) . ':'];
            $uaParts[] = ['inlineData' => ['mimeType' => 'image/jpeg', 'data' => base64_encode((string) file_get_contents($a['thumb']))]];
        }
    }
    require_once __DIR__ . '/gemini.php';
    $words = (int) round($set['dur'] * ART_WPS);
    $lang = $set['lang'] === 'en' ? 'English' : 'Bahasa Indonesia santai ala kreator konten (pakai "kamu")';
    $brand = nar_brand_clean(($c['brand'] ?? null) ? ['on' => 1] + $c['brand'] : null);
    $steps = !empty(nar_style($set['style'] ?? '')['steps']) || ($set['visual'] ?? '') === 'anim';   // style Penjelasan Langkah / Clip animasi
    // Versi lain: struktur baru + naskah versi sebelumnya dilampirkan supaya AI tidak mengulang kalimat / urutan yang sama
    [$struct, $structLabel, $structRule] = nar_pick_struct($c, $brand ? 'brand' : ($steps ? 'steps' : 'story'));
    $prevTxt = '';
    foreach (array_slice($c['variants'] ?? [], -3) as $v) {
        $lines = array_column($v['script'] ?? [], 'text');
        $prevTxt .= '- (headline "' . ($v['headline'] ?? '') . '"): ' . mb_substr(implode(' ', $lines), 0, 900) . "\n";
    }
    $isNew = $struct !== 'base';
    $prompt = ($brand
        ? 'Kamu adalah penulis naskah video jualan pendek faceless untuk TikTok Shop / Reels (voice over + footage + foto / video produk dari brand). '
          . nar_brand_brief($brand, $set['lang']) . nar_brand_rules($brand, $set['lang'])
          . "Larangan jualan: jangan mengarang klaim (khasiat, hasil, testimoni, angka, sertifikasi, \"paling\", \"100%\", \"menyembuhkan\") yang tidak ada di fakta; "
          . "jangan menyebut / menjelekkan brand lain; jangan mengarang promo, diskon, stok, atau batas waktu.\n"
        : "Kamu adalah penulis naskah video pendek faceless bergaya narasi dokumenter (voice over + potongan footage dari YouTube). ")
        . "Buat SATU naskah voice over ± {$set['dur']} detik (± $words kata total, jangan lebih dari " . (int) ($words * 1.12) . " kata) dalam $lang.\n\n"
        . "Topik: \"{$c['topic']}\"\n"
        . ($isNew
            ? "Judul / hook yang dipilih user (pakai sebagai ARAH topik saja, JANGAN dipakai lagi sebagai kalimat pembuka): \"{$c['title']}\"\n"
            : "Judul / hook yang dipilih user (pakai sebagai arah utama & kalimat pembuka): \"{$c['title']}\"\n")
        . ($research ? "\n" . nar_facts_text($research) . "\n\n" : '')
        . ($set['note'] !== '' ? "Arahan tambahan dari user: {$set['note']}\n" : '')
        . ($ua !== '' ? "\nBAHAN DARI USER (wajib dipakai, gambarnya terlampir di bawah):\n$ua"
            . "- Setiap bahan U WAJIB tampil di tepat satu scene: isi asset = \"U1\" dst. (scene lain asset = \"\"). Kalimat scene itu membahas isi bahannya "
            . "(mis. poster acara → nama acara, tanggal, tempat yang tertulis di poster / keterangan user), disisipkan di bagian cerita yang paling nyambung. "
            . "Isi bahan user boleh dipakai sebagai fakta (facts = []), tapi JANGAN menambah detail yang tidak tertulis di keterangan / tidak terlihat jelas di gambar. "
            . "Scene bahan user: callout kosong.\n" : '')
        . ($isNew
            ? "\nINI VERSI BARU dari video yang sudah pernah dibuat. Naskah versi sebelumnya:\n$prevTxt"
              . "Versi baru WAJIB benar-benar berbeda: hook baru dengan sudut lain, urutan cerita lain, kalimat yang tidak mirip versi sebelumnya, "
              . "dan kalau faktanya cukup, angkat fakta yang tadi tidak / jarang dipakai. Fakta yang sama tetap boleh dipakai asal disampaikan dengan cara lain. "
              . "Headline & judul posting juga harus beda.\n"
              . "STRUKTUR VERSI INI (wajib diikuti): $structRule\n"
            : '')
        . "\nAturan naskah:\n"
        . ($isNew
            ? "- Scene pertama = hook 1 kalimat pendek (maks. 14 kata) sesuai struktur versi ini, beda dari pembuka versi sebelumnya.\n"
            : "- Scene pertama = hook 1 kalimat pendek (maks. 14 kata) sesuai judul yang dipilih.\n")
        . '- ' . max(8, (int) round($set['dur'] / 4)) . '–' . max(14, (int) round($set['dur'] / 2.6)) .  ' scene. Tiap scene 1–2 kalimat pendek yang enak diucapkan. '
        . ($brand ? 'Alur mengikuti FORMAT ' . ($brand['sell'] === 'hard' ? 'HARD' : 'SOFT') . ' SELLING di atas; scene terakhir = ajakan "' . nar_brand_cta($brand, $set['lang']) . "\".\n"
            . "- Fakta produk bersumber \"info brand\" adalah isian brand sendiri dan boleh dipakai apa adanya. Kalimat masalah / situasi umum target pembeli "
            . "(tanpa klaim produk) dan ajakan membeli boleh tanpa nomor fakta (facts = []).\n"
            : ($steps
                ? "Alur PENJELASAN LANGKAH (explainer): hook paradoks / pertanyaan (\"Dulu laut, kok sekarang jadi kota?\") → konteks singkat (tempat, tahun) "
                  . "→ satu scene pengantar yang menyebut jumlah langkah (\"Ada 5 langkah.\") → langkah 1 sampai N berurutan → twist / fakta yang tidak disangka "
                  . "→ sisi lain / dampak kalau ada di fakta → kesimpulan 1 kalimat + pertanyaan ajakan (\"Mau dibedah proyek apa lagi? Follow…\").\n"
                  . "- Langkah: 3–7 langkah (sesuai fakta & durasi), tiap langkah 1–4 scene. Scene pertama tiap langkah DIBUKA dengan nomor + kata kerja "
                  . "singkat (\"Satu, periksa dasar laut.\" / \"Dua, cari pasir.\"). Tiap langkah: 1 fakta konkret (angka / ukuran / alat) + kalau bisa 1 analogi "
                  . "sehari-hari yang gampang dibayangkan (\"kayak bubur\", \"kayak menekan spons\"). Analogi boleh tanpa nomor fakta asal tidak menambah klaim.\n"
                  . "- steps: daftar nama langkah sesuai urutan, tiap nama 1–2 kata (mis. [\"Periksa\", \"Cari pasir\", \"Urug\"]). step di tiap scene: nomor "
                  . "langkah (1..N) untuk scene yang membahas langkah itu, 0 untuk scene di luar langkah (hook, konteks, pengantar, twist, penutup).\n"
                  . "- label: keterangan singkat di layar (maks. 4 kata, huruf kecil) untuk benda / istilah yang sedang dijelaskan (mis. \"lempung sangat lunak\", "
                  . "\"sumber pasir: Banten\"); kosongkan kalau tidak perlu. callout khusus angka besar (mis. \"400 pelat\", \"30 cm\", \"sejak 2012\").\n"
                : ($isNew ? "Alur mengikuti STRUKTUR VERSI INI di atas.\n"
                    : "Alur bercerita: hook → konteks → fakta / kejadian inti → twist / dampak → penutup dengan ajakan ringan (komentar / simpan / follow).\n")))
        . "- WAJIB BERDASARKAN FAKTA: setiap kalimat yang menyatakan sesuatu (kejadian, nama, angka, tanggal, tempat, sebab, akibat, motif, vonis) HARUS "
        . "didukung fakta bernomor di atas, dan tulis nomornya di facts (mis. [3, 4]). Jangan menambah detail apa pun yang tidak ada di fakta: tidak ada adegan "
        . "rekaan, dialog / kutipan karangan, isi pikiran / perasaan tokoh, suasana yang tidak tercatat (\"bau menyengat\", \"warga ketakutan\"), atau "
        . "kesimpulan sendiri. Boleh menyederhanakan bahasa, tapi maknanya tetap sama dengan fakta. Hook, pertanyaan retoris, dan ajakan penutup boleh tanpa "
        . "nomor fakta asal tidak memuat klaim baru (facts = []).\n"
        . "- Kalau fakta tidak cukup untuk durasi di atas, buat naskah LEBIH PENDEK. Jangan pernah mengisi kekurangan dengan karangan.\n"
        . "- Untuk kasus kriminal / tragedi: tulis dengan hormat pada korban, tanpa detail kekerasan yang berlebihan.\n"
        . "- Tulis supaya dibacakan suara AI: tanpa emoji, tagar, simbol; angka boleh digit.\n"
        . "- visual: gambaran footage yang PERSIS menggambarkan makna utama kalimat itu dalam konteks topik, dalam English, konkret & bisa difilmkan: "
        . "sebut subjek nyata + aksinya + tempatnya. Kata kiasan diterjemahkan ke gambar aslinya (mis. \"pasukan bebek dikerahkan\" → \"thousands of ducks running "
        . "together in a dense flock across farmland in China\", BUKAN tentara / pesawat; \"wabah belalang\" → \"dense locust swarm flying over crop fields\"). "
        . "Jangan meminta wajah orang yang sedang bicara ke kamera, grafik, atau teks.\n"
        . "- query: kata kunci pencarian YouTube (3–6 kata) berisi subjek nyata + konteks topik (mis. \"China ducks eat locusts\", BUKAN \"duck army\" saja "
        . "yang bisa menghasilkan meme / game). Pakai bahasa yang dipakai liputan aslinya: topik / peristiwa di Indonesia → Bahasa Indonesia "
        . "(mis. \"garis polisi rumah Bekasi\"), selain itu English. query2: kata kunci b-roll / stock footage umum untuk visual yang sama TANPA nama peristiwa / negara "
        . "(mis. \"locust swarm close up\", \"flock of ducks running field\", \"aerial farmland drought\"), supaya footage lebih bervariasi.\n"
        . "- search: 2–3 kata kunci pencarian YouTube untuk liputan berita / dokumenter utama tentang topik ini secara keseluruhan "
        . "(sumber footage paling relevan, mis. \"China duck army locust Xinjiang news\"). Topik / peristiwa di Indonesia: Bahasa Indonesia, sebut nama kasus / "
        . "tempat + kata \"berita\" / \"liputan\" (mis. \"kasus pembunuhan Subang berita\"), supaya yang ketemu liputan TV Indonesia, bukan kasus luar negeri.\n"
        . ($brand ? "- Mode jualan: visual / query / query2 menggambarkan situasi & suasana (orang memakai / membutuhkan produk sejenis, b-roll gaya hidup), "
            . "TANPA nama brand lain. Foto / video produk asli datang dari bahan user (U) kalau ada.\n" : '')
        . "- callout: teks layar sangat singkat (maks. 4 kata) untuk angka / poin penting scene itu; kosongkan kalau tidak perlu. Jangan isi callout di scene pertama.\n"
        . "- headline: teks besar di layar saat hook (maks. 60 karakter, boleh sama dengan judul).\n"
        . "- title: judul posting (maks. 70 karakter); caption: 1–3 kalimat" . ($brand ? ' (akhiri dengan ajakan "' . nar_brand_cta($brand, $set['lang']) . '")' : '')
        . "; hashtags: 4–8 tanpa spasi.\n"
        . "- tone: nada baca voice over yang cocok.";
    $schema = ['type' => 'OBJECT', 'properties' => [
        'title' => ['type' => 'STRING'], 'headline' => ['type' => 'STRING'], 'caption' => ['type' => 'STRING'],
        'hashtags' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING']],
        'search' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING']],
        'tone' => ['type' => 'STRING', 'enum' => array_values(array_diff(array_keys(TTS_STYLES), ['auto', 'whispers']))],
        'scenes' => ['type' => 'ARRAY', 'items' => ['type' => 'OBJECT', 'properties' => [
            'text' => ['type' => 'STRING'], 'visual' => ['type' => 'STRING'], 'query' => ['type' => 'STRING'], 'query2' => ['type' => 'STRING'],
            'callout' => ['type' => 'STRING'], 'facts' => ['type' => 'ARRAY', 'items' => ['type' => 'INTEGER']], 'asset' => ['type' => 'STRING'],
        ], 'required' => ['text', 'visual', 'query', 'query2', 'callout', 'facts', 'asset']]],
    ], 'required' => ['title', 'headline', 'caption', 'hashtags', 'search', 'tone', 'scenes']];
    if ($steps) {
        $schema['properties']['steps'] = ['type' => 'ARRAY', 'items' => ['type' => 'STRING']];
        $schema['required'][] = 'steps';
        $schema['properties']['scenes']['items']['properties'] += ['step' => ['type' => 'INTEGER'], 'label' => ['type' => 'STRING']];
        array_push($schema['properties']['scenes']['items']['required'], 'step', 'label');
    }
    $stage('Menulis naskah narasi…', 4);
    [$s] = gemini_generate([['text' => $prompt], ...$uaParts], $schema, $cancelFlag, fn($x) => $stage('Naskah: ' . $x, 4), $isNew ? 0.95 : 0.7);
    $scenes = [];
    $usedU = [];
    foreach ($s['scenes'] ?? [] as $k => $sc) {
        $text = trim(preg_replace('/\s+/u', ' ', (string) ($sc['text'] ?? '')));
        if ($text === '') {
            continue;
        }
        $q = trim(mb_substr((string) ($sc['query'] ?? ''), 0, 90));
        $scenes[] = ['text' => $text, 'visual' => mb_substr(trim((string) ($sc['visual'] ?? '')), 0, 200),
            'query' => $q !== '' ? $q : mb_substr($c['topic'], 0, 80), 'query2' => trim(mb_substr((string) ($sc['query2'] ?? ''), 0, 90)),
            'callout' => $k > 0 ? mb_substr(trim((string) ($sc['callout'] ?? '')), 0, 30) : '',
            'facts' => array_values(array_filter(array_map('intval', (array) ($sc['facts'] ?? [])), fn($n) => $n >= 1 && $n <= count($research['facts'] ?? []))),
            'asset' => ''];
        if ($steps) {
            $scenes[count($scenes) - 1]['step'] = max(0, min(7, (int) ($sc['step'] ?? 0)));
            $scenes[count($scenes) - 1]['label'] = $k > 0 ? mb_substr(trim((string) ($sc['label'] ?? '')), 0, 34) : '';
        }
        // Bahan user: "U2" → aid (sekali per bahan)
        if (preg_match('/^U(\d+)$/i', trim((string) ($sc['asset'] ?? '')), $m) && isset($assets[$m[1] - 1]) && !isset($usedU[$m[1]])) {
            $usedU[$m[1]] = true;
            $scenes[count($scenes) - 1]['asset'] = $assets[$m[1] - 1]['aid'];
            $scenes[count($scenes) - 1]['callout'] = '';
        }
    }
    if ($research) {
        $stage('Mengecek fakta naskah…', 8);
        $scenes = nar_factcheck($scenes, $research, $set['lang'], (bool) $brand);
    }
    if (count($scenes) < 3) {
        throw new RuntimeException('AI gagal menyusun naskah. Coba lagi.');
    }
    $s['scenes'] = $scenes;
    if ($steps) {
        // Nama langkah: 1–2 kata; nomor langkah di scene yang tidak ada di daftar = 0. Kurang dari 2 langkah = tanpa penanda langkah.
        $s['steps'] = array_values(array_slice(array_filter(array_map(fn($x) => mb_substr(trim(preg_replace('/\s+/u', ' ', (string) $x)), 0, 18),
            (array) ($s['steps'] ?? []))), 0, 7));
        foreach ($s['scenes'] as &$x) {
            if (($x['step'] ?? 0) > count($s['steps'])) {
                $x['step'] = 0;
            }
        }
        unset($x);
        if (count($s['steps']) < 2) {
            $s['steps'] = [];
        }
    }
    $s['search'] = array_values(array_filter(array_map(fn($q) => trim(mb_substr((string) $q, 0, 90)), array_slice((array) ($s['search'] ?? []), 0, 3))));
    $s['struct'] = $struct;
    $s['struct_label'] = $structLabel;
    return $s;
}

/**
 * Cek fakta naskah: tiap kalimat dibandingkan dengan daftar fakta riset. Kalimat yang memuat klaim tidak didukung fakta diperbaiki
 * (dibuat sesuai fakta) atau dibuang. AI gagal dipanggil = naskah ditolak (lebih baik gagal daripada menayangkan karangan).
 */
function nar_factcheck(array $scenes, array $research, string $lang, bool $brand = false): array
{
    $list = [];
    foreach ($scenes as $k => $sc) {
        $list[] = 'S' . ($k + 1) . ': "' . $sc['text'] . '"';
    }
    $prompt = nar_facts_text($research) . "\n\nNaskah voice over:\n" . implode("\n", $list) . "\n\n"
        . 'Kamu pemeriksa fakta yang ketat. Untuk tiap kalimat S, tentukan apakah SEMUA klaimnya (kejadian, nama, angka, tanggal, tempat, sebab, motif, suasana, '
        . 'perasaan / pikiran tokoh, kutipan) didukung fakta di atas. Hook / pertanyaan retoris / ajakan komentar tanpa klaim baru = didukung, '
        . ($brand ? 'ajakan membeli / klik keranjang / link di bio dan kalimat masalah sehari-hari target pembeli tanpa klaim produk juga = didukung, '
            . 'tapi klaim produk (khasiat, hasil, harga, promo, testimoni) harus ada di fakta, '
            : '')
        . 'tapi angka / nama / tahun di kalimat mana pun (termasuk hook) harus persis sesuai fakta (mis. fakta "30.000 hingga hampir 100.000" tidak boleh '
        . 'ditulis "100.000"). '
        . 'Untuk kalimat yang ada klaim tidak didukung: action = "fix" dengan text = kalimat pengganti yang HANYA memakai fakta di atas (gaya bahasa sama, '
        . 'panjang mirip), atau action = "drop" kalau tidak bisa diperbaiki. Kalimat yang sudah benar: action = "keep". Bahasa: '
        . ($lang === 'en' ? 'English' : 'Bahasa Indonesia') . '.';
    $schema = ['type' => 'OBJECT', 'properties' => ['checks' => ['type' => 'ARRAY', 'items' => ['type' => 'OBJECT', 'properties' => [
        's' => ['type' => 'INTEGER'], 'action' => ['type' => 'STRING', 'enum' => ['keep', 'fix', 'drop']], 'text' => ['type' => 'STRING'],
    ], 'required' => ['s', 'action', 'text']]]], 'required' => ['checks']];
    $r = null;
    for ($try = 0; $try < 2 && !$r; $try++) {
        try {
            [$r] = gemini_generate([['text' => $prompt]], $schema, '', null, 0.1, 'low');   // cek fakta: berpikir singkat (hemat token)
        } catch (Throwable $e) {
            $r = null;
        }
    }
    if (!is_array($r) || !isset($r['checks'])) {
        throw new RuntimeException('Pengecekan fakta naskah gagal (AI sibuk). Coba lagi sebentar.');
    }
    foreach ((array) $r['checks'] as $x) {
        $k = (int) ($x['s'] ?? 0) - 1;
        if (!isset($scenes[$k]) || !empty($scenes[$k]['asset'])) {
            continue;   // kalimat bahan user: isinya dari user sendiri (tidak ada di riset Google)
        }
        $t = trim(preg_replace('/\s+/u', ' ', (string) ($x['text'] ?? '')));
        if (($x['action'] ?? '') === 'drop' || ($x['action'] ?? '') === 'fix' && $t === '') {
            $scenes[$k]['drop'] = true;
        } elseif (($x['action'] ?? '') === 'fix') {
            $scenes[$k]['text'] = $t;
            $scenes[$k]['fixed'] = true;
        }
    }
    return array_values(array_filter($scenes, fn($sc) => empty($sc['drop'])));
}

/**
 * Saring kandidat dari judul / channel sebelum ditonton (hemat waktu & biaya): buang meme, game, tutorial yang tidak berhubungan, dsb.
 * Hasil: kandidat yang relevan, urut dari paling relevan. Gagal (AI sibuk) = semua kandidat dipakai.
 */
function nar_filter_cands(string $topic, array $scenes, array $cands): array
{
    $list = [];
    foreach (array_values($cands) as $i => $v) {
        $list[] = 'V' . ($i + 1) . ': "' . $v['title'] . '" · ' . $v['channel'] . ' · ' . (int) $v['dur'] . ' dtk';
    }
    $prompt = "Saya mencari footage nyata (liputan berita, dokumenter, b-roll) untuk video narasi tentang: \"$topic\".\n"
        . 'Visual yang dibutuhkan: ' . implode('; ', array_unique(array_column($scenes, 'visual'))) . "\n\n"
        . "Kandidat video YouTube:\n" . implode("\n", $list) . "\n\n"
        . 'Beri skor relevansi 0–10 untuk tiap kandidat: kemungkinan video ini berisi footage nyata yang sesuai topik & visual di atas. '
        . 'Skor rendah (≤3) untuk meme, edit lagu, game / animasi / CGI, tutorial berkebun / hal lain yang hanya kebetulan memakai kata yang sama, '
        . 'video yang isinya orang bicara ke kamera, slideshow gambar AI / ilustrasi diam dengan teks, atau liputan kasus / peristiwa LAIN yang spesifik '
        . '(mis. kasus kriminal negara lain, bodycam polisi luar negeri) yang identitasnya terlihat di gambar. '
        . 'Stock footage / b-roll umum yang memperlihatkan visual di atas tanpa identitas peristiwa lain (mis. garis polisi, rumah di malam hari, '
        . 'jalanan kota) tetap relevan: skor 6–7.'
        . (nar_safe() ? "\nPENTING (hak cipta): semua kandidat berlabel Creative Commons, tapi banyak yang sebenarnya REUPLOAD materi milik orang lain. "
            . 'Beri skor 0 untuk video yang kemungkinan besar berisi rekaman milik pihak lain: highlight / gol / cuplikan pertandingan liga atau turnamen '
            . 'olahraga (siaran resmi), kompilasi "best of / top 10 / skills", potongan acara TV / film / musik / konser, atau rekaman berita dari stasiun TV '
            . 'yang BUKAN pemilik channel. Pertahankan hanya video yang tampak rekaman asli pemilik channel itu sendiri (mis. channel resmi kantor berita / '
            . 'TV yang memang merilis dengan lisensi CC, rekaman sendiri, vlog lapangan, dokumentasi pribadi, stock / b-roll).' : '');
    $r = gemini_quick($prompt, ['type' => 'OBJECT', 'properties' => ['scores' => ['type' => 'ARRAY', 'items' => ['type' => 'OBJECT',
        'properties' => ['v' => ['type' => 'INTEGER'], 'score' => ['type' => 'NUMBER']], 'required' => ['v', 'score']]]], 'required' => ['scores']]);
    if (!$r) {
        return nar_safe() ? [] : $cands; // mode aman: tanpa penyaringan reupload, footage YouTube tidak dipakai
    }
    $vals = array_values($cands);
    $sc = [];
    foreach ((array) $r['scores'] as $x) {
        if (isset($vals[(int) $x['v'] - 1])) {
            $sc[$vals[(int) $x['v'] - 1]['id']] = (float) $x['score'];
        }
    }
    $keep = array_filter($cands, fn($v) => ($sc[$v['id']] ?? 5) >= 5);
    uasort($keep, fn($a, $b) => ($sc[$b['id']] ?? 5) <=> ($sc[$a['id']] ?? 5));
    return $keep ?: (nar_safe() ? [] : $cands);
}

/* ---------- Cari & tonton footage YouTube ---------- */

/** Hasil pencarian YouTube (tanpa unduh): [[id, title, dur, channel], …], video live / terlalu pendek / terlalu panjang dibuang. */
/**
 * Video hasil vertikal (9:16)? Menentukan resolusi footage yang diunduh: untuk 9:16 footage landscape dipotong bagian tengahnya,
 * jadi sumbernya harus lebih tajam (s.d. 4K) supaya potongannya tetap ±1080 px lebar dan tidak diperbesar (burik).
 */
function nar_vertical(?bool $set = null): bool
{
    static $v = false;
    if ($set !== null) {
        $v = $set;
    }
    return $v;
}

/** Mode aman hak cipta untuk build yang sedang berjalan (lihat nar_settings_clean 'safe'). */
function nar_safe(?bool $set = null): bool
{
    static $v = false;
    if ($set !== null) {
        $v = $set;
    }
    return $v;
}

/**
 * Lisensi video YouTube (dibaca per video, paralel): [id => true kalau Creative Commons]. Dipakai di mode aman hak cipta untuk
 * memastikan filter Creative Commons pencarian YouTube benar-benar sesuai.
 */
function nar_cc_check(array $ids): array
{
    require_once __DIR__ . '/bahan_lib.php';
    $cmds = [];
    foreach ($ids as $id) {
        $cmds[$id] = ytdlp_cmd() . ' --skip-download --no-warnings --socket-timeout 15 --print "%(license)s" -- ' . sh_arg("https://www.youtube.com/watch?v=$id");
    }
    $out = [];
    foreach (array_chunk($cmds, 8, true) as $chunk) {
        foreach (bh_parallel($chunk, 45) as $id => $txt) {
            $out[$id] = stripos((string) $txt, 'creative commons') !== false;
        }
    }
    return $out;
}

/**
 * run() untuk pencarian / baca info YouTube yang boleh lambat: kalau waktu habis dicoba lagi dengan batas lebih panjang,
 * dan kalau tetap habis hasilnya dianggap kosong (pencarian lain jalan terus) — job tidak gagal hanya karena YouTube lambat.
 * Batas tetap ada supaya job tidak menggantung selamanya kalau koneksi benar-benar putus. Batal (Cancelled) tetap diteruskan.
 */
function nar_run_patient(string $cmd, string $cancelFlag, array $limits = [120, 300]): array
{
    foreach ($limits as $i => $sec) {
        try {
            return run($cmd, fn() => null, $cancelFlag, $sec);
        } catch (Cancelled $e) {
            throw $e;
        } catch (RuntimeException $e) {
            if (!str_starts_with($e->getMessage(), 'Waktu habis')) {
                throw $e;
            }
        }
    }
    return [124, []];
}

/** $shorts = hanya YouTube Shorts (video vertikal asli, untuk hasil 9:16). */
function nar_search(string $query, int $n, string $cancelFlag, bool $shorts = false): array
{
    // Filter "Shorts" di pencarian YouTube (sp=EgIQCQ==); ytsearch biasa hampir tidak pernah memberi Shorts.
    // Mode aman hak cipta: filter "Creative Commons" YouTube (hanya video yang pemiliknya mengizinkan dipakai ulang).
    if (nar_safe()) {
        $sp = rawurlencode(base64_encode("\x12\x04\x10" . ($shorts ? "\x09" : "\x01") . "\x30\x01"));
        $src = 'https://www.youtube.com/results?search_query=' . rawurlencode($query) . "&sp=$sp";
    } else {
        $src = $shorts ? 'https://www.youtube.com/results?search_query=' . rawurlencode($query) . '&sp=EgIQCQ%253D%253D' : "ytsearch$n:$query";
    }
    $byUrl = $shorts || nar_safe();
    [$code, $tail] = nar_run_patient(ytdlp_cmd() . ' --flat-playlist -J --no-warnings --socket-timeout 30' . ($byUrl ? " --playlist-end $n" : '') . ' -- ' . sh_arg($src),
        $cancelFlag);
    $d = json_decode(implode("\n", $tail), true);
    if ($code !== 0 || !is_array($d)) {
        return [];
    }
    $out = [];
    foreach ($d['entries'] ?? [] as $e) {
        $dur = (float) ($e['duration'] ?? 0);
        if (!preg_match('/^[\w-]{11}$/', (string) ($e['id'] ?? '')) || $dur < 8 || $dur > 3 * 3600 || !empty($e['live_status']) && $e['live_status'] !== 'not_live' && $e['live_status'] !== 'was_live') {
            continue;
        }
        $out[] = ['id' => $e['id'], 'title' => mb_substr((string) ($e['title'] ?? ''), 0, 120), 'dur' => $dur, 'channel' => mb_substr((string) ($e['channel'] ?? $e['uploader'] ?? ''), 0, 80)]
            + (nar_safe() ? ['cc' => true] : [])
            + ($shorts || str_contains((string) ($e['url'] ?? ''), '/shorts/') ? ['vertical' => true] : []);
    }
    return $out;
}

/** Panggilan Gemini dengan video YouTube (resolusi rendah, 1 frame/detik, maks. NAR_WATCH_MAX detik pertama). */
function nar_gemini_video(string $vid, float $dur, string $prompt, array $schema, string $cancelFlag): ?array
{
    $end = min($dur, NAR_WATCH_MAX);
    $payload = json_encode(['contents' => [['role' => 'user', 'parts' => [
        ['fileData' => ['fileUri' => "https://www.youtube.com/watch?v=$vid"], 'videoMetadata' => ['startOffset' => '0s', 'endOffset' => ((int) ceil($end)) . 's', 'fps' => 0.5]],   // 1 frame / 2 detik: token video ±1/3 lebih hemat
        ['text' => $prompt],
    ]]], 'generationConfig' => ['responseMimeType' => 'application/json', 'responseSchema' => $schema, 'temperature' => 0.2,
        'mediaResolution' => 'MEDIA_RESOLUTION_LOW']], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $blocked = gemini_quota_blocked();
    // Model ringan lebih dulu: menunjuk momen di video cukup akurat, jauh lebih cepat & murah; model lain sebagai cadangan
    foreach (array_unique(['gemini-3.1-flash-lite', ...GEMINI_MODELS]) as $model) {
        if (isset($blocked[$model])) {
            continue;
        }
        for ($try = 0; $try < 2; $try++) {
            try {
                [$code, $body] = gemini_http('POST', GEMINI_BASE . "/v1beta/models/$model:generateContent", ['Content-Type: application/json'], $payload, $cancelFlag, 90);
            } catch (Cancelled $e) {
                throw $e;
            } catch (Throwable $e) {
                return null;   // macet / timeout: video ini dilewati (jangan menahan pembuatan video)
            }
            $res = json_decode($body, true);
            if ($code === 200) {
                $text = '';
                foreach ($res['candidates'][0]['content']['parts'] ?? [] as $p) {
                    $text .= empty($p['thought']) ? ($p['text'] ?? '') : '';
                }
                $data = json_decode($text, true);
                if (is_array($data)) {
                    return $data;
                }
                continue;
            }
            if ($code === 429) {
                [$daily, $wait] = gemini_429_info($res);
                if ($daily) {
                    gemini_quota_block($model, time() + max(3600, $wait ?: 86400));
                    break;
                }
                sleep(min(20, max(3, $wait)));
                continue;
            }
            if ($code === 400 || $code === 403 || $code === 404) {
                // Video tidak bisa ditonton (privat / dibatasi umur / model tidak mendukung): coba model lain sekali, lalu lewati
                if (preg_match('/video|youtube|file/i', (string) ($res['error']['message'] ?? ''))) {
                    return null;
                }
                break;
            }
            if (!in_array($code, [500, 503, 504], true)) {
                break;
            }
            sleep(3);
        }
    }
    return null;
}

/**
 * AI menonton satu kandidat & menunjuk momen yang cocok untuk tiap adegan yang membutuhkan footage.
 * Hasil: [['scene' => idx, 'start', 'end', 'score' (1–10), 'clean' (bebas teks besar / watermark / orang bicara ke kamera)], …]
 */
function nar_watch(array $v, array $scenes, array $need, string $cancelFlag, string $topic = ''): array
{
    $list = [];
    foreach ($scenes as $k => $s) {
        $list[] = 'Adegan ' . ($k + 1) . " · narasi: \"{$s['text']}\" · visual yang dibutuhkan: {$s['visual']}";
    }
    $prompt = "Ini video YouTube \"{$v['title']}\" (channel {$v['channel']}). Saya merakit video narasi tentang \"$topic\" dari potongan footage, "
        . 'tiap potongan ± ' . number_format(max($need), 1) . " detik.\n"
        . "Adegan yang butuh footage:\n" . implode("\n", $list) . "\n\n"
        . "Cara menilai: pahami MAKNA UTAMA kalimat narasi dalam konteks topik, bukan sekadar kata yang mirip. Subjek & aksi di layar harus sama dengan "
        . "yang dimaksud narasi (mis. \"pasukan bebek dikerahkan\" = gerombolan bebek sungguhan yang bergerak / berlari bersama; tentara, pesawat, game, "
        . "atau kartun = skor ≤2). Footage yang subjeknya benar tapi kurang spesifik = skor 5–6; subjek, aksi & suasana cocok = 8–10. "
        . nar_topic_rule($topic) . "\n\n"
        . "Untuk tiap adegan yang punya momen cocok di video ini, beri hingga 3 momen BERBEDA (shot yang tidak sama): scene = nomor adegan (angka saja, mis. 3), "
        . "start & end = timestamp video yang sebenarnya dalam format MM:SS (satu shot utuh tanpa pergantian kamera kalau bisa, minimal sepanjang "
        . "durasi yang dibutuhkan bila memungkinkan), skor kecocokan 1–10 "
        . "(10 = persis seperti gambaran), dan clean = true kalau momen itu TIDAK berisi teks / subtitle besar yang menempel, watermark / logo besar, "
        . "layar judul, atau orang yang sedang bicara ke kamera. Gambar diam / slideshow gambar AI / ilustrasi, logo / intro channel, dan footage yang jelas "
        . "berasal dari negara / kasus lain padahal narasinya tentang tempat tertentu (seragam polisi, plat nomor, tulisan berbahasa lain) = clean false & skor maks. 4. Lewati adegan yang tidak ada momen cocoknya (jangan dipaksakan). "
        . 'Jangan memberi waktu di luar durasi video.'
        . (!empty($v['vertical']) ? ' Ini video vertikal (Shorts): kalau gambarnya sebenarnya video landscape kecil yang ditempel di template vertikal '
            . '(latar blur / garis hitam / blok judul & teks di atas-bawah), clean = false.' : '');
    $schema = ['type' => 'OBJECT', 'properties' => ['moments' => ['type' => 'ARRAY', 'items' => ['type' => 'OBJECT', 'properties' => [
        // Timestamp sebagai teks MM:SS: angka detik dari AI cenderung meleset (dites: ±1,4× lebih besar), MM:SS akurat
        'scene' => ['type' => 'INTEGER'], 'start' => ['type' => 'STRING'], 'end' => ['type' => 'STRING'], 'score' => ['type' => 'NUMBER'],
        'clean' => ['type' => 'BOOLEAN'],
    ], 'required' => ['scene', 'start', 'end', 'score', 'clean']]]], 'required' => ['moments']];
    $r = nar_gemini_video($v['id'], $v['dur'], $prompt, $schema, $cancelFlag);
    $limit = min($v['dur'], NAR_WATCH_MAX) - 0.5;
    $out = [];
    foreach ((array) ($r['moments'] ?? []) as $m) {
        $k = (int) ($m['scene'] ?? 0) - 1;
        $a = nar_ts($m['start'] ?? '');
        $b = nar_ts($m['end'] ?? '');
        if (!isset($scenes[$k]) || $a < 0 || $a >= $limit || $b <= $a) {
            continue;   // waktu di luar video (AI keliru): dibuang
        }
        $out[] = ['scene' => $k, 'vid' => $v['id'], 'start' => round($a, 2), 'end' => round(min($b, $limit + 0.5), 2),
            'score' => max(1, min(10, (float) ($m['score'] ?? 0))), 'clean' => !empty($m['clean'])]
            + (!empty($v['vertical']) ? ['vertical' => true] : []);
    }
    return $out;
}

/** Timestamp "MM:SS" / "H:MM:SS" / "SS(.s)" → detik; -1 kalau tidak terbaca. */
function nar_ts($v): float
{
    if (is_int($v) || is_float($v)) {
        return (float) $v;
    }
    $p = array_map('trim', explode(':', trim((string) $v)));
    if (!$p || array_filter($p, fn($x) => !is_numeric($x))) {
        return -1;
    }
    $t = 0.0;
    foreach ($p as $x) {
        $t = $t * 60 + (float) $x;
    }
    return $t;
}

/**
 * Pilih momen untuk tiap slot potongan (satu adegan bisa 1–3 slot): nilai = skor kecocokan (+ bonus bersih dari teks besar),
 * bagian video yang sama tidak dipakai dua kali, slot berturut-turut diusahakan dari video berbeda, slot dengan pilihan paling
 * sedikit diisi lebih dulu. Slot tanpa momen cocok: momen relevan adegan tetangga, lalu lanjutan footage relevan yang sudah dipakai.
 * $slots = [['scene' => idx, 'need' => detik], …]. Hasil: [slot => momen + ['fallback' => bool]].
 */
/**
 * Pengaman nama: [scene => fn(momen) => bentrok?]. Kalimat yang menyebut nama (orang / klub / acara) tidak boleh memakai footage yang judulnya
 * menyebut nama LAIN dari naskah tanpa satu pun nama kalimat itu (mis. kalimat David Raya ≠ video "Unai Simón wins …"). AI penilai gambar tidak bisa
 * membedakan orang mirip (dua kiper Spanyol), jadi judul videonya yang dipakai.
 */
function nar_name_guard(array $scenes, array $titles): callable
{
    $norm = fn(string $w) => strtolower(preg_replace('/[^a-z0-9]/i', '', (string) @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $w)));
    $caps = function (string $t) use ($norm): array {
        preg_match_all('/(?<![\p{L}\p{N}])\p{Lu}[\p{L}\'’.-]{2,}/u', $t, $m);
        return array_values(array_unique(array_filter(array_map($norm, $m[0]), fn($w) => strlen($w) >= 4)));
    };
    $per = array_values(array_map(fn($sc) => $caps((string) ($sc['text'] ?? '')), $scenes));
    $all = array_flip(array_merge([], ...$per));
    // Nama yang memang muncul di judul footage. Kalimat tanpa nama itu ("Pada 30 Mei, ia menepis …") mewarisi nama kalimat sebelumnya (subjek sama)
    $inTitle = [];
    foreach ($titles as $t) {
        foreach (preg_split('/[^\p{L}\p{N}]+/u', (string) $t) as $w) {
            if (isset($all[$w = $norm($w)])) {
                $inTitle[$w] = true;
            }
        }
    }
    for ($i = 1; $i < count($per); $i++) {
        if (!array_filter($per[$i], fn($w) => isset($inTitle[$w]))) {
            $per[$i] = array_values(array_unique(array_merge($per[$i], array_filter($per[$i - 1], fn($w) => isset($inTitle[$w])))));
        }
    }
    $seen = [];
    return function (array $m, int $scene) use ($per, $all, $titles, $norm, &$seen): bool {
        $own = $per[$scene] ?? [];
        $t = (string) ($titles[$m['vid']] ?? '');
        if (!$own || $t === '') {
            return false;
        }
        $vn = $seen[$m['vid']] ??= array_values(array_unique(array_filter(array_map($norm, preg_split('/[^\p{L}\p{N}]+/u', $t)), fn($w) => isset($all[$w]))));
        return $vn && !array_intersect($vn, $own);
    };
}

function nar_pick(array $moments, array $slots, ?callable $clash = null): array
{
    $clash ??= fn() => false;
    // Hasil 9:16: footage vertikal yang bersih sedikit diutamakan (tampil penuh & tajam, tanpa dipotong)
    $val = fn($m) => $m['score'] + ($m['clean'] ? 1.5 : 0) + (nar_vertical() && !empty($m['vertical']) && $m['clean'] ? 0.75 : 0);
    $used = [];
    $free = function ($m, $len) use (&$used) {
        foreach ($used[$m['vid']] ?? [] as [$a, $b]) {
            if ($m['start'] < $b + 0.3 && $m['start'] + $len > $a - 0.3) {
                return false;
            }
        }
        return true;
    };
    $take = function ($k, $m, $fb) use (&$used, &$pick, $slots) {
        $pick[$k] = $m + ['fallback' => $fb];
        $used[$m['vid']][] = [$m['start'], $m['start'] + $slots[$k]['need']];
    };
    $by = [];
    foreach ($moments as $m) {
        if ($m['score'] >= NAR_MIN_SCORE && empty($m['fb_only']) && !$clash($m, $m['scene'])) {
            $by[$m['scene']][] = $m;
        }
    }
    foreach ($by as &$list) {
        usort($list, fn($x, $y) => $val($y) <=> $val($x));
    }
    unset($list);
    $order = array_keys($slots);
    usort($order, fn($x, $y) => count($by[$slots[$x]['scene']] ?? []) <=> count($by[$slots[$y]['scene']] ?? []) ?: $x <=> $y);
    $pick = [];
    $nearVid = fn($k) => array_filter([$pick[$k - 1]['vid'] ?? null, $pick[$k + 1]['vid'] ?? null]);
    foreach ($order as $k) {
        $cands = array_values(array_filter($by[$slots[$k]['scene']] ?? [], fn($m) => $free($m, $slots[$k]['need'])));
        // Video berbeda dari slot di sebelahnya lebih diutamakan (cut to cut terasa berganti gambar)
        usort($cands, fn($x, $y) => ($val($y) - (in_array($y['vid'], $nearVid($k), true) ? 2 : 0)) <=> ($val($x) - (in_array($x['vid'], $nearVid($k), true) ? 2 : 0)));
        if ($cands) {
            $take($k, $cands[0], false);
        }
    }
    foreach (array_keys($slots) as $k) {
        if (isset($pick[$k])) {
            continue;
        }
        $sc = $slots[$k]['scene'];
        // Momen relevan dari adegan tetangga (konteks yang sama), lalu momen relevan mana saja
        foreach ([[$sc - 1, $sc + 1], null] as $near) {
            $pool = array_filter($moments, fn($m) => $m['score'] >= 6 && ($near === null || in_array($m['scene'], $near, true)) && $free($m, $slots[$k]['need'])
                && !$clash($m, $sc));
            usort($pool, fn($x, $y) => $val($y) <=> $val($x));
            if ($pool) {
                $take($k, reset($pool), true);
                break;
            }
        }
        if (!isset($pick[$k])) {
            // Foto relevan dipakai ulang (bukan di slot sebelahnya, maks. 2×) sebelum menyambung footage yang sudah dipakai
            $cnt = [];
            foreach ($pick as $p) {
                $cnt[$p['vid']] = ($cnt[$p['vid']] ?? 0) + 1;
            }
            $ph = array_filter($moments, fn($m) => !empty($m['photo']) && $m['score'] >= 6 && ($cnt[$m['vid']] ?? 0) < 2
                && !in_array($m['vid'], $nearVid($k), true) && !$clash($m, $sc));
            usort($ph, fn($x, $y) => ($y['score'] + max(0, 3 - abs($y['scene'] - $sc)) - 3 * ($cnt[$y['vid']] ?? 0))
                <=> ($x['score'] + max(0, 3 - abs($x['scene'] - $sc)) - 3 * ($cnt[$x['vid']] ?? 0)));
            if ($ph) {
                $pick[$k] = reset($ph) + ['fallback' => true];
                continue;
            }
        }
        if (!isset($pick[$k])) {
            // Semua momen relevan terpakai: lanjutan sesudah potongan terakhir video paling relevan untuk adegan ini
            $best = ($by[$sc] ?? []) ?: array_filter($moments, fn($m) => $m['score'] >= NAR_MIN_SCORE && !$clash($m, $sc))
                ?: array_filter($moments, fn($m) => $m['score'] >= NAR_MIN_SCORE) ?: $moments;
            usort($best, fn($x, $y) => $val($y) <=> $val($x));
            if ($best) {
                $m = $best[0];
                $m['start'] = round(max(array_map(fn($r) => $r[1], $used[$m['vid']] ?? [[0, $m['start']]])) + 0.4, 2);
                $take($k, $m, true);
            }
        }
    }
    ksort($pick);
    return $pick;
}

/**
 * Aturan relevansi terhadap TOPIK video (dipakai di semua penilaian footage / foto). Mencegah footage yang hanya cocok kata
 * (mis. konferensi pers Reagan untuk kalimat "nama Ronaldo dari Ronald Reagan", vlog wisata untuk "lahir di Funchal") mendapat skor tinggi.
 */
function nar_topic_rule(string $topic): string
{
    return "ATURAN TOPIK: penonton sedang menonton video tentang \"$topic\"; gambar harus terasa bagian dari cerita itu. "
        . "Kalau subjek utamanya tokoh / tim / tempat tertentu, gambar yang memperlihatkan subjek itu sendiri paling diutamakan (8–10). "
        . 'Gambar yang hanya cocok dengan kata yang disebut sekilas di kalimat (tokoh lain, kota, tahun, negara) tanpa memperlihatkan subjek utama: maks. 4. '
        . 'B-roll umum yang tidak jelas hubungannya dengan subjek utama (kota dari udara, vlog jalan-jalan, latihan anak-anak, kerumunan acak): maks. 4, '
        . 'kecuali kalimatnya memang tentang hal umum itu. ';
}

/**
 * Foto pengganti untuk slot yang tidak punya footage layak: foto (Wikimedia / HD) dengan skor ≥ 6 untuk adegan ini, lalu adegan tetangganya,
 * lalu foto subjek terbaik mana saja. Foto yang paling jarang dipakai diutamakan (maks. 2×), tidak sama dengan potongan sebelumnya.
 */
function nar_photo_fallback(array $moments, array $cands, int $scene, array $use, string $prevVid): ?array
{
    $best = null;
    $bestV = -INF;
    foreach ($moments as $x) {
        $cv = $cands[$x['vid']] ?? null;
        if (!$cv || empty($cv['photo']) || !is_file($cv['file'] ?? '') || $x['vid'] === $prevVid || ($use[$x['vid']] ?? 0) >= 2 || $x['score'] < 6) {
            continue;
        }
        $d = abs($x['scene'] - $scene);
        $v = $x['score'] + ($d === 0 ? 4 : ($d === 1 ? 2 : 0)) - 3 * ($use[$x['vid']] ?? 0);
        if ($v > $bestV) {
            [$best, $bestV] = [['vid' => $x['vid'], 'start' => 0.0, 'score' => $x['score']], $v];
        }
    }
    return $best;
}

/**
 * Cek ulang potongan yang sudah diunduh: satu frame tengahnya dinilai AI terhadap makna kalimat narasi (0–10).
 * Skor rendah juga untuk orang bicara ke kamera, teks / grafik besar, atau gambar yang hampir sama dengan potongan sebelumnya.
 * null = tidak bisa dicek (AI sibuk): potongan tetap dipakai.
 */
function nar_verify(string $seg, array $scene, string $topic, string $prevJpg, string $jpg): ?float
{
    $d = (float) cprobe($seg)['duration'];
    sh_exec(sh_arg(FFMPEG) . ' -hide_banner -nostdin -y -loglevel error -ss ' . sprintf('%.2f', max(0.3, $d / 2)) . ' -i ' . sh_arg($seg)
        . ' -frames:v 1 -vf scale=480:-2 -q:v 4 ' . sh_arg($jpg));
    if (!is_file($jpg)) {
        return null;
    }
    $parts = [['inlineData' => ['mimeType' => 'image/jpeg', 'data' => base64_encode((string) file_get_contents($jpg))]]];
    if ($prevJpg !== '' && is_file($prevJpg)) {
        $parts[] = ['text' => 'Gambar berikut adalah potongan SEBELUMNYA di video (untuk cek kemiripan):'];
        $parts[] = ['inlineData' => ['mimeType' => 'image/jpeg', 'data' => base64_encode((string) file_get_contents($prevJpg))]];
    }
    $parts[] = ['text' => "Gambar pertama adalah frame footage untuk video narasi tentang \"$topic\".\n"
        . "Kalimat narasi saat footage ini tampil: \"{$scene['text']}\"\nVisual yang diinginkan: {$scene['visual']}\n\n"
        . 'Nilai 0–10 seberapa cocok gambar pertama dengan MAKNA UTAMA kalimat itu (subjek & aksi yang dimaksud, bukan sekadar kata yang mirip). '
        . 'Beri ≤3 kalau: subjek berbeda, orang yang sedang bicara ke kamera / presenter / wawancara, halaman koran / dokumen / layar penuh teks, '
        . 'grafik / judul / peta, kartun / game, gambar gelap / blur / transisi' . ($prevJpg !== '' ? ', atau shot-nya hampir sama persis dengan gambar potongan sebelumnya' : '')
        . '. Subtitle / teks besar yang menempel dan menutupi gambar: maksimal 5.'];
    // Hemat biaya: cukup skor (tanpa alasan), berpikir singkat, gambar resolusi rendah (±320 token, bukan ±1.150). Diuji 30 Des 2026: skor sama.
    $payload = json_encode(['contents' => [['role' => 'user', 'parts' => $parts]], 'generationConfig' => ['responseMimeType' => 'application/json',
        'responseSchema' => ['type' => 'OBJECT', 'properties' => ['score' => ['type' => 'NUMBER']], 'required' => ['score']],
        'temperature' => 0.1, 'thinkingConfig' => ['thinkingLevel' => 'low'], 'mediaResolution' => 'MEDIA_RESOLUTION_LOW']], JSON_UNESCAPED_SLASHES);
    $blocked = gemini_quota_blocked();
    foreach (['gemini-3.8-flash', 'gemini-3.1-flash-lite'] as $model) {
        if (isset($blocked[$model])) {
            continue;
        }
        try {
            [$code, $body] = gemini_http('POST', GEMINI_BASE . "/v1beta/models/$model:generateContent", ['Content-Type: application/json'], $payload, '', 40);
        } catch (Throwable $e) {
            continue;
        }
        $text = '';
        foreach (json_decode($body, true)['candidates'][0]['content']['parts'] ?? [] as $p) {
            $text .= empty($p['thought']) ? ($p['text'] ?? '') : '';
        }
        if ($code === 200 && is_array($r = json_decode($text, true)) && isset($r['score'])) {
            return max(0, min(10, (float) $r['score']));
        }
    }
    return null;
}

/** Unduh potongan [a, a+len] satu video (tanpa suara, ≤1080p) → file mp4. */
function nar_download(string $vid, float $a, float $len, float $dur, string $out, string $cancelFlag, int $limit = 300): bool
{
    try {
        run(nar_download_cmd($vid, $a, $len, $dur, $out), fn() => null, $cancelFlag, $limit);
    } catch (Cancelled $e) {
        throw $e;
    } catch (Throwable $e) {
        // Unduhan macet / waktu habis: dianggap gagal (diganti footage lain), bukan menggagalkan seluruh video
        nar_download_done($out);
        @unlink($out);
        return false;
    }
    return nar_download_done($out, nar_seg_min($len, $a, $dur));
}

/** Durasi minimal potongan yang masih bisa dipakai (jendela bersih boleh diperlambat sampai 0,75×). */
function nar_seg_min(float $len, float $a = 0, float $dur = 0): float
{
    $min = $len * 0.75;
    if ($dur > 0) {
        [$a0, $b0] = nar_dl_range($a, $len, $dur);
        $min = min($min, ($b0 - $a0) * 0.9);   // video sumbernya memang pendek
    }
    return max(0.5, $min);
}

/**
 * Potongan footage utuh & bisa dipakai: durasinya cukup dan seluruh frame bisa dibaca. Unduhan yang terputus di tengah
 * (mis. koneksi / stream Magnific putus) menghasilkan file pendek atau rusak yang dulu lolos lalu menggagalkan render.
 */
function nar_seg_valid(string $f, float $min = 0.5): bool
{
    if (!is_file($f) || filesize($f) < 10000) {
        return false;
    }
    $d = (float) (cprobe($f)['duration'] ?? 0);
    if ($d < $min) {
        return false;
    }
    $o = [];
    sh_exec(sh_arg(FFMPEG) . ' -hide_banner -nostdin -v error -i ' . sh_arg($f) . ' -map 0:v:0 -f null - 2>&1', $o, $code);
    return $code === 0 && !preg_grep('/invalid data|error|corrupt|terminating/i', $o);
}

/** Perintah yt-dlp untuk mengunduh potongan [a, a+len] (tanpa suara, ≤1080p). */
/** Rentang yang diunduh untuk potongan [a, a+len]: dilebihkan sedikit di depan & belakang supaya ada ruang menghindari pergantian shot. */
function nar_dl_range(float $a, float $len, float $dur): array
{
    $a = max(0, min($a, $dur - $len - 0.2));
    return [max(0, $a - 0.6), min($dur, $a + $len + 2.5), $a];
}

/**
 * Rentang bersih di potongan yang sudah diunduh: pergantian shot (cut di video sumber) dideteksi, lalu dipilih jendela sepanjang $len
 * tanpa cut yang paling dekat dengan $want (detik di file). Jendela bersih terpanjang sedikit lebih pendek → diperlambat (maks. ±25%).
 * Hasil: [offset detik di file, kecepatan (1 = normal, < 1 = lebih lambat), detik pergantian shot di file].
 */
function nar_clean_window(string $seg, float $want, float $len): array
{
    $D = (float) cprobe($seg)['duration'];
    sh_exec(sh_arg(FFMPEG) . ' -hide_banner -nostdin -loglevel info -i ' . sh_arg($seg)
        . " -an -vf \"scale=320:-2,select='gt(scene,0.3)',showinfo\" -f null - 2>&1", $o);
    $cuts = [];
    foreach ($o as $l) {
        if (str_contains($l, 'Parsed_showinfo') && preg_match('/pts_time:([\d.]+)/', $l, $m)) {
            $cuts[] = (float) $m[1];
        }
    }
    // Cari jendela terbaik: geser posisi (tiap 0,05 dtk) & kecepatan (normal → sedikit lambat). Nilai: tanpa cut > ada cut tapi tiap
    // pecahan ≥ 1,2 dtk (terlihat seperti cut biasa) > ada pecahan pendek (kedip); lalu kecepatan normal, pecahan terpendek terpanjang,
    // dan posisi terdekat dengan momen pilihan AI.
    $best = null;
    foreach ([1.0, 0.88, 0.75] as $speed) {
        $src = $len * $speed;
        if ($src > $D - 0.05) {
            continue;
        }
        for ($off = 0.05; $off + $src <= $D - 0.03; $off += 0.05) {
            $pts = [$off];
            foreach ($cuts as $t) {
                if ($t > $off + 0.02 && $t < $off + $src - 0.02) {
                    $pts[] = $t;
                }
            }
            $pts[] = $off + $src;
            $minPiece = INF;
            for ($i = 0; $i + 1 < count($pts); $i++) {
                $minPiece = min($minPiece, ($pts[$i + 1] - $pts[$i]) / $speed);
            }
            $cls = count($pts) === 2 ? 2 : ($minPiece >= 1.2 ? 1 : 0);
            $key = [$cls, $speed, min($minPiece, 9), -abs($off - $want)];
            if (!$best || $key > $best[0]) {
                $best = [$key, $off, $speed];
            }
        }
        if ($best && $best[0][0] === 2) {
            break;   // ada jendela tanpa cut di kecepatan ini: tidak perlu diperlambat
        }
    }
    return $best ? [round($best[1], 3), $best[2], $cuts] : [round(max(0, min($want, $D - $len)), 3), 1.0, $cuts];
}

function nar_download_cmd(string $vid, float $a, float $len, float $dur, string $out): string
{
    [$a, $b] = nar_dl_range($a, $len, $dur);
    $tmp = preg_replace('/\.mp4$/', '', $out);
    foreach (glob("$tmp.*") ?: [] as $f) {
        @unlink($f);
    }
    if (str_starts_with($vid, 'mg_')) {
        // Stock footage Magnific: file asli diunduh sekali (disimpan), lalu dipotong
        try {
            return magnific_segment_cmd((int) substr($vid, 3), $a, $b, $out);
        } catch (Throwable $e) {
            return 'false';   // tidak bisa diunduh (premium / kuota habis): dianggap gagal, diganti footage lain
        }
    }
    return ytdlp_cmd() . ' --no-playlist --no-warnings --no-mtime --socket-timeout 20 --retries 3 --ffmpeg-location ' . sh_arg(dirname(FFMPEG))
        . ' -f ' . sh_arg(nar_vertical()
            // 9:16: footage landscape s.d. 4K (dipotong tengahnya → tetap tajam); Shorts / video vertikal s.d. 1080×1920 penuh
            ? 'bv*[height<=2160][aspect_ratio>=1]/bv*[width<=1080][aspect_ratio<1]/b'
            // 1:1: cukup 1080p. Dulu batas "tinggi ≤ 1080" membuat video vertikal ikut turun ke 608×1080
            : 'bv*[height<=1080][aspect_ratio>=1][vcodec^=avc1]/bv*[height<=1080][aspect_ratio>=1]/bv*[width<=1080][aspect_ratio<1]/b[height<=1080]/b')
        . ' --download-sections ' . sh_arg(sprintf('*%.2f-%.2f', $a, $b)) . ' -o ' . sh_arg("$tmp.%(ext)s")
        . ' -- ' . sh_arg("https://www.youtube.com/watch?v=$vid");
}

/** Hasil unduhan yt-dlp dirapikan jadi $out; true kalau berhasil. */
function nar_download_done(string $out, float $min = 0.5): bool
{
    $tmp = preg_replace('/\.mp4$/', '', $out);
    $got = array_values(array_filter(glob("$tmp.*") ?: [], fn($f) => !preg_match('/\.(part|ytdl|best)$/', $f) && !str_contains($f, '.part')));
    if (!$got) {
        return false;
    }
    if ($got[0] !== $out) {
        rename($got[0], $out);
    }
    if (!nar_seg_valid($out, $min)) {
        @unlink($out);
        return false;
    }
    return true;
}

/** Jalankan beberapa perintah shell bersamaan (maks. $n sekaligus); berhenti kalau dibatalkan. */
function nar_parallel(array $cmds, int $n, string $cancelFlag, ?callable $onDone = null): void
{
    $queue = $cmds;
    $running = [];
    $done = 0;
    while ($queue || $running) {
        while ($queue && count($running) < $n) {
            $key = array_key_first($queue);
            $p = sh_start($queue[$key] . ' >/dev/null 2>&1');
            unset($queue[$key]);
            if (is_resource($p)) {
                $running[$key] = $p;
            }
        }
        foreach ($running as $key => $p) {
            if (!proc_get_status($p)['running']) {
                proc_close($p);
                unset($running[$key]);
                $done++;
                if ($onDone) {
                    $onDone($done, count($cmds));
                }
            }
        }
        if (file_exists($cancelFlag)) {
            foreach ($running as $p) {
                proc_kill($p);
            }
            throw new Cancelled();
        }
        usleep(200000);
    }
}

/**
 * Cek ulang banyak potongan sekaligus (satu panggilan AI per kelompok): $items = [k => [jpg, scene]], urut sesuai video.
 * Hasil: [k => skor 0–10]; potongan yang hampir sama dengan potongan sebelumnya di daftar diberi skor rendah. [] kalau AI sibuk.
 * $geo (opsional) diisi kotak objek utama per frame: [k => [x0, y0, x1, y1]] (0..1), patokan potongan vertikal saat dirender.
 */
function nar_verify_batch(array $items, string $topic, ?array &$geo = null): array
{
    $geo = [];
    $parts = [];
    $keys = array_keys($items);
    foreach ($keys as $i => $k) {
        [$jpg, $scene] = $items[$k];
        $parts[] = ['text' => 'Frame ' . ($i + 1) . " · narasi: \"{$scene['text']}\" · visual yang diinginkan: {$scene['visual']}"];
        $parts[] = ['inlineData' => ['mimeType' => 'image/jpeg', 'data' => base64_encode((string) file_get_contents($jpg))]];
    }
    $parts[] = ['text' => "Frame-frame di atas adalah potongan footage berurutan untuk video narasi tentang \"$topic\".\n"
        . 'Nilai tiap frame 0–10: seberapa cocok gambar dengan MAKNA UTAMA kalimat narasinya (subjek & aksi yang dimaksud, bukan sekadar kata yang mirip). '
        . 'Beri ≤3 kalau: subjek berbeda, orang yang sedang bicara ke kamera / presenter / wawancara, halaman koran / dokumen / layar penuh teks, '
        . 'grafik / judul / peta, kartun / game, gambar AI / ilustrasi / lukisan (bukan rekaman nyata), logo / intro channel, '
        . 'gambar gelap / blur / transisi, footage yang jelas dari negara / kasus lain (seragam polisi, ambulans, plat nomor, tulisan asing) padahal narasinya '
        . 'tentang tempat tertentu, atau shot-nya hampir sama persis dengan frame sebelumnya di daftar. '
        . 'Subtitle / teks besar yang menempel dan menutupi gambar: maksimal 5. ' . nar_topic_rule($topic)
        . (nar_vertical() ? "\nVideo akhirnya VERTIKAL 9:16: dari frame horizontal hanya ±32% lebar (di sekitar objek utama) yang terlihat. "
            . 'Beri ≤4 kalau objek utama tidak muat di potongan selebar itu (mis. dua orang berjauhan), objek utamanya kecil / jauh sehingga tidak jelas '
            . 'di layar HP (mis. shot lapangan sangat lebar dengan pemain kecil-kecil), atau sudah terlalu dekat sehingga terpotong (wajah / benda terpotong tepi frame). '
            . 'Grafis siaran (skor, nama pemain, logo TV, iklan papan besar) yang menempel di dekat objek utama: maksimal 5.' : '')
        . "\nTandai juga kotak FOKUS: bagian terpenting yang wajib tetap terlihat, sekecil mungkin. Orang → wajahnya saja (kepala); benda yang dibahas "
        . '(mis. trofi) → bendanya saja; aksi pertandingan → bola & pemain yang menguasainya; tanda tangan → tangan & pena. Koordinat 0–1 relatif terhadap '
        . 'frame (x0,y0 kiri atas; x1,y1 kanan bawah).'];
    $schema = ['type' => 'OBJECT', 'properties' => ['scores' => ['type' => 'ARRAY', 'items' => ['type' => 'OBJECT',
        'properties' => ['frame' => ['type' => 'INTEGER'], 'score' => ['type' => 'NUMBER'], 'x0' => ['type' => 'NUMBER'], 'y0' => ['type' => 'NUMBER'],
            'x1' => ['type' => 'NUMBER'], 'y1' => ['type' => 'NUMBER']], 'required' => ['frame', 'score', 'x0', 'y0', 'x1', 'y1']]]], 'required' => ['scores']];
    // Hemat biaya: berpikir singkat + gambar resolusi sedang (±580 token per frame, bukan ±1.150); kotak fokus tetap akurat (diuji 30 Des 2026)
    $payload = json_encode(['contents' => [['role' => 'user', 'parts' => $parts]], 'generationConfig' => ['responseMimeType' => 'application/json',
        'responseSchema' => $schema, 'temperature' => 0.1, 'thinkingConfig' => ['thinkingLevel' => 'low'], 'mediaResolution' => 'MEDIA_RESOLUTION_MEDIUM']],
        JSON_UNESCAPED_SLASHES);
    $blocked = gemini_quota_blocked();
    foreach (['gemini-3.8-flash', 'gemini-3.1-flash-lite'] as $model) {
        if (isset($blocked[$model])) {
            continue;
        }
        try {
            [$code, $body] = gemini_http('POST', GEMINI_BASE . "/v1beta/models/$model:generateContent", ['Content-Type: application/json'], $payload, '', 90);
        } catch (Throwable $e) {
            continue;
        }
        $text = '';
        foreach (json_decode($body, true)['candidates'][0]['content']['parts'] ?? [] as $p) {
            $text .= empty($p['thought']) ? ($p['text'] ?? '') : '';
        }
        if ($code === 200 && is_array($r = json_decode($text, true))) {
            $out = [];
            foreach ((array) ($r['scores'] ?? []) as $x) {
                if (isset($keys[(int) $x['frame'] - 1])) {
                    $key = $keys[(int) $x['frame'] - 1];
                    $out[$key] = max(0, min(10, (float) $x['score']));
                    // Kadang model menjawab skala 0–1000 (bukan 0–1): dinormalkan
                    $sc = max(array_map(fn($n) => (float) ($x[$n] ?? 0), ['x0', 'y0', 'x1', 'y1'])) > 1.5 ? 1000.0 : 1.0;
                    $b = array_map(fn($n) => max(0.0, min(1.0, (float) ($x[$n] ?? -1) / $sc)), ['x0', 'y0', 'x1', 'y1']);
                    if (isset($x['x0'], $x['x1'], $x['y0'], $x['y1']) && $b[2] - $b[0] > 0.02 && $b[3] - $b[1] > 0.02) {
                        $geo[$key] = $b;
                    }
                }
            }
            return $out;
        }
    }
    return [];
}

/* ---------- Rakit ---------- */

/** Job narasi_build: satu video narasi → room + proyek editor. */
/* ---------- Bahan user di video & cek footage sebelum dirender ---------- */

/** Bahan user sebagai "kandidat footage" (id ua_<aid>). */
function nar_asset_cand(string $cid, array $a): array
{
    return ['id' => 'ua_' . $a['aid'], 'title' => $a['name'], 'dur' => $a['kind'] === 'video' ? (float) $a['dur'] : 9999.0, 'channel' => 'Bahan sendiri',
        'file' => nar_asset_file($cid, $a), 'kind' => $a['kind'], 'w' => $a['w'], 'h' => $a['h'], 'aid' => $a['aid'], 'url' => ''];
}

/**
 * Footage satu slot sebagai lapisan video terpisah di editor (bisa dipilih, digeser & diubah ukurannya satu per satu).
 * Ukuran file: sebesar yang dibutuhkan untuk menutupi bingkai W×H (tidak diperbesar), sisanya diskalakan saat render.
 */
function nar_layer_size(int $sw, int $sh, int $W, int $H): array
{
    $ls = min(1.0, max($W / max(1, $sw), $H / max(1, $sh)));
    return [max(2, (int) round($sw * $ls / 2) * 2), max(2, (int) round($sh * $ls / 2) * 2)];
}

/** Simpan file lapisan ke pustaka media editor (OVERLAY_DIR, nama sha1) + thumbnail. */
function nar_layer_finish(string $tmp): ?array
{
    if (!is_file($tmp) || filesize($tmp) < 1000) {
        @unlink($tmp);
        return null;
    }
    if (!is_dir(OVERLAY_DIR)) {
        @mkdir(OVERLAY_DIR, 0777, true);
        @chmod(OVERLAY_DIR, 0777);
    }
    $sha = sha1_file($tmp);
    $dest = OVERLAY_DIR . "/$sha.mp4";
    if (!is_file($dest)) {
        rename($tmp, $dest);
        @chmod($dest, 0666);
    } else {
        @unlink($tmp);
    }
    $i = cprobe($dest);
    $thumb = OVERLAY_DIR . "/$sha.thumb.jpg";
    if (!is_file($thumb)) {
        // Thumbnail dari tengah potongan (frame awal sering masih gelap / transisi)
        sh_exec(sh_arg(FFMPEG) . ' -hide_banner -nostdin -y -loglevel error -ss ' . sprintf('%.2f', max(0, (float) $i['duration'] / 2)) . ' -i ' . sh_arg($dest)
            . ' -frames:v 1 -vf scale=320:-2 -q:v 4 ' . sh_arg($thumb));
        @chmod($thumb, 0666);
    }
    return $i['width'] ? ['file' => "$sha.mp4", 'iw' => (int) $i['width'], 'ih' => (int) $i['height'], 'dur' => (float) $i['duration']] : null;
}

/** Lapisan dari potongan footage video (bagian, kecepatan & fps sama dengan potongan di video gabungan). */
function nar_layer_video(string $seg, float $off, float $speed, int $fps, int $frames, int $sw, int $sh, int $W, int $H, string $denoise, string $tmp, string $cancelFlag): ?array
{
    [$lw, $lh] = nar_layer_size($sw, $sh, $W, $H);
    $slow = $speed < 0.999 ? sprintf('setpts=PTS/%.3f,', $speed) : '';
    [$code] = run(sh_arg(FFMPEG) . ' -hide_banner -nostdin -y -loglevel error -ss ' . sprintf('%.3f', $off) . ' -i ' . sh_arg($seg)
        . ' -filter_complex ' . sh_arg("[0:v]{$slow}fps=$fps,{$denoise}scale=$lw:$lh:flags=lanczos,setsar=1,tpad=stop_mode=clone:stop_duration=2,trim=end_frame={$frames},format=yuv420p[v]")
        . " -map '[v]' -an -frames:v $frames -c:v libx264 -preset veryfast -crf 19 -g 15 -pix_fmt yuv420p -r $fps -movflags +faststart " . sh_arg($tmp),
        fn() => null, $cancelFlag, 300);
    return $code === 0 ? nar_layer_finish($tmp) : null;
}

/** Lapisan dari foto / bahan user: utuh dengan bentuk aslinya (zoom pelan & butiran style ikut, di dalam bingkai foto itu sendiri). */
function nar_layer_asset(array $cand, float $start, int $frames, int $fps, int $W, int $H, float $push, int $grain, string $tmp, string $cancelFlag): ?array
{
    $len = $frames / $fps;
    [$lw, $lh] = nar_layer_size((int) $cand['w'], (int) $cand['h'], $W, $H);
    if ($cand['kind'] === 'image') {
        $in = '-loop 1 -framerate ' . $fps . ' -t ' . sprintf('%.3f', $len + 1) . ' -i ' . sh_arg($cand['file']);
    } else {
        $start = max(0, min($start, $cand['dur'] - $len));
        $in = '-ss ' . sprintf('%.3f', $start) . ' -i ' . sh_arg($cand['file']);
    }
    $zoom = '';
    if ($push > 0) {
        $f = min(2.0, 4096 / max($lw, $lh));
        $zw = (int) round($lw * max(1, $f) / 2) * 2;
        $zh = (int) round($lh * max(1, $f) / 2) * 2;
        $zoom = sprintf(",scale=%d:%d:flags=lanczos,zoompan=z='1+%.4f*on/%d':x='iw/2-(iw/zoom/2)':y='ih/2-(ih/zoom/2)':d=1:s=%dx%d:fps=%d",
            $zw, $zh, $push, max(1, $frames), $lw, $lh, $fps);
    }
    [$code] = run(sh_arg(FFMPEG) . ' -hide_banner -nostdin -y -loglevel error ' . $in
        . ' -filter_complex ' . sh_arg("[0:v]fps=$fps,scale=$lw:$lh:flags=lanczos,setsar=1{$zoom}" . nar_grain_filter($grain)
            . ",tpad=stop_mode=clone:stop_duration=60,trim=end_frame={$frames},setsar=1,format=yuv420p[v]")
        . " -map '[v]' -an -frames:v $frames -c:v libx264 -preset veryfast -crf 19 -g 15 -pix_fmt yuv420p -r $fps -movflags +faststart " . sh_arg($tmp),
        fn() => null, $cancelFlag, 300);
    return $code === 0 ? nar_layer_finish($tmp) : null;
}

/**
 * Posisi awal lapisan di layar editor 1080×1920 (pecahan): sama dengan potongan di video gabungan.
 * $mode: 'cover' (menutupi bingkai, titik c[x, y] di tengah), 'fit' (selebar bingkai), 'contain' (utuh di dalam kotak fw×fh).
 */
function nar_layer_place(int $iw, int $ih, int $W, int $H, string $mode, float $cx = 0.5, float $cy = 0.5, float $fw = 0, float $fh = 0): array
{
    $y0 = (1920 - $H) / 2;   // bingkai 1:1 di tengah layar 9:16
    if ($mode === 'cover') {
        $sc = max($W / max(1, $iw), $H / max(1, $ih));
        [$SW, $SH] = [$iw * $sc, $ih * $sc];
        $fx = nar_crop_pos($cx, $SW, $W);
        $fy = nar_crop_pos($cy, $SH, $H);
        return ['w' => $SW / 1080, 'x' => (-$fx * ($SW - $W) + $SW / 2) / 1080, 'y' => ($y0 - $fy * ($SH - $H) + $SH / 2) / 1920];
    }
    $wd = $mode === 'contain' ? $iw * min($fw / max(1, $iw), $fh / max(1, $ih)) : $W;
    return ['w' => $wd / 1080, 'x' => 0.5, 'y' => ($y0 + $H / 2) / 1920];
}

/**
 * Render bahan user ke kanvas W×H: gambar / video tampil UTUH (tidak terpotong), diperkecil proporsional dengan sedikit ruang di tepi,
 * di atas latar blur dari bahan itu sendiri. Bahan yang bentuknya sudah sama dengan kanvas → penuh layar.
 */
function nar_render_asset(array $cand, float $start, int $frames, int $fps, int $W, int $H, string $out, string $cancelFlag, string $post = ''): void
{
    $len = $frames / $fps;
    $same = abs(($cand['w'] / max(1, $cand['h'])) / ($W / $H) - 1) < 0.03;
    [$fw, $fh] = $same ? [$W, $H] : [(int) (round($W * 0.9 / 2) * 2), (int) (round($H * 0.88 / 2) * 2)];
    $cover = !empty($cand['cover']);   // penuh layar (dipotong sedikit di tepi)
    if ($cand['kind'] === 'image') {
        $in = '-loop 1 -framerate ' . $fps . ' -t ' . sprintf('%.3f', $len + 1) . ' -i ' . sh_arg($cand['file']);
    } else {
        $start = max(0, min($start, $cand['dur'] - $len));
        $in = '-ss ' . sprintf('%.3f', $start) . ' -i ' . sh_arg($cand['file']);
    }
    $fg = "scale=$fw:$fh:force_original_aspect_ratio=decrease:flags=lanczos,setsar=1";
    $vf = $cover ? "[0:v]fps=$fps," . nar_cover_filter((int) $cand['w'], (int) $cand['h'], $W, $H, (float) ($cand['cx'] ?? 0.5), (float) ($cand['cy'] ?? 0.5)) . ',setsar=1[c]'
        : ($same ? "[0:v]fps=$fps,$fg,pad=$W:$H:(ow-iw)/2:(oh-ih)/2,setsar=1[c]"
        : "[0:v]fps=$fps,split[a][b];[a]scale=$W:$H:force_original_aspect_ratio=increase,crop=$W:$H,boxblur=40:3,eq=brightness=-0.22:saturation=0.85[bg];"
            . "[b]$fg"."[fg];[bg][fg]overlay=(W-w)/2:(H-h)/2[c]");
    [$code, $tail] = run(sh_arg(FFMPEG) . ' -hide_banner -nostdin -y -loglevel error ' . $in
        . ' -filter_complex ' . sh_arg("$vf;[c]tpad=stop_mode=clone:stop_duration=60,trim=end_frame={$frames}{$post},setsar=1,format=yuv420p[v]")
        . " -map '[v]' -an -frames:v $frames -c:v libx264 -preset veryfast -crf 18 -pix_fmt yuv420p -r $fps " . sh_arg($out), fn() => null, $cancelFlag, 300);
    if ($code !== 0 || !is_file($out)) {
        throw new RuntimeException('Gagal menyiapkan bahan "' . $cand['title'] . '": ' . error_from($tail));
    }
}

/**
 * Jalur potongan mengikuti objek utama satu shot (tools/subject_center.py): [keys => [[detik, cx 0..1], ...], cy => 0..1].
 * $off/$len: bagian file yang dipakai (detik). $frac: lebar potongan dibanding lebar media. $anchor: [x0, y0, x1, y1, t] kotak objek yang
 * ditandai AI (0..1) di detik t (dihitung dari $off); tanpa kotak → wajah / gerakan / detail.
 */
function nar_subject_track(string $file, float $off = 0.0, float $len = 0.0, float $frac = 0.32, ?array $anchor = null, bool $image = false, array $cuts = []): array
{
    $none = ['keys' => [[0, 0.5]], 'cy' => 0.5, 'how' => 'none'];
    $w = 320;
    $fps = 6;
    $info = cprobe($file);
    if (!$info['width'] || !$info['height'] || !is_file(PYTHON) || !is_file(FACE_MODEL)) {
        return $none;
    }
    $h = max(2, (int) (round($w * $info['height'] / $info['width'] / 2) * 2));
    $in = $image ? ' -i ' . sh_arg($file) . ' -frames:v 1'
        : ' -ss ' . sprintf('%.3f', $off) . ' -i ' . sh_arg($file) . ($len > 0 ? ' -t ' . sprintf('%.3f', $len) : '');
    $vf = ($image ? '' : "fps=$fps,") . "scale=$w:$h";
    $arg = $anchor ? ' --anchor ' . sh_arg(implode(',', array_map(fn($v) => sprintf('%.4f', $v), $anchor))) : '';
    // Pergantian shot di dalam bagian yang dipakai (detik dari $off): tiap shot dicari patokannya sendiri
    $cuts = array_values(array_filter(array_map(fn($t) => $t - $off, $cuts), fn($t) => $t > 0.05 && ($len <= 0 || $t < $len - 0.05)));
    $arg .= $cuts ? ' --cuts ' . sh_arg(implode(',', array_map(fn($t) => sprintf('%.3f', $t), $cuts))) : '';
    $out = (string) sh_out(sh_arg(FFMPEG) . ' -hide_banner -nostdin -loglevel error' . $in . " -an -vf $vf -f rawvideo -pix_fmt bgr24 - 2>/dev/null | "
        . sh_arg(PYTHON) . ' ' . sh_arg(APP_DIR . '/tools/subject_center.py') . " --width $w --height $h --fps $fps"
        . ' --frac ' . sprintf('%.4f', max(0.05, min(1, $frac))) . $arg . ' --model ' . sh_arg(FACE_MODEL) . ' 2>/dev/null');
    $r = json_decode(trim($out), true);
    if (!is_array($r) || empty($r['keys'])) {
        return $none;
    }
    $keys = array_map(fn($k) => [(float) $k[0], max(0.0, min(1.0, (float) $k[1]))], $r['keys']);
    return ['keys' => $keys, 'cy' => max(0.0, min(1.0, (float) ($r['cy'] ?? 0.5))), 'how' => (string) ($r['how'] ?? '')];
}

/** Titik tengah objek di satu gambar (foto): [cx, cy]. */
function nar_subject_center(string $file, float $off = 0.0, float $len = 0.0, bool $image = false): array
{
    $t = nar_subject_track($file, $off, $len, 0.32, null, $image);
    return [$t['keys'][0][1], $t['cy']];
}

/** Posisi potongan (0..1, untuk crop=(iw-ow)*f) supaya titik c (0..1 dari sisi media) berada di tengah bingkai. */
function nar_crop_pos(float $c, float $scaled, float $box): float
{
    return $scaled - $box < 2 ? 0.5 : max(0.0, min(1.0, ($c * $scaled - $box / 2) / ($scaled - $box)));
}

/** Lebar potongan dibanding lebar media (1 = tidak ada yang terpotong ke samping) & berapa kali media diperbesar untuk kanvas W×H. */
function nar_frame_fit(int $sw, int $sh, int $W, int $H): array
{
    $sw = max(1, $sw);
    $sh = max(1, $sh);
    return [min(1.0, ($W / $H) / ($sw / $sh)), max($W / $sw, $H / $sh)];
}

/**
 * Filter "penuhi bingkai" W×H dengan potongan mengikuti objek. $cx: titik tengah tetap (0..1) atau jalur [[detik, cx], ...] dari
 * nar_subject_track (detik di file asli; $speed < 1 = potongan diperlambat, jadi waktu di hasil = detik / $speed).
 */
function nar_cover_filter(int $sw, int $sh, int $W, int $H, float|array $cx, float $cy, string $sharp = '', float $speed = 1.0): string
{
    $sc = max($W / max(1, $sw), $H / max(1, $sh));
    $fy = nar_crop_pos($cy, $sh * $sc, $H);
    $keys = is_array($cx) ? $cx : [[0, $cx]];
    $pts = [];
    foreach ($keys as [$t, $c]) {
        $pts[] = [$t / max(0.1, $speed), nar_crop_pos($c, $sw * $sc, $W)];
    }
    // Titik yang hampir segaris dengan tetangganya dibuang (ekspresi ffmpeg tetap pendek)
    $keep = [$pts[0]];
    for ($i = 1; $i < count($pts) - 1; $i++) {
        [$t0, $v0] = end($keep);
        [$t1, $v1] = $pts[$i + 1];
        $lin = $v0 + ($v1 - $v0) * ($pts[$i][0] - $t0) / max(1e-6, $t1 - $t0);
        if (abs($lin - $pts[$i][1]) > 0.006) {
            $keep[] = $pts[$i];
        }
    }
    if (count($pts) > 1) {
        $keep[] = end($pts);
    }
    $vals = array_column($keep, 1);
    if (count($keep) === 1 || max($vals) - min($vals) < 0.004) {
        $fx = sprintf('%.4f', array_sum($vals) / count($vals));
    } else {
        // Interpolasi linear antar titik: if(lt(t,t1), v0+(v1-v0)*(t-t0)/(t1-t0), if(lt(t,t2), ...)), koma di-escape untuk filtergraph
        $fx = sprintf('%.4f', end($keep)[1]);
        for ($i = count($keep) - 2; $i >= 0; $i--) {
            [$t0, $v0] = $keep[$i];
            [$t1, $v1] = $keep[$i + 1];
            $seg = sprintf('%.4f+(%.4f)*(t-%.3f)/%.3f', $v0, $v1 - $v0, $t0, max(0.001, $t1 - $t0));
            $fx = sprintf('if(lt(t\,%.3f)\,%s\,%s)', $t1, $seg, $fx);
        }
        $fx = sprintf('if(lt(t\,%.3f)\,%.4f\,%s)', $keep[0][0], $keep[0][1], $fx);
    }
    return sprintf('scale=%d:%d:force_original_aspect_ratio=increase:flags=lanczos,crop=%d:%d:(iw-ow)*(%s):(ih-oh)*%.3f%s', $W, $H, $W, $H, $fx, $fy, $sharp);
}

/** Sidik kecil satu frame (abu-abu 16×28 + warna rata-rata) untuk mengukur seberapa beda dua shot. */
function nar_frame_sig(string $file, int $frame): ?array
{
    $raw = (string) sh_out(sh_arg(FFMPEG) . ' -hide_banner -nostdin -loglevel error -i ' . sh_arg($file)
        . ' -vf ' . sh_arg("select=eq(n\\,$frame),scale=16:28") . ' -frames:v 1 -f rawvideo -pix_fmt rgb24 - 2>/dev/null');
    return strlen($raw) === 16 * 28 * 3 ? array_values(unpack('C*', $raw)) : null;
}

/** Beda visual dua sidik (0 = sama, ~0.1 = mirip, >0.2 = jelas berbeda). */
function nar_sig_diff(?array $a, ?array $b): float
{
    if (!$a || !$b) {
        return 1.0;
    }
    $d = 0;
    foreach ($a as $i => $v) {
        $d += abs($v - $b[$i]);
    }
    return $d / count($a) / 255;
}

/**
 * Sambungan mana yang diberi transisi: hanya kalau footage-nya benar-benar berganti (sumber lain & gambarnya jelas beda),
 * dan tidak berdekatan (minimal 2 shot di antaranya), selebihnya potongan langsung seperti konten short pada umumnya.
 */
function nar_pick_transitions(array $parts, array $frames, array $vids): array
{
    $use = [];
    $last = -9;
    for ($k = 0; $k < count($parts) - 1; $k++) {
        $use[$k] = false;
        if (($vids[$k] ?? '') === ($vids[$k + 1] ?? '') || $k - $last < 3) {
            continue;
        }
        if (nar_sig_diff(nar_frame_sig($parts[$k], max(0, $frames[$k] - 1)), nar_frame_sig($parts[$k + 1], 0)) >= 0.16) {
            $use[$k] = true;
            $last = $k;
        }
    }
    return $use;
}

/**
 * Gabung potongan dengan transisi xfade (style video). $parts[k] berisi $frames[k] frame + ekor transisi (kecuali yang terakhir).
 * Hasil: [file video, [[detik transisi, file SFX], …]].
 */
function nar_xfade_join(array $parts, array $frames, array $sty, int $fps, string $out, string $cancelFlag, ?array $use = null): array
{
    $n = count($parts);
    $xfN = max(2, (int) round($sty['tdur'] * $fps));
    $d = $xfN / $fps;   // sama persis dengan ekor transisi tiap potongan
    $in = '';
    $fc = [];
    foreach ($parts as $i => $p) {
        $in .= ' -i ' . sh_arg($p);
        // ekor transisi hanya dipakai di sambungan yang diberi transisi; sambungan lain = potongan langsung
        $F = $frames[$i] + ($i < $n - 1 && ($use[$i] ?? true) ? $xfN : 0);
        $fc[] = "[$i:v]trim=end_frame=$F,setpts=PTS-STARTPTS,settb=1/{$fps}[p{$i}]";
    }
    $prev = '[p0]';
    $acc = 0;
    $sfx = [];
    $t = 0;
    for ($k = 0; $k < $n - 1; $k++) {
        $acc += $frames[$k];
        $lbl = $k === $n - 2 ? '[v]' : "[x$k]";
        if (!($use[$k] ?? true)) {
            $fc[] = sprintf('%s[p%d]concat=n=2:v=1:a=0,settb=1/%d%s', $prev, $k + 1, $fps, $lbl);   // xfade butuh timebase yang sama
            $prev = $lbl;
            continue;
        }
        $tr = $sty['trans'][$t++ % count($sty['trans'])];
        $fc[] = sprintf('%s[p%d]xfade=transition=%s:duration=%.3f:offset=%.3f%s', $prev, $k + 1, $tr, $d, $acc / $fps, $lbl);
        $prev = $lbl;
        if (!empty($sty['tr_sfx'][$tr])) {
            $sfx[] = [$acc / $fps - 0.08, $sty['tr_sfx'][$tr]];
        }
    }
    if ($n === 1) {
        $fc[] = '[p0]null[v]';
    }
    [$code, $tail] = run(sh_arg(FFMPEG) . ' -hide_banner -nostdin -y -loglevel error' . $in . ' -filter_complex ' . sh_arg(implode(';', $fc))
        . " -map '[v]' -an -c:v libx264 -preset veryfast -crf 18 -pix_fmt yuv420p -r $fps " . sh_arg($out), fn() => null, $cancelFlag, 1800);
    if ($code !== 0 || !is_file($out)) {
        throw new RuntimeException('Gagal menggabungkan transisi: ' . error_from($tail));
    }
    return [$out, $sfx];
}

function nar_work_dir(string $id): string
{
    return STORAGE_DIR . "/narasi_work/$id";
}

/** Link sumber potongan (YouTube di detik itu / halaman Magnific). */
function nar_src_link(array $cand, float $start): string
{
    if (($cand['url'] ?? '') !== '') {
        return $cand['url'];
    }
    return str_starts_with($cand['id'], 'ua_') ? '' : "https://www.youtube.com/watch?v={$cand['id']}&t=" . (int) floor($start) . 's';
}

function nar_src_thumb(array $cand): string
{
    return $cand['thumb'] ?? (preg_match('/^[\w-]{11}$/', $cand['id']) ? "https://i.ytimg.com/vi/{$cand['id']}/mqdefault.jpg" : '');
}

/** Data untuk layar "Cek footage": tiap potongan + pilihan saat ini + alternatif (momen lain yang ditemukan AI). */
function nar_review_payload(array $st, string $cid, string $id, string $tmpDir): array
{
    $pub = campaign_pub_dir($cid);
    $out = [];
    foreach ($st['slots'] as $k => $sl) {
        $m = $st['pick'][$k] ?? null;
        $has = $m && array_key_exists($k, $st['score']) && (nar_is_local($m['vid']) || is_file("$tmpDir/seg$k.mp4"));
        $sc = $has ? ($st['score'][$k] ?? null) : null;
        $thumb = '';
        if ($has && is_file("$tmpDir/seg$k.jpg")) {
            copy("$tmpDir/seg$k.jpg", "$pub/rv_{$id}_$k.jpg");
            @chmod("$pub/rv_{$id}_$k.jpg", 0666);
            $thumb = "previews/campaign/$cid/rv_{$id}_$k.jpg?" . time();
        } elseif ($has && str_starts_with($m['vid'], 'ph_')) {
            $thumb = (string) ($st['cands'][$m['vid']]['thumb'] ?? '');   // foto HD: thumbnail = fotonya sendiri
        }
        $alts = [];
        $seen = [$has ? $m['vid'] . '@' . round($m['start']) : ''];
        // Pilihan AI yang gagal diunduh (biasanya kegagalan sementara): ditawarkan paling depan supaya bisa dicoba lagi saat render
        $dlFail = $m && !$has && !nar_is_local($m['vid']) && isset($st['cands'][$m['vid']]);
        if ($dlFail) {
            $cv = $st['cands'][$m['vid']];
            $seen[] = $m['vid'] . '@' . round($m['start']);
            $alts[] = ['vid' => $m['vid'], 'start' => round($m['start'], 2), 'score' => $m['score'] ?? 0, 'title' => $cv['title'], 'channel' => $cv['channel'] ?? '',
                'url' => nar_src_link($cv, $m['start']), 'thumb' => nar_src_thumb($cv), 'failed' => true];
        }
        $cand = array_filter($st['moments'], fn($x) => $x['score'] >= NAR_MIN_SCORE && abs($x['scene'] - $sl['scene']) <= 1);
        usort($cand, fn($x, $y) => (($y['scene'] === $sl['scene']) * 3 + $y['score']) <=> (($x['scene'] === $sl['scene']) * 3 + $x['score']));
        foreach ($cand as $x) {
            $key = $x['vid'] . '@' . round($x['start']);
            if (in_array($key, $seen, true) || !isset($st['cands'][$x['vid']])) {
                continue;
            }
            $seen[] = $key;
            $cv = $st['cands'][$x['vid']];
            $alts[] = ['vid' => $x['vid'], 'start' => round($x['start'], 2), 'score' => $x['score'], 'title' => $cv['title'], 'channel' => $cv['channel'] ?? '',
                'url' => nar_src_link($cv, $x['start']), 'thumb' => nar_src_thumb($cv)];
            if (count($alts) >= 6) {
                break;
            }
        }
        $cv = $has ? $st['cands'][$m['vid']] : null;
        $out[] = ['k' => $k, 'scene' => $sl['scene'], 'text' => $st['scenes'][$sl['scene']]['text'], 'a' => round($sl['a'], 2), 'b' => round($sl['b'], 2),
            'len' => round($st['slen'][$k], 2), 'asset' => $sl['asset'] ?? '',
            'pick' => $has ? ['vid' => $m['vid'], 'start' => round($m['start'], 2), 'title' => $cv['title'], 'channel' => $cv['channel'] ?? '',
                'url' => nar_src_link($cv, $m['start']), 'user' => str_starts_with($m['vid'], 'ua_'), 'aid' => $cv['aid'] ?? ''] : null,
            'score' => $sc, 'thumb' => $thumb, 'alts' => $alts, 'dl_fail' => $dlFail];
    }
    return $out;
}

/** Hapus data tahap 1 yang tidak pernah dilanjutkan seminggu */
function nar_work_clean(): void
{
    foreach (glob(STORAGE_DIR . '/narasi_work/*', GLOB_ONLYDIR) ?: [] as $old) {
        if (filemtime($old) < time() - 7 * 86400) {
            rrmdir($old);
        }
    }
}

/** Simpan hasil tahap 1 (voice over, potongan, data) lalu tunggu dicek user. */
function nar_review_save(string $id, string $cid, string $tmpDir, array $st): void
{
    nar_work_clean();
    $dir = nar_work_dir($id);
    rrmdir($dir);
    @mkdir($dir, 0777, true);
    @chmod($dir, 0777);
    foreach (['vo.wav', ...array_map('basename', glob("$tmpDir/seg*.{mp4,jpg}", GLOB_BRACE) ?: [])] as $f) {
        if (is_file("$tmpDir/$f")) {
            copy("$tmpDir/$f", "$dir/$f");
        }
    }
    $review = nar_review_payload($st, $cid, $id, $tmpDir);
    file_put_contents("$dir/state.json", json_encode($st, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR));
    file_put_contents("$dir/review.json", json_encode($review, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    @chmod("$dir/state.json", 0666);
    @chmod("$dir/review.json", 0666);
    update_job($id, ['status' => 'review', 'stage' => 'Menunggu kamu mengecek footage', 'progress' => 90]);
}

function nar_review_get(string $id): ?array
{
    $r = json_decode((string) @file_get_contents(nar_work_dir($id) . '/review.json'), true);
    return is_array($r) ? $r : null;
}

/** Tahap 2: ambil lagi hasil tahap 1 ke folder kerja. */
function nar_review_restore(string $id, string $tmpDir): array
{
    $dir = nar_work_dir($id);
    $st = json_decode((string) @file_get_contents("$dir/state.json"), true);
    if (!is_array($st) || !is_file("$dir/vo.wav")) {
        throw new RuntimeException('Data hasil cek footage sudah tidak ada (lebih dari seminggu). Buat versi baru.');
    }
    foreach (glob("$dir/*.{mp4,jpg,wav}", GLOB_BRACE) ?: [] as $f) {
        copy($f, "$tmpDir/" . basename($f));
    }
    // json_decode: kunci angka tetap, tapi pastikan tipe array
    foreach (['pick', 'score', 'tried', 'slen'] as $k) {
        $st[$k] = (array) ($st[$k] ?? []);
    }
    return $st;
}

/**
 * Pilihan user di layar Cek footage → diterapkan sebelum merakit. Per potongan k:
 *   keep (default) · auto (tolak: dicarikan otomatis, potongan ini tidak dipakai di mana pun) · alt {vid, start} (momen lain dari daftar)
 *   · url {url, t} (link YouTube sendiri + detik) · asset {aid} (bahan sendiri).
 * Mengembalikan bagian video yang ditolak [vid => [[a, b], …]].
 */
function nar_apply_decisions(array $dec, array &$st, string $tmpDir, string $cancelFlag, callable $stage, array $c): array
{
    $banned = [];
    $want = [];
    foreach ($dec as $k => $d) {
        $k = (int) $k;
        if (!isset($st['slots'][$k]) || !is_array($d)) {
            continue;
        }
        $cur = $st['pick'][$k] ?? null;
        $len = (float) $st['slen'][$k];
        switch ($d['act'] ?? 'keep') {
            case 'auto':
                if ($cur && !nar_is_local($cur['vid'])) {
                    $banned[$cur['vid']][] = [(float) $cur['start'], (float) $cur['start'] + $len];
                    $st['tried'][$k][] = $cur['vid'] . '@' . $cur['start'];
                }
                unset($st['pick'][$k], $st['score'][$k]);
                @unlink("$tmpDir/seg$k.mp4");
                break;
            case 'alt':
                $vid = (string) ($d['vid'] ?? '');
                if (str_starts_with($vid, 'ph_') && isset($st['cands'][$vid])) {
                    // Foto HD pilihan user: langsung dipakai (tidak diunduh)
                    $st['pick'][$k] = ['scene' => $st['slots'][$k]['scene'], 'vid' => $vid, 'start' => 0, 'score' => 10, 'clean' => true];
                    $st['score'][$k] = 10;
                } elseif (isset($st['cands'][$vid]) && !str_starts_with($vid, 'ua_')) {
                    $want[$k] = [$vid, max(0, (float) ($d['start'] ?? 0))];
                }
                break;
            case 'url':
                if (!preg_match('~(?:youtu\.be/|[?&]v=|/shorts/|/live/|/embed/)([\w-]{11})~', (string) ($d['url'] ?? ''), $m)) {
                    break;
                }
                $vid = $m[1];
                if (!isset($st['cands'][$vid])) {
                    [$code, $tail] = nar_run_patient(ytdlp_cmd() . ' -J --no-playlist --no-warnings --socket-timeout 30 -- ' . sh_arg("https://www.youtube.com/watch?v=$vid"),
                        $cancelFlag);
                    $j = json_decode(implode("\n", $tail), true);
                    if ($code !== 0 || !is_array($j) || empty($j['duration'])) {
                        break;   // tidak bisa dibaca: potongan ini dicarikan otomatis
                    }
                    $st['cands'][$vid] = ['id' => $vid, 'title' => mb_substr((string) ($j['title'] ?? ''), 0, 120), 'dur' => (float) $j['duration'],
                        'channel' => mb_substr((string) ($j['channel'] ?? $j['uploader'] ?? ''), 0, 80)];
                }
                $want[$k] = [$vid, max(0, min((float) ($d['t'] ?? 0), $st['cands'][$vid]['dur'] - 1))];
                break;
            case 'asset':
                $a = current(array_filter(nar_assets($c['id']), fn($x) => $x['aid'] === ($d['aid'] ?? ''))) ?: null;
                if ($a) {
                    $st['cands']['ua_' . $a['aid']] = nar_asset_cand($c['id'], $a);
                    $st['pick'][$k] = ['scene' => $st['slots'][$k]['scene'], 'vid' => 'ua_' . $a['aid'], 'start' => 0, 'score' => 10, 'clean' => true];
                    $st['score'][$k] = 10;
                }
                break;
        }
    }
    if ($want) {
        $cmds = [];
        foreach ($want as $k => [$vid, $a]) {
            @unlink("$tmpDir/seg$k.mp4");
            $cmds[$k] = nar_download_cmd($vid, $a, (float) $st['slen'][$k], (float) $st['cands'][$vid]['dur'], "$tmpDir/seg$k.mp4");
        }
        nar_parallel($cmds, 4, $cancelFlag, fn($d, $n) => $stage("Mengunduh footage pilihanmu $d/$n…", 90));
        $okOf = fn(int $k) => nar_download_done("$tmpDir/seg$k.mp4", nar_seg_min((float) $st['slen'][$k], (float) $want[$k][1], (float) $st['cands'][$want[$k][0]]['dur']));
        $ok = [];
        foreach ($want as $k => $_) {
            $ok[$k] = $okOf($k);
        }
        // Yang gagal diulang sekali, 2 sekaligus (kegagalan unduhan biasanya sementara)
        $again = array_keys(array_filter($ok, fn($v) => !$v));
        if ($again) {
            sleep(3);
            $re = [];
            foreach ($again as $k) {
                $re[$k] = nar_download_cmd($want[$k][0], $want[$k][1], (float) $st['slen'][$k], (float) $st['cands'][$want[$k][0]]['dur'], "$tmpDir/seg$k.mp4");
            }
            nar_parallel($re, 2, $cancelFlag, fn($d, $n) => $stage("Mengulang unduhan yang gagal $d/$n…", 90));
            foreach ($again as $k) {
                $ok[$k] = $okOf($k);
            }
        }
        foreach ($want as $k => [$vid, $a]) {
            if ($ok[$k]) {
                // Dipilih sendiri oleh user = dianggap cocok (tidak dicek AI lagi)
                $st['pick'][$k] = ['scene' => $st['slots'][$k]['scene'], 'vid' => $vid, 'start' => $a, 'score' => 10, 'clean' => true];
                $st['score'][$k] = 10;
            } else {
                unset($st['pick'][$k], $st['score'][$k]);
            }
        }
    }
    return $banned;
}

/**
 * Teks kredit sumber untuk caption (wajib untuk lisensi Creative Commons "BY"): video YouTube CC per channel,
 * foto Wikimedia (pembuat + lisensi), stock Magnific. Bahan sendiri tidak dicantumkan.
 */
function nar_credits(array $sources): string
{
    $yt = $ph = $mg = [];
    foreach ($sources as $s) {
        $ch = trim((string) ($s['channel'] ?? ''));
        if (!empty($s['photo'])) {
            $ph[] = trim((string) ($s['credit'] ?? '')) ?: $ch;
        } elseif (str_starts_with($ch, 'Magnific')) {
            $mg[] = 'Magnific';
        } elseif (!empty($s['cc']) && $ch !== '') {
            $yt[] = $ch;
        }
    }
    $l = [];
    if ($yt = array_unique($yt)) {
        $l[] = 'Footage: ' . implode(', ', $yt) . ' (YouTube, CC BY)';
    }
    if ($ph = array_unique(array_filter($ph))) {
        $l[] = 'Foto: ' . implode('; ', $ph);
    }
    if ($mg) {
        $l[] = 'Stock footage: Magnific';
    }
    return $l ? mb_substr('Kredit — ' . implode(' · ', $l), 0, 900) : '';
}

function run_narasi_build(string $id, array $job, string $tmpDir, string $cancelFlag): void
{
    require_once __DIR__ . '/gemini.php';
    $cid = $job['campaign_id'];
    $c = read_campaign($cid);
    if (!$c || ($c['kind'] ?? '') !== 'narasi') {
        throw new RuntimeException('Data video narasi tidak ditemukan.');
    }
    $set = nar_settings_clean($c['narasi_set'] ?? []);
    nar_vertical($set['ratio'] !== '1:1');
    nar_safe($set['safe']);
    $stage = fn(string $s, int $p) => update_job($id, ['status' => 'converting', 'stage' => $s, 'progress' => $p]);
    $check = function () use ($cancelFlag) {
        if (file_exists($cancelFlag)) {
            throw new Cancelled();
        }
    };

    // Tahap 2 (setelah user mengecek footage): lanjut merakit dari hasil tahap 1 yang disimpan
    if (($job['phase'] ?? '') === 'render' && $set['visual'] === 'anim') {
        require_once __DIR__ . '/anim_lib.php';
        anim_build($id, $job, $tmpDir, $cancelFlag, anim2d_state($id));
        return;
    }
    if (($job['phase'] ?? '') === 'render') {
        nar_build_render($id, $job, $tmpDir, $cancelFlag, nar_review_restore($id, $tmpDir));
        return;
    }

    // 1. Riset fakta (Google Search) → naskah hanya dari fakta itu → cek fakta
    $brand = nar_brand_clean(($c['brand'] ?? null) ? ['on' => 1] + $c['brand'] : null);
    $stage($brand ? 'Mengumpulkan info produk…' : 'Riset fakta di Google…', 2);
    $research = $brand ? nar_brand_research($brand, $set['lang']) : nar_research($c['topic'], $set['lang']);
    if (!$research['ok']) {
        throw new RuntimeException($brand ? 'Info produk terlalu sedikit. Isi minimal 2 keunggulan produk, atau tambahkan link produk.' : nar_research_error($research));
    }
    $check();
    // Bahan dari user (poster / foto / video): ikut dinarasikan & tampil di video
    $assets = array_map(fn($a) => $a + ['thumb' => nar_asset_dir($cid) . "/{$a['aid']}.jpg"], nar_assets($cid));
    $sc = nar_script($c, $set, $stage, $cancelFlag, $research, $assets);
    $scenes = $sc['scenes'];

    // 2. Voice over & waktu tiap adegan
    $voice = $set['voice'];
    if ($voice === 'auto') {
        $usedV = array_column($c['variants'] ?? [], 'voice');
        $free = array_values(array_diff(ART_VOICES, array_slice($usedV, -4)));
        $voice = $free ? $free[array_rand($free)] : ART_VOICES[array_rand(ART_VOICES)];
    }
    $stage("Membuat voice over (suara $voice)…", 10);
    $script = implode("\n", array_column($scenes, 'text'));
    $vo = "$tmpDir/vo.wav";
    $wav16 = "$tmpDir/vo16.wav";
    $words = art_vo_words($script, $vo, $wav16, $set['lang'], $tmpDir, $cancelFlag,
        fn() => art_tts($script, $voice, (string) $sc['tone'], $set['lang'], $vo, $cancelFlag,
            'Narator video dokumenter pendek di TikTok/Reels yang bercerita dengan seru'));
    $voDur = (float) cprobe($vo)['duration'];
    if ($voDur < 3) {
        throw new RuntimeException('Voice over terlalu pendek, coba lagi.');
    }
    $stage('Menyelaraskan adegan dengan suara…', 16);
    $total = round($voDur + 0.7, 3);
    $times = art_scene_times($scenes, $words, $total);
    if ($set['visual'] === 'anim') {
        // Clip animasi: visual dirender dari storyboard (tanpa cari footage / cek footage)
        require_once __DIR__ . '/anim_lib.php';
        anim_build($id, $job, $tmpDir, $cancelFlag, compact('set', 'sc', 'scenes', 'research', 'voice', 'script', 'total', 'times', 'words', 'vo'));
        return;
    }
    $need = array_map(fn($t) => round($t[1] - $t[0], 3), $times);

    // Potongan footage ± 2,5–5 detik dengan panjang bervariasi (ritme tidak konstan): kalimat pendek (< 2,2 dtk) menyambung potongan
    // sebelumnya, kalimat panjang dipecah 2–3; titik potong ditempel ke jeda antar kata supaya cut jatuh di sela ucapan.
    $gapsW = [];
    for ($i = 0; $i + 1 < count($words); $i++) {
        $gapsW[] = ($words[$i][1] + $words[$i + 1][0]) / 2;
    }
    $snapW = function (float $t, float $lo, float $hi) use ($gapsW): float {
        $best = $t;
        $bd = 0.7;
        foreach ($gapsW as $g) {
            if ($g > $lo && $g < $hi && abs($g - $t) < $bd) {
                [$best, $bd] = [$g, abs($g - $t)];
            }
        }
        return max($lo, min($hi, $best));
    };
    mt_srand(crc32($c['id'] . count($c['builds'] ?? [])));
    $sty = nar_style($set['style']);   // ritme shot sesuai style video
    [$minShot, $mergeMax, [$split2, $split3]] = [$sty['shot_min'], $sty['merge_max'], $sty['split']];
    $slots = [];
    foreach ($scenes as $k => $s) {
        [$a, $b] = $times[$k];
        $len = $b - $a;
        $last = $slots ? count($slots) - 1 : -1;
        if ($s['asset'] !== '') {
            $slots[] = ['scene' => $k, 'a' => $a, 'b' => $b, 'asset' => $s['asset']];   // bahan user: satu potongan utuh selama kalimatnya
            continue;
        }
        if ($last >= 0 && $len < $minShot && empty($slots[$last]['asset']) && $slots[$last]['b'] - $slots[$last]['a'] + $len < $mergeMax) {
            $slots[$last]['b'] = $b;   // kalimat pendek: shot sebelumnya berlanjut
            continue;
        }
        $n = $len < $split2 ? 1 : ($len < $split3 ? 2 : 3);
        $cut = [$a];
        for ($j = 1; $j < $n; $j++) {
            $t = $a + $len * $j / $n + (mt_rand(-100, 100) / 100) * 0.18 * $len / $n;   // panjang potongan tidak sama persis
            $cut[] = $snapW($t, $cut[$j - 1] + $minShot, $b - $minShot * ($n - $j));
        }
        $cut[] = $b;
        for ($j = 0; $j < $n; $j++) {
            $slots[] = ['scene' => $k, 'a' => $cut[$j], 'b' => $cut[$j + 1]];
        }
    }
    foreach ($slots as &$sl) {
        $sl['need'] = round($sl['b'] - $sl['a'], 3);
    }
    unset($sl);

    // 3. Cari kandidat: liputan / dokumenter utama topik dulu, lalu per adegan (kata kunci utama & alternatif), lalu disaring dari judulnya
    $stage('Mencari footage di YouTube…', 20);
    $cands = [];
    $add = function (array $list, int $max) use (&$cands) {
        foreach (array_slice($list, 0, $max) as $v) {
            $cands[$v['id']] ??= $v;
        }
    };
    foreach ($sc['search'] ?: [$c['topic']] as $q) {
        $check();
        $add(nar_search($q, 6, $cancelFlag), 5);
    }
    $seen = [];
    foreach ($scenes as $s) {
        foreach (array_filter([$s['query'], $s['query2']]) as $q) {
            $key = mb_strtolower($q);
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $check();
            $add(nar_search($q, 5, $cancelFlag), 3);
        }
    }
    // Video 9:16: tambah YouTube Shorts (vertikal asli → tampil penuh tanpa dipotong / diperbesar)
    if (nar_vertical()) {
        $stage('Mencari footage vertikal (YouTube Shorts)…', 22);
        foreach (array_slice(array_values(array_unique(array_merge($sc['search'] ?: [$c['topic']], array_column($scenes, 'query')))), 0, 8) as $q) {
            if (trim((string) $q) === '') {
                continue;
            }
            $check();
            $add(nar_search($q, 6, $cancelFlag, true), 3);
        }
    }
    if (!$cands && !$set['safe']) {
        throw new RuntimeException('Footage tidak ditemukan di YouTube untuk topik ini. Coba topik / judul lain.');
    }
    if ($cands) {
        $stage('Memilah kandidat footage yang relevan (' . count($cands) . ' video)…', 24);
        $maxVid = min(24, NAR_MAX_VIDEOS + (int) floor(max(0, $set['dur'] - 30) / 10));
        $cands = array_slice(nar_filter_cands($c['topic'], $scenes, $cands), 0, $maxVid, true);
    }
    // Mode aman: pastikan lisensi tiap video memang Creative Commons (bukan hanya dari filter pencarian)
    if ($set['safe'] && $cands) {
        $stage('Memeriksa lisensi Creative Commons…', 25);
        $cc = nar_cc_check(array_keys($cands));
        $cands = array_filter($cands, fn($v) => !empty($cc[$v['id']]));
    }

    // 4. AI menonton kandidat; berhenti lebih awal kalau tiap slot sudah punya cukup momen bagus
    $moments = [];
    $n = 0;
    $shot = max(array_column($slots, 'need'));
    foreach ($cands as $v) {
        $check();
        $n++;
        $stage("AI menonton footage $n/" . count($cands) . ': ' . mb_substr($v['title'], 0, 50) . '…', 26 + (int) (34 * $n / count($cands)));
        try {
            array_push($moments, ...nar_watch($v, $scenes, array_fill(0, count($scenes), $shot), $cancelFlag, $c['topic']));
        } catch (Cancelled $e) {
            throw $e;
        } catch (Throwable $e) {
            continue;   // video ini tidak bisa ditonton: lewati
        }
        $good = [];
        foreach ($moments as $m) {
            if ($m['score'] >= 7) {
                $good[$m['scene']] = ($good[$m['scene']] ?? 0) + 1;
            }
        }
        $enough = true;
        foreach ($scenes as $k => $s) {
            if (($good[$k] ?? 0) < count(array_filter($slots, fn($x) => $x['scene'] === $k)) + 1) {
                $enough = false;
            }
        }
        if ($enough && $n >= 4) {
            break;
        }
    }
    // 4b. Stock footage Magnific (kalau API key diisi): dicari dengan kata kunci b-roll tiap adegan, dinilai AI dari thumbnail-nya.
    //     Hanya yang terpilih yang diunduh nanti.
    if (magnific_key() !== '') {
        $stage('Mencari stock footage di Magnific…', 60);
        $items = [];
        $seenQ = [];
        foreach ($scenes as $k => $s) {
            $q = mb_strtolower(trim($s['query2'] ?: $s['visual']));
            if ($q === '' || isset($seenQ[$q])) {
                continue;
            }
            $seenQ[$q] = true;
            $check();
            foreach (magnific_search($s['query2'] ?: mb_substr($s['visual'], 0, 80), 3, nar_vertical()) as $v) {
                $cands[$v['id']] ??= $v;
                $jpg = "$tmpDir/mgt_{$v['mid']}_$k.jpg";
                $ch = http_init($v['thumb']);
                curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_FOLLOWLOCATION => true]);
                $img = curl_exec($ch);
                if (is_string($img) && strlen($img) > 1000 && (int) curl_getinfo($ch, CURLINFO_HTTP_CODE) === 200) {
                    file_put_contents($jpg, $img);
                    $items["$k|{$v['id']}"] = [$jpg, $s];
                }
                curl_close($ch);
            }
        }
        foreach (array_chunk($items, 8, true) as $grp) {
            $check();
            foreach (nar_verify_batch($grp, $c['topic']) as $key => $score) {
                [$k, $vid] = explode('|', $key, 2);
                $moments[] = ['scene' => (int) $k, 'vid' => $vid, 'start' => round(min(1.0, $cands[$vid]['dur'] * 0.1), 2),
                    'end' => $cands[$vid]['dur'], 'score' => $score, 'clean' => true] + (!empty($cands[$vid]['vertical']) ? ['vertical' => true] : []);
            }
        }
    }
    // 4c. Foto HD (style bertanda 'photos', mis. Sinematik Foto): foto artikel sumber riset + Wikimedia Commons, dicocokkan AI sekaligus.
    //     Mode aman: selalu dicari (footage bebas lebih sedikit), tapi hanya dari Wikimedia Commons (foto artikel berita berhak cipta).
    // Selalu dicari (bukan hanya style foto): foto subjek jadi pengganti footage yang tidak lolos, daripada menyambung footage acak
    {
        $check();
        $stage($set['safe'] ? 'Mencari foto berlisensi bebas di Wikimedia…' : 'Mencari foto HD dari artikel & Wikimedia…', 62);
        try {
            $photos = nar_collect_photos($cid, $research, $scenes, $c['topic'], $set['safe']);
            if ($photos) {
                $stage('Mencocokkan ' . count($photos) . ' foto dengan narasi…', 63);
                $cands += $photos;
                // Style tanpa foto (mis. Berita): foto hanya cadangan, tidak bersaing dengan footage video di pilihan utama
                $pm = nar_photo_moments($photos, $scenes, $c['topic']);
                if (empty($sty['photos']) && !$set['safe']) {
                    $pm = array_map(fn($x) => $x + ['fb_only' => true], $pm);
                }
                array_push($moments, ...$pm);
            }
        } catch (Cancelled $e) {
            throw $e;
        } catch (Throwable) {
            // foto gagal dicari: tetap jalan dengan footage video saja
        }
    }
    if (!$moments && count(array_filter($slots, fn($x) => !empty($x['asset']))) < count($slots)) {
        throw new RuntimeException($set['safe']
            ? 'Footage berlisensi bebas yang cocok tidak ditemukan untuk topik ini. Tambahkan bahan sendiri, isi API key Magnific, atau matikan mode aman hak cipta.'
            : 'AI tidak menemukan potongan footage yang cocok. Coba judul / topik lain.');
    }
    $pick = nar_pick($moments, $slots, nar_name_guard($scenes, array_map(fn($v) => (string) ($v['title'] ?? ''), $cands)));
    // Potongan bahan user: tidak dicari / diunduh / dicek AI
    $userSlots = [];
    foreach ($slots as $k => $sl) {
        if (!empty($sl['asset']) && ($a = current(array_filter($assets, fn($x) => $x['aid'] === $sl['asset'])))) {
            $cands['ua_' . $a['aid']] = nar_asset_cand($cid, $a);
            $pick[$k] = ['scene' => $sl['scene'], 'vid' => 'ua_' . $a['aid'], 'start' => 0, 'score' => 10, 'clean' => true];
            $userSlots[$k] = true;
        }
    }

    // 5. Unduh potongan terpilih & render tiap slot ke kanvas 9:16 (cut to cut mengikuti kalimat)
    [$W, $H] = $set['ratio'] === '1:1' ? [1080, 1080] : [1080, 1920];
    $fps = 30;
    $parts = [];
    $sources = [];
    $lastOk = null;
    // 5a. Pilihan pertama semua potongan diunduh bersamaan (4 sekaligus), lalu dicek per kelompok 8 frame dalam satu panggilan AI
    $slen = [];
    foreach ($slots as $k => $sl) {
        $f0 = (int) round($sl['a'] * $fps);
        $f1 = $k === count($slots) - 1 ? (int) ceil($total * $fps) : (int) round($sl['b'] * $fps);
        $slen[$k] = max(2, $f1 - $f0) / $fps;
    }
    // Unduh paralel + cek per kelompok; dipakai untuk pilihan pertama & tiap putaran pengganti. Hasil: [k => skor] (null = tidak bisa dicek)
    $geo = [];   // "$tag$k" => kotak objek utama dari AI (patokan potongan vertikal saat dirender)
    $fetch = function (array $want, string $tag, int $p0, int $p1) use (&$cands, &$geo, $slen, $tmpDir, $cancelFlag, $stage, $check, $scenes, $slots, $c, $W, $H): array {
        // Pesan terakhir yt-dlp / ffmpeg tiap unduhan dicatat di dl.log (dulu dibuang, jadi penyebab gagal tidak bisa dilacak)
        $mk = fn(array $keys) => array_map(fn($k) => '({ ' . nar_download_cmd($want[$k]['vid'], $want[$k]['start'], $slen[$k], (float) $cands[$want[$k]['vid']]['dur'],
            "$tmpDir/$tag$k.mp4") . '; echo "[' . $tag . $k . ' ' . $want[$k]['vid'] . '] exit $?"; } 2>&1 | grep -v "^frame=" | tail -n 4 >> ' . sh_arg("$tmpDir/dl.log") . ')',
            array_combine($keys, $keys));
        $okOf = fn(int $k) => nar_download_done("$tmpDir/$tag$k.mp4", nar_seg_min($slen[$k], (float) $want[$k]['start'], (float) $cands[$want[$k]['vid']]['dur']));
        nar_parallel($mk(array_keys($want)), 4, $cancelFlag, fn($d, $n) => $stage("Mengunduh potongan footage $d/$n…", $p0 + (int) (($p1 - $p0) * 0.6 * $d / max(1, $n))));
        $ok = [];
        foreach (array_keys($want) as $k) {
            $ok[$k] = $okOf($k);
        }
        // Unduhan yang gagal diulang sekali, lebih pelan (2 sekaligus): kegagalan biasanya sementara (YouTube menolak / koneksi putus)
        $again = array_keys(array_filter($ok, fn($v) => !$v));
        if ($again) {
            sleep(3);
            nar_parallel($mk($again), 2, $cancelFlag, fn($d, $n) => $stage("Mengulang unduhan yang gagal $d/$n…", $p0 + (int) (($p1 - $p0) * 0.7)));
            foreach ($again as $k) {
                $ok[$k] = $okOf($k);
            }
        }
        $items = [];
        $got = [];
        $tm = [];
        foreach (array_keys($want) as $k) {
            $f = "$tmpDir/$tag$k.mp4";
            if (!$ok[$k]) {
                continue;
            }
            $got[$k] = null;
            [$a0, , $aa] = nar_dl_range($want[$k]['start'], $slen[$k], (float) $cands[$want[$k]['vid']]['dur']);
            $d = min((float) cprobe($f)['duration'] - 0.1, $aa - $a0 + $slen[$k] / 2);   // tengah potongan yang akan dipakai
            $tm[$k] = max(0.3, $d);
            sh_exec(sh_arg(FFMPEG) . ' -hide_banner -nostdin -y -loglevel error -ss ' . sprintf('%.2f', max(0.3, $d)) . ' -i ' . sh_arg($f)
                . ' -frames:v 1 -vf scale=384:-2 -q:v 5 ' . sh_arg("$tmpDir/$tag$k.jpg"));
            if (is_file("$tmpDir/$tag$k.jpg")) {
                $items[$k] = ["$tmpDir/$tag$k.jpg", $scenes[$slots[$k]['scene']]];
            }
        }
        $groups = array_chunk($items, 8, true);
        foreach ($groups as $g => $grp) {
            $check();
            $stage('Memeriksa kecocokan footage (' . ($g + 1) . '/' . count($groups) . ')…', $p0 + (int) (($p1 - $p0) * (0.7 + 0.3 * ($g + 1) / count($groups))));
            $g = [];
            foreach (nar_verify_batch($grp, $c['topic'], $g) as $k => $v) {
                $got[$k] = $v;
            }
            foreach (array_keys($grp) as $k) {
                // Kualitas di kanvas akhir: sumber yang terpaksa diperbesar jauh (mis. 720p dipotong vertikal = 2,7×) terlihat buram,
                // dan objek yang lebih lebar dari potongan vertikal pasti terpotong → skor diturunkan supaya dicarikan pengganti
                $inf = cprobe("$tmpDir/$tag$k.mp4");
                [$frac, $up] = nar_frame_fit((int) $inf['width'], (int) $inf['height'], $W, $H);
                $box = $g[$k] ?? null;
                if ($got[$k] !== null) {
                    $got[$k] = min($got[$k], $up > 2.2 ? 4 : ($up > 1.85 ? 5 : 10));
                    if ($box && $frac < 0.9 && $box[2] - $box[0] > $frac * 0.95) {
                        $got[$k] = min($got[$k], 4);
                    }
                }
                $geo["$tag$k"] = $box ? ['box' => $box, 't' => $tm[$k], 'vid' => $want[$k]['vid'], 'start' => (float) $want[$k]['start']] : null;
            }
        }
        return $got;
    };
    // Foto (ph_) tidak diunduh / dicek lagi: sudah dinilai AI saat dicocokkan
    $photoSlots = array_filter($pick, fn($m) => str_starts_with($m['vid'], 'ph_'));
    $score = $fetch(array_diff_key($pick, $userSlots, $photoSlots), 'seg', 60, 78);   // slot => skor (null = tidak bisa dicek); slot tanpa entri = gagal unduh
    foreach ($userSlots as $k => $_) {
        $score[$k] = 10;
    }
    foreach ($photoSlots as $k => $m) {
        $score[$k] = (float) $m['score'];
    }
    $tried = [];
    foreach ($pick as $k => $m) {
        $tried[$k][] = $m['vid'] . '@' . $m['start'];
    }
    // 5b. Putaran pengganti (maks. 2): slot yang gagal / skornya < 6 dicarikan momen lain sekaligus, dipakai kalau skornya lebih baik
    for ($round = 0; $round < 2; $round++) {
        $bad = array_filter(array_keys($slots), fn($k) => !array_key_exists($k, $score) || ($score[$k] !== null && $score[$k] < 6));
        if (!$bad) {
            break;
        }
        $alt = [];
        foreach ($bad as $k) {
            $sl = $slots[$k];
            $taken = [];
            foreach ([$pick, $alt] as $set2) {   // potongan lain (pilihan sekarang & pengganti putaran ini) tidak boleh bertabrakan
                foreach ($set2 as $j => $p) {
                    if ($j !== $k) {
                        $taken[$p['vid']][] = [$p['start'], $p['start'] + ($slen[$j] ?? 2)];
                    }
                }
            }
            $c2 = array_filter($moments, function ($x) use ($sl, $tried, $taken, $k, $slen) {
                if ($x['score'] < NAR_MIN_SCORE || abs($x['scene'] - $sl['scene']) > 1 || in_array($x['vid'] . '@' . $x['start'], $tried[$k] ?? [], true)
                    || nar_is_local($x['vid'])) {
                    return false;
                }
                foreach ($taken[$x['vid']] ?? [] as [$a, $b]) {
                    if ($x['start'] < $b + 0.3 && $x['start'] + $slen[$k] > $a - 0.3) {
                        return false;
                    }
                }
                return true;
            });
            usort($c2, fn($x, $y) => (($y['scene'] === $sl['scene']) * 3 + $y['score'] + $y['clean']) <=> (($x['scene'] === $sl['scene']) * 3 + $x['score'] + $x['clean']));
            if ($c2) {
                $alt[$k] = $c2[0] + ['fallback' => $c2[0]['scene'] !== $sl['scene']];
                $tried[$k][] = $c2[0]['vid'] . '@' . $c2[0]['start'];
            }
        }
        if (!$alt) {
            break;
        }
        $check();
        $res = $fetch($alt, "r{$round}_", 78 + 6 * $round, 84 + 6 * $round);
        foreach ($res as $k => $v) {
            $old = array_key_exists($k, $score) ? ($score[$k] ?? 6) : -1;
            if (($v ?? 6) > $old) {
                rename("$tmpDir/r{$round}_$k.mp4", "$tmpDir/seg$k.mp4");
                @rename("$tmpDir/r{$round}_$k.jpg", "$tmpDir/seg$k.jpg");
                $geo["seg$k"] = $geo["r{$round}_$k"] ?? null;
                $pick[$k] = $alt[$k];
                $score[$k] = $v;
            }
        }
    }

    $geo = array_filter(array_combine(array_keys($slots), array_map(fn($k) => $geo["seg$k"] ?? null, array_keys($slots))));
    $st = compact('set', 'sc', 'scenes', 'research', 'voice', 'script', 'total', 'times', 'slots', 'slen', 'moments', 'cands', 'pick', 'score',
        'tried', 'W', 'H', 'fps', 'geo');
    if ($set['review']) {
        // Berhenti dulu: user mengecek sumber tiap potongan (link + detik), bisa mengganti / menolak / memakai bahan sendiri
        nar_review_save($id, $cid, $tmpDir, $st);
        return;
    }
    nar_build_render($id, $job, $tmpDir, $cancelFlag, $st);
}

/** Tahap 2: rakit potongan (setelah dicek user kalau mode cek footage aktif), gabung dengan voice over, jadikan room + proyek. */
/**
 * Style Penjelasan Langkah: lapisan teks editor untuk penanda langkah (kiri atas, "3/5 · Urug"), daftar semua langkah di scene pengantar,
 * dan label keterangan per scene. $times = [scene => [mulai, selesai]] detik. Mengembalikan [teks, scene pengantar (-1 = tidak ada)].
 */
function nar_step_texts(array $scenes, array $steps, array $times, string $ratio): array
{
    $sq = $ratio === '1:1';
    $base = ['bold' => false, 'italic' => false, 'underline' => false, 'spacing' => 0, 'opacity' => 100, 'stroke' => '#000000', 'stroke_w' => 0];
    $id = fn($p, $k) => $p . $k . bin2hex(random_bytes(2));
    $texts = [];
    $N = count($steps);
    $intro = -1;
    if ($N >= 2) {
        // Rentang tiap langkah: scene pertama s/d scene terakhir bernomor langkah itu
        $rng = [];
        foreach ($scenes as $k => $sc) {
            $n = (int) ($sc['step'] ?? 0);
            if ($n >= 1 && isset($times[$k])) {
                $rng[$n] = [min($rng[$n][0] ?? INF, $times[$k][0]), max($rng[$n][1] ?? 0, $times[$k][1])];
            }
        }
        ksort($rng);
        foreach ($rng as $n => [$a, $b]) {
            $texts[] = $base + ['id' => $id('st', $n), 'text' => $n . '/' . $N . '  ·  ' . $steps[$n - 1], 's' => round($a, 3), 'e' => round($b, 3),
                'x' => 0.06, 'y' => $sq ? 0.226 : 0.075, 'font' => 'montserrat', 'size' => 60, 'weight' => 800, 'align' => 'left',
                'color' => '#FFFFFF', 'bg' => '#1B2340', 'bg_opacity' => 92, 'anim' => ['in' => 'left', 'out' => 'fade', 'din' => 0.3, 'dout' => 0.2]];
        }
        // Scene pengantar ("Ada 5 langkah"): scene tanpa nomor tepat sebelum langkah 1 → daftar semua langkah, muncul bergantian
        $first = null;
        foreach ($scenes as $k => $sc) {
            if ((int) ($sc['step'] ?? 0) === 1) {
                $first = $k;
                break;
            }
        }
        if ($first !== null && $first > 0 && (int) ($scenes[$first - 1]['step'] ?? 0) === 0 && isset($times[$first - 1])) {
            [$a, $b] = $times[$first - 1];
            if ($b - $a >= 1.2) {
                $intro = $first - 1;
                $y0 = $sq ? 0.3 : 0.27;
                foreach ($steps as $i => $name) {
                    $t = $a + 0.1 + $i * min(0.18, ($b - $a - 0.6) / $N);
                    $texts[] = $base + ['id' => $id('sl', $i), 'text' => ($i + 1) . '  ' . $name, 's' => round($t, 3), 'e' => round($b - 0.05, 3),
                        'x' => $i % 2 ? 0.73 : 0.27, 'y' => round($y0 + intdiv($i, 2) * ($sq ? 0.06 : 0.066), 4), 'font' => 'montserrat', 'size' => 58,
                        'weight' => 800, 'align' => 'center', 'color' => '#FFFFFF', 'bg' => '#1B2340', 'bg_opacity' => 92,
                        'anim' => ['in' => 'pop', 'out' => 'fade', 'din' => 0.3, 'dout' => 0.2]];
                }
            }
        }
    }
    // Label keterangan (benda / istilah yang dijelaskan): chip gelap kecil di tengah layar
    foreach ($scenes as $k => $sc) {
        $lb = trim((string) ($sc['label'] ?? ''));
        if ($lb === '' || $k === $intro || !isset($times[$k]) || $times[$k][1] - $times[$k][0] < 1.2) {
            continue;
        }
        [$a, $b] = $times[$k];
        $texts[] = $base + ['id' => $id('lb', $k), 'text' => $lb, 's' => round($a + 0.3, 3), 'e' => round($b - 0.1, 3),
            'x' => 0.5, 'y' => $sq ? 0.6 : 0.56, 'font' => 'montserrat', 'size' => 56, 'weight' => 700, 'align' => 'center',
            'color' => '#FFFFFF', 'bg' => '#1B2340', 'bg_opacity' => 88, 'anim' => ['in' => 'up', 'out' => 'fade', 'din' => 0.3, 'dout' => 0.2]];
    }
    return [$texts, $intro];
}

/** Subtitle style Penjelasan Langkah: 2–3 kata, huruf biasa, kata yang diucapkan diberi kotak kuning (bisa diubah di editor). */
function nar_step_sub_style(): array
{
    return ['font' => 'montserrat', 'weight' => 800, 'size' => 84, 'uppercase' => false, 'chunk' => 3, 'color' => '#FFFFFF', 'highlight' => '#FFD400',
        'stroke' => '#000000', 'stroke_w' => 6, 'hl' => true, 'hl_style' => 'box', 'hl_tc' => '#111111', 'hl_pop' => false, 'fx' => 'none'];
}

function nar_build_render(string $id, array $job, string $tmpDir, string $cancelFlag, array $st): void
{
    require_once __DIR__ . '/gemini.php';
    $cid = $job['campaign_id'];
    $c = read_campaign($cid);
    if (!$c) {
        throw new RuntimeException('Data video narasi tidak ditemukan.');
    }
    $stage = fn(string $s, int $p) => update_job($id, ['status' => 'converting', 'stage' => $s, 'progress' => $p]);
    $check = function () use ($cancelFlag) {
        if (file_exists($cancelFlag)) {
            throw new Cancelled();
        }
    };
    extract($st);
    nar_vertical($H > $W);
    $vo = "$tmpDir/vo.wav";
    $parts = [];
    $sources = [];
    $lastOk = null;
    $banned = nar_apply_decisions($job['decisions'] ?? [], $st, $tmpDir, $cancelFlag, $stage, $c);
    extract($st);   // pick / score / tried / cands sudah diperbarui sesuai pilihan user

    // 5c. Rakit tiap slot: footage yang lolos; yang tetap di bawah standar (mis. layar teks) diganti momen bagus lain yang belum terpakai,
    //     baru kalau habis menyambung potongan sebelumnya (sebentar saja)
    $usedR = [];   // [vid => [[a, b], …]] bagian video yang sudah dipakai / direncanakan untuk slot yang lolos
    foreach ($pick as $j => $p) {
        if (array_key_exists($j, $score) && ($score[$j] ?? 6) >= 5) {
            $usedR[$p['vid']][] = [$p['start'], $p['start'] + $slen[$j]];
        }
    }
    $contRun = 0.0;
    $photoUse = [];   // [foto => berapa kali dipakai] untuk foto pengganti (dipakai ulang secukupnya, tidak berurutan)
    // Style video: transisi antar shot (tiap shot kecuali yang terakhir diperpanjang selama transisi, ditumpuk dengan shot berikutnya),
    // zoom pelan & butiran film
    $sty = nar_style($set['style'] ?? '');
    $xfN = $sty['trans'] ? max(2, (int) round($sty['tdur'] * $fps)) : 0;
    $slotFrames = [];
    $partVid = [];
    $layers = [];   // [slot => lapisan video terpisah untuk editor (file, ukuran, posisi awal)]
    // Unduhan pengganti saat merakit: tiap unduhan maks. 90 dtk & total maks. 10 menit per video. Dulu tiap unduhan boleh 5 menit
    // (3 pengganti + 2 sambungan per potongan), satu render bisa tertahan ±1,5 jam di "Memotong footage" karena YouTube macet.
    $dlSpent = 0.0;
    $dlBudget = 600;
    $dl = function (string $v, float $a, float $len, string $out) use (&$dlSpent, $dlBudget, $cands, $cancelFlag): bool {
        if ($dlSpent >= $dlBudget) {
            return false;
        }
        $t = microtime(true);
        $r = nar_download($v, $a, $len, (float) $cands[$v]['dur'], $out, $cancelFlag, (int) max(30, min(90, $dlBudget - $dlSpent)));
        $dlSpent += microtime(true) - $t;
        return $r;
    };
    $clash = nar_name_guard($scenes, array_map(fn($v) => (string) ($v['title'] ?? ''), $cands));
    foreach ($slots as $k => $sl) {
        $check();
        $stage('Memotong footage ' . ($k + 1) . '/' . count($slots) . '…', 90 + (int) (2 * $k / count($slots)));
        $f0 = (int) round($sl['a'] * $fps);
        $f1 = $k === count($slots) - 1 ? (int) ceil($total * $fps) : (int) round($sl['b'] * $fps);
        $frames = max(2, $f1 - $f0);
        $slotFrames[$k] = $frames;
        $len = $frames / $fps;
        $outF = $frames + ($k < count($slots) - 1 ? $xfN : 0);   // + ekor untuk transisi
        // Zoom pelan hanya untuk foto / gambar diam (supaya tidak terasa beku); footage video dibiarkan apa adanya
        $post = nar_push_filter((float) $sty['push'], $outF, $W, $H, $fps) . nar_grain_filter((int) $sty['grain']);
        $seg = "$tmpDir/seg$k.mp4";
        $m = $pick[$k] ?? null;
        $isAsset = fn($m) => $m && nar_is_local($m['vid']) && isset($cands[$m['vid']]) && is_file($cands[$m['vid']]['file'] ?? '');
        if ($isAsset($m)) {
            // Bahan user / foto HD: tampil utuh & proporsional (tidak terpotong) di atas latar blur dari gambarnya sendiri
            // (foto yang bentuknya hampir sama dengan kanvas & cukup tajam: penuh layar)
            asset_slot:
            $out = sprintf('%s/s%02d.mp4', $tmpDir, $k);
            $cv = $cands[$m['vid']];
            if (!empty($cv['photo'])) {
                // Foto: video vertikal → penuh layar dengan potongan mengikuti subjek (gaya short); 1:1 → penuh kalau bentuknya hampir sama
                $cv['cover'] = $H > $W || abs(($cv['w'] / max(1, $cv['h'])) / ($W / $H) - 1) < 0.25 && min($cv['w'] / $W, $cv['h'] / $H) >= 0.85;
                if ($cv['cover']) {
                    [$cv['cx'], $cv['cy']] = nar_subject_center($cv['file'], 0, 0, true);
                }
            }
            nar_render_asset($cv, (float) $m['start'], $outF, $fps, $W, $H, $out, $cancelFlag, $post);
            $lay = nar_layer_asset($cv, (float) $m['start'], $outF, $fps, $W, $H, (float) $sty['push'], (int) $sty['grain'], "$tmpDir/L$k.mp4", $cancelFlag);
            if ($lay) {
                $same = abs(($cv['w'] / max(1, $cv['h'])) / ($W / $H) - 1) < 0.03;
                $layers[$k] = $lay + (!empty($cv['cover'])
                    ? nar_layer_place($lay['iw'], $lay['ih'], $W, $H, 'cover', (float) ($cv['cx'] ?? 0.5), (float) ($cv['cy'] ?? 0.5))
                    : nar_layer_place($lay['iw'], $lay['ih'], $W, $H, $same ? 'fit' : 'contain', 0.5, 0.5, round($W * 0.9 / 2) * 2, round($H * 0.88 / 2) * 2))
                    + ['name' => mb_substr((string) $cv['title'], 0, 60)];
            }
            $parts[] = $out;
            $partVid[$k] = $m['vid'];
            $photo = !empty($cv['photo']);
            $photoUse[$m['vid']] = ($photoUse[$m['vid']] ?? 0) + 1;
            $sources[] = ['scene' => $sl['scene'], 'text' => $scenes[$sl['scene']]['text'], 'vid' => $m['vid'], 'title' => $cv['title'],
                'url' => $photo ? (string) $cv['url'] : '', 'channel' => $photo ? (string) $cv['channel'] : 'Bahan sendiri', 'start' => round((float) $m['start'], 2),
                'len' => round($len, 2), 'score' => $photo ? ($m['score'] ?? null) : null, 'fallback' => !empty($m['fallback']), 'user' => !$photo, 'photo' => $photo,
                'credit' => (string) ($cv['credit'] ?? '')];
            [$lastOk, $contRun] = [null, 0.0];
            continue;
        }
        // Potongan rusak / terputus (unduhan tidak utuh) dibuang dulu supaya diganti footage lain, bukan menggagalkan render
        $segOk = $m && nar_seg_valid($seg, nar_seg_min($len, (float) $m['start'], (float) ($cands[$m['vid']]['dur'] ?? 0)));
        if (!$segOk) {
            @unlink($seg);
        }
        $ok = $segOk && array_key_exists($k, $score) && (($score[$k] ?? 6) >= 5 || !$lastOk);
        if (!$ok) {
            // Momen bagus lain yang belum terpakai (adegan mana saja, diutamakan adegan ini & tetangganya), dicek dulu frame-nya.
            // Lebih baik daripada terus menyambung video sebelumnya (dulu: satu video bisa jalan 40+ detik termasuk intro / logo / wawancara).
            $pool = $dlSpent >= $dlBudget ? [] : array_filter($moments, function ($x) use ($usedR, $tried, $k, $len, $banned, $clash, $sl) {
                if (nar_is_local($x['vid']) || $x['score'] < NAR_MIN_SCORE || !$x['clean'] && $x['score'] < 8 || in_array($x['vid'] . '@' . $x['start'], $tried[$k] ?? [], true)
                    || $clash($x, $sl['scene'])) {
                    return false;
                }
                foreach ([...($usedR[$x['vid']] ?? []), ...($banned[$x['vid']] ?? [])] as [$a, $b]) {
                    if ($x['start'] < $b + 0.3 && $x['start'] + $len > $a - 0.3) {
                        return false;
                    }
                }
                return true;
            });
            $near = fn($x) => max(0, 3 - abs($x['scene'] - $sl['scene']));
            usort($pool, fn($x, $y) => ($y['score'] + $near($y) + ($y['vid'] !== ($lastOk[0] ?? '') ? 1 : 0)) <=> ($x['score'] + $near($x) + ($x['vid'] !== ($lastOk[0] ?? '') ? 1 : 0)));
            foreach (array_slice($pool, 0, 3) as $alt) {
                $check();
                $tried[$k][] = $alt['vid'] . '@' . $alt['start'];
                $f = "$tmpDir/pool$k.mp4";
                if (!$dl($alt['vid'], $alt['start'], $len, $f)) {
                    continue;
                }
                $v = null;
                [$a0, , $aa] = nar_dl_range($alt['start'], $len, (float) $cands[$alt['vid']]['dur']);
                $d = min((float) cprobe($f)['duration'] - 0.1, $aa - $a0 + $len / 2);
                sh_exec(sh_arg(FFMPEG) . ' -hide_banner -nostdin -y -loglevel error -ss ' . sprintf('%.2f', max(0.3, $d)) . ' -i ' . sh_arg($f)
                    . ' -frames:v 1 -vf scale=384:-2 -q:v 5 ' . sh_arg("$tmpDir/pool$k.jpg"));
                if (is_file("$tmpDir/pool$k.jpg")) {
                    $v = nar_verify_batch([$k => ["$tmpDir/pool$k.jpg", $scenes[$sl['scene']]]], $c['topic'])[$k] ?? null;
                }
                if (($v ?? 6) >= 5) {
                    rename($f, $seg);
                    [$m, $ok] = [$alt + ['fallback' => $alt['scene'] !== $sl['scene']], true];
                    break;
                }
            }
        }
        // Tidak ada footage pengganti yang lolos: foto subjek yang relevan (Wikimedia / foto HD) lebih baik daripada menyambung
        // footage sebelumnya yang tidak ada hubungannya dengan kalimat ini (dulu: separuh video berisi sambungan footage acak)
        if (!$ok) {
            $ph = nar_photo_fallback($moments, $cands, $sl['scene'], $photoUse, $partVid[$k - 1] ?? '');
            if ($ph) {
                @unlink($seg);
                $m = $ph + ['fallback' => true];
                goto asset_slot;
            }
        }
        // Menyambung footage sebelumnya hanya sebentar (maks. ± 6 dtk berturut-turut dari satu sambungan)
        if (!$ok && $lastOk && $contRun + $len <= 3.5) {
            [$pv, $pa] = $lastOk;
            $cont = ['vid' => $pv, 'start' => $pa, 'fallback' => true];
            if ($dl($pv, $pa, $len, "$tmpDir/cont$k.mp4")) {
                rename("$tmpDir/cont$k.mp4", $seg);
                [$m, $ok] = [$cont, true];
            }
        }
        if (!$ok && $segOk && is_file($seg)) {
            $ok = true;   // tidak ada pengganti: pakai potongan slot ini walau skornya rendah
        }
        if (!$ok && $lastOk) {
            [$pv, $pa] = $lastOk;   // pilihan terakhir: tetap menyambung footage sebelumnya
            $cont = ['vid' => $pv, 'start' => $pa, 'fallback' => true];
            if ($dl($pv, $pa, $len, "$tmpDir/cont$k.mp4")) {
                rename("$tmpDir/cont$k.mp4", $seg);
                [$m, $ok] = [$cont, true];
            }
        }
        if (!$ok && $k > 0 && is_file("$tmpDir/seg" . ($k - 1) . '.mp4')) {
            copy("$tmpDir/seg" . ($k - 1) . '.mp4', $seg);   // terakhir: footage potongan sebelumnya
            [$m, $ok] = [($pick[$k - 1] ?? ['vid' => $lastOk[0] ?? '', 'start' => 0]) + ['fallback' => true], true];
        }
        if (!$ok) {
            throw new RuntimeException('Gagal mengunduh footage untuk adegan ' . ($sl['scene'] + 1) . '. Coba lagi.');
        }
        $contRun = ($m['vid'] === ($lastOk[0] ?? '') && abs($m['start'] - ($lastOk[1] ?? -9)) < 0.5) ? $contRun + $len : 0;
        $lastOk = [$m['vid'], $m['start'] + $len];
        if (empty($pick[$k]) || $m['vid'] !== $pick[$k]['vid'] || $m['start'] !== $pick[$k]['start']) {
            $usedR[$m['vid']][] = [$m['start'], $m['start'] + $len];
        }
        $info = cprobe($seg);
        $ar = ($info['width'] ?: 16) / max(1, $info['height'] ?: 9);
        // Footage hampir 9:16 → penuh; selain itu sesuai pilihan: potong penuh (crop tengah) / utuh dengan latar blur
        // Video vertikal (9:16) selalu penuh layar seperti konten short / reel: footage horizontal dipotong mengikuti subjeknya
        $full = $H > $W || abs($ar - $W / $H) / ($W / $H) < 0.28 || $set['fit'] === 'crop';
        // Footage yang terpaksa diperbesar (sumbernya kurang tajam untuk kanvas ini) diberi penajaman ringan supaya tidak terlihat buram
        $sw = max(1, (int) ($info['width'] ?: $W));
        $sh = max(1, (int) ($info['height'] ?: $H));
        $up = $full ? max($W / $sw, $H / $sh) : $W / $sw;
        $sharp = $up > 1.6 ? ',unsharp=5:5:0.8:5:5:0' : ($up > 1.15 ? ',unsharp=5:5:0.5:5:5:0' : '');
        // Kompresi YouTube (kotak-kotak / noise) ikut membesar saat diperbesar jauh: dihaluskan tipis dulu sebelum diperbesar & dipertajam
        $denoise = $up > 1.5 ? 'hqdn3d=1.5:1.5:4:4,' : '';
        // Bagian file yang dipakai: tanpa pergantian shot di tengahnya (anti kedip / glitch), diperlambat sedikit kalau perlu
        [$a0, , $aa] = nar_dl_range((float) $m['start'], $len, (float) $cands[$m['vid']]['dur']);
        [$off, $speed, $cuts] = nar_clean_window($seg, $aa - $a0, $len);
        // Potongan mengikuti objek utama: kotak objek yang ditandai AI saat footage dicek (kalau footage-nya masih sama) diikuti sepanjang shot
        $gk = $st['geo'][$k] ?? null;
        $anchor = $gk && $gk['vid'] === $m['vid'] && abs((float) $gk['start'] - (float) $m['start']) < 0.01 ? [...$gk['box'], (float) $gk['t'] - $off] : null;
        $trk = $full && abs($ar - $W / $H) / ($W / $H) >= 0.05
            ? nar_subject_track($seg, $off, $len * $speed, nar_frame_fit($sw, $sh, $W, $H)[0], $anchor, false, $cuts) : ['keys' => [[0, 0.5]], 'cy' => 0.5];
        $vf = $full
            ? nar_cover_filter($sw, $sh, $W, $H, $trk['keys'], $trk['cy'], $sharp, $speed)
            : "split[a][b];[a]scale=$W:$H:force_original_aspect_ratio=increase,crop=$W:$H,boxblur=40:3,eq=brightness=-0.12[bg];"
                . "[b]scale=$W:-2:flags=lanczos{$sharp}[fg];[bg][fg]overlay=(W-w)/2:(H-h)/2";
        $out = sprintf('%s/s%02d.mp4', $tmpDir, $k);
        $slow = $speed < 0.999 ? sprintf('setpts=PTS/%.3f,', $speed) : '';
        [$code, $tail] = run(sh_arg(FFMPEG) . ' -hide_banner -nostdin -y -loglevel error -ss ' . sprintf('%.3f', $off) . ' -i ' . sh_arg($seg)
            . ' -filter_complex ' . sh_arg("[0:v]{$slow}fps=$fps,{$denoise}$vf,setsar=1,tpad=stop_mode=clone:stop_duration=2,trim=end_frame={$outF},setsar=1,format=yuv420p[v]")
            . " -map '[v]' -an -frames:v $outF -c:v libx264 -preset veryfast -crf 18 -pix_fmt yuv420p -r $fps " . sh_arg($out), fn() => null, $cancelFlag, 300);
        if ($code !== 0 || !is_file($out)) {
            throw new RuntimeException('Gagal memotong footage: ' . error_from($tail));
        }
        $lay = nar_layer_video($seg, $off, $speed, $fps, $outF, $sw, $sh, $W, $H, $denoise, "$tmpDir/L$k.mp4", $cancelFlag);
        if ($lay) {
            // Posisi awal = potongan di video gabungan (rata-rata jalur objek; geser sendiri di editor kalau perlu)
            $sc = max($W / $sw, $H / $sh);
            $kx = array_map(fn($p) => (float) $p[1], $trk['keys']);
            $layers[$k] = $lay + ($full ? nar_layer_place($sw, $sh, $W, $H, 'cover', array_sum($kx) / max(1, count($kx)), (float) $trk['cy'])
                : nar_layer_place($sw, $sh, $W, $H, 'fit')) + ['name' => mb_substr((string) $cands[$m['vid']]['title'], 0, 60)];
        }
        $parts[] = $out;
        $partVid[$k] = $m['vid'];
        $sources[] = ['scene' => $sl['scene'], 'text' => $scenes[$sl['scene']]['text'], 'vid' => $m['vid'], 'title' => $cands[$m['vid']]['title'],
            'url' => $cands[$m['vid']]['url'] ?? '',
            'channel' => $cands[$m['vid']]['channel'], 'start' => round($m['start'], 2), 'len' => round($len, 2), 'score' => $m['score'] ?? null,
            'fallback' => !empty($m['fallback']), 'cc' => !empty($cands[$m['vid']]['cc'])];
    }

    // 6. Gabung + voice over → video sumber room
    $stage('Menggabungkan video…', 92);
    $aid = bin2hex(random_bytes(8));
    if (!is_dir(SOURCES_DIR)) {
        @mkdir(SOURCES_DIR, 0777, true);
        @chmod(SOURCES_DIR, 0777);
    }
    $src = source_file($aid);
    $trSfx = [];
    $useTr = [];
    $vid = "$tmpDir/joined.mp4";
    if ($xfN && count($parts) > 1) {
        // Transisi: xfade berantai; transisi ke shot k+1 dimulai tepat di titik potong (jumlah frame shot 0..k), jadi tetap sinkron dengan suara
        $stage('Memilih sambungan untuk transisi…', 92);
        $useTr = nar_pick_transitions($parts, $slotFrames, $partVid);
        [$vid, $trSfx] = nar_xfade_join($parts, $slotFrames, $sty, $fps, $vid, $cancelFlag, $useTr);
        $code = 0;
    } else {
        $list = "$tmpDir/list.txt";
        file_put_contents($list, implode("\n", array_map(fn($p) => "file '" . str_replace("'", "'\\''", $p) . "'", $parts)));
        [$code, $tail] = run(sh_arg(FFMPEG) . ' -hide_banner -nostdin -y -loglevel error -f concat -safe 0 -i ' . sh_arg($list)
            . ' -c copy ' . sh_arg($vid), fn() => null, $cancelFlag, 600);
    }
    // Lapisan footage terpisah untuk editor: waktu tampil sama dengan potongan di video gabungan; sambungan bertransisi = crossfade
    // (lapisan berikutnya fade-in di atas ekor lapisan sebelumnya)
    $mediaLayers = [];
    $nP = count($parts);
    $acc = 0;
    $tdur = $xfN / $fps;
    $box = $H < 1920 ? [0, round((1920 - $H) / 2 / 1920, 4), 1, round((1920 + $H) / 2 / 1920, 4)] : null;
    foreach ($slots as $k => $sl) {
        $a = $acc / $fps;
        $acc += $slotFrames[$k];
        $L = $layers[$k] ?? null;
        if (!$L || count($layers) !== $nP) {
            continue;
        }
        $tl = $k < $nP - 1 && $xfN && ($useTr[$k] ?? false) ? $tdur : 0;
        $fin = $k > 0 && $xfN && ($useTr[$k - 1] ?? false) ? $tdur : 0;
        $mediaLayers[] = ['id' => 'nl' . $k . substr($L['file'], 0, 6), 'file' => $L['file'], 'name' => 'Footage ' . ($k + 1) . ($L['name'] !== '' ? ' · ' . $L['name'] : ''),
            's' => round($a, 3), 'e' => round($acc / $fps + $tl, 3), 'x' => round($L['x'], 4), 'y' => round($L['y'], 4), 'w' => round($L['w'], 4),
            'vin' => 0, 'vdur' => round($L['dur'], 3), 'ar' => round($L['ih'] / max(1, $L['iw']), 5), 'scene' => (int) $sl['scene'],
            'anim' => ['in' => $fin ? 'fade' : 'none', 'out' => 'none', 'din' => round(max(0.1, $fin ?: 0.4), 2), 'dout' => 0.4]] + ($box ? ['box' => $box] : []);
    }
    if ($code === 0 && is_file($vid)) {
        // Video dasar room: kalau semua footage jadi lapisan, dasar = versi blur (terlihat saat footage diperkecil / digeser), bukan footage dobel
        $blur = $mediaLayers ? sprintf(' -vf %s -c:v libx264 -preset veryfast -crf 23 -pix_fmt yuv420p',
            sh_arg("scale=iw/4:ih/4,boxblur=10:2,eq=brightness=-0.1:saturation=0.9,scale=$W:$H,setsar=1")) : ' -c:v copy';
        [$code, $tail] = run(sh_arg(FFMPEG) . ' -hide_banner -nostdin -y -loglevel error -i ' . sh_arg($vid)
            . ' -i ' . sh_arg($vo) . " -map 0:v -map 1:a{$blur} -af apad -t $total -c:a aac -b:a 256k -ar 48000 -movflags +faststart "
            . sh_arg($src), fn() => null, $cancelFlag, 900);
    }
    if ($code !== 0 || !is_file($src)) {
        throw new RuntimeException('Gagal menggabungkan video: ' . error_from($tail));
    }
    @chmod($src, 0666);
    if ($set['outro']) {
        // Outro credit: situs riset fakta + channel / foto / stock footage + bahan sendiri, bergulir ala akhir film
        $stage('Membuat outro sumber…', 97);
        try {
            nar_append_outro($src, nar_outro_lines(mb_substr(trim((string) $sc['title']) ?: $c['title'], 0, 100), $research, $sources, $set['lang']),
                $tmpDir, $cancelFlag);
        } catch (Cancelled $e) {
            throw $e;
        } catch (Throwable $e) {
            // Outro gagal tidak menggagalkan video
        }
        @chmod($src, 0666);
    }
    $info = cprobe($src);
    $dur = (float) $info['duration'];

    // 7. Item editor: callout + SFX saat callout muncul, musik latar (semua bisa diubah / dihapus di editor).
    //    Tidak ada SFX di tiap pergantian adegan (terlalu ramai untuk video panjang). Callout di dalam area video (1:1 = kotak tengah layar 9:16).
    $coY = $set['ratio'] === '1:1' ? 0.29 : 0.2;
    $texts = [];
    $sfx = [];
    $stepIntro = -1;
    if (!empty($sty['steps'])) {
        [$texts, $stepIntro] = nar_step_texts($scenes, (array) ($sc['steps'] ?? []), $times, $set['ratio']);
    }
    foreach ($scenes as $k => $s) {
        [$a, $b] = $times[$k];
        if (!empty($sty['callout']) && $s['callout'] !== '' && $b - $a > 1.2 && $k !== $stepIntro) {
            $texts[] = ['id' => 'co' . $k . bin2hex(random_bytes(2)), 'text' => $s['callout'], 's' => round($a + 0.15, 3), 'e' => round($b - 0.1, 3),
                'x' => 0.5, 'y' => $coY, 'font' => 'archivo-black', 'size' => 88, 'bold' => false, 'weight' => 400, 'italic' => false, 'underline' => false,
                'spacing' => 0, 'align' => 'center', 'color' => '#111111', 'opacity' => 100, 'stroke' => '#000000', 'stroke_w' => 0,
                'bg' => '#FFD400', 'bg_opacity' => 100, 'anim' => ['in' => 'pop', 'out' => 'fade', 'din' => 0.35, 'dout' => 0.25]];
            if ($set['sfx']) {
                $sfx[] = ['file' => 'pop.wav', 'at' => round($a + 0.15, 3), 'vol' => 45];
            }
        }
    }
    if ($set['sfx']) {
        foreach ($trSfx as [$at, $file]) {   // suara transisi (style video), bisa diubah / dihapus di editor
            $sfx[] = ['file' => $file, 'at' => round(max(0, $at), 3), 'vol' => (int) $sty['sfx_vol']];
        }
    }
    $music = null;
    if ($set['music'] !== '') {
        $lib = current(array_filter(read_music_library(), fn($m) => $m['file'] === $set['music']));
        if ($lib) {
            $music = ['file' => $lib['file'], 'name' => $lib['name'], 'dur' => (float) $lib['dur'], 'vol' => $set['music_vol']];
        }
    }

    // 8. Daftarkan sebagai room + analisa (seperti Clip artikel)
    $title = mb_substr(trim((string) $sc['title']) ?: $c['title'], 0, 100);
    $thumbRel = "previews/campaign/$cid/room_$aid.jpg";
    campaign_pub_dir($cid);
    cthumb(is_file($vid) ? $vid : $src, min(1.0, $dur / 2), DATA_DIR . '/' . $thumbRel, 640);   // thumbnail dari video tajam (dasar room bisa versi blur)
    $sid = bin2hex(random_bytes(8));
    write_job(['id' => $sid, 'kind' => 'source', 'analysis_id' => $aid, 'url' => '', 'title' => $title, 'thumbnail' => $thumbRel,
        'status' => 'done', 'stage' => 'Selesai', 'progress' => 100, 'created_at' => time(), 'updated_at' => time(), 'size' => filesize($src),
        'width' => $info['width'], 'height' => $info['height'], 'fps' => $info['fps'], 'duration' => $dur, 'vcodec' => 'h264']);
    $headline = mb_substr(trim((string) $sc['headline']) ?: $c['title'], 0, 80);
    $credit = implode(', ', array_unique(array_filter(array_column($sources, 'channel'))));
    $credits = nar_credits($sources);
    $caption = (string) $sc['caption'] . ($credits !== '' ? "\n\n$credits" : '');
    $clips = [['start' => 0, 'end' => round($dur, 3), 'title' => $title, 'hook' => $headline, 'quote' => '', 'quote_translation' => '',
        'transcript' => $script, 'category' => 'Clip narasi', 'concept' => 'narasi',
        'why' => 'Narasi: ' . $c['title'] . ($credit !== '' ? ' · footage: ' . mb_substr($credit, 0, 160) : ''),
        'on_screen_text' => $headline, 'caption' => $caption, 'hashtags' => array_values(array_slice((array) $sc['hashtags'], 0, 10)),
        'scores' => [], 'overall' => 0, 'replay' => 0]];
    $an = [
        'id' => $aid,
        'video' => ['id' => $aid, 'url' => '', 'title' => $title, 'uploader' => 'Clip narasi · ' . mb_substr($c['topic'], 0, 60), 'duration' => round($dur, 3), 'thumbnail' => $thumbRel],
        'source' => 'film', 'style' => 'film', 'source_label' => 'Clip narasi', 'language' => $set['lang'],
        'summary' => 'Clip narasi', 'campaign_id' => $cid, 'clips' => $clips,
        'film' => ['ratio' => $set['ratio'], 'bg' => 'blur', 'texts' => $texts, 'cut_sfx' => $sfx, 'bgm' => $music, 'layers' => $mediaLayers]
            + (!empty($sty['steps']) ? ['sub_style' => nar_step_sub_style()] : []),
        'created_at' => time(),
    ];
    @mkdir(STORAGE_DIR . '/analyses', 0777, true);
    file_put_contents(STORAGE_DIR . "/analyses/$aid.json", json_encode($an, JSON_UNESCAPED_UNICODE));
    @chmod(STORAGE_DIR . "/analyses/$aid.json", 0666);
    write_job(['id' => $aid, 'kind' => 'analyze', 'url' => '', 'style' => 'film', 'title' => $title, 'thumbnail' => $thumbRel,
        'status' => 'done', 'stage' => 'Selesai', 'progress' => 100, 'created_at' => time(), 'updated_at' => time(), 'source_job' => $sid,
        'clip_count' => 1, 'out_lang_used' => $set['lang'], 'campaign_id' => $cid, 'account_id' => '', 'source_label' => 'Clip narasi']);
    $variant = ['job' => $id, 'headline' => $headline, 'title' => $title, 'voice' => $voice, 'struct' => (string) ($sc['struct'] ?? 'base'), 'struct_label' => (string) ($sc['struct_label'] ?? ''), 'dur' => round($dur, 1), 'at' => time(),
        'safe' => $set['safe'], 'credits' => $credits,
        'scenes' => $sources, 'research' => ['subject' => $research['subject'], 'facts' => $research['facts'], 'sources' => $research['sources']],
        'script' => array_map(fn($x) => ['text' => $x['text'], 'facts' => $x['facts'] ?? [], 'fixed' => !empty($x['fixed'])], $scenes)];
    update_campaign($cid, function ($c) use ($variant) {
        $c['variants'][] = $variant;
        return $c;
    });
    update_job($id, ['status' => 'done', 'stage' => 'Selesai', 'progress' => 100, 'analysis_id' => $aid, 'duration' => $dur, 'clips' => 1]);
    // Data tahap cek footage tidak dibutuhkan lagi
    rrmdir(nar_work_dir($id));
    foreach (glob(CAMPAIGN_PUB . "/$cid/rv_{$id}_*.jpg") ?: [] as $f) {
        @unlink($f);
    }
}
