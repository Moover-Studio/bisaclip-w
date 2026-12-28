<?php
// Clip animasi: visual video narasi dibuat sebagai animasi (Remotion + Three.js di folder anim/), bukan footage.
// Alur: naskah & suara dari pipeline narasi (narasi_lib.php) → AI menyusun storyboard dari katalog adegan → props JSON →
// Remotion merender → digabung dengan voice over → didaftarkan sebagai room (subtitle, musik, jadwal lewat editor biasa).

require_once __DIR__ . '/anim2d_lib.php';   // gaya 2D (default); file ini: mesin render + gaya diorama 3D

const ANIM_DIR = APP_DIR . '/anim';
const ANIM_SCENES = ['world', 'object', 'number', 'timeline', 'bars', 'list', 'map', 'compare', 'title'];
const ANIM_FOCUS = ['wide', 'surface', 'under', 'close', 'top'];
const ANIM_WORLD_KINDS = ['fill', 'pile', 'rods', 'wall', 'city', 'spray', 'bubbles', 'tunnel', 'shaft'];
const ANIM_OBJ_KINDS = ['building', 'house', 'tree', 'ship', 'boat', 'crane', 'truck', 'car', 'person', 'factory', 'tower', 'drill', 'rock', 'coin', 'phone', 'rocket',
    'excavator', 'container', 'windmill', 'solar', 'tank', 'chimney', 'watertower', 'cone', 'buoy', 'cargo', 'worker'];
const ANIM_LAYER_COLORS = ['lumpur' => '#8a7a68', 'lempung' => '#a0805c', 'pasir' => '#c9a46c', 'batu' => '#7d7f86', 'tanah' => '#8b6a4a',
    'kapur' => '#d8d2c2', 'gambut' => '#4f3f30', 'tanah liat merah' => '#a4583e', 'kerikil' => '#9a948a'];
const ANIM_GROUND = ['rumput' => '#7fbf5a', 'pasir' => '#e3c88f', 'tanah' => '#9b7653', 'beton' => '#b9bec6'];
const ANIM_ACCENTS = ['#FFC531', '#FF7A45', '#3DDC97', '#4DA3FF', '#FF5C8A'];

function anim_node(): string
{
    return tool_path('node', IS_WIN ? [STORAGE_DIR . '/node/node.exe'] : ['/usr/local/bin/node', '/opt/homebrew/bin/node']);
}

/** Mesin animasi siap? ['ok' => bool, 'error' => pesan untuk user]. */
function anim_ready(): array
{
    if (!is_file(anim_node())) {
        return ['ok' => false, 'error' => 'Node.js belum terpasang. ' . (IS_WIN ? 'Jalankan .\\update untuk memasangnya.' : 'Pasang Node.js (brew install node), lalu jalankan npm install di folder anim.')];
    }
    if (!is_file(ANIM_DIR . '/node_modules/@remotion/cli/remotion-cli.js')) {
        return ['ok' => false, 'error' => 'Mesin animasi belum terpasang. ' . (IS_WIN ? 'Jalankan .\\update.' : 'Jalankan npm install di folder anim.')];
    }
    return ['ok' => true, 'error' => ''];
}

/**
 * Storyboard dari naskah: satu adegan animasi per kalimat (scene naskah), waktu mengikuti voice over.
 * $times = [scene => [mulai, selesai]]. Mengembalikan props untuk Remotion (lihat anim/src/types.ts).
 */
function anim_storyboard(array $c, array $sc, array $times, float $total, array $set, callable $stage, string $cancelFlag, array $research = []): array
{
    require_once __DIR__ . '/gemini.php';
    $scenes = $sc['scenes'];
    $list = [];
    foreach ($scenes as $k => $s) {
        $list[] = "S$k (" . round($times[$k][1] - $times[$k][0], 1) . ' dtk' . (($s['step'] ?? 0) ? ', langkah ' . $s['step'] : '') . '): "' . $s['text'] . '"';
    }
    $steps = (array) ($sc['steps'] ?? []);
    $prompt = "Kamu sutradara video animasi penjelasan (explainer) vertikal 9:16 bergaya diorama 3D low-poly yang bersih, seperti channel edukasi TikTok.\n"
        . "Topik: \"{$c['topic']}\"\nJudul: \"{$c['title']}\"\n" . ($steps ? 'Langkah: ' . implode(', ', array_map(fn($n, $i) => ($i + 1) . ". $n", $steps, array_keys($steps))) . "\n" : '')
        . ($research ? "\n" . nar_facts_text($research) . "\n" : '')
        . "\nNaskah voice over (S0, S1, … berurutan):\n" . implode("\n", $list) . "\n\n"
        . "Buat storyboard: TEPAT satu shot untuk tiap S, urut, i = nomor S. Pilih type yang paling menggambarkan makna kalimat itu:\n"
        . "- world: dunia diorama 3D potongan melintang (langit, laut / darat, lapisan tanah di bawahnya). Cocok untuk bangunan, infrastruktur, reklamasi, tambang, "
        . "geologi, kota, pertanian, pantai, laut, banjir. SEMUA shot world dalam satu video memakai SATU dunia yang sama dan objek yang sudah ditambahkan tetap ada "
        . "(jadi tambahkan objek bertahap mengikuti cerita, jangan menambah ulang). Isi: focus (wide = seluruh dunia, surface = permukaan dekat, under = lapisan tanah "
        . "dari samping, close = dekat sekali, top = dari atas), fx (-1 kiri … 1 kanan, posisi kamera), add = objek baru yang muncul di shot ini "
        . "[{kind, x (-1…1), w (lebar 0,05…1), count, label, layer}], labels = teks keterangan di layar [{text, x 0…1, y 0,15…0,6}], hl = nomor lapisan tanah yang disorot (0 = paling atas).\n"
        . "  kind khusus dunia: fill (urugan / pulau yang naik dari dasar sampai di atas air), pile (tumpukan pasir tambahan di atas urugan), rods (tiang / sedotan vertikal "
        . "masuk ke tanah), wall (tanggul batu di tepi area), city (banyak gedung tumbuh di area), spray (semprotan pasir dari x ke arah x + w), bubbles (air keluar "
        . "dari tanah naik ke atas), tunnel (terowongan horizontal dibor mesin bor di dalam lapisan tanah nomor layer, maju dari x ke x + w), shaft (lubang / sumur vertikal "
        . "dari permukaan sampai lapisan nomor layer). kind objek: " . implode(', ', ANIM_OBJ_KINDS) . ".\n"
        . "- object: satu objek 3D berputar di panggung (kind, count 1–5, title, caption).\n"
        . "- number: angka besar yang menghitung naik (value angka murni, prefix, suffix satuan, title, caption). HANYA angka yang ada di kalimat / fakta.\n"
        . "- timeline: garis waktu (points [{label = tahun / waktu, note}], active = indeks yang disorot, title).\n"
        . "- bars: grafik batang perbandingan (items [{label, value}], unit, active, title). Hanya angka dari fakta.\n"
        . "- list: daftar bernomor (items [{label, note}], active, title). Pakai untuk kalimat pengantar \"Ada N langkah\" (items = nama langkah).\n"
        . "- map: penanda lokasi di peta bergaya (place, region, caption).\n"
        . "- compare: dua kolom perbandingan (left {title, lines}, right {title, lines}, title).\n"
        . "- title: teks besar + ikon (title maks. 7 kata, icon 1 karakter seperti ? ! atau angka, caption). Cocok untuk hook / pertanyaan / kesimpulan.\n"
        . "Aturan:\n"
        . "- WAJIB untuk tiap shot world: add berisi objek baru ATAU labels berisi keterangan, dan focus / fx berbeda dari shot world sebelumnya "
        . "(gambar harus memperlihatkan apa yang diucapkan, mis. kalimat tentang mengebor → tunnel / drill, tentang tanah lunak → focus under + hl lapisan itu).\n"
        . "- WAJIB untuk tiap shot: title (judul pendek) & caption; list → items; number → value; timeline → points.\n"
        . "- Variasikan: jangan lebih dari 3 shot non-world berturut-turut dengan type sama. Kalau topik cocok dengan dunia diorama, sebagian besar shot = world "
        . "(kamera berpindah fokus mengikuti cerita) diselingi number / list / timeline / map.\n"
        . "- Kalau topik TIDAK cocok dengan dunia diorama (mis. tokoh, sejarah politik, keuangan, kesehatan), world.use = false dan pakai object, number, timeline, bars, "
        . "list, map, compare, title.\n"
        . "- Semua teks di layar (title, label, caption, note, place) maks. 5 kata, Bahasa " . ($set['lang'] === 'en' ? 'Inggris' : 'Indonesia') . ", diambil dari kalimat / fakta. "
        . "Jangan mengarang angka, nama, atau tahun.\n"
        . "- world: sky (day / dusk / night), water (0 = daratan, 0,5–2,5 tinggi air laut / sungai), ground (rumput / pasir / tanah / beton, kalau water = 0), "
        . "layers = 2–4 lapisan tanah dari atas [{name (2–3 kata, mis. \"lumpur lunak\"), color (" . implode(' / ', array_keys(ANIM_LAYER_COLORS)) . "), depth 0,8–2,5}].";
    $item = ['type' => 'OBJECT', 'properties' => ['kind' => ['type' => 'STRING', 'enum' => array_merge(ANIM_WORLD_KINDS, ANIM_OBJ_KINDS)],
        'x' => ['type' => 'NUMBER'], 'w' => ['type' => 'NUMBER'], 'count' => ['type' => 'INTEGER'], 'label' => ['type' => 'STRING'], 'layer' => ['type' => 'INTEGER']],
        'required' => ['kind', 'x', 'w', 'label']];
    $pt = ['type' => 'OBJECT', 'properties' => ['label' => ['type' => 'STRING'], 'note' => ['type' => 'STRING'], 'value' => ['type' => 'NUMBER']], 'required' => ['label']];
    $col = ['type' => 'OBJECT', 'properties' => ['title' => ['type' => 'STRING'], 'lines' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING']]], 'required' => ['title', 'lines']];
    $schema = ['type' => 'OBJECT', 'properties' => [
        'world' => ['type' => 'OBJECT', 'properties' => [
            'use' => ['type' => 'BOOLEAN'], 'sky' => ['type' => 'STRING', 'enum' => ['day', 'dusk', 'night']], 'water' => ['type' => 'NUMBER'],
            'ground' => ['type' => 'STRING', 'enum' => array_keys(ANIM_GROUND)],
            'layers' => ['type' => 'ARRAY', 'items' => ['type' => 'OBJECT', 'properties' => ['name' => ['type' => 'STRING'],
                'color' => ['type' => 'STRING', 'enum' => array_keys(ANIM_LAYER_COLORS)], 'depth' => ['type' => 'NUMBER']], 'required' => ['name', 'color', 'depth']]],
        ], 'required' => ['use', 'sky', 'water', 'ground', 'layers']],
        'shots' => ['type' => 'ARRAY', 'items' => ['type' => 'OBJECT', 'properties' => [
            'i' => ['type' => 'INTEGER'], 'type' => ['type' => 'STRING', 'enum' => ANIM_SCENES],
            'focus' => ['type' => 'STRING', 'enum' => ANIM_FOCUS], 'fx' => ['type' => 'NUMBER'], 'add' => ['type' => 'ARRAY', 'items' => $item],
            'labels' => ['type' => 'ARRAY', 'items' => ['type' => 'OBJECT', 'properties' => ['text' => ['type' => 'STRING'], 'x' => ['type' => 'NUMBER'], 'y' => ['type' => 'NUMBER']], 'required' => ['text']]],
            'hl' => ['type' => 'INTEGER'], 'kind' => ['type' => 'STRING', 'enum' => ANIM_OBJ_KINDS], 'count' => ['type' => 'INTEGER'],
            'value' => ['type' => 'NUMBER'], 'prefix' => ['type' => 'STRING'], 'suffix' => ['type' => 'STRING'],
            'points' => ['type' => 'ARRAY', 'items' => $pt], 'items' => ['type' => 'ARRAY', 'items' => $pt], 'active' => ['type' => 'INTEGER'], 'unit' => ['type' => 'STRING'],
            'left' => $col, 'right' => $col, 'title' => ['type' => 'STRING'], 'caption' => ['type' => 'STRING'],
            'place' => ['type' => 'STRING'], 'region' => ['type' => 'STRING'], 'icon' => ['type' => 'STRING'],
        // Gemini cenderung melewati field opsional (storyboard jadi kosong): field inti dibuat wajib, isinya boleh kosong kalau tidak relevan
        ], 'required' => ['i', 'type', 'title', 'caption', 'focus', 'fx', 'add', 'labels', 'items']]],
    ], 'required' => ['world', 'shots']];
    $stage('Menyusun storyboard animasi…', 20);
    [$r] = gemini_generate([['text' => $prompt]], $schema, $cancelFlag, fn($x) => $stage('Storyboard: ' . $x, 20), 0.6);
    $GLOBALS['ANIM_RAW_STORYBOARD'] = $r;   // disimpan anim_build untuk diagnosa
    return anim_props($r, $sc, $times, $total, $set);
}

/** Rapikan storyboard AI jadi props Remotion yang aman (nilai dibatasi, adegan rusak diganti kartu judul). */
function anim_props(array $r, array $sc, array $times, float $total, array $set): array
{
    $scenes = $sc['scenes'];
    $str = fn($v, $n = 40) => mb_substr(trim(preg_replace('/\s+/u', ' ', (string) $v)), 0, $n);
    $num = fn($v, $a, $b, $d) => is_numeric($v) ? max($a, min($b, (float) $v)) : $d;
    $wr = (array) ($r['world'] ?? []);
    $useWorld = !empty($wr['use']);
    $layers = [];
    foreach (array_slice((array) ($wr['layers'] ?? []), 0, 4) as $l) {
        $layers[] = ['name' => $str($l['name'] ?? '', 24), 'color' => ANIM_LAYER_COLORS[$l['color'] ?? ''] ?? '#8b6a4a', 'depth' => round($num($l['depth'] ?? 1.5, 0.6, 2.8, 1.5), 2)];
    }
    if (!$layers) {
        $layers = [['name' => '', 'color' => '#8b6a4a', 'depth' => 2], ['name' => '', 'color' => '#a0805c', 'depth' => 2]];
    }
    $world = ['sky' => in_array($wr['sky'] ?? '', ['day', 'dusk', 'night'], true) ? $wr['sky'] : 'day', 'water' => round($num($wr['water'] ?? 0, 0, 2.5, 0), 2),
        'ground' => ANIM_GROUND[$wr['ground'] ?? ''] ?? ANIM_GROUND['rumput'], 'layers' => $layers];
    $byI = [];
    foreach ((array) ($r['shots'] ?? []) as $s) {
        $byI[(int) ($s['i'] ?? -1)] ??= $s;
    }
    $shots = [];
    foreach ($scenes as $k => $scene) {
        [$a, $b] = $times[$k];
        $s = $byI[$k] ?? [];
        $type = in_array($s['type'] ?? '', ANIM_SCENES, true) ? $s['type'] : 'title';
        if ($type === 'world' && !$useWorld) {
            $type = 'title';
        }
        $sh = ['s' => round($a, 3), 'e' => round($b, 3), 'scene' => $type];
        $pts = fn($xs, $n) => array_values(array_filter(array_map(fn($p) => array_filter(['label' => $str($p['label'] ?? '', 28), 'note' => $str($p['note'] ?? '', 40),
            'value' => isset($p['value']) && is_numeric($p['value']) ? (float) $p['value'] : null], fn($v) => $v !== null && $v !== ''), array_slice((array) $xs, 0, $n)),
            fn($p) => ($p['label'] ?? '') !== ''));
        switch ($type) {
            case 'world':
                $sh['focus'] = in_array($s['focus'] ?? '', ANIM_FOCUS, true) ? $s['focus'] : 'wide';
                $sh['fx'] = round($num($s['fx'] ?? 0, -1, 1, 0), 2);
                $sh['add'] = [];
                foreach (array_slice((array) ($s['add'] ?? []), 0, 5) as $j => $it) {
                    $kind = (string) ($it['kind'] ?? '');
                    if (!in_array($kind, array_merge(ANIM_WORLD_KINDS, ANIM_OBJ_KINDS), true)) {
                        continue;
                    }
                    $sh['add'][] = array_filter(['kind' => $kind, 'x' => round($num($it['x'] ?? 0, -1, 1, 0), 2), 'w' => round($num($it['w'] ?? 0.25, 0.05, 1, 0.25), 2),
                        'count' => (int) $num($it['count'] ?? 1, 1, 40, 1), 'at' => round(min($b - 0.3, $a + 0.35 + $j * 0.55), 3),
                        'label' => $str($it['label'] ?? '', 26), 'layer' => isset($it['layer']) && is_numeric($it['layer']) ? max(0, min(count($layers) - 1, (int) $it['layer'])) : ''],
                        fn($v) => $v !== '');
                }
                $sh['labels'] = [];
                foreach (array_slice((array) ($s['labels'] ?? []), 0, 2) as $j => $l) {
                    if ($str($l['text'] ?? '') !== '') {
                        $sh['labels'][] = ['text' => $str($l['text'], 26), 'x' => round($num($l['x'] ?? 0.5, 0.15, 0.85, 0.5), 2), 'y' => round($num($l['y'] ?? 0.3 + $j * 0.08, 0.15, 0.6, 0.3), 2)];
                    }
                }
                if (isset($s['hl']) && (int) $s['hl'] >= 0 && (int) $s['hl'] < count($layers)) {
                    $sh['hl'] = (int) $s['hl'];
                }
                // Shot kosong (tanpa objek / label): jangan diam di gambar yang sama. Kamera pindah fokus & label dari naskah
                if (!$sh['add'] && !$sh['labels']) {
                    $prevW = null;
                    foreach (array_reverse($shots) as $ps) {
                        if ($ps['scene'] === 'world') {
                            $prevW = $ps;
                            break;
                        }
                    }
                    if ($prevW && $prevW['focus'] === $sh['focus'] && abs($prevW['fx'] - $sh['fx']) < 0.3) {
                        // Tur kamera: lebar → bawah tanah → permukaan → dekat, bergantian kiri / kanan
                        $tour = ['under', 'surface', 'close', 'under', 'wide'];
                        $nw = count(array_filter($shots, fn($x) => $x['scene'] === 'world'));
                        $sh['focus'] = $tour[$nw % count($tour)] === $prevW['focus'] ? $tour[($nw + 1) % count($tour)] : $tour[$nw % count($tour)];
                        $sh['fx'] = $nw % 2 ? -0.35 : 0.35;
                    }
                    $words = preg_split('/\s+/u', trim(preg_replace('/^(satu|dua|tiga|empat|lima|enam|tujuh|one|two|three|four|five|six|seven)[,.:]\s*/iu', '', $scene['text'])));
                    $lt = $str(($scene['label'] ?? '') ?: (($scene['callout'] ?? '') ?: (($s['title'] ?? '') ?: ((int) ($scene['step'] ?? 0) && isset($sc['steps'][$scene['step'] - 1])
                        ? $sc['steps'][$scene['step'] - 1] : array_reduce(array_slice($words, 0, 4), fn($a, $w) => mb_strlen(trim("$a $w")) <= 24 ? trim("$a $w") : $a, '')))), 26);
                    if ($lt !== '') {
                        $sh['labels'][] = ['text' => $lt, 'x' => 0.5, 'y' => 0.24];
                    }
                    if ($sh['focus'] === 'under' && !isset($sh['hl'])) {
                        $sh['hl'] = min(1, count($layers) - 1);
                    }
                }
                break;
            case 'object':
                $sh += ['kind' => in_array($s['kind'] ?? '', ANIM_OBJ_KINDS, true) ? $s['kind'] : 'building', 'count' => (int) $num($s['count'] ?? 1, 1, 5, 1)];
                break;
            case 'number':
                if (!isset($s['value']) || !is_numeric($s['value'])) {
                    $sh['scene'] = 'title';
                    break;
                }
                $v = (float) $s['value'];
                $sh += ['value' => $v, 'decimals' => floor($v) == $v ? 0 : 1, 'prefix' => $str($s['prefix'] ?? '', 6), 'suffix' => $str($s['suffix'] ?? '', 16)];
                break;
            case 'timeline':
                $sh['points'] = $pts($s['points'] ?? [], 6);
                $sh['active'] = (int) $num($s['active'] ?? count($sh['points']) - 1, 0, 5, 0);
                if (count($sh['points']) < 2) {
                    $sh['scene'] = 'title';
                }
                break;
            case 'bars':
                $sh['items'] = array_values(array_filter($pts($s['items'] ?? [], 5), fn($p) => isset($p['value'])));
                $sh['unit'] = $str($s['unit'] ?? '', 10);
                $sh['active'] = (int) $num($s['active'] ?? -1, -1, 4, -1);
                if (count($sh['items']) < 2) {
                    $sh['scene'] = 'title';
                }
                break;
            case 'list':
                $sh['items'] = $pts($s['items'] ?? [], 7);
                $sh['active'] = (int) $num($s['active'] ?? -1, -1, 6, -1);
                if (!$sh['items']) {
                    $sh['scene'] = 'title';
                }
                break;
            case 'map':
                $sh += ['place' => $str($s['place'] ?? '', 30), 'region' => $str($s['region'] ?? '', 40)];
                break;
            case 'compare':
                $cl = fn($x) => ['title' => $str($x['title'] ?? '', 20), 'lines' => array_values(array_filter(array_map(fn($l) => $str($l, 34), array_slice((array) ($x['lines'] ?? []), 0, 4))))];
                $sh += ['left' => $cl($s['left'] ?? []), 'right' => $cl($s['right'] ?? [])];
                break;
        }
        $sh['title'] = $str($s['title'] ?? '', 48);
        $sh['caption'] = $str($s['caption'] ?? '', 48);
        if ($sh['scene'] === 'title') {
            // Kartu judul: dari AI, atau callout / label naskah, atau potongan kalimat
            if ($sh['title'] === '') {
                $sh['title'] = $str(($scene['callout'] ?? '') ?: (($scene['label'] ?? '') ?: implode(' ', array_slice(preg_split('/\s+/u', $scene['text']), 0, 6))), 48);
            }
            $sh['icon'] = mb_substr(trim((string) ($s['icon'] ?? '')), 0, 2);
        }
        $shots[] = $sh;
    }
    // Penanda langkah: rentang tiap langkah dari nomor langkah di naskah
    $names = array_values((array) ($sc['steps'] ?? []));
    $ranges = [];
    foreach ($scenes as $k => $s) {
        $n = (int) ($s['step'] ?? 0);
        if ($n >= 1 && $n <= count($names)) {
            $ranges[$n - 1] = [min($ranges[$n - 1][0] ?? INF, $times[$k][0]), max($ranges[$n - 1][1] ?? 0, $times[$k][1])];
        }
    }
    $rs = [];
    foreach ($names as $i => $_) {
        $rs[] = isset($ranges[$i]) ? [round($ranges[$i][0], 3), round($ranges[$i][1], 3)] : [-1, -1];
    }
    $acc = in_array($set['anim_accent'] ?? '', ANIM_ACCENTS, true) ? $set['anim_accent'] : ANIM_ACCENTS[0];
    return [
        'fps' => 30, 'width' => 1080, 'height' => 1920, 'duration' => round($total, 3),
        'theme' => ['accent' => $acc, 'accent2' => '#3E7BFA', 'ink' => '#111111', 'panel' => '#1B2340', 'bg1' => '#0E1430', 'bg2' => '#24306A'],
        'world' => $world, 'shots' => $shots, 'steps' => ['names' => count($names) >= 2 ? $names : [], 'ranges' => count($names) >= 2 ? $rs : []],
        'brand' => mb_substr(trim((string) ($set['anim_brand'] ?? '')), 0, 14),
        'note' => $set['lang'] === 'en' ? 'Animated illustration, simplified scale' : 'Ilustrasi animasi, skala disederhanakan',
    ];
}

/**
 * Titik masuk Remotion (folder bundle). Aplikasi desktop: anim/bundle bawaan (kode sumber tidak ikut, folder hanya-baca).
 * XAMPP / pengembangan: storage/anim_bundle, dibuat ulang otomatis setiap kode di anim/src berubah.
 */
function anim_entry(): string
{
    if (!is_file(ANIM_DIR . '/src/index.ts')) {
        return ANIM_DIR . '/bundle';
    }
    $all = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(ANIM_DIR . '/src', FilesystemIterator::SKIP_DOTS)) as $f) {
        $all[] = $f->getPathname() . ':' . $f->getSize() . ':' . $f->getMTime();
    }
    sort($all);
    $sig = md5(implode("\n", $all) . @filemtime(ANIM_DIR . '/package-lock.json'));
    $dir = STORAGE_DIR . "/anim_bundle/$sig";
    if (is_file("$dir/index.html")) {
        return $dir;
    }
    @mkdir(STORAGE_DIR . '/anim_bundle', 0777, true);
    @chmod(STORAGE_DIR . '/anim_bundle', 0777);
    $lock = fopen(STORAGE_DIR . '/anim_bundle/lock', 'c');
    @chmod(STORAGE_DIR . '/anim_bundle/lock', 0666);
    flock($lock, LOCK_EX);
    try {
        clearstatcache();
        if (!is_file("$dir/index.html")) {
            $new = "$dir.new";
            rrmdir($new);
            sh_exec(anim_node_cmd() . ' bundle src/index.ts --out-dir ' . sh_arg($new) . ' --log=error 2>&1', $tail, $code);
            if ($code !== 0 || !is_file("$new/index.html")) {
                throw new RuntimeException('Mesin animasi gagal disiapkan: ' . mb_substr(implode(' ', array_slice((array) $tail, -4)), 0, 300));
            }
            foreach (glob(STORAGE_DIR . '/anim_bundle/*', GLOB_ONLYDIR) ?: [] as $old) {
                if ($old !== $new && filemtime($old) < time() - 7200) {   // versi lama bisa masih dipakai render yang berjalan
                    rrmdir($old);
                }
            }
            rename($new, $dir);
        }
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
    return $dir;
}

/** Jumlah tab Chrome saat render: separuh inti CPU */
function anim_conc(): int
{
    $cpu = (int) (IS_WIN ? getenv('NUMBER_OF_PROCESSORS') : trim((string) sh_out(IS_MAC ? '/usr/sbin/sysctl -n hw.ncpu' : 'nproc')));
    return max(1, min(8, intdiv($cpu ?: 4, 2)));
}

/** Awalan perintah Remotion CLI (dijalankan dari folder anim) */
function anim_node_cmd(): string
{
    // Mac Apple Silicon: PHP XAMPP berjalan sebagai Intel (Rosetta), jadi Node dipaksa ARM supaya cocok dengan esbuild / Chrome terpasang
    $arch = IS_MAC && trim((string) sh_out('/usr/sbin/sysctl -n hw.optional.arm64 2>/dev/null')) === '1' ? '/usr/bin/arch -arm64 ' : '';
    // Folder sementara milik aplikasi: proses Apache bisa mewarisi TMPDIR user lain (tidak bisa ditulis) → Chrome gagal dibuka
    $tmp = TMP_DIR . '/remotion';
    @mkdir($tmp, 0777, true);
    @chmod($tmp, 0777);
    $env = 'TMPDIR=' . sh_arg($tmp . '/') . ' TMP=' . sh_arg($tmp) . ' TEMP=' . sh_arg($tmp) . ' ';   // Mac/Linux: TMPDIR · Windows (Node): TMP / TEMP
    return 'cd ' . sh_arg(ANIM_DIR) . ' && ' . $env . $arch . sh_arg(anim_node()) . ' ' . sh_arg(ANIM_DIR . '/node_modules/@remotion/cli/remotion-cli.js');
}

function anim_cli(string $verb): string
{
    $entry = anim_entry();
    return anim_node_cmd() . " $verb " . sh_arg($entry);
}

/** Render props → MP4 tanpa suara lewat Remotion. $onPct(0–100). */
function anim_render(array $props, string $out, string $tmpDir, string $cancelFlag, callable $onPct): void
{
    $ready = anim_ready();
    if (!$ready['ok']) {
        throw new RuntimeException($ready['error']);
    }
    $pj = "$tmpDir/anim_props.json";
    file_put_contents($pj, json_encode($props, JSON_UNESCAPED_UNICODE));
    $flat = ($props['style'] ?? '') === '2d';
    $cmd = anim_cli('render') . ($flat ? ' Flat ' : ' Anim ') . sh_arg($out) . ' --props=' . sh_arg($pj) . ' --concurrency=' . anim_conc()
        . ($flat ? anim2d_gl($props) : ' --gl=angle') . ' --codec=h264 --crf=' . ($flat ? 18 : 20) . ' --muted --log=info';
    // run() di Mac/Linux menjalankan "exec <cmd>": "exec cd …" gagal tanpa pesan, jadi perintah dibungkus shell sendiri
    if (!IS_WIN) {
        $cmd = '/bin/sh -c ' . sh_arg($cmd);
    }
    $tail = [];
    [$code] = run($cmd, function ($line) use ($onPct, &$tail) {
        $tail[] = $line;
        $tail = array_slice($tail, -40);
        if (preg_match('/Rendered (\d+)\/(\d+)/', $line, $m) && (int) $m[2] > 0) {
            $onPct(100 * (int) $m[1] / (int) $m[2]);
        }
    }, $cancelFlag, 7200);
    if ($code !== 0 || !is_file($out) || filesize($out) < 1000) {
        $lines = array_values(array_filter(array_map('trim', $tail), fn($l) => $l !== ''));
        $err = current(array_filter($lines, fn($l) => preg_match('/\b\w*Error\b|EACCES|ENOENT|failed/i', $l))) ?: implode(' ', array_slice($lines, -3));
        throw new RuntimeException('Render animasi gagal: ' . mb_substr($err, 0, 300));
    }
}

/**
 * Build Clip animasi (dipanggil run_narasi_build setelah naskah & voice over jadi): storyboard → render → gabung suara → room.
 * $st = compact('set', 'sc', 'scenes', 'research', 'voice', 'script', 'total', 'times', 'words', 'vo'); fase render: + 'props' (hasil cek storyboard).
 */
function anim_build(string $id, array $job, string $tmpDir, string $cancelFlag, array $st): void
{
    extract($st);
    $cid = $job['campaign_id'];
    $c = read_campaign($cid);
    $stage = fn(string $s, int $p) => update_job($id, ['status' => 'converting', 'stage' => $s, 'progress' => $p]);
    if (($job['phase'] ?? '') === 'render') {
        $props = $st['props'];   // storyboard yang sudah dicek user
    } elseif ($set['anim_style'] !== '3d') {
        $props = anim2d_storyboard($c, $sc, $times, $words, $total, $set, $stage, $cancelFlag, $research);
        $stage('Mencocokkan gerak mulut dengan suara…', 21);
        $props['lip'] = anim2d_lip($vo, $tmpDir);
        $props['words'] = array_map(fn($w) => [round($w[0], 2), round($w[1], 2), (string) $w[2]], $words);
        $stage('Membuat pratinjau adegan…', 22);
        anim2d_stills($props, $cid, $id);
        if (file_exists($cancelFlag)) {
            throw new Cancelled();
        }
        $stage('AI memeriksa gambar tiap adegan…', 23);
        if ($fixed = anim2d_qc($props, $sc['scenes'], $words, $set, $research, $cid, $id, $cancelFlag)) {
            $stage('Memperbaiki ' . count($fixed) . ' adegan…', 24);
            anim2d_stills($props, $cid, $id);
        }
        if (!$set['review']) {
            array_map('unlink', glob(campaign_pub_dir($cid) . "/sb_{$id}_*.jpg") ?: []);
        }
        if ($set['review']) {
            anim2d_review_save($id, $cid, $st + ['props' => $props]);
            return;
        }
    } else {
        $props = anim_storyboard($c, $sc, $times, $total, $set, $stage, $cancelFlag, $research);
    }
    file_put_contents("$tmpDir/storyboard.json", json_encode($props, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    file_put_contents("$tmpDir/storyboard_raw.json", json_encode($GLOBALS['ANIM_RAW_STORYBOARD'] ?? null, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    if (file_exists($cancelFlag)) {
        throw new Cancelled();
    }
    $stage('Merender animasi…', 25);
    $vid = "$tmpDir/anim.mp4";
    anim_render($props, $vid, $tmpDir, $cancelFlag, fn($pct) => $stage('Merender animasi… ' . (int) $pct . '%', 25 + (int) ($pct * 0.68)));

    // Gabung dengan voice over → video sumber room
    $stage('Menggabungkan suara…', 94);
    $aid = bin2hex(random_bytes(8));
    if (!is_dir(SOURCES_DIR)) {
        @mkdir(SOURCES_DIR, 0777, true);
        @chmod(SOURCES_DIR, 0777);
    }
    $src = source_file($aid);
    [$code, $tail] = run(sh_arg(FFMPEG) . ' -hide_banner -nostdin -y -loglevel error -i ' . sh_arg($vid) . ' -i ' . sh_arg($vo)
        . " -map 0:v -map 1:a -c:v copy -af apad -t $total -c:a aac -b:a 256k -ar 48000 -movflags +faststart " . sh_arg($src), fn() => null, $cancelFlag, 900);
    if ($code !== 0 || !is_file($src)) {
        throw new RuntimeException('Gagal menggabungkan suara: ' . error_from($tail));
    }
    @chmod($src, 0666);
    $info = cprobe($src);
    $dur = (float) $info['duration'];

    // Item editor: SFX "pop" saat objek / angka muncul (bisa dihapus), musik latar
    $sfx = [];
    if ($set['sfx'] && ($props['style'] ?? '') === '2d') {
        $sfx = anim2d_sfx($props);
    } elseif ($set['sfx']) {
        foreach ($props['shots'] as $k => $sh) {
            if ($k > 0 && $sh['scene'] !== 'world') {
                $sfx[] = ['file' => 'pop.wav', 'at' => round($sh['s'], 3), 'vol' => 35];
            }
        }
        $sfx = array_slice($sfx, 0, 30);
    }
    $music = null;
    if ($set['music'] !== '') {
        $lib = current(array_filter(read_music_library(), fn($m) => $m['file'] === $set['music']));
        if ($lib) {
            $music = ['file' => $lib['file'], 'name' => $lib['name'], 'dur' => (float) $lib['dur'], 'vol' => $set['music_vol']];
        }
    }

    // Daftarkan sebagai room (sama seperti Clip narasi)
    $title = mb_substr(trim((string) $sc['title']) ?: $c['title'], 0, 100);
    $thumbRel = "previews/campaign/$cid/room_$aid.jpg";
    campaign_pub_dir($cid);
    cthumb($src, min(2.0, $dur / 3), DATA_DIR . '/' . $thumbRel, 640);
    $sid = bin2hex(random_bytes(8));
    write_job(['id' => $sid, 'kind' => 'source', 'analysis_id' => $aid, 'url' => '', 'title' => $title, 'thumbnail' => $thumbRel,
        'status' => 'done', 'stage' => 'Selesai', 'progress' => 100, 'created_at' => time(), 'updated_at' => time(), 'size' => filesize($src),
        'width' => $info['width'], 'height' => $info['height'], 'fps' => $info['fps'], 'duration' => $dur, 'vcodec' => 'h264']);
    $headline = mb_substr(trim((string) $sc['headline']) ?: $c['title'], 0, 80);
    $credits = nar_credits([]);
    $srcSites = array_values(array_unique(array_filter(array_map(fn($s) => parse_url((string) ($s['url'] ?? ''), PHP_URL_HOST) ?: '', $research['sources'] ?? []))));
    $caption = (string) $sc['caption'] . ($srcSites ? "\n\nSumber: " . implode(', ', array_slice(array_map(fn($h) => preg_replace('/^www\./', '', $h), $srcSites), 0, 4)) : '');
    $clips = [['start' => 0, 'end' => round($dur, 3), 'title' => $title, 'hook' => $headline, 'quote' => '', 'quote_translation' => '',
        'transcript' => $script, 'category' => 'Clip animasi', 'concept' => 'narasi', 'why' => 'Animasi: ' . $c['title'],
        'on_screen_text' => $headline, 'caption' => $caption, 'hashtags' => array_values(array_slice((array) $sc['hashtags'], 0, 10)),
        'scores' => [], 'overall' => 0, 'replay' => 0]];
    $an = [
        'id' => $aid,
        'video' => ['id' => $aid, 'url' => '', 'title' => $title, 'uploader' => 'Clip animasi · ' . mb_substr($c['topic'], 0, 60), 'duration' => round($dur, 3), 'thumbnail' => $thumbRel],
        'source' => 'film', 'style' => 'film', 'source_label' => 'Clip animasi', 'language' => $set['lang'],
        'summary' => 'Clip animasi', 'campaign_id' => $cid, 'clips' => $clips,
        'film' => ['ratio' => 'full', 'bg' => 'blur', 'texts' => [], 'cut_sfx' => $sfx, 'bgm' => $music, 'sub_style' => nar_step_sub_style() + ['pos' => 0.74]],
        'created_at' => time(),
    ];
    @mkdir(STORAGE_DIR . '/analyses', 0777, true);
    file_put_contents(STORAGE_DIR . "/analyses/$aid.json", json_encode($an, JSON_UNESCAPED_UNICODE));
    @chmod(STORAGE_DIR . "/analyses/$aid.json", 0666);
    write_job(['id' => $aid, 'kind' => 'analyze', 'url' => '', 'style' => 'film', 'title' => $title, 'thumbnail' => $thumbRel,
        'status' => 'done', 'stage' => 'Selesai', 'progress' => 100, 'created_at' => time(), 'updated_at' => time(), 'source_job' => $sid,
        'clip_count' => 1, 'out_lang_used' => $set['lang'], 'campaign_id' => $cid, 'account_id' => '', 'source_label' => 'Clip animasi']);
    // Storyboard disimpan untuk render ulang / perbaikan nanti
    @copy("$tmpDir/storyboard.json", STORAGE_DIR . "/analyses/{$aid}_storyboard.json");
    @copy("$tmpDir/storyboard_raw.json", STORAGE_DIR . "/analyses/{$aid}_storyboard_raw.json");
    $variant = ['job' => $id, 'headline' => $headline, 'title' => $title, 'voice' => $voice, 'struct' => (string) ($sc['struct'] ?? 'base'), 'struct_label' => (string) ($sc['struct_label'] ?? ''), 'dur' => round($dur, 1), 'at' => time(),
        'safe' => false, 'credits' => $credits, 'anim' => true, 'scenes' => [],
        'research' => ['subject' => $research['subject'], 'facts' => $research['facts'], 'sources' => $research['sources']],
        'script' => array_map(fn($x) => ['text' => $x['text'], 'facts' => $x['facts'] ?? [], 'fixed' => !empty($x['fixed'])], $scenes)];
    update_campaign($cid, function ($c) use ($variant) {
        $c['variants'][] = $variant;
        return $c;
    });
    update_job($id, ['status' => 'done', 'stage' => 'Selesai', 'progress' => 100, 'analysis_id' => $aid, 'duration' => $dur, 'clips' => 1]);
}
