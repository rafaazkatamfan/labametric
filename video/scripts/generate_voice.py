"""Generate voice-over laki-laki (id-ID-ArdiNeural) untuk tiap adegan.

Jalankan: python scripts/generate_voice.py
Membutuhkan koneksi internet (Edge TTS).
"""

import asyncio
import os

import edge_tts
from mutagen.mp3 import MP3

VOICE = "id-ID-ArdiNeural"
RATE = "+5%"
OUT_DIR = os.path.join(os.path.dirname(__file__), "..", "public", "audio")

LINES = {
    "intro": "LabaMetric. Kelola usaha, tahu ke mana uang pergi.",
    "problem": (
        "Catatan keuangan masih berantakan? Uang masuk dan keluar tercampur. "
        "Laba baru dihitung di akhir bulan."
    ),
    "dashboard": (
        "Di LabaMetric semua angka langsung terlihat. Pemasukan, pengeluaran, "
        "dan laba bersih dalam satu layar. Arus kas dan kategori pengeluaran ikut terpantau."
    ),
    "transactions": (
        "Catat transaksi sekali, langsung masuk ke laporan. Pemasukan dan pengeluaran "
        "terpisah rapi, lengkap dengan tanggal dan keterangan."
    ),
    "report": (
        "Laporan keuangan siap dibaca kapan saja. Lihat perbandingan pemasukan dan "
        "pengeluaran enam bulan terakhir, dan total laba bersihnya."
    ),
    "outro": (
        "Mulai lebih paham kondisi usaha kamu. Catat transaksi, lihat hasilnya, "
        "dan kelola usaha dengan lebih tenang. Kunjungi LabaMetric."
    ),
}


async def main() -> None:
    os.makedirs(OUT_DIR, exist_ok=True)
    for name, text in LINES.items():
        path = os.path.join(OUT_DIR, f"{name}.mp3")
        await edge_tts.Communicate(text, VOICE, rate=RATE).save(path)
        dur = MP3(path).info.length
        print(f"{name:14s} {dur:5.2f}s  {path}")


if __name__ == "__main__":
    asyncio.run(main())
