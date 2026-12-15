#!/usr/bin/env python3
"""Upscale gambar 2x / 4x dengan AI super-resolution untuk halaman Upscale gambar BisaClip (upscale.php).

Pemakaian: upscale_image.py <input> <output> <scale 2|4> <status.json> <sr_cmd_json> <tileW> <tileH> [maxSide]
  sr_cmd_json : perintah super-resolution (JSON list), antarmuka sama dengan tools/superres (Mac) / tools/superres.py:
                <cmd> inW inH outW outH, stdin BGRA mentah, stdout BGRA mentah (hasil 4x diperkecil ke ukuran tujuan).
                "[]" = tanpa AI (resize Lanczos + sedikit dipertajam).
  tileW/tileH : ukuran input maksimal sekali proses AI (Mac: 1920x1080). Gambar besar dipotong per tile dengan margin
                yang saling menimpa, lalu hanya bagian tengah tiap tile yang dipakai supaya sambungan tidak terlihat.
  maxSide     : sisi terpanjang hasil maksimal (default 8192); input diperkecil dulu kalau hasil melebihi batas ini.
Status (state queued|running|done|error, progress 0-100, msg, ai) ditulis ke status.json. Satu gambar diproses sekali
waktu (kunci file di folder status), gambar lain menunggu dengan state queued.
"""
import json
import math
import os
import subprocess
import sys
import time

import cv2
import numpy as np

try:
    import fcntl  # Windows (bisaclip-w): tanpa kunci antrean
except ImportError:
    fcntl = None

MARGIN = 24


def main():
    src, dst, scale, status_path, sr_json, tw, th = sys.argv[1:8]
    scale, tw, th = int(scale), int(tw), int(th)
    max_side = int(sys.argv[8]) if len(sys.argv) > 8 else 8192
    sr = json.loads(sr_json)
    st = {'state': 'queued', 'progress': 0, 'msg': 'Menunggu antrean…', 'ai': bool(sr), 'pid': os.getpid()}

    def save(**kw):
        st.update(kw, t=time.time())
        tmp = status_path + '.tmp'
        with open(tmp, 'w') as f:
            json.dump(st, f)
        os.replace(tmp, status_path)

    save()
    lock = open(os.path.join(os.path.dirname(os.path.dirname(os.path.abspath(status_path))), '.lock'), 'w')
    while fcntl:
        try:
            fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
            break
        except OSError:
            save()  # tetap segar supaya tidak dianggap macet
            time.sleep(1.5)
    try:
        save(state='running', msg='Membaca gambar…')
        img = cv2.imread(src, cv2.IMREAD_UNCHANGED)
        if img is None:
            raise RuntimeError('Gambar tidak bisa dibaca')
        if img.dtype != np.uint8:
            img = cv2.convertScaleAbs(img, alpha=255.0 / (65535 if img.dtype == np.uint16 else max(1.0, float(img.max()))))
        if img.ndim == 2:
            img = cv2.cvtColor(img, cv2.COLOR_GRAY2BGR)
        alpha = None
        if img.shape[2] == 4:
            alpha = img[:, :, 3]
            img = img[:, :, :3]
        h, w = img.shape[:2]
        # Hasil terlalu besar: input diperkecil dulu supaya hasil akhir tepat <= maxSide (skala tetap bilangan bulat)
        if max(w, h) * scale > max_side:
            k = max_side / scale / max(w, h)
            w, h = max(1, int(w * k)), max(1, int(h * k))
            img = cv2.resize(img, (w, h), interpolation=cv2.INTER_AREA)
            if alpha is not None:
                alpha = cv2.resize(alpha, (w, h), interpolation=cv2.INTER_AREA)
        ow, oh = w * scale, h * scale
        out = None
        if sr and min(w, h) >= 16:
            try:
                out = ai_upscale(img, scale, sr, tw, th, lambda p: save(progress=round(p * 95, 1), msg='AI upscale…'))
            except Exception as e:  # AI gagal / tidak didukung: jalur biasa
                sys.stderr.write(f'upscale AI gagal: {e}\n')
                out = None
        if out is None:
            save(ai=False, msg='Menskalakan…')
            out = cv2.resize(img, (ow, oh), interpolation=cv2.INTER_LANCZOS4)
            blur = cv2.GaussianBlur(out, (0, 0), 1.0 * scale / 2)
            out = cv2.addWeighted(out, 1.35, blur, -0.35, 0)
        if alpha is not None:
            out = np.dstack([out, cv2.resize(alpha, (ow, oh), interpolation=cv2.INTER_CUBIC)])
        save(progress=97, msg='Menyimpan…')
        ext = os.path.splitext(dst)[1].lower()
        params = [cv2.IMWRITE_JPEG_QUALITY, 95] if ext in ('.jpg', '.jpeg') else [cv2.IMWRITE_WEBP_QUALITY, 95] if ext == '.webp' \
            else [cv2.IMWRITE_PNG_COMPRESSION, 3]
        if not cv2.imwrite(dst + '.part' + ext, out, params):
            raise RuntimeError('Gagal menyimpan hasil')
        os.replace(dst + '.part' + ext, dst)
        save(state='done', progress=100, msg='Selesai', ow=ow, oh=oh, size=os.path.getsize(dst))
    except Exception as e:
        save(state='error', msg=str(e) or 'Gagal upscale')
        sys.exit(1)


def ai_upscale(img, scale, sr, tw, th, progress):
    """Tile dengan margin: tiap tile (≤ tw x th) di-upscale terpisah, lalu bagian tengahnya ditempel ke kanvas hasil."""
    h, w = img.shape[:2]
    cw, ch = tw - 2 * MARGIN, th - 2 * MARGIN
    nx, ny = (1, 1) if w <= tw and h <= th else (max(1, math.ceil(w / cw)), max(1, math.ceil(h / ch)))
    xs = [round(i * w / nx) for i in range(nx + 1)]
    ys = [round(j * h / ny) for j in range(ny + 1)]
    out = np.zeros((h * scale, w * scale, 3), np.uint8)
    bgra = cv2.cvtColor(img, cv2.COLOR_BGR2BGRA)
    total, done = nx * ny, 0
    for j in range(ny):
        for i in range(nx):
            x0, x1, y0, y1 = xs[i], xs[i + 1], ys[j], ys[j + 1]
            mx0, my0 = (0, 0) if total == 1 else (max(0, x0 - MARGIN), max(0, y0 - MARGIN))
            mx1, my1 = (w, h) if total == 1 else (min(w, x1 + MARGIN), min(h, y1 + MARGIN))
            tile = np.ascontiguousarray(bgra[my0:my1, mx0:mx1])
            tw_, th_ = mx1 - mx0, my1 - my0
            need = tw_ * scale * th_ * scale * 4
            for _ in range(3):  # superres Mac kadang gagal sesaat (assertion Metal), biasanya berhasil saat diulang
                r = subprocess.run(sr + [str(tw_), str(th_), str(tw_ * scale), str(th_ * scale)],
                                   input=tile.tobytes(), capture_output=True)
                if (r.returncode == 0 and len(r.stdout) >= need) or r.returncode == 3:
                    break
            if r.returncode != 0 or len(r.stdout) < need:
                raise RuntimeError(f'superres kode {r.returncode}: {r.stderr.decode(errors="ignore")[-300:]}')
            up = np.frombuffer(r.stdout[:need], np.uint8).reshape(th_ * scale, tw_ * scale, 4)[:, :, :3]
            out[y0 * scale:y1 * scale, x0 * scale:x1 * scale] = \
                up[(y0 - my0) * scale:(y1 - my0) * scale, (x0 - mx0) * scale:(x1 - mx0) * scale]
            done += 1
            progress(done / total)
    return out


if __name__ == '__main__':
    main()
