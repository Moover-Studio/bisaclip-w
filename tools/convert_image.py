#!/usr/bin/env python3
"""Ubah format gambar untuk alat Convert BisaClip (dipanggil tools/media_job.php).

Pemakaian: convert_image.py <input> <output> <quality 1-100> <bg white|black>
Format hasil mengikuti ekstensi output: jpg, png, webp, avif, gif, bmp, tiff. Orientasi EXIF diterapkan.
Transparansi dipertahankan untuk png / webp / avif / tiff; untuk format tanpa transparansi (jpg, bmp, gif)
diberi latar bg. Baris terakhir stdout: JSON {"w", "h"} atau {"error"}.
"""
import json
import os
import sys

import cv2
import numpy as np

ALPHA_OK = {'png', 'webp', 'avif', 'tiff'}


def main():
    src, dst, quality, bg = sys.argv[1], sys.argv[2], int(sys.argv[3]), sys.argv[4]
    img = cv2.imread(src, cv2.IMREAD_UNCHANGED)
    if img is None:
        raise RuntimeError('Gambar tidak bisa dibaca')
    if img.ndim == 2 or img.shape[2] == 3:
        img = cv2.imread(src, cv2.IMREAD_COLOR)  # tanpa transparansi: baca ulang supaya orientasi EXIF ikut diterapkan
    if img.dtype != np.uint8:
        img = cv2.convertScaleAbs(img, alpha=255.0 / (65535 if img.dtype == np.uint16 else max(1.0, float(img.max()))))
    ext = os.path.splitext(dst)[1].lower().lstrip('.')
    if img.ndim == 3 and img.shape[2] == 4 and ext not in ALPHA_OK:
        a = img[:, :, 3:4].astype(np.float32) / 255
        c = 255 if bg != 'black' else 0
        img = (img[:, :, :3].astype(np.float32) * a + c * (1 - a)).astype(np.uint8)
    q = max(1, min(100, quality))
    params = {
        'jpg': [cv2.IMWRITE_JPEG_QUALITY, q, cv2.IMWRITE_JPEG_OPTIMIZE, 1],
        'webp': [cv2.IMWRITE_WEBP_QUALITY, q],
        'avif': [cv2.IMWRITE_AVIF_QUALITY, q],
        'png': [cv2.IMWRITE_PNG_COMPRESSION, 6],
    }.get(ext, [])
    tmp = dst + '.part.' + ext
    if not cv2.imwrite(tmp, img, params):
        raise RuntimeError('Gagal menyimpan ke ' + ext.upper())
    os.replace(tmp, dst)
    h, w = img.shape[:2]
    print(json.dumps({'w': w, 'h': h}))


if __name__ == '__main__':
    try:
        main()
    except Exception as e:
        print(json.dumps({'error': str(e) or 'Gagal mengubah format'}))
        sys.exit(1)
