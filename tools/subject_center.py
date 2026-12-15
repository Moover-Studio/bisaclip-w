"""
Posisi potongan vertikal sepanjang satu shot (clip narasi): footage horizontal dipotong jadi 9:16 / 1:1 mengikuti objek utamanya.

Membaca frame mentah (BGR24) dari stdin, ukuran --width x --height, --fps frame per detik.

Patokan objek utama, urut prioritas:
  1. --anchor x0,y0,x1,y1,t : kotak objek yang dibahas kalimat narasi (ditandai AI saat footage dicek), di frame detik ke-t.
     Kotak itu diikuti ke depan & ke belakang dengan pencocokan pola (template matching), jadi potongan ikut bergerak bersama objeknya.
  2. Wajah (OpenCV YuNet) terbesar per frame.
  3. Gerakan: pusat area yang paling banyak bergerak (posisi tetap).
  4. Detail: pusat area paling ramai tepi, condong ke tengah (posisi tetap).

Jalur posisi lalu dihaluskan seperti operator kamera: ada zona mati (objek bergeser sedikit → kamera diam), gerak kamera dibatasi
kecepatannya dan dihaluskan, supaya tidak goyang / patah-patah.

Hasil (stdout, JSON): {"keys": [[detik, cx], ...], "cy": 0..1, "how": "track" | "face" | "motion" | "detail" | "none"}
  cx = titik tengah potongan (0..1 dari lebar media) pada detik itu (dihitung dari frame pertama yang dibaca).

Dipanggil oleh narasi_lib.php (nar_subject_track).
"""
import argparse
import json
import sys

import cv2
import numpy as np


def weighted_center(m):
    """Pusat massa peta bobot (0..1); None kalau kosong."""
    s = float(m.sum())
    if s <= 1e-6:
        return None
    h, w = m.shape
    xs = (m.sum(axis=0) * np.arange(w)).sum() / s
    ys = (m.sum(axis=1) * np.arange(h)).sum() / s
    return (xs + 0.5) / w, (ys + 0.5) / h


def track_anchor(grays, box, i0):
    """Ikuti kotak (piksel) dari frame i0 ke depan & ke belakang. Hasil: pusat-x (piksel) per frame, None = tidak terlihat."""
    H, W = grays[0].shape
    x0, y0, x1, y1 = box
    bw, bh = max(12.0, x1 - x0), max(12.0, y1 - y0)
    out = [None] * len(grays)
    out[i0] = (x0 + x1) / 2

    def cut(g, cx, cy, w, h):
        ax = int(round(min(max(0, cx - w / 2), W - w)))
        ay = int(round(min(max(0, cy - h / 2), H - h)))
        return g[ay:ay + int(h), ax:ax + int(w)]

    def run(order):
        cx, cy = (x0 + x1) / 2, (y0 + y1) / 2
        tw, th = int(min(bw, W)), int(min(bh, H))
        tpl = cut(grays[i0], cx, cy, tw, th)
        for i in order:
            g = grays[i]
            # area pencarian: kotak diperlebar (objek bisa bergerak cepat, mis. pemain berlari)
            sx0, sx1 = int(max(0, cx - tw * 1.5)), int(min(W, cx + tw * 1.5))
            sy0, sy1 = int(max(0, cy - th * 1.2)), int(min(H, cy + th * 1.2))
            area = g[sy0:sy1, sx0:sx1]
            if tpl.shape[0] < 6 or tpl.shape[1] < 6 or area.shape[0] < tpl.shape[0] or area.shape[1] < tpl.shape[1]:
                continue
            res = cv2.matchTemplate(area, tpl, cv2.TM_CCOEFF_NORMED)
            _, score, _, loc = cv2.minMaxLoc(res)
            if score < 0.3:
                continue   # objek tertutup / blur sesaat: posisi ditahan
            cx = sx0 + loc[0] + tpl.shape[1] / 2
            cy = sy0 + loc[1] + tpl.shape[0] / 2
            out[i] = cx
            if score > 0.55:   # pola diperbarui pelan-pelan supaya tetap cocok walau objek berubah bentuk / arah
                new = cut(g, cx, cy, tpl.shape[1], tpl.shape[0])
                if new.shape == tpl.shape:
                    tpl = cv2.addWeighted(tpl, 0.7, new, 0.3, 0)

    run(range(i0 + 1, len(grays)))
    run(range(i0 - 1, -1, -1))
    return out


def faces_per_frame(frames, model, W, H):
    """Pusat wajah terbesar per frame (None kalau tidak ada / terlalu kecil)."""
    out = [None] * len(frames)
    try:
        det = cv2.FaceDetectorYN.create(model, '', (W, H), 0.75, 0.3, 50)
    except cv2.error:
        return out
    for i, f in enumerate(frames):
        _, faces = det.detect(f)
        if faces is None or not len(faces):
            continue
        best = max(faces, key=lambda d: d[2] * d[3] * d[14])
        if best[3] >= H * 0.06:   # wajah kecil (penonton / jauh) bukan patokan
            out[i] = (best[0] + best[2] / 2, best[1] + best[3] / 2)
    return out


def fill(series):
    """Isi None dengan nilai terdekat (ditahan); semua None → None."""
    idx = [i for i, v in enumerate(series) if v is not None]
    if not idx:
        return None
    return [series[i] if series[i] is not None else series[min(idx, key=lambda k: abs(k - i))] for i in range(len(series))]


def camera(raw, frac, fps):
    """Jalur kamera halus dari jalur objek (0..1): zona mati, kecepatan terbatas, lalu dihaluskan."""
    half = frac / 2
    lo, hi = half, 1 - half

    def clamp(v):
        return min(hi, max(lo, v)) if lo <= hi else 0.5

    dead = frac * 0.16              # objek boleh bergeser ±16% lebar potongan tanpa kamera ikut bergerak
    vmax = frac * 0.6 / fps         # kamera maks. bergeser 60% lebar potongan per detik
    p = clamp(float(np.median(raw[:max(1, int(fps * 0.6))])))
    path = []
    for v in raw:
        d = v - p
        if abs(d) > dead:
            p += float(np.sign(d)) * min((abs(d) - dead) * 0.4, vmax)
        p = clamp(p)
        path.append(p)
    k = max(1, int(fps * 0.5))      # rata-rata bergerak ±0,5 dtk: kamera mulai & berhenti tanpa sentakan
    pad = np.pad(np.array(path), k, mode='edge')
    sm = np.convolve(pad, np.ones(2 * k + 1) / (2 * k + 1), mode='valid')
    return [clamp(float(v)) for v in sm]


def static_center(grays):
    """Posisi tetap untuk shot tanpa patokan: pusat gerakan, atau pusat detail (condong ke tengah). Hasil: ((cx, cy), how)."""
    n = len(grays)
    H, W = grays[0].shape
    if n >= 2:
        acc = np.zeros((H, W), np.float32)
        gf = [g.astype(np.float32) for g in grays]
        for g0, g1 in zip(gf, gf[1:]):
            d = np.abs(g1 - g0)
            thr = max(12.0, float(np.percentile(d, 90)))
            acc += np.where(d > thr, d, 0)
        cc = weighted_center(cv2.GaussianBlur(acc, (0, 0), W / 20))
        # gerakan merata di seluruh layar (kamera menyapu) tidak memberi patokan
        if cc is not None and acc.max() > 0 and float((acc > acc.max() * 0.25).mean()) < 0.45:
            return cc, 'motion'
    e = cv2.Canny(grays[n // 2], 60, 150).astype(np.float32)
    cc = weighted_center(cv2.GaussianBlur(e, (0, 0), W / 15))
    if cc is not None:
        return (0.5 + (cc[0] - 0.5) * 0.7, 0.5 + (cc[1] - 0.5) * 0.7), 'detail'
    return (0.5, 0.5), 'none'


def main():
    p = argparse.ArgumentParser()
    p.add_argument('--width', type=int, required=True)
    p.add_argument('--height', type=int, required=True)
    p.add_argument('--fps', type=float, default=6)
    p.add_argument('--frac', type=float, default=0.32, help='lebar potongan / lebar media (0..1)')
    p.add_argument('--anchor', default='', help='x0,y0,x1,y1,t (0..1, detik)')
    p.add_argument('--cuts', default='', help='detik pergantian shot di footage, dipisah koma')
    p.add_argument('--model', required=True)
    a = p.parse_args()
    W, H = a.width, a.height
    size = W * H * 3
    raw = sys.stdin.buffer.read()
    frames = [np.frombuffer(raw, np.uint8, size, i * size).reshape(H, W, 3) for i in range(len(raw) // size)]
    if not frames:
        print(json.dumps({'keys': [[0, 0.5]], 'cy': 0.5, 'how': 'none'}))
        return
    grays = [cv2.GaussianBlur(cv2.cvtColor(f, cv2.COLOR_BGR2GRAY), (3, 3), 0) for f in frames]
    n = len(frames)
    frac = max(0.05, min(1.0, a.frac))
    anchor = None
    if a.anchor:
        try:
            x0, y0, x1, y1, t = [float(v) for v in a.anchor.split(',')]
            if x1 - x0 > 0.01 and y1 - y0 > 0.01:
                anchor = ((x0 * W, y0 * H, x1 * W, y1 * H), min(n - 1, max(0, int(round(t * a.fps)))), (y0 + y1) / 2)
        except ValueError:
            anchor = None

    # Footage berisi beberapa shot: tiap shot dicari patokannya sendiri, dan kamera pindah seketika di titik potong (bukan menggeser)
    cut_t = sorted(float(c) for c in a.cuts.split(',') if c.strip()) if a.cuts else []
    bounds = [0] + [i for i in sorted({int(round(c * a.fps)) for c in cut_t}) if 0 < i < n] + [n]
    keys, hows, cy = [], [], None
    for s, e in zip(bounds, bounds[1:]):
        g, f = grays[s:e], frames[s:e]
        xs, how = None, ''
        if anchor and s <= anchor[1] < e:
            try:
                xs = fill(track_anchor(g, anchor[0], anchor[1] - s))
                how, cy = 'track', anchor[2]
            except cv2.error:
                xs = None
        if xs is None:
            fc = faces_per_frame(f, a.model, W, H)
            if sum(v is not None for v in fc) >= max(1, len(f) // 3):
                filled = fill(fc)
                xs, how = [v[0] for v in filled], 'face'
                if cy is None:
                    cy = min(0.9, float(np.mean([v[1] for v in filled])) / H + 0.08)
        if xs is None:
            (cx, ccy), how = static_center(g)
            path = [min(1 - frac / 2, max(frac / 2, cx)) if frac < 1 else 0.5] * len(g)
            if cy is None:
                cy = ccy
        else:
            path = camera([v / W for v in xs], frac, a.fps)
        if keys and s > 0:
            t_cut = next((c for c in cut_t if abs(c * a.fps - s) <= 1), s / a.fps)
            keys.append([round(max(0.0, t_cut - 0.004), 3), keys[-1][1]])   # tepat sebelum potong: posisi lama
            keys.append([round(t_cut, 3), round(path[0], 4)])
        keys += [[round((s + i) / a.fps, 3), round(v, 4)] for i, v in enumerate(path)]
        hows.append(how)
    keys.sort(key=lambda k: k[0])
    print(json.dumps({'keys': keys, 'cy': round(max(0.0, min(1.0, cy if cy is not None else 0.5)), 4), 'how': '+'.join(hows)}))


if __name__ == '__main__':
    main()
