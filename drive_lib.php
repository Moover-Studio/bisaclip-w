<?php
// Kirim clip ke Google Drive — diunggah langsung oleh BisaClip lewat rclone (tools/rclone, dipasang install/rclone-mac.sh),
// tanpa aplikasi Google Drive for desktop. Dimuat lewat usage_lib.php (config.php).
//
// - Akun: tombol "Hubungkan Google Drive" menjalankan `rclone config create` (izin drive.file: rclone hanya bisa melihat file
//   yang dibuatnya sendiri), user login Google sekali di browser, token disimpan di storage/drive/rclone.conf.
// - Antrian: storage/drive/queue/<id>.json per file clip (pending → done / error). Pengunggah: tools/drive_upload.php,
//   dijalankan di latar setiap ada antrian baru; tujuan "My Drive/<root>/hari-N/<nama file>".
// - Link folder: ID folder <root> dibaca dari Drive setelah terhubung → https://drive.google.com/drive/folders/<id>.

define('RCLONE_BIN', APP_DIR . '/tools/rclone' . (IS_WIN ? '.exe' : '')); // Windows: tools/rclone.exe (dipasang install/setup-windows.ps1)
const RCLONE_CONF = DRIVE_DIR . '/rclone.conf';
const DRIVE_REMOTE = 'bisaclip';
const DRIVE_REMOTE_INFO = DRIVE_DIR . '/remote.json';

/** Perintah rclone siap dijalankan (argumen di-escape, config milik BisaClip). */
function drive_rclone(array $args): string
{
    // HOME & cache di storage/: Apache (user daemon) tidak punya home yang bisa ditulis
    return 'HOME=' . sh_arg(STORAGE_DIR) . ' RCLONE_CACHE_DIR=' . sh_arg(STORAGE_DIR . '/cache/rclone') . ' ' . sh_arg(RCLONE_BIN) . ' ' . implode(' ', array_map('sh_arg', $args)) . ' --config ' . sh_arg(RCLONE_CONF);
}

function drive_remote_ready(): bool
{
    $c = (string) @file_get_contents(RCLONE_CONF);
    return is_file(RCLONE_BIN) && str_contains($c, '[' . DRIVE_REMOTE . ']') && str_contains($c, 'token =');
}

function drive_write_json(string $path, array $data): void
{
    @mkdir(dirname($path), 0777, true);
    $tmp = $path . '.tmp' . getmypid();
    file_put_contents($tmp, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
    @chmod($tmp, 0666);
    rename($tmp, $path);
}

/** Pesan error rclone yang mudah dipahami. */
function drive_error_text(string $out): string
{
    if (preg_match('/invalid_grant|token expired|couldn\'t fetch token|unauthorized_client|401/i', $out)) {
        return 'Login Google Drive kedaluwarsa. Klik "Hubungkan Google Drive" lagi.';
    }
    if (preg_match('/storageQuotaExceeded|quota/i', $out)) {
        return 'Penyimpanan Google Drive penuh.';
    }
    if (function_exists('is_net_error') && is_net_error($out) || preg_match('/no such host|dial tcp|i\/o timeout|connection (reset|refused)/i', $out)) {
        return NET_ERROR_MSG;
    }
    $lines = array_values(array_filter(array_map('trim', explode("\n", $out))));
    $last = (string) end($lines);
    return 'Upload gagal: ' . mb_substr(preg_replace('/^\S+ \S+ (ERROR|NOTICE)\s*:\s*/', '', $last) ?: 'kesalahan tidak diketahui', 0, 160);
}

/* ---------------- Akun (hubungkan sekali) ---------------- */

/**
 * Mulai login Google Drive: rclone membuka server lokal di 127.0.0.1:53682 & menunggu izin dari browser.
 * Mengembalikan link login yang dibuka user di browser (di Mac yang sama).
 */
function drive_connect_start(): string
{
    if (!is_file(RCLONE_BIN)) {
        throw new RuntimeException('rclone belum terpasang. Jalankan di Terminal: bash install/rclone-mac.sh');
    }
    @mkdir(DRIVE_DIR, 0777, true);
    drive_connect_stop();
    $log = DRIVE_DIR . '/connect.log';
    @file_put_contents($log, '');
    @chmod($log, 0666);
    // Remote lama (mis. token kedaluwarsa) dihapus dulu supaya config create membuat yang baru
    if (is_file(RCLONE_CONF)) {
        sh_exec(drive_rclone(['config', 'delete', DRIVE_REMOTE]) . ' 2>/dev/null');
    }
    // Client ID Google milik sendiri (disarankan: client ID bawaan rclone sedang dipensiunkan Google) — lihat drive_client()
    $cl = drive_client();
    $extra = $cl ? ['client_id=' . $cl['id'], 'client_secret=' . $cl['secret']] : [];
    $cmd = drive_rclone(['config', 'create', DRIVE_REMOTE, 'drive', 'scope=drive.file', ...$extra])
        . ' < /dev/null > ' . sh_arg($log) . ' 2>&1 & echo $!';
    $pid = (int) trim((string) sh_out($cmd));
    @file_put_contents(DRIVE_DIR . '/connect.pid', (string) $pid);
    @chmod(DRIVE_DIR . '/connect.pid', 0666);
    for ($i = 0; $i < 40; $i++) {
        usleep(250000);
        if (preg_match('#http://127\.0\.0\.1:53682/auth\?state=[A-Za-z0-9_-]+#', (string) @file_get_contents($log), $m)) {
            return $m[0];
        }
    }
    throw new RuntimeException('Login Google Drive tidak bisa dimulai. ' . mb_substr(trim((string) @file_get_contents($log)), -200));
}

/**
 * OAuth client ID & secret Google Cloud milik sendiri (jenis "Desktop app", Google Drive API aktif). Kosong = client bawaan rclone,
 * yang menurut rclone v1.76 sedang dipensiunkan Google dan bisa berhenti bekerja. Disimpan di storage/drive/client.json.
 */
function drive_client(?array $set = null): ?array
{
    $f = DRIVE_DIR . '/client.json';
    if ($set !== null) {
        $id = trim((string) ($set['id'] ?? ''));
        $secret = trim((string) ($set['secret'] ?? ''));
        if ($id === '' && $secret === '') {
            @unlink($f);
            return null;
        }
        if (!preg_match('/^[\w.-]+\.apps\.googleusercontent\.com$/', $id) || !preg_match('/^[\w-]{10,}$/', $secret)) {
            throw new RuntimeException('Client ID harus berakhiran .apps.googleusercontent.com, dan client secret tidak boleh kosong.');
        }
        drive_write_json($f, ['id' => $id, 'secret' => $secret]);
        return ['id' => $id, 'secret' => $secret];
    }
    $c = json_decode((string) @file_get_contents($f), true);
    return !empty($c['id']) && !empty($c['secret']) ? $c : null;
}

/** Apakah akun yang terhubung masih memakai client ID bawaan rclone (berisiko berhenti). */
function drive_uses_shared_client(): bool
{
    $c = (string) @file_get_contents(RCLONE_CONF);
    return drive_remote_ready() && !preg_match('/^client_id[ \t]*=[ \t]*\S+/m', $c);
}

function drive_connect_stop(): void
{
    $pid = (int) @file_get_contents(DRIVE_DIR . '/connect.pid');
    if ($pid > 1 && function_exists('posix_kill') ? @posix_kill($pid, 0) : false) {
        @posix_kill($pid, 15);
    }
    @unlink(DRIVE_DIR . '/connect.pid');
}

function drive_connecting(): bool
{
    $pid = (int) @file_get_contents(DRIVE_DIR . '/connect.pid');
    return $pid > 1 && function_exists('posix_kill') && @posix_kill($pid, 0);
}

/** Setelah login: pastikan folder experiment ada, simpan ID folder & email akun (untuk link & tampilan). */
function drive_finalize(bool $force = false): array
{
    $info = json_decode((string) @file_get_contents(DRIVE_REMOTE_INFO), true) ?: [];
    $root = experiment_settings()['drive_root'];
    if (!drive_remote_ready() || (!$force && ($info['root'] ?? '') === $root && !empty($info['folder_id']))) {
        return $info;
    }
    sh_exec(drive_rclone(['mkdir', DRIVE_REMOTE . ':' . $root]) . ' 2>&1', $o1, $c1);
    $dirs = json_decode((string) sh_out(drive_rclone(['lsjson', DRIVE_REMOTE . ':', '--dirs-only']) . ' 2>/dev/null'), true) ?: [];
    $id = '';
    foreach ($dirs as $d) {
        if (($d['Name'] ?? '') === $root) {
            $id = (string) ($d['ID'] ?? '');
        }
    }
    $user = json_decode((string) sh_out(drive_rclone(['config', 'userinfo', DRIVE_REMOTE . ':', '--json']) . ' 2>/dev/null'), true) ?: [];
    $info = ['root' => $root, 'folder_id' => $id, 'email' => (string) ($user['Email'] ?? $info['email'] ?? ''),
        'name' => (string) ($user['Name'] ?? ''), 'at' => time()] + ($c1 ? ['error' => drive_error_text(implode("\n", $o1))] : []);
    drive_write_json(DRIVE_REMOTE_INFO, $info);
    return $info;
}

function drive_disconnect(): void
{
    drive_connect_stop();
    @unlink(RCLONE_CONF);
    @unlink(DRIVE_REMOTE_INFO);
}

/* ---------------- Antrian & pengunggah ---------------- */

/** File hasil render sebuah job clip: [[varian, nama file]] (varian '' = utama, 'musik' = versi dengan musik). */
function drive_job_files(array $job): array
{
    $files = [];
    if (($job['status'] ?? '') === 'done' && !empty($job['file']) && is_file(DOWNLOAD_DIR . '/' . $job['file'])) {
        $files[] = ['', $job['file']];
    }
    if (!empty($job['file_music']) && $job['file_music'] !== ($job['file'] ?? '') && is_file(DOWNLOAD_DIR . '/' . $job['file_music'])) {
        $files[] = ['musik', $job['file_music']];
    }
    return $files;
}

function drive_ticket_id(string $jobId, string $variant): string
{
    return substr(sha1($jobId . '|' . $variant), 0, 16);
}

/**
 * Masukkan clip hasil render ke antrian Drive (sekali per file; yang sudah terunggah tidak dikirim ulang kecuali $again),
 * lalu jalankan pengunggah. Folder: <root>/hari-N/ (N = hari experiment saat clip selesai dirender). Hasil: jumlah file diantrikan.
 */
function drive_enqueue(array $job, bool $again = false): int
{
    $s = experiment_settings();
    @mkdir(DRIVE_QUEUE, 0777, true);
    $n = 0;
    $ts = clip_done_ts($job);
    foreach (drive_job_files($job) as [$variant, $file]) {
        $tid = drive_ticket_id((string) $job['id'], $variant);
        $path = DRIVE_QUEUE . "/$tid.json";
        $old = json_decode((string) @file_get_contents($path), true);
        if (is_array($old) && !$again && in_array($old['status'] ?? '', ['pending', 'done'], true)) {
            continue;
        }
        drive_write_json($path, [
            'id' => $tid,
            'job' => (string) $job['id'],
            'project' => (string) ($job['project_id'] ?? ''),
            'variant' => $variant,
            'src' => DOWNLOAD_DIR . '/' . $file,
            'dest' => $s['drive_root'] . '/hari-' . experiment_day($ts, $s) . '/' . $file,
            'status' => 'pending',
            'queued_at' => time(),
        ]);
        $n++;
    }
    if ($n) {
        drive_spawn_uploader();
    }
    return $n;
}

/** Jalankan pengunggah di latar (aman dipanggil berkali-kali: hanya satu yang berjalan, sisanya langsung keluar). */
function drive_spawn_uploader(): void
{
    if (!drive_remote_ready()) {
        return;
    }
    spawn_php([APP_DIR . '/tools/drive_upload.php'], DRIVE_DIR . '/upload.log');
}

/** Unggah satu file antrian. [ok, pesan error]. */
/**
 * Unggah satu file antrian. [ok, pesan error]. $onProgress(persen, byte terkirim/detik, sisa detik|null) dipanggil tiap ±1 detik
 * dari statistik rclone (--stats 1s satu baris, mis. "15.5 MiB / 85 MiB, 18%, 3.1 MiB/s, ETA 22s").
 */
function drive_upload_one(array $t, ?callable $onProgress = null): array
{
    if (!is_file((string) $t['src'])) {
        return [false, 'File clip sudah tidak ada di folder downloads.'];
    }
    $dest = trim(str_replace(['..', '\\'], ['', '/'], (string) $t['dest']), '/');
    $cmd = drive_rclone(['copyto', (string) $t['src'], DRIVE_REMOTE . ':' . $dest, '--retries', '3', '--low-level-retries', '10',
        '--drive-chunk-size', '8M', '--stats', '1s', '--stats-one-line', '--stats-log-level', 'NOTICE']);
    $out = [];
    $buf = '';
    $code = -1;
    $toBytes = function (string $v): float {
        preg_match('/([\d.]+)\s*([KMGT]?)i?B/', $v, $m);
        return (float) ($m[1] ?? 0) * (1024 ** (int) strpos(' KMGT', $m[2] ?: ' '));
    };
    $toSecs = function (string $eta): ?int {
        if (!preg_match_all('/(\d+)([hms])/', $eta, $mm, PREG_SET_ORDER)) {
            return null;
        }
        return array_sum(array_map(fn($x) => (int) $x[1] * ['h' => 3600, 'm' => 60, 's' => 1][$x[2]], $mm));
    };
    $feed = function (string $chunk) use (&$buf, &$out, $onProgress, $toBytes, $toSecs) {
        $buf .= $chunk;
        while (($i = strpos($buf, "\n")) !== false) {
            $line = substr($buf, 0, $i);
            $buf = substr($buf, $i + 1);
            $out[] = $line;
            if ($onProgress && preg_match('#([\d.]+ ?[KMGT]?i?B) / ([\d.]+ ?[KMGT]?i?B), (\d+)%, ([\d.]+ ?[KMGT]?i?B)/s, ETA (\S+)#', $line, $m)) {
                $onProgress((int) $m[3], $toBytes($m[4]), $toSecs($m[5]));
            }
        }
        $out = array_slice($out, -40);
    };
    if (IS_WIN) {
        // Windows: pipe proses tidak bisa di-select, output dibaca lewat file (win_run)
        [$code] = win_run($cmd, $feed, null, true);
        $out[] = $buf;
        return $code === 0 ? [true, null] : [false, drive_error_text(implode("\n", $out))];
    }
    $p = proc_open($cmd . ' 2>&1', [1 => ['pipe', 'w']], $pipes);
    if (!is_resource($p)) {
        return [false, 'rclone tidak bisa dijalankan.'];
    }
    stream_set_blocking($pipes[1], false);
    while (true) {
        $r = [$pipes[1]];
        $w = $e = null;
        if (@stream_select($r, $w, $e, 1) > 0) {
            $feed((string) fread($pipes[1], 8192));
        }
        $st = proc_get_status($p);
        if (!$st['running']) {
            $code = $st['exitcode'];
            $out[] = (string) stream_get_contents($pipes[1]);
            break;
        }
    }
    fclose($pipes[1]);
    proc_close($p);
    return $code === 0 ? [true, null] : [false, drive_error_text(implode("\n", $out))];
}

/** Progres pengunggah yang sedang berjalan (ditulis tools/drive_upload.php): total & selesai di putaran ini + file yang diunggah. */
function drive_run_info(): ?array
{
    $r = json_decode((string) @file_get_contents(DRIVE_DIR . '/run.json'), true);
    return is_array($r) ? $r : null;
}

/**
 * Tiket dari cara lama (disalin helper ke folder Google Drive for desktop, kolom dest_abs) yang belum pernah sampai cloud:
 * kembalikan ke antrian supaya diunggah langsung.
 */
function drive_migrate_tickets(): void
{
    foreach (glob(DRIVE_QUEUE . '/*.json') ?: [] as $f) {
        $t = json_decode((string) @file_get_contents($f), true);
        if (is_array($t) && isset($t['dest_abs']) && ($t['cloud'] ?? '') !== 'uploaded') {
            unset($t['dest_abs'], $t['cloud'], $t['cloud_error'], $t['cloud_at'], $t['account'], $t['error'], $t['done_at']);
            $t['status'] = 'pending';
            drive_write_json($f, $t);
        }
    }
}

/** Status Drive per job clip: job id => [done (sudah di Drive), pending (antri / sedang diunggah), error, dest]. */
function drive_status_by_job(): array
{
    $out = [];
    // File yang sedang diunggah: persen progresnya ikut di status job-nya
    $run = drive_run_info();
    $cur = !empty($run['running']) && ($run['at'] ?? 0) > time() - 120 ? ($run['current'] ?? null) : null;
    foreach (glob(DRIVE_QUEUE . '/*.json') ?: [] as $f) {
        $t = json_decode((string) @file_get_contents($f), true);
        if (!is_array($t) || empty($t['job'])) {
            continue;
        }
        $o = &$out[$t['job']];
        $o ??= ['done' => 0, 'pending' => 0, 'error' => null, 'dest' => '', 'uploaded' => 0, 'cloud_error' => null];
        $st = $t['status'] ?? 'pending';
        if ($st === 'done' && !isset($t['dest_abs'])) {
            $o['done']++;
            $o['uploaded']++;
            $o['dest'] = $t['dest'];
        } elseif ($st === 'error') {
            $o['error'] = (string) ($t['error'] ?? 'Gagal');
        } else {
            $o['pending']++;
            if ($cur && ($cur['id'] ?? '') === ($t['id'] ?? '-')) {
                $o['pct'] = (int) ($cur['pct'] ?? 0);   // sedang diunggah (bukan sekadar antri)
            }
        }
        unset($o);
    }
    return $out;
}

/** Link folder experiment di drive.google.com (ID folder setelah terhubung; sebelum itu: pencarian nama folder). */
function drive_folder_url(): string
{
    $info = json_decode((string) @file_get_contents(DRIVE_REMOTE_INFO), true) ?: [];
    $root = experiment_settings()['drive_root'];
    return !empty($info['folder_id']) && ($info['root'] ?? '') === $root
        ? 'https://drive.google.com/drive/folders/' . $info['folder_id']
        : 'https://drive.google.com/drive/search?q=' . rawurlencode('title:' . $root . ' type:folder');
}

/** Ringkasan untuk UI: terhubung?, akun, link folder, jumlah antri / gagal, sedang mengunggah?. */
function drive_sync_info(): array
{
    $info = json_decode((string) @file_get_contents(DRIVE_REMOTE_INFO), true) ?: [];
    $pending = $errors = 0;
    $lastErr = null;
    foreach (glob(DRIVE_QUEUE . '/*.json') ?: [] as $f) {
        $t = json_decode((string) @file_get_contents($f), true);
        $st = $t['status'] ?? '';
        if ($st === 'pending' || isset($t['dest_abs'])) {
            $pending++;
        } elseif ($st === 'error') {
            $errors++;
            $lastErr = $t['error'] ?? $lastErr;
        }
    }
    $lock = @fopen(DRIVE_DIR . '/upload.lock', 'c');
    $busy = $lock && !flock($lock, LOCK_EX | LOCK_NB);
    if ($lock) {
        fclose($lock);
    }
    $ready = drive_remote_ready();
    return [
        'ready' => $ready,
        'rclone' => is_file(RCLONE_BIN),
        'connecting' => drive_connecting(),
        'email' => (string) ($info['email'] ?? ''),
        'url' => drive_folder_url(),
        'pending' => $pending,
        'errors' => $errors,
        'error' => $lastErr,
        'uploading' => $busy,
        'shared_client' => drive_uses_shared_client(),   // masih pakai client ID bawaan rclone (disarankan ganti)
        'has_client' => drive_client() !== null,
        // Progres putaran unggah yang sedang berjalan (null kalau pengunggah tidak berjalan)
        'run' => $busy ? drive_run_info() : null,
        // Untuk tampilan lama: error = belum bisa mengunggah (belum terhubung / ada yang gagal)
        'state' => !$ready ? 'error' : ($errors ? 'error' : ($pending ? 'uploading' : 'ok')),
    ];
}
