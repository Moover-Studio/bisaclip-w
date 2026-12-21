<?php
// Brand kit kiriman developer (folder brandkit/ di kode aplikasi, ikut git) → Brand kit laptop ini (storage/brandkit.json).
// Dipakai dua jalur supaya laptop tim selalu dapat Brand kit terbaru:
//   - otomatis oleh aplikasi saat halaman dibuka (brandkit_read di brandkit_lib.php, laptop tim saja), dan
//   - install/merge-brandkit.php yang dipanggil install/update-mac.sh.
// File ini sengaja berdiri sendiri (tanpa config.php) supaya bisa dipakai dari command line.
//
// - Gambar: brandkit/overlays/* disalin ke previews/overlays/ (yang sudah ada tidak ditimpa).
// - Akun dicocokkan lewat id, lalu nama (huruf besar/kecil diabaikan). Akun & item yang sama diganti kalau versi kiriman
//   lebih baru, termasuk tanda hapus. Akun / item buatan laptop ini sendiri tidak disentuh.

/** @return array{0:int,1:int,2:int,3:int}|null  [akun baru, akun diperbarui, item baru, item diperbarui]; null = tidak ada kiriman */
function brandkit_merge_shipped(string $app, string $data = ''): ?array
{
    // $data: folder data user (aplikasi desktop memisahkan kode & data); kosong = sama dengan folder aplikasi
    $data = $data !== '' ? $data : $app;
    $src = "$app/brandkit";
    $from = json_decode((string) @file_get_contents("$src/brandkit.json"), true);
    if (!is_array($from) || empty($from['kits'])) {
        return null;
    }
    @mkdir("$data/previews/overlays", 0777, true);
    foreach (glob("$src/overlays/*.{png,jpg,webp}", GLOB_BRACE) ?: [] as $f) {
        $dest = "$data/previews/overlays/" . basename($f);
        if (!is_file($dest) && @copy($f, $dest)) {
            @chmod($dest, 0666);
        }
    }
    $path = "$data/storage/brandkit.json";
    $cur = json_decode((string) @file_get_contents($path), true);
    $cur = ['kits' => array_values((array) ($cur['kits'] ?? [])), 'items' => array_values((array) ($cur['items'] ?? []))];
    $lower = fn($s) => function_exists('mb_strtolower') ? mb_strtolower((string) $s) : strtolower((string) $s);

    $map = [];
    [$kNew, $kUpd, $iNew, $iUpd] = [0, 0, 0, 0];
    foreach ($from['kits'] as $k) {
        if (empty($k['id'])) {
            continue;
        }
        $idx = array_search($k['id'], array_column($cur['kits'], 'id'), true);
        if ($idx === false) {
            foreach ($cur['kits'] as $j => $c) {
                if (empty($c['deleted']) && $lower($c['name'] ?? '') === $lower($k['name'] ?? '')) {
                    $idx = $j;
                    break;
                }
            }
        }
        if ($idx === false) {
            $cur['kits'][] = $k;
            $map[$k['id']] = $k['id'];
            $kNew += empty($k['deleted']) ? 1 : 0;
            continue;
        }
        $map[$k['id']] = $cur['kits'][$idx]['id'];
        if ((int) ($k['updated'] ?? 0) > (int) ($cur['kits'][$idx]['updated'] ?? 0)) {
            $cur['kits'][$idx] = ['id' => $cur['kits'][$idx]['id']] + $k;
            $kUpd++;
        }
    }
    foreach ((array) ($from['items'] ?? []) as $it) {
        // file '' = template tanpa gambar design (semua visual dari kode)
        if (!isset($map[$it['kit'] ?? '']) || (($it['file'] ?? '') !== '' && !is_file("$data/previews/overlays/" . $it['file']))) {
            continue;
        }
        $it['kit'] = $map[$it['kit']];
        $idx = array_search($it['id'] ?? '', array_column($cur['items'], 'id'), true);
        if ($idx === false) {
            $cur['items'][] = $it;
            $iNew += empty($it['deleted']) ? 1 : 0;
        } elseif ((int) ($it['updated'] ?? 0) > (int) ($cur['items'][$idx]['updated'] ?? 0)) {
            $cur['items'][$idx] = $it;
            $iUpd++;
        }
    }
    if ($kNew + $kUpd + $iNew + $iUpd > 0) {
        // Tulis lewat file sementara lalu rename: tetap bisa walau file lama milik user lain (Apache / Terminal)
        $tmp = "$path.tmp" . getmypid();
        file_put_contents($tmp, json_encode($cur, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        @chmod($tmp, 0666);
        if (!@rename($tmp, $path)) {
            @unlink($tmp);
            throw new RuntimeException("Gagal menulis $path");
        }
    }
    return [$kNew, $kUpd, $iNew, $iUpd];
}

/** Tanda kiriman mana yang sudah dipasang (isi brandkit.json + daftar gambar), supaya penggabungan hanya jalan kalau ada perubahan. */
function brandkit_shipped_sig(string $app): string
{
    $j = "$app/brandkit/brandkit.json";
    if (!is_file($j)) {
        return '';
    }
    $imgs = array_map('basename', glob("$app/brandkit/overlays/*.{png,jpg,webp}", GLOB_BRACE) ?: []);
    sort($imgs);
    return sha1((string) @file_get_contents($j) . '|' . implode(',', $imgs));
}
