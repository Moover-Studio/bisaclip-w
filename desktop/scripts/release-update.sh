#!/bin/bash
# Rilis update kode BisaClip untuk tombol "Update" di aplikasi Mac (tanpa pasang ulang DMG).
#   desktop/scripts/release-update.sh 1.0.1 "Catatan singkat perubahan"            → buat paket di desktop/dist/update/
#   desktop/scripts/release-update.sh 1.0.1 "Catatan singkat perubahan" --publish  → + rilis GitHub bisaclip-w (tag v1.0.1)
# Paket = kode hasil stage-app.sh TANPA anim/node_modules, tools/rclone & defaults/ (key bawaan): dipinjam dari DMG terpasang.
# shell_min = versi DMG (desktop/package.json "version") yang dibutuhkan. Naikkan versi package.json & buat DMG baru
# kalau tool bawaan, main.js/front.js, atau anim/package.json berubah; update lewat tombol tidak bisa mengganti bagian itu.
set -euo pipefail
HERE="$(cd "$(dirname "$0")/.." && pwd)"
REPO="$(cd "$HERE/.." && pwd)"
VER="${1:-}"; NOTES="${2:-}"; PUBLISH="${3:-}"
GH_REPO="Moover-Studio/bisaclip-w"
[[ "$VER" =~ ^[0-9]+\.[0-9]+\.[0-9]+$ ]] || { echo "Pakai: $0 <versi x.y.z> \"catatan\" [--publish]"; exit 1; }
CUR="$(tr -d ' \n' < "$REPO/VERSION" 2>/dev/null || echo 0.0.0)"
newer() { [ "$(printf '%s\n%s\n' "$1" "$2" | sort -V | tail -1)" = "$1" ] && [ "$1" != "$2" ]; }
if ! newer "$VER" "$CUR" && [ "$VER" != "$CUR" ]; then echo "Versi $VER harus lebih baru dari $CUR"; exit 1; fi
SHELL_MIN="$(python3 -c 'import json,sys; print(json.load(open(sys.argv[1]))["version"])' "$HERE/package.json")"

echo "$VER" > "$REPO/VERSION"
bash "$HERE/scripts/stage-app.sh"

OUT="$HERE/dist/update"; mkdir -p "$OUT"
FILE="bisaclip-app-mac-$VER.tar.gz"
echo "==> Paket update → $OUT/$FILE"
COPYFILE_DISABLE=1 tar -czf "$OUT/$FILE" -C "$HERE/build/app" --exclude './defaults' --exclude './anim/node_modules' --exclude './tools/rclone' --exclude '__pycache__' .
tar -tzf "$OUT/$FILE" | grep -q 'defaults/gemini' && { echo "GAGAL: key bawaan ikut terbungkus"; exit 1; }
SHA="$(shasum -a 256 "$OUT/$FILE" | cut -d' ' -f1)"; SIZE="$(stat -f%z "$OUT/$FILE")"
python3 - "$OUT/update-mac.json" "$VER" "$SHELL_MIN" "$FILE" "$SHA" "$SIZE" "$NOTES" <<'PY'
import json, sys, datetime
p, ver, smin, f, sha, size, notes = sys.argv[1:]
json.dump({'version': ver, 'shell_min': smin, 'file': f, 'sha256': sha, 'size': int(size), 'notes': notes,
           'date': datetime.datetime.now().astimezone().isoformat(timespec='seconds')}, open(p, 'w'), indent=1, ensure_ascii=False)
PY
cat "$OUT/update-mac.json"; echo

[ "$PUBLISH" = "--publish" ] || { echo "Paket siap (belum dipublikasikan). Jalankan lagi dengan --publish untuk merilis."; exit 0; }

# Token GitHub dari kredensial git (keychain); tidak pernah dicetak
TOK=$(printf 'protocol=https\nhost=github.com\n\n' | git credential fill 2>/dev/null | sed -n 's/^password=//p')
[ -n "$TOK" ] || { echo "GAGAL: kredensial GitHub tidak ditemukan"; exit 1; }
api() { curl -sS -H "Authorization: Bearer $TOK" -H "Accept: application/vnd.github+json" "$@"; }
BODY=$(python3 -c 'import json,sys; print(json.dumps({"tag_name": "v"+sys.argv[1], "target_commitish": "main", "name": "BisaClip "+sys.argv[1], "body": sys.argv[2] or "Update BisaClip", "make_latest": "true"}))' "$VER" "$NOTES")
REL=$(api -X POST "https://api.github.com/repos/$GH_REPO/releases" -d "$BODY")
RID=$(printf '%s' "$REL" | python3 -c 'import json,sys; d=json.load(sys.stdin); print(d.get("id") or "")')
[ -n "$RID" ] || { echo "GAGAL membuat rilis: $(printf '%s' "$REL" | head -c 300)"; exit 1; }
for f in "$FILE" update-mac.json; do
  CT=application/gzip; [ "$f" = update-mac.json ] && CT=application/json
  api -X POST -H "Content-Type: $CT" --data-binary @"$OUT/$f" "https://uploads.github.com/repos/$GH_REPO/releases/$RID/assets?name=$f" \
    | python3 -c 'import json,sys; d=json.load(sys.stdin); print("    terunggah:", d.get("name"), d.get("size"), d.get("message",""))'
done
echo "==> Rilis v$VER: https://github.com/$GH_REPO/releases/tag/v$VER"
