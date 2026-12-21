#!/bin/bash
# Mengisi desktop/vendor/mac-arm64/bin dengan tool bawaan BisaClip.app (Apple Silicon), semuanya tanpa Homebrew:
#   php (statis, static-php-cli) · ffmpeg + ffprobe (statis, dengan libass) · yt-dlp · deno · node · python (+ numpy, opencv, fonttools)
#   · whisper-cli (dibuild dari whisper.cpp, Metal) · model deteksi wajah YuNet
# Jalankan sekali di Mac developer (butuh internet + Xcode Command Line Tools):  bash desktop/scripts/vendor-mac.sh
# Tool yang sudah ada dilewati; hapus filenya untuk mengunduh ulang.
set -euo pipefail

HERE="$(cd "$(dirname "$0")/.." && pwd)"
REPO="$(cd "$HERE/.." && pwd)"
BIN="$HERE/vendor/mac-arm64/bin"
WORK="$HERE/vendor/.work"
mkdir -p "$BIN" "$WORK"
[ "$(uname -m)" = "arm64" ] || { echo "Jalankan di Mac Apple Silicon."; exit 1; }

PHP_VER="8.4.23"
NODE_VER="v24.15.0"
# Python & whisper.cpp: versi terbaru dari GitHub saat skrip dijalankan (Python 3.12 supaya wheel opencv tersedia)
PY_SERIES="3.12"
WHISPER_TAG="${WHISPER_TAG:-}"

say() { printf '\n==> %s\n' "$1"; }
fetch() { curl -fL --retry 3 --progress-bar -o "$2" "$1"; }

# ---------- PHP ----------
if [ ! -x "$BIN/php" ]; then
  say "PHP $PHP_VER (statis)"
  fetch "https://dl.static-php.dev/static-php-cli/common/php-$PHP_VER-cli-macos-aarch64.tar.gz" "$WORK/php.tgz"
  tar xzf "$WORK/php.tgz" -C "$BIN" php
fi
"$BIN/php" -r 'foreach (["mbstring","gd","zip","curl","openssl","posix","dom","fileinfo","iconv","zlib","ctype"] as $e) if (!extension_loaded($e)) { fwrite(STDERR, "ekstensi PHP kurang: $e\n"); exit(1); }
  if (!function_exists("imagettftext") || !function_exists("imagewebp")) { fwrite(STDERR, "GD tanpa FreeType / WebP\n"); exit(1); }' \
  || { echo "PHP statis tidak lengkap."; exit 1; }

# ---------- ffmpeg / ffprobe ----------
if [ ! -x "$BIN/ffmpeg" ] || [ ! -x "$BIN/ffprobe" ]; then
  say "ffmpeg + ffprobe (statis, arm64)"
  for t in ffmpeg ffprobe; do
    fetch "https://ffmpeg.martin-riedl.de/redirect/latest/macos/arm64/release/$t.zip" "$WORK/$t.zip"
    unzip -o -q "$WORK/$t.zip" -d "$BIN"
    chmod +x "$BIN/$t"
  done
fi
# Catatan: output ditampung dulu. "cmd | grep -q" + pipefail = gagal palsu (grep berhenti duluan → cmd kena SIGPIPE).
FILTERS="$("$BIN/ffmpeg" -hide_banner -filters 2>/dev/null || true)"
grep -qE '^ *[^ ]+ +ass ' <<<"$FILTERS" || { echo "ffmpeg tanpa libass (subtitle tidak bisa dibakar)."; exit 1; }

# ---------- yt-dlp + deno ----------
if [ ! -x "$BIN/deno" ]; then
  say "deno (dipakai yt-dlp untuk tantangan JavaScript YouTube)"
  fetch "https://github.com/denoland/deno/releases/latest/download/deno-aarch64-apple-darwin.zip" "$WORK/deno.zip"
  unzip -o -q "$WORK/deno.zip" -d "$BIN"
  chmod +x "$BIN/deno"
fi

# ---------- Node (Clip animasi / Remotion) ----------
if [ ! -x "$BIN/node" ]; then
  say "Node $NODE_VER"
  fetch "https://nodejs.org/dist/$NODE_VER/node-$NODE_VER-darwin-arm64.tar.gz" "$WORK/node.tgz"
  tar xzf "$WORK/node.tgz" -C "$WORK"
  cp "$WORK/node-$NODE_VER-darwin-arm64/bin/node" "$BIN/node"
fi

# ---------- Python + numpy / opencv / fonttools ----------
if [ ! -x "$BIN/python/bin/python3" ]; then
  say "Python $PY_SERIES (python-build-standalone) + numpy, opencv, fonttools"
  PY_URL="$(curl -fsSL https://api.github.com/repos/astral-sh/python-build-standalone/releases/latest \
    | grep -oE "https://[^\"]*cpython-${PY_SERIES//./\\.}\.[0-9]+%2B[0-9]+-aarch64-apple-darwin-install_only_stripped\.tar\.gz" | sed -n 1p)"
  [ -n "$PY_URL" ] || { echo "Python $PY_SERIES tidak ditemukan di rilis terbaru python-build-standalone."; exit 1; }
  fetch "$PY_URL" "$WORK/py.tgz"
  rm -rf "$BIN/python"
  tar xzf "$WORK/py.tgz" -C "$BIN"
  "$BIN/python/bin/python3" -m pip install -q --disable-pip-version-check --no-warn-script-location numpy opencv-python-headless fonttools
  find "$BIN/python" -name '__pycache__' -type d -prune -exec rm -rf {} +
fi
"$BIN/python/bin/python3" -c 'import cv2, numpy, fontTools' || { echo "Python bawaan tidak lengkap."; exit 1; }

# ---------- yt-dlp (paket Python, dijalankan lewat Python bawaan) ----------
# Bukan yt-dlp_macos: versi satu-file itu membongkar dirinya tiap dijalankan (±9 detik per panggilan → "Proses" link
# YouTube bisa > 60 detik). Paket Python mulai < 1 detik. [default] = termasuk yt-dlp-ejs (pemecah tantangan JS YouTube, pakai deno).
if ! "$BIN/python/bin/python3" -c 'import yt_dlp, yt_dlp_ejs' 2>/dev/null || [ ! -f "$BIN/yt-dlp" ] || ! grep -q 'python3" -m yt_dlp' "$BIN/yt-dlp"; then
  say "yt-dlp (paket Python)"
  "$BIN/python/bin/python3" -m pip install -q --disable-pip-version-check --no-warn-script-location -U "yt-dlp[default]"
  find "$BIN/python" -name '__pycache__' -type d -prune -exec rm -rf {} +
  rm -f "$BIN/yt-dlp"
  cat > "$BIN/yt-dlp" <<'SH'
#!/bin/sh
# yt-dlp bawaan BisaClip: paket Python di Python bawaan aplikasi (lihat desktop/scripts/vendor-mac.sh)
DIR="$(cd "$(dirname "$0")" && pwd)"
exec "$DIR/python/bin/python3" -m yt_dlp "$@"
SH
  chmod +x "$BIN/yt-dlp"
fi
"$BIN/yt-dlp" --version >/dev/null || { echo "yt-dlp bawaan tidak jalan."; exit 1; }

# ---------- whisper-cli (Metal, tanpa dylib luar) ----------
if [ ! -x "$BIN/whisper-cli" ]; then
  [ -n "$WHISPER_TAG" ] || WHISPER_TAG="$(curl -fsSL https://api.github.com/repos/ggml-org/whisper.cpp/releases/latest | grep -oE '"tag_name": *"[^"]+"' | cut -d'"' -f4)"
  say "whisper-cli $WHISPER_TAG (build dari sumber)"
  if ! command -v cmake >/dev/null; then
    python3 -m venv "$WORK/cmake-venv" && "$WORK/cmake-venv/bin/pip" install -q cmake
    export PATH="$WORK/cmake-venv/bin:$PATH"
  fi
  [ -d "$WORK/whisper.cpp/.git" ] || git clone -q --depth 1 --branch "$WHISPER_TAG" https://github.com/ggml-org/whisper.cpp "$WORK/whisper.cpp"
  # Command Line Tools kadang menyisakan folder header C++ yang tidak lengkap (usr/include/c++/v1 tanpa <mutex>, <array>)
  # yang didahulukan compiler → "fatal error: 'mutex' file not found". Header lengkap dari SDK ditunjuk langsung.
  SDK="$(xcrun --show-sdk-path)"
  CXXF=""
  [ -f /Library/Developer/CommandLineTools/usr/include/c++/v1/mutex ] || CXXF="-isystem $SDK/usr/include/c++/v1"
  rm -rf "$WORK/whisper.cpp/build"
  cmake -S "$WORK/whisper.cpp" -B "$WORK/whisper.cpp/build" -DCMAKE_BUILD_TYPE=Release -DBUILD_SHARED_LIBS=OFF \
    -DCMAKE_OSX_SYSROOT="$SDK" -DCMAKE_CXX_FLAGS="$CXXF" -DGGML_NATIVE=OFF -DGGML_OPENMP=OFF \
    -DGGML_METAL=ON -DGGML_METAL_EMBED_LIBRARY=ON -DWHISPER_BUILD_TESTS=OFF -DWHISPER_BUILD_EXAMPLES=ON -DCMAKE_OSX_DEPLOYMENT_TARGET=12.0 >/dev/null
  cmake --build "$WORK/whisper.cpp/build" --config Release -j 8 --target whisper-cli >/dev/null
  cp "$WORK/whisper.cpp/build/bin/whisper-cli" "$BIN/whisper-cli"
fi
if grep -qE '/opt/homebrew|@rpath' <<<"$(otool -L "$BIN/whisper-cli")"; then echo "whisper-cli masih bergantung pada library luar."; exit 1; fi

# ---------- Model deteksi wajah ----------
mkdir -p "$BIN/models"
if [ ! -f "$BIN/models/face_detection_yunet.onnx" ]; then
  if [ -f "$REPO/storage/models/face_detection_yunet.onnx" ]; then cp "$REPO/storage/models/face_detection_yunet.onnx" "$BIN/models/"
  else fetch "https://github.com/opencv/opencv_zoo/raw/main/models/face_detection_yunet/face_detection_yunet_2023mar.onnx" "$BIN/models/face_detection_yunet.onnx"; fi
fi

# Tidak ada yang boleh bergantung pada Homebrew / XAMPP (laptop user tidak punya)
say "Cek ketergantungan library"
bad=0
for f in php ffmpeg ffprobe node whisper-cli deno; do
  if grep -qE '/opt/homebrew|/usr/local|/Applications/XAMPP' <<<"$(otool -L "$BIN/$f" 2>/dev/null | tail -n +2)"; then echo "  $f bergantung pada library luar:"; otool -L "$BIN/$f" | grep -E '/opt/homebrew|/usr/local|XAMPP'; bad=1; fi
done
[ $bad = 0 ] || exit 1
du -sh "$BIN"/* | sort -h
echo; echo "Selesai: $BIN"
