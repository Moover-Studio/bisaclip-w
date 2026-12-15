<?php
// Gabungkan Brand kit dari folder brandkit/ (ikut kode aplikasi lewat git) ke Brand kit laptop ini.
// Dipanggil install/update-mac.sh:   php install/merge-brandkit.php <folder aplikasi>
// Aplikasi juga melakukannya sendiri saat halaman dibuka (lihat brandkit_merge.php), jadi langkah ini hanya mempercepat.
$app = rtrim($argv[1] ?? dirname(__DIR__), '/');
require $app . '/brandkit_merge.php';
try {
    $r = brandkit_merge_shipped($app);
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}
if ($r === null) {
    exit(0);   // belum ada Brand kit yang dibagikan
}
[$kNew, $kUpd, $iNew, $iUpd] = $r;
if ($kNew + $kUpd + $iNew + $iUpd === 0) {
    printf("    Brand kit: sudah paling baru\n");
} else {
    printf("    Brand kit: +%d akun, %d akun diperbarui, +%d template/logo, %d diperbarui\n", $kNew, $kUpd, $iNew, $iUpd);
}
@file_put_contents("$app/storage/brandkit.shipped", brandkit_shipped_sig($app));
@chmod("$app/storage/brandkit.shipped", 0666);
