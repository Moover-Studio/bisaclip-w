<?php
// API halaman Convert (convert.php): ubah format gambar (mis. PNG → JPG, JPG → WEBP). Proses: tools/media_job.php
// → tools/convert_image.py. Penyimpanan & unggahan bersama alat lain: media_tool_lib.php.
require __DIR__ . '/media_tool_lib.php';
require_local();
ensure_dirs();
setup_env();

const CONVERT_TOOL = 'convert';
const CONVERT_MAX = 50 * 1024 * 1024;
const CONVERT_FORMATS = ['jpg', 'png', 'webp', 'avif', 'gif', 'bmp', 'tiff'];
const CONVERT_LOSSY = ['jpg', 'webp', 'avif'];

/** Opsi dari form: format tujuan, kualitas (JPG / WEBP / AVIF), latar untuk gambar transparan yang diubah ke format tanpa transparansi. */
function cv_options(array $in, array $meta): array
{
    $to = in_array($in['to'] ?? '', CONVERT_FORMATS, true) ? $in['to'] : ($meta['out_ext'] ?? 'jpg');
    $q = 100;   // selalu kualitas terbaik (tanpa pilihan kualitas di halaman)
    $bg = in_array($in['bg'] ?? '', ['white', 'black'], true) ? $in['bg'] : ($meta['bg'] ?? 'white');
    return ['out_ext' => $to, 'quality' => $q, 'bg' => $bg];
}

$action = (string) ($_GET['action'] ?? '');
switch ($action) {
    case 'upload':
        $rx = mt_receive(CONVERT_TOOL, 0);
        if ($rx['size'] > CONVERT_MAX) {
            mt_respond(['error' => 'Ukuran gambar maksimal ' . mt_mb(CONVERT_MAX) . '.'], 400);
        }
        $info = @getimagesize($rx['path']);
        $ext = MT_IMAGE_EXT_ALL[$info[2] ?? 0] ?? null;
        if (!$ext) {
            mt_respond(['error' => 'Format gambar harus JPG, PNG, WEBP, AVIF, GIF, BMP, atau TIFF.'], 400);
        }
        // Format asal dipilih manual di halaman: file dengan format lain ditolak
        $from = (string) ($_POST['from'] ?? '');
        if (in_array($from, CONVERT_FORMATS, true) && $ext !== $from) {
            mt_respond(['error' => 'File ini bukan ' . strtoupper($from) . '.'], 400);
        }
        $meta = ['w' => (int) $info[0], 'h' => (int) $info[1]];
        $id = mt_create(CONVERT_TOOL, $rx, 'image', $ext, $meta + cv_options($_POST, $meta));
        mt_spawn(CONVERT_TOOL, $id);
        mt_respond(['item' => mt_item(CONVERT_TOOL, $id)]);

    case 'list':
        mt_respond(['items' => mt_list(CONVERT_TOOL)]);

    case 'retry':
        // Ubah ulang (mis. ke format lain)
        $id = (string) ($_POST['id'] ?? '');
        $dir = mt_dir(CONVERT_TOOL, $id);
        $meta = mt_meta($dir);
        @unlink("$dir/out." . ($meta['out_ext'] ?? ''));
        mt_write_meta($dir, cv_options($_POST, $meta) + $meta);
        mt_spawn(CONVERT_TOOL, $id);
        mt_respond(['item' => mt_item(CONVERT_TOOL, $id)]);

    case 'delete':
        mt_delete(CONVERT_TOOL, (string) ($_POST['id'] ?? ''));
        mt_respond(['ok' => true]);

    case 'file':
        $id = (string) ($_GET['id'] ?? '');
        $which = in_array($_GET['which'] ?? '', ['out', 'thumb'], true) ? $_GET['which'] : 'in';
        mt_serve(CONVERT_TOOL, $id, $which, !empty($_GET['dl']), '');
}
mt_respond(['error' => 'Aksi tidak dikenal.'], 400);
