<?php
// Clip animasi gaya 2D: Gemini memilih adegan dari koleksi (anim/src/flat/scenes.tsx) dan mengisi datanya, bukan menulis kode.
// Alur: naskah + voice over → anim2d_storyboard → pratinjau (FlatStills) → user mengecek / mengubah → render (Flat) → room.

/** Koleksi adegan: nama => [label di UI, penjelasan untuk AI, isian yang dipakai adegan itu]. Harus sama dengan SCENES di scenes.tsx. */
const ANIM2D_SCENES = [
    'tokoh' => ['Tokoh + benda', 'satu tokoh beraksi di suatu tempat, icon = benda yang dibicarakan. who[0], title = siapa / apa, caption opsional', ['title', 'caption', 'icon', 'who1', 'latar']],
    'dialog' => ['Dua tokoh bicara', 'dua tokoh saling bicara / berdebat, who[0] & who[1] masing-masing dengan ucap (balon kata maks. 7 kata)', ['title', 'who2', 'ucap', 'latar']],
    'massa' => ['Kerumunan', 'kerumunan orang (warga, pendukung, pembeli). who[0].mood = suasana mereka, icon opsional', ['title', 'icon', 'who1', 'latar']],
    'lokasi' => ['Lokasi di peta', 'peta dengan pin. title = nama tempat, caption = tanggal / tahun kalau disebut (mis. "Februari 2026")', ['title', 'caption']],
    'jam' => ['Jam', 'jam dinding. title = jam format 23.00, caption = keterangan, icon opsional', ['title', 'caption', 'icon']],
    'waktu' => ['Garis waktu', 'kronologi 2-4 kejadian: items label = waktu, note = kejadian, icon. pick = kejadian yang sedang dibahas', ['title', 'items', 'pick']],
    'berkas' => ['Berkas kasus', 'map berkas perkara: title = nama berkas, items (1-2) = foto barang bukti / kejadian dengan icon, caption = tulisan cap merah (maks. 3 kata)', ['title', 'caption', 'items']],
    'pasal' => ['Pasal / aturan', 'buku hukum + palu. title = pasal persis (mis. "Pasal 265"), items[0].label = nama undang-undang singkat, icon = hal yang diatur, caption', ['title', 'caption', 'icon', 'items']],
    'denda' => ['Denda', 'denda / kerugian berupa uang: value, prefix, title (mis. "Denda maksimal")', ['title', 'caption', 'value']],
    'penjara' => ['Penjara', 'tokoh di balik jeruji. title, value + suffix kalau ada lama hukuman (mis. 5 + tahun)', ['title', 'caption', 'value', 'who1']],
    'boleh' => ['Boleh / dilarang', 'tanda dilarang (pick 0) atau boleh (pick 1) di atas icon. title = perbuatannya', ['title', 'caption', 'icon', 'pick']],
    'timbang' => ['Timbangan', 'menimbang dua hal: items tepat 2 dengan icon, pick = yang lebih berat (0/1), -1 = seimbang', ['title', 'items', 'pick']],
    'daftar' => ['Daftar', 'daftar 2-4 hal dengan icon dan note. Untuk kalimat "ada 3 ..."', ['title', 'items', 'pick']],
    'angka' => ['Angka besar', 'satu angka penting: value, prefix, suffix, title = angka apa, icon', ['title', 'caption', 'icon', 'value']],
    'grafik' => ['Grafik batang', 'membandingkan 2-5 angka: items label + value, prefix / suffix, pick = batang yang disorot', ['title', 'items', 'values', 'value', 'pick']],
    'banding' => ['Perbandingan', 'dua hal berlawanan: items tepat 2 dengan icon + note, pick = yang menang atau -1', ['title', 'items', 'pick']],
    'proses' => ['Tahapan', '2-4 langkah / tahap berurutan dengan icon', ['title', 'items']],
    'objek' => ['Objek utama', 'satu benda besar (icon) dengan 0-4 benda / keterangan di sekitarnya (items)', ['title', 'caption', 'icon', 'items']],
    'judul' => ['Judul besar', 'teks besar menghentak, title maks. 6 kata, icon. Untuk hook, kejutan, kesimpulan', ['title', 'caption', 'icon']],
    'tanya' => ['Pertanyaan', 'tokoh bertanya ke penonton. title = pertanyaannya (maks. 9 kata)', ['title', 'who1']],
    'chat' => ['Chat di ponsel', 'percakapan pesan: items 2-3 (label = isi pesan maks. 7 kata), title = nama grup / orang', ['title', 'items']],
    'berita' => ['Koran / viral', 'halaman koran: title = judul berita, icon = fotonya. Untuk kejadian yang ramai diberitakan', ['title', 'caption', 'icon']],
    'uang' => ['Uang berpindah', 'uang / barang berpindah dari who[0] ke who[1]: value, prefix, icon (uang, tas, dokumen)', ['title', 'icon', 'value', 'who2', 'latar']],
    'akibat' => ['Sebab → akibat', 'items tepat 2: [0] sebab, [1] akibat, dengan icon', ['title', 'items']],
    'wajah' => ['Close-up wajah', 'wajah who[0] memenuhi layar: reaksi kaget, marah, sedih, atau lega. title = perasaannya', ['title', 'caption', 'who1', 'latar']],
    'telepon' => ['Menelepon', 'layar terbagi dua, who[0] menelepon who[1] dari tempat berbeda, masing-masing dengan ucap. Untuk penipuan, kabar, janji', ['title', 'who2', 'ucap', 'latar']],
    'kendara' => ['Naik mobil', 'who[0] menyetir (who[1] penumpang, opsional), jalan bergerak. Untuk perjalanan, mudik, kabur. latar malam kalau malam', ['title', 'caption', 'icon', 'who2', 'latar']],
    'jalan' => ['Berjalan / dikejar', 'who[0] berjalan di trotoar, kamera mengikuti. mood kaget / marah = berlari, who[1] (opsional) mengejar atau menemani', ['title', 'caption', 'icon', 'who2', 'latar']],
    'meja' => ['Bekerja di meja', 'who[0] di depan laptop, items 0-3 (icon) = hal yang dikerjakan atau dipikirkan', ['title', 'icon', 'items', 'who1', 'latar']],
    'kios' => ['Jual beli', 'who[0] pembeli dan who[1] penjual di kios. items 0-3 = barang dagangan dengan icon, value + prefix = harga kalau disebut', ['title', 'icon', 'value', 'items', 'who2', 'latar']],
    'konferensi' => ['Podium', 'who[0] pejabat / juru bicara di podium dengan mikrofon dan wartawan, ucap = pernyataannya, icon = lembaganya', ['title', 'caption', 'icon', 'who1', 'ucap']],
    'papan' => ['Papan tulis', 'who[0] menjelaskan 2-3 poin di papan: items label + note + icon', ['title', 'items', 'who1', 'latar']],
    'tangkap' => ['Ditangkap', 'who[0] petugas membawa who[1] yang diborgol, lampu sirene. HANYA kalau kalimatnya memang tentang penangkapan', ['title', 'caption', 'who2', 'latar']],
];
/** Ikon di anim/src/flat/icons.tsx */
const ANIM2D_ICONS = ['drum', 'speaker', 'rumah', 'gedung', 'uang', 'koin', 'emas', 'palu', 'timbangan', 'gembok', 'borgol', 'perisai', 'dokumen', 'ponsel', 'chat', 'mobil', 'motor', 'jalan',
    'palang', 'jam', 'kalender', 'peringatan', 'tanya', 'hati', 'rumah_sakit', 'bank', 'toko', 'pabrik', 'makanan', 'buku', 'mik', 'kamera', 'dunia', 'pohon', 'air', 'api', 'lampu',
    'naik', 'turun', 'jabat', 'kepalan', 'orang', 'keluarga', 'tidur', 'kunci', 'target', 'piala', 'virus', 'obat', 'pesawat', 'kapal', 'tas', 'laptop', 'matahari', 'bulan',
    'suara_pemilu', 'silang', 'centang', 'minyak', 'sekolah'];
const ANIM2D_MOODS = ['biasa', 'senang', 'marah', 'kaget', 'sedih', 'lelah'];
const ANIM2D_LATAR = ['', 'malam', 'kota', 'jalan', 'kantor', 'sidang', 'rumah', 'pasar', 'kelas', 'rs', 'sawah', 'gang', 'kafe', 'gudang'];
/** Aksi tokoh (koleksi A di anim/src/flat/act.tsx) & gerak kamera (camOf di cam.tsx). Kosong = otomatis sesuai suasana */
const ANIM2D_AKSI = ['', 'jelaskan', 'pegang', 'tunjuk', 'telepon', 'angkat_telepon', 'tutup_telepon', 'cek_hp', 'ketik', 'baca', 'duduk', 'hitung', 'pikir', 'tolak', 'geleng', 'angguk', 'bahu', 'mohon', 'tutup_muka', 'takut', 'sorak', 'lambai', 'hormat', 'lipat', 'pinggang', 'borgol'];
const ANIM2D_KAMERA = ['', 'masuk', 'mundur', 'geser', 'naik', 'miring', 'goyang', 'kejut'];
const ANIM2D_RAMBUT = ['short', 'messy', 'bun', 'hijab', 'peci', 'cap', 'botak', 'panjang', 'bob', 'keriting', 'kuncir', 'jambul'];
const ANIM2D_BAJU = ['kuning', 'biru', 'merah', 'hijau', 'ungu', 'putih', 'tosca', 'pink', 'hitam', 'abu', 'oranye', 'cokelat', 'krem', 'marun'];
const ANIM2D_KOSTUM = ['santai', 'polisi', 'hakim', 'jas', 'dokter', 'kemeja', 'batik', 'hoodie', 'kurir', 'pelajar', 'proyek', 'pedagang'];
const ANIM2D_KULIT = ['sedang', 'terang', 'sawo', 'gelap', 'pekat'];
const ANIM2D_BADAN = ['sedang', 'kurus', 'gemuk', 'kekar'];
const ANIM2D_USIA = ['dewasa', 'anak', 'lansia'];
const ANIM2D_AKSESORI = ['tidak', 'kacamata', 'kacamata_hitam', 'kumis', 'jenggot', 'masker'];
/** Jumlah items [minimal, maksimal] adegan yang memakainya */
const ANIM2D_ITEMS = ['waktu' => [2, 4], 'berkas' => [0, 2], 'pasal' => [0, 1], 'timbang' => [2, 2], 'daftar' => [2, 4], 'grafik' => [2, 5], 'banding' => [2, 2], 'proses' => [2, 4], 'objek' => [0, 4], 'chat' => [2, 3], 'akibat' => [2, 2], 'meja' => [0, 3], 'kios' => [0, 3], 'papan' => [2, 3]];

function anim2d_shot_schema(): array
{
    $s = ['type' => 'STRING'];
    $icon = ['type' => 'STRING', 'enum' => [...ANIM2D_ICONS, 'kosong']];
    return ['type' => 'OBJECT', 'properties' => [
        'i' => ['type' => 'INTEGER'], 'scene' => ['type' => 'STRING', 'enum' => array_keys(ANIM2D_SCENES)], 'title' => $s, 'caption' => $s, 'icon' => $icon,
        'items' => ['type' => 'ARRAY', 'items' => ['type' => 'OBJECT', 'properties' => ['label' => $s, 'note' => $s, 'icon' => $icon, 'value' => ['type' => 'NUMBER']], 'required' => ['label', 'note', 'icon']]],
        'who' => ['type' => 'ARRAY', 'items' => ['type' => 'OBJECT', 'properties' => ['i' => ['type' => 'INTEGER'], 'mood' => ['type' => 'STRING', 'enum' => ANIM2D_MOODS], 'ucap' => $s, 'aksi' => ['type' => 'STRING', 'enum' => [...array_slice(ANIM2D_AKSI, 1), 'otomatis']], 'pegang' => $icon], 'required' => ['i', 'mood', 'ucap', 'aksi', 'pegang']]],
        'value' => ['type' => 'NUMBER'], 'prefix' => $s, 'suffix' => $s, 'pick' => ['type' => 'INTEGER'],
        'latar' => ['type' => 'STRING', 'enum' => [...array_slice(ANIM2D_LATAR, 1), 'polos']], 'kamera' => ['type' => 'STRING', 'enum' => [...array_slice(ANIM2D_KAMERA, 1), 'otomatis']],
        'mulai' => $s, 'kata' => ['type' => 'ARRAY', 'items' => $s],
    ], 'required' => ['i', 'scene', 'title', 'caption', 'icon', 'items', 'who', 'value', 'prefix', 'suffix', 'pick', 'latar', 'kamera', 'mulai', 'kata']];
}

/** Penjelasan isian yang dipakai bersama oleh storyboard penuh & revisi satu adegan */
function anim2d_rules(array $set): string
{
    $sc = '';
    foreach (ANIM2D_SCENES as $k => [, $desc]) {
        $sc .= "- $k: $desc\n";
    }
    return "Jenis adegan (scene):\n$sc"
        . "Isian:\n- title & label maks. 4 kata, caption maks. 5 kata, note maks. 4 kata (24 huruf), Bahasa " . ($set['lang'] === 'en' ? 'Inggris' : 'Indonesia') . ". caption = info TAMBAHAN, jangan mengulang title. Kosongkan kalau tidak perlu.\n"
        . "- icon: pilih yang benar-benar menggambarkan bendanya; \"kosong\" kalau tidak ada yang cocok.\n"
        . "- who: i = nomor tokoh dari daftar cast, mood sesuai perasaannya di kalimat itu. aksi = yang benar-benar DILAKUKAN tokoh di kalimat itu: jelaskan (tangan terbuka), pegang (memegang benda), tunjuk, telepon (sedang bicara di telepon), angkat_telepon (melihat HP lalu mengangkatnya), tutup_telepon (mengakhiri panggilan), cek_hp (membuka / mengetik di HP), ketik (laptop, hanya scene meja), baca (membaca dokumen), duduk (di sofa, hanya scene tokoh), hitung (jari menghitung), pikir, tolak (tangan menahan sambil menggeleng), geleng, angguk (setuju), bahu (angkat bahu, tidak tahu), mohon (tangan memohon), tutup_muka (menyesal / putus asa), takut, sorak (menang), lambai (menyapa), hormat, lipat (bersedekap), pinggang (berkacak pinggang), borgol, atau otomatis kalau cukup mengikuti mood. pegang = icon benda di tangannya kalau aksinya pegang, selain itu kosong. Jangan mengulang aksi yang sama di dua adegan berurutan.\n"
        . "- kamera: masuk (mendekat, tegang), mundur (menjauh, sedih / kesimpulan), geser, naik, miring (gelisah), goyang (marah, kacau), kejut (tersentak kaget), atau otomatis.\n"
        . "- value: angka penuh (10 juta = 10000000), prefix mata uang (Rp / US$), suffix satuan (tahun, bulan, hari, %, orang; WAJIB kalau bukan uang). 0 kalau adegan tidak memakai angka. HANYA angka yang ada di kalimat / fakta. Jangan mengarang angka, nama, pasal, atau tahun.\n"
        . "- pick: indeks yang disorot mulai 0, atau -1.\n"
        . "- latar (untuk adegan bertokoh): malam, kota, jalan, kantor, sidang, rumah, pasar, kelas, rs (rumah sakit), sawah (desa), gang (kampung), kafe, gudang, polos. Pilih tempat kejadiannya dan ganti-ganti, jangan memakai latar yang sama terus.\n"
        . "- kata: 1-4 kata TUNGGAL yang disalin persis dari kalimatnya, berurutan; elemen ke-1, ke-2, dst. (benda utama / item / balon kata) muncul tepat saat kata itu diucapkan. Isi sebanyak elemen di adegan itu.\n";
}

/** Storyboard dari naskah → props Remotion "Flat" (lihat FlatProps di anim/src/flat/Flat.tsx). */
function anim2d_storyboard(array $c, array $sc, array $times, array $words, float $total, array $set, callable $stage, string $cancelFlag, array $research = []): array
{
    require_once __DIR__ . '/gemini.php';
    $list = [];
    foreach ($sc['scenes'] as $k => $s) {
        $len = $times[$k][1] - $times[$k][0];
        $list[] = "S$k (" . round($len, 1) . ' dtk' . ($len >= 5 ? ', boleh 2 shot' : '') . '): "' . $s['text'] . '"';
    }
    $prompt = "Kamu sutradara motion graphic 2D vertikal untuk TikTok: gambar bercerita, ganti visual tiap 2-5 detik, penonton paham walau tanpa suara.\n"
        . "Topik: \"{$c['topic']}\"\nJudul: \"{$c['title']}\"\n" . ($research ? "\n" . nar_facts_text($research) . "\n" : '')
        . "\nNaskah voice over (berurutan):\n" . implode("\n", $list) . "\n\n"
        . "1. cast: 2-4 tokoh yang dipakai konsisten di seluruh video (nama = perannya, mis. \"Pemain drum\"). Tampilan harus saling berbeda jelas: rambut, baju, badan, dan usia. rambut perempuan = bun, hijab, panjang, bob, kuncir; sisanya laki-laki. kostum sesuai perannya (kurir, pedagang, pelajar, proyek = pekerja bangunan, batik, kemeja, hoodie, jas). " . anim2d_casting() . " Jangan meniru wajah orang nyata.\n"
        . "2. shots: TEPAT satu shot per S (i = nomor S), urut. S bertanda \"boleh 2 shot\" boleh dipecah jadi dua shot dengan i sama: shot kedua diisi mulai = kata pertama bagian keduanya (disalin persis). Selain itu mulai dikosongkan.\n\n"
        . anim2d_rules($set)
        . "Aturan sutradara:\n- Pilih adegan dari MAKNA kalimat: kejadian → tokoh / dialog / massa / jalan / kendara / telepon, emosi → wajah, transaksi → kios / uang, uang → denda / angka, hukum → pasal / berkas / penjara / tangkap, pernyataan resmi → konferensi, penjelasan → papan / meja, urutan → proses / waktu.\n"
        . "- Shot pertama harus paling menarik dan berisi tokoh yang sedang mengalami kejadiannya (wajah, dialog, telepon, jalan, atau massa), bukan judul. Jangan memakai scene yang sama dua kali berturut-turut, dan tiap scene maksimal 1 kali kalau videonya kurang dari 12 shot, selain itu 2 kali.\n"
        . "- Sekitar setengah shot menampilkan tokoh, dengan tempat dan aksi yang berbeda-beda. Pakai paling sedikit 3 shot dari kelompok ini, pilih yang paling cocok dengan kalimatnya: wajah, jalan, kendara, telepon, meja, kios, konferensi, papan, tangkap. judul maksimal 2 kali. Shot terakhir: tanya kalau kalimatnya mengajak penonton, selain itu bebas.";
    $schema = ['type' => 'OBJECT', 'properties' => [
        'cast' => ['type' => 'ARRAY', 'items' => ['type' => 'OBJECT', 'properties' => ['nama' => ['type' => 'STRING'], 'rambut' => ['type' => 'STRING', 'enum' => ANIM2D_RAMBUT], 'baju' => ['type' => 'STRING', 'enum' => ANIM2D_BAJU],
            'kulit' => ['type' => 'STRING', 'enum' => ANIM2D_KULIT], 'kostum' => ['type' => 'STRING', 'enum' => ANIM2D_KOSTUM], 'badan' => ['type' => 'STRING', 'enum' => ANIM2D_BADAN], 'usia' => ['type' => 'STRING', 'enum' => ANIM2D_USIA], 'aksesori' => ['type' => 'STRING', 'enum' => ANIM2D_AKSESORI]], 'required' => ['nama', 'rambut', 'baju', 'kulit', 'kostum', 'badan', 'usia', 'aksesori']]],
        'shots' => ['type' => 'ARRAY', 'items' => anim2d_shot_schema()]], 'required' => ['cast', 'shots']];
    $stage('Menyusun storyboard…', 20);
    [$r] = gemini_generate([['text' => $prompt]], $schema, $cancelFlag, fn($x) => $stage('Storyboard: ' . $x, 20), 0.6);
    $GLOBALS['ANIM_RAW_STORYBOARD'] = $r;
    return anim2d_props($r, $sc, $times, $words, $total, $set);
}

/** Arahan casting acak per video, supaya tokoh tidak "itu-itu lagi" dari satu video ke video berikutnya */
function anim2d_casting(): string
{
    $pick = fn($l) => $l[array_rand($l)];
    return 'Untuk video ini utamakan (kalau cocok dengan perannya): rambut ' . $pick(['jambul', 'keriting', 'messy', 'short', 'peci']) . ' dan ' . $pick(['panjang', 'bob', 'kuncir', 'hijab', 'bun'])
        . ', baju ' . $pick(['marun', 'oranye', 'krem', 'tosca', 'cokelat']) . ' dan ' . $pick(['hitam', 'hijau', 'ungu', 'abu', 'biru', 'pink']) . ', satu tokoh berbadan ' . $pick(['gemuk', 'kurus', 'kekar'])
        . ', satu tokoh ' . $pick(['lansia', 'berkacamata', 'berkumis', 'berjenggot']) . '.';
}

/** Tokoh yang tampilannya terlalu mirip dibedakan (AI kadang memberi dua tokoh rambut & baju yang sama) */
function anim2d_distinct(array $cast): array
{
    $man = ['short', 'jambul', 'keriting', 'messy'];
    $woman = ['panjang', 'bob', 'kuncir', 'bun'];
    $color = ['biru', 'oranye', 'marun', 'tosca', 'krem', 'ungu', 'hijau', 'abu', 'kuning'];
    foreach ($cast as $i => $p) {
        $prev = array_slice($cast, 0, $i);
        foreach (['rambut' => in_array($p['rambut'], $woman, true) ? $woman : (in_array($p['rambut'], $man, true) ? $man : []), 'baju' => $color] as $f => $opt) {
            $used = array_column($prev, $f);
            if ($opt && in_array($p[$f], $used, true)) {
                $cast[$i][$f] = array_values(array_diff($opt, $used))[0] ?? $p[$f];
            }
        }
    }
    return $cast;
}

function anim2d_norm(string $w): string
{
    return preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtolower($w));
}

/** Detik tiap kata pemicu di dalam rentang adegan; null = tidak ketemu (template memakai jarak otomatis). */
function anim2d_cues(array $kata, array $words, float $a, float $b): array
{
    $in = array_values(array_filter($words, fn($w) => $w[0] >= $a - 0.15 && $w[0] < $b - 0.2));
    $out = [];
    $from = 0;
    foreach (array_slice($kata, 0, 5) as $k) {
        $n = anim2d_norm((string) (preg_split('/\s+/u', trim((string) $k))[0] ?? ''));
        $hit = null;
        for ($j = $from; $n !== '' && $j < count($in); $j++) {
            if (anim2d_norm((string) $in[$j][2]) === $n) {
                $hit = round(max($a + 0.12, $in[$j][0] - 0.04), 3);
                $from = $j + 1;
                break;
            }
        }
        $out[] = $hit;
    }
    while ($out && end($out) === null) {
        array_pop($out);
    }
    // Adegan tidak boleh kosong terlalu lama di awal, dan elemen terakhir harus sempat terlihat sebelum ganti adegan
    foreach ($out as $j => $x) {
        if ($x !== null) {
            $out[$j] = round(max($a + 0.12, min($x, $j === 0 ? $a + 1.3 : INF, $b - 0.9)), 3);
        }
    }
    return $out;
}

/** Satuan sebuah angka dari kalimatnya ("paling lama 18 bulan" → bulan) kalau AI tidak mengisinya */
function anim2d_unit(float $v, string $text): string
{
    $words = [1 => 'satu|one', 'dua|two', 'tiga|three', 'empat|four', 'lima|five', 'enam|six', 'tujuh|seven', 'delapan|eight', 'sembilan|nine', 'sepuluh|ten', 'sebelas|eleven', 'dua belas|twelve'];
    $n = preg_quote(rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.'), '/') . (isset($words[(int) $v]) && floor($v) == $v ? '|' . $words[(int) $v] : '');
    $unit = 'detik|menit|jam|hari|minggu|bulan|tahun|abad|persen|%|orang|jiwa|kali|meter|kilometer|km|kilogram|kg|ton|liter|hektare?|derajat|unit|rumah|negara|days?|weeks?|months?|years?|hours?|minutes?|people|percent';
    if (preg_match("/(?<![\\p{L}\\d])(?:$n)\\s*($unit)(?![\\p{L}])/iu", $text, $m)) {
        return in_array(mb_strtolower($m[1]), ['persen', 'percent'], true) ? '%' : mb_strtolower($m[1]);
    }
    return $v == 1.0 && preg_match('/(?<!\p{L})se(detik|menit|jam|hari|minggu|bulan|tahun|abad)(?!\p{L})/iu', $text, $m) ? mb_strtolower($m[1]) : '';
}

/** Satu shot dari AI / dari editor storyboard → data yang aman untuk template. Isi yang kurang → adegan yang lebih sederhana. */
function anim2d_shot_clean(array $s, string $text, int $nCast): array
{
    $str = fn($v, $n) => trim(mb_substr(trim(preg_replace('/\s+/u', ' ', (string) (is_scalar($v) ? $v : ''))), 0, $n));
    $icon = fn($v) => in_array($v, ANIM2D_ICONS, true) ? $v : '';
    $scene = isset(ANIM2D_SCENES[$s['scene'] ?? '']) ? $s['scene'] : 'judul';
    $items = [];
    foreach (array_slice(is_array($s['items'] ?? null) ? $s['items'] : [], 0, 5) as $it) {
        if (is_array($it) && ($l = $str($it['label'] ?? '', $scene === 'chat' ? 60 : 34)) !== '') {
            $items[] = ['label' => $l, 'note' => $str($it['note'] ?? '', 44), 'icon' => $icon($it['icon'] ?? '')] + (is_numeric($it['value'] ?? null) ? ['value' => (float) $it['value']] : []);
        }
    }
    $who = [];
    foreach (array_slice(is_array($s['who'] ?? null) ? $s['who'] : [], 0, 2) as $w) {
        if (is_array($w)) {
            $who[] = ['i' => max(0, min($nCast - 1, (int) ($w['i'] ?? 0))), 'mood' => in_array($w['mood'] ?? '', ANIM2D_MOODS, true) ? $w['mood'] : 'biasa', 'ucap' => $str($w['ucap'] ?? '', 60),
                'aksi' => in_array($w['aksi'] ?? '', ANIM2D_AKSI, true) ? ($w['aksi'] ?? '') : '', 'pegang' => $icon($w['pegang'] ?? '')];
        }
    }
    $title = $str($s['title'] ?? '', 60);
    $value = is_numeric($s['value'] ?? null) && (float) $s['value'] != 0.0 ? (float) $s['value'] : null;
    $prefix = $str($s['prefix'] ?? '', 5);
    $suffix = $str($s['suffix'] ?? '', 16);
    if ($value !== null && $prefix === '' && $suffix === '') {
        $suffix = anim2d_unit($value, $text);
    }
    [$min, $max] = ANIM2D_ITEMS[$scene] ?? [0, 0];
    if ($scene === 'grafik') {
        $items = array_values(array_filter($items, fn($i) => isset($i['value'])));
    }
    if (count($items) < $min) {
        $scene = $items ? 'objek' : 'judul';
        $max = 4;
    }
    if (in_array($scene, ['denda', 'angka'], true) && $value === null) {
        $scene = 'judul';
    }
    if ($scene === 'jam' && !preg_match('/\d{1,2}[.:]\d{2}/', $title)) {
        $scene = 'judul';
    }
    if ($scene === 'dialog' && (count($who) < 2 || ($who[0]['ucap'] . $who[1]['ucap']) === '')) {
        $scene = 'tokoh';
    }
    if ($scene === 'telepon' && (count($who) < 2 || ($who[0]['ucap'] . $who[1]['ucap']) === '')) {
        $scene = 'tokoh';
        $who = $who ? [['aksi' => 'telepon'] + $who[0]] : $who;
    }
    if (in_array($scene, ['uang', 'kios', 'tangkap'], true) && count($who) < 2) {
        $who = [$who[0] ?? ['i' => 0, 'mood' => 'biasa', 'ucap' => ''], ['i' => min(1, $nCast - 1), 'mood' => 'senang', 'ucap' => '']];
    }
    if (!$who) {
        $who = [['i' => 0, 'mood' => 'biasa', 'ucap' => '']];
    }
    if ($title === '' && in_array($scene, ['judul', 'tanya', 'berita', 'lokasi', 'pasal', 'penjara'], true)) {
        $title = implode(' ', array_slice(preg_split('/\s+/u', trim($text)), 0, 6));
    }
    $ic = $icon($s['icon'] ?? '');
    return ['scene' => $scene, 'title' => $title, 'caption' => $str($s['caption'] ?? '', 48),
        'icon' => $ic === '' && in_array($scene, ['objek', 'boleh', 'berita'], true) ? 'peringatan' : $ic,
        'items' => $max ? array_slice($items, 0, $max) : [], 'who' => $who]
        + ($value !== null ? ['value' => $value] : [])
        + ['prefix' => $prefix, 'suffix' => $suffix, 'pick' => max(-1, min(4, (int) ($s['pick'] ?? -1))),
            'latar' => in_array($s['latar'] ?? '', ANIM2D_LATAR, true) ? ($s['latar'] ?? '') : '',
            'kamera' => in_array($s['kamera'] ?? '', ANIM2D_KAMERA, true) ? ($s['kamera'] ?? '') : ''];
}

/** Angka di layar yang tidak ditemukan di kalimat / fakta: ditandai supaya dicek user (bisa salah baca satuan). */
function anim2d_warn(array $sh, string $text, string $facts): string
{
    $src = mb_strtolower($text . ' ' . $facts);
    $dig = preg_replace('/(?<=\d)[.,](?=\d{3}\b)/', '', $src);
    $num = ['satu', 'dua', 'tiga', 'empat', 'lima', 'enam', 'tujuh', 'delapan', 'sembilan', 'sepuluh', 'sebelas'];
    $ok = function (float $v) use ($dig, $num): bool {
        foreach ([1, 1e3, 1e6, 1e9, 1e12] as $d) {
            $x = rtrim(rtrim(number_format($v / $d, 3, '.', ''), '0'), '.');
            if ($x !== '' && $x !== '0' && preg_match('/(?<![\d.,])' . str_replace('\.', '[.,]', preg_quote($x, '/')) . '(?![\d]|[.,]\d)/', $dig)) {
                return true;
            }
            if ($v / $d <= 11 && floor($v / $d) == $v / $d && $v / $d >= 1 && str_contains($dig, $num[(int) ($v / $d) - 1])) {
                return true;
            }
        }
        return false;
    };
    $vals = in_array($sh['scene'], ['denda', 'angka', 'penjara', 'uang', 'kios'], true) && isset($sh['value']) ? [$sh['value']] : ($sh['scene'] === 'grafik' ? array_column($sh['items'], 'value') : []);
    if ($sh['scene'] === 'penjara' && isset($sh['value']) && $sh['suffix'] === '') {
        return 'Lama hukuman belum ada satuannya (hari, bulan, tahun).';
    }
    foreach ($vals as $v) {
        if (!$ok((float) $v)) {
            return 'Angka ini tidak ditemukan di kalimat atau fakta riset, cek dulu.';
        }
    }
    return '';
}

function anim2d_props(array $r, array $sc, array $times, array $words, float $total, array $set): array
{
    $cast = [];
    foreach (array_slice((array) ($r['cast'] ?? []), 0, 4) as $p) {
        $in = fn($k, $l) => in_array($p[$k] ?? '', $l, true) ? $p[$k] : $l[0];
        $cast[] = ['nama' => mb_substr(trim((string) ($p['nama'] ?? '')), 0, 30), 'rambut' => $in('rambut', ANIM2D_RAMBUT), 'baju' => $in('baju', ANIM2D_BAJU), 'kulit' => $in('kulit', ANIM2D_KULIT), 'kostum' => $in('kostum', ANIM2D_KOSTUM),
            'badan' => $in('badan', ANIM2D_BADAN), 'usia' => $in('usia', ANIM2D_USIA), 'aksesori' => $in('aksesori', ANIM2D_AKSESORI)];
    }
    foreach ([['Tokoh 1', 'messy', 'kuning', 'sedang'], ['Tokoh 2', 'bun', 'ungu', 'gelap']] as $i => [$n, $h, $b, $k]) {
        $cast[$i] ??= ['nama' => $n, 'rambut' => $h, 'baju' => $b, 'kulit' => $k, 'kostum' => 'santai', 'badan' => 'sedang', 'usia' => 'dewasa', 'aksesori' => 'tidak'];
    }
    $cast = anim2d_distinct($cast);
    $by = [];
    foreach ((array) ($r['shots'] ?? []) as $s) {
        if (is_array($s)) {
            $by[(int) ($s['i'] ?? -1)][] = $s;
        }
    }
    $shots = [];
    foreach ($sc['scenes'] as $k => $scene) {
        [$a, $b] = $times[$k];
        $g = array_slice($by[$k] ?? [['scene' => 'judul', 'title' => $scene['callout'] ?? '']], 0, $b - $a >= 4.6 ? 2 : 1);
        $cut = [$a, $b];
        if (count($g) === 2) {
            $m = anim2d_cues([(string) ($g[1]['mulai'] ?? '')], $words, $a, $b)[0] ?? ($a + $b) / 2;
            $cut = [$a, max($a + 1.8, min($b - 1.8, $m)), $b];
        }
        foreach ($g as $j => $s) {
            $shots[] = ['s' => round($cut[$j], 3), 'e' => round($cut[$j + 1], 3), 'k' => $k] + anim2d_shot_clean($s, $scene['text'], count($cast))
                + ['c' => anim2d_cues(is_array($s['kata'] ?? null) ? $s['kata'] : [], $words, $cut[$j], $cut[$j + 1])];
        }
    }
    $names = array_values((array) ($sc['steps'] ?? []));
    $ranges = array_fill(0, count($names), [-1, -1]);
    foreach ($sc['scenes'] as $k => $s) {
        $n = (int) ($s['step'] ?? 0) - 1;
        if (isset($ranges[$n])) {
            $ranges[$n] = [$ranges[$n][0] < 0 ? round($times[$k][0], 3) : $ranges[$n][0], round($times[$k][1], 3)];
        }
    }
    return ['style' => '2d', 'look' => $set['anim_style'], 'fps' => 30, 'width' => 1080, 'height' => 1920, 'duration' => round($total, 3), 'lang' => $set['lang'], 'accent' => $set['anim_accent'], 'brand' => $set['anim_brand'], 'note' => '',
        'cast' => $cast, 'shots' => $shots, 'steps' => ['names' => $names, 'ranges' => $ranges]];
}

/** Efek suara per adegan: benturan untuk palu / jeruji / cap, "pop" untuk elemen yang muncul, "whoosh" saat ganti adegan. Editor memuat maks. 40. */
function anim2d_sfx(array $props): array
{
    $hit = [];
    $soft = [];
    foreach ($props['shots'] as $k => $sh) {
        $c = array_values(array_filter($sh['c'], fn($x) => $x !== null));
        $first = $c[0] ?? $sh['s'] + 0.35;
        $slam = ['denda' => max($first, $sh['s'] + 0.4), 'pasal' => max($first, $sh['s'] + 0.4), 'penjara' => max($first, $sh['s'] + 0.5), 'boleh' => max($first, $sh['s'] + 0.5), 'berkas' => $sh['caption'] !== '' ? end($c) ?: $sh['s'] + 1 : null, 'lokasi' => max($first, $sh['s'] + 0.35)][$sh['scene']] ?? null;
        if ($slam !== null) {
            $hit[] = ['file' => 'impact.wav', 'at' => round($slam, 3), 'vol' => 38];
        }
        if ($k > 0) {
            $hit[] = ['file' => 'whoosh.wav', 'at' => round(max(0, $sh['s'] - 0.18), 3), 'vol' => 20];
        }
        if ($slam === null) {
            foreach (array_slice($c ?: [$first], 0, 4) as $x) {
                $soft[] = ['file' => $sh['scene'] === 'angka' ? 'ding.wav' : 'pop.wav', 'at' => round($x, 3), 'vol' => 28];
            }
        }
    }
    $all = array_slice([...array_slice($hit, 0, 40), ...$soft], 0, 40);
    usort($all, fn($a, $b) => $a['at'] <=> $b['at']);
    return $all;
}

/* ---------- Suara → gerak mulut ---------- */
/**
 * Bentuk mulut per bunyi dari voice over (Rhubarb Lip Sync, MIT, jalan lokal) → [[detik, 'A'–'H' / 'X'], …].
 * Belum terpasang / gagal = [] : template memperkirakan bentuk mulut dari ejaan kata (guessLip di act.tsx), video tetap jadi.
 */
function anim2d_lip(string $vo, string $tmpDir): array
{
    if (!is_file(RHUBARB) || !is_file($vo)) {
        return [];
    }
    $wav = "$tmpDir/lip.wav";
    $out = "$tmpDir/lip.json";
    try {
        run_with_timeout(sh_arg(FFMPEG) . ' -hide_banner -nostdin -y -loglevel error -i ' . sh_arg($vo) . ' -vn -ac 1 -ar 16000 -c:a pcm_s16le ' . sh_arg($wav), 60);
        run_with_timeout(sh_arg(RHUBARB) . ' -q -r phonetic --extendedShapes GHX -f json -o ' . sh_arg($out) . ' ' . sh_arg($wav), 90);
        $r = json_decode((string) @file_get_contents($out), true);
        return array_map(fn($c) => [round((float) $c['start'], 2), (string) $c['value']], (array) ($r['mouthCues'] ?? []));
    } catch (Throwable $e) {
        return [];
    } finally {
        @unlink($wav);
    }
}

/* ---------- Kontrol mutu: AI melihat gambar tiap adegan, memperbaiki yang janggal (satu putaran) ---------- */
/**
 * Dua permintaan ringan: (1) cari adegan yang janggal dari gambarnya, (2) hanya kalau ada, minta isian pengganti untuk adegan itu.
 * Tahap pelengkap: AI sibuk, kuota habis, atau jawaban rusak = storyboard dipakai apa adanya. $props['qc'] = ok | fix | skip (ditampilkan di storyboard).
 * Mengembalikan indeks adegan yang diganti. Gambar pratinjau (anim2d_stills) harus sudah dibuat.
 */
function anim2d_qc(array &$props, array $scenes, array $words, array $set, array $research, string $cid, string $id, string $cancelFlag): array
{
    require_once __DIR__ . '/gemini.php';
    $props['qc'] = 'skip';
    $cast = implode(', ', array_map(fn($p, $i) => "$i = {$p['nama']}", $props['cast'], array_keys($props['cast'])));
    $max = max(2, (int) ceil(count($props['shots']) / 3));
    $part = [];
    foreach ($props['shots'] as $k => $sh) {
        $img = @file_get_contents(campaign_pub_dir($cid) . "/sb_{$id}_$k.jpg");
        if (!$img) {
            return [];
        }
        $said = implode(' ', array_column(array_filter($words, fn($w) => $w[0] >= $sh['s'] - 0.15 && $w[0] < $sh['e'] - 0.1), 2)) ?: (string) ($scenes[$sh['k']]['text'] ?? '');
        $part[$k] = [['text' => "ADEGAN $k (S{$sh['k']}). Kalimat: \"$said\"\nIsian: " . json_encode(array_diff_key($sh, ['s' => 1, 'e' => 1, 'k' => 1, 'c' => 1, 'qc' => 1]), JSON_UNESCAPED_UNICODE)],
            ['inline_data' => ['mime_type' => 'image/jpeg', 'data' => base64_encode($img)]]];
    }
    $n = ['type' => 'INTEGER'];
    $find = gemini_look([['text' => "Kamu pemeriksa mutu video animasi 2D. Tiap gambar = satu adegan (keadaan akhirnya) untuk satu kalimat voice over.\nTokoh (cast): $cast\n"
        . "Cari adegan yang JANGGAL bagi penonton: aksi tokoh bertentangan dengan kalimatnya, tokoh yang salah, benda / ikon tidak berhubungan, tempat salah, teks salah atau menutupi wajah, atau dua adegan berurutan nyaris sama."
        . " Adegan yang sudah masuk akal jangan dilaporkan. Bukan masalah: selera gambar, warna, gaya, kalimat yang terpotong (satu kalimat boleh dibagi dua adegan), atau gambar yang hanya kurang lengkap. Laporkan maksimal $max adegan yang paling janggal, atau daftar kosong kalau semuanya baik. masalah = maks. 12 kata."], ...array_merge(...$part)],
        ['type' => 'ARRAY', 'items' => ['type' => 'OBJECT', 'properties' => ['adegan' => $n, 'masalah' => ['type' => 'STRING']], 'required' => ['adegan', 'masalah']]], $cancelFlag, 45);
    if ($find === null) {
        return [];
    }
    $bad = [];
    foreach (array_slice($find, 0, $max) as $x) {
        if (isset($part[(int) ($x['adegan'] ?? -1)])) {
            $bad[(int) $x['adegan']] = mb_substr(trim((string) ($x['masalah'] ?? '')), 0, 120);
        }
    }
    if (!$bad) {
        $props['qc'] = 'ok';
        return [];
    }
    $ask = [['text' => "Kamu sutradara motion graphic 2D. Perbaiki HANYA adegan di bawah ini sesuai masalahnya, dengan isian pengganti yang lengkap.\nTokoh (cast): $cast\n" . nar_facts_text($research) . "\n\n" . anim2d_rules($set)
        . "- i = nomor S adegan itu, mulai dikosongkan.\n"]];
    foreach ($bad as $k => $why) {
        array_push($ask, $part[$k][0], $part[$k][1], ['text' => "Masalah adegan $k: $why"]);
    }
    $r = gemini_look($ask, ['type' => 'ARRAY', 'items' => ['type' => 'OBJECT', 'properties' => ['adegan' => $n, 'ganti' => anim2d_shot_schema()], 'required' => ['adegan', 'ganti']]], $cancelFlag, 60);
    $facts = nar_facts_text($research);
    $done = [];
    foreach ($r ?? [] as $x) {
        $k = (int) ($x['adegan'] ?? -1);
        if (!isset($bad[$k]) || isset($done[$k]) || !is_array($x['ganti'] ?? null)) {
            continue;
        }
        $old = $props['shots'][$k];
        $text = (string) ($scenes[$old['k']]['text'] ?? '');
        $kata = is_array($x['ganti']['kata'] ?? null) ? $x['ganti']['kata'] : [];
        $new = ['s' => $old['s'], 'e' => $old['e'], 'k' => $old['k']] + anim2d_shot_clean($x['ganti'], $text, count($props['cast'])) + ['c' => anim2d_cues($kata, $words, $old['s'], $old['e'])];
        // Perbaikan tidak boleh membawa masalah baru: angka yang tidak ada di naskah / riset, atau turun jadi teks saja
        if ((anim2d_warn($new, $text, $facts) !== '' && anim2d_warn($old, $text, $facts) === '') || ($new['scene'] === 'judul' && $old['scene'] !== 'judul')) {
            continue;
        }
        $props['shots'][$k] = $new + ['qc' => $bad[$k]];
        $done[$k] = true;
    }
    // Yang ditemukan tapi gagal diperbaiki otomatis: diberi tanda supaya dicek user
    foreach (array_diff_key($bad, $done) as $k => $why) {
        $props['shots'][$k]['cek'] = $why;
    }
    $props['qc'] = 'fix';
    return array_keys($done);
}

/* ---------- Pratinjau & cek storyboard ---------- */
/** Semua gaya memakai filter gambar (kabur lensa, tekstur): lewat GPU lebih cepat, untuk sketsa / kertas / sinematik sampai belasan kali */
function anim2d_gl(array $props): string
{
    return in_array($props['look'] ?? '2d', ['2d', 'sketsa', 'kertas', 'sinematik'], true) ? ' --gl=angle' : '';
}

/** Gambar pratinjau: semua adegan ($only = null) atau satu adegan. Ditulis ke folder publik campaign. */
function anim2d_stills(array $props, string $cid, string $id, ?int $only = null): void
{
    $tmp = TMP_DIR . '/sb_' . $id . '_' . bin2hex(random_bytes(4));
    @mkdir($tmp, 0777, true);
    try {
        file_put_contents("$tmp/p.json", json_encode($props, JSON_UNESCAPED_UNICODE));
        $cli = anim_cli($only === null ? 'render' : 'still') . ' FlatStills ' . sh_arg($only === null ? "$tmp/st" : "$tmp/one.jpeg") . ' --props=' . sh_arg("$tmp/p.json")
            . anim2d_gl($props) . ' --image-format=jpeg --scale=0.34 --log=error' . ($only === null ? ' --sequence --concurrency=' . anim_conc() : " --frame=$only");
        sh_exec("$cli 2>&1", $tail, $code);
        $files = $only === null ? (glob("$tmp/st/*.jpeg") ?: []) : [$only => "$tmp/one.jpeg"];
        natsort($files);
        $files = $only === null ? array_values($files) : $files;
        if ($code !== 0 || count($files) !== ($only === null ? count($props['shots']) : 1) || !is_file((string) current($files))) {
            throw new RuntimeException('Pratinjau adegan gagal dibuat: ' . mb_substr(implode(' ', array_slice((array) $tail, -4)), 0, 300));
        }
        $pub = campaign_pub_dir($cid);
        foreach ($files as $k => $f) {
            copy($f, "$pub/sb_{$id}_$k.jpg");
            @chmod("$pub/sb_{$id}_$k.jpg", 0666);
        }
    } finally {
        rrmdir($tmp);
    }
}

function anim2d_rows(array $st, string $cid, string $id): array
{
    $facts = nar_facts_text($st['research']);
    $rows = [];
    foreach ($st['props']['shots'] as $k => $sh) {
        $text = (string) ($st['scenes'][$sh['k']]['text'] ?? '');
        $rows[] = ['k' => $k, 'text' => $text, 'a' => $sh['s'], 'b' => $sh['e'], 'thumb' => "previews/campaign/$cid/sb_{$id}_$k.jpg?" . (int) (@filemtime(campaign_pub_dir($cid) . "/sb_{$id}_$k.jpg")),
            'warn' => anim2d_warn($sh, $text, $facts) ?: (isset($sh['cek']) ? 'Kata AI: ' . $sh['cek'] : ''), 'qc' => $st['props']['qc'] ?? '', 'shot' => array_diff_key($sh, ['s' => 1, 'e' => 1, 'k' => 1, 'c' => 1, 'cek' => 1])];
    }
    return $rows;
}

function anim2d_state_write(string $id, string $cid, array $st): array
{
    $dir = nar_work_dir($id);
    $rows = anim2d_rows($st, $cid, $id);
    foreach (['state' => $st, 'review' => $rows] as $f => $d) {
        file_put_contents("$dir/$f.json", json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR), LOCK_EX);
        @chmod("$dir/$f.json", 0666);
    }
    return $rows;
}

/** Simpan hasil tahap 1 lalu menunggu user mengecek storyboard. */
function anim2d_review_save(string $id, string $cid, array $st): void
{
    nar_work_clean();
    $dir = nar_work_dir($id);
    rrmdir($dir);
    @mkdir($dir, 0777, true);
    @chmod($dir, 0777);
    copy($st['vo'], "$dir/vo.wav");
    $st['vo'] = '';
    anim2d_state_write($id, $cid, $st);
    update_job($id, ['status' => 'review', 'stage' => 'Menunggu kamu mengecek storyboard', 'progress' => 25]);
}

function anim2d_state(string $id): array
{
    $dir = nar_work_dir($id);
    $st = json_decode((string) @file_get_contents("$dir/state.json"), true);
    if (!is_array($st) || empty($st['props']['shots']) || !is_file("$dir/vo.wav")) {
        throw new RuntimeException('Data storyboard sudah tidak ada (lebih dari seminggu). Buat versi baru.');
    }
    $st['vo'] = "$dir/vo.wav";
    return $st;
}

/**
 * Ubah satu adegan storyboard: $shot = isian dari editor, atau $note = permintaan revisi untuk AI.
 * Data baru disimpan hanya kalau pratinjaunya berhasil dibuat. Mengembalikan baris review adegan itu.
 */
function anim2d_shot_update(string $id, string $cid, int $k, ?array $shot, string $note = ''): array
{
    $lock = fopen(nar_work_dir($id) . '/lock', 'c');   // dua perubahan bersamaan tidak saling menimpa
    flock($lock, LOCK_EX);
    try {
        $st = anim2d_state($id);
        $old = $st['props']['shots'][$k] ?? null;
        if (!$old) {
            throw new RuntimeException('Adegan tidak ditemukan.');
        }
        $text = (string) $st['scenes'][$old['k']]['text'];
        $c = $old['c'];
        if ($shot === null) {
            $cast = implode(', ', array_map(fn($p, $i) => "$i = {$p['nama']}", $st['props']['cast'], array_keys($st['props']['cast'])));
            $shot = gemini_quick("Kamu sutradara motion graphic 2D. Perbaiki SATU adegan sesuai permintaan.\nKalimat voice over: \"$text\"\nTokoh (cast): $cast\n" . nar_facts_text($st['research'])
                . "\nAdegan sekarang: " . json_encode(array_diff_key($old, ['s' => 1, 'e' => 1, 'k' => 1, 'c' => 1, 'qc' => 1, 'cek' => 1]), JSON_UNESCAPED_UNICODE)
                . "\nPermintaan user: \"" . ($note !== '' ? $note : 'Buat ide visual lain yang lebih menggambarkan kalimatnya, dengan scene yang berbeda.') . "\"\n\n" . anim2d_rules($st['set']) . "i = {$old['k']}, mulai dikosongkan.", anim2d_shot_schema(), 0.8);
            if (!$shot) {
                throw new RuntimeException('AI sedang sibuk atau kuota habis. Coba lagi sebentar, atau ubah adegannya sendiri.');
            }
            $c = anim2d_cues(is_array($shot['kata'] ?? null) ? $shot['kata'] : [], $st['words'], $old['s'], $old['e']);
        }
        $new = ['s' => $old['s'], 'e' => $old['e'], 'k' => $old['k']] + anim2d_shot_clean($shot, $text, count($st['props']['cast'])) + ['c' => $c];
        $st['props']['shots'][$k] = $new;
        anim2d_stills($st['props'], $cid, $id, $k);
        clearstatcache();
        return anim2d_state_write($id, $cid, $st)[$k];
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}
