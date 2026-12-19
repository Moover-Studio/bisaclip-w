<?php
// Proses latar "Cari dari file clip": php tools/clipmatch_run.php <sid>
// 1. Suara video YouTube diunduh sekali (mono 8 kHz, disimpan per URL di storage/clipmatch/src).
// 2. Tiap file clip yang menunggu (queued): diunduh dulu kalau dari Google Drive, suaranya diambil,
//    lalu dicari posisinya lewat tools/clipmatch.py. Hasil ditulis per file ke session.json.
// Berhenti sendiri kalau tidak ada lagi file yang menunggu. Satu proses per sesi (kunci <sid>/.lock).
if (PHP_SAPI !== 'cli') {
    exit;
}
require dirname(__DIR__) . '/config.php';
require APP_DIR . '/clipmatch_lib.php';
umask(0000);
set_time_limit(0);
setup_env();

$sid = (string) ($argv[1] ?? '');
if (!cm_valid_sid($sid) || !is_dir(cm_dir($sid))) {
    exit("Sesi tidak valid\n");
}
$lock = fopen(cm_dir($sid) . '/.lock', 'c');
if (!flock($lock, LOCK_EX | LOCK_NB)) {
    exit; // proses lain sedang mengerjakan sesi ini
}
$stage = fn(string $msg) => cm_update($sid, fn($s) => ['stage' => $msg, 'pid' => getmypid()] + $s);
$fail_all = function (string $msg) use ($sid) {
    cm_update($sid, function ($s) use ($msg) {
        foreach ($s['files'] as &$f) {
            if (in_array($f['status'], ['queued', 'downloading', 'matching'], true)) {
                $f['status'] = 'error';
                $f['error'] = $msg;
            }
        }
        $s['stage'] = '';
        return $s;
    });
};

try {
    $s = cm_read($sid);
    $url = (string) $s['url'];
    if ($url === '') {
        throw new RuntimeException('Link YouTube belum diisi.');
    }

    // 1. Suara sumber
    cm_mkdir(CM_DIR . '/src');
    $src = cm_src_audio_path($url);
    if (!is_file($src) || filesize($src) < 8000 * 4) {
        $stage('Mengunduh suara video YouTube…');
        $tmpA = CM_DIR . '/src/' . md5($url) . '.dl';
        array_map('unlink', glob("$tmpA.*") ?: []);
        // Dicoba beberapa cara: format suara kecil → format apa saja → klien YouTube lain (kalau klien bawaan ditolak / formatnya kosong)
        $tries = [
            '-f ' . sh_arg('ba[abr<=96]/ba/b'),
            '-f ' . sh_arg('ba/b/bv*+ba') . ' --retries 5 --fragment-retries 5',
            '-f ' . sh_arg('ba/b/bv*+ba') . ' --retries 5 --fragment-retries 5 --extractor-args ' . sh_arg('youtube:player_client=web_safari,mweb,default'),
        ];
        $got = [];
        $err = '';
        foreach ($tries as $i => $fmt) {
            if ($i) {
                $stage('Mengunduh suara video YouTube (percobaan ' . ($i + 1) . ')…');
            }
            array_map('unlink', glob("$tmpA.*") ?: []);
            [$code, $out] = run_with_timeout(ytdlp_cmd() . ' --no-warnings --no-playlist --socket-timeout 20 ' . $fmt
                . ' --ffmpeg-location ' . sh_arg(dirname(FFMPEG)) . ' -o ' . sh_arg("$tmpA.%(ext)s") . ' -- ' . sh_arg($url), 900);
            $got = array_values(array_filter(glob("$tmpA.*") ?: [], fn($p) => !preg_match('/\.(part|ytdl|temp)$/', $p) && filesize($p) > 1000));
            if ($code === 0 && $got) {
                break;
            }
            $err = ytdlp_tail_error((string) $out, 'Suara video YouTube gagal diunduh.');
            $got = [];
            if (preg_match('/login|cookies|bot|private|privat|unavailable|tidak tersedia|members/i', $err)) {
                break; // percobaan lain tidak akan menolong
            }
        }
        if (!$got) {
            array_map('unlink', glob("$tmpA.*") ?: []);
            throw new RuntimeException('Suara video YouTube gagal diunduh: ' . $err);
        }
        $stage('Menyiapkan suara video…');
        [$code, $out] = run_with_timeout(cm_audio_cmd($got[0], "$src.tmp"), 600);
        array_map('unlink', $got);
        if ($code !== 0 || !is_file("$src.tmp")) {
            throw new RuntimeException('Suara video YouTube gagal diproses.');
        }
        rename("$src.tmp", $src);
        @unlink("$src.feat.npy");
    }
    touch($src);

    // 2. File clip satu per satu (file yang ditambahkan selama proses berjalan ikut dikerjakan)
    while (true) {
        $s = cm_read($sid);
        $next = null;
        foreach ($s['files'] as $fid => $f) {
            if ($f['status'] === 'queued') {
                $next = $fid;
                break;
            }
        }
        if ($next === null) {
            break;
        }
        $f = $s['files'][$next];
        $clip = cm_dir($sid) . "/$next." . ($f['ext'] ?? 'mp4');
        try {
            if ($f['src'] === 'drive' && (!is_file($clip) || filesize($clip) < 1000)) {
                cm_set_file($sid, $next, ['status' => 'downloading']);
                $stage('Mengunduh ' . $f['name'] . ' dari Google Drive…');
                [$code] = run_with_timeout(cm_drive_dl_cmd($f['drive_id'], "$clip.part"), 1900);
                // File yang tidak dibagikan publik → halaman HTML login, bukan video
                $head = (string) @file_get_contents("$clip.part", false, null, 0, 512);
                if ($code !== 0 || !is_file("$clip.part") || filesize("$clip.part") < 1000 || stripos($head, '<html') !== false || stripos($head, '<!DOCTYPE') !== false) {
                    @unlink("$clip.part");
                    throw new RuntimeException('Gagal diunduh dari Google Drive. Pastikan aksesnya "Siapa saja yang memiliki link".');
                }
                rename("$clip.part", $clip);
            }
            cm_set_file($sid, $next, ['status' => 'matching']);
            $stage('Mencari posisi ' . $f['name'] . '…');
            $ca = cm_dir($sid) . "/$next.f32";
            [$code] = run_with_timeout(cm_audio_cmd($clip, $ca), 300);
            if ($code !== 0 || !is_file($ca) || filesize($ca) < 8000 * 4) {
                throw new RuntimeException('File ini tidak punya suara (atau formatnya tidak dikenali), jadi posisinya tidak bisa dicari.');
            }
            [$code, $out] = run_with_timeout(sh_arg(PYTHON) . ' -I ' . sh_arg(APP_DIR . '/tools/clipmatch.py') . ' ' . sh_arg($src) . ' ' . sh_arg($ca), 600);
            @unlink($ca);
            $lines = preg_split('/\R/', trim($out));
            $res = json_decode((string) end($lines), true);
            if ($code !== 0 || !is_array($res)) {
                throw new RuntimeException('Pencarian gagal: ' . trim(substr($out, -300)));
            }
            $ranges = $res['ranges'] ?? [];
            cm_set_file($sid, $next, ['status' => $ranges ? 'done' : 'nomatch', 'ranges' => $ranges, 'clip_dur' => $res['clip_dur'] ?? 0, 'error' => '']);
        } catch (Throwable $e) {
            cm_set_file($sid, $next, ['status' => 'error', 'error' => $e->getMessage()]);
        }
    }
    cm_update($sid, fn($s) => ['stage' => '', 'pid' => 0] + $s);
} catch (Throwable $e) {
    $fail_all($e->getMessage());
    cm_update($sid, fn($s) => ['stage' => '', 'pid' => 0] + $s);
}
