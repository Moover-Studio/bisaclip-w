<?php
// Clip artikel: dari link artikel (HP, motor, dll.) → fact sheet + gambar artikel → video pendek, dibuat SATU PER SATU.
// Tiap klik "Buat video" = satu variasi baru (format / angle / jenis hook / target penonton berbeda dari variasi sebelumnya).
// Data memakai mesin campaign (campaign_lib.php) dengan kind = 'article'. Hasil rakitan jadi room + proyek Clip Studio biasa,
// jadi subtitle, headline, teks callout, SFX & musik tetap bisa diedit di editor (lewat film_edit_extras() di editor_lib.php).

require_once __DIR__ . '/campaign_lib.php';
require_once __DIR__ . '/hook_intro.php';

const ART_DURS = [30, 45, 60];
const ART_RATIOS = ['full', '4:5', '1:1', '4:3', '16:9'];
const ART_MAX_IMAGES = 16;
const ART_WPS = 2.5; // kecepatan baca voice over (kata per detik) untuk menghitung panjang naskah
// Format video: key => [label, arahan untuk AI]
const ART_FORMATS = [
    'auto' => ['Otomatis (beda tiap video)', ''],
    'spec' => ['Spec breakdown', 'bedah spesifikasi & fitur utama satu per satu, tiap poin dengan angka yang jelas'],
    'news' => ['Berita singkat', 'gaya berita singkat: apa yang baru, harga, kapan / di mana tersedia'],
    'top' => ['Top alasan', 'daftar bernomor "N alasan / N hal yang perlu kamu tahu"'],
    'compare' => ['Komparasi', 'membandingkan dengan pendahulu / kompetitor / varian lain yang disebut di fakta'],
    'myth' => ['Mitos vs fakta', 'meluruskan anggapan umum dengan fakta'],
    'review' => ['Ulasan singkat', 'kelebihan & kekurangan lalu kesimpulan: cocok untuk siapa'],
];
const ART_HOOKS = ['pertanyaan', 'angka mengejutkan', 'kontroversi', 'POV', 'peringatan', 'rasa penasaran'];
const ART_MOTIONS = ['in', 'out', 'left', 'right', 'up'];
// Suara voice over default (bergantian tiap variasi supaya tidak monoton)
const ART_VOICES = ['Puck', 'Fenrir', 'Achird', 'Sadachbia', 'Zephyr', 'Laomedeia', 'Autonoe', 'Leda', 'Orus', 'Kore'];

function art_defaults(): array
{
    return ['dur' => 45, 'ratio' => 'full', 'format' => 'auto', 'voice' => 'auto', 'lang' => 'id', 'music' => '', 'music_vol' => 15,
        'sfx' => true, 'callouts' => true, 'note' => ''];
}

function art_settings_clean($in, array $cur = []): array
{
    $in = is_array($in) ? $in : [];
    $d = $cur + art_defaults();
    $v = fn($k) => $in[$k] ?? $d[$k];
    $music = (string) $v('music');
    return [
        'dur' => in_array((int) $v('dur'), ART_DURS, true) ? (int) $v('dur') : 45,
        'ratio' => in_array($v('ratio'), ART_RATIOS, true) ? $v('ratio') : 'full',
        'format' => isset(ART_FORMATS[$v('format')]) ? $v('format') : 'auto',
        'voice' => $v('voice') === 'auto' || hook_voice_ok($v('voice')) ? $v('voice') : 'auto',
        'lang' => $v('lang') === 'en' ? 'en' : 'id',
        'music' => $music !== '' && music_file_ok($music) ? $music : '',
        'music_vol' => max(0, min(100, (int) $v('music_vol'))),
        'sfx' => !empty($v('sfx')),
        'callouts' => !empty($v('callouts')),
        'note' => mb_substr(trim((string) $v('note')), 0, 300),
    ];
}

function art_img_dir(string $cid): string
{
    $d = campaign_dir($cid) . '/img';
    if (!is_dir($d)) {
        @mkdir($d, 0777, true);
        @chmod($d, 0777);
    }
    return $d;
}

function art_img_file(string $cid, string $imid): string
{
    return campaign_dir($cid) . "/img/$imid.jpg";
}

/* ---------- Mengambil artikel ---------- */

function art_http(string $url, string $referer = '', int $timeout = 25, int $max = 12_000_000): array
{
    // Wikipedia / Wikimedia menolak (429 / 403) akses otomatis yang menyamar sebagai browser: pakai identitas alat yang jujur,
    // dan coba ulang sebentar kalau masih dibatasi
    $wiki = (bool) preg_match('#^https?://([a-z0-9-]+\.)*(wikipedia|wikimedia|wikidata)\.org/#i', $url);
    for ($try = 0; ; $try++) {
        $r = art_http_once($url, $referer, $timeout, $max, $wiki);
        if ($r[0] !== 429 || $try >= 2) {
            return $r;
        }
        sleep($wiki ? 3 + 3 * $try : 2);
    }
}

function art_http_once(string $url, string $referer, int $timeout, int $max, bool $wiki): array
{
    $ch = http_init($url);
    $buf = '';
    curl_setopt_array($ch, [
        CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 6, CURLOPT_TIMEOUT => $timeout, CURLOPT_CONNECTTIMEOUT => 12,
        CURLOPT_ENCODING => '', CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_USERAGENT => $wiki ? 'BisaClip/1.0 (video editing tool) PHP-curl'
            : 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36',
        CURLOPT_HTTPHEADER => array_filter(['Accept: text/html,application/xhtml+xml,image/avif,image/webp,image/*,*/*;q=0.8',
            'Accept-Language: id-ID,id;q=0.9,en;q=0.8', $referer ? "Referer: $referer" : '']),
        CURLOPT_WRITEFUNCTION => function ($ch, $chunk) use (&$buf, $max) {
            $buf .= $chunk;
            return strlen($buf) > $max ? 0 : strlen($chunk);
        },
    ]);
    curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $type = (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
    $final = (string) curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
    $err = curl_error($ch);
    curl_close($ch);
    return [$code, $buf, $type, $final ?: $url, $err];
}

function art_abs(string $u, string $base): string
{
    $u = trim(html_entity_decode($u));
    if ($u === '' || str_starts_with($u, 'data:')) {
        return '';
    }
    if (preg_match('#^https?://#i', $u)) {
        return $u;
    }
    $p = parse_url($base);
    $root = ($p['scheme'] ?? 'https') . '://' . ($p['host'] ?? '');
    if (str_starts_with($u, '//')) {
        return ($p['scheme'] ?? 'https') . ':' . $u;
    }
    if (str_starts_with($u, '/')) {
        return $root . $u;
    }
    $dir = preg_replace('#/[^/]*$#', '/', $p['path'] ?? '/');
    return $root . $dir . $u;
}

/** URL terbesar dari atribut srcset. */
function art_srcset(string $s): string
{
    $best = '';
    $bw = -1;
    foreach (explode(',', $s) as $part) {
        $bits = preg_split('/\s+/', trim($part));
        if (empty($bits[0])) {
            continue;
        }
        $w = isset($bits[1]) ? (float) $bits[1] : 0;
        if ($w >= $bw) {
            [$best, $bw] = [$bits[0], $w];
        }
    }
    return $best;
}

/** HTML artikel → [judul, situs, teks isi, daftar URL gambar (urutan tampil)]. */
function art_parse(string $html, string $base): array
{
    libxml_use_internal_errors(true);
    $doc = new DOMDocument();
    $doc->loadHTML('<?xml encoding="utf-8"?>' . $html, LIBXML_NOWARNING | LIBXML_NOERROR);
    $xp = new DOMXPath($doc);
    $meta = function (string $q) use ($xp) {
        $n = $xp->query("//meta[@property='$q' or @name='$q']/@content")->item(0);
        return $n ? trim($n->nodeValue) : '';
    };
    $title = $meta('og:title') ?: trim((string) ($xp->query('//title')->item(0)->textContent ?? ''));
    $site = $meta('og:site_name') ?: (string) parse_url($base, PHP_URL_HOST);
    $imgs = array_filter([$meta('og:image'), $meta('twitter:image')]);
    foreach (['script', 'style', 'noscript', 'nav', 'footer', 'form', 'iframe', 'svg', 'aside'] as $tag) {
        foreach (iterator_to_array($xp->query("//$tag")) as $n) {
            $n->parentNode?->removeChild($n);
        }
    }
    // Isi artikel (ala readability): teks tiap <p> menambah skor induknya (kakeknya setengah); elemen dengan skor tertinggi = isi artikel
    $score = [];
    $nodes = [];
    foreach ($xp->query('//p') as $p) {
        $len = mb_strlen(trim($p->textContent));
        if ($len < 25) {
            continue;
        }
        foreach ([[$p->parentNode, 1.0], [$p->parentNode?->parentNode, 0.5]] as [$n, $w]) {
            if ($n instanceof DOMElement) {
                $k = spl_object_id($n);
                $nodes[$k] = $n;
                $score[$k] = ($score[$k] ?? 0) + $len * $w;
            }
        }
    }
    arsort($score);
    $best = $score ? $nodes[array_key_first($score)] : null;
    $root = $best ?: ($xp->query('//body')->item(0) ?: $doc);
    $text = [];
    $seen = [];
    foreach ($xp->query('.//h1|.//h2|.//h3|.//h4|.//p|.//li|.//td|.//th|.//figcaption', $root) as $n) {
        $t = trim(preg_replace('/\s+/u', ' ', $n->textContent));
        if (mb_strlen($t) < 3 || isset($seen[$t])) {
            continue;
        }
        $seen[$t] = 1;
        $text[] = in_array($n->nodeName, ['h1', 'h2', 'h3', 'h4'], true) ? "## $t" : $t;
    }
    // Gambar di isi artikel dulu, lalu gambar lain di halaman (mis. infobox / galeri); yang tidak relevan dibuang AI nanti
    $nodes = iterator_to_array($xp->query('.//img | .//source', $root));
    foreach ($xp->query('//img | //picture/source') as $n) {
        $w = (int) $n->getAttribute('width');
        if (!in_array($n, $nodes, true) && ($w === 0 || $w >= 300)) {
            $nodes[] = $n;
        }
    }
    foreach ($nodes as $n) {
        $u = '';
        foreach (['data-src', 'data-lazy-src', 'data-original', 'data-srcset', 'srcset', 'src'] as $a) {
            $v = trim((string) $n->getAttribute($a));
            if ($v !== '' && !str_starts_with($v, 'data:')) {
                $u = str_contains($a, 'srcset') ? art_srcset($v) : $v;
                break;
            }
        }
        if ($u !== '') {
            $imgs[] = $u;
        }
    }
    $out = [];
    foreach ($imgs as $u) {
        $u = art_abs($u, $base);
        $low = strtolower(parse_url($u, PHP_URL_PATH) ?? '');
        if ($u === '' || preg_match('/\.(svg|gif|ico)$/', $low) || preg_match('/logo|icon|avatar|emoji|sprite|pixel|spacer|placeholder|banner-ad|\/ads?\//', strtolower($u))) {
            continue;
        }
        $out[$u] = true;
    }
    return [trim($title), trim($site), mb_substr(implode("\n", $text), 0, 24000), array_slice(array_keys($out), 0, 30)];
}

/** Simpan gambar (bytes) sebagai JPG ternormalisasi + thumbnail publik. null = bukan gambar / terlalu kecil. */
function art_store_image(string $cid, string $bytes, string $src, string $url = ''): ?array
{
    $info = @getimagesizefromstring($bytes);
    if (!$info || min($info[0], $info[1]) < 280 || $info[0] * $info[1] < 160_000) {
        // AVIF / format lain yang tidak dikenal PHP tetap dicoba lewat ffmpeg
        if ($info) {
            return null;
        }
    }
    $imid = substr(sha1($bytes), 0, 12);
    $file = art_img_file($cid, $imid);
    art_img_dir($cid);
    if (!is_file($file)) {
        $raw = $file . '.src';
        file_put_contents($raw, $bytes);
        sh_exec(sh_arg(FFMPEG) . ' -hide_banner -nostdin -y -loglevel error -i ' . sh_arg($raw)
            . " -frames:v 1 -vf \"scale='min(2400,iw)':'min(2400,ih)':force_original_aspect_ratio=decrease,format=yuvj420p\" -q:v 2 " . sh_arg($file) . ' 2>&1', $o, $code);
        @unlink($raw);
        if ($code !== 0 || !is_file($file)) {
            @unlink($file);
            return null;
        }
        @chmod($file, 0666);
    }
    $sz = @getimagesize($file);
    if (!$sz || min($sz[0], $sz[1]) < 280) {
        @unlink($file);
        return null;
    }
    $thumb = campaign_pub_dir($cid) . "/img_$imid.jpg";
    sh_exec(sh_arg(FFMPEG) . ' -hide_banner -nostdin -y -loglevel error -i ' . sh_arg($file) . ' -vf scale=360:-2 -q:v 4 ' . sh_arg($thumb));
    @chmod($thumb, 0666);
    return ['id' => $imid, 'src' => $src, 'url' => $url, 'w' => $sz[0], 'h' => $sz[1], 'thumb' => "previews/campaign/$cid/img_$imid.jpg",
        'label' => '', 'kind' => '', 'relevant' => null, 'parts' => [], 'off' => false, 'added' => time()];
}

/** Gambar ke Gemini (JPEG kecil, base64). */
function art_inline(string $file, int $w = 640): array
{
    $tmp = $file . ".g$w.jpg";
    if (!is_file($tmp)) {
        sh_exec(sh_arg(FFMPEG) . ' -hide_banner -nostdin -y -loglevel error -i ' . sh_arg($file) . " -vf \"scale='min($w,iw)':-2\" -q:v 5 " . sh_arg($tmp));
    }
    return ['inline_data' => ['mime_type' => 'image/jpeg', 'data' => base64_encode((string) @file_get_contents($tmp))]];
}

/** Label AI untuk gambar yang belum dilabeli: relevan?, jenis, keterangan, bagian produk (kotak) untuk close-up. */
function art_label_images(array $c, callable $stage, string $cancelFlag): array
{
    $todo = array_values(array_filter($c['images'] ?? [], fn($im) => $im['relevant'] === null && is_file(art_img_file($c['id'], $im['id']))));
    if (!$todo) {
        return $c;
    }
    require_once __DIR__ . '/gemini.php';
    $stage('Memeriksa gambar artikel dengan AI…', 0);
    $product = $c['facts']['product'] ?? ($c['article']['title'] ?? '');
    $parts = [['text' => "Kamu memeriksa gambar dari sebuah artikel untuk dijadikan visual video pendek tentang: \"$product\".\n"
        . "Untuk tiap gambar (id ditulis sebelum gambarnya), tentukan:\n"
        . "- relevant: true kalau gambar benar-benar menampilkan produk / topik yang dibahas (bukan iklan, logo situs, foto penulis, thumbnail artikel lain, banner promo yang tidak berhubungan).\n"
        . "- kind: product (foto produk utuh) | detail (close-up bagian produk) | person (orang memakai / memegang produk) | infographic (tabel / grafik / spesifikasi) | screenshot | logo | other.\n"
        . "- label: keterangan singkat isi gambar dalam Bahasa Indonesia (mis. \"tampak samping kiri warna merah\").\n"
        . "- text_heavy: true kalau gambar didominasi teks / watermark besar sehingga kurang enak dijadikan visual video.\n"
        . "- parts: maksimal 4 bagian produk yang menarik untuk close-up (mis. lampu depan, kamera belakang, layar, velg), masing-masing nama & box_2d [ymin, xmin, ymax, xmax] skala 0–1000. "
        . "Kosongkan kalau bukan foto produk. Kotak harus mencakup bagian itu dengan sedikit ruang."]];
    foreach ($todo as $im) {
        $parts[] = ['text' => "Gambar {$im['id']}:"];
        $parts[] = art_inline(art_img_file($c['id'], $im['id']));
    }
    $schema = ['type' => 'OBJECT', 'properties' => ['images' => ['type' => 'ARRAY', 'items' => ['type' => 'OBJECT', 'properties' => [
        'id' => ['type' => 'STRING'], 'relevant' => ['type' => 'BOOLEAN'],
        'kind' => ['type' => 'STRING', 'enum' => ['product', 'detail', 'person', 'infographic', 'screenshot', 'logo', 'other']],
        'label' => ['type' => 'STRING'], 'text_heavy' => ['type' => 'BOOLEAN'],
        'parts' => ['type' => 'ARRAY', 'items' => ['type' => 'OBJECT', 'properties' => ['name' => ['type' => 'STRING'],
            'box_2d' => ['type' => 'ARRAY', 'items' => ['type' => 'INTEGER']]], 'required' => ['name', 'box_2d']]],
    ], 'required' => ['id', 'relevant', 'kind', 'label', 'text_heavy', 'parts']]]], 'required' => ['images']];
    [$res] = gemini_generate($parts, $schema, $cancelFlag, fn($s) => $stage('Memeriksa gambar: ' . $s, 0));
    $byId = [];
    foreach ($res['images'] ?? [] as $r) {
        $byId[(string) $r['id']] = $r;
    }
    return update_campaign($c['id'], function ($c) use ($byId) {
        foreach ($c['images'] as &$im) {
            $r = $byId[$im['id']] ?? null;
            if ($im['relevant'] !== null) {
                continue;
            }
            if (!$r) {
                $im['relevant'] = $im['src'] === 'upload'; // tidak dijawab AI: unggahan user tetap dianggap relevan
                continue;
            }
            $parts = [];
            foreach (array_slice($r['parts'] ?? [], 0, 4) as $k => $p) {
                $b = array_map('intval', array_slice((array) ($p['box_2d'] ?? []), 0, 4));
                if (count($b) === 4 && $b[2] - $b[0] >= 60 && $b[3] - $b[1] >= 60) {
                    $parts[] = ['id' => 'P' . ($k + 1), 'name' => mb_substr((string) $p['name'], 0, 40),
                        'box' => [max(0, $b[1]) / 1000, max(0, $b[0]) / 1000, min(1000, $b[3]) / 1000, min(1000, $b[2]) / 1000]]; // x0,y0,x1,y1
                }
            }
            $kind = (string) $r['kind'];
            $im['relevant'] = $im['src'] === 'upload' ? true : (!empty($r['relevant']) && !in_array($kind, ['logo'], true));
            $im['kind'] = $kind;
            $im['label'] = mb_substr((string) $r['label'], 0, 100);
            $im['text_heavy'] = !empty($r['text_heavy']);
            $im['parts'] = $parts;
        }
        return $c;
    });
}

/** Job article_fetch: unduh artikel, ambil teks & gambar, buat fact sheet, label gambar. */
function run_article_fetch(string $id, array $job, string $tmpDir, string $cancelFlag): void
{
    require_once __DIR__ . '/gemini.php';
    $cid = $job['campaign_id'];
    $c = read_campaign($cid);
    if (!$c) {
        throw new RuntimeException('Data artikel tidak ditemukan.');
    }
    $stage = fn(string $s, int $p) => update_job($id, ['status' => 'converting', 'stage' => $s, 'progress' => $p]);
    $stage('Membuka artikel…', 5);
    // Wikipedia: ambil lewat API resminya (HTML artikel yang sama, tidak dibatasi seperti halaman biasa)
    $code = 0;
    if (preg_match('#^https?://([a-z-]+)(?:\.m)?\.wikipedia\.org/wiki/([^?\#]+)#i', $c['url'], $wm)) {
        [$code, $html, $type, , $err] = art_http("https://{$wm[1]}.wikipedia.org/api/rest_v1/page/html/" . $wm[2]);
        $final = "https://{$wm[1]}.wikipedia.org/wiki/{$wm[2]}";
    }
    if ($code !== 200 || $html === '') {
        [$code, $html, $type, $final, $err] = art_http($c['url']);
    }
    if ($code !== 200 || $html === '') {
        throw new RuntimeException($err ? "Artikel tidak bisa dibuka ($err)." : ($code === 429
            ? 'Situs artikel sedang membatasi akses dari jaringan ini (kode 429). Tunggu beberapa menit lalu klik Baca ulang.'
            : "Artikel tidak bisa dibuka (kode $code). Situs mungkin memblokir akses otomatis."));
    }
    [$title, $site, $text, $imgUrls] = art_parse($html, $final);
    if (mb_strlen($text) < 300) {
        throw new RuntimeException('Isi artikel tidak terbaca (mungkin perlu login atau dimuat lewat JavaScript). Coba link lain, atau salin artikelnya ke situs lain.');
    }
    // Gambar artikel
    $images = [];
    $n = count($imgUrls);
    foreach ($imgUrls as $k => $u) {
        if (count($images) >= ART_MAX_IMAGES) {
            break;
        }
        if (file_exists($cancelFlag)) {
            throw new Cancelled();
        }
        $stage('Mengambil gambar ' . ($k + 1) . "/$n…", 10 + (int) (40 * $k / max(1, $n)));
        [$ic, $bytes] = art_http($u, $final, 20, 15_000_000);
        if ($ic !== 200 || strlen($bytes) < 5000) {
            continue;
        }
        if ($im = art_store_image($cid, $bytes, 'article', $u)) {
            $images[$im['id']] = $im;
        }
    }
    // Fact sheet (hanya dari isi artikel)
    $stage('Menyusun fact sheet dari artikel…', 55);
    $schema = ['type' => 'OBJECT', 'properties' => [
        'product' => ['type' => 'STRING'], 'category' => ['type' => 'STRING'], 'summary' => ['type' => 'STRING'], 'price' => ['type' => 'STRING'],
        'facts' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING']],
        'specs' => ['type' => 'ARRAY', 'items' => ['type' => 'OBJECT', 'properties' => ['name' => ['type' => 'STRING'], 'value' => ['type' => 'STRING']], 'required' => ['name', 'value']]],
        'pros' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING']], 'cons' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING']],
        'compared' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING']], 'angles' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING']],
    ], 'required' => ['product', 'category', 'summary', 'price', 'facts', 'specs', 'pros', 'cons', 'compared', 'angles']];
    $prompt = "Kamu menyiapkan FACT SHEET dari sebuah artikel untuk dijadikan bahan video pendek. Ambil fakta HANYA dari isi artikel di bawah, "
        . "jangan menambah pengetahuan sendiri. Abaikan teks navigasi, iklan, dan judul artikel lain yang ikut terbaca.\n\n"
        . "Tulis dalam Bahasa Indonesia:\n"
        . "- product: nama produk / topik utama (lengkap dengan merek & tipe).\n- category: mis. smartphone, motor, mobil, laptop, gadget.\n"
        . "- summary: ringkasan 2–3 kalimat.\n- price: harga persis seperti di artikel (kosong kalau tidak disebut).\n"
        . "- facts: 8–20 fakta penting yang berdiri sendiri, lengkap dengan angka & satuan persis seperti di artikel.\n"
        . "- specs: spesifikasi (nama & nilai) yang disebut.\n- pros / cons: kelebihan & kekurangan yang disebut / tersirat jelas di artikel.\n"
        . "- compared: produk lain yang disebut sebagai pembanding / pendahulu / pesaing.\n"
        . "- angles: 5–8 sudut pandang konten video yang menarik dari artikel ini (mis. \"irit bensin untuk ojol\", \"kamera untuk konten kreator\").\n\n"
        . "Judul halaman: $title\nSitus: $site\n\nISI ARTIKEL:\n$text";
    [$facts] = gemini_generate([['text' => $prompt]], $schema, $cancelFlag, fn($s) => $stage('Fact sheet: ' . $s, 55));
    if (empty($facts['facts'])) {
        throw new RuntimeException('AI tidak menemukan fakta yang bisa dipakai dari artikel ini.');
    }
    $c = update_campaign($cid, function ($c) use ($title, $site, $text, $final, $images, $facts) {
        $c['article'] = ['title' => $title, 'site' => $site, 'url' => $final, 'chars' => mb_strlen($text), 'fetched_at' => time()];
        $c['facts'] = $facts;
        if ($c['title'] === '' || str_starts_with($c['title'], 'Artikel ')) {
            $c['title'] = mb_substr($facts['product'] ?: $title, 0, 100);
        }
        // Gambar unggahan user dipertahankan; gambar artikel diganti hasil ambil terbaru
        $keep = array_values(array_filter($c['images'] ?? [], fn($im) => $im['src'] === 'upload'));
        $c['images'] = array_merge($keep, array_values(array_filter($images, fn($im) => !in_array($im['id'], array_column($keep, 'id'), true))));
        return $c;
    });
    file_put_contents(campaign_dir($cid) . '/article.txt', $text);
    try {
        $c = art_label_images($c, fn($s) => $stage($s, 80), $cancelFlag);
    } catch (Cancelled $e) {
        throw $e;
    } catch (Throwable $e) {
        // Label gambar gagal (AI sibuk): fact sheet tetap tersimpan, gambar dicek ulang saat video dibuat
    }
    update_job($id, ['status' => 'done', 'stage' => 'Selesai', 'progress' => 100]);
}

/* ---------- Naskah variasi ---------- */

function art_usable_images(array $c): array
{
    return array_values(array_filter($c['images'] ?? [], fn($im) => $im['relevant'] && empty($im['off']) && is_file(art_img_file($c['id'], $im['id']))));
}

function art_script(array $c, array $set, array $imgs, callable $stage, string $cancelFlag): array
{
    require_once __DIR__ . '/gemini.php';
    $F = $c['facts'];
    $words = (int) round($set['dur'] * ART_WPS);
    $lang = $set['lang'] === 'en' ? 'English' : 'Bahasa Indonesia santai ala kreator konten (pakai "kamu")';
    $catalog = [];
    foreach ($imgs as $k => $im) {
        $p = $im['parts'] ? ' · bagian: ' . implode(', ', array_map(fn($x) => "{$x['id']} {$x['name']}", $im['parts'])) : '';
        $catalog[] = 'G' . ($k + 1) . ": {$im['label']} ({$im['kind']}" . (!empty($im['text_heavy']) ? ', banyak teks' : '') . ")$p";
    }
    $prev = [];
    foreach ($c['variants'] ?? [] as $k => $v) {
        $prev[] = ($k + 1) . ". format {$v['format']} · angle \"{$v['angle']}\" · hook {$v['hook_type']} · penonton {$v['audience']} · headline \"{$v['headline']}\"";
    }
    $fmt = $set['format'] !== 'auto'
        ? "Format WAJIB: {$set['format']} — " . ART_FORMATS[$set['format']][1] . '.'
        : 'Pilih format yang paling cocok dan BERBEDA dari variasi sebelumnya: ' . implode('; ', array_map(fn($k, $f) => "$k = {$f[1]}", array_keys(array_slice(ART_FORMATS, 1)), array_slice(ART_FORMATS, 1))) . '.';
    $prompt = "Kamu adalah penulis naskah video pendek (TikTok / Reels / Shorts) untuk konten produk. Buat SATU naskah video voice over ± {$set['dur']} detik "
        . "(± $words kata total, jangan lebih dari " . (int) ($words * 1.12) . " kata) dalam $lang.\n\n"
        . "FACT SHEET (satu-satunya sumber fakta — DILARANG menambah angka, harga, spesifikasi, atau klaim yang tidak ada di sini):\n"
        . json_encode($F, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . "\n\n"
        . "GAMBAR YANG TERSEDIA untuk visual:\n" . implode("\n", $catalog) . "\n\n"
        . ($prev ? "VARIASI YANG SUDAH DIBUAT dari artikel ini (variasi baru harus terasa berbeda: ganti kombinasi format / angle / jenis hook / target penonton, "
            . "dan jangan memakai kalimat pembuka atau headline yang mirip):\n" . implode("\n", $prev) . "\n\n" : '')
        . "$fmt\nJenis hook (pilih satu, usahakan beda dari sebelumnya): " . implode(', ', ART_HOOKS) . ".\n"
        . ($set['note'] !== '' ? "Arahan tambahan dari user: {$set['note']}\n" : '')
        . "\nAturan naskah:\n"
        . "- Scene pertama = hook 1 kalimat pendek (maks. 14 kata) yang langsung bikin berhenti scroll.\n"
        . "- 6–12 scene. Tiap scene 1–2 kalimat pendek yang enak diucapkan. Scene terakhir ditutup ajakan ringan (komentar / simpan / follow).\n"
        . "- Tulis supaya dibacakan suara AI: tanpa emoji, tagar, singkatan (tulis \"juta\", \"kilometer per liter\"), tanpa simbol; angka boleh digit.\n"
        . "- shots: 1–3 visual per scene (scene panjang = lebih banyak visual). image = kode gambar (G1, G2, …), part = kode bagian untuk close-up "
        . "(P1…) atau kosong untuk gambar utuh, motion = in | out | left | right | up. Pilih gambar yang paling sesuai isi kalimat, variasikan gambar & "
        . "close-up supaya tidak monoton, hindari gambar \"banyak teks\" kecuali sangat relevan.\n"
        . "- callout: teks layar sangat singkat (maks. 4 kata, mis. \"Rp 25,9 juta\", \"5.000 mAh\", \"#1 Irit\") untuk menonjolkan angka / poin scene itu; "
        . "kosongkan kalau tidak perlu. Jangan isi callout di scene pertama.\n"
        . "- headline: teks besar di layar saat hook (maks. 60 karakter, bikin penasaran, boleh beda dari kalimat hook).\n"
        . "- title: judul posting (maks. 70 karakter); caption: 1–3 kalimat; hashtags: 4–8 tanpa spasi.\n"
        . "- tone: nada baca voice over yang cocok.";
    $schema = ['type' => 'OBJECT', 'properties' => [
        'format' => ['type' => 'STRING', 'enum' => array_values(array_diff(array_keys(ART_FORMATS), ['auto']))],
        'angle' => ['type' => 'STRING'], 'hook_type' => ['type' => 'STRING'], 'audience' => ['type' => 'STRING'],
        'title' => ['type' => 'STRING'], 'headline' => ['type' => 'STRING'], 'caption' => ['type' => 'STRING'],
        'hashtags' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING']],
        'tone' => ['type' => 'STRING', 'enum' => array_values(array_diff(array_keys(TTS_STYLES), ['auto', 'whispers']))],
        'scenes' => ['type' => 'ARRAY', 'items' => ['type' => 'OBJECT', 'properties' => [
            'text' => ['type' => 'STRING'], 'callout' => ['type' => 'STRING'],
            'shots' => ['type' => 'ARRAY', 'items' => ['type' => 'OBJECT', 'properties' => [
                'image' => ['type' => 'STRING'], 'part' => ['type' => 'STRING'], 'motion' => ['type' => 'STRING', 'enum' => ART_MOTIONS],
            ], 'required' => ['image', 'part', 'motion']]],
        ], 'required' => ['text', 'callout', 'shots']]],
    ], 'required' => ['format', 'angle', 'hook_type', 'audience', 'title', 'headline', 'caption', 'hashtags', 'tone', 'scenes']];
    $stage('Menulis naskah variasi baru…', 5);
    [$s] = gemini_generate([['text' => $prompt]], $schema, $cancelFlag, fn($x) => $stage('Naskah: ' . $x, 5));
    // Rapikan: kode gambar valid, scene kosong dibuang
    $scenes = [];
    foreach ($s['scenes'] ?? [] as $k => $sc) {
        $text = trim(preg_replace('/\s+/u', ' ', (string) ($sc['text'] ?? '')));
        if ($text === '') {
            continue;
        }
        $shots = [];
        foreach (array_slice($sc['shots'] ?? [], 0, 3) as $sh) {
            $gi = (int) preg_replace('/\D/', '', (string) ($sh['image'] ?? '')) - 1;
            if (!isset($imgs[$gi])) {
                continue;
            }
            $part = null;
            foreach ($imgs[$gi]['parts'] as $p) {
                if ($p['id'] === strtoupper(trim((string) ($sh['part'] ?? '')))) {
                    $part = $p;
                }
            }
            $shots[] = ['img' => $imgs[$gi]['id'], 'part' => $part, 'motion' => in_array($sh['motion'] ?? '', ART_MOTIONS, true) ? $sh['motion'] : 'in'];
        }
        if (!$shots) {
            $im = $imgs[count($scenes) % count($imgs)];
            $shots[] = ['img' => $im['id'], 'part' => null, 'motion' => ART_MOTIONS[count($scenes) % 5]];
        }
        $scenes[] = ['text' => $text, 'callout' => $k > 0 ? mb_substr(trim((string) ($sc['callout'] ?? '')), 0, 30) : '', 'shots' => $shots];
    }
    if (count($scenes) < 2) {
        throw new RuntimeException('AI gagal menyusun naskah. Coba lagi.');
    }
    $s['scenes'] = $scenes;
    return $s;
}

/** Voice over narasi (Gemini TTS) → WAV 48 kHz stereo, hening awal/akhir dibuang. */
function art_tts(string $script, string $voice, string $tone, string $lang, string $out, string $cancelFlag,
    string $profile = 'Kreator konten yang membawakan video ulasan produk pendek di TikTok/Reels'): void
{
    $style = TTS_STYLES[$tone][1] ?? TTS_STYLES['excited'][1];
    $prompt = "# AUDIO PROFILE: $profile\n\n"
        . "### DIRECTOR'S NOTES\nStyle: $style. Natural, percaya diri, seperti orang sungguhan bercerita ke teman, tidak kaku dan tidak seperti membaca.\n"
        . "Pace: cepat dan mengalir khas video pendek, jeda singkat antar kalimat.\n"
        . ($lang === 'en' ? "Accent: natural American English.\n" : "Accent: Indonesia (Jakarta), pelafalan kata Indonesia & nama merek yang benar.\n")
        . "Ucapkan hanya teks transkrip, tanpa tambahan kata, tawa, atau suara lain.\n\n#### TRANSCRIPT\n$script";
    $payload = json_encode(['contents' => [['parts' => [['text' => $prompt]]]], 'generationConfig' => ['responseModalities' => ['AUDIO'],
        'speechConfig' => ['voiceConfig' => ['prebuiltVoiceConfig' => ['voiceName' => $voice]]]]], JSON_UNESCAPED_UNICODE);
    $audio = null;
    $quota = false;
    $blocked = gemini_quota_blocked();
    foreach (HOOK_TTS_MODELS as $model) {
        if (isset($blocked[$model])) {
            $quota = true;
            continue;
        }
        for ($try = 0; $try < 2 && !$audio; $try++) {
            try {
                [$code, $body] = gemini_http('POST', GEMINI_BASE . "/v1beta/models/$model:generateContent", ['Content-Type: application/json'], $payload, $cancelFlag, 180);
            } catch (Cancelled $e) {
                throw $e;
            } catch (Throwable $e) {
                continue;
            }
            $res = json_decode($body, true);
            $part = $res['candidates'][0]['content']['parts'][0]['inlineData'] ?? null;
            if ($code === 200 && !empty($part['data'])) {
                $audio = [base64_decode($part['data']), (string) ($part['mimeType'] ?? '')];
            } elseif ($code === 429) {
                [$daily, $wait] = gemini_429_info($res);
                if ($daily) {
                    gemini_quota_block($model, time() + max(3600, $wait ?: 86400));
                    $quota = true;
                }
                break;
            } elseif (!in_array($code, [500, 503, 504], true)) {
                break;
            }
        }
        if ($audio) {
            break;
        }
    }
    if (!$audio) {
        throw new RuntimeException($quota ? 'Kuota suara AI Gemini gratis hari ini sudah habis. Coba lagi besok.' : 'Voice over AI gagal dibuat (layanan TTS sedang sibuk). Coba lagi sebentar lagi.');
    }
    $raw = $out . '.src';
    file_put_contents($raw, $audio[0]);
    $in = stripos($audio[1], 'l16') !== false ? '-f s16le -ar ' . (preg_match('/rate=(\d+)/', $audio[1], $r) ? $r[1] : 24000) . ' -ac 1 -i ' : '-i ';
    $trim = 'silenceremove=start_periods=1:start_threshold=-45dB,areverse,silenceremove=start_periods=1:start_threshold=-45dB,areverse';
    sh_exec(sh_arg(FFMPEG) . ' -hide_banner -nostdin -y -loglevel error ' . $in . sh_arg($raw)
        . " -af '$trim,loudnorm=I=-15:TP=-1.5:LRA=11,aformat=sample_rates=48000:channel_layouts=stereo' " . sh_arg($out) . ' 2>&1', $tail, $code);
    @unlink($raw);
    if ($code !== 0 || !is_file($out)) {
        throw new RuntimeException('Gagal menyiapkan voice over.');
    }
}

/**
 * Gemini TTS kadang ikut MEMBACAKAN instruksinya ("Audio profile… Director's notes… Ucapkan hanya teks transkrip…") sebelum naskah.
 * Voice over dibuat + ditranskrip Whisper; kalau di depan naskah ada ucapan berisi kata-kata instruksi, audio dipotong tepat di awal
 * naskah (kata Whisper digeser). Kalau awal naskah tidak ketemu, TTS diulang sekali; masih bocor = gagal (daripada video berisi instruksi).
 * Mengembalikan kata Whisper voice over akhir ($vo & $wav16 sudah final).
 */
function art_vo_words(string $script, string $vo, string $wav16, string $lang, string $tmpDir, string $cancelFlag, callable $tts): array
{
    $tts();
    for ($try = 0; ; $try++) {
        sh_exec(sh_arg(FFMPEG) . ' -hide_banner -nostdin -y -loglevel error -i ' . sh_arg($vo) . ' -ac 1 -ar 16000 -c:a pcm_s16le ' . sh_arg($wav16));
        try {
            $words = whisper_words($wav16, $lang, $tmpDir, $cancelFlag);
        } catch (Cancelled $e) {
            throw $e;
        } catch (Throwable $e) {
            return [];
        }
        // Bocor di belakang: naskah selesai, lalu instruksi / naskah dibacakan lagi → potong tepat setelah naskah pertama
        $k = art_vo_leak($script, $words);
        $end = $k >= 0 ? art_vo_tail($script, array_slice($words, $k)) : 0;
        if ($end > 0) {
            $last = $words[$k + $end - 1][1];
            $stop = min($last + 0.35, max($last, $words[$k + $end][0] - 0.05));
            $tmp = "$vo.cut.wav";
            sh_exec(sh_arg(FFMPEG) . ' -hide_banner -nostdin -y -loglevel error -i ' . sh_arg($vo) . ' -t ' . number_format($stop, 3, '.', '')
                . ' -c:a pcm_s16le ' . sh_arg($tmp), $tail, $code);
            if ($code === 0 && is_file($tmp)) {
                rename($tmp, $vo);
                sh_exec(sh_arg(FFMPEG) . ' -hide_banner -nostdin -y -loglevel error -i ' . sh_arg($vo) . ' -ac 1 -ar 16000 -c:a pcm_s16le ' . sh_arg($wav16));
                $words = array_slice($words, 0, $k + $end);
            } else {
                $k = -1;
            }
        } elseif ($end < 0) {
            $k = -1;
        }
        if ($k === 0) {
            return $words;
        }
        if ($k > 0) {
            $cut = max($words[$k - 1][1], $words[$k][0] - 0.15);
            $tmp = "$vo.cut.wav";
            sh_exec(sh_arg(FFMPEG) . ' -hide_banner -nostdin -y -loglevel error -ss ' . number_format($cut, 3, '.', '') . ' -i ' . sh_arg($vo)
                . ' -af afade=t=in:d=0.03 -c:a pcm_s16le ' . sh_arg($tmp), $tail, $code);
            if ($code === 0 && is_file($tmp)) {
                rename($tmp, $vo);
                sh_exec(sh_arg(FFMPEG) . ' -hide_banner -nostdin -y -loglevel error -i ' . sh_arg($vo) . ' -ac 1 -ar 16000 -c:a pcm_s16le ' . sh_arg($wav16));
                return array_map(function ($w) use ($cut) {
                    $w[0] = max(0, round($w[0] - $cut, 3));
                    $w[1] = max(0, round($w[1] - $cut, 3));
                    return $w;
                }, array_slice($words, $k));
            }
        }
        if ($try >= 1) {
            throw new RuntimeException('Voice over AI membacakan kalimat di luar naskah. Coba buat ulang.');
        }
        $tts();   // awal naskah tidak ketemu: buat ulang suaranya sekali
    }
}

/** Indeks kata Whisper tempat naskah mulai kalau ada instruksi TTS yang ikut terbaca di depannya; 0 = bersih, -1 = bocor tapi awal naskah tidak ketemu. */
function art_vo_leak(string $script, array $words): int
{
    $norm = fn(string $w) => preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtolower($w));
    $st = array_values(array_filter(array_map($norm, preg_split('/\s+/u', $script)), 'strlen'));
    $ws = array_map(fn($w) => $norm((string) $w[2]), $words);
    if (count($st) < 3 || count($ws) < 3) {
        return 0;
    }
    $markers = array_diff(['audio', 'profile', 'director', 'directors', 'notes', 'transkrip', 'transcript', 'accent', 'aksen', 'pace', 'style'], $st);
    $first = array_slice($st, 0, 8);
    $best = null;
    $bestScore = 0;
    $lim = min(count($ws) - 1, 160);
    for ($k = 0; $k <= $lim; $k++) {
        $score = count(array_intersect(array_slice($ws, $k, 8), $first));
        if ($score >= min(4, count($first)) && $score > $bestScore) {
            [$best, $bestScore] = [$k, $score];
        } elseif ($best !== null && $k > $best + 3) {
            break;
        }
    }
    if ($best !== null && $best >= 3) {
        // Ada ucapan sebelum naskah mulai (instruksi atau kalimat karangan TTS): potong, asal kata-katanya memang bukan dari naskah
        // (awal naskah yang salah dengar jangan sampai ikut terbuang)
        $vocab = array_flip(array_filter($st, fn($w) => mb_strlen($w) >= 4));
        $pre = array_values(array_filter(array_slice($ws, 0, $best), fn($w) => mb_strlen($w) >= 4));
        $inScript = count(array_filter($pre, fn($w) => isset($vocab[$w])));
        if (!$pre || $inScript / count($pre) < 0.5) {
            return $best;
        }
    }
    $before = array_slice($ws, 0, $best ?? min(count($ws), 120));
    $leak = count(array_unique(array_intersect($before, $markers))) >= 2;
    if (!$leak) {
        // Awal naskah tidak terdengar sama sekali & suara jauh lebih panjang dari naskah = TTS mengarang sendiri: buat ulang
        return $best === null && count($ws) > count($st) * 1.3 + 10 ? -1 : 0;
    }
    return $best === null || $best === 0 ? -1 : $best;
}

/** Jumlah kata Whisper sampai naskah selesai kalau sesudahnya ada instruksi TTS / naskah yang terbaca ulang; 0 = bersih, -1 = bocor tapi akhir naskah tidak ketemu. */
function art_vo_tail(string $script, array $words): int
{
    $norm = fn(string $w) => preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtolower($w));
    $st = array_values(array_filter(array_map($norm, preg_split('/\s+/u', $script)), 'strlen'));
    $ws = array_map(fn($w) => $norm((string) $w[2]), $words);
    $n = count($st);
    if ($n < 12 || count($ws) < $n + 8) {
        return 0;
    }
    $close = array_slice($st, -6);
    $end = -1;
    $best = 2;
    for ($e = (int) ($n * 0.6); $e <= min(count($ws), (int) ($n * 1.35)); $e++) {   // angka bisa ditulis Whisper lebih pendek / panjang
        $score = count(array_intersect($close, array_slice($ws, max(0, $e - 6), 6))) + ($ws[$e - 1] === end($close) ? 1 : 0);
        if ($score > $best) {
            [$end, $best] = [$e, $score];
        }
    }
    $rest = array_slice($ws, $end > 0 ? $end : (int) ($n * 0.9));
    $markers = array_diff(['audio', 'profile', 'director', 'directors', 'notes', 'transkrip', 'transcript', 'accent', 'aksen', 'pace', 'style'], $st);
    $again = false;
    $first = array_slice($st, 0, 8);
    for ($i = 0; $i + 8 <= count($rest) && !$again; $i++) {
        $again = count(array_intersect($first, array_slice($rest, $i, 8))) >= 5;
    }
    // Sesudah naskah selesai masih ada ucapan (instruksi, naskah diulang, atau kalimat karangan TTS): potong
    return $again || count(array_unique(array_intersect($rest, $markers))) >= 2 || ($end > 0 && count($rest) >= 8) ? $end : 0;
}

/**
 * Pasangan kata naskah → kata Whisper (urutan sama terpanjang, salah dengar kecil tetap dianggap sama): [indeks naskah => indeks kata].
 * Diperlukan karena Whisper meringkas angka ("lima puluh tiga puluh" → "50-30"), jadi jumlah katanya tidak sebanding dengan naskah.
 */
function art_align(array $script, array $heard): array
{
    $norm = fn($t) => preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtolower((string) $t));
    $a = array_map($norm, $script);
    $b = array_map($norm, $heard);
    [$n, $m] = [count($a), count($b)];
    $same = function (string $x, string $y): bool {
        return $x !== '' && ($x === $y || (strlen($x) >= 5 && strlen($y) >= 5 && levenshtein(substr($x, 0, 60), substr($y, 0, 60)) <= intdiv(max(strlen($x), strlen($y)), 4)));
    };
    $L = array_fill(0, $n + 1, array_fill(0, $m + 1, 0));
    $eq = [];
    for ($i = $n - 1; $i >= 0; $i--) {
        for ($j = $m - 1; $j >= 0; $j--) {
            $eq[$i][$j] = $same($a[$i], $b[$j]);
            $L[$i][$j] = $eq[$i][$j] ? $L[$i + 1][$j + 1] + 1 : max($L[$i + 1][$j], $L[$i][$j + 1]);
        }
    }
    $out = [];
    for ($i = $j = 0; $i < $n && $j < $m;) {
        if ($eq[$i][$j] && $L[$i][$j] === $L[$i + 1][$j + 1] + 1) {
            $out[$i++] = $j++;
        } elseif ($L[$i + 1][$j] >= $L[$i][$j + 1]) {
            $i++;
        } else {
            $j++;
        }
    }
    return $out;
}

/** Batas waktu tiap scene: saat kata pertamanya terdengar. Kata itu tidak dikenali → diperkirakan dari kata terdekat yang cocok. */
function art_scene_times(array $scenes, array $words, float $dur): array
{
    $count = fn($t) => count(preg_split('/\s+/u', trim($t), -1, PREG_SPLIT_NO_EMPTY));
    $n = array_map(fn($s) => max(1, $count($s['text'])), $scenes);
    $total = array_sum($n);
    $M = count($words);
    $bounds = [0.0];
    $acc = 0;
    $map = $M >= 2 ? art_align(preg_split('/\s+/u', trim(implode(' ', array_map(fn($s) => trim($s['text']) !== '' ? trim($s['text']) : '-', $scenes)))), array_column($words, 2)) : [];
    $map = count($map) >= $total * 0.5 ? $map : [];   // transkrip terlalu berbeda dari naskah: pembagian proporsional
    foreach (array_slice($n, 0, -1) as $k) {
        $acc += $k;
        if ($M >= 2) {
            $i = $map[$acc] ?? null;
            if ($i === null) {
                [$p, $q, $pi, $qi] = [0, $total, 0, $M];
                foreach ($map as $si => $wi) {
                    if ($si < $acc) {
                        [$p, $pi] = [$si, $wi];
                    } elseif ($si > $acc) {
                        [$q, $qi] = [$si, $wi];
                        break;
                    }
                }
                $i = (int) round($pi + ($acc - $p) / max(1, $q - $p) * ($qi - $pi));
            }
            $i = max(1, min($M - 1, $i));
            $bounds[] = round(($words[$i - 1][1] + $words[$i][0]) / 2, 3);
        } else {
            $bounds[] = round($dur * $acc / $total, 3);
        }
    }
    $bounds[] = $dur;
    // Jaga urutan & panjang minimal
    for ($i = 1; $i < count($bounds) - 1; $i++) {
        $bounds[$i] = max($bounds[$i], $bounds[$i - 1] + 0.8);
    }
    $out = [];
    for ($i = 0; $i < count($scenes); $i++) {
        $out[] = [$bounds[$i], max($bounds[$i] + 0.5, $bounds[$i + 1])];
    }
    return $out;
}

/** Filter ffmpeg satu shot: latar blur + gambar (utuh / close-up bagian) + gerak kamera halus. */
function art_shot_filter(array $im, ?array $part, string $motion, int $W, int $H, int $frames, int $fps): string
{
    [$iw, $ih] = [$im['w'], $im['h']];
    $canvasAR = $W / $H;
    $fg = '';
    if ($part) {
        // Close-up: kotak bagian diperluas sedikit & disamakan rasionya dengan kanvas, lalu memenuhi layar
        [$x0, $y0, $x1, $y1] = $part['box'];
        $cx = ($x0 + $x1) / 2 * $iw;
        $cy = ($y0 + $y1) / 2 * $ih;
        $bw = ($x1 - $x0) * $iw * 1.35;
        $bh = ($y1 - $y0) * $ih * 1.35;
        if ($bw / $bh > $canvasAR) {
            $bh = $bw / $canvasAR;
        } else {
            $bw = $bh * $canvasAR;
        }
        // Minimal 35% sisi gambar supaya tidak terlalu pecah
        $minW = min($iw, $ih * $canvasAR) * 0.45;
        if ($bw < $minW) {
            [$bw, $bh] = [$minW, $minW / $canvasAR];
        }
        if ($bw > $iw) {
            [$bw, $bh] = [$iw, $iw / $canvasAR];
        }
        if ($bh > $ih) {
            [$bw, $bh] = [$ih * $canvasAR, $ih];
        }
        $cxp = max(0, min($iw - $bw, $cx - $bw / 2));
        $cyp = max(0, min($ih - $bh, $cy - $bh / 2));
        $base = sprintf('crop=%d:%d:%d:%d,scale=%d:%d:flags=lanczos', $bw, $bh, $cxp, $cyp, $W, $H);
    } else {
        $imAR = $iw / $ih;
        if (abs($imAR - $canvasAR) / $canvasAR < 0.28) {
            $base = "scale=$W:$H:force_original_aspect_ratio=increase:flags=lanczos,crop=$W:$H";
        } else {
            // Rasio jauh beda: gambar utuh di tengah di atas latar blur gelap gambar yang sama
            $fw = $imAR > $canvasAR ? (int) round($W * 0.94) : -2;
            $fh = $imAR > $canvasAR ? -2 : (int) round($H * 0.8);
            $fg = "split[a][b];[a]scale=$W:$H:force_original_aspect_ratio=increase,crop=$W:$H,boxblur=40:3,eq=brightness=-0.12:saturation=1.2[bg];"
                . "[b]scale=$fw:$fh:flags=lanczos[fg];[bg][fg]overlay=(W-w)/2:(H-h)/2";
            $base = $fg;
        }
    }
    // Gerak kamera: zoompan dari gambar 2x supaya halus
    $z = 0.13;
    $d = max(1, $frames - 1);
    [$zexpr, $xexpr, $yexpr] = match ($motion) {
        'out' => ["1+$z-$z*on/$d", 'iw/2-iw/zoom/2', 'ih/2-ih/zoom/2'],
        'left' => ["1+$z", "(iw-iw/zoom)*(1-on/$d)", 'ih/2-ih/zoom/2'],
        'right' => ["1+$z", "(iw-iw/zoom)*on/$d", 'ih/2-ih/zoom/2'],
        'up' => ["1+$z", 'iw/2-iw/zoom/2', "(ih-ih/zoom)*(1-on/$d)"],
        default => ["1+$z*on/$d", 'iw/2-iw/zoom/2', 'ih/2-ih/zoom/2'],
    };
    $W2 = $W * 2;
    $H2 = $H * 2;
    return "$base,setsar=1,scale=$W2:$H2:flags=bicubic,zoompan=z='$zexpr':x='$xexpr':y='$yexpr':d=1:s={$W}x{$H}:fps=$fps,format=yuv420p";
}

/** Job article_build: satu variasi video → room + proyek editor. */
function run_article_build(string $id, array $job, string $tmpDir, string $cancelFlag): void
{
    $cid = $job['campaign_id'];
    $c = read_campaign($cid);
    if (!$c || empty($c['facts'])) {
        throw new RuntimeException('Artikel belum selesai dibaca.');
    }
    $set = art_settings_clean($c['article_set'] ?? []);
    $stage = fn(string $s, int $p) => update_job($id, ['status' => 'converting', 'stage' => $s, 'progress' => $p]);

    // 1. Label gambar baru (unggahan user) lalu naskah
    try {
        $c = art_label_images($c, fn($s) => $stage($s, 2), $cancelFlag);
    } catch (Cancelled $e) {
        throw $e;
    } catch (Throwable $e) {
        // AI pemeriksa gambar sibuk: gambar yang belum dicek dipakai apa adanya (tanpa close-up)
        $c = update_campaign($cid, function ($c) {
            foreach ($c['images'] as &$im) {
                if ($im['relevant'] === null) {
                    $im['relevant'] = true;
                    $im['label'] = $im['label'] ?: 'gambar dari artikel';
                    $im['kind'] = $im['kind'] ?: 'product';
                }
            }
            return $c;
        });
    }
    $imgs = art_usable_images($c);
    if (!$imgs) {
        throw new RuntimeException('Tidak ada gambar produk yang bisa dipakai. Unggah minimal satu gambar produk.');
    }
    $sc = art_script($c, $set, $imgs, $stage, $cancelFlag);
    $byImg = array_column($imgs, null, 'id');

    // 2. Voice over
    $voice = $set['voice'];
    if ($voice === 'auto') {
        $usedV = array_column($c['variants'] ?? [], 'voice');
        $free = array_values(array_diff(ART_VOICES, array_slice($usedV, -4)));
        $voice = $free ? $free[array_rand($free)] : ART_VOICES[array_rand(ART_VOICES)];
    }
    $stage("Membuat voice over (suara $voice)…", 20);
    $script = implode("\n", array_column($sc['scenes'], 'text'));
    $vo = "$tmpDir/vo.wav";
    $wav16 = "$tmpDir/vo16.wav";
    $words = art_vo_words($script, $vo, $wav16, $set['lang'], $tmpDir, $cancelFlag,
        fn() => art_tts($script, $voice, (string) $sc['tone'], $set['lang'], $vo, $cancelFlag));
    $voDur = (float) cprobe($vo)['duration'];
    if ($voDur < 3) {
        throw new RuntimeException('Voice over terlalu pendek, coba lagi.');
    }

    // 3. Waktu tiap scene dari transkrip voice over
    $stage('Menyelaraskan visual dengan suara…', 35);
    $total = round($voDur + 0.7, 3); // ekor singkat setelah kalimat terakhir
    $times = art_scene_times($sc['scenes'], $words, $total);

    // 4. Render tiap shot
    $vertical = in_array($set['ratio'], ['full', '4:5'], true);
    [$W, $H] = $vertical ? [1080, 1920] : ($set['ratio'] === '1:1' ? [1080, 1080] : [1920, 1080]);
    $fps = 30;
    $shots = [];
    foreach ($sc['scenes'] as $k => $s) {
        [$a, $b] = $times[$k];
        $n = count($s['shots']);
        // Scene panjang dengan 1 visual: dipecah ke beberapa gerak supaya tidak diam lama
        $list = $s['shots'];
        while (($b - $a) / count($list) > 4.5 && count($list) < 4) {
            $last = end($list);
            $list[] = ['img' => $last['img'], 'part' => $last['part'] ? null : ($byImg[$last['img']]['parts'][0] ?? null),
                'motion' => ART_MOTIONS[(array_search($last['motion'], ART_MOTIONS, true) + 2) % 5]];
        }
        $n = count($list);
        foreach ($list as $j => $sh) {
            $shots[] = $sh + ['a' => $a + ($b - $a) * $j / $n, 'b' => $a + ($b - $a) * ($j + 1) / $n];
        }
    }
    $parts = [];
    $acc = 0;
    foreach ($shots as $k => $sh) {
        if (file_exists($cancelFlag)) {
            throw new Cancelled();
        }
        $stage('Merender visual ' . ($k + 1) . '/' . count($shots) . '…', 40 + (int) (50 * $k / count($shots)));
        // Frame dihitung kumulatif supaya total durasi pas dengan suara
        $f0 = (int) round($sh['a'] * $fps);
        $f1 = $k === count($shots) - 1 ? (int) ceil($total * $fps) : (int) round($sh['b'] * $fps);
        $frames = max(2, $f1 - $f0);
        $im = $byImg[$sh['img']];
        $vf = art_shot_filter($im, $sh['part'], $sh['motion'], $W, $H, $frames, $fps);
        $out = sprintf('%s/s%03d.mp4', $tmpDir, $k);
        [$code, $tail] = run(sh_arg(FFMPEG) . ' -hide_banner -nostdin -y -loglevel error -loop 1 -framerate ' . $fps . ' -i '
            . sh_arg(art_img_file($cid, $im['id'])) . ' -filter_complex ' . sh_arg("[0:v]$vf,trim=end_frame={$frames}[v]")
            . " -map '[v]' -frames:v $frames -c:v libx264 -preset veryfast -crf 17 -pix_fmt yuv420p -r $fps " . sh_arg($out), fn() => null, $cancelFlag, 300);
        if ($code !== 0 || !is_file($out)) {
            throw new RuntimeException('Gagal merender visual: ' . error_from($tail));
        }
        $parts[] = $out;
        $acc += $frames;
    }

    // 5. Gabung visual + voice over → video sumber room
    $stage('Menggabungkan video…', 92);
    $list = "$tmpDir/list.txt";
    file_put_contents($list, implode("\n", array_map(fn($p) => "file '" . str_replace("'", "'\\''", $p) . "'", $parts)));
    $aid = bin2hex(random_bytes(8));
    if (!is_dir(SOURCES_DIR)) {
        @mkdir(SOURCES_DIR, 0777, true);
        @chmod(SOURCES_DIR, 0777);
    }
    $src = source_file($aid);
    [$code, $tail] = run(sh_arg(FFMPEG) . ' -hide_banner -nostdin -y -loglevel error -f concat -safe 0 -i ' . sh_arg($list)
        . ' -i ' . sh_arg($vo) . " -map 0:v -map 1:a -c:v copy -af apad -t $total -c:a aac -b:a 256k -ar 48000 -movflags +faststart "
        . sh_arg($src), fn() => null, $cancelFlag, 600);
    if ($code !== 0 || !is_file($src)) {
        throw new RuntimeException('Gagal menggabungkan video: ' . error_from($tail));
    }
    @chmod($src, 0666);
    $info = cprobe($src);
    $dur = (float) $info['duration'];

    // 6. Item editor: callout angka (Teks), SFX pergantian scene, musik latar — semua bisa diubah / dihapus di editor
    $texts = [];
    $sfx = [];
    foreach ($sc['scenes'] as $k => $s) {
        [$a, $b] = $times[$k];
        if ($set['callouts'] && $s['callout'] !== '' && $b - $a > 1.2) {
            $texts[] = ['id' => 'co' . $k . bin2hex(random_bytes(2)), 'text' => $s['callout'], 's' => round($a + 0.15, 3), 'e' => round($b - 0.1, 3),
                'x' => 0.5, 'y' => 0.2, 'font' => 'archivo-black', 'size' => 88, 'bold' => false, 'weight' => 400, 'italic' => false, 'underline' => false,
                'spacing' => 0, 'align' => 'center', 'color' => '#111111', 'opacity' => 100, 'stroke' => '#000000', 'stroke_w' => 0,
                'bg' => '#FFD400', 'bg_opacity' => 100, 'anim' => ['in' => 'pop', 'out' => 'fade', 'din' => 0.35, 'dout' => 0.25]];
        }
        if ($set['sfx'] && $k > 0) {
            $sfx[] = ['file' => 'swoosh.wav', 'at' => max(0, $a - 0.12), 'vol' => 45];
        }
    }
    $music = null;
    if ($set['music'] !== '') {
        $lib = current(array_filter(read_music_library(), fn($m) => $m['file'] === $set['music']));
        if ($lib) {
            $music = ['file' => $lib['file'], 'name' => $lib['name'], 'dur' => (float) $lib['dur'], 'vol' => $set['music_vol']];
        }
    }

    // 7. Daftarkan sebagai room + analisa (seperti Clip film)
    $title = mb_substr(trim((string) $sc['title']) ?: $c['title'], 0, 100);
    $thumbRel = "previews/campaign/$cid/room_$aid.jpg";
    campaign_pub_dir($cid);
    cthumb($src, min(1.0, $dur / 2), DATA_DIR . '/' . $thumbRel, 640);
    $sid = bin2hex(random_bytes(8));
    write_job(['id' => $sid, 'kind' => 'source', 'analysis_id' => $aid, 'url' => '', 'title' => $title, 'thumbnail' => $thumbRel,
        'status' => 'done', 'stage' => 'Selesai', 'progress' => 100, 'created_at' => time(), 'updated_at' => time(), 'size' => filesize($src),
        'width' => $info['width'], 'height' => $info['height'], 'fps' => $info['fps'], 'duration' => $dur, 'vcodec' => 'h264']);
    $headline = mb_substr(trim((string) $sc['headline']), 0, 80);
    $clips = [['start' => 0, 'end' => round($dur, 3), 'title' => $title, 'hook' => $headline, 'quote' => '', 'quote_translation' => '',
        'transcript' => $script, 'category' => 'Clip artikel', 'concept' => (string) $sc['format'],
        'why' => 'Format ' . (ART_FORMATS[$sc['format']][0] ?? $sc['format']) . ' · angle: ' . $sc['angle'] . ' · hook: ' . $sc['hook_type'] . ' · untuk ' . $sc['audience'],
        'on_screen_text' => $headline, 'caption' => (string) $sc['caption'], 'hashtags' => array_values(array_slice((array) $sc['hashtags'], 0, 10)),
        'scores' => [], 'overall' => 0, 'replay' => 0]];
    $an = [
        'id' => $aid,
        'video' => ['id' => $aid, 'url' => '', 'title' => $title, 'uploader' => 'Clip artikel · ' . $c['title'], 'duration' => round($dur, 3), 'thumbnail' => $thumbRel],
        'source' => 'film', 'style' => 'film', 'source_label' => 'Clip artikel: ' . ($c['article']['site'] ?? ''), 'language' => $set['lang'],
        'summary' => 'Clip artikel', 'campaign_id' => $cid, 'clips' => $clips,
        'film' => ['ratio' => $set['ratio'], 'bg' => 'blur', 'texts' => $texts, 'cut_sfx' => $sfx, 'bgm' => $music],
        'created_at' => time(),
    ];
    @mkdir(STORAGE_DIR . '/analyses', 0777, true);
    file_put_contents(STORAGE_DIR . "/analyses/$aid.json", json_encode($an, JSON_UNESCAPED_UNICODE));
    @chmod(STORAGE_DIR . "/analyses/$aid.json", 0666);
    write_job(['id' => $aid, 'kind' => 'analyze', 'url' => '', 'style' => 'film', 'title' => $title, 'thumbnail' => $thumbRel,
        'status' => 'done', 'stage' => 'Selesai', 'progress' => 100, 'created_at' => time(), 'updated_at' => time(), 'source_job' => $sid,
        'clip_count' => 1, 'out_lang_used' => $set['lang'], 'campaign_id' => $cid, 'account_id' => '', 'source_label' => $an['source_label']]);
    $variant = ['job' => $id, 'format' => (string) $sc['format'], 'angle' => mb_substr((string) $sc['angle'], 0, 80), 'hook_type' => mb_substr((string) $sc['hook_type'], 0, 40),
        'audience' => mb_substr((string) $sc['audience'], 0, 60), 'headline' => $headline, 'title' => $title, 'voice' => $voice, 'dur' => round($dur, 1), 'at' => time()];
    update_campaign($cid, function ($c) use ($variant) {
        $c['variants'][] = $variant;
        return $c;
    });
    update_job($id, ['status' => 'done', 'stage' => 'Selesai', 'progress' => 100, 'analysis_id' => $aid, 'duration' => $dur, 'clips' => 1]);
}
