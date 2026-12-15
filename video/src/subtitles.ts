// AUTO-GENERATED oleh scripts/generate_voice.py — jangan edit manual.
export type SubtitleSegment = {start: number; end: number; text: string};
export type SceneKey = 'intro' | 'problem' | 'dashboard' | 'transactions' | 'report' | 'outro';

// Frame awal audio relatif terhadap awal adegan.
export const AUDIO_START: Record<SceneKey, number> = {
  "intro": 0,
  "problem": 4,
  "dashboard": 4,
  "transactions": 4,
  "report": 4,
  "outro": 4
};

// Timing tiap kalimat (frame relatif terhadap awal adegan).
export const SUBTITLES: Record<SceneKey, SubtitleSegment[]> = {
  "intro": [
    {
      "start": 3,
      "end": 56,
      "text": "LabaMetric."
    },
    {
      "start": 54,
      "end": 148,
      "text": "Kelola usaha, tahu ke mana uang pergi."
    }
  ],
  "problem": [
    {
      "start": 7,
      "end": 84,
      "text": "Catatan keuangan masih berantakan?"
    },
    {
      "start": 83,
      "end": 158,
      "text": "Uang masuk dan keluar tercampur."
    },
    {
      "start": 158,
      "end": 232,
      "text": "Laba baru dihitung di akhir bulan."
    }
  ],
  "dashboard": [
    {
      "start": 7,
      "end": 97,
      "text": "Di LabaMetric semua angka langsung terlihat."
    },
    {
      "start": 95,
      "end": 229,
      "text": "Pemasukan, pengeluaran, dan laba bersih dalam satu layar."
    },
    {
      "start": 229,
      "end": 329,
      "text": "Arus kas dan kategori pengeluaran ikut terpantau."
    }
  ],
  "transactions": [
    {
      "start": 7,
      "end": 114,
      "text": "Catat transaksi sekali, langsung masuk ke laporan."
    },
    {
      "start": 112,
      "end": 252,
      "text": "Pemasukan dan pengeluaran terpisah rapi, lengkap dengan tanggal dan keterangan."
    }
  ],
  "report": [
    {
      "start": 7,
      "end": 99,
      "text": "Laporan keuangan siap dibaca kapan saja."
    },
    {
      "start": 97,
      "end": 252,
      "text": "Lihat perbandingan pemasukan dan pengeluaran enam bulan terakhir, dan total laba bersihnya."
    }
  ],
  "outro": [
    {
      "start": 7,
      "end": 90,
      "text": "Mulai lebih paham kondisi usaha kamu."
    },
    {
      "start": 88,
      "end": 235,
      "text": "Catat transaksi, lihat hasilnya, dan kelola usaha dengan lebih tenang."
    },
    {
      "start": 235,
      "end": 297,
      "text": "Kunjungi LabaMetric."
    }
  ]
};
