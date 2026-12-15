<?php
// Pengirim Repliz (latar): untuk setiap tiket "queued" di storage/repliz/queue/, unggah file clip ke Repliz Storage (sekali per
// job, dipakai semua akun), lalu buat jadwal posting per akun → "scheduled" (atau "error"). Hanya satu yang berjalan (flock);
// terus memeriksa antrian sampai kosong. Progres unggah: storage/repliz/run.json. Dijalankan repliz_spawn_sender().
require dirname(__DIR__) . '/config.php';
umask(0000);
set_time_limit(0);
setup_env();

@mkdir(REPLIZ_QUEUE, 0777, true);
$lock = fopen(REPLIZ_DIR . '/send.lock', 'c');
@chmod(REPLIZ_DIR . '/send.lock', 0666);
if (!$lock || !flock($lock, LOCK_EX | LOCK_NB) || !repliz_keys()) {
    exit(0);
}
$saveRun = fn(array $r) => repliz_write_json(REPLIZ_DIR . '/run.json', $r + ['at' => time()]);
$failedJobs = [];
for ($round = 0; $round < 50; $round++) {
    // Tiket antri dikelompokkan per job & akun Repliz (satu file per penyimpanan akun Repliz, banyak akun media sosial),
    // yang jadwalnya paling dekat lebih dulu
    $byJob = [];
    $keys = repliz_keys();
    foreach (repliz_tickets() as $t) {
        if (($t['status'] ?? '') !== 'queued') {
            continue;
        }
        $g = $t['job'] . '@' . repliz_ticket_kid($t);
        if (!isset($keys[repliz_ticket_kid($t)])) {
            repliz_write_json(repliz_ticket_path($t['id']), ['status' => 'error', 'error' => 'Akun Repliz untuk jadwal ini sudah dihapus dari Pengaturan.', 'failed_at' => time()] + $t);
            continue;
        }
        if (!isset($failedJobs[$g])) {
            $byJob[$g][] = $t;
        }
    }
    if (!$byJob) {
        break;
    }
    uasort($byJob, fn($a, $b) => min(array_column($a, 'at')) <=> min(array_column($b, 'at')));
    foreach ($byJob as $g => $tickets) {
        [$jid, $kid] = explode('@', $g, 2);
        repliz_use($kid);
        $job = read_job((string) $jid);
        $path = $job ? DOWNLOAD_DIR . '/' . basename((string) ($job['file'] ?? '')) : '';
        try {
            if (!$job || !is_file($path)) {
                throw new RuntimeException('File clip sudah tidak ada (dihapus / dirender ulang).');
            }
            $saveRun(['running' => true, 'job' => $jid, 'pct' => 0, 'stage' => 'upload']);
            $url = repliz_upload_file((string) $jid, $path, fn(int $p) => $saveRun(['running' => true, 'job' => $jid, 'pct' => $p, 'stage' => 'upload']));
            $thumb = repliz_upload_thumb((string) $jid, $path);   // sampul bawaan: frame detik 1,5 (gagal = tanpa thumbnail)
        } catch (Throwable $e) {
            $failedJobs[$g] = true;
            foreach ($tickets as $t) {
                repliz_write_json(repliz_ticket_path($t['id']), ['status' => 'error', 'error' => $e->getMessage(), 'failed_at' => time()] + $t);
            }
            echo date('c') . " $jid: {$e->getMessage()}\n";
            continue;
        }
        foreach ($tickets as $t) {
            try {
                // Sampul dari editor sampul (gagal diunggah = pakai frame detik 1,5)
                $cv = preg_match('/^[a-f0-9]{16}$/', (string) ($t['cover'] ?? '')) ? repliz_upload_cover((string) $jid, $t['cover']) : '';
                $sid = repliz_create_schedule($t, $url, $cv ?: $thumb);
                repliz_write_json(repliz_ticket_path($t['id']), ['status' => 'scheduled', 'schedule_id' => $sid, 'media_url' => $url, 'thumb' => $thumb,
                    'sent_at' => time(), 'error' => null] + $t);
            } catch (Throwable $e) {
                repliz_write_json(repliz_ticket_path($t['id']), ['status' => 'error', 'error' => $e->getMessage(), 'failed_at' => time()] + $t);
                echo date('c') . " {$t['id']}: {$e->getMessage()}\n";
            }
        }
    }
}
$saveRun(['running' => false, 'job' => null, 'pct' => 0]);
