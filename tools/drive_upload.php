<?php
// Pengunggah Google Drive (latar): unggah semua file di antrian storage/drive/queue/ yang masih "pending" lewat rclone,
// lalu tandai "done" / "error". Dijalankan drive_spawn_uploader() (drive_lib.php) setiap ada antrian baru; hanya satu yang
// berjalan sekaligus (flock), dan terus memeriksa antrian sampai kosong supaya clip yang masuk belakangan ikut terunggah.
require dirname(__DIR__) . '/config.php';
umask(0000);
set_time_limit(0);
setup_env();

@mkdir(DRIVE_QUEUE, 0777, true);
$lock = fopen(DRIVE_DIR . '/upload.lock', 'c');
@chmod(DRIVE_DIR . '/upload.lock', 0666);
if (!$lock || !flock($lock, LOCK_EX | LOCK_NB) || !drive_remote_ready()) {
    exit(0);
}
drive_migrate_tickets();
drive_finalize();   // folder experiment & ID-nya (sekali, atau kalau nama folder diganti)

$failed = [];   // id tiket yang gagal di jalan ini (tidak dicoba ulang terus-menerus)
// Progres untuk UI (storage/drive/run.json): total file putaran ini, yang selesai / gagal, dan file yang sedang diunggah
$run = ['started_at' => time(), 'total' => 0, 'done' => 0, 'failed' => 0, 'bytes_done' => 0, 'current' => null, 'running' => true];
$saveRun = function () use (&$run) {
    $run['at'] = time();
    drive_write_json(DRIVE_DIR . '/run.json', $run);
};
for ($round = 0; $round < 100; $round++) {
    $todo = [];
    foreach (glob(DRIVE_QUEUE . '/*.json') ?: [] as $f) {
        $t = json_decode((string) @file_get_contents($f), true);
        if (is_array($t) && ($t['status'] ?? '') === 'pending' && !isset($failed[$t['id'] ?? ''])) {
            $todo[(int) ($t['queued_at'] ?? 0) . '-' . basename($f)] = $f;
        }
    }
    if (!$todo) {
        break;
    }
    ksort($todo);   // yang lebih dulu diantrikan, lebih dulu diunggah
    $run['total'] = $run['done'] + $run['failed'] + count($todo);   // clip yang masuk belakangan ikut dihitung
    foreach ($todo as $f) {
        $t = json_decode((string) @file_get_contents($f), true);
        if (!is_array($t) || ($t['status'] ?? '') !== 'pending') {
            $run['total']--;
            continue;
        }
        drive_write_json($f, ['uploading_at' => time()] + $t);
        $t0 = time();
        $size = (int) @filesize((string) $t['src']);
        $run['current'] = ['id' => $t['id'], 'job' => $t['job'], 'name' => basename((string) $t['dest']), 'size' => $size,
            'pct' => 0, 'speed' => 0, 'eta' => null, 'started_at' => $t0];
        $saveRun();
        $last = 0;
        [$ok, $err] = drive_upload_one($t, function (int $pct, float $speed, ?int $eta) use (&$run, &$last, $saveRun) {
            $run['current'] = ['pct' => $pct, 'speed' => (int) $speed, 'eta' => $eta] + $run['current'];
            if (microtime(true) - $last >= 1) {   // maks. sekali per detik
                $last = microtime(true);
                $saveRun();
            }
        });
        $cur = json_decode((string) @file_get_contents($f), true) ?: $t;
        unset($cur['uploading_at']);
        if ($ok) {
            $run['done']++;
            $run['bytes_done'] += $size;
            drive_write_json($f, ['status' => 'done', 'done_at' => time(), 'error' => null, 'secs' => time() - $t0] + $cur);
            production_log(['type' => 'drive', 'job' => (string) $t['job'], 'project' => (string) ($t['project'] ?? ''),
                'ticket' => (string) $t['id'], 'dest' => (string) $t['dest']]);
        } else {
            $run['failed']++;
            $failed[$t['id']] = true;
            drive_write_json($f, ['status' => 'error', 'error' => $err, 'failed_at' => time()] + $cur);
            echo date('c') . " {$t['id']}: $err\n";
        }
        $run['current'] = null;
        $saveRun();
    }
}
$run['running'] = false;
$run['finished_at'] = time();
$saveRun();

// Cadangan data experiment (catatan biaya Gemini, catatan produksi, pengaturan) ke "<root>/_data_modal/" di Drive —
// hanya menambah / memperbarui, tidak pernah menghapus. Supaya rekap modal & hasil aman walau laptop bermasalah.
if ($run['done']) {
    $root = experiment_settings()['drive_root'];
    sh_exec(drive_rclone(['copy', USAGE_DIR, DRIVE_REMOTE . ':' . $root . '/_data_modal', '--include', '*.jsonl']) . ' 2>&1', $o1, $c1);
    sh_exec(drive_rclone(['copyto', EXPERIMENT_FILE, DRIVE_REMOTE . ':' . $root . '/_data_modal/experiment.json']) . ' 2>&1', $o2, $c2);
    if ($c1 || $c2) {
        echo date('c') . ' cadangan data gagal: ' . implode(' ', array_slice(array_merge($o1, $o2), -2)) . "\n";
    }
}
