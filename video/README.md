# LabaMetric — Video Reels (Remotion)

Video promosi **LabaMetric** berformat **Instagram Reels (1080×1920, 30 fps, 57 detik)**.
Isinya bukan rekaman layar, melainkan rekreasi UI dashboard/transaksi/laporan yang
dibuat ulang sebagai komponen React, sehingga tajam di resolusi berapa pun.

## Menjalankan

```bash
cd video
npm install
npm start          # buka Remotion Studio di browser
```

## Render MP4

```bash
npm run build      # -> video/out/labametric-reels.mp4
```

Render pertama kali membutuhkan koneksi internet karena Remotion mengunduh
Chrome Headless Shell. Hasil render ada di folder `out/`:

- `out/labametric-reels.mp4` — video final (57 detik, sudah bersuara laki-laki).
- `out/cover.png` — thumbnail dari adegan dashboard.

## Audio & QR

- `scripts/generate_voice.py` — membuat voice-over laki-laki (`id-ID-ArdiNeural`)
  ke `public/audio/*.mp3` **dan** timing subtitle ke `src/subtitles.ts`.
  Butuh `pip install edge-tts mutagen` dan internet.
- Subtitle diambil dari `SentenceBoundary` Edge TTS, jadi berganti mengikuti
  suara bukan perkiraan. Komponennya ada di `src/components/Subtitles.tsx`.
- `scripts/generate_qr.py URL` — membuat `public/qr-app.png` yang menuju URL
  repo GitHub aplikasi. Butuh `pip install "qrcode[pil]"`.

QR ditampilkan di adegan outro. Tujuan QR ada di `APP_REPO_URL` pada `src/theme.ts`;
setelah URL repo diketahui, perbarui konstanta itu, jalankan generator QR, lalu
`npm run build` lagi.

## Struktur

- `src/theme.ts` — ukuran video, font, dan token warna (adaptasi dari `assets/css/style.css`).
- `src/lib.tsx` — helper animasi (`rise`, `prog`, `growX`), `CountUp`, `BrandMark`, `Caption`.
- `src/components/AppChrome.tsx` — mockup jendela browser + header aplikasi.
- `src/scenes/` — enam adegan: Intro, Problem, Dashboard, Transaksi, Laporan, Outro.
- `src/Video.tsx` — susunan adegan dan durasi.
- `src/Root.tsx` — registrasi komposisi `LabametricReels`.

## Menyesuaikan

- **URL di mockup browser & CTA:** `SITE_URL` di `src/theme.ts`.
- **Warna:** token di `src/theme.ts`.
- **Angka/nama transaksi:** masing-masing file di `src/scenes/`.
- **Durasi:** objek `SCENES` di `src/Video.tsx` (total harus pas dengan `DURATION`).

> Catatan: proyek ini berdiri sendiri di folder `video/` dan tidak mengubah
> aplikasi PHP yang ada.
