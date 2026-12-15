#!/usr/bin/env python3
"""Kompres gambar untuk alat Compress BisaClip (dipanggil tools/media_job.php).

Pemakaian: compress_image.py <input> <output> <level light|medium|strong> <maxSide (0 = asli)>
Format hasil mengikuti ekstensi output (jpg / webp / png). Orientasi EXIF foto HP diterapkan, transparansi dipertahankan
untuk webp / png (untuk jpg diberi latar putih). Baris terakhir stdout: JSON {"w", "h"} atau {"error"}.
"""
import json
import os
import sys

import cv2
import numpy as np

QUALITY = {'jpg': {'light': 85, 'medium': 75, 'strong': 60}, 'webp': {'light': 82, 'medium': 70, 'strong': 52}}


def main():
    src, dst, level, max_side = sys.argv[1], sys.argv[2], sys.argv[3], int(sys.argv[4] or 0)
    img = cv2.imread(src, cv2.IMREAD_UNCHANGED)
    if img is None:
        raise RuntimeError('Gambar tidak bisa dibaca')
    if img.ndim == 2 or img.shape[2] == 3:
        img = cv2.imread(src, cv2.IMREAD_COLOR)  # tanpa transparansi: baca ulang supaya orientasi EXIF ikut diterapkan
    if img.dtype != np.uint8:
        img = cv2.convertScaleAbs(img, alpha=255.0 / (65535 if img.dtype == np.uint16 else max(1.0, float(img.max()))))
    h, w = img.shape[:2]
    if max_side and max(w, h) > max_side:
        k = max_side / max(w, h)
        w, h = max(1, round(w * k)), max(1, round(h * k))
        img = cv2.resize(img, (w, h), interpolation=cv2.INTER_AREA)
    ext = os.path.splitext(dst)[1].lower().lstrip('.')
    ext = 'jpg' if ext == 'jpeg' else ext
    if ext == 'jpg' and img.ndim == 3 and img.shape[2] == 4:
        a = img[:, :, 3:4].astype(np.float32) / 255
        img = (img[:, :, :3].astype(np.float32) * a + 255 * (1 - a)).astype(np.uint8)
    if ext == 'jpg':
        params = [cv2.IMWRITE_JPEG_QUALITY, QUALITY['jpg'].get(level, 75), cv2.IMWRITE_JPEG_OPTIMIZE, 1, cv2.IMWRITE_JPEG_PROGRESSIVE, 1]
    elif ext == 'webp':
        params = [cv2.IMWRITE_WEBP_QUALITY, QUALITY['webp'].get(level, 70)]
    else:
        params = [cv2.IMWRITE_PNG_COMPRESSION, 9]
    tmp = dst + '.part.' + ext
    if not cv2.imwrite(tmp, img, params):
        raise RuntimeError('Gagal menyimpan hasil')
    os.replace(tmp, dst)
    print(json.dumps({'w': w, 'h': h}))


if __name__ == '__main__':
    try:
        main()
    except Exception as e:
        print(json.dumps({'error': str(e) or 'Gagal mengompres'}))
        sys.exit(1)
