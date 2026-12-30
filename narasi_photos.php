<?php
// Foto HD untuk Clip narasi (style dengan 'photos' => true, mis. Sinematik Foto): foto utama artikel berita yang ditemukan saat riset
// fakta (pasti relevan dengan topiknya) + foto Wikimedia Commons (tokoh / tempat / peristiwa, resolusi tinggi, berlisensi bebas).
// Foto kecil (< 900 px) dibuang. AI mencocokkan semua foto dengan kalimat narasi dalam satu panggilan. Foto jadi kandidat "ph_<hash>"
// (dirender seperti bahan user: zoom pelan, utuh + latar blur, atau penuh layar kalau bentuknya pas). Disimpan di
// previews/campaign/<cid>/ph_<hash>.jpg (juga jadi thumbnail di layar Cek footage).

const NAR_PHOTO_MIN = 900;    // sisi terpanjang minimal (px)
const NAR_PHOTO_MAX = 30;     // foto yang dinilai AI per video
const NAR_UA = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124 Safari/537.36';
// Wikimedia menolak (429) user agent yang menyamar sebagai browser: permintaan ke Wikimedia memakai identitas aplikasi
const NAR_UA_WIKI = 'BisaClip/1.0 (video editing tool) PHP-curl';

function nar_is_local(string $vid): bool
{
    return str_starts_with($vid, 'ua_') || str_starts_with($vid, 'ph_');
}

/** Ambil banyak URL sekaligus (paralel). Hasil: [key => [isi, URL akhir]] (yang gagal dilewati). */
function nar_http_multi(array $urls, int $timeout = 15, array $headers = [], string $ua = NAR_UA): array
{
    $mh = curl_multi_init();
    $hs = [];
    foreach ($urls as $k => $u) {
        $ch = http_init($u);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 6, CURLOPT_TIMEOUT => $timeout,
            CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_USERAGENT => preg_match('#^https://[a-z.]*wikimedia\.org/#', $u) ? NAR_UA_WIKI : $ua, CURLOPT_ENCODING => '', CURLOPT_HTTPHEADER => $headers]);
        curl_multi_add_handle($mh, $ch);
        $hs[$k] = $ch;
    }
    do {
        $st = curl_multi_exec($mh, $running);
        if ($running) {
            curl_multi_select($mh, 1.0);
        }
    } while ($running && $st === CURLM_OK);
    $out = [];
    foreach ($hs as $k => $ch) {
        $body = curl_multi_getcontent($ch);
        if ((int) curl_getinfo($ch, CURLINFO_HTTP_CODE) === 200 && is_string($body) && $body !== '') {
            $out[$k] = [$body, (string) curl_getinfo($ch, CURLINFO_EFFECTIVE_URL)];
        }
        curl_multi_remove_handle($mh, $ch);
        curl_close($ch);
    }
    curl_multi_close($mh);
    return $out;
}

/** Foto utama (og:image) artikel sumber riset. Hasil: [[img url, halaman, nama situs]]. */
function nar_photos_from_articles(array $sources, int $max = 10): array
{
    $urls = [];
    foreach (array_slice($sources, 0, $max) as $i => $s) {
        if (preg_match('#^https?://#', (string) ($s['url'] ?? ''))) {
            $urls[$i] = $s['url'];
        }
    }
    $out = [];
    foreach (nar_http_multi($urls, 15) as $i => [$html, $final]) {
        $html = substr($html, 0, 400000);
        if (!preg_match('/<meta[^>]+(?:property|name)=["\'](?:og:image|twitter:image)(?::src)?["\'][^>]*>/i', $html, $m)
            || !preg_match('/content=["\']([^"\']+)["\']/i', $m[0], $c)) {
            continue;
        }
        $img = html_entity_decode(trim($c[1]), ENT_QUOTES);
        if (str_starts_with($img, '//')) {
            $img = 'https:' . $img;
        } elseif (str_starts_with($img, '/')) {
            $img = preg_replace('#^(https?://[^/]+).*$#', '$1', $final) . $img;
        }
        if (!preg_match('#^https?://#', $img) || preg_match('/logo|favicon|default[-_]?(?:image|og)|placeholder/i', $img)) {
            continue;
        }
        $host = preg_replace('/^www\./', '', (string) parse_url($final, PHP_URL_HOST));
        $out[] = [$img, $final, $host ?: ($sources[$i]['title'] ?? '')];
    }
    return $out;
}

/** Foto Wikimedia Commons untuk kata kunci (resolusi besar, versi 1600 px). Hasil: [[img url, halaman, 'Wikimedia Commons']]. */
function nar_photos_from_commons(array $queries, int $per = 4): array
{
    $urls = [];
    foreach (array_values(array_unique(array_filter(array_map('trim', $queries)))) as $i => $q) {
        $urls[$i] = 'https://commons.wikimedia.org/w/api.php?' . http_build_query([
            'action' => 'query', 'format' => 'json', 'generator' => 'search', 'gsrsearch' => "$q filetype:bitmap", 'gsrnamespace' => 6,
            'gsrlimit' => $per * 2, 'prop' => 'imageinfo', 'iiprop' => 'url|size|mime|extmetadata', 'iiurlwidth' => 1600,
            'iiextmetadatafilter' => 'LicenseShortName|Artist|NonFree']);
    }
    $out = [];
    foreach (nar_http_multi($urls, 15, ['Api-User-Agent: BisaClip/1.0 (video tool)']) as [$body]) {
        $pages = (array) (json_decode($body, true)['query']['pages'] ?? []);
        uasort($pages, fn($a, $b) => ($a['index'] ?? 99) <=> ($b['index'] ?? 99));
        $n = 0;
        foreach ($pages as $p) {
            $ii = $p['imageinfo'][0] ?? null;
            if (!$ii || !in_array($ii['mime'] ?? '', ['image/jpeg', 'image/png', 'image/webp'], true) || max((int) $ii['width'], (int) $ii['height']) < 1200) {
                continue;
            }
            $meta = $ii['extmetadata'] ?? [];
            if (!empty($meta['NonFree']['value'])) {
                continue; // bukan lisensi bebas
            }
            // Kredit: pembuat + lisensi (mis. "Foto oleh Budi, CC BY-SA 4.0, Wikimedia Commons")
            $artist = trim(html_entity_decode(strip_tags((string) ($meta['Artist']['value'] ?? '')), ENT_QUOTES));
            $lic = trim((string) ($meta['LicenseShortName']['value'] ?? ''));
            $credit = mb_substr(($artist !== '' ? $artist : 'Wikimedia Commons') . ($lic !== '' ? ", $lic" : '') . ($artist !== '' ? ' (Wikimedia Commons)' : ''), 0, 140);
            $out[] = [(string) ($ii['thumburl'] ?? $ii['url']), (string) ($ii['descriptionurl'] ?? ''), 'Wikimedia Commons', $credit];
            if (++$n >= $per) {
                break;
            }
        }
    }
    return $out;
}

/**
 * Kumpulkan foto HD untuk satu video: unduh, buang yang kecil / kembar, simpan JPG di folder publik campaign.
 * Hasil: [id => kandidat] (id = ph_<hash>).
 */
function nar_collect_photos(string $cid, array $research, array $scenes, string $topic, bool $safe = false): array
{
    // Mode aman hak cipta: foto artikel berita tidak dipakai (berhak cipta), hanya Wikimedia Commons berlisensi bebas
    $list = $safe ? [] : nar_photos_from_articles((array) ($research['sources'] ?? []));
    // Subjek utama (tokoh / tempat / peristiwa) dapat jatah foto terbanyak: dipakai juga sebagai pengganti footage yang tidak lolos
    $subj = (string) ($research['subject'] ?? '') ?: $topic;
    $qs = [];
    foreach ($scenes as $s) {
        if (count($qs) >= 4) {
            break;
        }
        $q = trim((string) ($s['query'] ?? ''));
        if ($q !== '' && mb_strtolower($q) !== mb_strtolower($subj)) {
            $qs[] = $q;
        }
    }
    array_push($list, ...nar_photos_from_commons([$subj], $safe ? 24 : 10), ...nar_photos_from_commons($qs, $safe ? 5 : 3));
    $seen = [];
    $urls = [];
    foreach ($list as $i => [$img]) {
        if (!isset($seen[$img])) {
            $seen[$img] = true;
            $urls[$i] = $img;
        }
    }
    $pub = campaign_pub_dir($cid);
    $out = [];
    $hashes = [];
    foreach (nar_http_multi($urls, 20) as $i => [$bin]) {
        [, $page, $site] = $list[$i];
        $credit = (string) ($list[$i][3] ?? '');
        $sz = @getimagesizefromstring($bin);
        if (!$sz || max($sz[0], $sz[1]) < NAR_PHOTO_MIN || min($sz[0], $sz[1]) < 400) {
            continue;
        }
        $h = substr(sha1($bin), 0, 12);
        if (isset($hashes[$h])) {
            continue;
        }
        $hashes[$h] = true;
        // Seragamkan jadi JPG (webp / png dari situs berita), maks. 2400 px
        $raw = TMP_DIR . "/ph_$h.bin";
        @mkdir(TMP_DIR, 0777, true);
        file_put_contents($raw, $bin);
        $file = "$pub/ph_$h.jpg";
        sh_exec(sh_arg(FFMPEG) . ' -hide_banner -loglevel error -y -i ' . sh_arg($raw)
            . " -vf \"scale='min(2400,iw)':'min(2400,ih)':force_original_aspect_ratio=decrease\" -q:v 2 " . sh_arg($file));
        @unlink($raw);
        if (!is_file($file) || !($s2 = @getimagesize($file))) {
            continue;
        }
        @chmod($file, 0666);
        $out["ph_$h"] = ['id' => "ph_$h", 'title' => $site === 'Wikimedia Commons' ? 'Foto Wikimedia Commons' : "Foto artikel $site", 'channel' => $site,
            'dur' => 9999.0, 'file' => $file, 'kind' => 'image', 'w' => $s2[0], 'h' => $s2[1], 'url' => $page,
            'thumb' => "previews/campaign/$cid/ph_$h.jpg", 'photo' => true, 'credit' => $credit,
            // keterangan untuk AI penilai: nama file Commons / alamat artikel (membedakan mis. Papua vs Papua Nugini)
            'caption' => mb_substr(str_replace('_', ' ', rawurldecode((string) preg_replace('#^.*?/(wiki/File:|read/|berita/)?#', '', parse_url($page, PHP_URL_PATH) ?? ''))), 0, 140)];
        if (count($out) >= NAR_PHOTO_MAX) {
            break;
        }
    }
    return $out;
}

/**
 * AI mencocokkan semua foto dengan kalimat narasi (satu panggilan): tiap foto → hingga 2 adegan yang cocok + skor 0–10.
 * Foto bertanda air besar / berisi teks / kolase / grafik / logo diberi skor rendah. Hasil: momen (format sama dengan footage video).
 */
function nar_photo_moments(array $photos, array $scenes, string $topic): array
{
    if (!$photos) {
        return [];
    }
    $ids = array_keys($photos);
    $parts = [];
    $list = [];
    foreach ($scenes as $k => $s) {
        $list[] = 'Adegan ' . ($k + 1) . ": \"{$s['text']}\" (visual: {$s['visual']})";
    }
    foreach ($ids as $i => $id) {
        $tmp = TMP_DIR . "/phs_$id.jpg";
        sh_exec(sh_arg(FFMPEG) . ' -hide_banner -loglevel error -y -i ' . sh_arg($photos[$id]['file']) . ' -vf scale=512:-2 -q:v 5 ' . sh_arg($tmp));
        $cap = trim((string) ($photos[$id]['caption'] ?? ''));
        $parts[] = ['text' => 'Foto ' . ($i + 1) . ' (' . $photos[$id]['channel'] . ($cap !== '' ? ", keterangan: \"$cap\"" : '') . ')'];
        $parts[] = ['inlineData' => ['mimeType' => 'image/jpeg', 'data' => base64_encode((string) @file_get_contents($tmp))]];
        @unlink($tmp);
    }
    $parts[] = ['text' => "Foto-foto di atas untuk video narasi tentang \"$topic\". Adegan narasinya:\n" . implode("\n", $list) . "\n\n"
        . 'Untuk tiap foto, sebutkan hingga 2 adegan yang PALING cocok (subjek / tempat / peristiwa yang sama dengan makna kalimatnya) dan skor 0–10. '
        . nar_topic_rule($topic)
        . 'Skor ≤3 kalau: foto tidak berhubungan, berisi banyak teks / judul / grafik / infografis / kolase / tangkapan layar, logo, watermark besar, '
        . 'gambar AI / ilustrasi, atau jelas dari tempat / negara / peristiwa lain (cek juga keterangannya, mis. Papua Nugini ≠ Papua Indonesia, hewan / spesimen yang tidak dibahas). Foto yang tidak cocok dengan adegan mana pun: kosongkan daftar adegannya.'];
    $schema = ['type' => 'OBJECT', 'properties' => ['photos' => ['type' => 'ARRAY', 'items' => ['type' => 'OBJECT', 'properties' => [
        'photo' => ['type' => 'INTEGER'], 'matches' => ['type' => 'ARRAY', 'items' => ['type' => 'OBJECT', 'properties' => [
            'scene' => ['type' => 'INTEGER'], 'score' => ['type' => 'NUMBER']], 'required' => ['scene', 'score']]]], 'required' => ['photo', 'matches']]]],
        'required' => ['photos']];
    $payload = json_encode(['contents' => [['role' => 'user', 'parts' => $parts]], 'generationConfig' => ['responseMimeType' => 'application/json',
        'responseSchema' => $schema, 'temperature' => 0.1, 'thinkingConfig' => ['thinkingLevel' => 'low'], 'mediaResolution' => 'MEDIA_RESOLUTION_MEDIUM']],
        JSON_UNESCAPED_SLASHES);   // hemat biaya: berpikir singkat + foto resolusi sedang
    $blocked = gemini_quota_blocked();
    foreach (['gemini-3.8-flash', 'gemini-3.1-flash-lite'] as $model) {
        if (isset($blocked[$model])) {
            continue;
        }
        try {
            [$code, $body] = gemini_http('POST', GEMINI_BASE . "/v1beta/models/$model:generateContent", ['Content-Type: application/json'], $payload, '', 120);
        } catch (Throwable) {
            continue;
        }
        $text = '';
        foreach (json_decode($body, true)['candidates'][0]['content']['parts'] ?? [] as $p) {
            $text .= empty($p['thought']) ? ($p['text'] ?? '') : '';
        }
        if ($code !== 200 || !is_array($r = json_decode($text, true))) {
            continue;
        }
        $out = [];
        foreach ((array) ($r['photos'] ?? []) as $p) {
            $id = $ids[(int) ($p['photo'] ?? 0) - 1] ?? null;
            foreach (array_slice((array) ($p['matches'] ?? []), 0, 2) as $m) {
                $k = (int) ($m['scene'] ?? 0) - 1;
                if ($id && isset($scenes[$k])) {
                    $out[] = ['scene' => $k, 'vid' => $id, 'start' => 0.0, 'end' => 9999.0, 'score' => max(0, min(10, (float) ($m['score'] ?? 0))),
                        'clean' => true, 'photo' => true];
                }
            }
        }
        return $out;
    }
    return [];
}
