<?php
// API halaman Upscale (upscale.php): gambar & video. Gambar diproses tools/upscale_image.py (AI 2x / 4x per tile),
// video diproses tools/media_job.php (AI super-resolution per frame kalau tersedia, selain itu penskalaan tajam).
// Penyimpanan & unggahan bersama alat Compress: media_tool_lib.php.
require __DIR__ . '/media_tool_lib.php';
require_local();
ensure_dirs();
setup_env();

const UPSCALE_TOOL = 'upscale';
define('UPSCALE_DIR', mt_base(UPSCALE_TOOL));
const UPSCALE_MAX_MB = 30;           // gambar
const UPSCALE_MAX_SIDE = 8192;       // sisi terpanjang hasil gambar
const UPSCALE_MAX_MP = 60;           // megapiksel input gambar maksimal
const UPSCALE_VIDEO_MAX = 500 * 1024 * 1024;
const UPSCALE_VIDEO_DUR = 600;       // detik
const UPSCALE_VIDEO_SIDE = 3840;     // hasil video maks. 4K

/** Perintah super-resolution + ukuran tile maksimal: Mac = tools/superres (Apple, maks. 1920x1080 sekali proses), lainnya Real-ESRGAN. */
function up_superres(): array
{
    if (IS_MAC) {
        $bin = APP_DIR . '/tools/superres';
        return is_executable($bin) ? [[$bin], 1920, 1080] : [[], 1920, 1080];
    }
    return is_file(PYTHON) && is_file(STORAGE_DIR . '/models/realesr-general-x4v3.pth')
        ? [[PYTHON, APP_DIR . '/tools/superres.py'], 512, 512] : [[], 512, 512];
}

function up_start(string $id): void
{
    $dir = UPSCALE_DIR . "/$id";
    $meta = mt_meta($dir);
    @unlink("$dir/out." . ($meta['out_ext'] ?? $meta['ext']));
    if (($meta['type'] ?? 'image') === 'video') {
        mt_spawn(UPSCALE_TOOL, $id);
        return;
    }
    [$sr, $tw, $th] = up_superres();
    file_put_contents("$dir/status.json", json_encode(['state' => 'queued', 'progress' => 0, 'msg' => 'Menunggu antrean…', 't' => time()]));
    spawn_bg([PYTHON, APP_DIR . '/tools/upscale_image.py', "$dir/in.{$meta['ext']}", "$dir/out.{$meta['ext']}",
        (string) $meta['scale'], "$dir/status.json", json_encode($sr, JSON_UNESCAPED_SLASHES), (string) $tw, (string) $th, (string) UPSCALE_MAX_SIDE], STORAGE_DIR . '/upscale.log');
}

$action = (string) ($_GET['action'] ?? '');
switch ($action) {
    case 'upload':
        $rx = mt_receive(UPSCALE_TOOL, UPSCALE_VIDEO_MAX);
        $scale = (int) ($_POST['scale'] ?? 2) === 4 ? 4 : 2;
        $info = @getimagesize($rx['path']);
        $ext = MT_IMAGE_EXT[$info[2] ?? 0] ?? null;
        if ($ext) {
            if ($rx['size'] > UPSCALE_MAX_MB * 1024 * 1024) {
                mt_respond(['error' => 'Ukuran gambar maksimal ' . UPSCALE_MAX_MB . ' MB.'], 400);
            }
            [$w, $h] = [(int) $info[0], (int) $info[1]];
            if ($w * $h > UPSCALE_MAX_MP * 1e6) {
                mt_respond(['error' => 'Gambar terlalu besar (maks. ' . UPSCALE_MAX_MP . ' megapiksel).'], 400);
            }
            if (max($w, $h) >= UPSCALE_MAX_SIDE) {
                mt_respond(['error' => "Gambar sudah sangat besar ({$w}×{$h}), tidak perlu di-upscale."], 400);
            }
            $id = mt_create(UPSCALE_TOOL, $rx, 'image', $ext, ['scale' => $scale, 'w' => $w, 'h' => $h]);
        } else {
            $v = mt_probe_video($rx['path']);
            if (!$v) {
                if (!$rx['uploaded']) { @unlink($rx['path']); }
                mt_respond(['error' => 'Format harus gambar (JPG, PNG, WEBP) atau video yang bisa dibaca.'], 400);
            }
            [$w, $h, $dur, $fps] = $v;
            if ($dur > UPSCALE_VIDEO_DUR) {
                if (!$rx['uploaded']) { @unlink($rx['path']); }
                mt_respond(['error' => 'Durasi video maksimal ' . (UPSCALE_VIDEO_DUR / 60) . ' menit.'], 400);
            }
            if (max($w, $h) >= UPSCALE_VIDEO_SIDE) {
                if (!$rx['uploaded']) { @unlink($rx['path']); }
                mt_respond(['error' => "Video sudah 4K ({$w}×{$h}), tidak perlu di-upscale."], 400);
            }
            $ext = strtolower(pathinfo($rx['name'], PATHINFO_EXTENSION));
            $id = mt_create(UPSCALE_TOOL, $rx, 'video', in_array($ext, MT_VIDEO_EXT, true) ? $ext : 'mp4',
                ['scale' => $scale, 'w' => $w, 'h' => $h, 'dur' => $dur, 'fps' => $fps, 'out_ext' => 'mp4']);
        }
        up_start($id);
        mt_respond(['item' => mt_item(UPSCALE_TOOL, $id)]);

    case 'list':
        mt_respond(['items' => mt_list(UPSCALE_TOOL), 'ai' => (bool) up_superres()[0]]);

    case 'retry':
        $id = (string) ($_POST['id'] ?? '');
        $dir = mt_dir(UPSCALE_TOOL, $id);
        $meta = mt_meta($dir);
        if (in_array($_POST['scale'] ?? '', ['2', '4'], true)) {
            $meta['scale'] = (int) $_POST['scale'];
            mt_write_meta($dir, $meta);
        }
        up_start($id);
        mt_respond(['item' => mt_item(UPSCALE_TOOL, $id)]);

    case 'delete':
        mt_delete(UPSCALE_TOOL, (string) ($_POST['id'] ?? ''));
        mt_respond(['ok' => true]);

    case 'file':
        // which=in (asli, juga thumbnail gambar) | out (hasil) | thumb (thumbnail video); dl=1 = unduh dengan nama rapi
        $id = (string) ($_GET['id'] ?? '');
        $meta = mt_meta(mt_dir(UPSCALE_TOOL, $id));
        $which = in_array($_GET['which'] ?? '', ['out', 'thumb'], true) ? $_GET['which'] : 'in';
        mt_serve(UPSCALE_TOOL, $id, $which, !empty($_GET['dl']), "-upscale-{$meta['scale']}x");
}
mt_respond(['error' => 'Aksi tidak dikenal.'], 400);
