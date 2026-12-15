"""Cari posisi clip di video sumber lewat suara (dipakai clipmatch_lib.php).

Pakai: python clipmatch.py <src.f32> <clip.f32>
  - audio mono 8 kHz float32 mentah (ffmpeg -ac 1 -ar 8000 -f f32le)
  - sidik jari sumber disimpan di <src.f32>.feat.npy supaya clip berikutnya tidak menghitung ulang
Keluaran JSON: {"clip_dur", "ranges": [{"clip": [a, b], "src": [a, b], "score", "corr"}], "windows": n}
  ranges = bagian clip yang ditemukan di sumber (lebih dari satu kalau clip berisi beberapa potongan).

Cara kerja: spektrum per 20 ms (32 pita log 100 Hz–3,8 kHz), turunan waktunya dinormalisasi (tahan beda volume / EQ),
clip dicocokkan per jendela 6 dtk (geser 3 dtk) ke seluruh sumber dengan korelasi FFT, jendela dengan offset sama
digabung jadi rentang, lalu posisi dihaluskan sampai tingkat sampel dengan korelasi gelombang.
"""
import json
import os
import sys

import numpy as np

SR, HOP, WIN, NB = 8000, 160, 512, 32
FPS = SR / HOP


def feats(x):
    if len(x) < WIN + HOP * 4:
        return np.zeros((0, NB), np.float32)
    n = 1 + (len(x) - WIN) // HOP
    out = []
    edges = np.geomspace(100, 3800, NB + 1) / (SR / 2) * (WIN // 2)
    win = np.hanning(WIN).astype(np.float32)
    for s in range(0, n, 20000):   # per blok supaya memori tetap kecil untuk video panjang
        m = min(n, s + 20000)
        idx = np.arange(WIN)[None, :] + HOP * np.arange(s, m)[:, None]
        sp = np.abs(np.fft.rfft(x[idx] * win[None, :], axis=1)) ** 2
        e = np.stack([sp[:, int(a):max(int(a) + 1, int(b))].sum(1) for a, b in zip(edges[:-1], edges[1:])], 1)
        out.append(np.log(e + 1e-9).astype(np.float32))
    f = np.concatenate(out)
    d = np.diff(f, axis=0)
    d -= d.mean(1, keepdims=True)
    d /= (np.linalg.norm(d, axis=1, keepdims=True) + 1e-9)
    return d.astype(np.float32)


def src_feats(path):
    cache = path + '.feat.npy'
    if os.path.exists(cache) and os.path.getmtime(cache) >= os.path.getmtime(path):
        return np.load(cache)
    S = feats(np.fromfile(path, np.float32))
    np.save(cache, S)
    return S


class Corr:
    """Korelasi banyak potongan ke satu sumber: FFT sumber per pita dihitung sekali."""

    def __init__(self, S, maxlen):
        self.n = len(S)
        self.L = 1 << int(np.ceil(np.log2(self.n + maxlen)))
        self.F = [np.fft.rfft(S[:, b], self.L) for b in range(NB)]

    def scores(self, q):
        m = len(q)
        acc = np.zeros(self.L, np.float64)
        for b in range(NB):
            acc += np.fft.irfft(self.F[b] * np.conj(np.fft.rfft(q[:, b], self.L)), self.L)
        return acc[: self.n - m + 1] / m


def refine(src, clip, c0, s0, seg=SR * 4):
    a = clip[c0: c0 + seg]
    lo = max(0, s0 - 400)
    b = src[lo: s0 + 400 + len(a)]
    if len(a) < SR // 2 or len(b) < len(a):
        return s0, 0.0
    L = 1 << int(np.ceil(np.log2(len(a) + len(b))))
    r = np.fft.irfft(np.fft.rfft(b, L) * np.conj(np.fft.rfft(a, L)), L)[: len(b) - len(a) + 1]
    k = int(np.argmax(r))
    norm = np.linalg.norm(a) * np.linalg.norm(b[k: k + len(a)]) + 1e-9
    return lo + k, float(r[k] / norm)


def main():
    src_path, clip_path = sys.argv[1], sys.argv[2]
    S = src_feats(src_path)
    clip = np.fromfile(clip_path, np.float32)
    C = feats(clip)
    clip_dur = len(clip) / SR
    if len(C) < FPS or len(S) <= len(C) // 2:
        print(json.dumps({'clip_dur': round(clip_dur, 3), 'ranges': [], 'windows': 0}))
        return
    W = int(min(6 * FPS, len(C)))
    STEP = int(3 * FPS) if len(C) > W else W
    starts = list(range(0, len(C) - W + 1, STEP))
    if starts[-1] + W < len(C):
        starts.append(len(C) - W)   # jendela terakhir menempel ke ujung clip
    cor = Corr(S, W)
    rows = []
    for c in starts:
        if len(S) < W:
            break
        sc = cor.scores(C[c: c + W])
        k = int(np.argmax(sc))
        g = int(FPS)
        rest = np.concatenate([sc[: max(0, k - g)], sc[k + g:]])
        second = float(rest.max()) if len(rest) else 0.0
        rows.append((c / FPS, k / FPS, float(sc[k]), float(sc[k]) - second))
    # Jendela dengan offset sama (± 0,15 dtk) & berurutan → satu rentang
    groups = []
    for ct, st, score, margin in rows:
        if score < 0.25 or margin < 0.08:
            continue
        off = st - ct
        g = groups[-1] if groups else None
        if g and abs(g['off'] - off) < 0.15 and ct - g['end'] < 3.5 + 1e-6:
            g['end'] = ct + W / FPS
            g['scores'].append(score)
        else:
            groups.append({'off': off, 'start': ct, 'end': ct + W / FPS, 'scores': [score]})
    # Batas tiap rentang per frame (20 ms): tiap frame clip diberikan ke offset yang paling cocok di frame itu
    # (kemiripan dihaluskan 0,5 dtk), jadi titik sambung jump cut jatuh tepat, bukan di kelipatan jendela 3 dtk.
    offs = []
    for g in groups:
        if all(abs(g['off'] - o['off']) >= 0.15 for o in offs):
            offs.append(g)
    ranges = []
    if offs:
        T = len(C)
        sim = np.full((len(offs), T), -1.0, np.float32)
        for gi, g in enumerate(offs):
            o = int(round(g['off'] * FPS))
            t0, t1 = max(0, -o), min(T, len(S) - o)
            if t1 > t0:
                sim[gi, t0:t1] = (C[t0:t1] * S[t0 + o:t1 + o]).sum(1)
        k = int(FPS / 2)
        sm = np.stack([np.convolve(r, np.ones(k) / k, mode='same') for r in sim])
        best = sm.argmax(0)
        ok = sm.max(0) > 0.15
        lab = np.where(ok, best, -1)
        # Potongan pendek (< 1 dtk) dianggap derau: ikut label sebelumnya
        runs, t = [], 0
        while t < T:
            u = t
            while u < T and lab[u] == lab[t]:
                u += 1
            runs.append([int(lab[t]), t, u])
            t = u
        merged = []
        for r in runs:
            if merged and (r[2] - r[1] < FPS or r[0] == merged[-1][0]):
                merged[-1][2] = r[2]
            else:
                merged.append(r)
        src = np.fromfile(src_path, np.float32)
        for gi, a, b in merged:
            if gi < 0 or (b - a) < 2 * FPS:
                continue
            g = offs[gi]
            ca, cb = a / FPS, min((b + 1) / FPS, clip_dur)
            if ca < 1.0:
                ca = 0.0
            if clip_dur - cb < 1.0:
                cb = clip_dur
            probe = min(cb - 0.5, ca + 0.5)
            fine, corr = refine(src, clip, int(probe * SR), int((probe + g['off']) * SR), seg=int(min(4, max(0.5, cb - probe)) * SR))
            off = fine / SR - probe
            seg_scores = sm[gi, a:b]
            ranges.append({'clip': [round(ca, 3), round(cb, 3)], 'src': [round(max(0.0, ca + off), 3), round(cb + off, 3)],
                           'score': round(float(np.mean(seg_scores)), 3), 'corr': round(corr, 3)})
    print(json.dumps({'clip_dur': round(clip_dur, 3), 'ranges': ranges, 'windows': len(rows)}))


if __name__ == '__main__':
    main()
