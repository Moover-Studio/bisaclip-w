<?php
// Konfigurasi utama bisaclip (local only)


/*
 * Platform: macOS (XAMPP + Homebrew), Linux / Windows lewat WSL2 (Apache + tools di /usr/local/bin),
 * atau Windows asli (XAMPP for Windows + tools di storage/bin, perintah dijalankan lewat Git Bash; lihat install/setup-windows.ps1).
 * Apache berjalan sebagai user lain ("daemon" di Mac, "www-data" di Linux), jadi semua binary pakai path absolut.
 * Path bisa ditimpa lewat storage/tools.json, mis. {"ffmpeg": "/opt/ffmpeg/bin/ffmpeg"}.
 */
define('IS_MAC', PHP_OS_FAMILY === 'Darwin');
define('IS_WSL', PHP_OS_FAMILY === 'Linux' && stripos((string) @file_get_contents('/proc/version'), 'microsoft') !== false);
define('IS_WIN', PHP_OS_FAMILY === 'Windows');

// Windows: path memakai garis miring "/" (C:/xampp/htdocs/...) supaya aman dipakai di PHP, Git Bash, dan semua tool
define('APP_DIR', IS_WIN ? str_replace('\\', '/', __DIR__) : __DIR__);
// Aplikasi desktop (desktop/, BisaClip.app): kode di dalam aplikasi (hanya-baca), data user (storage, downloads, previews, avatars)
// di folder terpisah yang dikirim launcher lewat BISACLIP_DATA, mis. ~/Library/Application Support/BisaClip.
// Tool bawaan aplikasi (php, ffmpeg, yt-dlp, whisper-cli, node, python) ada di BISACLIP_BIN. Versi XAMPP: keduanya kosong.
define('DESKTOP_APP', (string) getenv('BISACLIP_DATA') !== '');
define('DATA_DIR', DESKTOP_APP ? rtrim(str_replace('\\', '/', (string) getenv('BISACLIP_DATA')), '/') : APP_DIR);
define('APP_BIN', rtrim(str_replace('\\', '/', (string) getenv('BISACLIP_BIN')), '/'));
define('DOWNLOAD_DIR', DATA_DIR . '/downloads');
define('STORAGE_DIR', DATA_DIR . '/storage');
define('JOBS_DIR', STORAGE_DIR . '/jobs');
define('TMP_DIR', STORAGE_DIR . '/tmp');
define('BIN_DIR', APP_BIN !== '' ? APP_BIN : (IS_MAC ? '/opt/homebrew/bin' : (IS_WIN ? STORAGE_DIR . '/bin' : '/usr/local/bin')));


/** Path absolut sebuah tool: storage/tools.json → kandidat per platform → BIN_DIR. */
function tool_path(string $name, array $candidates = []): string
{
    static $over = null;
    $over ??= (array) json_decode((string) @file_get_contents(STORAGE_DIR . '/tools.json'), true);
    if (!empty($over[$name])) {
        return $over[$name];
    }
    // Aplikasi desktop: tool bawaan aplikasi selalu didahulukan
    if (APP_BIN !== '' && is_file(APP_BIN . "/$name" . (IS_WIN ? '.exe' : ''))) {
        return APP_BIN . "/$name" . (IS_WIN ? '.exe' : '');
    }
    if (IS_WIN) {
        foreach (array_merge($candidates, [BIN_DIR . "/$name.exe"]) as $c) {
            if (is_file($c)) {
                return $c;
            }
        }
        return BIN_DIR . "/$name.exe";
    }
    foreach (array_merge($candidates, [BIN_DIR . "/$name", "/usr/local/bin/$name", "/usr/bin/$name"]) as $c) {
        if (is_file($c)) {
            return $c;
        }
    }
    return BIN_DIR . "/$name";
}

/* ---------- Menjalankan perintah terminal di semua platform ----------
 * Semua perintah ditulis dengan sintaks POSIX (sh). Mac / Linux: fungsi bawaan PHP apa adanya.
 * Windows asli: perintah dijalankan lewat Git Bash (bash.exe dari Git for Windows) dari file skrip sementara,
 * dan output dibaca lewat file (stream_select tidak bisa dipakai untuk pipe proses di Windows).
 */
define('BASH', IS_WIN ? tool_path('bash', [
    'C:/Program Files/Git/bin/bash.exe',
    str_replace('\\', '/', (string) getenv('LOCALAPPDATA')) . '/Programs/Git/bin/bash.exe',
    'C:/Program Files (x86)/Git/bin/bash.exe',
]) : '/bin/sh');
if (IS_WIN) {
    // Git Bash tidak boleh mengubah argumen yang mirip path POSIX (mis. "/xyz") jadi path Windows
    putenv('MSYS_NO_PATHCONV=1');
    putenv('MSYS2_ARG_CONV_EXCL=*');
}

/** Kutip satu argumen untuk shell POSIX (sama persis dengan escapeshellarg di Mac/Linux, juga dipakai di Windows lewat Git Bash). */
/**
 * curl_init + sertifikat CA. XAMPP Windows sering tidak punya curl.cainfo di php.ini sehingga semua
 * HTTPS (Gemini, ElevenLabs) gagal "SSL certificate problem". Fallback: bundle CA dari XAMPP atau Git for Windows.
 */
function http_init(string $url)
{
    if (!function_exists('curl_init')) {
        throw new RuntimeException('Ekstensi PHP curl belum aktif: buka php.ini XAMPP, hapus ; di depan extension=curl, lalu restart Apache.');
    }
    $ch = curl_init($url);
    if (IS_WIN && $ca = http_ca_file()) {
        curl_setopt($ch, CURLOPT_CAINFO, $ca);
    }
    return $ch;
}

function http_ca_file(): string
{
    static $ca = null;
    if ($ca !== null) {
        return $ca;
    }
    $ini = (string) ini_get('curl.cainfo');
    if ($ini !== '' && is_file($ini)) {
        return $ca = '';
    }
    $xampp = dirname(PHP_BINDIR);
    foreach ([STORAGE_DIR . '/cacert.pem', $xampp . '/apache/bin/curl-ca-bundle.crt', 'C:/xampp/apache/bin/curl-ca-bundle.crt',
        dirname(BASH, 2) . '/mingw64/etc/ssl/certs/ca-bundle.crt', dirname(BASH, 2) . '/mingw64/ssl/certs/ca-bundle.crt',
        'C:/Program Files/Git/mingw64/etc/ssl/certs/ca-bundle.crt'] as $f) {
        if (is_file($f)) {
            return $ca = $f;
        }
    }
    return $ca = '';
}

function sh_arg(string $s): string
{
    return "'" . str_replace("'", "'\\''", $s) . "'";
}

/** Path file untuk ditulis di dalam filtergraph ffmpeg (movie=, ass=filename=, fontsdir=): "C:" di Windows harus di-escape. */
function ff_path(string $p): string
{
    if (!IS_WIN) {
        return $p;
    }
    $p = str_replace('\\', '/', $p);
    return preg_match('/^[A-Za-z]:/', $p) ? $p[0] . '\\\\:' . substr($p, 2) : $p;
}

/**
 * Windows: jalankan perintah sh lewat Git Bash. Output (stdout, atau stdout+stderr kalau $merge) ditulis ke file,
 * $onChunk dipanggil untuk tiap potongan output baru, $stop() dicek berkala: kalau mengembalikan string tidak kosong,
 * proses dihentikan. Mengembalikan [exit_code, alasan_berhenti|null].
 */
function win_run(string $cmd, ?callable $onChunk = null, ?callable $stop = null, bool $merge = false): array
{
    @mkdir(TMP_DIR, 0777, true);
    $base = TMP_DIR . '/sh-' . getmypid() . '-' . bin2hex(random_bytes(5));
    $script = "$base.sh";
    $out = "$base.out";
    file_put_contents($script, "{\n$cmd\n} > " . sh_arg($out) . ' 2>' . ($merge ? '&1' : '/dev/null') . "\n");
    $proc = proc_open([BASH, '--noprofile', '--norc', $script],
        [0 => ['file', 'NUL', 'r'], 1 => ['file', 'NUL', 'w'], 2 => ['file', 'NUL', 'w']], $pipes, null, null, ['bypass_shell' => true]);
    if (!is_resource($proc)) {
        @unlink($script);
        return [1, null];
    }
    $pos = 0;
    $fh = null;
    $code = -1;
    $stopped = null;
    $read = function () use (&$fh, &$pos, $out, $onChunk) {
        $fh = $fh ?: @fopen($out, 'rb');
        if (!$fh) {
            return;
        }
        fseek($fh, $pos);
        $chunk = (string) stream_get_contents($fh);
        if ($chunk !== '') {
            $pos += strlen($chunk);
            $onChunk && $onChunk($chunk);
        }
    };
    while (true) {
        $st = proc_get_status($proc);
        $read();
        if (!$st['running']) {
            $code = (int) $st['exitcode'];
            break;
        }
        if ($stop && ($why = $stop())) {
            proc_kill($proc);
            $stopped = $why;
            break;
        }
        usleep($pos ? 150000 : 50000);
    }
    $read();
    $fh && fclose($fh);
    proc_close($proc);
    @unlink($script);
    @unlink($out);
    return [$code, $stopped];
}

/** Pengganti shell_exec(): stdout perintah, atau null kalau kosong. */
function sh_out(string $cmd): string|false|null
{
    if (!IS_WIN) {
        return shell_exec($cmd);
    }
    $buf = '';
    win_run($cmd, function ($c) use (&$buf) { $buf .= $c; });
    return $buf === '' ? null : $buf;
}

/** Pengganti exec(): baris output ditambahkan ke $output, kode keluar di $code, mengembalikan baris terakhir. */
function sh_exec(string $cmd, ?array &$output = null, ?int &$code = null): string|false
{
    if (!IS_WIN) {
        return exec($cmd, $output, $code);
    }
    $buf = '';
    [$code] = win_run($cmd, function ($c) use (&$buf) { $buf .= $c; });
    $lines = $buf === '' ? [] : array_map('rtrim', preg_split('/\r?\n/', rtrim($buf, "\r\n")));
    $output = array_merge(is_array($output) ? $output : [], $lines);
    return $lines ? end($lines) : '';
}

/** Hentikan proses dari proc_open beserta semua anak prosesnya (Windows: taskkill satu pohon proses). */
function proc_kill($proc, int $signal = 15): void
{
    if (!IS_WIN) {
        proc_terminate($proc, $signal);
        return;
    }
    $st = proc_get_status($proc);
    if (!empty($st['pid'])) {
        exec('taskkill /F /T /PID ' . (int) $st['pid'] . ' >NUL 2>&1');
    }
}

/**
 * Mulai perintah sh tanpa menunggu selesai; kembalikan resource proc_open (cek dengan proc_get_status, hentikan dengan proc_kill).
 * Output perintah harus diarahkan sendiri di $cmd (mis. "> file 2>&1"). Windows: lewat Git Bash dari file skrip yang menghapus dirinya sendiri.
 */
function sh_start(string $cmd)
{
    if (!IS_WIN) {
        return proc_open(['/bin/sh', '-c', $cmd], [], $pipes);
    }
    @mkdir(TMP_DIR, 0777, true);
    $script = TMP_DIR . '/sh-' . getmypid() . '-' . bin2hex(random_bytes(5)) . '.sh';
    file_put_contents($script, $cmd . "\nrm -f \"\$0\"\n");
    return proc_open([BASH, '--noprofile', '--norc', $script],
        [0 => ['file', 'NUL', 'r'], 1 => ['file', 'NUL', 'w'], 2 => ['file', 'NUL', 'w']], $pipes, null, null, ['bypass_shell' => true]);
}

/** Jalankan PHP CLI di latar belakang (worker), tidak ditunggu. Output ditambahkan ke $log. */
function spawn_php(array $args, string $log): void
{
    spawn_bg(array_merge([PHP_CLI], $args), $log);
}

/** Jalankan program apa pun ($argv[0] = path program) di latar belakang, tidak ditunggu. Output ditambahkan ke $log. */
function spawn_bg(array $argv, string $log): void
{
    if (!IS_WIN) {
        // Tanpa nohup: di macOS nohup gagal saat dijalankan dari Apache (tidak ada terminal)
        exec(implode(' ', array_map('sh_arg', $argv)) . ' < /dev/null >> ' . sh_arg($log) . ' 2>&1 &');
        return;
    }
    // Tanpa pipe (supaya request tidak menunggu proses selesai) dan tanpa jendela konsol baru
    proc_open($argv, [0 => ['file', 'NUL', 'r'], 1 => ['file', $log, 'a'], 2 => ['file', $log, 'a']],
        $pipes, APP_DIR, null, ['bypass_shell' => true]);
}

define('YTDLP', tool_path('yt-dlp'));
// Cookies YouTube (format Netscape cookies.txt, diisi di Pengaturan → API key). Dipakai kalau YouTube meminta
// "Sign in to confirm you're not a bot" untuk IP komputer ini.
define('YT_COOKIES', STORAGE_DIR . '/youtube-cookies.txt');

/** Perintah yt-dlp siap pakai (sudah di-escape), otomatis menyertakan --cookies kalau file cookies terpasang. */
function ytdlp_cmd(): string
{
    $cmd = sh_arg(YTDLP);
    if (is_file(YT_COOKIES) && filesize(YT_COOKIES) > 0) {
        $cmd .= ' --cookies ' . sh_arg(YT_COOKIES);
    }
    return $cmd;
}

/** Baris "ERROR:" terakhir dari keluaran yt-dlp (log [youtube] … dibuang), sudah diterjemahkan untuk user. */
function ytdlp_tail_error(string $out, string $fallback): string
{
    $lines = preg_split('/\R/', trim($out)) ?: [];
    foreach (array_reverse($lines) as $line) {
        if (stripos($line, 'ERROR') !== false) {
            return ytdlp_error(trim(preg_replace('/^.*?ERROR:\s*(\[[^\]]*\]\s*[\w-]+:\s*)?/', '', $line)));
        }
    }
    $all = implode("\n", $lines);
    return ($msg = ytdlp_error($all)) !== $all ? $msg : $fallback;
}

/** Pesan error yt-dlp yang lebih jelas untuk user (mis. diblokir sebagai bot oleh YouTube). */
function ytdlp_error(string $msg): string
{
    if (preg_match('/not a bot|Sign in to confirm|cookies-from-browser/i', $msg)) {
        return is_file(YT_COOKIES)
            ? 'YouTube masih meminta login (cookies YouTube sudah kedaluwarsa atau ditolak). Perbarui cookies di Pengaturan → API key, lalu coba lagi.'
            : 'YouTube memblokir sementara koneksi internet ini karena dianggap bot. Pasang cookies YouTube di Pengaturan → API key, lalu coba lagi.';
    }
    if (preg_match('/\[TikTok\].*(403|Forbidden)/is', $msg)) {
        return 'TikTok sedang menolak permintaan dari koneksi ini (dianggap bot, biasanya hanya sebentar). Tunggu 1–2 menit lalu klik Cek link lagi. Kalau tetap gagal, pastikan videonya publik (bukan privat/khusus teman).';
    }
    return $msg;
}
define('FFMPEG', tool_path('ffmpeg'));
define('FFPROBE', tool_path('ffprobe'));
// Mac: ffmpeg-full (keg-only) khusus untuk membakar subtitle ASS, karena ffmpeg Homebrew biasa tidak punya libass.
// Linux: build statis ffmpeg sudah lengkap (libass, NVENC), jadi sama dengan FFMPEG.
define('FFMPEG_FULL', IS_MAC && APP_BIN === '' ? tool_path('ffmpeg-full', ['/opt/homebrew/opt/ffmpeg-full/bin/ffmpeg']) : FFMPEG);
// Whisper lokal untuk transkrip per kata (subtitle animasi)
define('WHISPER_CLI', tool_path('whisper-cli'));
// Rhubarb Lip Sync (opsional): bentuk mulut tokoh Clip animasi. Folder berisi program + res/ (model suara)
define('RHUBARB', tool_path('rhubarb', array_map(fn($d) => "$d/rhubarb/rhubarb" . (IS_WIN ? '.exe' : ''), [BIN_DIR, STORAGE_DIR . '/bin'])));
define('WHISPER_MODEL', STORAGE_DIR . '/models/ggml-large-v3-turbo-q5_0.bin');
// Python + OpenCV untuk deteksi wajah pembicara (crop vertikal otomatis)
define('PYTHON', APP_BIN !== '' && is_file(APP_BIN . '/python/bin/python3') ? APP_BIN . '/python/bin/python3'
    : STORAGE_DIR . (IS_WIN ? '/venv/Scripts/python.exe' : '/venv/bin/python'));
define('FACE_MODEL', is_file(STORAGE_DIR . '/models/face_detection_yunet.onnx') || APP_BIN === '' ? STORAGE_DIR . '/models/face_detection_yunet.onnx' : APP_BIN . '/models/face_detection_yunet.onnx');
define('PHP_CLI', tool_path('php', IS_MAC ? ['/Applications/XAMPP/xamppfiles/bin/php']
    : (IS_WIN ? [str_replace('\\', '/', PHP_BINDIR) . '/php.exe', 'C:/xampp/php/php.exe'] : [PHP_BINDIR . '/php'])));

/*
 * Encoder hardware. Kode memakai argumen VideoToolbox (Mac) sebagai acuan; di Linux/WSL diterjemahkan ke NVENC
 * (GPU NVIDIA) dengan setelan kualitas tertinggi. Tanpa GPU yang didukung, encoder hardware dilewati dan
 * cadangan software (x264/x265, kualitas sama atau lebih tinggi, hanya lebih lambat) yang dipakai.
 */
function hw_encoders(): array
{
    static $hw = null;
    if ($hw !== null) {
        return $hw;
    }
    if (IS_MAC) {
        return $hw = ['kind' => 'videotoolbox'];
    }
    $cache = STORAGE_DIR . '/hwenc.json';
    $key = FFMPEG . '|' . @filemtime(FFMPEG);
    $c = json_decode((string) @file_get_contents($cache), true);
    if (is_array($c) && ($c['key'] ?? '') === $key && time() - ($c['at'] ?? 0) < 7 * 86400) {
        return $hw = $c;
    }
    $test = function (string $args): bool {
        sh_exec(sh_arg(FFMPEG) . ' -hide_banner -nostdin -loglevel error -f lavfi -i testsrc2=s=1280x720:r=30:d=0.3 -pix_fmt yuv420p '
            . $args . ' -f null - 2>&1', $o, $code);
        return $code === 0;
    };
    $hq = '-preset p7 -tune hq -rc vbr -multipass fullres -spatial-aq 1 -rc-lookahead 32';
    $hw = ['kind' => 'none', 'key' => $key, 'at' => time()];
    if ($test("-c:v h264_nvenc $hq")) {
        $hw = ['kind' => 'nvenc', 'hq' => $hq, 'hevc' => $test("-c:v hevc_nvenc $hq")] + $hw;
    } elseif ($test('-c:v h264_nvenc -preset p7 -rc vbr')) {
        $hw = ['kind' => 'nvenc', 'hq' => '-preset p7 -rc vbr', 'hevc' => $test('-c:v hevc_nvenc -preset p7 -rc vbr')] + $hw;
    }
    @file_put_contents($cache, json_encode($hw));
    @chmod($cache, 0666);
    return $hw;
}

/**
 * Argumen encoder hardware untuk platform ini dari argumen VideoToolbox; null = tidak ada (pakai cadangan software).
 * Bitrate sama (VBR, puncak 1,5x), kualitas konstan "-q:v 65" HEVC → CQ 19 (setara atau lebih tinggi).
 */
function venc(string $vt): ?string
{
    $hw = hw_encoders();
    if ($hw['kind'] === 'videotoolbox') {
        return $vt;
    }
    if ($hw['kind'] !== 'nvenc' || str_contains($vt, 'prores_videotoolbox')) {
        return null;
    }
    $hevc = str_contains($vt, 'hevc_videotoolbox');
    if ($hevc && empty($hw['hevc'])) {
        return null;
    }
    $args = '-c:v ' . ($hevc ? 'hevc_nvenc' : 'h264_nvenc') . ' ' . $hw['hq'];
    if (preg_match('/-b:v (\d+)([kM])/', $vt, $m)) {
        $v = (int) $m[1];
        $args .= " -b:v {$v}{$m[2]} -maxrate " . (int) ceil($v * 1.5) . $m[2] . ' -bufsize ' . ($v * 2) . $m[2];
    } else {
        $args .= ' -cq 19 -b:v 0';
    }
    if (str_contains($vt, '-profile:v high') && !$hevc) {
        $args .= ' -profile:v high';
    }
    if (str_contains($vt, '-tag:v hvc1')) {
        $args .= ' -tag:v hvc1';
    }
    return $args;
}

/** Daftar encoder [hardware, software...]: entri VideoToolbox diterjemahkan ke platform ini atau dilewati. */
function venc_list(array $list): array
{
    return array_values(array_filter(array_map(fn($e) => str_contains($e, '_videotoolbox') ? venc($e) : $e, $list)));
}

// Target durasi clip rekomendasi AI (detik)
const CLIP_MIN_SEC = 45;
const CLIP_MAX_SEC = 75;

// Mode output yang tersedia
const MODES = [
    'edit_h264' => ['label' => 'Siap Edit: H.264 MP4', 'ext' => 'mp4', 'type' => 'video'],
    'edit_prores' => ['label' => 'Siap Edit: ProRes 422 MOV', 'ext' => 'mov', 'type' => 'video'],
    'original' => ['label' => 'Original (tanpa konversi)', 'ext' => null, 'type' => 'video'],
    'audio_wav' => ['label' => 'Audio WAV', 'ext' => 'wav', 'type' => 'audio'],
    'audio_mp3' => ['label' => 'Audio MP3 320kbps', 'ext' => 'mp3', 'type' => 'audio'],
    // Postingan foto (TikTok slideshow, foto / carousel Instagram, postingan YouTube) & thumbnail video. Lihat image_dl_lib.php
    'images' => ['label' => 'Foto', 'ext' => null, 'type' => 'image'],
];

function setup_env(): void
{
    // Environment untuk yt-dlp / deno / ffmpeg saat dijalankan sebagai user daemon
    if (IS_WIN) {
        // Windows: tool di storage/bin didahulukan, PATH sistem (System32, driver GPU) tetap ada
        putenv('PATH=' . str_replace('/', '\\', BIN_DIR) . ';' . getenv('PATH'));
        putenv('PYTHONIOENCODING=utf-8');
    } else {
        putenv('PATH=' . BIN_DIR . ':/usr/local/bin:/usr/bin:/bin' . (IS_MAC ? '' : ':/usr/lib/wsl/lib'));
    }
    putenv('HOME=' . STORAGE_DIR);
    putenv('XDG_CACHE_HOME=' . STORAGE_DIR . '/cache');
    putenv('DENO_DIR=' . STORAGE_DIR . '/deno');
    putenv('LANG=en_US.UTF-8');
    putenv('LC_ALL=en_US.UTF-8');
}

function ensure_dirs(): void
{
    foreach ([DOWNLOAD_DIR, STORAGE_DIR, JOBS_DIR, TMP_DIR, DATA_DIR . '/previews', DATA_DIR . '/avatars'] as $dir) {
        if (!is_dir($dir)) {
            @mkdir($dir, 0777, true);
        }
    }
}

/**
 * API key Gemini yang dipakai: milik user (storage/gemini.key, diisi di Pengaturan) atau key bawaan internal
 * (storage/gemini.default.key, ikut file library dari export-library.sh; tidak pernah masuk git). Kosong = belum ada.
 */
function gemini_api_key(): string
{
    $own = trim((string) @file_get_contents(STORAGE_DIR . '/gemini.key'));
    return $own !== '' ? $own : gemini_default_key();
}

/**
 * Key bawaan tim: storage/gemini.default.key (dari file library), atau, di aplikasi desktop, key yang ikut dibungkus
 * saat build (defaults/gemini.default.key di dalam BisaClip.app, lihat desktop/scripts/stage-app.sh) supaya user baru
 * bisa langsung membuat clip tanpa mengisi apa pun. Key milik user sendiri (Pengaturan) selalu didahulukan.
 */
function gemini_default_key(): string
{
    $k = trim((string) @file_get_contents(STORAGE_DIR . '/gemini.default.key'));
    if ($k === '' && DESKTOP_APP) {
        $k = trim((string) @file_get_contents(APP_DIR . '/defaults/gemini.default.key'));
    }
    return $k;
}

function require_local(): void
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    if (!in_array($ip, ['127.0.0.1', '::1'], true) && !(IS_WSL && $ip === wsl_host_ip())) {
        http_response_code(403);
        exit('Akses hanya dari laptop ini.');
    }
}

/** WSL2: IP Windows (gateway default) — browser di Windows bisa tampil dengan IP ini, bukan 127.0.0.1. */
function wsl_host_ip(): string
{
    foreach (file('/proc/net/route') ?: [] as $line) {
        $f = preg_split('/\s+/', trim($line));
        if (($f[1] ?? '') === '00000000' && isset($f[2]) && $f[2] !== '00000000') {
            return implode('.', array_reverse(array_map('hexdec', str_split($f[2], 2))));
        }
    }
    return '';
}

/**
 * Rapikan link jadi link satu video. Link YouTube pencarian/playlist/channel ditolak, karena
 * yt-dlp akan mencoba membaca semua isinya dan prosesnya bisa tidak pernah selesai.
 * Mengembalikan [url_bersih, null] atau [null, pesan_error].
 */
function normalize_video_url(string $url): array
{
    $url = trim($url);
    if (!preg_match('#^https?://#i', $url) || !filter_var($url, FILTER_VALIDATE_URL)) {
        return [null, 'Link tidak valid.'];
    }
    $host = strtolower((string) parse_url($url, PHP_URL_HOST));
    $host = preg_replace('/^(www|m|music)\./', '', $host);
    $path = (string) parse_url($url, PHP_URL_PATH);
    parse_str((string) parse_url($url, PHP_URL_QUERY), $q);

    $isYoutube = in_array($host, ['youtube.com', 'youtu.be', 'youtube-nocookie.com'], true);
    if (!$isYoutube) {
        return [$url, null]; // situs lain yang didukung yt-dlp
    }

    $id = null;
    if ($host === 'youtu.be') {
        $id = trim($path, '/');
    } elseif (!empty($q['v'])) {
        $id = (string) $q['v'];
    } elseif (preg_match('#^/(shorts|live|embed|v)/([^/?]+)#', $path, $m)) {
        $id = $m[2];
    }
    if ($id !== null && preg_match('/^[A-Za-z0-9_-]{11}$/', $id)) {
        return ["https://www.youtube.com/watch?v=$id", null];
    }

    if (str_starts_with($path, '/results')) {
        return [null, 'Ini link halaman pencarian YouTube. Buka salah satu videonya dulu, lalu salin link video tersebut.'];
    }
    if (str_starts_with($path, '/playlist') || !empty($q['list'])) {
        return [null, 'Ini link playlist. Buka salah satu videonya dulu, lalu salin link video tersebut.'];
    }
    if (preg_match('#^/(@|channel/|c/|user/)#', $path)) {
        return [null, 'Ini link channel. Buka salah satu videonya dulu, lalu salin link video tersebut.'];
    }
    return [null, 'Link YouTube ini bukan link video. Gunakan link seperti youtube.com/watch?v=… atau youtu.be/…'];
}

/**
 * Jalankan perintah dengan batas waktu. Kalau lewat batas, proses dihentikan paksa.
 * Mengembalikan [exit_code, output, timed_out].
 */
function run_with_timeout(string $cmd, int $seconds): array
{
    if (IS_WIN) {
        $out = '';
        $deadline = microtime(true) + $seconds;
        [$code, $stopped] = win_run($cmd, function ($c) use (&$out) { $out .= $c; },
            fn() => microtime(true) > $deadline ? 'timeout' : null, true);
        return [$stopped ? 124 : $code, $out, (bool) $stopped];
    }
    $proc = proc_open('exec ' . $cmd . ' 2>&1', [1 => ['pipe', 'w']], $pipes);
    if (!is_resource($proc)) {
        return [1, 'Gagal menjalankan proses', false];
    }
    stream_set_blocking($pipes[1], false);
    $out = '';
    $deadline = microtime(true) + $seconds;
    $timedOut = false;
    while (true) {
        $read = [$pipes[1]];
        $w = $e = null;
        if (stream_select($read, $w, $e, 0, 300000) > 0) {
            $chunk = fread($pipes[1], 1 << 20);
            if ($chunk !== false && $chunk !== '') {
                $out .= $chunk;
            }
        }
        if (feof($pipes[1])) {
            break;
        }
        if (microtime(true) > $deadline) {
            $timedOut = true;
            proc_kill($proc, 9);
            break;
        }
    }
    fclose($pipes[1]);
    $code = proc_close($proc);
    return [$timedOut ? 124 : $code, $out, $timedOut];
}

function job_path(string $id): string
{
    return JOBS_DIR . '/' . $id . '.json';
}

function valid_job_id(string $id): bool
{
    return (bool) preg_match('/^[a-f0-9]{16}$/', $id);
}

function read_job(string $id): ?array
{
    $path = job_path($id);
    if (!is_file($path)) {
        return null;
    }
    $data = json_decode((string) file_get_contents($path), true);
    return is_array($data) ? $data : null;
}

function write_job(array $job): void
{
    // Tulis atomik supaya polling tidak membaca file setengah jadi
    $path = job_path($job['id']);
    $tmp = $path . '.' . getmypid() . '.tmp';
    file_put_contents($tmp, json_encode($job, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    @chmod($tmp, 0666);
    // Windows: rename gagal sesaat kalau file tujuan sedang dibaca proses lain (polling); coba lagi sebentar
    for ($i = 0; !@rename($tmp, $path) && $i < 20; $i++) {
        usleep(50000);
    }
    @unlink($tmp);
}

// Pesan untuk semua error karena internet (sinyal Wi-Fi lemah, koneksi putus, DNS gagal, waktu habis), pengganti pesan teknis
// dari yt-dlp / curl / Gemini. Dipakai respond() di api.php (+ tanda 'net' supaya halaman memunculkan dialog) & update_job().
const NET_ERROR_MSG = 'Koneksi internet bermasalah (sinyal lemah atau terputus). Cek koneksi Wi-Fi kamu, lalu coba lagi.';

function is_net_error(string $msg): bool
{
    if (preg_match('/HTTP Error [45]\d\d|HTTP [45]\d\d\b/i', $msg) && !preg_match('/HTTP Error 5\d\d|HTTP 5\d\d/i', $msg)) {
        return false;   // ditolak situsnya (403/404/429), bukan masalah koneksi
    }
    return (bool) preg_match('/Could not resolve|resolve host|nodename nor servname|Name or service not known|name resolution|getaddrinfo'
        . '|Network is unreachable|No route to host|network is down|Connection (timed out|reset|refused|aborted|broken)|connection was reset'
        . '|Operation timed out|Read timed out|timed out after|urlopen error|Failed to connect|SSL_ERROR_SYSCALL|EOF occurred in violation'
        . '|Remote end closed|RemoteDisconnected|IncompleteRead|Max retries exceeded|HTTPSConnectionPool|cURL error (6|7|28|35|52|56)\b'
        . '|Errno (8|50|51|54|60|61|64|65)\b|Software caused connection abort|Empty reply from server|Recv failure|Send failure'
        . '|transfer closed with|Connection closed abruptly|ERR_INTERNET_DISCONNECTED/i', $msg);
}

function friendly_error(string $msg): string
{
    return is_net_error($msg) ? NET_ERROR_MSG : $msg;
}

function update_job(string $id, array $changes): array
{
    if (isset($changes['error']) && is_string($changes['error'])) {
        $changes['error'] = friendly_error($changes['error']);
    }
    $job = read_job($id) ?? ['id' => $id];
    $job = array_merge($job, $changes, ['updated_at' => time()]);
    write_job($job);
    return $job;
}

function safe_filename(string $name): string
{
    $name = preg_replace('/[\/\\\\:*?"<>|\x00-\x1F]+/u', ' ', $name);
    $name = trim(preg_replace('/\s+/u', ' ', $name), " .");
    if (mb_strlen($name) > 150) {
        $name = trim(mb_substr($name, 0, 150));
    }
    return $name !== '' ? $name : 'video';
}

function unique_path(string $dir, string $base, string $ext): string
{
    // Nama file langsung "dipesan" (dibuat kosong) supaya dua job paralel tidak dapat nama yang sama
    for ($i = 1; ; $i++) {
        $path = $i === 1 ? "$dir/$base.$ext" : "$dir/$base ($i).$ext";
        $fh = @fopen($path, 'x');
        if ($fh) {
            fclose($fh);
            @chmod($path, 0666);
            return $path;
        }
    }
}

function rrmdir(string $dir): void
{
    if (!is_dir($dir)) {
        return;
    }
    foreach (scandir($dir) as $f) {
        if ($f === '.' || $f === '..') {
            continue;
        }
        $p = "$dir/$f";
        is_dir($p) ? rrmdir($p) : @unlink($p);
    }
    @rmdir($dir);
}

/** Ikon tombol dari sprite assets/icons.svg (pasangan PHP untuk ic() di common.js). */
function icon(string $name): string
{
    return '<svg class="i" aria-hidden="true"><use href="assets/icons.svg?v=' . filemtime(APP_DIR . '/assets/icons.svg') . '#' . $name . '"/></svg>';
}

/* ---------- Pengaturan aplikasi (storage/settings.json) ---------- */

/** Pilihan kompresi hasil clip. Ukuran = perkiraan per menit clip 2K 60fps (hasil tes VMAF). */
const CLIP_CODECS = [
    'hevc' => ['name' => 'Hemat maksimal · HEVC', 'tag' => 'Rekomendasi untuk Mac',
        'desc' => 'File sekitar 9x lebih kecil, ketajaman tetap sama di mata. Lancar di Mac, iPhone, CapCut dan upload TikTok/IG/YouTube. Sebagian PC Windows butuh codec HEVC tambahan.',
        'size' => '± 40 MB / menit'],
    'h264' => ['name' => 'Seimbang · H.264', 'tag' => 'Rekomendasi untuk Windows',
        'desc' => 'File sekitar 3x lebih kecil, ketajaman tetap sama di mata. Bisa diputar dan diedit di semua perangkat, termasuk Windows.',
        'size' => '± 120 MB / menit'],
    'max' => ['name' => 'Kualitas maksimal · H.264', 'tag' => 'Untuk editing lanjut',
        'desc' => 'Bitrate sangat tinggi, cocok kalau clip masih diolah lagi di After Effects atau Premiere. File paling besar.',
        'size' => '± 390 MB / menit'],
];

function read_settings(): array
{
    $s = json_decode((string) @file_get_contents(STORAGE_DIR . '/settings.json'), true);
    return (is_array($s) ? $s : []) + ['clip_codec' => 'hevc'];
}

function write_settings(array $changes): array
{
    $s = array_merge(read_settings(), $changes);
    file_put_contents(STORAGE_DIR . '/settings.json', json_encode($s, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX);
    return $s;
}

/**
 * Encoder hasil akhir clip sesuai pengaturan kompresi: [hardware (VideoToolbox / NVENC), cadangan software].
 * $mbps = bitrate kualitas maksimal dari video_bitrate(); mode lain memakai kualitas konstan / bitrate hemat.
 */
function clip_encoders(int $mbps, ?string $codec = null): array
{
    $codec ??= read_settings()['clip_codec'];
    if ($codec === 'hevc') {
        return venc_list(['-c:v hevc_videotoolbox -tag:v hvc1 -q:v 65', '-c:v libx265 -crf 20 -preset fast -tag:v hvc1']);
    }
    if ($codec === 'h264') {
        $lean = max(4, (int) round($mbps * 0.3)); // 2K 60fps: 53 -> 16 Mbps (VMAF 97,7)
        return venc_list(["-c:v h264_videotoolbox -profile:v high -b:v {$lean}M", '-c:v libx264 -crf 18 -preset medium -profile:v high']);
    }
    return venc_list(["-c:v h264_videotoolbox -profile:v high -b:v {$mbps}M", '-c:v libx264 -crf 16 -preset medium -profile:v high']);
}

/**
 * Penyebab error ffmpeg yang paling informatif dari stderr: baris "Terminating thread / Conversion failed / Error while ..." hanya akibat,
 * jadi yang dicari baris error pertama yang menyebut filter / input / encoder / file. Kosong = baris terakhir.
 */
function ffmpeg_cause(array $tail): string
{
    $lines = array_values(array_filter(array_map('trim', $tail), fn($l) => $l !== '' && !preg_match('/^(frame|fps|stream_|bitrate|total_size|out_time|dup_frames|drop_frames|speed|progress)=/', $l)));
    $noise = '/Terminating thread|Conversion failed|Error while (filtering|processing|decoding)|Nothing was written|Task finished with error|Error closing|could not open encoder$/i';
    foreach ($lines as $l) {
        if (preg_match('/error|invalid|failed|not supported|no such|unable|cannot|could not|mismatch|unknown/i', $l) && !preg_match($noise, $l)) {
            return mb_substr($l, 0, 300);
        }
    }
    return mb_substr((string) end($lines) ?: 'Terjadi kesalahan tidak diketahui.', 0, 300);
}

/* ---------- Konsep clip (modal "Atur clip"): fokus momen yang dicari AI, boleh pilih lebih dari satu ---------- */
// key => [label, penjelasan untuk user, instruksi untuk AI]
const CLIP_CONCEPTS = [
    'podcast' => [
        'bijak' => ['Bijak & quotable', 'Kata-kata bermakna yang enak dikutip',
            'kalimat bijak, nasihat hidup, atau quote yang sangat quotable dan enak dibagikan ulang'],
        'viral' => ['Statement viral', 'Pendapat berani, kontroversial, bikin debat',
            'pernyataan tegas, hot take, opini kontroversial, atau fakta mengejutkan yang memancing komentar & debat'],
        'lucu' => ['Momen lucu', 'Candaan, celetukan, tawa',
            'momen lucu: candaan, celetukan spontan, roasting, atau saat pembicara & host tertawa lepas'],
        'emosional' => ['Emosional', 'Cerita menyentuh, haru, jujur',
            'momen emosional dan menyentuh: cerita personal yang jujur, perjuangan, kehilangan, atau momen haru'],
        'edukasi' => ['Insight & edukasi', 'Tips, fakta, cara, data',
            'insight praktis dan edukatif: tips, langkah-langkah, data/fakta, atau penjelasan yang membuka wawasan'],
        'kisah' => ['Kisah & pengalaman', 'Storytelling yang bikin penasaran',
            'kisah atau pengalaman pribadi dengan alur jelas (awal-konflik-akhir) yang bikin penasaran sampai akhir'],
        'motivasi' => ['Motivasi', 'Membakar semangat & mindset',
            'momen motivasi yang membakar semangat, mengubah mindset, atau mendorong penonton bertindak'],
    ],
    'gaming' => [
        'lucu' => ['Lucu & ngakak', 'Tawa pecah, celetukan, absurd',
            'momen lucu dan ngakak: tawa lepas, celetukan, kejadian absurd, bug/glitch konyol'],
        'tegang' => ['Tegang & jumpscare', 'Deg-degan, kabur, kaget',
            'momen menegangkan: dikejar, darah tipis, detik-detik terakhir, jumpscare, panik'],
        'clutch' => ['Skill & clutch', 'Permainan jago, comeback',
            'momen skill tinggi: clutch, comeback, outplay, keputusan nekat yang berhasil'],
        'fail' => ['Fail & apes', 'Gagal konyol, nasib sial',
            'momen fail: gagal konyol, nasib sial berturut-turut, salah langkah yang fatal tapi kocak'],
        'reaksi' => ['Reaksi heboh', 'Streamer teriak, rage, kaget',
            'reaksi streamer yang heboh: teriak, rage, kaget berlebihan, selebrasi besar'],
        'cerita' => ['Plot twist & cerita', 'Momen cerita game yang mengejutkan',
            'momen alur cerita game: plot twist, adegan dramatis, keputusan penting, ending mengejutkan'],
    ],
];

/**
 * Jenis clip dari info video yt-dlp: 'gaming' kalau YouTube mengategorikan videonya "Gaming", selain itu 'podcast'.
 * Tanpa kategori (jarang): tebak dari kata kunci khas video game di judul & tag.
 */
function detect_clip_style(array $info): string
{
    $cats = array_map(fn($c) => strtolower((string) $c), (array) ($info['categories'] ?? []));
    if ($cats) {
        return in_array('gaming', $cats, true) ? 'gaming' : 'podcast';
    }
    $text = strtolower(($info['title'] ?? '') . ' ' . implode(' ', array_map('strval', (array) ($info['tags'] ?? []))));
    return preg_match('/\b(gameplay|walkthrough|let\'?s play|speedrun|mabar|push rank|ranked|#gaming)\b/', $text) ? 'gaming' : 'podcast';
}

/** Konsep yang valid untuk style tertentu (urutan sesuai daftar). */
function clip_concepts_pick(string $style, array $keys): array
{
    $all = CLIP_CONCEPTS[$style === 'gaming' ? 'gaming' : 'podcast'];
    return array_values(array_filter(array_keys($all), fn($k) => in_array($k, $keys, true)));
}

/* ---------- Gaya caption (modal "Atur clip"): satu gaya untuk judul, hook layar & caption semua clip ---------- */
// key => [label, penjelasan untuk user, instruksi untuk AI]. 'auto' = nada mengikuti jenis tiap clip.
const CAPTION_STYLES = [
    'auto' => ['Otomatis', 'Ikuti jenis tiap clip', ''],
    'entertain' => ['Entertain', 'Kocak, playful, ajak tag teman',
        'menghibur dan playful: bercanda, relate, sindiran ringan, emoji 😂🤣😭, ajak tag teman. Hindari nada menggurui atau terlalu serius'],
    'bijak' => ['Bijak', 'Reflektif, quote, menenangkan',
        'bijak dan reflektif: tenang, dalam, seperti kutipan yang enak disimpan; kalimat singkat yang bikin merenung'],
    'provokatif' => ['Provokatif', 'Pancing debat & komentar',
        'provokatif tapi tidak menghina: pernyataan tegas yang memancing pro-kontra, selalu akhiri caption dengan pertanyaan ke penonton'],
    'story' => ['Storytelling', 'Bikin penasaran sampai akhir',
        'storytelling: buka dengan situasi atau konflik singkat yang bikin penasaran, jangan bocorkan akhirnya, ajak nonton sampai habis'],
    'edukatif' => ['Edukatif', 'Manfaat konkret, ajak simpan',
        'edukatif: janjikan manfaat atau insight konkret, bahasa jelas dan to the point, ajak simpan / share ke teman yang butuh'],
    'hype' => ['Hype', 'Energik, heboh, penuh semangat',
        'hype dan energik: kalimat pendek bertenaga, ekspresif, emoji 🔥😱, terasa heboh dan seru'],
    'santai' => ['Santai gaul', 'Bahasa tongkrongan, akrab',
        'santai dan gaul: seperti ngobrol dengan teman (pakai "gue/lo" atau "aku/kamu" yang akrab), tidak baku, natural'],
    'formal' => ['Profesional', 'Rapi, kredibel, tanpa slang',
        'profesional: bahasa rapi dan kredibel, tanpa slang berlebihan, emoji seperlunya; cocok untuk akun edukasi / bisnis'],
];

/* ---------- Clip campaign brand (modal "Atur clip"): minta AI menyertakan clip yang membahas brand / topik terkaitnya ---------- */
// key => [label, topik terkait bawaan (bisa diubah user di modal)]
const BRAND_CATEGORIES = [
    'skincare' => ['Skincare & kecantikan', ['kulit', 'jerawat', 'wajah', 'glowing', 'penampilan', 'percaya diri', 'self-care', 'rutinitas pagi/malam', 'stres & kurang tidur', 'penuaan']],
    'food' => ['Makanan & minuman', ['makanan', 'kuliner', 'masak', 'lapar', 'kopi', 'jajan', 'diet', 'makan bareng keluarga', 'nongkrong']],
    'finance' => ['Keuangan & investasi', ['uang', 'gaji', 'nabung', 'investasi', 'utang', 'cicilan', 'bisnis', 'pensiun', 'gaya hidup', 'kebebasan finansial']],
    'health' => ['Kesehatan & olahraga', ['kesehatan', 'olahraga', 'gym', 'tidur', 'pola makan', 'berat badan', 'stres', 'energi', 'kesehatan mental']],
    'tech' => ['Gadget & aplikasi', ['HP', 'gadget', 'aplikasi', 'internet', 'media sosial', 'kerja remote', 'produktivitas', 'AI', 'foto & video']],
    'fashion' => ['Fashion', ['pakaian', 'outfit', 'gaya', 'penampilan', 'belanja', 'brand lokal', 'percaya diri', 'first impression']],
    'education' => ['Edukasi & karier', ['belajar', 'kuliah', 'skill', 'karier', 'kerja', 'interview', 'bahasa Inggris', 'sertifikat', 'pindah kerja']],
    'travel' => ['Travel & transportasi', ['liburan', 'jalan-jalan', 'mudik', 'perjalanan', 'hotel', 'pesawat', 'macet', 'kendaraan']],
    'other' => ['Lainnya', []],
];
const BRAND_MODES = ['hard' => 'Sebut brand langsung (hard sell)', 'soft' => 'Bahas topik terkait (soft sell)'];

/** Bersihkan pengaturan campaign brand dari modal; null = tidak aktif. */
function brand_clean(array $in): ?array
{
    $name = mb_substr(trim((string) ($in['name'] ?? '')), 0, 60);
    if (empty($in['enabled']) || $name === '') {
        return null;
    }
    $topics = [];
    foreach (array_slice((array) ($in['topics'] ?? []), 0, 20) as $t) {
        $t = mb_substr(trim(preg_replace('/\s+/u', ' ', (string) $t)), 0, 40);
        if ($t !== '' && !in_array(mb_strtolower($t), array_map('mb_strtolower', $topics), true)) {
            $topics[] = $t;
        }
    }
    $modes = array_values(array_intersect(array_keys(BRAND_MODES), (array) ($in['modes'] ?? [])));
    preg_match_all('/[#@][\p{L}\p{N}_.]+/u', (string) ($in['tags'] ?? ''), $m);
    return [
        'name' => $name,
        'category' => isset(BRAND_CATEGORIES[$in['category'] ?? '']) ? $in['category'] : 'other',
        'topics' => $topics,
        'modes' => $modes ?: array_keys(BRAND_MODES),
        'all' => !empty($in['all']), // true = semua clip harus terkait brand
        'min' => max(1, min(20, (int) ($in['min'] ?? 2))),
        'brief' => mb_substr(trim((string) ($in['brief'] ?? '')), 0, 1500),
        'tags' => array_slice(array_values(array_unique(array_map(fn($t) => rtrim($t, '.'), $m[0]))), 0, 10),
    ];
}

// Experiment produksi: biaya Gemini per panggilan & antrian kirim ke Google Drive
require_once __DIR__ . '/usage_lib.php';

// Jadwal posting ke media sosial lewat Repliz
require_once __DIR__ . '/repliz_lib.php';
