<?php
// Experiment produksi: pengaturan (tanggal mulai, kurs, saldo), catatan biaya Gemini per panggilan, dan antrian kirim clip
// ke Google Drive. Dimuat oleh config.php, jadi tersedia di api.php, worker.php & halaman.
//
// Biaya: setiap jawaban generateContent yang berhasil dicatat (token per jenis input / output) ke storage/usage/gemini-YYYY-MM.jsonl,
// lengkap dengan konteks (alur, job, analisa, proyek) supaya bisa dihitung modal per link podcast & per clip (modal.php).
//
// Drive: clip diunggah langsung ke Google Drive lewat rclone (drive_lib.php), ke "My Drive/<root>/hari-N/".

const EXPERIMENT_FILE = STORAGE_DIR . '/experiment.json';
const USAGE_DIR = STORAGE_DIR . '/usage';
const DRIVE_DIR = STORAGE_DIR . '/drive';
const DRIVE_QUEUE = DRIVE_DIR . '/queue';
const APP_TZ = 'Asia/Jakarta';

/* ---------------- Pengaturan experiment ---------------- */

function experiment_defaults(): array
{
    return [
        'start' => (new DateTime('now', new DateTimeZone(APP_TZ)))->format('Y-m-d'), // hari ke-1
        'rate' => 16500,        // kurs Rp per 1 USD (tagihan Gemini dalam USD)
        'topup' => 500000,      // saldo / kredit yang diisi (Rp)
        'fixed_month' => 0,     // biaya tetap per bulan di luar API (listrik, internet, dll), Rp — opsional
        'drive_auto' => false,  // kirim otomatis ke Drive setiap clip selesai render
        'drive_root' => 'bisaclip',   // folder di My Drive
    ];
}

function experiment_settings(): array
{
    $d = json_decode((string) @file_get_contents(EXPERIMENT_FILE), true);
    if (!is_array($d)) {
        // Pertama kali dibaca: tanggal mulai dikunci ke hari ini supaya hitungan hari ke-N tidak bergeser
        $d = experiment_defaults();
        experiment_save($d);
    }
    return $d + experiment_defaults();
}

function experiment_save(array $s): array
{
    $cur = is_file(EXPERIMENT_FILE) ? (json_decode((string) file_get_contents(EXPERIMENT_FILE), true) ?: []) : [];
    $s += $cur + experiment_defaults();
    $out = [
        'start' => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $s['start']) ? $s['start'] : experiment_defaults()['start'],
        'rate' => max(1, min(100000, (float) $s['rate'])),
        'topup' => max(0, min(1e11, (float) $s['topup'])),
        'fixed_month' => max(0, min(1e11, (float) $s['fixed_month'])),
        'drive_auto' => !empty($s['drive_auto']),
        'drive_root' => trim(preg_replace('#[\\\\:*?"<>|/]+|\.\.+#', '', (string) $s['drive_root']), ' ') ?: 'bisaclip',
    ];
    $tmp = EXPERIMENT_FILE . '.tmp' . getmypid();
    file_put_contents($tmp, json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
    @chmod($tmp, 0666);
    rename($tmp, EXPERIMENT_FILE);
    return $out;
}

/** Hari ke-N experiment untuk waktu $ts (hari ke-1 = tanggal mulai; sebelum tanggal mulai = 0). */
function experiment_day(int $ts, ?array $s = null): int
{
    $s ??= experiment_settings();
    $tz = new DateTimeZone(APP_TZ);
    $start = new DateTime($s['start'] . ' 00:00:00', $tz);
    $d = (new DateTime('@' . $ts))->setTimezone($tz)->setTime(0, 0);
    $n = (int) round(($d->getTimestamp() - $start->getTimestamp()) / 86400) + 1;
    return max(0, $n);
}

function experiment_start_ts(?array $s = null): int
{
    $s ??= experiment_settings();
    return (new DateTime($s['start'] . ' 00:00:00', new DateTimeZone(APP_TZ)))->getTimestamp();
}

/* ---------------- Biaya Gemini ---------------- */

/** Konteks panggilan Gemini berikutnya (alur, job, analisa, proyek, item) — diisi worker / api di awal proses. */
function usage_ctx(array $ctx = []): array
{
    static $cur = [];
    if ($ctx) {
        $cur = array_filter($ctx + $cur, fn($v) => $v !== null && $v !== '');
    }
    return $cur;
}

/**
 * Harga Gemini API (tier berbayar Standard), USD per 1 juta token, dari halaman harga resmi (dicek 1 Des 2026).
 * [input teks/gambar/video, input audio, output, input cache, output audio (model TTS)].
 * 3.8 / 3.6 Flash & TTS 3.8: harga perkenalan s.d. 31 Des 2026, naik 2× mulai 1 Jan 2027.
 * est = model tidak tercantum di halaman harga (3.7 / 3.5 Flash, flash-latest): diperkirakan sama dengan 3.8 Flash.
 */
function gemini_price(string $model, int $ts): array
{
    $m = strtolower(preg_replace('#^models/#', '', $model));
    $late = $ts >= (new DateTime('2027-01-01', new DateTimeZone('UTC')))->getTimestamp();
    $flash38 = $late ? [1.50, 1.50, 7.50, 0.15, 0] : [0.75, 0.75, 3.75, 0.075, 0];
    $table = [
        // urutan penting: yang lebih spesifik dulu
        ['gemini-3.8-flash-lite-tts', $late ? [1.00, 1.00, 0, 0, 12.00] : [0.50, 0.50, 0, 0, 6.00], false],
        ['gemini-3.8-flash-tts', $late ? [1.00, 1.00, 0, 0, 18.00] : [0.50, 0.50, 0, 0, 9.00], false],
        ['gemini-3.1-flash-tts', [1.00, 1.00, 0, 0, 20.00], false],
        ['gemini-2.5-flash-preview-tts', [0.50, 0.50, 0, 0, 10.00], true],
        ['gemini-3.1-flash-lite', [0.25, 0.50, 1.50, 0.025, 0], false],
        ['gemini-3.5-flash-lite', [0.30, 0.30, 2.50, 0.03, 0], false],
        ['gemini-2.5-flash', [0.30, 0.30, 2.50, 0.03, 0], false],   // dialihkan ke 3.5 Flash-Lite sejak 1 Des 2026
        ['gemini-3-flash-preview', [0.50, 1.00, 3.00, 0.05, 0], false],
        ['gemini-3.8-flash', $flash38, false],
        ['gemini-3.6-flash', $flash38, false],
        ['gemini-3.7-flash', $flash38, true],
        ['gemini-3.5-flash', $flash38, true],
        ['gemini-flash-latest', $flash38, true],
    ];
    foreach ($table as [$prefix, $p, $est]) {
        if (str_starts_with($m, $prefix)) {
            return ['in' => $p[0], 'audio' => $p[1], 'out' => $p[2], 'cache' => $p[3], 'out_audio' => $p[4], 'est' => $est];
        }
    }
    return ['in' => $flash38[0], 'audio' => $flash38[1], 'out' => $flash38[2], 'cache' => $flash38[3], 'out_audio' => 0, 'est' => true];
}

/** Catat pemakaian satu jawaban generateContent (dipanggil gemini_http & panggilan paralel brandkit). */
function usage_log_gemini(string $url, $res): void
{
    if (!is_array($res) || !is_array($u = $res['usageMetadata'] ?? null)) {
        return;
    }
    preg_match('#/models/([^:/]+):#', $url, $mm);
    $model = (string) ($res['modelVersion'] ?? ($mm[1] ?? 'unknown'));
    $by = fn(array $list) => array_reduce($list, function ($acc, $d) {
        $k = strtolower((string) ($d['modality'] ?? 'text'));
        $acc[$k] = ($acc[$k] ?? 0) + (int) ($d['tokenCount'] ?? 0);
        return $acc;
    }, []);
    $in = $by((array) ($u['promptTokensDetails'] ?? []));
    $out = $by((array) ($u['candidatesTokensDetails'] ?? []));
    $prompt = (int) ($u['promptTokenCount'] ?? 0);
    $rec = [
        't' => time(),
        'model' => $model,
        'in' => $prompt,
        'in_audio' => (int) ($in['audio'] ?? 0),
        'cached' => (int) ($u['cachedContentTokenCount'] ?? 0),
        // Output yang ditagih = jawaban + token "berpikir"
        'out' => (int) ($u['candidatesTokenCount'] ?? 0) + (int) ($u['thoughtsTokenCount'] ?? 0),
        'out_audio' => (int) ($out['audio'] ?? 0),
    ] + usage_ctx();
    $rec['usd'] = round(usage_cost($rec), 6);
    @mkdir(USAGE_DIR, 0777, true);
    $f = USAGE_DIR . '/gemini-' . date('Y-m', $rec['t']) . '.jsonl';
    @file_put_contents($f, json_encode($rec, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n", FILE_APPEND | LOCK_EX);
    @chmod($f, 0666);
}

/** Biaya USD satu catatan pemakaian. */
function usage_cost(array $r): float
{
    $p = gemini_price((string) $r['model'], (int) $r['t']);
    $cached = min((int) $r['in'], (int) ($r['cached'] ?? 0));
    $audio = min((int) $r['in'] - $cached, (int) ($r['in_audio'] ?? 0));
    $other = max(0, (int) $r['in'] - $cached - $audio);
    $outAudio = (int) ($r['out_audio'] ?? 0);
    $outText = max(0, (int) $r['out'] - $outAudio);
    return ($other * $p['in'] + $audio * $p['audio'] + $cached * $p['cache'] + $outText * $p['out']
        + $outAudio * ($p['out_audio'] ?: $p['out'])) / 1e6;
}

/**
 * Semua catatan pemakaian sejak $from (timestamp): laptop ini ('dev' => 'local') + data export laptop tim yang sudah diimport.
 * $dev = null: semua; 'local' / id laptop: hanya laptop itu.
 */
function usage_records(int $from, ?string $dev = null): array
{
    $rows = [];
    if ($dev === null || $dev === 'local') {
        foreach (glob(USAGE_DIR . '/gemini-*.jsonl') ?: [] as $f) {
            if (substr(basename($f, '.jsonl'), 7) < date('Y-m', $from)) {
                continue;
            }
            foreach (file($f, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
                $r = json_decode($line, true);
                if (is_array($r) && ($r['t'] ?? 0) >= $from) {
                    $rows[] = ['dev' => 'local'] + $r;
                }
            }
        }
    }
    foreach (modal_imports_data($dev) as $imp) {
        foreach ($imp['gemini'] as $r) {
            if (($r['t'] ?? 0) >= $from) {
                $rows[] = modal_import_ids(['dev' => $imp['device']['id']] + $r, $imp['device']['id']);
            }
        }
    }
    return $rows;
}

// Kirim ke Google Drive: lihat drive_lib.php
require_once __DIR__ . '/drive_lib.php';

/* ---------------- Catatan produksi (permanen) ---------------- */
// Setiap kejadian penting experiment ditulis ke storage/usage/production.jsonl (hanya ditambah, tidak pernah diubah / dihapus):
//   link   = link podcast selesai dianalisa       render = clip selesai dirender (termasuk render ulang)
//   used   = clip ditandai sudah upload / dibatalkan   drive = file clip terunggah ke Google Drive
// Laporan dihitung dari sini + catatan biaya Gemini, jadi tetap utuh walau job / room / file clip dihapus atau dirender ulang.

const PRODUCTION_LOG = USAGE_DIR . '/production.jsonl';

function production_log(array $ev): void
{
    @mkdir(USAGE_DIR, 0777, true);
    $ev = ['t' => (int) ($ev['t'] ?? time())] + $ev;
    @file_put_contents(PRODUCTION_LOG, json_encode($ev, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n", FILE_APPEND | LOCK_EX);
    @chmod(PRODUCTION_LOG, 0666);
}

/** Catatan produksi laptop ini + laptop tim yang diimport (lihat usage_records untuk $dev). */
function production_events(?string $dev = null, bool $localOnly = false): array
{
    $out = [];
    if ($dev === null || $dev === 'local') {
        foreach (@file(PRODUCTION_LOG, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            if (is_array($e = json_decode($line, true)) && !empty($e['type'])) {
                $out[] = ['dev' => 'local'] + $e;
            }
        }
    }
    if (!$localOnly) {
        foreach (modal_imports_data($dev) as $imp) {
            foreach ($imp['production'] as $e) {
                if (!empty($e['type'])) {
                    $out[] = modal_import_ids(['dev' => $imp['device']['id']] + $e, $imp['device']['id']);
                }
            }
        }
    }
    return $out;
}

/** Judul podcast (video sumber) sebuah analisa, dibaca saat kejadian dicatat. */
function production_podcast_title(string $aid): string
{
    $a = $aid !== '' ? json_decode((string) @file_get_contents(STORAGE_DIR . "/analyses/$aid.json"), true) : null;
    return (string) ($a['video']['title'] ?? '');
}

/** Waktu clip selesai dirender: waktu file hasilnya dibuat (updated_at bisa berubah lagi, mis. saat diganti render baru). */
function clip_done_ts(array $job): int
{
    $f = DOWNLOAD_DIR . '/' . basename((string) ($job['file'] ?? ''));
    return ($job['file'] ?? '') !== '' && is_file($f) ? (int) filemtime($f) : (int) ($job['updated_at'] ?? time());
}

/** Catat render clip yang selesai (dipanggil clip.php). */
function production_log_render(array $job, ?int $t = null): void
{
    $aid = (string) ($job['analysis_id'] ?? '');
    production_log([
        't' => $t ?? time(), 'type' => 'render', 'job' => (string) $job['id'], 'project' => (string) ($job['project_id'] ?? ''),
        'item' => (string) ($job['item_id'] ?? ''), 'analysis' => $aid, 'title' => (string) ($job['title'] ?? ''),
        'podcast' => production_podcast_title($aid),
        'dur' => isset($job['start'], $job['end']) ? round((float) $job['end'] - (float) $job['start'], 1) : null,
        'file' => (string) ($job['file'] ?? ''), 'size' => (int) ($job['size'] ?? 0),
    ]);
}

/**
 * Sekali saja: masukkan data yang terjadi sebelum catatan produksi ada (job, proyek, antrian Drive sejak tanggal mulai),
 * dan bekukan perkiraan biaya analisa yang belum punya catatan biaya ke catatan Gemini (supaya tidak bergantung file analisa).
 */
function production_backfill(): void
{
    $flag = USAGE_DIR . '/.backfill-v1';
    if (is_file($flag)) {
        return;
    }
    @mkdir(USAGE_DIR, 0777, true);
    @file_put_contents($flag, (string) time());
    @chmod($flag, 0666);
    $from = experiment_start_ts();
    $links = [];
    foreach (glob(JOBS_DIR . '/*.json') ?: [] as $f) {
        $j = json_decode((string) @file_get_contents($f), true);
        if (!is_array($j) || ($j['status'] ?? '') !== 'done') {
            continue;
        }
        if (($j['kind'] ?? '') === 'analyze' && ($j['created_at'] ?? 0) >= $from) {
            $links[$j['id']] = (int) $j['created_at'];
            production_log(['t' => (int) $j['created_at'], 'type' => 'link', 'analysis' => (string) $j['id'],
                'title' => (string) ($j['title'] ?? '') ?: production_podcast_title((string) $j['id']), 'url' => (string) ($j['url'] ?? ''),
                'clips' => (int) ($j['clip_count'] ?? 0)]);
        } elseif (($j['mode'] ?? '') === 'clip' && !empty($j['file']) && ($ts = clip_done_ts($j)) >= $from) {
            production_log_render($j, $ts);
        }
    }
    foreach (glob(STORAGE_DIR . '/projects/*.json') ?: [] as $f) {
        $p = json_decode((string) @file_get_contents($f), true);
        foreach ((array) ($p['items'] ?? []) as $it) {
            if (!empty($it['uploaded'])) {
                production_log(['t' => (int) ($it['uploaded_at'] ?? time()), 'type' => 'used', 'project' => basename($f, '.json'),
                    'item' => (string) $it['iid'], 'date' => (string) $it['uploaded']]);
            }
        }
    }
    foreach (glob(DRIVE_QUEUE . '/*.json') ?: [] as $f) {
        $t = json_decode((string) @file_get_contents($f), true);
        if (is_array($t) && ($t['status'] ?? '') === 'done' && !isset($t['dest_abs'])) {
            production_log(['t' => (int) ($t['done_at'] ?? time()), 'type' => 'drive', 'job' => (string) $t['job'], 'project' => (string) ($t['project'] ?? ''),
                'ticket' => (string) $t['id'], 'dest' => (string) $t['dest']]);
        }
    }
    // Perkiraan biaya analisa sebelum pencatatan biaya aktif (lihat catatan kalibrasi di bawah)
    $logged = array_flip(array_filter(array_map(fn($r) => in_array($r['flow'] ?? '', ['analyze', 'analyze_more'], true) ? ($r['analysis'] ?? '') : '', usage_records($from, 'local'))));
    foreach ($links as $aid => $t) {
        $a = json_decode((string) @file_get_contents(STORAGE_DIR . "/analyses/$aid.json"), true);
        if (isset($logged[$aid]) || !is_array($a) || empty($a['tokens'])) {
            continue;
        }
        // Output ≈ panjang JSON hasil / 4 karakter per token; total token juga berisi token "berpikir" (harga output) yang tidak
        // tersimpan terpisah — dikalibrasi dari tagihan AI Studio analisa pertama (1 Des 2026: 22.150 token = ±Rp 538): ±25% sisa token.
        $out = (int) min($a['tokens'] * 0.6, strlen(json_encode([$a['clips'] ?? [], $a['summary'] ?? ''], JSON_UNESCAPED_UNICODE)) / 4);
        $out += (int) (((int) $a['tokens'] - $out) * 0.25);
        $in = (int) $a['tokens'] - $out;
        $r = ['t' => (int) ($a['created_at'] ?? $t), 'model' => (string) ($a['model'] ?? 'gemini-3.8-flash'), 'in' => $in,
            'in_audio' => ($a['source'] ?? '') !== 'subtitle' ? $in : 0, 'cached' => 0, 'out' => $out, 'out_audio' => 0,
            'flow' => 'analyze', 'analysis' => $aid, 'est' => true];
        $r['usd'] = round(usage_cost($r), 6);
        $f = USAGE_DIR . '/gemini-' . date('Y-m', $r['t']) . '.jsonl';
        @file_put_contents($f, json_encode($r, JSON_UNESCAPED_SLASHES) . "\n", FILE_APPEND | LOCK_EX);
        @chmod($f, 0666);
    }
}

/* ---------------- Laporan modal & produksi ---------------- */

/**
 * Laporan experiment sejak tanggal mulai, dari catatan permanen: biaya Gemini (USD & Rp), link podcast, clip yang dihasilkan,
 * clip dipakai & terunggah ke Drive — per hari ke-N, per podcast, per fitur & per clip, plus modal per link / clip dan proyeksi.
 */
function experiment_report(?string $dev = null): array
{
    production_backfill();
    $devName = modal_device_names();
    $s = experiment_settings();
    $from = experiment_start_ts($s);
    $now = time();
    $today = max(1, experiment_day($now, $s));
    $rate = (float) $s['rate'];
    $days = [];
    $day = function (int $n) use (&$days, $from) {
        $days[$n] ??= ['day' => $n, 'date' => (new DateTime('@' . ($from + ($n - 1) * 86400 + 7200)))->setTimezone(new DateTimeZone(APP_TZ))->format('Y-m-d'),
            'usd' => 0.0, 'links' => 0, 'clips' => 0, 'renders' => 0, 'drive' => 0, 'used' => 0];
        return $n;
    };
    for ($n = 1; $n <= $today; $n++) {
        $day($n);
    }
    $pods = [];
    $pod = function (string $aid) use (&$pods) {
        $pods[$aid] ??= ['dev' => explode(':', $aid, 2)[1] ?? null ? explode(':', $aid, 2)[0] : 'local', 'id' => $aid, 'title' => '', 'url' => '', 'day' => null, 'usd_analyze' => 0.0, 'usd_other' => 0.0, 'clips' => 0, 'renders' => 0, 'est' => false];
        return $aid;
    };

    // Kejadian produksi (dedupe: link per analisa, render per job, drive per tiket, dipakai = kejadian terakhir per clip)
    $clips = [];      // kunci proyek|item => data clip
    $jobClip = [];    // job render => kunci clip
    $projAn = [];     // proyek => analisa
    $seenRender = $seenLink = $seenDrive = [];
    $usedBy = [];
    $events = production_events($dev);
    $devStat = [];   // per laptop: clip, link, dipakai, biaya
    usort($events, fn($a, $b) => $a['t'] <=> $b['t']);
    foreach ($events as $e) {
        if ($e['t'] < $from) {
            continue;
        }
        $n = experiment_day((int) $e['t'], $s);
        if ($e['type'] === 'link' && !isset($seenLink[$e['analysis']])) {
            $seenLink[$e['analysis']] = true;
            $days[$day($n)]['links']++;
            $devStat[$e['dev']]['links'] = ($devStat[$e['dev']]['links'] ?? 0) + 1;
            $a = $pod((string) $e['analysis']);
            $pods[$a]['title'] = (string) ($e['title'] ?? '') ?: $pods[$a]['title'];
            $pods[$a]['url'] = (string) ($e['url'] ?? '');
            $pods[$a]['day'] = $n;
        } elseif ($e['type'] === 'render' && !isset($seenRender[$e['job']])) {
            $seenRender[$e['job']] = true;
            $days[$day($n)]['renders']++;
            $key = ($e['project'] ?? '') . '|' . (($e['item'] ?? '') ?: $e['job']);
            $aid = (string) ($e['analysis'] ?? '');
            if ($aid) {
                $projAn[$e['project'] ?? ''] = $aid;
                $pods[$pod($aid)]['renders']++;
                $pods[$aid]['title'] = $pods[$aid]['title'] ?: (string) ($e['podcast'] ?? '');
            }
            // Clip unik = satu item proyek (render ulang bukan clip baru), dihitung di hari render pertamanya
            if (!isset($clips[$key])) {
                $clips[$key] = ['dev' => (string) $e['dev'], 'project' => (string) ($e['project'] ?? ''), 'iid' => (string) ($e['item'] ?? ''), 'analysis' => $aid,
                    'day' => $n, 'ts' => (int) $e['t'], 'renders' => 0, 'jobs' => [], 'uploaded' => '', 'drive_done' => false];
                $days[$n]['clips']++;
                if ($aid) {
                    $pods[$aid]['clips']++;
                }
            }
            $clips[$key]['renders']++;
            $clips[$key]['jobs'][] = (string) $e['job'];
            $clips[$key]['title'] = (string) ($e['title'] ?? '') ?: ($clips[$key]['title'] ?? 'Clip');   // judul render terakhir
            $clips[$key]['podcast'] = (string) ($e['podcast'] ?? '') ?: ($clips[$key]['podcast'] ?? '');
            $clips[$key]['dur'] = $e['dur'] ?? ($clips[$key]['dur'] ?? null);
            $jobClip[$e['job']] = $key;
        } elseif ($e['type'] === 'used') {
            $usedBy[($e['project'] ?? '') . '|' . ($e['item'] ?? '')] = (string) ($e['date'] ?? '');
        } elseif ($e['type'] === 'drive' && !isset($seenDrive[$e['ticket'] ?? $e['job']])) {
            $seenDrive[$e['ticket'] ?? $e['job']] = true;
            $days[$day($n)]['drive']++;
            if (isset($jobClip[$e['job']])) {
                $clips[$jobClip[$e['job']]]['drive_done'] = true;
            }
        }
    }

    // Biaya Gemini
    $flows = [];
    $models = [];
    $total = 0.0;
    $est = false;
    foreach (usage_records($from, $dev) as $r) {
        $usd = (float) ($r['usd'] ?? usage_cost($r));
        $total += $usd;
        $devStat[$r['dev']]['usd'] = ($devStat[$r['dev']]['usd'] ?? 0) + $usd;
        $days[$day(experiment_day((int) $r['t'], $s))]['usd'] += $usd;
        $isEst = !empty($r['est']);
        $fl = (string) ($r['flow'] ?? 'lain') . ($isEst ? ' (perkiraan)' : '');
        $flows[$fl] ??= ['flow' => $fl, 'calls' => 0, 'usd' => 0.0, 'in' => 0, 'out' => 0];
        $flows[$fl]['calls']++;
        $flows[$fl]['usd'] += $usd;
        $flows[$fl]['in'] += (int) $r['in'];
        $flows[$fl]['out'] += (int) $r['out'];
        $m = (string) $r['model'];
        $models[$m] = ($models[$m] ?? 0) + $usd;
        $est = $est || $isEst || gemini_price($m, (int) $r['t'])['est'];
        $aid = (string) ($r['analysis'] ?? '') ?: ($projAn[$r['project'] ?? ''] ?? '');
        if ($aid) {
            $pod($aid);
            $pods[$aid]['est'] = $pods[$aid]['est'] || $isEst;
            if (in_array($r['flow'] ?? '', ['analyze', 'analyze_more'], true)) {
                $pods[$aid]['usd_analyze'] += $usd;
            } else {
                $pods[$aid]['usd_other'] += $usd;
            }
        }
    }
    foreach ($pods as &$p) {
        $p['usd'] = $p['usd_analyze'] + $p['usd_other'];
        $p['idr'] = $p['usd'] * $rate;
        $p['idr_per_clip'] = $p['clips'] ? $p['idr'] / $p['clips'] : null;
    }
    unset($p);

    // Rekap clip: status dipakai dari catatan, status Drive dari catatan + antrian yang sedang berjalan
    $drv = drive_status_by_job();
    $clipRows = [];
    $used = 0;
    foreach ($clips as $key => $c) {
        $dv = $c['drive_done'] ? 'done' : 'none';
        foreach ($c['jobs'] as $jid) {
            $st = $drv[$jid] ?? null;
            if ($dv !== 'done' && $st) {
                $dv = $st['uploaded'] ? 'done' : ($st['pending'] ? 'pending' : ($st['error'] ? 'error' : $dv));
            }
        }
        $up = $usedBy[$key] ?? '';
        if ($up !== '') {
            $used++;
            $devStat[$c['dev']]['used'] = ($devStat[$c['dev']]['used'] ?? 0) + 1;
            $ud = experiment_day((new DateTime($up . ' 12:00:00', new DateTimeZone(APP_TZ)))->getTimestamp(), $s);
            if ($ud >= 1) {
                $days[$day($ud)]['used']++;
            }
        }
        $aid = $c['analysis'];
        $devStat[$c['dev']]['clips'] = ($devStat[$c['dev']]['clips'] ?? 0) + 1;
        $clipRows[] = [
            'dev' => $c['dev'], 'by' => $devName[$c['dev']] ?? $c['dev'], 'project' => $c['project'], 'iid' => $c['iid'], 'title' => $c['title'] ?? 'Clip',
            'podcast' => $c['podcast'] ?: ($aid ? ($pods[$aid]['title'] ?? '') : ''), 'analysis' => $aid,
            'day' => $c['day'], 'ts' => $c['ts'], 'dur' => $c['dur'] ?? null, 'renders' => $c['renders'],
            'idr' => $aid ? ($pods[$aid]['idr_per_clip'] ?? null) : null, 'drive' => $dv, 'uploaded' => $up,
        ];
    }
    usort($clipRows, fn($a, $b) => $b['ts'] <=> $a['ts']);

    ksort($days);
    $sum = fn(string $k) => array_sum(array_column($days, $k));
    $links = $sum('links');
    $nClips = $sum('clips');
    $elapsed = $today;   // hari berjalan (termasuk hari ini)
    $fixed = (float) $s['fixed_month'] / 30 * $elapsed;   // Rp
    $idr = $total * $rate;
    $perDay = $idr / $elapsed;
    $clipsPerDay = $nClips / $elapsed;
    $balance = (float) $s['topup'] - $idr;
    $pods = array_values(array_filter($pods, fn($p) => $p['day'] !== null || $p['usd'] > 0));
    usort($pods, fn($a, $b) => ($b['day'] ?? 0) <=> ($a['day'] ?? 0));
    usort($flows, fn($a, $b) => $b['usd'] <=> $a['usd']);
    arsort($models);
    return [
        'today' => $today,
        'dev' => $dev,
        // Laptop yang datanya ikut dihitung (laptop ini + data export tim yang sudah diimport)
        'devices' => array_values(array_map(fn($id) => ['id' => $id, 'name' => $devName[$id], 'clips' => $devStat[$id]['clips'] ?? 0,
            'links' => $devStat[$id]['links'] ?? 0, 'used' => $devStat[$id]['used'] ?? 0, 'idr' => ($devStat[$id]['usd'] ?? 0) * $rate,
            'idr_per_clip' => !empty($devStat[$id]['clips']) ? ($devStat[$id]['usd'] ?? 0) * $rate / $devStat[$id]['clips'] : null,
            'exported_at' => $id === 'local' ? null : (modal_imports_data($id)[0]['exported_at'] ?? null)], array_keys($devName))),
        'days' => array_values(array_map(fn($d) => $d + ['idr' => $d['usd'] * $rate], $days)),
        'podcasts' => $pods,
        'clips' => $clipRows,
        'flows' => array_values(array_map(fn($f) => $f + ['idr' => $f['usd'] * $rate], $flows)),
        'models' => array_map(fn($u) => ['usd' => $u, 'idr' => $u * $rate], $models),
        'estimated' => $est,
        'total' => [
            'usd' => $total, 'idr' => $idr, 'links' => $links, 'clips' => $nClips, 'renders' => $sum('renders'), 'drive' => $sum('drive'),
            'idr_per_link' => $links ? $idr / $links : null,
            'idr_per_clip' => $nClips ? $idr / $nClips : null,
            'fixed_idr' => $fixed,
            'idr_per_clip_all' => $nClips ? ($idr + $fixed) / $nClips : null,
            // Clip dipakai = sudah ditandai diupload; modal per clip dipakai = semua biaya dibagi clip yang benar-benar terpakai
            'used' => $used,
            'idr_per_used' => $used ? ($idr + $fixed) / $used : null,
            'clips_drive' => count(array_filter($clipRows, fn($c) => $c['drive'] === 'done')),
            'clips_per_day' => $clipsPerDay,
            'links_per_day' => $links / $elapsed,
            'balance_idr' => $balance,
            'days_left' => $perDay > 0 ? $balance / $perDay : null,
            'month_clips' => $clipsPerDay * 30,
            'month_idr' => $perDay * 30 + (float) $s['fixed_month'],
        ],
        // 3.8 / 3.6 Flash & TTS 3.8 naik 2× mulai 1 Jan 2027
        'price_change' => $now < (new DateTime('2027-01-01', new DateTimeZone('UTC')))->getTimestamp(),
    ];
}

/* ---------------- Kunci halaman Modal & produksi ---------------- */
// Hanya laptop pemilik yang bebas membuka; laptop lain (tim) harus memasukkan sandi. Yang disimpan hanya hash bcrypt.
const MODAL_PASS_HASH = '$2y$12$IwxiRG7b5fk/B0LJjc1vZe6zQppBGz/dAKPoxdy/TvNiEnc7/idFe';

/** Penanda laptop pemilik: storage/owner.key berisi sidik laptop ini (tidak ikut git; disalin ke laptop lain pun tidak berlaku). */
function modal_device_sig(): string
{
    return hash('sha256', 'bisaclip-owner|' . php_uname('n') . '|' . APP_DIR);
}

function modal_is_owner(): bool
{
    return trim((string) @file_get_contents(STORAGE_DIR . '/owner.key')) === modal_device_sig();
}

function modal_cookie_value(): string
{
    $f = STORAGE_DIR . '/.modal_secret';
    $sec = (string) @file_get_contents($f);
    if (strlen($sec) < 32) {
        $sec = bin2hex(random_bytes(32));
        @file_put_contents($f, $sec);
        @chmod($f, 0666);
    }
    return hash_hmac('sha256', 'modal-unlock|' . MODAL_PASS_HASH, $sec);
}

function modal_unlocked(): bool
{
    return modal_is_owner() || hash_equals(modal_cookie_value(), (string) ($_COOKIE['bc_modal'] ?? ''));
}

/** Cek sandi; benar = cookie buka kunci (1 tahun) di browser ini. */
function modal_unlock(string $pass): bool
{
    if (!password_verify($pass, MODAL_PASS_HASH)) {
        return false;
    }
    setcookie('bc_modal', modal_cookie_value(), ['expires' => time() + 365 * 86400, 'path' => '/', 'httponly' => true, 'samesite' => 'Strict']);
    return true;
}

/* ---------------- Export & import data modal (laptop tim) ---------------- */
// Laptop tim mengekspor catatan biaya Gemini + catatan produksinya jadi satu file JSON (Pengaturan → Export data modal).
// Pemilik mengimport file-file itu di halaman Modal & produksi; data per laptop disimpan di storage/usage/imports/<id laptop>.json
// dan digabung tanpa duplikat (import ulang file yang lebih baru hanya menambah catatan yang belum ada).

const MODAL_IMPORT_DIR = USAGE_DIR . '/imports';

/** Identitas laptop ini untuk file export: id acak permanen + nama (bisa diganti saat export). */
function modal_device(?string $name = null): array
{
    $f = STORAGE_DIR . '/device.json';
    $d = json_decode((string) @file_get_contents($f), true);
    if (!is_array($d) || !preg_match('/^[a-f0-9]{12}$/', (string) ($d['id'] ?? ''))) {
        $d = ['id' => bin2hex(random_bytes(6)), 'name' => preg_replace('/\.local$/', '', php_uname('n')) ?: 'Laptop'];
    }
    if ($name !== null && ($name = trim(mb_substr(preg_replace('/[\x00-\x1f]+/u', ' ', $name), 0, 40))) !== '') {
        $d['name'] = $name;
    }
    @file_put_contents($f, json_encode($d, JSON_UNESCAPED_UNICODE));
    @chmod($f, 0666);
    return $d;
}

/** Bulan (YYYY-MM, WIB) sebuah waktu. */
function modal_month(int $ts): string
{
    return (new DateTime('@' . $ts))->setTimezone(new DateTimeZone(APP_TZ))->format('Y-m');
}

/** Isi file export laptop ini: catatan biaya Gemini & catatan produksi, semua atau satu bulan ($month = YYYY-MM). */
function modal_export(?string $name = null, ?string $month = null): array
{
    production_backfill();
    $gem = [];
    foreach (glob(USAGE_DIR . '/gemini-*.jsonl') ?: [] as $f) {
        foreach (file($f, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            if (is_array($r = json_decode($line, true))) {
                $gem[] = $r;
            }
        }
    }
    $prod = array_map(fn($e) => array_diff_key($e, ['dev' => 1]), production_events('local', true));
    // Daftar bulan yang punya data (untuk pilihan di halaman export)
    $months = [];
    foreach (array_merge($gem, $prod) as $r) {
        $m = modal_month((int) ($r['t'] ?? 0));
        $months[$m] = ($months[$m] ?? 0) + 1;
    }
    krsort($months);
    if ($month !== null && preg_match('/^\d{4}-\d{2}$/', $month)) {
        $in = fn($r) => modal_month((int) ($r['t'] ?? 0)) === $month;
        $gem = array_values(array_filter($gem, $in));
        $prod = array_values(array_filter($prod, $in));
    } else {
        $month = null;
    }
    $ts = array_merge(array_column($gem, 't'), array_column($prod, 't'));
    return ['format' => 'bisaclip-modal', 'v' => 1, 'device' => modal_device($name), 'exported_at' => time(), 'month' => $month, 'months' => $months,
        'range' => $ts ? [min($ts), max($ts)] : null, 'settings' => experiment_settings(), 'gemini' => $gem, 'production' => $prod];
}

/** Simpan satu file export (sudah di-decode). Hasil: ringkasan untuk ditampilkan. Melempar RuntimeException kalau bukan file export. */
function modal_import(array $x): array
{
    if (($x['format'] ?? '') !== 'bisaclip-modal' || !is_array($x['gemini'] ?? null) || !is_array($x['production'] ?? null)
        || !preg_match('/^[a-f0-9]{12}$/', (string) ($x['device']['id'] ?? ''))) {
        throw new RuntimeException('Bukan file export data modal BisaClip.');
    }
    $id = $x['device']['id'];
    $name = trim(mb_substr((string) ($x['device']['name'] ?? ''), 0, 40)) ?: 'Laptop ' . substr($id, 0, 4);
    if ($id === modal_device()['id']) {
        return ['name' => $name, 'own' => true, 'added' => 0];
    }
    @mkdir(MODAL_IMPORT_DIR, 0777, true);
    $f = MODAL_IMPORT_DIR . "/$id.json";
    $cur = json_decode((string) @file_get_contents($f), true) ?: ['gemini' => [], 'production' => [], 'files' => 0];
    $added = 0;
    $merge = function (array $have, array $new) use (&$added) {
        $seen = array_flip(array_map(fn($r) => md5(json_encode($r)), $have));
        foreach ($new as $r) {
            if (is_array($r) && isset($r['t']) && !isset($seen[$k = md5(json_encode($r))])) {
                $have[] = $r;
                $seen[$k] = true;
                $added++;
            }
        }
        return $have;
    };
    $out = [
        'device' => ['id' => $id, 'name' => $name],
        'exported_at' => max((int) ($cur['exported_at'] ?? 0), (int) ($x['exported_at'] ?? 0)),
        'imported_at' => time(),
        'files' => (int) $cur['files'] + 1,
        'gemini' => $merge($cur['gemini'], $x['gemini']),
        'production' => $merge($cur['production'], $x['production']),
    ];
    file_put_contents($f, json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    @chmod($f, 0666);
    return ['name' => $name, 'own' => false, 'added' => $added, 'gemini' => count($x['gemini']), 'production' => count($x['production'])];
}

/** Data import per laptop ($dev = null: semua; 'local': tidak ada; id: laptop itu saja). */
function modal_imports_data(?string $dev = null): array
{
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        foreach (glob(MODAL_IMPORT_DIR . '/*.json') ?: [] as $f) {
            if (is_array($d = json_decode((string) file_get_contents($f), true)) && !empty($d['device']['id'])) {
                $cache[$d['device']['id']] = $d;
            }
        }
    }
    if ($dev === 'local') {
        return [];
    }
    return $dev === null ? array_values($cache) : (isset($cache[$dev]) ? [$cache[$dev]] : []);
}

/** id laptop => nama, laptop ini dulu. */
function modal_device_names(): array
{
    $out = ['local' => 'Laptop ini (' . modal_device()['name'] . ')'];
    foreach (modal_imports_data() as $d) {
        $out[$d['device']['id']] = $d['device']['name'];
    }
    return $out;
}

/** Ringkasan data import untuk dialog Data tim. */
function modal_imports_list(): array
{
    return array_map(fn($d) => ['id' => $d['device']['id'], 'name' => $d['device']['name'], 'exported_at' => $d['exported_at'] ?? 0,
        'imported_at' => $d['imported_at'] ?? 0, 'files' => $d['files'] ?? 1, 'gemini' => count($d['gemini']), 'production' => count($d['production'])],
        modal_imports_data());
}

/** id job / proyek / analisa / tiket dari laptop lain diberi awalan id laptop supaya tidak tercampur dengan laptop ini. */
function modal_import_ids(array $r, string $dev): array
{
    foreach (['job', 'project', 'analysis', 'ticket'] as $k) {
        if (isset($r[$k]) && $r[$k] !== '' && $r[$k] !== null) {
            $r[$k] = $dev . ':' . $r[$k];
        }
    }
    return $r;
}
