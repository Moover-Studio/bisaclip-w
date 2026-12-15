<?php
// Cari timestamp dari file clip (modal Atur clip → Clip dari timestamp → tab "Cari dari file clip").
// Client punya clip mentah hasil potongan video YouTube; BisaClip mencari posisinya (menit awal–akhir) di video itu lewat
// sidik jari suara (tools/clipmatch.py), lalu hasilnya masuk ke daftar timestamp & diproses seperti biasa.
//
// Sesi per modal: storage/clipmatch/<sid>/session.json { url, files: { fid: { name, src: upload|drive, drive_id, ext, size,
//   status: uploading|ready|queued|downloading|matching|done|nomatch|error, ranges: [{clip:[a,b], src:[a,b], score, corr}], error } } }
// File clip: <sid>/<fid>.<ext>. Suara sumber (mono 8 kHz) disimpan per video: storage/clipmatch/src/<md5 url>.f32 (+ .feat.npy).
// Proses latar: tools/clipmatch_run.php <sid> (satu per sesi; kunci <sid>/.lock).

const CM_DIR = STORAGE_DIR . '/clipmatch';
const CM_FILE_MAX = 2048 * 1024 * 1024;   // per file clip (diunggah per potongan)
const CM_MAX_FILES = 75;                   // = batas daftar timestamp
const CM_EXTS = ['mp4', 'mov', 'm4v', 'mkv', 'webm', 'avi', 'mp3', 'm4a', 'wav', 'aac'];

function cm_valid_sid(string $sid): bool
{
    return (bool) preg_match('/^[a-f0-9]{16}$/', $sid);
}

function cm_dir(string $sid): string
{
    return CM_DIR . "/$sid";
}

function cm_mkdir(string $d): void
{
    if (!is_dir($d)) {
        @mkdir($d, 0777, true);
        @chmod($d, 0777);
    }
}

/** Baca sesi (kosong kalau belum ada). */
function cm_read(string $sid): array
{
    $d = json_decode((string) @file_get_contents(cm_dir($sid) . '/session.json'), true);
    return is_array($d) ? $d + ['url' => '', 'files' => []] : ['url' => '', 'files' => []];
}

/** Ubah sesi secara atomik (dipakai API & proses latar bersamaan). */
function cm_update(string $sid, callable $fn): array
{
    cm_mkdir(cm_dir($sid));
    $lock = fopen(cm_dir($sid) . '/session.lock', 'c');
    @chmod(cm_dir($sid) . '/session.lock', 0666);
    flock($lock, LOCK_EX);
    try {
        $s = $fn(cm_read($sid));
        $s['t'] = time();
        $tmp = cm_dir($sid) . '/session.json.tmp';
        file_put_contents($tmp, json_encode($s, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        @chmod($tmp, 0666);
        rename($tmp, cm_dir($sid) . '/session.json');
        return $s;
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}

function cm_set_file(string $sid, string $fid, array $kw): void
{
    cm_update($sid, function ($s) use ($fid, $kw) {
        if (isset($s['files'][$fid])) {
            $s['files'][$fid] = array_merge($s['files'][$fid], $kw);
        }
        return $s;
    });
}

/** Sesi lama (> 2 hari) dibersihkan. */
function cm_cleanup(): void
{
    foreach (glob(CM_DIR . '/*', GLOB_ONLYDIR) ?: [] as $d) {
        $b = basename($d);
        if ($b === 'src') {
            foreach (glob("$d/*") ?: [] as $f) {
                if (filemtime($f) < time() - 2 * 86400) {
                    @unlink($f);
                }
            }
        } elseif (cm_valid_sid($b) && filemtime($d) < time() - 2 * 86400 && @filemtime("$d/session.json") < time() - 2 * 86400) {
            rrmdir($d);
        }
    }
}

/** Data sesi untuk browser (tanpa path file). */
function cm_public(array $s): array
{
    $files = [];
    foreach ($s['files'] as $fid => $f) {
        $files[] = ['fid' => $fid, 'name' => $f['name'], 'src' => $f['src'], 'status' => $f['status'], 'ranges' => $f['ranges'] ?? [],
            'clip_dur' => $f['clip_dur'] ?? 0, 'error' => $f['error'] ?? '', 'pct' => $f['pct'] ?? null, 'order' => $f['order'] ?? 0];
    }
    usort($files, fn($a, $b) => $a['order'] <=> $b['order']);
    return ['url' => $s['url'], 'files' => $files, 'stage' => $s['stage'] ?? '', 'running' => cm_running($s)];
}

function cm_running(array $s): bool
{
    return !empty($s['pid']) && @posix_getpgid((int) $s['pid']) !== false;
}

/* ---------- Google Drive (file / folder yang dibagikan "siapa saja yang memiliki link") ---------- */

/** Link Drive → ['file', id] / ['folder', id] / null. */
function cm_drive_parse(string $link): ?array
{
    $link = trim($link);
    if (preg_match('~/folders/([\w-]{10,})~', $link, $m)) {
        return ['folder', $m[1]];
    }
    if (preg_match('~/file/d/([\w-]{10,})~', $link, $m) || preg_match('~[?&]id=([\w-]{10,})~', $link, $m)) {
        return ['file', $m[1]];
    }
    return null;
}

function cm_http_get(string $url, int $timeout = 30): array
{
    $ch = http_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_TIMEOUT => $timeout, CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_USERAGENT => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124 Safari/537.36']);
    $body = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return [$code, is_string($body) ? $body : ''];
}

/** Isi folder Drive publik: [[id, name], …] (file video / audio saja). */
function cm_drive_folder(string $id): array
{
    [$code, $html] = cm_http_get('https://drive.google.com/embeddedfolderview?id=' . rawurlencode($id));
    if ($code !== 200 || !str_contains($html, 'flip-entry')) {
        throw new RuntimeException('Folder Google Drive tidak bisa dibuka. Pastikan aksesnya "Siapa saja yang memiliki link".');
    }
    preg_match_all('~<a href="https://drive\.google\.com/file/d/([\w-]+)/view[^"]*"[^>]*>.*?<div class="flip-entry-title">(.*?)</div>~s', $html, $m, PREG_SET_ORDER);
    $out = [];
    foreach ($m as [, $fid, $name]) {
        $out[] = [$fid, html_entity_decode(trim($name), ENT_QUOTES | ENT_HTML5, 'UTF-8')];
    }
    // Urut alami: "2. …" sebelum "10. …"
    usort($out, fn($a, $b) => strnatcasecmp($a[1], $b[1]));
    return $out;
}

/** Nama file Drive (untuk link file tunggal). */
function cm_drive_name(string $id): string
{
    [$code, $html] = cm_http_get('https://drive.google.com/file/d/' . rawurlencode($id) . '/view', 20);
    if ($code === 200 && preg_match('~<meta property="og:title" content="([^"]+)"~', $html, $m)) {
        return html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
    return 'Clip Drive';
}

/** Perintah unduh file Drive publik (file besar memakai confirm=t). */
function cm_drive_dl_cmd(string $id, string $out): string
{
    return 'curl -sSL --fail --max-time 1800 -A ' . sh_arg('Mozilla/5.0') . ' -o ' . sh_arg($out)
        . ' ' . sh_arg('https://drive.usercontent.google.com/download?id=' . rawurlencode($id) . '&export=download&confirm=t');
}

/* ---------- Suara & pencocokan ---------- */

/** Suara mono 8 kHz (float32 mentah) dari file media. */
function cm_audio_cmd(string $in, string $out): string
{
    return sh_arg(FFMPEG) . ' -hide_banner -nostdin -y -loglevel error -i ' . sh_arg($in) . ' -vn -ac 1 -ar 8000 -f f32le ' . sh_arg($out);
}

/** File suara sumber untuk URL video (diunduh sekali, disimpan 2 hari). */
function cm_src_audio_path(string $url): string
{
    return CM_DIR . '/src/' . md5($url) . '.f32';
}

/** Jalankan proses latar sesi (kalau belum berjalan). */
function cm_spawn(string $sid): void
{
    spawn_php([APP_DIR . '/tools/clipmatch_run.php', $sid], STORAGE_DIR . '/worker.log');
}

/** Tambah file ke sesi; mengembalikan fid. */
function cm_add_file(string $sid, array $f): string
{
    $fid = bin2hex(random_bytes(6));
    cm_update($sid, function ($s) use ($fid, $f) {
        if (count($s['files']) >= CM_MAX_FILES) {
            throw new RuntimeException('Maksimal ' . CM_MAX_FILES . ' file clip sekaligus.');
        }
        $s['files'][$fid] = $f + ['status' => 'ready', 'ranges' => [], 'error' => '', 'order' => microtime(true)];
        return $s;
    });
    return $fid;
}
