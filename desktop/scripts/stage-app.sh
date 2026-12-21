#!/bin/bash
# Menyalin kode BisaClip (tanpa data pribadi) ke desktop/build/app, yang lalu dimasukkan ke BisaClip.app oleh electron-builder.
# - Tidak ikut: storage/ (API key, akun, room), downloads/, previews/, avatars/, .git, file kerja lokal
# - Clip animasi: anim/ di-bundle sekali (anim/bundle) supaya render tidak butuh webpack / cache di dalam aplikasi;
#   node_modules hanya yang dibutuhkan untuk merender + browser Remotion (chrome-headless-shell).
set -euo pipefail

HERE="$(cd "$(dirname "$0")/.." && pwd)"
REPO="$(cd "$HERE/.." && pwd)"
OUT="$HERE/build/app"
NODE="${NODE:-$HERE/vendor/mac-arm64/bin/node}"
[ -x "$NODE" ] || NODE="$(command -v node)"
ARCH=""; [ "$(uname -m)" = "arm64" ] && ARCH="/usr/bin/arch -arm64"

echo "==> Bundle Clip animasi (Remotion)"
rm -rf "$REPO/anim/bundle"
(cd "$REPO/anim" && $ARCH "$NODE" node_modules/@remotion/cli/remotion-cli.js bundle src/index.ts --out-dir bundle >/dev/null)
find "$REPO/anim/bundle" -name '*.map' ! -name 'bundle.js.map' -delete   # bundle.js.map dibaca Remotion saat render

echo "==> Salin kode aplikasi → $OUT"
rm -rf "$OUT"
mkdir -p "$OUT"
rsync -a --delete \
  --exclude '/.git' --exclude '/.gitignore' --exclude '/.vscode' --exclude '*.code-workspace' \
  --exclude '/storage' --exclude '/downloads' --exclude '/previews' --exclude '/avatars' \
  --exclude '/desktop/*' --include '/desktop/router.php' \
  --exclude '/_*.php' --exclude '/*.png' --exclude '.DS_Store' --exclude '._*' --exclude '*.part' --exclude '*.tmp' \
  --exclude '/anim/src' --exclude '/anim/out' --exclude '/anim/node_modules/.cache' \
  --exclude '/anim/tsconfig.json' --exclude '/anim/remotion.config.ts' \
  "$REPO/" "$OUT/"
# router.php: rsync di atas melewatkan isi desktop/ kecuali router
mkdir -p "$OUT/desktop" && cp "$REPO/desktop/router.php" "$OUT/desktop/router.php"

# Key Gemini bawaan tim: user baru langsung bisa membuat clip (key sendiri di Pengaturan tetap didahulukan).
# Sumber: BISACLIP_DEFAULT_KEY (path file) atau storage/gemini.default.key laptop developer. Tidak pernah masuk git.
KEYSRC="${BISACLIP_DEFAULT_KEY:-$REPO/storage/gemini.default.key}"
if [ -s "$KEYSRC" ]; then
  mkdir -p "$OUT/defaults" && tr -d ' \r\n' < "$KEYSRC" > "$OUT/defaults/gemini.default.key" && chmod 644 "$OUT/defaults/gemini.default.key"
  echo "==> Key Gemini bawaan: ikut dibungkus"
else
  echo "==> PERINGATAN: key Gemini bawaan tidak ditemukan ($KEYSRC). User harus mengisi key sendiri di Pengaturan."
fi

echo "==> Rampingkan anim/node_modules (pustaka bundling tidak dipakai saat render dari bundle)"
NM="$OUT/anim/node_modules"
rm -rf "$NM/typescript" "$NM/three" "$NM/@types" "$NM/@react-three" "$NM/postprocessing" "$NM/n8ao"
find "$NM" -name '*.map' ! -path '*/bundle/*' -delete 2>/dev/null || true
# Symlink yang menunjuk ke pustaka yang sudah dihapus (mis. .bin/tsc) membuat codesign gagal
find "$NM" -type l ! -exec test -e {} \; -delete
find "$NM" -type d \( -name test -o -name tests -o -name __tests__ -o -name docs -o -name example -o -name examples \) -prune -exec rm -rf {} + 2>/dev/null || true

echo "==> Uji render 1 frame dari folder hasil staging"
T="$(mktemp -d)"
(cd "$OUT/anim" && TMPDIR="$T/" $ARCH "$NODE" node_modules/@remotion/cli/remotion-cli.js still bundle Anim "$T/f.jpg" --frame=30 --gl=angle --log=error) \
  || { echo "GAGAL: render dari bundle tidak jalan (pustaka yang dihapus ternyata dibutuhkan?)"; exit 1; }
[ -s "$T/f.jpg" ] && echo "    OK ($(du -h "$T/f.jpg" | cut -f1))"
rm -rf "$T"

du -sh "$OUT" "$NM"
