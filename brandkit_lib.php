<?php
// Brand kit: aset VISUAL per brand (mis. "Sinema Update"): template headline khas brand + logo.
// Bedanya dengan preset: preset = resep editing (subtitle, musik, filter, grafik, dll.) yang memilih satu Brand kit;
// logo preset diambil dari Brand kit itu (lihat brandkit_preset_view). Hanya laptop pemilik yang boleh mengubah.
// Template headline brand = template grafik kode di assets/gfx.js dengan properti brand: '<id brand kit>'.
// Item logo: {id, kit, kind: 'logo', name, file, ar, pos (tl/tc/tr/bl/bc/br), w (lebar, pecahan layar), opacity, updated, deleted?}.
// Hapus = tanda deleted (bukan dibuang) supaya ikut terhapus juga di laptop tim saat Brand kit kiriman digabung.
// Data: storage/brandkit.json = { kits: [{id, name, updated}], items: [...] }; tiap item punya 'kit' = id akunnya.
// Gambar = file overlay biasa (previews/overlays/<sha1>.<ext>).
// Template headline = gambar desain + maks. 2 kotak teks (src 'text' = headline / hook clip, 'label' = teks tambahan, mis. judul film).
// Di editor template muncul sebagai template grafik bertipe kit_<id>, dikelompokkan per akun (lihat assets/gfx.js).

require_once __DIR__ . '/subtitles.php';  // SUB_FONT_LIST
require_once __DIR__ . '/editor_lib.php'; // OVERLAY_DIR
require_once __DIR__ . '/brandkit_merge.php'; // brandkit_merge_shipped

ini_set('serialize_precision', '-1'); // angka pecahan ditulis pendek (0.05, bukan 0.05000000000000000277…)

define('BRANDKIT_FILE', STORAGE_DIR . '/brandkit.json');
// Hanya laptop developer utama (punya file penanda ini) yang boleh membuat / mengubah / mengekspor Brand kit.
// Laptop tim: baca saja; Brand kit datang lewat install/update-mac.sh (folder brandkit/) atau Impor kit.
// File ini ada di storage/ (tidak ikut git & file library), jadi tidak pernah terbawa ke laptop tim.
define('BRANDKIT_OWNER_FILE', STORAGE_DIR . '/brandkit.owner');
// Brand kit kiriman developer, ikut kode aplikasi lewat git (dibuat otomatis di laptop developer, lihat brandkit_publish).
define('BRANDKIT_SHIPPED_DIR', APP_DIR . '/brandkit');
define('BRANDKIT_SHIPPED_STAMP', STORAGE_DIR . '/brandkit.shipped');

function brandkit_can_edit(): bool
{
    // Laptop pemilik: storage/owner.key (sidik laptop ini, lihat usage_lib.php) atau penanda lama storage/brandkit.owner
    return is_file(BRANDKIT_OWNER_FILE) || (function_exists('modal_is_owner') && modal_is_owner());
}

/**
 * Laptop tim: pasang Brand kit kiriman developer (folder brandkit/) begitu kodenya berubah, tanpa menunggu
 * install/update-mac.sh. Jalan sebagai Apache, jadi aman soal izin folder previews/ & storage/.
 */
function brandkit_sync_shipped(): void
{
    static $done = false;
    if ($done || brandkit_can_edit()) {
        return;
    }
    $done = true;
    $sig = brandkit_shipped_sig(APP_DIR);
    if ($sig === '' || $sig === trim((string) @file_get_contents(BRANDKIT_SHIPPED_STAMP))) {
        return;
    }
    try {
        brandkit_merge_shipped(APP_DIR, DATA_DIR);
        $tmp = BRANDKIT_SHIPPED_STAMP . '.tmp' . getmypid();
        if (@file_put_contents($tmp, $sig) !== false) {
            @chmod($tmp, 0666);
            @rename($tmp, BRANDKIT_SHIPPED_STAMP) || @unlink($tmp);
        }
    } catch (Throwable) {
        // dicoba lagi saat halaman berikutnya dibuka
    }
}

/**
 * Laptop developer: salin Brand kit (data + gambar yang dipakai) ke folder brandkit/ di kode aplikasi setiap kali disimpan,
 * supaya tinggal di-commit & push; laptop tim memasangnya otomatis setelah update.
 * Folder brandkit/ harus bisa ditulis Apache (chmod 777); kalau tidak, pakai bash install/publish-brandkit.sh.
 */
function brandkit_publish(array $kit): void
{
    $dir = BRANDKIT_SHIPPED_DIR;
    if (!brandkit_can_edit() || !is_dir($dir) || !is_writable($dir)) {
        return;
    }
    @mkdir("$dir/overlays", 0777, true);
    $used = [];
    foreach ($kit['items'] as $it) {
        $f = (string) ($it['file'] ?? '');
        // Item terhapus cukup dikirim tanda hapusnya, gambarnya tidak ikut
        if (!empty($it['deleted']) || !preg_match('/^[a-f0-9]{40}\.(png|jpg|webp)$/', $f) || !is_file(OVERLAY_DIR . "/$f")) {
            continue;
        }
        $used[$f] = true;
        if (!is_file("$dir/overlays/$f") && @copy(OVERLAY_DIR . "/$f", "$dir/overlays/$f")) {
            @chmod("$dir/overlays/$f", 0666);
        }
    }
    foreach (glob("$dir/overlays/*") ?: [] as $f) {
        if (!isset($used[basename($f)])) {
            @unlink($f);
        }
    }
    $tmp = "$dir/brandkit.json.tmp" . getmypid();
    if (@file_put_contents($tmp, json_encode(['kits' => array_values($kit['kits']), 'items' => array_values($kit['items'])],
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) !== false) {
        @chmod($tmp, 0666);
        @rename($tmp, "$dir/brandkit.json") || @unlink($tmp);
    }
}

function brandkit_read(): array
{
    brandkit_sync_shipped();
    $d = json_decode((string) @file_get_contents(BRANDKIT_FILE), true);
    $kit = ['kits' => array_values((array) ($d['kits'] ?? [])), 'items' => array_values((array) ($d['items'] ?? []))];
    // Data lama (sebelum ada akun): semua item masuk satu akun, dinamai dari template / logo pertama
    $orphans = array_filter($kit['items'], fn($it) => empty($it['kit']));
    if ($orphans) {
        $id = bin2hex(random_bytes(4));
        $first = array_values(array_filter($orphans, fn($it) => empty($it['deleted'])))[0] ?? reset($orphans);
        $kit['kits'][] = ['id' => $id, 'name' => $first['name'] ?? 'Akun 1', 'updated' => time()];
        $kit['items'] = array_map(fn($it) => empty($it['kit']) ? ['kit' => $id] + $it : $it, $kit['items']);
        try {
            brandkit_write($kit);
        } catch (Throwable) {
        }
    }
    return $kit;
}

function brandkit_write(array $kit): void
{
    $tmp = BRANDKIT_FILE . '.tmp' . getmypid();
    file_put_contents($tmp, json_encode(['kits' => array_values($kit['kits']), 'items' => array_values($kit['items'])],
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    @chmod($tmp, 0666);
    if (!@rename($tmp, BRANDKIT_FILE)) {
        @unlink($tmp);
        throw new RuntimeException('Brand kit gagal disimpan.');
    }
    brandkit_publish($kit);
}

function brandkit_kit_name(string $name): string
{
    return mb_substr(trim(preg_replace('/\s+/', ' ', $name)), 0, 50);
}

/**
 * Logo kecil di atas template akun (digambar langsung di grafik template, lihat kitCanvas di assets/gfx.js):
 * logo_on, logo_pos (tl = kiri atas, tr = kanan atas), logo_w = lebar logo, pecahan lebar layar 1080.
 */
function brandkit_logo_opts(array $in, array $cur = []): array
{
    $w = $in['logo_w'] ?? $cur['logo_w'] ?? 0.2;
    return [
        'logo_on' => array_key_exists('logo_on', $in) ? !empty($in['logo_on']) : !empty($cur['logo_on']),
        'logo_pos' => in_array($in['logo_pos'] ?? $cur['logo_pos'] ?? '', ['tl', 'tr'], true) ? ($in['logo_pos'] ?? $cur['logo_pos']) : 'tl',
        'logo_w' => is_numeric($w) ? round(max(0.08, min(0.4, (float) $w)), 3) : 0.2,
    ];
}

/** Rapikan satu item dari form / file impor. null = tidak valid. $kits = id akun yang ada. */
function brandkit_clean(array $in, array $kits): ?array
{
    $kind = in_array($in['kind'] ?? '', ['logo', 'headline'], true) ? $in['kind'] : null;
    $file = (string) ($in['file'] ?? '');
    // Template frame boleh tanpa gambar design: semua visualnya lapisan bentuk (kode) + kotak teks + logo
    $noImg = $kind === 'headline' && !empty($in['frame']) && $file === '';
    if (!$kind || (!$noImg && !preg_match('/^[a-f0-9]{40}\.(png|jpg|webp)$/', $file)) || !in_array($in['kit'] ?? '', $kits, true)) {
        return null;
    }
    $num = fn($v, $lo, $hi, $d) => is_numeric($v) ? round(max($lo, min($hi, (float) $v)), 4) : $d;
    $hex = fn($v, $d) => preg_match('/^#[0-9a-f]{6}$/i', (string) $v) ? strtoupper((string) $v) : $d;
    $id = preg_match('/^[a-f0-9]{10}$/', (string) ($in['id'] ?? '')) ? $in['id'] : bin2hex(random_bytes(5));
    $pl = (array) ($in['place'] ?? []);
    $item = [
        'id' => $id,
        'kit' => $in['kit'],
        'kind' => $kind,
        'name' => mb_substr(trim((string) ($in['name'] ?? '')), 0, 60) ?: ($kind === 'logo' ? 'Logo' : 'Headline'),
        'file' => $file,
        'iw' => (int) max(1, min(10000, (int) ($in['iw'] ?? 1080))),
        'ih' => (int) max(1, min(10000, (int) ($in['ih'] ?? 1920))),
        // Posisi bawaan di video 1080x1920: titik tengah (x, y) & lebar, pecahan layar
        'place' => ['x' => $num($pl['x'] ?? null, -0.5, 1.5, 0.5), 'y' => $num($pl['y'] ?? null, -0.5, 1.5, 0.5), 'w' => $num($pl['w'] ?? null, 0.03, 1.5, 1)],
        'updated' => time(),
    ];
    if ($kind === 'logo') {
        $item['opacity'] = (int) $num($in['opacity'] ?? 100, 0, 100, 100);
        return $item;
    }
    $item['show'] = ($in['show'] ?? '') === 'hook' ? 'hook' : 'all';   // tampil sepanjang clip / detik-detik awal saja
    $slots = [];
    // src: 'text' = headline (diisi hook clip), 'label' = teks tambahan per clip (maks. satu masing-masing),
    // 'static' = tulisan tetap dari design (mis. "Source:"), isinya = sample, tidak diubah per clip
    foreach (array_slice((array) ($in['slots'] ?? []), 0, 10) as $s) {
        $src = in_array($s['src'] ?? '', ['label', 'static'], true) ? $s['src'] : 'text';
        if ($src !== 'static' && in_array($src, array_column($slots, 'src'), true)) {
            continue;
        }
        if ($src === 'static' && trim((string) ($s['sample'] ?? '')) === '') {
            continue;
        }
        $slots[] = [
            'src' => $src,
            'name' => mb_substr(trim((string) ($s['name'] ?? '')), 0, 30) ?: ($src === 'text' ? 'Headline' : ($src === 'label' ? 'Teks tambahan' : 'Teks tetap')),
            'x' => $num($s['x'] ?? null, 0, 1, 0.1), 'y' => $num($s['y'] ?? null, 0, 1, 0.1),
            'w' => $num($s['w'] ?? null, 0.02, 1, 0.8), 'h' => $num($s['h'] ?? null, 0.01, 1, 0.1),
            'font' => isset(SUB_FONT_LIST[$s['font'] ?? '']) ? $s['font'] : '',
            'weight' => in_array((string) ($s['weight'] ?? ''), ['400', '500', '600', '700', '800', '900'], true) ? (string) $s['weight'] : '',
            'size' => (int) $num($s['size'] ?? 72, 8, 600, 72),           // ukuran huruf maks. (px gambar desain); mengecil otomatis kalau tidak muat
            'lh' => $num($s['lh'] ?? 1.15, 0.7, 2.5, 1.15),
            'pad' => (int) $num($s['pad'] ?? 0, 0, 300, 0),                  // jarak teks dari tepi kiri & kanan kotak (px gambar desain)
            'color' => $hex($s['color'] ?? '', '#FFFFFF'),
            'hc' => $hex($s['hc'] ?? '', '#FFD43B'),                       // warna sorotan *kata*
            'align' => in_array($s['align'] ?? '', ['left', 'center', 'right'], true) ? $s['align'] : 'left',
            'valign' => in_array($s['valign'] ?? '', ['top', 'middle', 'bottom'], true) ? $s['valign'] : 'middle',
            'upper' => !empty($s['upper']),
            'shadow' => !empty($s['shadow']),
            'under' => !empty($s['under']),                                // digambar di belakang gambar design
            'sample' => mb_substr(trim((string) ($s['sample'] ?? '')), 0, 200),
        ];
    }
    if (!$slots) {
        return null;
    }
    $item['slots'] = $slots;
    /*
     * Template "frame" (layar penuh 9:16): kanvas = layar 1080x1920, jadi semua lapisan bebas diletakkan di mana saja:
     * img = posisi gambar design (titik tengah x, y & lebar, pecahan layar), kotak teks dalam pecahan layar
     * (size & pad dalam px layar 1080), logo = logo akun di atas template dengan posisi & ukurannya sendiri.
     * Di editor clip, template frame menutupi layar penuh (place 0.5/0.5/1).
     */
    if (!empty($in['frame'])) {
        $im = (array) ($in['img'] ?? []);
        $lg = (array) ($in['logo'] ?? []);
        $item['frame'] = true;
        $item['place'] = ['x' => 0.5, 'y' => 0.5, 'w' => 1];
        // h (opsional) = tinggi gambar, pecahan tinggi layar; kosong = ikut rasio asli gambar
        $item['img'] = ['x' => $num($im['x'] ?? null, -1, 2, 0.5), 'y' => $num($im['y'] ?? null, -1, 2, 0.5), 'w' => $num($im['w'] ?? null, 0.01, 3, 1)]
            + (is_numeric($im['h'] ?? null) ? ['h' => $num($im['h'], 0.005, 3, 0.1)] : [])
            + (is_numeric($im['k'] ?? null) ? ['k' => $num($im['k'], 0.01, 20, 1)] : [])   // skala isi design (logo / teks tetap seukuran ini)
            // off = gambar design tidak digambar; hanya jadi sumber bagian yang dipisah (logo / ikon), sisanya sudah jadi kode
            + (!empty($im['off']) ? ['off' => true] : []);
        // Bagian design yang dipisah jadi lapisan sendiri (mis. teks "Source:"): sx/sy/sw/sh = area asal di gambar (pecahan),
        // x/y = titik tengah & w/h = ukuran di layar (pecahan); area asal dikosongkan. hide = bagian itu dihapus dari design.
        $parts = [];
        foreach (array_slice((array) ($in['parts'] ?? []), 0, 12) as $pt) {
            $pt = (array) $pt;
            $parts[] = [
                'sx' => $num($pt['sx'] ?? null, 0, 1, 0), 'sy' => $num($pt['sy'] ?? null, 0, 1, 0),
                'sw' => $num($pt['sw'] ?? null, 0.001, 1, 0.1), 'sh' => $num($pt['sh'] ?? null, 0.001, 1, 0.1),
                'x' => $num($pt['x'] ?? null, -1, 2, 0.5), 'y' => $num($pt['y'] ?? null, -1, 2, 0.5),
                'w' => $num($pt['w'] ?? null, 0.002, 3, 0.1), 'h' => $num($pt['h'] ?? null, 0.002, 3, 0.05),
                'hide' => !empty($pt['hide']),
                'fill' => !empty($pt['fill']),
                'key' => (int) $num($pt['key'] ?? 0, 0, 100, 0),   // hapus latar bagian: toleransi warna, 0 = mati   // bekas area diisi warna sekitarnya (kiri-kanan), bukan dibiarkan bolong
            ];
        }
        if ($parts && !$noImg) {
            $item['parts'] = $parts;
        }
        // Lapisan bentuk (digambar kode, bisa diedit): panel / kotak / strip / garis, warna polos atau gradasi.
        // x/y/w/h = pojok kiri atas & ukuran (pecahan layar); r = sudut membulat & bw = tebal garis tepi (px layar 1080);
        // c/a = warna & opacity, c2/a2 = warna & opacity ujung gradasi (g: '' = polos, 'v' = atas→bawah, 'h' = kiri→kanan);
        // top = di depan gambar design (bawaan: di belakangnya). Kotak teks & logo selalu di depan bentuk.
        $shapes = [];
        foreach (array_slice((array) ($in['shapes'] ?? []), 0, 16) as $sh) {
            $sh = (array) $sh;
            $shapes[] = [
                'name' => mb_substr(trim((string) ($sh['name'] ?? '')), 0, 30) ?: 'Bentuk',
                'x' => $num($sh['x'] ?? null, -1, 2, 0), 'y' => $num($sh['y'] ?? null, -1, 2, 0.7),
                'w' => $num($sh['w'] ?? null, 0.001, 3, 1), 'h' => $num($sh['h'] ?? null, 0.0005, 3, 0.3),
                'c' => $hex($sh['c'] ?? '', '#131313'), 'a' => (int) $num($sh['a'] ?? 100, 0, 100, 100),
                'g' => in_array($sh['g'] ?? '', ['v', 'h'], true) ? $sh['g'] : '',
                'c2' => $hex($sh['c2'] ?? '', '#131313'), 'a2' => (int) $num($sh['a2'] ?? 0, 0, 100, 0),
                'r' => (int) $num($sh['r'] ?? 0, 0, 500, 0),
                'bc' => $hex($sh['bc'] ?? '', '#FFFFFF'), 'bw' => (int) $num($sh['bw'] ?? 0, 0, 60, 0),
                'top' => !empty($sh['top']),
            ] + (is_numeric($sh['am'] ?? null) && ($sh['g'] ?? '') !== '' ? ['am' => (int) $num($sh['am'], 0, 100, 50)] : []);   // opacity titik tengah gradasi
        }
        if ($shapes) {
            $item['shapes'] = $shapes;
        }
        if ($noImg) {
            [$item['iw'], $item['ih']] = [1080, 1920];
            $item['img'] = ['x' => 0.5, 'y' => 0.5, 'w' => 1];
        }
        $item['logo'] = [
            'on' => !empty($lg['on']),
            'id' => preg_match('/^[a-f0-9]{10}$/', (string) ($lg['id'] ?? '')) ? $lg['id'] : '',
            'x' => $num($lg['x'] ?? null, -0.5, 1.5, 0.16), 'y' => $num($lg['y'] ?? null, -0.5, 1.5, 0.08),
            'w' => $num($lg['w'] ?? null, 0.02, 1, 0.24),
            'opacity' => (int) $num($lg['opacity'] ?? 100, 0, 100, 100),
        ];
    }
    return $item;
}

/**
 * Data untuk halaman (editor & Brand kit): akun + item. Template yang dihapus tetap dikirim (deleted) supaya grafik
 * lama di clip masih bisa diedit; nama akun yang sudah dihapus juga tetap ada di kits_all.
 */
function brandkit_public(): array
{
    $kit = brandkit_read();
    // file '' = template frame tanpa gambar design (semua visual dari kode) — tetap ditampilkan
    $items = array_values(array_filter($kit['items'], fn($it) => ($it['file'] ?? '') === '' && !empty($it['frame'])
        || is_file(OVERLAY_DIR . '/' . ($it['file'] ?? ''))));
    return ['kits' => array_values(array_filter($kit['kits'], fn($k) => empty($k['deleted']))), 'kits_all' => $kit['kits'], 'items' => $items,
        'can_edit' => brandkit_can_edit()];
}

/** Logo aktif satu brand (urutan unggah). */
function brandkit_logos(array $kit, string $kid): array
{
    return array_values(array_filter($kit['items'], fn($it) => ($it['kit'] ?? '') === $kid && ($it['kind'] ?? '') === 'logo'
        && empty($it['deleted']) && isset($it['pos'])));
}

/** Logo baru dari gambar unggahan (bentuk sama dengan logo preset lama: posisi pojok + lebar). */
function brandkit_logo_item(string $kid, string $file, int $w, int $h, string $name, array $from = []): array
{
    return [
        'id' => bin2hex(random_bytes(5)), 'kit' => $kid, 'kind' => 'logo', 'name' => mb_substr(trim($name), 0, 40) ?: 'Logo', 'file' => $file,
        'ar' => (float) ($from['ar'] ?? ($h ? round($w / $h, 4) : 1)),
        'pos' => in_array($from['pos'] ?? '', ['tl', 'tc', 'tr', 'bl', 'bc', 'br'], true) ? $from['pos'] : 'tr',
        'w' => round(max(0.05, min(0.9, (float) ($from['w'] ?? 0.22))), 3),
        'opacity' => (int) max(10, min(100, (int) ($from['opacity'] ?? 100))),
        'updated' => time(),
    ];
}

/**
 * Preset untuk halaman: logos = logo Brand kit yang dipilih preset (kit), bentuknya sama dengan logo preset lama,
 * jadi editor clip & editor manual tetap membaca p.logos. Brand kit yang sudah dihapus dianggap tidak dipilih.
 */
function brandkit_preset_view(array $list): array
{
    $kit = brandkit_read();
    $live = array_column(array_filter($kit['kits'], fn($k) => empty($k['deleted'])), 'name', 'id');
    return array_map(function ($p) use ($kit, $live) {
        unset($p['logos']);
        $kid = (string) ($p['kit'] ?? '');
        $p['kit'] = isset($live[$kid]) ? $kid : '';
        $p['kit_name'] = $live[$kid] ?? '';
        $p['logos'] = $p['kit'] !== '' ? array_map(fn($l) => array_intersect_key($l, array_flip(['id', 'name', 'file', 'ar', 'pos', 'w', 'opacity'])),
            brandkit_logos($kit, $kid)) : [];
        return $p;
    }, $list);
}

/**
 * Pindahkan logo yang dulu diunggah per preset ke Brand kit: satu brand per preset (nama sama dengan preset, atau brand
 * bernama sama yang sudah ada), preset lalu memakai brand itu. Jalan sekali saja per preset (logos dihapus dari preset).
 */
function brandkit_migrate_preset_logos(array $list): array
{
    if (!array_filter($list, fn($p) => !empty($p['logos']))) {
        return $list;
    }
    $kit = brandkit_read();
    foreach ($list as &$p) {
        if (empty($p['logos'])) {
            continue;
        }
        $name = brandkit_kit_name((string) ($p['name'] ?? '')) ?: 'Brand';
        $kid = '';
        foreach ($kit['kits'] as $k) {
            if (empty($k['deleted']) && mb_strtolower($k['name']) === mb_strtolower($name)) {
                $kid = $k['id'];
            }
        }
        if ($kid === '') {
            $kid = bin2hex(random_bytes(4));
            $kit['kits'][] = ['id' => $kid, 'name' => $name, 'updated' => time()];
        }
        foreach ((array) $p['logos'] as $l) {
            if (preg_match('/^[a-f0-9]{40}\.(png|jpg|webp)$/', (string) ($l['file'] ?? ''))) {
                $kit['items'][] = brandkit_logo_item($kid, $l['file'], 0, 0, (string) ($l['name'] ?? 'Logo'), $l);
            }
        }
        $p['kit'] = !empty($p['kit']) ? $p['kit'] : $kid;
        unset($p['logos']);
    }
    unset($p);
    brandkit_write($kit);
    return $list;
}

/** Script penyisip data kit untuk halaman yang memuat assets/gfx.js (harus sebelum gfx.js). */
function brandkit_script(): string
{
    return '<script>window.BRAND_KIT = ' . json_encode(brandkit_public(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) . ';</script>';
}
