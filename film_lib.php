<?php
// Clip film: user mengunggah footage utama (dipakai suaranya), footage hook (dipasang di awal dengan transisi light leak + whoosh),
// dan footage clip (dipotong-potong jadi visual). Data & unggahan memakai mesin campaign (campaign_lib.php) dengan kind = 'film'
// dan peran tiap file (role main | hook | clip). Hasil rakitan jadi room + proyek Clip Studio biasa, jadi editor & render langsung bisa dipakai;
// pengaturan hook / rasio ikut ke resep editor lewat film_edit_extras() (editor_lib.php).

require_once __DIR__ . '/campaign_lib.php';

const FILM_ROLES = ['main', 'hook', 'clip'];
const FILM_TARGETS = [30, 45, 60, 90];
const FILM_RATIOS = ['full', '4:5', '1:1', '3:4', '4:3', '16:9'];
const FILM_SLOT_MIN = 1.8;  // panjang minimal satu potongan visual (detik)
const FILM_SLOT_MAX = 4.5;  // panjang maksimal sebelum dipecah
const FILM_HOOK_DUR = 3.5;
// SFX di sambungan hook → clip (file pustaka SFX bawaan, tools/sfx_gen.py); 'none' = tanpa SFX
const FILM_TR_SFX = ['whoosh' => 'Whoosh', 'camera_shutter' => 'Kamera shutter', 'swoosh' => 'Swoosh cepat', 'whip' => 'Whip cepat',
    'whoosh_rev' => 'Whoosh terbalik', 'impact' => 'Impact', 'glitch' => 'Glitch', 'riser' => 'Riser', 'boom' => 'Boom', 'none' => 'Tanpa SFX'];  // footage hook dipakai sependek hook (detik awal saja), lalu langsung transisi

function film_defaults(): array
{
    return ['mode' => 'whole', 'count' => 3, 'target' => 60, 'ratio' => 'full', 'bg' => 'blur', 'clip_on' => true, 'clip_vol' => 20,
        'hook_on' => true, 'hook_vol' => 100, 'headline' => '', 'lang' => 'id', 'end_card' => true, 'clip_mode' => 'mix', 'tr_sfx' => 'whoosh'];
}

function film_settings_clean($in, array $cur = []): array
{
    $in = is_array($in) ? $in : [];
    $d = $cur + film_defaults();
    $int = fn($k, $lo, $hi) => isset($in[$k]) ? max($lo, min($hi, (int) $in[$k])) : (int) $d[$k];
    return [
        'mode' => in_array($in['mode'] ?? $d['mode'], ['whole', 'find'], true) ? ($in['mode'] ?? $d['mode']) : 'whole',
        'count' => $int('count', 1, 8),
        'target' => in_array((int) ($in['target'] ?? $d['target']), FILM_TARGETS, true) ? (int) ($in['target'] ?? $d['target']) : 60,
        'ratio' => in_array($in['ratio'] ?? $d['ratio'], FILM_RATIOS, true) ? ($in['ratio'] ?? $d['ratio']) : 'full',
        'bg' => ($in['bg'] ?? $d['bg']) === 'solid' ? 'solid' : 'blur',
        'clip_on' => isset($in['clip_on']) ? !empty($in['clip_on']) : (bool) $d['clip_on'],
        'clip_vol' => $int('clip_vol', 0, 100),
        'hook_on' => isset($in['hook_on']) ? !empty($in['hook_on']) : (bool) $d['hook_on'],
        'hook_vol' => $int('hook_vol', 0, 100),
        'headline' => mb_substr(trim((string) ($in['headline'] ?? $d['headline'])), 0, 120),
        'lang' => ($in['lang'] ?? $d['lang']) === 'en' ? 'en' : 'id',
        'tr_sfx' => isset(FILM_TR_SFX[$in['tr_sfx'] ?? '']) ? $in['tr_sfx'] : (isset(FILM_TR_SFX[$d['tr_sfx'] ?? '']) ? $d['tr_sfx'] : 'whoosh'),
        'clip_mode' => ($in['clip_mode'] ?? $d['clip_mode']) === 'single' ? 'single' : 'mix', // visual: mix banyak adegan / satu adegan utuh
        'end_card' => isset($in['end_card']) ? !empty($in['end_card']) : (bool) $d['end_card'], // judul / logo film di akhir clip (ala trailer)
    ];
}

/** File film per peran: ['main' => file|null, 'hook' => file|null, 'clip' => [file...]] (data cfile + kode F1, F2… untuk footage clip). */
function film_files(array $c): array
{
    $out = ['main' => null, 'hook' => null, 'clip' => []];
    foreach ($c['files'] as $fid) {
        $f = read_cfile($c['id'], $fid);
        if (!$f) {
            continue;
        }
        $role = in_array($f['role'] ?? '', FILM_ROLES, true) ? $f['role'] : 'clip';
        if ($role === 'clip') {
            $f['code'] = 'F' . (count($out['clip']) + 1);
            $out['clip'][] = $f;
        } else {
            $out[$role] = $f;
        }
    }
    return $out;
}

/** Ucapan [s,e,t] dipecah jadi slot visual: tiap ganti gambar jatuh di jeda kalimat, panjang FILM_SLOT_MIN..MAX detik. */
function film_slots(array $lines, float $a, float $b): array
{
    $cuts = [$a];
    foreach ($lines as $l) {
        if ($l['e'] > $a + 0.3 && $l['e'] < $b - 0.3) {
            $cuts[] = (float) $l['e'];
        }
    }
    $cuts[] = $b;
    $slots = [];
    $s = $a;
    foreach (array_slice($cuts, 1) as $t) {
        if ($t - $s < FILM_SLOT_MIN && $t < $b) {
            continue; // terlalu pendek: gabung dengan kalimat berikutnya
        }
        // Terlalu panjang: dipecah rata supaya gambar tidak diam lama
        $n = max(1, (int) ceil(($t - $s) / FILM_SLOT_MAX));
        for ($k = 0; $k < $n; $k++) {
            $slots[] = [round($s + ($t - $s) * $k / $n, 3), round($s + ($t - $s) * ($k + 1) / $n, 3)];
        }
        $s = $t;
    }
    // Sisa ekor pendek digabung ke slot terakhir
    if ($slots && end($slots)[1] < $b) {
        $slots[count($slots) - 1][1] = round($b, 3);
    }
    return $slots ?: [[round($a, 3), round($b, 3)]];
}

/** Teks ucapan di rentang [a,b]. */
function film_text(array $lines, float $a, float $b): string
{
    $t = [];
    foreach ($lines as $l) {
        if ($l['e'] > $a + 0.05 && $l['s'] < $b - 0.05) {
            $t[] = $l['t'];
        }
    }
    return trim(implode(' ', $t));
}

/** Momen clip: mode utuh = seluruh footage utama; mode cari = AI memilih momen terbaik dari transkrip. Plus judul, headline, caption. */
function film_moments(array $c, array $set, array $main, callable $stage, string $cancelFlag): array
{
    require_once __DIR__ . '/gemini.php';
    $dur = (float) $main['duration'];
    $lines = $main['lines'] ?? [];
    $lang = $set['lang'] === 'en' ? 'English' : 'Bahasa Indonesia';
    $script = implode("\n", array_map(fn($l) => sprintf('%.1f–%.1f %s', $l['s'], $l['e'], $l['t']), $lines));
    if ($script === '') {
        $script = '(tidak ada ucapan yang terdeteksi)';
    }
    $find = $set['mode'] === 'find' && $dur > $set['target'] * 1.3;
    $schema = ['type' => 'OBJECT', 'properties' => ['moments' => ['type' => 'ARRAY', 'items' => ['type' => 'OBJECT', 'properties' => [
        'start' => ['type' => 'NUMBER'], 'end' => ['type' => 'NUMBER'], 'title' => ['type' => 'STRING'], 'hook_text' => ['type' => 'STRING'],
        'caption' => ['type' => 'STRING'], 'hashtags' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING']],
    ], 'required' => ['start', 'end', 'title', 'hook_text', 'caption', 'hashtags']]]], 'required' => ['moments']];
    $task = $find
        ? "Pilih {$set['count']} momen terbaik (masing-masing ±{$set['target']} detik, boleh 0,7–1,4x) yang paling menarik untuk short-form: "
            . "punya awal yang kuat, satu gagasan utuh, dan berakhir di akhir kalimat. Momen tidak boleh tumpang tindih. "
            . "start & end = detik dari transkrip; mulai tepat di awal kalimat dan selesai tepat di akhir kalimat."
        : "Seluruh footage ($dur detik) dipakai sebagai SATU clip: kembalikan tepat satu momen dengan start 0 dan end $dur.";
    $prompt = <<<TXT
Kamu adalah editor konten short-form (TikTok, Reels, Shorts) untuk clip film / cerita.
Di bawah ini transkrip suara footage utama (durasi {$dur} detik, format "mulai–selesai teks").

$task

Untuk tiap momen tulis dalam $lang:
- title: judul clip yang memancing klik (maks. 70 karakter).
- hook_text: headline singkat yang tampil di awal video di atas footage hook (maks. 60 karakter, tanpa tanda kutip, bikin penasaran).
- caption: caption posting 1–3 kalimat.
- hashtags: 4–7 hashtag relevan tanpa tanda #.

Transkrip:
$script
TXT;
    $stage('AI membaca transkrip & menentukan momen…', 12);
    [$res] = gemini_generate([['text' => $prompt]], $schema, $cancelFlag, fn($s) => $stage($s, 12));
    $out = [];
    foreach ((array) ($res['moments'] ?? []) as $m) {
        $a = $find ? max(0, min($dur, (float) ($m['start'] ?? 0))) : 0.0;
        $b = $find ? max(0, min($dur, (float) ($m['end'] ?? 0))) : $dur;
        if ($b - $a < 3) {
            continue;
        }
        foreach ($out as $o) {
            if ($a < $o['end'] && $b > $o['start']) {
                continue 2; // tumpang tindih dengan momen sebelumnya
            }
        }
        $out[] = ['start' => round($a, 2), 'end' => round($b, 2), 'title' => mb_substr(trim((string) ($m['title'] ?? '')), 0, 120),
            'hook_text' => mb_substr(trim((string) ($m['hook_text'] ?? ''), " \"'"), 0, 120), 'caption' => mb_substr(trim((string) ($m['caption'] ?? '')), 0, 600),
            'hashtags' => campaign_tags((array) ($m['hashtags'] ?? []))];
        if (!$find || count($out) >= $set['count']) {
            break;
        }
    }
    if (!$out) {
        if ($find) {
            throw new RuntimeException('AI tidak menemukan momen yang cocok di footage utama.');
        }
        $out[] = ['start' => 0, 'end' => round($dur, 2), 'title' => $c['title'], 'hook_text' => '', 'caption' => '', 'hashtags' => []];
    }
    usort($out, fn($x, $y) => $x['start'] <=> $y['start']);
    return $out;
}

/**
 * Visual tiap momen: AI memilih adegan footage clip untuk tiap slot ucapan (isi gambar nyambung dengan kalimat yang diucapkan).
 * Mengembalikan per momen daftar potongan [fid, start, end] yang panjangnya persis sama dengan slot.
 */
function film_broll(array $moments, array $clips, array $lines, array $set, callable $stage, string $cancelFlag): array
{
    require_once __DIR__ . '/gemini.php';
    $byCode = [];
    $catalog = [];
    $scenes = [];
    foreach ($clips as $f) {
        $byCode[$f['code']] = $f;
        $catalog[] = "\n### {$f['code']} — \"{$f['name']}\" (" . round($f['duration'], 1) . ' dtk). ' . ($f['summary'] ?? '');
        foreach ($f['scenes'] ?? [] as $s) {
            $key = "{$f['code']}-{$s['sid']}";
            $scenes[$key] = ['f' => $f, 's' => $s];
            if (!$s['usable']) {
                continue; // logo / judul / kredit / layar hitam: tidak ditawarkan ke AI sama sekali
            }
            $catalog[] = sprintf('[%s] %.1f dtk | %s | emosi: %s | shot: %s | kualitas %d', $key, $s['end'] - $s['start'], $s['description'],
                $s['emotion'], $s['shot'] ?: '-', $s['quality']);
        }
    }
    if (!$scenes) {
        throw new RuntimeException('Belum ada footage clip yang selesai dianalisa.');
    }
    // Penutup ala trailer: ekor tiap clip (2–3,5 dtk, maks. 25% clip) diisi judul / logo film, sisanya visual adegan
    $card = $set['end_card'] ? film_end_card($clips) : null;
    $tail = [];
    foreach ($moments as $mi => $m) {
        $tail[$mi] = $card ? round(min(3.5, $card[1]['end'] - $card[1]['start'], ($m['end'] - $m['start']) * 0.25), 3) : 0;
        if ($tail[$mi] < 1.5) {
            $tail[$mi] = 0;
        }
    }
    // Mode satu adegan utuh: footage diputar terus dari titik mulai pilihan AI, tanpa dipotong-potong
    if ($set['clip_mode'] === 'single') {
        return film_add_tail(film_single_runs($moments, $tail, $clips, $scenes, $catalog, $lines, $stage, $cancelFlag), $moments, $tail, $card);
    }
    $slots = [];
    $req = [];
    foreach ($moments as $mi => $m) {
        foreach (film_slots($lines, $m['start'], $m['end'] - $tail[$mi]) as $si => [$a, $b]) {
            $key = 'M' . ($mi + 1) . '-' . ($si + 1);
            $slots[$key] = [$mi, $a, $b];
            $req[] = sprintf('%s (%.1f dtk): "%s"', $key, $b - $a, film_text($lines, $a, $b) ?: '(jeda / tanpa ucapan)');
        }
    }
    $schema = ['type' => 'OBJECT', 'properties' => ['picks' => ['type' => 'ARRAY', 'items' => ['type' => 'OBJECT', 'properties' => [
        'slot' => ['type' => 'STRING'], 'scene' => ['type' => 'STRING']], 'required' => ['slot', 'scene']]]], 'required' => ['picks']];
    $prompt = "Kamu adalah editor video short-form. Suara narasi / dialog sudah ada; tugasmu memilih VISUAL (b-roll) dari katalog adegan footage.\n"
        . "Untuk SETIAP slot di bawah, pilih satu kode adegan dari katalog yang isinya paling cocok dengan kalimat yang sedang diucapkan "
        . "(tokoh, aksi, emosi, suasana). Aturan:\n"
        . "- Wajib mengisi semua slot, urut, dengan kode persis seperti di katalog (mis. F1-S3).\n"
        . "- Utamakan adegan berkualitas tinggi.\n"
        . "- Usahakan bervariasi: jangan memakai adegan yang sama dua kali berturut-turut, dan sebar pemakaian ke semua footage.\n"
        . "- Slot tanpa ucapan: pilih adegan yang menjaga suasana / emosi momen itu.\n\n"
        . "KATALOG ADEGAN:" . implode("\n", $catalog) . "\n\nSLOT:\n" . implode("\n", $req);
    $stage('AI memilih visual untuk tiap kalimat…', 30);
    $picks = [];
    try {
        [$res] = gemini_generate([['text' => $prompt]], $schema, $cancelFlag, fn($s) => $stage($s, 30));
        foreach ((array) ($res['picks'] ?? []) as $p) {
            $slot = strtoupper(preg_replace('/\s+/', '', (string) ($p['slot'] ?? '')));
            if (isset($slots[$slot]) && preg_match('/F\s*(\d+)\s*[-_.:\/\s]*S\s*(\d+)/i', (string) ($p['scene'] ?? ''), $m) && isset($scenes["F{$m[1]}-S{$m[2]}"])
                && $scenes["F{$m[1]}-S{$m[2]}"]['s']['usable']) { // logo / judul / kredit tidak pernah dipakai walau dipilih AI
                $picks[$slot] = "F{$m[1]}-S{$m[2]}";
            }
        }
    } catch (Cancelled $e) {
        throw $e;
    } catch (Throwable $e) {
        $picks = []; // AI gagal: visual diisi bergiliran dari adegan terbaik
    }
    // Slot yang tidak terisi: adegan layak berkualitas tertinggi, bergiliran
    $pool = array_keys(array_filter($scenes, fn($x) => $x['s']['usable']));
    if (!$pool) {
        throw new RuntimeException('Semua adegan di footage clip terbaca sebagai logo / judul / kredit / layar hitam. Unggah footage berisi adegan film.');
    }
    usort($pool, fn($x, $y) => $scenes[$y]['s']['quality'] <=> $scenes[$x]['s']['quality']);
    $rr = 0;
    $used = []; // detik terakhir yang sudah dipakai per adegan: pemakaian ulang lanjut ke bagian berikutnya
    $out = array_fill(0, count($moments), []);
    $prev = '';
    foreach ($slots as $key => [$mi, $a, $b]) {
        $code = $picks[$key] ?? '';
        if ($code === '' || $code === $prev) {
            for ($k = 0; $k < count($pool); $k++) {
                $cand = $pool[($rr + $k) % count($pool)];
                if ($cand !== $prev || count($pool) === 1) {
                    $code = $cand;
                    $rr = ($rr + $k + 1) % count($pool);
                    break;
                }
            }
        }
        $prev = $code;
        ['f' => $f, 's' => $s] = $scenes[$code];
        $len = $b - $a;
        // Potongan boleh melewati batas adegan hanya ke adegan layak di sebelahnya (tidak pernah masuk ke logo / judul / kredit)
        [$lo, $hi] = film_usable_span($f, $s);
        if ($hi - $lo < $len) {
            // Rentang layak terlalu pendek untuk slot ini: cari adegan layak lain yang cukup panjang
            foreach ($pool as $cand) {
                [$l2, $h2] = film_usable_span($scenes[$cand]['f'], $scenes[$cand]['s']);
                if ($h2 - $l2 >= $len && $cand !== $prev) {
                    $code = $cand;
                    ['f' => $f, 's' => $s] = $scenes[$code];
                    [$lo, $hi] = [$l2, $h2];
                    break;
                }
            }
            $prev = $code;
        }
        $st = $used[$code] ?? $s['start'];
        if ($st + $len > $hi) {
            $st = max($lo, $s['start'] - max(0, $s['start'] + $len - $hi)); // habis: mulai lagi dari awal adegan (masih di rentang layak)
        }
        $st = max($lo, min($st, $hi - $len));
        $used[$code] = $st + $len;
        $out[$mi][] = ['fid' => $f['fid'], 'start' => round($st, 3), 'end' => round(min((float) $f['duration'], $st + $len), 3), 'len' => round($len, 3)];
    }
    return film_add_tail($out, $moments, $tail, $card);
}

/** Ekor penutup: bagian akhir kartu judul / logo (logo biasanya utuh di akhir reveal) dipasang di ujung tiap clip. */
function film_add_tail(array $out, array $moments, array $tail, ?array $card): array
{
    foreach ($moments as $mi => $m) {
        if ($tail[$mi] > 0) {
            [$cf, $cs] = $card;
            $len = $tail[$mi];
            $st = max($cs['start'], $cs['end'] - $len);
            $out[$mi][] = ['fid' => $cf['fid'], 'start' => round($st, 3), 'end' => round($st + $len, 3), 'len' => $len, 'card' => true];
        }
    }
    return $out;
}

/**
 * Visual dari satu titik mulai: dari adegan $start, footage diputar terus sepanjang $len detik. Hanya dilompati kalau ketemu bagian
 * non-adegan (logo / judul / kredit / layar hitam); kalau file habis, lanjut ke footage clip berikutnya. Potongan [fid,start,end,len].
 */
function film_run_from(array $clips, int $ci, string $sid, float $len): array
{
    $segs = [];
    $need = $len;
    $first = true;
    for ($guard = 0; $need > 0.05 && $guard < count($clips) * 2; $guard++, $ci = ($ci + 1) % count($clips), $first = false) {
        $f = $clips[$ci];
        foreach ($f['scenes'] ?? [] as $s) {
            if ($first && $s['sid'] !== $sid && !$segs && $need === $len) {
                continue; // belum sampai adegan pembuka
            }
            $first = false;
            if (!$s['usable'] || $need <= 0.05) {
                continue;
            }
            $take = min($need, $s['end'] - $s['start']);
            $last = $segs ? count($segs) - 1 : -1;
            if ($last >= 0 && $segs[$last]['fid'] === $f['fid'] && abs($segs[$last]['end'] - $s['start']) < 0.3) {
                $segs[$last]['end'] = round($s['start'] + $take, 3); // adegan bersambung: tetap satu potongan
                $segs[$last]['len'] = round($segs[$last]['end'] - $segs[$last]['start'], 3);
            } else {
                $segs[] = ['fid' => $f['fid'], 'start' => round($s['start'], 3), 'end' => round($s['start'] + $take, 3), 'len' => round($take, 3)];
            }
            $need -= $take;
        }
    }
    // Pembulatan: panjang total dipaskan persis ke $len
    if ($segs) {
        $k = count($segs) - 1;
        $segs[$k]['len'] = round($segs[$k]['len'] + ($len - array_sum(array_column($segs, 'len'))), 3);
        $segs[$k]['end'] = round($segs[$k]['start'] + $segs[$k]['len'], 3);
    }
    return $segs;
}

/** Panjang adegan layak yang bersambung tanpa terputus mulai dari awal adegan $s. */
function film_run_room(array $f, array $s): float
{
    return film_usable_span($f, $s)[1] - $s['start'];
}

/** Mode satu adegan utuh: AI memilih adegan pembuka tiap clip (masuk setelah transisi hook), lalu diputar terus. */
function film_single_runs(array $moments, array $tail, array $clips, array $scenes, array $catalog, array $lines, callable $stage, string $cancelFlag): array
{
    $ci = array_flip(array_column($clips, 'fid'));
    $req = [];
    foreach ($moments as $mi => $m) {
        $len = $m['end'] - $m['start'] - $tail[$mi];
        $req[] = sprintf('M%d (%.0f dtk visual): "%s"', $mi + 1, $len, mb_substr(film_text($lines, $m['start'], $m['end']) ?: '(tanpa ucapan)', 0, 400));
    }
    $room = [];
    foreach ($scenes as $key => ['f' => $f, 's' => $s]) {
        if ($s['usable']) {
            $room[] = sprintf('[%s] bisa diputar terus %.0f dtk dari awal adegan ini', $key, film_run_room($f, $s));
        }
    }
    $schema = ['type' => 'OBJECT', 'properties' => ['picks' => ['type' => 'ARRAY', 'items' => ['type' => 'OBJECT', 'properties' => [
        'clip' => ['type' => 'STRING'], 'scene' => ['type' => 'STRING']], 'required' => ['clip', 'scene']]]], 'required' => ['picks']];
    $prompt = "Kamu adalah editor video short-form. Tiap clip dibuka footage hook, lalu transisi light leak, lalu SATU potongan footage yang diputar terus "
        . "tanpa dipotong-potong sampai akhir clip, di bawah suara narasi / dialog.
"
        . "Untuk tiap clip pilih SATU adegan pembuka dari katalog: adegan yang paling kuat untuk langsung masuk setelah transisi hook "
        . "(menarik perhatian, nyambung dengan isi suaranya) dan sebaiknya bisa diputar terus selama durasi visual clip itu.
"
        . "Tiap clip harus memakai adegan pembuka yang berbeda.

KATALOG ADEGAN:" . implode("
", $catalog)
        . "

DURASI PUTAR TANPA TERPUTUS:
" . implode("
", $room) . "

CLIP:
" . implode("
", $req);
    $stage('AI memilih adegan pembuka setelah hook…', 30);
    $picks = [];
    try {
        [$res] = gemini_generate([['text' => $prompt]], $schema, $cancelFlag, fn($s) => $stage($s, 30));
        foreach ((array) ($res['picks'] ?? []) as $p) {
            if (preg_match('/M\s*(\d+)/i', (string) ($p['clip'] ?? ''), $mm) && preg_match('/F\s*(\d+)\s*[-_.:\/\s]*S\s*(\d+)/i', (string) ($p['scene'] ?? ''), $m)
                && isset($scenes["F{$m[1]}-S{$m[2]}"]) && $scenes["F{$m[1]}-S{$m[2]}"]['s']['usable']) {
                $picks[(int) $mm[1] - 1] = "F{$m[1]}-S{$m[2]}";
            }
        }
    } catch (Cancelled $e) {
        throw $e;
    } catch (Throwable $e) {
        $picks = [];
    }
    $out = [];
    $taken = [];
    foreach ($moments as $mi => $m) {
        $len = round($m['end'] - $m['start'] - $tail[$mi], 3);
        $code = $picks[$mi] ?? '';
        if ($code === '' || isset($taken[$code])) {
            // Cadangan: adegan layak yang paling lama bisa diputar terus (lalu kualitas tertinggi) dan belum dipakai clip lain
            $best = null;
            foreach ($scenes as $key => ['f' => $f, 's' => $s]) {
                if (!$s['usable'] || isset($taken[$key])) {
                    continue;
                }
                $score = min($len, film_run_room($f, $s)) * 10 + $s['quality'];
                if (!$best || $score > $best[1]) {
                    $best = [$key, $score];
                }
            }
            $code = $best[0] ?? array_key_first($scenes);
        }
        $taken[$code] = true;
        ['f' => $f, 's' => $s] = $scenes[$code];
        $out[$mi] = film_run_from($clips, $ci[$f['fid']], $s['sid'], $len);
    }
    return $out;
}

/**
 * Area gambar tanpa bar hitam (letterbox / pillarbox) sebuah footage: cropdetect di beberapa titik, diambil kotak terluas
 * supaya adegan terang tidak ikut terpotong. [w, h, x, y] dalam piksel frame asli, atau null kalau tidak ada bar berarti.
 */
function film_cropdetect(string $file, float $dur, int $W, int $H): ?array
{
    $box = null;
    foreach ([0.15, 0.35, 0.55, 0.75, 0.9] as $p) {
        $out = (string) sh_out(sh_arg(FFMPEG) . ' -hide_banner -nostdin -ss ' . sprintf('%.2f', $dur * $p) . ' -i ' . sh_arg($file)
            . ' -frames:v 24 -an -vf cropdetect=limit=24:round=2:reset=0 -f null - 2>&1');
        if (!preg_match_all('/crop=(\d+):(\d+):(\d+):(\d+)/', $out, $m, PREG_SET_ORDER)) {
            continue;
        }
        [, $w, $h, $x, $y] = array_map('intval', end($m));
        if ($w < $W * 0.3 || $h < $H * 0.3) {
            continue; // frame (hampir) hitam semua: bukan ukuran bar
        }
        $box = $box ? [min($box[0], $x), min($box[1], $y), max($box[2], $x + $w), max($box[3], $y + $h)] : [$x, $y, $x + $w, $y + $h];
    }
    if (!$box) {
        return null;
    }
    [$x0, $y0, $x1, $y1] = $box;
    $w = ($x1 - $x0) - ($x1 - $x0) % 2;
    $h = ($y1 - $y0) - ($y1 - $y0) % 2;
    // Bar kurang dari 2% di tiap sisi diabaikan (bukan bar, cuma tepi gelap)
    return $w >= $W * 0.96 && $h >= $H * 0.96 ? null : [$w, $h, $x0, $y0];
}

/** Jenis bagian footage: dari analisa AI, atau ditebak dari catatan untuk analisa lama (sebelum ada kolom kind). */
function film_scene_kind(array $s): string
{
    if (!empty($s['kind'])) {
        return $s['kind'];
    }
    if ($s['usable']) {
        return 'scene';
    }
    $t = mb_strtolower(($s['note'] ?? '') . ' ' . ($s['description'] ?? ''));
    return match (true) {
        (bool) preg_match('/judul|title|logo film/u', $t) => 'title',
        (bool) preg_match('/production|produksi|studio|bumper|pictures|distribut/u', $t) => 'studio',
        (bool) preg_match('/kredit|credit/u', $t) => 'credits',
        (bool) preg_match('/hitam|black|fade/u', $t) => 'black',
        default => 'text',
    };
}

/**
 * Penutup ala trailer: judul film (kalau ada) atau logo production house terpanjang dari footage clip.
 * Mengembalikan [file, adegan] atau null.
 */
function film_end_card(array $clips): ?array
{
    $best = null;
    foreach ($clips as $f) {
        foreach ($f['scenes'] ?? [] as $s) {
            $k = film_scene_kind($s);
            if (!in_array($k, ['title', 'studio'], true) || $s['end'] - $s['start'] < 1.2) {
                continue;
            }
            $score = ($k === 'title' ? 100 : 0) + min(10, $s['end'] - $s['start']);
            if (!$best || $score > $best[2]) {
                $best = [$f, $s, $score];
            }
        }
    }
    return $best ? [$best[0], $best[1]] : null;
}

/** Rentang detik layak di sekitar adegan $s: adegan layak yang bersambung di file yang sama (berhenti di logo / judul / kredit). */
function film_usable_span(array $f, array $s): array
{
    $list = $f['scenes'] ?? [];
    $k = array_search($s['sid'], array_column($list, 'sid'), true);
    $lo = $s['start'];
    $hi = $s['end'];
    for ($j = $k - 1; $k !== false && $j >= 0 && $list[$j]['usable'] && $list[$j]['end'] >= $lo - 0.3; $j--) {
        $lo = $list[$j]['start'];
    }
    for ($j = $k + 1; $k !== false && $j < count($list) && $list[$j]['usable'] && $list[$j]['start'] <= $hi + 0.3; $j++) {
        $hi = $list[$j]['end'];
    }
    return [(float) $lo, (float) $hi];
}

/** Footage hook: hanya FILM_HOOK_DUR detik awal, disalin ke pustaka footage editor (OVERLAY_DIR, nama sha1) sebagai MP4 yang bisa diputar browser. */
function film_hook_footage(string $src, string $tmpDir, string $cancelFlag): array
{
    $tmp = "$tmpDir/hook.mp4";
    [$code, $tail] = run(sh_arg(FFMPEG) . ' -hide_banner -nostdin -y -loglevel error -i ' . sh_arg($src)
        . " -map 0:v:0 -map '0:a:0?' -vf " . sh_arg("scale='min(1920,iw)':'min(1920,ih)':force_original_aspect_ratio=decrease,scale=trunc(iw/2)*2:trunc(ih/2)*2")
        . ' -c:v libx264 -preset fast -crf 18 -pix_fmt yuv420p -c:a aac -b:a 192k -ar 48000 -movflags +faststart -t ' . FILM_HOOK_DUR . ' ' . sh_arg($tmp),
        fn() => null, $cancelFlag, 900);
    if ($code !== 0 || !is_file($tmp)) {
        throw new RuntimeException('Gagal menyiapkan footage hook: ' . error_from($tail));
    }
    $name = sha1_file($tmp) . '.mp4';
    if (!is_dir(OVERLAY_DIR)) {
        @mkdir(OVERLAY_DIR, 0777, true);
        @chmod(OVERLAY_DIR, 0777);
    }
    if (!is_file(OVERLAY_DIR . "/$name")) {
        rename($tmp, OVERLAY_DIR . "/$name");
        @chmod(OVERLAY_DIR . "/$name", 0666);
    }
    return [$name, (float) cprobe(OVERLAY_DIR . "/$name")['duration']];
}

function run_film_build(string $id, array $job, string $tmpDir, string $cancelFlag): void
{
    $c = read_campaign($job['campaign_id']);
    if (!$c) {
        throw new RuntimeException('Clip film tidak ditemukan.');
    }
    $set = film_settings_clean($c['film'] ?? []);
    $F = film_files($c);
    $main = $F['main'];
    if (!$main || ($main['status'] ?? '') !== 'done' || !is_file(cfile_media($c['id'], $main))) {
        throw new RuntimeException('Footage utama belum siap.');
    }
    $clips = array_values(array_filter($F['clip'], fn($f) => ($f['status'] ?? '') === 'done' && !empty($f['scenes']) && is_file(cfile_media($c['id'], $f))));
    if (!$clips) {
        throw new RuntimeException('Belum ada footage clip yang selesai dianalisa.');
    }
    $stage = fn(string $s, int $p) => update_job($id, ['status' => 'converting', 'stage' => $s, 'progress' => $p]);

    // 1. Momen + 2. visual per kalimat (AI)
    $moments = film_moments($c, $set, $main, $stage, $cancelFlag);
    if ($set['headline'] !== '') {
        foreach ($moments as $k => $m) {
            $moments[$k]['hook_text'] = $set['headline'];
        }
    }
    $broll = film_broll($moments, $clips, $main['lines'] ?? [], $set, $stage, $cancelFlag);
    $byFid = array_column($clips, null, 'fid');
    // Bar hitam di footage clip dipotong supaya tidak tampil di hasil (dicek sekali per file, disimpan di data file)
    $stage('Memeriksa bar hitam di footage clip…', 36);
    foreach ($byFid as $fid => $f) {
        if (!array_key_exists('crop', $f)) {
            $f['crop'] = film_cropdetect(cfile_media($c['id'], $f), (float) $f['duration'], (int) $f['width'], (int) $f['height']);
            update_cfile($c['id'], $fid, ['crop' => $f['crop']]);
            $byFid[$fid] = $f;
        }
    }

    // Kanvas mengikuti orientasi footage clip yang paling banyak (landscape 1920x1080 / portrait 1080x1920); fps terbanyak
    $land = $port = 0;
    $byFps = [];
    foreach ($byFid as $f) {
        if (($f['crop'][0] ?? $f['width']) >= ($f['crop'][1] ?? $f['height'])) {
            $land += $f['duration'];
        } else {
            $port += $f['duration'];
        }
        $byFps[(string) ($f['fps'] ?: 30)] = ($byFps[(string) ($f['fps'] ?: 30)] ?? 0) + $f['duration'];
    }
    [$W, $H] = $land >= $port ? [1920, 1080] : [1080, 1920];
    arsort($byFps);
    $fps = (float) array_key_first($byFps) ?: 30;
    $fps = $fps > 61 ? 60 : ($fps < 15 ? 30 : $fps);
    // Suara asli footage clip tidak dicampur ke video: dirakit jadi track terpisah (track Musik editor, volume bisa diatur di editor)
    $ambParts = [];

    // 3. Rakit tiap momen: visual potongan footage clip + suara footage utama (+ suara asli footage clip pelan)
    $parts = [];
    $total = array_sum(array_map(fn($m) => $m['end'] - $m['start'], $moments));
    $doneLen = 0;
    foreach ($moments as $mi => $m) {
        $segs = $broll[$mi];
        $inputs = '';
        $g = [];
        $cat = $acat = '';
        foreach ($segs as $n => $s) {
            $f = $byFid[$s['fid']];
            $inputs .= sprintf(' -ss %.3f -t %.3f -i %s', $s['start'], $s['len'] + 0.1, sh_arg(cfile_media($c['id'], $f)));
            [$fw, $fh] = $f['crop'] ? [$f['crop'][0], $f['crop'][1]] : [$f['width'], $f['height']];
            $crop = $f['crop'] ? sprintf('crop=%d:%d:%d:%d,', ...$f['crop']) : '';
            // Orientasi sama (mis. film 2,39:1 setelah bar hitam dipotong → kanvas 16:9): penuhi kanvas, sisi dipotong sedikit.
            // Background blur hanya untuk orientasi beda, supaya layout editor (1:1, 4:5, …) tidak menampilkan blur di dalam blur.
            $same = ($fw >= $fh) === ($W >= $H);
            $fit = $crop . ($same
                ? "scale=$W:$H:force_original_aspect_ratio=increase:flags=lanczos,crop=$W:$H"
                : "split[ca$n][cb$n];[ca$n]scale=$W:$H:force_original_aspect_ratio=increase,crop=$W:$H,boxblur=30:2[cg$n];"
                    . "[cb$n]scale=$W:$H:force_original_aspect_ratio=decrease:flags=lanczos[cf$n];[cg$n][cf$n]overlay=(W-w)/2:(H-h)/2");
            $g[] = "[$n:v]$fit,setsar=1,fps=$fps,format=yuv420p,tpad=stop_mode=clone:stop_duration=1,trim=0:{$s['len']},setpts=PTS-STARTPTS[v$n]";
            $cat .= "[v$n]";
            $fo = max(0, $s['len'] - 0.08);
            $g[] = !empty($f['audio'])
                ? "[$n:a]aformat=sample_rates=48000:channel_layouts=stereo,apad,atrim=0:{$s['len']},asetpts=PTS-STARTPTS,afade=t=in:d=0.04,afade=t=out:st=$fo:d=0.08[ax$n]"
                : "anullsrc=r=48000:cl=stereo,atrim=0:{$s['len']},asetpts=PTS-STARTPTS[ax$n]";
            $acat .= "[ax$n]";
        }
        $k = count($segs);
        $mlen = round($m['end'] - $m['start'], 3);
        $inputs .= sprintf(' -ss %.3f -t %.3f -i %s', $m['start'], $mlen, sh_arg(cfile_media($c['id'], $main)));
        $g[] = $cat . "concat=n=$k:v=1:a=0,trim=0:$mlen,setpts=PTS-STARTPTS[v]";
        $voice = !empty($main['audio'])
            ? "[$k:a]aformat=sample_rates=48000:channel_layouts=stereo,apad,atrim=0:$mlen,asetpts=PTS-STARTPTS"
            : "anullsrc=r=48000:cl=stereo,atrim=0:$mlen,asetpts=PTS-STARTPTS";
        $g[] = $voice . '[a]';
        $g[] = $acat . "concat=n=$k:v=0:a=1,apad,atrim=0:$mlen,asetpts=PTS-STARTPTS[amb]";
        $graph = "$tmpDir/graph_$mi.txt";
        file_put_contents($graph, implode(";\n", $g));
        $out = "$tmpDir/m$mi.mp4";
        $ok = false;
        $lastError = '';
        foreach (clip_encoders(24, 'max') as $enc) {
            $stage('Merakit clip ' . ($mi + 1) . '/' . count($moments) . ' (' . $k . ' potongan visual)…', 40);
            [$code, $tail] = run(sh_arg(FFMPEG) . ' -hide_banner -nostdin -y -loglevel error -nostats -progress pipe:1' . $inputs
                . ' -/filter_complex ' . sh_arg($graph) . " -map '[v]' -map '[a]' $enc -c:a aac -b:a 320k -ar 48000 -movflags +faststart " . sh_arg($out)
                . " -map '[amb]' -c:a pcm_s16le -ar 48000 " . sh_arg("$tmpDir/amb$mi.wav"),
                function (string $line) use ($id, $doneLen, $total) {
                    if (str_starts_with($line, 'out_time_us=')) {
                        update_job($id, ['progress' => round(min(99, 40 + 55 * ($doneLen + ((int) substr($line, 12)) / 1e6) / max(0.1, $total)), 1)]);
                    }
                }, $cancelFlag);
            clearstatcache();
            if ($ok = $code === 0 && is_file($out) && filesize($out) > 0) {
                break;
            }
            $lastError = error_from($tail);
        }
        if (!$ok) {
            throw new RuntimeException('Gagal merakit clip: ' . $lastError);
        }
        $parts[] = $out;
        $ambParts[] = "$tmpDir/amb$mi.wav";
        $doneLen += $mlen;
    }

    // Semua momen disambung jadi satu video sumber room; tiap momen = satu clip di analisa
    $aid = bin2hex(random_bytes(8));
    if (!is_dir(SOURCES_DIR)) {
        @mkdir(SOURCES_DIR, 0777, true);
        @chmod(SOURCES_DIR, 0777);
    }
    $src = source_file($aid);
    if (count($parts) === 1) {
        rename($parts[0], $src);
    } else {
        $list = "$tmpDir/list.txt";
        file_put_contents($list, implode("\n", array_map(fn($p) => "file '" . str_replace("'", "'\\''", $p) . "'", $parts)));
        [$code, $tail] = run(sh_arg(FFMPEG) . ' -hide_banner -nostdin -y -loglevel error -f concat -safe 0 -i ' . sh_arg($list)
            . ' -c copy -movflags +faststart ' . sh_arg($src), fn() => null, $cancelFlag, 600);
        if ($code !== 0 || !is_file($src)) {
            throw new RuntimeException('Gagal menyambung clip: ' . error_from($tail));
        }
    }
    @chmod($src, 0666);
    $info = cprobe($src);

    // Track suara footage clip (sepanjang video sumber, waktu sama) → folder musik editor (nama sha1, tidak masuk pustaka musik)
    $ambience = null;
    $ambList = "$tmpDir/amb.txt";
    file_put_contents($ambList, implode("\n", array_map(fn($p) => "file '" . str_replace("'", "'\\''", $p) . "'", $ambParts)));
    $ambOut = "$tmpDir/ambience.m4a";
    [$code] = run(sh_arg(FFMPEG) . ' -hide_banner -nostdin -y -loglevel error -f concat -safe 0 -i ' . sh_arg($ambList)
        . ' -c:a aac -b:a 192k ' . sh_arg($ambOut), fn() => null, $cancelFlag, 600);
    if ($code === 0 && is_file($ambOut)) {
        if (!is_dir(MUSIC_DIR)) {
            @mkdir(MUSIC_DIR, 0777, true);
            @chmod(MUSIC_DIR, 0777);
        }
        $af = sha1_file($ambOut) . '.m4a';
        rename($ambOut, MUSIC_DIR . "/$af");
        @chmod(MUSIC_DIR . "/$af", 0666);
        $ambience = ['file' => $af, 'dur' => round((float) cprobe(MUSIC_DIR . "/$af")['duration'], 3), 'vol' => $set['clip_on'] ? $set['clip_vol'] : 0];
    }

    // Footage hook → pustaka footage editor (dipasang di awal tiap clip lewat film_edit_extras)
    $hook = null;
    if ($F['hook'] && is_file(cfile_media($c['id'], $F['hook']))) {
        $stage('Menyiapkan footage hook…', 97);
        [$hf, $hd] = film_hook_footage(cfile_media($c['id'], $F['hook']), $tmpDir, $cancelFlag);
        $hook = ['file' => $hf, 'name' => $F['hook']['name'], 'dur' => round($hd, 3), 'vol' => $set['hook_on'] ? $set['hook_vol'] : 0];
    }

    $title = $moments[0]['title'] ?: $c['title'];
    $thumbRel = "previews/campaign/{$c['id']}/room_$aid.jpg";
    campaign_pub_dir($c['id']);
    cthumb($src, min(1.5, $info['duration'] / 2), DATA_DIR . '/' . $thumbRel, 640);
    $sid = bin2hex(random_bytes(8));
    write_job(['id' => $sid, 'kind' => 'source', 'analysis_id' => $aid, 'url' => '', 'title' => $title, 'thumbnail' => $thumbRel,
        'status' => 'done', 'stage' => 'Selesai', 'progress' => 100, 'created_at' => time(), 'updated_at' => time(), 'size' => filesize($src),
        'width' => $info['width'], 'height' => $info['height'], 'fps' => $info['fps'], 'duration' => $info['duration'], 'vcodec' => 'h264']);
    $clipsOut = [];
    $pos = 0.0;
    foreach ($moments as $m) {
        $len = $m['end'] - $m['start'];
        $clipsOut[] = ['start' => round($pos, 3), 'end' => round(min($info['duration'], $pos + $len), 3), 'title' => $m['title'] ?: $title,
            'hook' => $m['hook_text'], 'quote' => '', 'quote_translation' => '', 'transcript' => film_text($main['lines'] ?? [], $m['start'], $m['end']),
            'category' => 'Clip film', 'concept' => '', 'why' => 'Suara footage utama ' . gmdate('i:s', (int) $m['start']) . '–' . gmdate('i:s', (int) $m['end']) . ', visual disusun AI dari footage clip.',
            'on_screen_text' => $m['hook_text'], 'caption' => $m['caption'], 'hashtags' => $m['hashtags'], 'scores' => [], 'overall' => 0, 'replay' => 0];
        $pos += $len;
    }
    $an = [
        'id' => $aid,
        'video' => ['id' => $aid, 'url' => '', 'title' => $title, 'uploader' => 'Clip film · ' . $c['title'], 'duration' => round($info['duration'], 3),
            'thumbnail' => $thumbRel],
        'source' => 'film', 'style' => 'film', 'source_label' => 'Clip film dari footage lokal', 'language' => $set['lang'],
        'summary' => 'Clip film: ' . count($moments) . ' clip', 'campaign_id' => $c['id'], 'clips' => $clipsOut,
        // Diteruskan ke tiap item proyek → resep editor (footage hook, transisi, rasio)
        'film' => ['hook' => $hook, 'ambience' => $ambience, 'ratio' => $set['ratio'], 'bg' => $set['bg'], 'tr_sfx' => $set['tr_sfx']],
        'created_at' => time(),
    ];
    @mkdir(STORAGE_DIR . '/analyses', 0777, true);
    file_put_contents(STORAGE_DIR . "/analyses/$aid.json", json_encode($an, JSON_UNESCAPED_UNICODE));
    @chmod(STORAGE_DIR . "/analyses/$aid.json", 0666);
    write_job(['id' => $aid, 'kind' => 'analyze', 'url' => '', 'style' => 'film', 'title' => $title, 'thumbnail' => $thumbRel,
        'status' => 'done', 'stage' => 'Selesai', 'progress' => 100, 'created_at' => time(), 'updated_at' => time(), 'source_job' => $sid,
        'clip_count' => count($clipsOut), 'out_lang_used' => $set['lang'], 'campaign_id' => $c['id'], 'account_id' => (string) ($c['account_id'] ?? ''),
        'source_label' => $an['source_label']]);
    update_job($id, ['status' => 'done', 'stage' => 'Selesai', 'progress' => 100, 'analysis_id' => $aid, 'duration' => $info['duration'],
        'clips' => count($clipsOut)]);
}
