"""Buat QR code PNG menuju URL repo GitHub aplikasi.

Cara pakai:
    python scripts/generate_qr.py https://github.com/USERNAME/REPO

QR disimpan ke public/qr-app.png dan dipakai di adegan outro.
"""

import os
import sys

import qrcode

URL = sys.argv[1] if len(sys.argv) > 1 else "https://github.com/"
OUT = os.path.join(os.path.dirname(__file__), "..", "public", "qr-app.png")

qr = qrcode.QRCode(
    version=None,
    error_correction=qrcode.constants.ERROR_CORRECT_H,
    box_size=10,
    border=2,
)
qr.add_data(URL)
qr.make(fit=True)
img = qr.make_image(fill_color="#101010", back_color="white")
os.makedirs(os.path.dirname(OUT), exist_ok=True)
img.save(OUT)
print(f"QR dibuat: {OUT} -> {URL}")
