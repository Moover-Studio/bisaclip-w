# BisaClip untuk macOS (.dmg)

Membungkus BisaClip jadi aplikasi Mac biasa: user cukup buka `BisaClip.dmg`, seret ke Applications, lalu buka.
Tidak perlu XAMPP, Homebrew, Python, atau Terminal.

## Cara kerja

- `main.js` (Electron) menyalakan server PHP bawaan (`php -S 127.0.0.1:<port acak>` + `router.php`) lalu membukanya di jendela aplikasi.
- Kode BisaClip ada di dalam `BisaClip.app/Contents/Resources/app` (hanya-baca).
- Data user ada di `~/Library/Application Support/BisaClip/Data` (storage, downloads, previews, avatars).
  PHP mengetahuinya lewat `BISACLIP_DATA`, lihat `DATA_DIR` di `config.php`.
- Tool bawaan ada di `Contents/Resources/bin` dan dikirim lewat `BISACLIP_BIN`: php, ffmpeg, ffprobe, yt-dlp, deno, node, whisper-cli, python, dan model YuNet.
- Pertama kali dibuka, model Whisper (550 MB) diunduh dengan progres (`setup.html`). Bisa dilewati.
- Menutup jendela tidak menghentikan aplikasi, jadi proses video tetap jalan. Keluar (⌘Q) mematikan server dan semua proses.
- Clip animasi dirender dari `anim/bundle`, yang di-bundle saat build, jadi tidak butuh webpack atau cache di dalam aplikasi.

## Build (Mac Apple Silicon)

```bash
cd desktop
npm install                 # Electron + electron-builder
npm run vendor              # sekali: unduh/build tool bawaan ke vendor/mac-arm64/bin (~400 MB)
npm run dist                # salin kode (stage-app.sh) + buat dist/BisaClip-<versi>-arm64.dmg
```

`npm start` menjalankan aplikasi dari kode repo tanpa build. Kalau `vendor/` masih kosong, tool diambil dari Homebrew/XAMPP.

Uji otomatis: `BISACLIP_SHOT=/folder npm start` membuat tiap jendela menyimpan tangkapan layarnya ke `setup.png` dan `main.png`.

## Belum ada (tahap 2)

- **Tanda tangan Developer ID + notarisasi Apple.** Tanpa ini, user harus klik kanan → Buka saat pertama kali,
  atau membukanya lewat System Settings → Privacy & Security → Open Anyway.
  Butuh akun Apple Developer ($99/tahun). Setelah ada, isi `mac.identity` dan `notarize` di package.json.
- Update otomatis (GitHub Releases) dan pembaruan yt-dlp tanpa rilis baru.
- Versi Intel (x64) dan versi Windows (.exe).
- Alat impor data dari versi XAMPP ke folder data aplikasi.
