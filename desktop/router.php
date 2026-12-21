<?php
// Router server PHP bawaan (php -S) untuk aplikasi desktop BisaClip: pengganti Apache + .htaccess.
//   php -S 127.0.0.1:<port> -t <folder aplikasi> desktop/router.php
// - halaman tanpa ekstensi: /studio?id=… → studio.php; GET /studio.php → dialihkan ke /studio (sama seperti .htaccess)
// - folder data user (BISACLIP_DATA): /previews, /downloads, /avatars dilayani dari sana, dengan dukungan Range (video bisa di-seek)
// - storage/, desktop/, install/, .git ditolak (setara "Require all denied")

$app = dirname(__DIR__);
$data = rtrim((string) getenv('BISACLIP_DATA'), '/') ?: $app;
$path = rawurldecode((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH));
$path = '/' . ltrim(preg_replace('~/+~', '/', $path), '/');

// Jalur aneh (../) atau folder rahasia
if (str_contains($path, '..') || preg_match('~^/(storage|defaults|desktop|install|node_modules|anim/node_modules|\.git)(/|$)|/\.[^/]+~i', $path)) {
    http_response_code(403);
    exit('Forbidden');
}

const BC_MIME = ['mp4' => 'video/mp4', 'm4v' => 'video/mp4', 'mov' => 'video/quicktime', 'webm' => 'video/webm', 'mkv' => 'video/x-matroska',
    'mp3' => 'audio/mpeg', 'm4a' => 'audio/mp4', 'aac' => 'audio/aac', 'wav' => 'audio/wav', 'ogg' => 'audio/ogg', 'opus' => 'audio/ogg',
    'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'gif' => 'image/gif', 'svg' => 'image/svg+xml',
    'ico' => 'image/x-icon', 'css' => 'text/css; charset=utf-8', 'js' => 'text/javascript; charset=utf-8', 'mjs' => 'text/javascript; charset=utf-8',
    'json' => 'application/json', 'txt' => 'text/plain; charset=utf-8', 'vtt' => 'text/vtt', 'srt' => 'text/plain; charset=utf-8', 'ass' => 'text/plain; charset=utf-8',
    'ttf' => 'font/ttf', 'otf' => 'font/otf', 'woff' => 'font/woff', 'woff2' => 'font/woff2', 'pdf' => 'application/pdf', 'zip' => 'application/zip',
    'glb' => 'model/gltf-binary', 'hdr' => 'application/octet-stream', 'html' => 'text/html; charset=utf-8'];

/** Kirim file statis dengan dukungan Range (dipakai <video> untuk seek) dan cache ringan. */
function bc_send(string $file): void
{
    $size = filesize($file);
    $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
    $mt = filemtime($file);
    $etag = '"' . dechex($mt) . '-' . dechex($size) . '"';
    header('Content-Type: ' . (BC_MIME[$ext] ?? 'application/octet-stream'));
    header('Accept-Ranges: bytes');
    header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $mt) . ' GMT');
    header('ETag: ' . $etag);
    header('Cache-Control: no-cache');
    if (($_SERVER['HTTP_IF_NONE_MATCH'] ?? '') === $etag) {
        http_response_code(304);
        return;
    }
    $start = 0;
    $end = $size - 1;
    if (preg_match('/bytes=(\d*)-(\d*)/', (string) ($_SERVER['HTTP_RANGE'] ?? ''), $m) && ($m[1] !== '' || $m[2] !== '')) {
        if ($m[1] === '') {
            $start = max(0, $size - (int) $m[2]);
        } else {
            $start = (int) $m[1];
            $end = $m[2] !== '' ? min((int) $m[2], $size - 1) : $size - 1;
        }
        if ($start > $end || $start >= $size) {
            http_response_code(416);
            header("Content-Range: bytes */$size");
            return;
        }
        http_response_code(206);
        header("Content-Range: bytes $start-$end/$size");
    }
    header('Content-Length: ' . ($end - $start + 1));
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'HEAD') {
        return;
    }
    $fp = fopen($file, 'rb');
    fseek($fp, $start);
    $left = $end - $start + 1;
    while ($left > 0 && !feof($fp) && connection_status() === CONNECTION_NORMAL) {
        $buf = fread($fp, (int) min(1 << 20, $left));
        if ($buf === false || $buf === '') {
            break;
        }
        echo $buf;
        $left -= strlen($buf);
        @flush();
    }
    fclose($fp);
}

/** Jalankan halaman PHP seolah-olah dibuka langsung (variabel $_SERVER seperti di Apache). */
function bc_run(string $app, string $script): void
{
    $_SERVER['SCRIPT_FILENAME'] = "$app/$script";
    $_SERVER['SCRIPT_NAME'] = $_SERVER['PHP_SELF'] = "/$script";
    chdir($app);
    require "$app/$script";
}

// Folder data user
if (preg_match('~^/(previews|downloads|avatars)(/.*)?$~', $path, $m)) {
    $f = $data . $path;
    if (is_file($f)) {
        bc_send($f);
        return true;
    }
    http_response_code(404);
    exit('Not found');
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($path === '/' || $path === '/index') {
    if ($path === '/index' && $method === 'GET') {
        header('Location: /' . (($q = $_SERVER['QUERY_STRING'] ?? '') !== '' ? "?$q" : ''), true, 302);
        return true;
    }
    bc_run($app, 'index.php');
    return true;
}
$rel = ltrim($path, '/');
// halaman.php → halaman (kecuali api.php & POST), sama seperti .htaccess
if (str_ends_with($rel, '.php')) {
    if (!is_file("$app/$rel")) {
        http_response_code(404);
        exit('Not found');
    }
    $isApi = preg_match('~(^|/)[a-z_]*api\.php$~', $rel) || $rel === 'api.php';
    if ($method === 'GET' && !$isApi && !str_contains($rel, '/')) {
        $base = substr($rel, 0, -4);
        header('Location: /' . ($base === 'index' ? '' : $base) . (($q = $_SERVER['QUERY_STRING'] ?? '') !== '' ? "?$q" : ''), true, 302);
        return true;
    }
    bc_run($app, $rel);
    return true;
}
// Halaman tanpa ekstensi (didahulukan dari folder bernama sama, mis. brandkit/ vs brandkit.php)
$page = rtrim($rel, '/');
if ($page !== '' && is_file("$app/$page.php") && !str_contains($page, '/')) {
    bc_run($app, "$page.php");
    return true;
}
// File statis kode aplikasi (assets/, anim/public/, dll.)
if (is_file("$app/$rel")) {
    bc_send("$app/$rel");
    return true;
}
http_response_code(404);
exit('Not found');
