<?php
// API halaman Compress (compress.php): perkecil ukuran file gambar & video. Proses: tools/media_job.php
// (video: H.264 CRF sesuai level; gambar: tools/compress_image.py). Penyimpanan & unggahan: media_tool_lib.php.
require __DIR__ . '/media_tool_lib.php';
require_local();
ensure_dirs();
setup_env();

const COMPRESS_TOOL = 'compress';
const COMPRESS_IMAGE_MAX = 50 * 1024 * 1024;
const COMPRESS_VIDEO_MAX = 2 * 1024 * 1024 * 1024;
const COMPRESS_LEVELS = ['light', 'medium', 'strong'];
const COMPRESS_SIDES = [0, 2560, 1920, 1280];   // ukuran maks. sisi terpanjang (0 = asli)
const COMPRESS_FORMATS = ['auto', 'jpg', 'webp', 'png'];

/** Opsi dari form (level, ukuran maks., format gambar); dipakai saat unggah & saat proses ulang. */
function cp_options(array $in, array $meta): array
{
    $level = in_array($in['level'] ?? '', COMPRESS_LEVELS, true) ? $in['level'] : ($meta['level'] ?? 'medium');
    $side = isset($in['max_side']) && in_array((int) $in['max_side'], COMPRESS_SIDES, true) ? (int) $in['max_side'] : (int) ($meta['max_side'] ?? 0);
    $opt = ['level' => $level, 'max_side' => $side];
    if (($meta['type'] ?? 'image') === 'image') {
        $fmt = in_array($in['format'] ?? '', COMPRESS_FORMATS, true) ? $in['format'] : ($meta['format'] ?? 'auto');
        // Otomatis: JPG tetap JPG, WEBP tetap WEBP, PNG jadi WEBP (transparansi tetap, jauh lebih kecil)
        $opt += ['format' => $fmt, 'out_ext' => $fmt === 'auto' ? ($meta['ext'] === 'png' ? 'webp' : $meta['ext']) : $fmt];
    }
    return $opt;
}

$action = (string) ($_GET['action'] ?? '');
switch ($action) {
    case 'upload':
        $rx = mt_receive(COMPRESS_TOOL, COMPRESS_VIDEO_MAX);
        $info = @getimagesize($rx['path']);
        $ext = MT_IMAGE_EXT[$info[2] ?? 0] ?? null;
        if ($ext) {
            if ($rx['size'] > COMPRESS_IMAGE_MAX) {
                mt_respond(['error' => 'Ukuran gambar maksimal ' . mt_mb(COMPRESS_IMAGE_MAX) . '.'], 400);
            }
            $meta = ['type' => 'image', 'ext' => $ext, 'w' => (int) $info[0], 'h' => (int) $info[1]];
            $id = mt_create(COMPRESS_TOOL, $rx, 'image', $ext, $meta + cp_options($_POST, $meta));
        } else {
            $v = mt_probe_video($rx['path']);
            if (!$v) {
                if (!$rx['uploaded']) {
                    @unlink($rx['path']);
                }
                mt_respond(['error' => 'Format harus gambar (JPG, PNG, WEBP) atau video yang bisa dibaca.'], 400);
            }
            [$w, $h, $dur, $fps] = $v;
            $ext = strtolower(pathinfo($rx['name'], PATHINFO_EXTENSION));
            $meta = ['type' => 'video', 'w' => $w, 'h' => $h, 'dur' => $dur, 'fps' => $fps, 'out_ext' => 'mp4'];
            $id = mt_create(COMPRESS_TOOL, $rx, 'video', in_array($ext, MT_VIDEO_EXT, true) ? $ext : 'mp4', $meta + cp_options($_POST, $meta));
        }
        mt_spawn(COMPRESS_TOOL, $id);
        mt_respond(['item' => mt_item(COMPRESS_TOOL, $id)]);

    case 'list':
        mt_respond(['items' => mt_list(COMPRESS_TOOL)]);

    case 'retry':
        // Proses ulang (mis. dengan level lain)
        $id = (string) ($_POST['id'] ?? '');
        $dir = mt_dir(COMPRESS_TOOL, $id);
        $meta = mt_meta($dir);
        @unlink("$dir/out." . ($meta['out_ext'] ?? $meta['ext']));
        $meta = cp_options($_POST, $meta) + $meta;
        mt_write_meta($dir, $meta);
        mt_spawn(COMPRESS_TOOL, $id);
        mt_respond(['item' => mt_item(COMPRESS_TOOL, $id)]);

    case 'delete':
        mt_delete(COMPRESS_TOOL, (string) ($_POST['id'] ?? ''));
        mt_respond(['ok' => true]);

    case 'file':
        $id = (string) ($_GET['id'] ?? '');
        $which = in_array($_GET['which'] ?? '', ['out', 'thumb'], true) ? $_GET['which'] : 'in';
        mt_serve(COMPRESS_TOOL, $id, $which, !empty($_GET['dl']), '-compressed');
}
mt_respond(['error' => 'Aksi tidak dikenal.'], 400);
