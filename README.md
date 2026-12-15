# LabaMetric

Aplikasi pencatatan keuangan usaha (UMKM) berbasis PHP 8.3 prosedural dan MySQL/MariaDB.
Mencatat pemasukan, pengeluaran, laba bersih, riwayat transaksi, dan laporan keuangan.

## Isi repo

- `index.php` — landing page publik.
- `pages/` — halaman aplikasi (dashboard, transaksi, laporan, hpp, cabang, pengguna, dll).
- `includes/` — partial UI, RBAC, mailer, loader `.env`.
- `koneksi.php`, `auth_check.php` — koneksi database dan guard/scope akses.
- `assets/` — CSS dan JavaScript polos.
- `video/` — project Remotion untuk video promosi format Reels + MP4 hasil render di `video/out/`.

## Menjalankan

Butuh Laragon (PHP 8.3 + MySQL/MariaDB).

1. Letakkan folder ini di `C:\laragon\www\labametric`.
2. Salin `.env.example` menjadi `.env`, lalu isi kredensial database dan SMTP Anda.
   **File `.env` tidak disertakan di repo ini.**
3. Jalankan skema database (lihat `composer.json` / dokumentasi internal).
4. Buka `http://localhost/labametric`.

## Video promosi

```bash
cd video
npm install
npm start          # preview di Remotion Studio
npm run build      # render ulang video/out/labametric-reels.mp4
```

Video: 1080×1920, 30 fps, 57 detik, voice-over laki-laki Bahasa Indonesia,
dan QR code di adegan akhir yang menuju repo ini.

Generator audio & QR ada di `video/scripts/`.

## Catatan keamanan

Kredensial disimpan di `.env` dan tidak pernah di-commit. Jangan menyalin
atau mempublikasikan file tersebut.
