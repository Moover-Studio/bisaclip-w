<?php
// Bagian bersama alat More tools (Upscale & Compress): penyimpanan item, unggah (gambar sekali kirim / video per potongan),
// status proses latar belakang, daftar, hapus, dan pengiriman file (mendukung Range supaya video bisa diputar & digeser).
// Tiap item disimpan di storage/<alat>/<id>/: in.<ext>, out.<ext>, thumb.jpg (video), meta.json, status.json.
require_once __DIR__ . '/config.php';

const MT_TOOLS = ['upscale', 'compress', 'convert'];
const MT_IMAGE_EXT = [IMAGETYPE_PNG => 'png', IMAGETYPE_JPEG => 'jpg', IMAGETYPE_WEBP => 'webp'];
// Alat Convert menerima lebih banyak format gambar (dibaca OpenCV)
const MT_IMAGE_EXT_ALL = MT_IMAGE_EXT + [IMAGETYPE_GIF => 'gif', IMAGETYPE_BMP => 'bmp', IMAGETYPE_TIFF_II => 'tiff', IMAGETYPE_TIFF_MM => 'tiff', IMAGETYPE_AVIF => 'avif'];
const MT_BROWSER_IMG = ['jpg', 'png', 'webp', 'gif', 'avif'];
const MT_VIDEO_EXT = ['mp4', 'mov', 'm4v', 'webm', 'mkv', 'avi'];
const MT_CHUNK_MAX = 16 * 1024 * 1024;

function mt_respond(array $data, int $code = 200): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function mt_base(string $tool): string
{
    return STORAGE_DIR . '/' . $tool;
}

function mt_dir(string $tool, string $id): string
{
    if (!preg_match('/^[a-f0-9]{12}$/', $id) || !is_dir(mt_base($tool) . "/$id")) {
        mt_respond(['error' => 'File tidak ditemukan.'], 404);
    }
    return mt_base($tool) . "/$id";
}

function mt_meta(string $dir): array
{
    return json_decode((string) @file_get_contents("$dir/meta.json"), true) ?: [];
}

function mt_write_meta(string $dir, array $meta): void
{
    file_put_contents("$dir/meta.json", json_encode($meta, JSON_UNESCAPED_UNICODE));
    @chmod("$dir/meta.json", 0666);
}

/** Satu item untuk daftar: meta + status (proses yang tidak memberi kabar >3 menit dianggap gagal). */
function mt_item(string $tool, string $id): ?array
{
    $dir = mt_base($tool) . "/$id";
    $meta = mt_meta($dir);
    if (!$meta) {
        return null;
    }
    $st = json_decode((string) @file_get_contents("$dir/status.json"), true) ?: ['state' => 'queued', 'progress' => 0, 'msg' => 'Menunggu…'];
    $fresh = max((float) ($st['t'] ?? 0), (float) ($meta['created'] ?? 0));
    if (in_array($st['state'], ['queued', 'running'], true) && time() - $fresh > 180) {
        $st = ['state' => 'error', 'msg' => 'Proses berhenti tanpa kabar. Coba lagi.'] + $st;
    }
    return $meta + ['id' => $id, 'type' => $meta['type'] ?? 'image', 'state' => $st['state'], 'progress' => (float) ($st['progress'] ?? 0),
        'msg' => (string) ($st['msg'] ?? ''), 'ai' => !empty($st['ai']), 'ow' => (int) ($st['ow'] ?? 0), 'oh' => (int) ($st['oh'] ?? 0),
        'size' => (int) ($st['size'] ?? 0), 'same' => !empty($st['same'])];
}

function mt_list(string $tool): array
{
    $items = [];
    foreach (glob(mt_base($tool) . '/*', GLOB_ONLYDIR) ?: [] as $d) {
        if ($it = mt_item($tool, basename($d))) {
            $items[] = $it;
        }
    }
    usort($items, fn($a, $b) => $b['created'] <=> $a['created']);
    return $items;
}

function mt_delete(string $tool, string $id): void
{
    $dir = mt_dir($tool, $id);
    $st = json_decode((string) @file_get_contents("$dir/status.json"), true) ?: [];
    if (!empty($st['pid']) && in_array($st['state'] ?? '', ['queued', 'running'], true)) {
        @sh_exec('kill ' . (int) $st['pid'] . ' 2>/dev/null'); // proses yang masih berjalan dihentikan dulu
    }
    foreach (glob("$dir/*") ?: [] as $f) {
        @unlink($f);
    }
    @rmdir($dir);
}

function mt_clean_name(string $name, string $fallback): string
{
    return mb_substr(trim(preg_replace('/[^\pL\pN ._-]+/u', '', pathinfo($name, PATHINFO_FILENAME))) ?: $fallback, 0, 80);
}

/**
 * Terima unggahan: gambar lewat field "file" (sekali kirim), video lewat field "chunk" (per potongan: idx, total, uid, size, name).
 * Selama potongan belum lengkap, fungsi ini langsung menjawab {uid}. Setelah lengkap mengembalikan
 * ['path', 'name', 'size', 'uploaded' (true = file unggahan PHP, false = gabungan potongan)].
 */
function mt_receive(string $tool, int $videoMax): array
{
    if (isset($_FILES['file'])) {
        $f = $_FILES['file'];
        if ($f['error'] !== UPLOAD_ERR_OK) {
            $big = in_array($f['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true);
            mt_respond(['error' => $big ? 'Ukuran file terlalu besar.' : 'File gagal diunggah.'], 400);
        }
        return ['path' => $f['tmp_name'], 'name' => (string) $f['name'], 'size' => (int) $f['size'], 'uploaded' => true];
    }
    $chunk = $_FILES['chunk'] ?? null;
    if (!$chunk || $chunk['error'] !== UPLOAD_ERR_OK || $chunk['size'] > MT_CHUNK_MAX) {
        mt_respond(['error' => 'Potongan file gagal diterima.'], 400);
    }
    $idx = (int) ($_POST['idx'] ?? 0);
    $total = max(1, (int) ($_POST['total'] ?? 1));
    $size = (int) ($_POST['size'] ?? 0);
    $name = (string) ($_POST['name'] ?? 'video');
    if (!in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), MT_VIDEO_EXT, true)) {
        mt_respond(['error' => 'Format video harus ' . strtoupper(implode(', ', MT_VIDEO_EXT)) . '.'], 400);
    }
    if ($size > $videoMax) {
        mt_respond(['error' => 'Ukuran video maksimal ' . mt_mb($videoMax) . '.'], 400);
    }
    $dir = mt_base($tool) . '/.uploads';
    if (!is_dir($dir)) {
        @mkdir($dir, 0777, true);
        @chmod($dir, 0777);
    }
    if ($idx === 0) {
        foreach (glob("$dir/*.part") ?: [] as $old) {
            if (filemtime($old) < time() - 86400) {
                @unlink($old); // sisa unggahan terputus
            }
        }
        $uid = bin2hex(random_bytes(8));
    } else {
        $uid = (string) ($_POST['uid'] ?? '');
        if (!preg_match('/^[a-f0-9]{16}$/', $uid) || !is_file("$dir/$uid.part")) {
            mt_respond(['error' => 'Unggahan tidak dikenal. Coba unggah ulang.'], 400);
        }
    }
    $part = "$dir/$uid.part";
    file_put_contents($part, file_get_contents($chunk['tmp_name']), ($idx === 0 ? 0 : FILE_APPEND) | LOCK_EX);
    clearstatcache(true, $part);
    if (filesize($part) > $videoMax) {
        @unlink($part);
        mt_respond(['error' => 'Ukuran video maksimal ' . mt_mb($videoMax) . '.'], 400);
    }
    if ($idx < $total - 1) {
        mt_respond(['uid' => $uid]);
    }
    return ['path' => $part, 'name' => $name, 'size' => filesize($part), 'uploaded' => false];
}

function mt_mb(int $bytes): string
{
    return $bytes >= 1 << 30 ? round($bytes / (1 << 30), 1) . ' GB' : round($bytes / (1 << 20)) . ' MB';
}

/** Info video: [lebar, tinggi, durasi, fps] (rotasi 90° ikut diperhitungkan); null kalau bukan video yang bisa dibaca. */
function mt_probe_video(string $path): ?array
{
    $j = json_decode((string) sh_out(sh_arg(FFPROBE) . ' -v error -select_streams v:0 -show_entries stream=width,height,r_frame_rate:stream_side_data=rotation'
        . ':stream_tags=rotate -show_entries format=duration -of json ' . sh_arg($path)), true) ?: [];
    $s = $j['streams'][0] ?? null;
    $dur = (float) ($j['format']['duration'] ?? 0);
    if (!$s || empty($s['width']) || $dur <= 0) {
        return null;
    }
    [$w, $h] = [(int) $s['width'], (int) $s['height']];
    $rot = (int) ($s['side_data_list'][0]['rotation'] ?? $s['tags']['rotate'] ?? 0);
    if (abs($rot) % 180 === 90) {
        [$w, $h] = [$h, $w];
    }
    [$n, $d] = array_map('floatval', explode('/', ($s['r_frame_rate'] ?? '30/1') . '/1'));
    return [$w, $h, round($dur, 3), $d > 0 ? round($n / $d, 3) : 30];
}

/** Buat item baru dari file yang sudah diterima: dipindah ke in.<ext>, meta ditulis. Mengembalikan id. */
function mt_create(string $tool, array $rx, string $type, string $ext, array $meta): string
{
    $id = bin2hex(random_bytes(6));
    $base = mt_base($tool);
    $dir = "$base/$id";
    @mkdir($dir, 0777, true);
    @chmod($base, 0777);
    @chmod($dir, 0777);
    $dest = "$dir/in.$ext";
    if (!($rx['uploaded'] ? move_uploaded_file($rx['path'], $dest) : rename($rx['path'], $dest))) {
        @rmdir($dir);
        mt_respond(['error' => 'File gagal disimpan.'], 500);
    }
    @chmod($dest, 0666);
    if ($type === 'image' && !in_array($ext, MT_BROWSER_IMG, true)) {
        // Format yang tidak bisa ditampilkan browser (TIFF, BMP): thumbnail JPG untuk daftar
        sh_out(sh_arg(FFMPEG) . ' -hide_banner -nostdin -y -loglevel error -i ' . sh_arg($dest)
            . ' -frames:v 1 -vf "scale=320:-2" ' . sh_arg("$dir/thumb.jpg"));
        @chmod("$dir/thumb.jpg", 0666);
    } elseif ($type === 'video') {
        // Thumbnail untuk daftar
        sh_out(sh_arg(FFMPEG) . ' -hide_banner -nostdin -y -loglevel error -ss ' . min(1, ($meta['dur'] ?? 2) / 2) . ' -i ' . sh_arg($dest)
            . ' -frames:v 1 -vf scale=320:-2 ' . sh_arg("$dir/thumb.jpg"));
        @chmod("$dir/thumb.jpg", 0666);
    }
    mt_write_meta($dir, $meta + ['type' => $type, 'ext' => $ext, 'name' => mt_clean_name($rx['name'], $type === 'video' ? 'video' : 'gambar'),
        'bytes' => (int) $rx['size'], 'created' => time()]);
    return $id;
}

/** Jalankan proses latar belakang (tools/media_job.php) untuk item ini. */
function mt_spawn(string $tool, string $id): void
{
    $dir = mt_base($tool) . "/$id";
    file_put_contents("$dir/status.json", json_encode(['state' => 'queued', 'progress' => 0, 'msg' => 'Menunggu antrean…', 't' => time()]));
    @chmod("$dir/status.json", 0666);
    spawn_php([APP_DIR . '/tools/media_job.php', $tool, $dir], STORAGE_DIR . "/$tool.log");
}

const MT_MIME = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'webp' => 'image/webp', 'mp4' => 'video/mp4', 'mov' => 'video/quicktime',
    'gif' => 'image/gif', 'bmp' => 'image/bmp', 'tiff' => 'image/tiff', 'avif' => 'image/avif', 'm4v' => 'video/x-m4v', 'webm' => 'video/webm', 'mkv' => 'video/x-matroska', 'avi' => 'video/x-msvideo'];

/** Kirim file item (which: in | out | thumb). dl = unduh dengan nama rapi. Mendukung Range (video bisa digeser saat diputar). */
function mt_serve(string $tool, string $id, string $which, bool $dl, string $suffix): void
{
    $dir = mt_dir($tool, $id);
    $meta = mt_meta($dir);
    $ext = $which === 'thumb' ? 'jpg' : ($which === 'out' ? ($meta['out_ext'] ?? $meta['ext']) : $meta['ext']);
    $path = "$dir/" . ($which === 'thumb' ? 'thumb' : ($which === 'out' ? 'out' : 'in')) . ".$ext";
    if (!is_file($path)) {
        mt_respond(['error' => 'File belum tersedia.'], 404);
    }
    $size = filesize($path);
    [$from, $to] = [0, $size - 1];
    if (preg_match('/bytes=(\d*)-(\d*)/', (string) ($_SERVER['HTTP_RANGE'] ?? ''), $m) && ($m[1] !== '' || $m[2] !== '')) {
        $from = $m[1] === '' ? max(0, $size - (int) $m[2]) : (int) $m[1];
        $to = $m[1] !== '' && $m[2] !== '' ? min((int) $m[2], $size - 1) : $size - 1;
        if ($from > $to || $from >= $size) {
            http_response_code(416);
            header("Content-Range: bytes */$size");
            exit;
        }
        http_response_code(206);
        header("Content-Range: bytes $from-$to/$size");
    }
    header('Content-Type: ' . (MT_MIME[$ext] ?? 'application/octet-stream'));
    header('Accept-Ranges: bytes');
    header('Content-Length: ' . ($to - $from + 1));
    header('Cache-Control: private, max-age=3600');
    if ($dl) {
        $fn = $meta['name'] . ($which === 'out' ? $suffix : '') . ".$ext";
        header('Content-Disposition: attachment; filename="' . addcslashes(preg_replace('/[^\x20-\x7E]/', '_', $fn), '"\\') . '"; filename*=UTF-8\'\'' . rawurlencode($fn));
    }
    $fh = fopen($path, 'rb');
    fseek($fh, $from);
    $left = $to - $from + 1;
    while ($left > 0 && !feof($fh) && !connection_aborted()) {
        $buf = fread($fh, min(1 << 20, $left));
        echo $buf;
        $left -= strlen($buf);
        flush();
    }
    fclose($fh);
    exit;
}
