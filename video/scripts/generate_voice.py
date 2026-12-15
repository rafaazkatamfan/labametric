"""Generate voice-over laki-laki (id-ID-ArdiNeural) + subtitle timing.

Jalankan: python scripts/generate_voice.py

Output:
- public/audio/<scene>.mp3
- src/subtitles.ts (timing kalimat dalam frame, sudah termasuk audio offset)

Membutuhkan koneksi internet (Edge TTS).
"""

import asyncio
import json
import os

import edge_tts
from mutagen.mp3 import MP3

VOICE = "id-ID-ArdiNeural"
RATE = "+5%"
FPS = 30
ROOT = os.path.dirname(__file__)
AUDIO_DIR = os.path.join(ROOT, "..", "public", "audio")
TS_PATH = os.path.join(ROOT, "..", "src", "subtitles.ts")

# Frame awal audio relatif terhadap awal adegan (harus sama dengan Video.tsx).
AUDIO_START = {
    "intro": 0,
    "problem": 4,
    "dashboard": 4,
    "transactions": 4,
    "report": 4,
    "outro": 4,
}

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


async def generate(scene: str, text: str) -> list[dict]:
    path = os.path.join(AUDIO_DIR, f"{scene}.mp3")
    sentences: list[dict] = []
    comm = edge_tts.Communicate(text, VOICE, rate=RATE)

    with open(path, "wb") as f:
        async for chunk in comm.stream():
            if chunk["type"] == "audio":
                f.write(chunk["data"])
            elif chunk["type"] == "SentenceBoundary":
                start_s = chunk["offset"] / 10_000_000
                end_s = (chunk["offset"] + chunk["duration"]) / 10_000_000
                sentences.append(
                    {
                        "start": AUDIO_START[scene] + round(start_s * FPS),
                        "end": AUDIO_START[scene] + round(end_s * FPS),
                        "text": chunk["text"].strip(),
                    }
                )

    dur = MP3(path).info.length
    print(f"{scene:14s} {dur:5.2f}s  {len(sentences)} subtitle")
    return sentences


async def main() -> None:
    os.makedirs(AUDIO_DIR, exist_ok=True)
    all_subs = {}
    for scene, text in LINES.items():
        all_subs[scene] = await generate(scene, text)

    header = (
        "// AUTO-GENERATED oleh scripts/generate_voice.py — jangan edit manual.\n"
        "export type SubtitleSegment = {start: number; end: number; text: string};\n"
        "export type SceneKey = 'intro' | 'problem' | 'dashboard' | 'transactions' | 'report' | 'outro';\n\n"
        "// Frame awal audio relatif terhadap awal adegan.\n"
        "export const AUDIO_START: Record<SceneKey, number> = "
        + json.dumps(AUDIO_START, indent=2)
        + ";\n\n"
        "// Timing tiap kalimat (frame relatif terhadap awal adegan).\n"
        "export const SUBTITLES: Record<SceneKey, SubtitleSegment[]> = "
        + json.dumps(all_subs, ensure_ascii=False, indent=2)
        + ";\n"
    )
    with open(TS_PATH, "w", encoding="utf-8") as f:
        f.write(header)
    print(f"Subtitle ditulis: {TS_PATH}")


if __name__ == "__main__":
    asyncio.run(main())
