<?php
// API halaman Brand kit (brandkit.php): akun (room) berisi template headline & logo dari tim desain, plus ekspor / impor
// file kit per akun supaya laptop tim lain cukup mengimpor satu file. Gambar diunggah lewat api.php?action=overlay_upload.
require __DIR__ . '/config.php';
require_once __DIR__ . '/brandkit_lib.php';
require_local();
ensure_dirs();
header('Content-Type: application/json; charset=utf-8');

function bk_respond(array $data, int $code = 200): void
{
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function bk_input(): array
{
    $body = json_decode((string) file_get_contents('php://input'), true);
    return is_array($body) ? $body : $_POST;
}

function bk_save(array $kit): void
{
    try {
        brandkit_write($kit);
    } catch (Throwable $e) {
        bk_respond(['error' => $e->getMessage()], 500);
    }
}

/** Id akun yang masih aktif. */
function bk_kit_ids(array $kit): array
{
    return array_column(array_filter($kit['kits'], fn($k) => empty($k['deleted'])), 'id');
}

$action = (string) ($_GET['action'] ?? '');
// Laptop tim hanya boleh melihat & menerima Brand kit (impor file dari developer), tidak membuat / mengubah / mengekspor
if (!in_array($action, ['list', 'import'], true) && !brandkit_can_edit()) {
    bk_respond(['error' => 'Brand kit hanya bisa diubah dari laptop developer utama.'], 403);
}
switch ($action) {
    case 'list':
        bk_respond(brandkit_public());

    case 'kit_create':
        $name = brandkit_kit_name((string) (bk_input()['name'] ?? ''));
        if ($name === '') {
            bk_respond(['error' => 'Isi nama akun dulu.'], 400);
        }
        $kit = brandkit_read();
        foreach ($kit['kits'] as $k) {
            if (empty($k['deleted']) && mb_strtolower($k['name']) === mb_strtolower($name)) {
                bk_respond(['error' => "Akun \"$name\" sudah ada."], 400);
            }
        }
        $new = ['id' => bin2hex(random_bytes(4)), 'name' => $name, 'updated' => time()] + brandkit_logo_opts(bk_input());
        $kit['kits'][] = $new;
        bk_save($kit);
        bk_respond(['kit' => $new] + brandkit_public());

    case 'kit_rename':
        $in = bk_input();
        $name = brandkit_kit_name((string) ($in['name'] ?? ''));
        if ($name === '') {
            bk_respond(['error' => 'Isi nama akun dulu.'], 400);
        }
        $kit = brandkit_read();
        $kit['kits'] = array_map(fn($k) => $k['id'] === ($in['id'] ?? '') ? ['name' => $name, 'updated' => time()] + $k : $k, $kit['kits']);
        bk_save($kit);
        bk_respond(brandkit_public());

    case 'kit_logo':
        // Logo kecil di atas template akun: aktif / posisi / ukuran
        $in = bk_input();
        $kit = brandkit_read();
        $kid = (string) ($in['id'] ?? '');
        $kit['kits'] = array_map(fn($k) => $k['id'] === $kid ? brandkit_logo_opts($in, $k) + ['updated' => time()] + $k : $k, $kit['kits']);
        // Template frame menyimpan logonya sendiri: nyalakan / matikan di semua design akun ini sekaligus.
        // Design yang belum punya posisi logo memakai posisi & ukuran dari pengaturan logo itu sendiri.
        $on = !empty($in['logo_on']);
        $logo = array_values(array_filter($kit['items'], fn($it) => ($it['kit'] ?? '') === $kid && ($it['kind'] ?? '') === 'logo'))[0] ?? null;
        $kit['items'] = array_map(function ($it) use ($kid, $on, $logo) {
            if (($it['kit'] ?? '') !== $kid || ($it['kind'] ?? '') !== 'headline' || empty($it['frame']) || !empty($it['deleted'])) {
                return $it;
            }
            $lg = (array) ($it['logo'] ?? []);
            if (empty($lg['id']) && $logo) {
                $lg = ['id' => $logo['id'], 'x' => $logo['place']['x'], 'y' => $logo['place']['y'], 'w' => $logo['place']['w'], 'opacity' => $logo['opacity'] ?? 100];
            }
            $it['logo'] = ['on' => $on] + $lg;
            $it['updated'] = time();
            return $it;
        }, $kit['items']);
        bk_save($kit);
        bk_respond(brandkit_public());

    case 'kit_delete':
        // Logo akun dilepas; template ditandai terhapus (grafik di clip lama tetap bisa diedit)
        $id = (string) (bk_input()['id'] ?? '');
        $kit = brandkit_read();
        $kit['kits'] = array_map(fn($k) => $k['id'] === $id ? ['deleted' => true, 'updated' => time()] + $k : $k, $kit['kits']);
        $kit['items'] = array_values(array_filter(array_map(fn($it) => ($it['kit'] ?? '') !== $id ? $it
            : (($it['kind'] ?? '') === 'headline' ? ['deleted' => true, 'updated' => time()] + $it : null), $kit['items'])));
        bk_save($kit);
        bk_respond(brandkit_public());

    case 'vectorize':
        // Baca struktur gambar design headline dengan Gemini (vision): bentuk / panel / gradasi, teks, dan elemen gambar (logo,
        // ikon). Hasilnya kasar (kotak & tebakan font); warna, transparansi, posisi & ukuran huruf diukur ulang dari piksel
        // di browser (vectorize() di brandkit.php), lalu dijadikan lapisan kode template.
        require_once __DIR__ . '/gemini.php';
        $in = bk_input();
        if (!preg_match('#^data:image/(jpeg|png);base64,([A-Za-z0-9+/=]+)$#', (string) ($in['image'] ?? ''), $m) || strlen($m[2]) > 12_000_000) {
            bk_respond(['error' => 'Gambar design tidak valid.'], 400);
        }
        $fonts = implode(', ', array_map(fn($f) => preg_replace('/[^a-z0-9-]/', '', (string) $f), array_slice((array) ($in['fonts'] ?? []), 0, 60)));
        $box = ['type' => 'ARRAY', 'items' => ['type' => 'INTEGER']];
        $schema = ['type' => 'OBJECT', 'properties' => ['elements' => ['type' => 'ARRAY', 'items' => ['type' => 'OBJECT', 'properties' => [
            'type' => ['type' => 'STRING', 'enum' => ['shape', 'text', 'image']],
            'name' => ['type' => 'STRING'],
            'box_2d' => $box,
            'fill' => ['type' => 'STRING', 'enum' => ['solid', 'gradient']],
            'direction' => ['type' => 'STRING', 'enum' => ['down', 'up', 'right', 'left']],
            'corner_radius' => ['type' => 'INTEGER'],
            'border' => ['type' => 'INTEGER'],
            'role' => ['type' => 'STRING', 'enum' => ['headline', 'label', 'static']],
            'text' => ['type' => 'STRING'],
            'lines' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING']],
            'placeholder' => ['type' => 'BOOLEAN'],
            'font' => ['type' => 'STRING'],
            'weight' => ['type' => 'INTEGER'],
            'uppercase' => ['type' => 'BOOLEAN'],
            'align' => ['type' => 'STRING', 'enum' => ['left', 'center', 'right']],
        ], 'required' => ['type', 'box_2d']]]], 'required' => ['elements']];
        $prompt = <<<TXT
        You are converting a social-media video HEADLINE OVERLAY design (a vertical 9:16 Reels/TikTok template) into editable layers.
        The design is drawn on top of a video. Fully transparent areas of the design are shown as flat mid-grey (#808080) — they are NOT a shape.
        List every visual element, ordered from BACK to FRONT. For every element give box_2d = [ymin, xmin, ymax, xmax] normalised 0-1000
        relative to the whole image, as tight as possible.

        type "shape": plain geometric fills that can be redrawn with code — panels, boxes, bars, strips, lines, frames, darkening
          overlays / fades. fill "solid" or "gradient" (direction = where the colour goes TO, e.g. a fade from transparent at the top to dark
          at the bottom is direction "down"). A fade into transparency IS a gradient shape. corner_radius / border in image pixels (0 if none).
          Split a region into separate shapes when it has a gradient part and a solid part.
        type "text": live text that should become an editable text box. role "headline" = the main hook / title text area (may contain
          placeholder copy like "Lorem ipsum", "Headline", "Judul"; there is at most one headline; if the design has no headline text,
          still return the empty area where the headline is meant to go with placeholder true and text "" — that area is always on a
          solid / dark part of the design (usually the panel below or beside the logo), never on the transparent grey area). role "label" = at most one secondary line that changes
          per video (e.g. "Film: ...", "Source: ...", movie title, episode). role "static" = any other fixed wording.
          text = exact visible text, lines = text split exactly as the visual line breaks. placeholder = true if it is dummy copy.
          font = the closest of: {$fonts}. weight = 100-900. uppercase = true if all caps. align = horizontal alignment.
        type "image": logos, wordmarks, icons, illustrations, stickers, badges with complex artwork — anything that cannot be drawn as simple
          shapes + one font. Include a logo together with its decorative lines only if they are one graphic unit.
        IGNORE photos / video stills / screenshots — they are sample content standing in for the video and must not be returned.
        Do not return text that is part of a logo or image element.
        TXT;
        // Ditunggu user: semua model dikirim bersamaan (server Google sering sibuk / lambat per model). Jawaban valid pertama dari
        // model flash dipakai; jawaban model lite (kurang teliti) hanya dipakai kalau 20 dtk setelahnya belum ada jawaban flash.
        set_time_limit(200);
        $payload = json_encode(['contents' => [['role' => 'user', 'parts' => [['text' => $prompt], ['inline_data' => ['mime_type' => "image/$m[1]", 'data' => $m[2]]]]]],
            'generationConfig' => ['responseMimeType' => 'application/json', 'responseSchema' => $schema, 'temperature' => 0.2]], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $blocked = gemini_quota_blocked();
        $codes = [];
        $lite = null;
        $liteAt = 0;
        foreach ([array_values(array_filter(GEMINI_MODELS, fn($x) => !isset($blocked[$x])))] as $wave) {
            $mh = curl_multi_init();
            $hs = [];
            foreach ($wave as $model) {
                $ch = http_init(GEMINI_BASE . "/v1beta/models/$model:generateContent");
                curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $payload, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 150,
                    CURLOPT_CONNECTTIMEOUT => 20, CURLOPT_HTTPHEADER => ['x-goog-api-key: ' . gemini_key(), 'Content-Type: application/json']]);
                curl_multi_add_handle($mh, $ch);
                $hs[(int) $ch] = [$ch, $model];
            }
            $win = null;
            do {
                curl_multi_exec($mh, $running);
                while ($done = curl_multi_info_read($mh)) {
                    [$ch, $model] = $hs[(int) $done['handle']];
                    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
                    $res = json_decode((string) curl_multi_getcontent($ch), true);
                    if ($done['result'] !== CURLE_OK) {
                        $codes[] = is_net_error(curl_error($ch) . ' cURL error ' . $done['result']) ? 'net' : 'err';
                        continue;
                    }
                    $codes[] = $code;
                    if ($code === 200) {
                        usage_ctx(['flow' => 'brandkit']);
                        usage_log_gemini(GEMINI_BASE . "/v1beta/models/$model:generateContent", $res);   // jawaban paralel tetap ditagih
                    }
                    if ($code !== 200) {
                        error_log("brandkit vectorize $model: $code " . substr((string) ($res['error']['message'] ?? ''), 0, 200));
                        if ($code === 429 && gemini_429_info($res)[0]) {
                            gemini_quota_block($model, time() + 3600);
                        }
                        continue;
                    }
                    $text = '';
                    foreach ($res['candidates'][0]['content']['parts'] ?? [] as $p) {
                        $text .= empty($p['thought']) ? ($p['text'] ?? '') : '';
                    }
                    $data = json_decode($text, true);
                    if (is_array($data['elements'] ?? null)) {
                        if (str_contains($model, 'lite')) {
                            [$lite, $liteAt] = [[$model, $data['elements']], time()];
                            continue;
                        }
                        $win = [$model, $data['elements']];
                        break 2;
                    }
                }
                if ($lite && time() - $liteAt >= 20) {
                    $win = $lite;
                    break;
                }
                if ($running) {
                    curl_multi_select($mh, 1.0);
                }
            } while ($running);
            foreach ($hs as [$ch]) {
                curl_multi_remove_handle($mh, $ch);
                curl_close($ch);
            }
            curl_multi_close($mh);
            $win ??= $lite;
            if ($win) {
                bk_respond(['model' => $win[0], 'elements' => array_values(array_filter($win[1],
                    fn($e) => is_array($e) && count((array) ($e['box_2d'] ?? [])) === 4))]);
            }
        }
        bk_respond(['error' => in_array('net', $codes, true) && !in_array(200, $codes, true) ? NET_ERROR_MSG
            : (in_array(429, $codes, true) ? 'Kuota AI (Gemini) sedang habis. Coba lagi beberapa saat lagi.' : 'Layanan AI sedang sibuk. Coba lagi beberapa menit lagi.')], 502);

    case 'save':
        $kit = brandkit_read();
        $item = brandkit_clean((array) (bk_input()['item'] ?? []), bk_kit_ids($kit));
        if (!$item || ($item['file'] !== '' && !is_file(OVERLAY_DIR . '/' . $item['file']))) {
            bk_respond(['error' => 'Data belum lengkap: unggah gambarnya dan buat minimal satu kotak teks.'], 400);
        }
        $kit['items'] = array_values(array_filter($kit['items'], fn($it) => ($it['id'] ?? '') !== $item['id']));
        $kit['items'][] = $item;
        bk_save($kit);
        bk_respond(['item' => $item] + brandkit_public());

    case 'delete':
        // Logo dilepas dari akun; template headline ditandai terhapus (grafik di clip lama tetap bisa diedit)
        $id = (string) (bk_input()['id'] ?? '');
        $kit = brandkit_read();
        $kit['items'] = array_values(array_filter(array_map(fn($it) => ($it['id'] ?? '') !== $id ? $it
            : (($it['kind'] ?? '') === 'headline' ? ['deleted' => true, 'updated' => time()] + $it : null), $kit['items'])));
        bk_save($kit);
        bk_respond(brandkit_public());

    case 'export':
        // Satu file .zip per akun: brandkit.json + gambar. Template yang sudah dihapus tidak ikut.
        $pub = brandkit_public();
        $k = array_values(array_filter($pub['kits'], fn($x) => $x['id'] === ($_GET['kit'] ?? '')))[0] ?? null;
        $items = $k ? array_values(array_filter($pub['items'], fn($it) => $it['kit'] === $k['id'] && empty($it['deleted']))) : [];
        if (!$items) {
            bk_respond(['error' => 'Akun ini belum punya template atau logo.'], 400);
        }
        @mkdir(TMP_DIR, 0777, true);
        $tmp = TMP_DIR . '/brandkit-export-' . bin2hex(random_bytes(4)) . '.zip';
        $zip = new ZipArchive();
        if ($zip->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            bk_respond(['error' => 'File kit gagal dibuat.'], 500);
        }
        $zip->addFromString('brandkit.json', json_encode(['app' => 'bisaclip-brandkit', 'v' => 2, 'kits' => [$k], 'items' => $items],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
        foreach (array_filter(array_unique(array_column($items, 'file'))) as $file) {   // '' = template tanpa gambar design
            $zip->addFile(OVERLAY_DIR . "/$file", "overlays/$file");
        }
        $zip->close();
        $slug = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($k['name'])), '-') ?: 'akun';
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="brandkit-' . $slug . '.zip"');
        header('Content-Length: ' . filesize($tmp));
        readfile($tmp);
        @unlink($tmp);
        exit;

    case 'import':
        // Gabungkan file kit dari laptop lain. Akun dicocokkan lewat id, lalu nama; item yang sama (id) diganti kalau versi file lebih baru
        $f = $_FILES['file'] ?? null;
        if (!$f || $f['error'] !== UPLOAD_ERR_OK) {
            $big = $f && in_array($f['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true);
            bk_respond(['error' => $big ? 'File kit terlalu besar.' : 'File kit gagal diunggah.'], 400);
        }
        $zip = new ZipArchive();
        $data = $zip->open($f['tmp_name']) === true ? json_decode((string) $zip->getFromName('brandkit.json'), true) : null;
        if (($data['app'] ?? '') !== 'bisaclip-brandkit') {
            bk_respond(['error' => 'Ini bukan file Brand kit BisaClip (.zip hasil Ekspor).'], 400);
        }
        // Gambar di dalam zip: hanya yang bernama sha1 isinya
        @mkdir(TMP_DIR, 0777, true);
        $ok = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            if (!preg_match('#^overlays/([a-f0-9]{40})\.(png|jpg|webp)$#', (string) $zip->getNameIndex($i), $m)) {
                continue;
            }
            $path = TMP_DIR . "/bk-$m[1].$m[2]";
            file_put_contents($path, $zip->getFromIndex($i));
            $dest = OVERLAY_DIR . "/$m[1].$m[2]";
            if (sha1_file($path) === $m[1] && @getimagesize($path) && (is_file($dest) || @copy($path, $dest))) {
                @chmod($dest, 0666);
                $ok["$m[1].$m[2]"] = true;
            }
            @unlink($path);
        }
        $zip->close();

        $kit = brandkit_read();
        $map = [];   // id akun di file => id akun di laptop ini
        $kitsIn = (array) ($data['kits'] ?? []) ?: [['id' => 'import', 'name' => $data['items'][0]['name'] ?? 'Akun impor']];
        $newKits = 0;
        foreach ($kitsIn as $ki) {
            $name = brandkit_kit_name((string) ($ki['name'] ?? '')) ?: 'Akun impor';
            $idx = array_search($ki['id'] ?? '', array_column($kit['kits'], 'id'), true);
            if ($idx === false) {
                foreach ($kit['kits'] as $j => $k) {
                    if (empty($k['deleted']) && mb_strtolower($k['name']) === mb_strtolower($name)) {
                        $idx = $j;
                        break;
                    }
                }
            }
            if ($idx === false) {
                $id = preg_match('/^[a-f0-9]{8}$/', (string) ($ki['id'] ?? '')) ? $ki['id'] : bin2hex(random_bytes(4));
                $kit['kits'][] = ['id' => $id, 'name' => $name, 'updated' => time()] + brandkit_logo_opts((array) $ki);
                $newKits++;
            } else {
                $id = $kit['kits'][$idx]['id'];
                unset($kit['kits'][$idx]['deleted']);
                $kit['kits'][$idx] = brandkit_logo_opts((array) $ki, $kit['kits'][$idx]) + $kit['kits'][$idx];
            }
            $map[$ki['id'] ?? 'import'] = $id;
        }
        [$added, $updated] = [0, 0];
        foreach ((array) ($data['items'] ?? []) as $raw) {
            $raw['kit'] = $map[$raw['kit'] ?? 'import'] ?? reset($map);
            if ((($raw['file'] ?? '') !== '' && !isset($ok[$raw['file']])) || !($item = brandkit_clean((array) $raw, bk_kit_ids($kit)))) {
                continue;
            }
            $item['updated'] = (int) ($raw['updated'] ?? time());
            $idx = array_search($item['id'], array_column($kit['items'], 'id'), true);
            if ($idx === false) {
                $kit['items'][] = $item;
                $added++;
            } elseif ($item['updated'] >= (int) ($kit['items'][$idx]['updated'] ?? 0) || !empty($kit['items'][$idx]['deleted'])) {
                $kit['items'][$idx] = $item;
                $updated++;
            }
        }
        bk_save($kit);
        bk_respond(['kit' => reset($map), 'kits_added' => $newKits, 'added' => $added, 'updated' => $updated] + brandkit_public());
}
bk_respond(['error' => 'Aksi tidak dikenal.'], 400);
