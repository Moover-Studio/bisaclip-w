"""
Pelacak pembicara untuk crop vertikal otomatis.

Membaca frame video mentah (BGR24) dari stdin, mendeteksi wajah (OpenCV YuNet), melacak tiap wajah,
mengukur gerakan area mulut, lalu memilih wajah yang sedang berbicara. Hasilnya berupa segmen kamera:
[{start, end, cx, cy, fh}] dengan koordinat ternormalisasi 0..1 (cx/cy = pusat wajah, fh = tinggi wajah).
Juga mencari webcam streamer (layout streaming game): wajah kecil yang posisinya tetap di sebagian besar frame.

Dipanggil oleh clip.php:
  ffmpeg ... -vf fps=10,scale=W:H -f rawvideo -pix_fmt bgr24 - | python speaker_track.py --width W --height H ...
"""
import argparse
import json
import sys

import cv2
import numpy as np


def parse_args():
    p = argparse.ArgumentParser()
    p.add_argument('--width', type=int, required=True)
    p.add_argument('--height', type=int, required=True)
    p.add_argument('--fps', type=float, default=10.0)
    p.add_argument('--model', required=True)
    p.add_argument('--words', default='', help='JSON [[start, end, word], ...] untuk tahu kapan ada suara')
    p.add_argument('--out', required=True)
    p.add_argument('--debug', action='store_true', help='Simpan data per frame untuk analisa')
    return p.parse_args()


def speech_mask(words_path, n, fps):
    """Array bool per frame: True kalau ada kata yang sedang diucapkan."""
    mask = np.ones(n, dtype=bool)
    if not words_path:
        return mask
    try:
        words = json.load(open(words_path))
    except Exception:
        return mask
    if not words:
        return mask
    mask[:] = False
    for start, end, _ in words:
        a = max(0, int((start - 0.15) * fps))
        b = min(n, int((end + 0.15) * fps) + 1)
        mask[a:b] = True
    return mask


def find_webcam(pts, n):
    """Webcam streamer: posisi wajah yang muncul di tempat sama pada frame terbanyak (minimal 25% frame).
    Wajah di dalam game bergerak / berganti, jadi kalah dari wajah webcam yang diam di pojok layar."""
    if not pts or n == 0:
        return None
    arr = np.array(pts, dtype=np.float32)
    best, best_hits = None, 0
    for cx, cy in arr[::max(1, len(arr) // 300), 1:3]:
        near = (np.abs(arr[:, 1] - cx) < 0.04) & (np.abs(arr[:, 2] - cy) < 0.05)
        hits = len(np.unique(arr[near, 0]))
        if hits > best_hits:
            best, best_hits = near, hits
    if best_hits < 0.25 * n:
        return None
    sel = arr[best]
    return {'cx': float(np.median(sel[:, 1])), 'cy': float(np.median(sel[:, 2])), 'fh': float(np.median(sel[:, 3])),
            'presence': round(best_hits / n, 3)}


def _shift_patch(img, x0, y0, x1, y1, dx, dy):
    """Potongan img[y0:y1, x0:x1] yang digeser (dx, dy) piksel, atau None kalau keluar gambar."""
    xs, ys = int(round(x0 - dx)), int(round(y0 - dy))
    xe, ye = xs + (x1 - x0), ys + (y1 - y0)
    if xs < 0 or ys < 0 or xe > img.shape[1] or ye > img.shape[0]:
        return None
    return img[ys:ye, xs:xe]


def mouth_motion(gray, prev_gray, d, W, H):
    """Gerakan mulut yang tidak bisa dijelaskan oleh pergeseran wajah: |mulut - mulut sebelumnya| setelah wajah
    disejajarkan, dikurangi selisih area dahi / mata yang juga sudah disejajarkan (noise & cahaya)."""
    cx, cy, w, h, rmx, rmy, lmx, lmy = d
    fx0, fx1 = int(max(0, cx - w * 0.6)), int(min(W, cx + w * 0.6))
    fy0, fy1 = int(max(0, cy - h * 0.6)), int(min(H, cy + h * 0.6))
    if fx1 - fx0 < 16 or fy1 - fy0 < 16:
        return 0.0
    cur = gray[fy0:fy1, fx0:fx1].astype(np.float32)
    prv = prev_gray[fy0:fy1, fx0:fx1].astype(np.float32)
    try:
        win = cv2.createHanningWindow((fx1 - fx0, fy1 - fy0), cv2.CV_32F)
        (dx, dy), _ = cv2.phaseCorrelate(prv, cur, win)
    except cv2.error:
        dx, dy = 0.0, 0.0
    if abs(dx) > w * 0.5 or abs(dy) > h * 0.5:
        dx, dy = 0.0, 0.0
    mcx, mcy = (rmx + lmx) / 2, (rmy + lmy) / 2
    mw = max(abs(lmx - rmx) * 1.6, w * 0.35)
    mh = h * 0.28
    regions = {
        'mouth': (int(max(0, mcx - mw / 2)), int(max(0, mcy - mh * 0.45)), int(min(W, mcx + mw / 2)), int(min(H, mcy + mh * 0.55))),
        'brow': (int(max(0, mcx - mw / 2)), int(max(0, cy - h * 0.35)), int(min(W, mcx + mw / 2)), int(max(1, cy - h * 0.05))),
    }
    diff = {}
    for name, (x0, y0, x1, y1) in regions.items():
        if x1 - x0 <= 3 or y1 - y0 <= 3:
            diff[name] = 0.0
            continue
        p = _shift_patch(prev_gray, x0, y0, x1, y1, dx, dy)
        if p is None:
            p = prev_gray[y0:y1, x0:x1]
        diff[name] = float(np.mean(np.abs(gray[y0:y1, x0:x1].astype(np.float32) - p.astype(np.float32))))
    return max(0.0, diff['mouth'] - diff['brow'])


# Batas gerakan mulut (persentil 90, setelah wajah disejajarkan) untuk wajah poster / foto. Data uji: poster di kamera
# goyang + noise 0,2–0,3; narasumber yang bicara / bereaksi >= 1,7. Pendengar yang benar-benar diam bisa di bawah batas:
# tidak apa-apa, kamera memang tidak perlu ke dia.
POSTER_P90 = 0.6
POSTER_MIN_FRAMES = 20  # wajah yang muncul < 2 detik tidak dinilai (datanya belum cukup; poster di shot pendek disaring BG_FACE_RATIO)
# Poster kecil (wajah ±25 px) gerak mulutnya noise, tapi posisinya diam total. Orang sungguhan di data uji: pergeseran >= 0,0018.
POSTER_STILL_STD = 0.0012
POSTER_STILL_P90 = 2.5
POSTER_STILL_FRAMES = 20  # minimal 2 detik: pendengar yang diam sebentar di shot pendek tidak ikut terbuang
# Wajah yang jauh lebih kecil dari wajah utama di shot (< 45%) = latar belakang (poster, TV, orang lewat): tidak dipilih kamera
BG_FACE_RATIO = 0.45
# Pemilihan pembicara per shot (lihat choose_speakers)
SMOOTH_SEC = 1.0      # lebar jendela perataan gerakan mulut (berpusat: ikut melihat ke depan)
SWITCH_COST = 4.0     # "harga" pindah kamera ke orang lain; makin besar makin jarang pindah
MIN_PRESENCE = 0.15   # wajah yang muncul < 15% shot diabaikan (deteksi sesaat)
# Deteksi cut kamera (lihat main)
CUT_HARD = 35.0       # beda gambar sebesar ini selalu cut
CUT_RATIO = 2.5       # selain itu harus >= 2,5x beda gambar normal beberapa frame terakhir
# Shot lebar: wajah terbesar < 10% tinggi layar. Gerakan mulut wajah sekecil ini tidak bisa dipercaya untuk memilih
# pembicara, jadi kamera tidak berpindah-pindah di dalam shot itu (satu posisi per shot).
WIDE_FH = 0.10
# Wajah terkecil yang dinilai (bagian tinggi layar). Dulu 6%: narasumber yang duduk bersandar di shot lebar (wajah ±5%)
# tidak pernah terdeteksi, kamera malah ke orang lain yang wajahnya lebih besar. Butuh input ±1280 px supaya wajah sekecil
# ini tetap terbaca (lihat pemanggil di PHP).
MIN_FACE = 0.035

# Ciri pakaian (histogram warna HSV area dada di bawah wajah), untuk mengenali orang yang sama di shot lain
LOOK_EVERY = 3        # dihitung tiap 3 frame (cukup, lebih hemat)
HEAD_MOVE_MAX = 0.12  # pergeseran kepala per frame (bagian tinggi wajah) di atas ini: gerakan mulut frame itu tidak dinilai
LOOK_WEIGHT = 0.8     # bobot kemiripan pakaian vs gerakan mulut saat memilih pembicara di shot lebar
LOOK_RANGE = 8.0      # shot close-up yang dipakai sebagai acuan: maks. 8 dtk sebelum / sesudah shot lebar
LOOK_TALK = 2.0       # rata-rata gerakan mulut saat ada suara yang dianggap pasti sedang bicara


def look_desc(frame_bgr, cx, cy, w, h):
    H, W = frame_bgr.shape[:2]
    x0, x1 = int(max(0, cx - w * 1.1)), int(min(W, cx + w * 1.1))
    y0, y1 = int(min(H - 2, cy + h * 0.75)), int(min(H, cy + h * 2.1))
    if x1 - x0 < 6 or y1 - y0 < 6:
        return None
    hsv = cv2.cvtColor(frame_bgr[y0:y1, x0:x1], cv2.COLOR_BGR2HSV)
    hist = cv2.calcHist([hsv], [0, 1, 2], None, [12, 4, 4], [0, 180, 0, 256, 0, 256]).flatten()
    s = float(hist.sum())
    return hist / s if s > 0 else None


def look_sim(a, b):
    if a is None or b is None:
        return 0.0
    return float(np.minimum(a, b).sum())   # irisan histogram, 0..1


def choose_speakers(frames, speaking, shot_cuts, fps, looks=None):
    """Pembicara per frame: [(track_id, cx, cy, fh) | None].

    Tiap shot dinilai utuh (bukan frame demi frame): gerakan mulut tiap wajah diratakan dengan jendela berpusat
    (melihat ke belakang & ke depan), dijadikan porsi terhadap semua wajah, lalu dicari urutan pembicara terbaik dengan
    biaya tiap perpindahan (Viterbi). Hasilnya: awal shot langsung ke orang yang benar-benar bicara (bukan wajah
    terbesar), perpindahan tepat di saat giliran bicara berganti, dan kamera tidak bolak-balik karena gerakan sesaat.
    Shot tanpa wajah → None (crop tengah), tidak meminjam posisi wajah dari shot lain."""
    n = len(frames)
    target = [None] * n
    looks = looks or {}
    wide_later = []   # shot lebar: diputuskan setelah pembicara shot close-up di sekitarnya diketahui
    anchors = []      # (mulai, selesai, ciri pakaian pembicara, bobot) dari shot close-up
    half = max(1, int(fps * SMOOTH_SEC / 2))
    gap = int(fps * 1.0)  # wajah yang hilang sebentar (kedip deteksi) dianggap tetap ada
    for a, b in zip(shot_cuts[:-1], shot_cuts[1:]):
        if b <= a:
            continue
        L = b - a
        pos, mot = {}, {}
        for k in range(a, b):
            for tid, cx, cy, fh, m in frames[k]:
                pos.setdefault(tid, {})[k - a] = (cx, cy, fh)
                if speaking[k]:
                    mot.setdefault(tid, {})[k - a] = m
        tids = [t for t in pos if len(pos[t]) >= max(3, MIN_PRESENCE * L)] or list(pos)
        if not tids:
            continue
        # Wajah latar belakang (jauh lebih kecil dari wajah utama) tidak ikut dipilih
        size = {t: float(np.median([p[2] for p in pos[t].values()])) for t in tids}
        big = max(size.values())
        tids = [t for t in tids if size[t] >= BG_FACE_RATIO * big]
        T = len(tids)
        present = np.zeros((T, L), dtype=bool)
        raw = np.zeros((T, L), dtype=np.float32)
        cnt = np.zeros((T, L), dtype=np.float32)
        for j, t in enumerate(tids):
            ks = sorted(pos[t])
            for k in ks:
                present[j, k] = True
            # isi celah pendek supaya wajah tidak dianggap hilang saat deteksi berkedip
            for k0, k1 in zip(ks[:-1], ks[1:]):
                if 1 < k1 - k0 <= gap:
                    present[j, k0:k1] = True
            for k, m in mot.get(t, {}).items():
                raw[j, k] = m
                cnt[j, k] = 1
        # Rata-rata gerakan mulut dalam jendela berpusat (hanya frame bersuara & wajah terdeteksi)
        ker = np.ones(2 * half + 1, dtype=np.float32)
        sm = np.zeros((T, L), dtype=np.float32)
        for j in range(T):
            # mode 'full' lalu dipotong: panjang tetap L walau shot lebih pendek dari jendela
            s_ = np.convolve(raw[j], ker, mode='full')[half:half + L]
            c_ = np.convolve(cnt[j], ker, mode='full')[half:half + L]
            sm[j] = np.where(c_ > 0, s_ / np.maximum(c_, 1), 0)
        share = sm / (sm.sum(axis=0, keepdims=True) + 0.5)
        emit = np.where(present, share, -1.0)  # wajah yang tidak ada di frame itu tidak boleh dipilih
        # Viterbi: skor kumulatif terbaik per wajah, dengan biaya pindah
        if T == 1:
            path = [0] * L
        elif big < WIDE_FH:
            # Rata-rata porsi gerakan mulut selama wajah itu terlihat (bukan jumlah): wajah yang lebih sering / lebih jelas
            # terdeteksi tidak otomatis menang atas pembicara yang wajahnya hanya sesekali terbaca (duduk bersandar, menoleh).
            seen = present.sum(axis=1)
            avg = np.where(present, share, 0).sum(axis=1) / np.maximum(seen, 1)
            avg = np.where(seen >= max(4, 0.2 * L), avg, -1.0)
            path = [int(np.argmax(avg + seen * 1e-4))] * L
            wide_later.append((a, b, tids, avg, seen, pos))
        else:
            score = emit[:, 0].copy()
            back = np.zeros((T, L), dtype=np.int32)
            for k in range(1, L):
                best = int(np.argmax(score))
                stay = score
                move = score[best] - SWITCH_COST
                take_move = move > stay
                back[:, k] = np.where(take_move, best, np.arange(T))
                score = np.where(take_move, move, stay) + emit[:, k]
            path = [0] * L
            path[-1] = int(np.argmax(score))
            for k in range(L - 1, 0, -1):
                path[k - 1] = int(back[path[k], k])
        if big >= WIDE_FH:
            # Pembicara utama shot close-up ini jadi acuan pakaian untuk shot lebar di sekitarnya — hanya kalau mulutnya
            # memang bergerak saat ada suara. Shot reaksi (orang yang mendengarkan, data uji: rata-rata 0,4 vs 5 saat
            # bicara) tidak dipakai, supaya kamera di shot lebar tidak ikut ke orang itu.
            main = tids[max(set(path), key=path.count)]
            mm = list(mot.get(main, {}).values())
            wgt = min(1.0, float(np.mean(mm)) / LOOK_TALK) if len(mm) >= 3 else 0.0
            if main in looks and wgt >= 0.3:
                anchors.append((a, b, looks[main], wgt))
        # Posisi wajah terpilih; di frame tanpa deteksi pakai posisi terdekat wajah itu
        for k in range(L):
            t = tids[path[k]]
            p = pos[t].get(k)
            if p is None:
                near = min(pos[t], key=lambda q: abs(q - k))
                p = pos[t][near]
            target[a + k] = (t, p[0], p[1], p[2])
    # Shot lebar: gerakan mulut wajah sekecil ini sering keliru (tertawa / menggeleng terbaca seperti bicara). Ditambah
    # petunjuk kedua: orang yang pakaiannya mirip pembicara di shot close-up sebelum / sesudahnya.
    rng = fps * LOOK_RANGE
    for a, b, tids, avg, seen, pos in wide_later:
        # Acuan yang paling dekat waktunya jauh lebih kuat (berkurang separuh tiap 2 dtk): biasanya kamera close-up
        # tepat sebelum / sesudah shot lebar menyorot orang yang sama yang sedang bicara
        near = [(an, w * 0.5 ** ((a - s1 if s1 <= a else s0 - b) / (fps * 2.0))) for s0, s1, an, w in anchors
                if s1 <= a and a - s1 <= rng or s0 >= b and s0 - b <= rng]
        if not near:
            continue
        top = float(avg.max())
        mot = np.where(avg >= 0, avg / top, -1.0) if top > 0 else np.where(avg >= 0, 0.0, -1.0)
        sim = np.array([max(look_sim(looks.get(t), an) * w for an, w in near) for t in tids])
        if sim.max() > 0:
            sim = sim / sim.max()
        score = np.where(avg >= 0, mot + LOOK_WEIGHT * sim, -1.0)
        t = tids[int(np.argmax(score + seen * 1e-4))]
        L = b - a
        for k in range(L):
            p = pos[t].get(k)
            if p is None:
                p = pos[t][min(pos[t], key=lambda q: abs(q - k))]
            target[a + k] = (t, p[0], p[1], p[2])
    return target


def main():
    args = parse_args()
    W, H, fps = args.width, args.height, args.fps
    frame_bytes = W * H * 3

    det = cv2.FaceDetectorYN.create(args.model, '', (W, H), score_threshold=0.6, nms_threshold=0.3, top_k=10)

    tracks = []          # {id, cx, cy, fh, last}
    look_acc = {}        # id track → [jumlah histogram pakaian, banyaknya]
    next_id = 0
    frames = []          # per frame: list (track_id, cx, cy, fh, motion)
    cam_pts = []         # semua wajah (termasuk yang kecil) untuk deteksi webcam: (frame, cx, cy, fh)
    shot_cuts = [0]      # index frame tempat terjadi pergantian kamera
    prev_gray = None
    prev_small = None
    cut_diffs = []
    i = 0

    while True:
        buf = sys.stdin.buffer.read(frame_bytes)
        if len(buf) < frame_bytes:
            break
        frame = np.frombuffer(buf, dtype=np.uint8).reshape(H, W, 3)
        gray = cv2.cvtColor(frame, cv2.COLOR_BGR2GRAY)

        # Deteksi pergantian kamera (cut) dari perbedaan gambar kecil
        small = cv2.resize(gray, (64, 36)).astype(np.float32)
        diff = float(np.mean(np.abs(small - prev_small))) if prev_small is not None else 0.0
        cut_diffs.append(round(diff, 1))
        # Cut asli = lonjakan sesaat (data uji: 58–61) dibanding frame sebelumnya (±2). Kamera pan / orang bergerak cepat
        # menghasilkan beda 11–17 terus-menerus: dulu dianggap cut di tiap frame, shot terpecah 0,1 dtk & crop meminjam shot lain.
        recent = sorted(cut_diffs[-6:-1])
        base = recent[len(recent) // 2] if recent else 0.0
        is_cut = prev_small is not None and diff > 12 and (diff > CUT_HARD or diff > CUT_RATIO * max(base, 2.0))
        # Sesaat setelah cut, gerakan di shot baru belum punya pembanding: cut kedua < 0,6 dtk hanya kalau lonjakannya besar
        if is_cut and diff <= CUT_HARD and i - shot_cuts[-1] < int(fps * 0.6):
            is_cut = False
        if is_cut:
            shot_cuts.append(i)
            tracks = []
        prev_small = small

        _, faces = det.detect(frame)
        dets = []
        if faces is not None:
            for f in faces:
                x, y, w, h = f[:4]
                if h >= H * 0.03:
                    cam_pts.append((i, float((x + w / 2) / W), float((y + h / 2) / H), float(h / H)))
                if h < H * MIN_FACE:
                    continue  # wajah terlalu kecil (latar belakang)
                rmx, rmy, lmx, lmy = f[10:14]
                dets.append((x + w / 2, y + h / 2, w, h, rmx, rmy, lmx, lmy))

        # Cocokkan deteksi ke track berdasarkan jarak pusat wajah
        used = set()
        row = []
        for d in sorted(dets, key=lambda d: -d[3]):
            cx, cy, w, h = d[:4]
            best, best_dist = None, 1e9
            for t in tracks:
                if t['id'] in used:
                    continue
                dist = np.hypot(t['cx'] - cx, t['cy'] - cy)
                if dist < max(w, t['fh'] * 0.8) * 0.9 and dist < best_dist:
                    best, best_dist = t, dist
            fresh = best is None
            if fresh:
                best = {'id': next_id, 'cx': cx, 'cy': cy, 'fh': h, 'last': i}
                next_id += 1
                tracks.append(best)
            # Seberapa jauh kepala bergeser sejak frame sebelumnya (bagian tinggi wajah)
            head_move = 1.0 if fresh or best['last'] != i - 1 else float(np.hypot(best['cx'] - cx, best['cy'] - cy)) / max(h, 1.0)
            best.update(cx=cx, cy=cy, fh=h, last=i)
            used.add(best['id'])

            # Gerakan mulut: selisih piksel area mulut terhadap frame sebelumnya, setelah wajah disejajarkan
            # (pergeseran wajah antar frame dicari dengan phase correlation). Guncangan kamera / gerak kepala
            # jadi tidak terhitung, sehingga poster / foto wajah yang ikut bergoyang bersama kamera tetap ±0.
            motion = 0.0
            # Frame pertama setelah pergantian kamera dibandingkan dengan shot lain: bukan gerakan mulut
            # Kepala yang bergerak cepat (membungkuk tertawa, bangkit, menoleh) atau wajah yang baru muncul: selisih area
            # mulut tidak bisa dibaca sebagai bicara (data uji: orang tertawa terbaca 17, lebih tinggi dari yang bicara).
            if prev_gray is not None and not is_cut and head_move <= HEAD_MOVE_MAX:
                motion = mouth_motion(gray, prev_gray, d, W, H)
            row.append((best['id'], float(cx / W), float(cy / H), float(h / H), round(float(motion), 3)))
            if i % LOOK_EVERY == 0:
                ld = look_desc(frame, cx, cy, w, h)
                if ld is not None:
                    acc = look_acc.setdefault(best['id'], [np.zeros_like(ld), 0])
                    acc[0] += ld
                    acc[1] += 1
        tracks = [t for t in tracks if i - t['last'] <= int(fps * 1.0)]
        frames.append(row)
        prev_gray = gray
        i += 1

    n = len(frames)
    if n == 0:
        json.dump({'segments': [], 'frames': 0, 'faces': 0}, open(args.out, 'w'))
        return

    speaking = speech_mask(args.words, n, fps)
    shot_cuts.append(n)

    # Wajah poster / foto / gambar di dinding: mulutnya tidak pernah bergerak. Orang sungguhan (termasuk yang hanya
    # mendengarkan) selalu punya gerakan mulut / wajah (kedip, senyum, bicara); posisinya saja tidak bisa dipakai karena
    # narasumber bisa duduk sangat diam. Dibuang dari pemilihan pembicara & daftar orang per shot.
    per = {}
    for row in frames:
        for tid, cx, cy, fh, m in row:
            per.setdefault(tid, []).append((cx, cy, m))
    static = set()
    for tid, pts in per.items():
        if len(pts) < POSTER_MIN_FRAMES:
            continue
        arr = np.array(pts, dtype=np.float32)
        p90 = float(np.percentile(arr[:, 2], 90))
        still = len(pts) >= POSTER_STILL_FRAMES and float(arr[:, 0].std() + arr[:, 1].std()) < POSTER_STILL_STD
        if p90 < POSTER_P90 or (still and p90 < POSTER_STILL_P90):
            static.add(tid)
    if static:
        frames = [[r for r in row if r[0] not in static] for row in frames]

    looks = {t: v / c for t, (v, c) in look_acc.items() if c}
    target = choose_speakers(frames, speaking, shot_cuts, fps, looks)

    # Susun segmen: segmen baru saat wajah target berganti atau pindah posisi jauh (cut kamera)
    segments = []
    seg_start = 0
    for k in range(1, n + 1):
        end = k == n
        if not end:
            a, b = target[k], target[seg_start]
            moved = a is not None and b is not None and (a[0] != b[0] or abs(a[1] - b[1]) > 0.08)
            changed = (a is None) != (b is None) or moved or k in shot_cuts
        if end or changed:
            chunk = [t for t in target[seg_start:k] if t is not None]
            if chunk:
                seg = {'start': seg_start / fps, 'end': k / fps,
                       'cx': float(np.median([t[1] for t in chunk])), 'cy': float(np.median([t[2] for t in chunk])),
                       'fh': float(np.median([t[3] for t in chunk])), 'track': int(chunk[0][0])}
            else:
                seg = {'start': seg_start / fps, 'end': k / fps, 'cx': 0.5, 'cy': 0.42, 'fh': 0.0, 'track': -1}
            segments.append(seg)
            seg_start = k

    # Gabungkan segmen sangat pendek ke segmen sebelumnya supaya kamera tidak berkedip
    # — tapi hanya di dalam shot yang sama: segmen pendek di awal shot baru tidak boleh memakai posisi shot sebelumnya
    # (dulu crop shot lebar terbawa ke close-up berikutnya → layar berisi sofa kosong).
    cut_t = {round(c / fps, 3) for c in shot_cuts}
    # Wajah yang bergerak cepat menghasilkan potongan 0,1–0,2 dtk berurutan: digabung jadi satu segmen gerak (posisi
    # rata-rata) dulu, bukan dibuang ke segmen sebelumnya (kamera dulu tertinggal & wajah keluar frame).
    grouped = []
    for s in segments:
        g = grouped[-1] if grouped else None
        short = s['end'] - s['start'] < 0.3 and round(s['start'], 3) not in cut_t and s['track'] >= 0
        if short and g is not None and g.get('_run') and g['track'] == s['track']:
            w0, w1 = g['end'] - g['start'], s['end'] - s['start']
            for k in ('cx', 'cy', 'fh'):
                g[k] = (g[k] * w0 + s[k] * w1) / (w0 + w1)
            g['end'] = s['end']
        else:
            grouped.append(dict(s, _run=short))
    for g in grouped:
        g.pop('_run', None)
    segments = grouped
    merged = []
    carry = None
    for s in segments:
        if carry is not None:          # segmen pendek di awal shot: digabung ke segmen berikutnya di shot yang sama
            if round(s['start'], 3) not in cut_t:
                s['start'] = carry['start']
            else:
                merged.append(carry)
            carry = None
        dur = s['end'] - s['start']
        if dur < 0.5 and round(s['start'], 3) in cut_t:
            carry = s
            continue
        # di dalam shot: batas lebih pendek, supaya kamera tetap mengikuti wajah yang bergerak cepat
        if dur < 0.3 and round(s['start'], 3) not in cut_t:
            if merged:
                merged[-1]['end'] = s['end']
                continue
        merged.append(s)
    if carry is not None:
        merged.append(carry)
    if len(merged) > 1 and merged[0]['end'] - merged[0]['start'] < 0.5:
        merged[1]['start'] = merged[0]['start']
        merged.pop(0)

    # Daftar orang per shot kamera (untuk split screen): wajah yang muncul di >=40% frame shot itu,
    # posisinya median, diurutkan dari kiri ke kanan
    shots = []
    for a, b in zip(shot_cuts[:-1], shot_cuts[1:]):
        if b <= a:
            continue
        seen = {}
        for k in range(a, b):
            for tid, cx, cy, fh, _ in frames[k]:
                seen.setdefault(tid, []).append((cx, cy, fh))
        people = []
        for tid, pts in seen.items():
            if len(pts) >= 0.4 * (b - a):  # poster / wajah diam sudah dibuang di atas
                people.append({'cx': float(np.median([p[0] for p in pts])), 'cy': float(np.median([p[1] for p in pts])),
                               'fh': float(np.median([p[2] for p in pts]))})
        if people:
            big = max(q['fh'] for q in people)
            people = [q for q in people if q['fh'] >= BG_FACE_RATIO * big]
        people.sort(key=lambda q: q['cx'])
        shots.append({'start': a / fps, 'end': b / fps, 'people': people})

    faces_frames = sum(1 for r in frames if r)
    result = {'segments': merged, 'shots': shots, 'frames': n, 'faces': faces_frames, 'cuts': len(shot_cuts) - 2,
              'cam': find_webcam(cam_pts, n)}
    if args.debug:
        result['debug_frames'] = frames
        result['debug_cuts'] = shot_cuts
        result['debug_cutdiff'] = cut_diffs
    json.dump(result, open(args.out, 'w'))


if __name__ == '__main__':
    main()
