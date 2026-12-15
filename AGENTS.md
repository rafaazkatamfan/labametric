# AGENTS.md — LabaMetric

Panduan kerja untuk agen AI yang mengubah repo ini. Baca juga `DESIGN.md` sebelum menyentuh UI.

## Stack

- PHP 8.3 prosedural (tanpa framework), MySQL/MariaDB via `mysqli`.
- Tanpa build step. CSS/JS polos di `assets/css/style.css` dan `assets/js/main.js`.
- PHPMailer lewat Composer (`vendor/`), konfigurasi di `.env`.
- Berjalan di Laragon: `http://localhost/labametric`.

## Peta file

- Halaman: `pages/*.php` (`dashboard.php`, `transaksi.php`, `laporan.php`, `hpp.php`, `cabang.php`, `pengguna.php`, `pengaturan.php`, `profil.php`, dst). Halaman mengakses inti lewat `__DIR__ . '/../...'`.
- Root: `index.php` (router), `koneksi.php`, `auth_check.php`, `.htaccess` (redirect URL lama level root ke `pages/`, `RewriteBase /labametric/`), `AGENTS.md`, `DESIGN.md`, `.env*`, `composer.*`. Folder: `includes/`, `assets/`, `pages/`, `archive/`, `vendor/`.

- Partial: `includes/header.php` (top bar), `includes/sidebar.php` (navigasi RBAC), `includes/flash.php` (alert), `includes/mailer.php` (email).
- CSS: `assets/css/style.css` (token + komponen aplikasi), `assets/css/auth.css` (login/register).
- Inti: `koneksi.php` (koneksi + helper `formatRupiah`, `formatTanggalIndo`, `cleanInput`, `csrfField`), `auth_check.php` (guard + scope), `includes/roles.php` (RBAC: `can()`, `normalizeRole()`, `getAccessibleBranches()`), `includes/env.php` (loader `.env`).
- Setup/migrasi manual & skrip sekali-pakai dipindah ke `archive/`: `init_db.php`, `migrate_*.php`, skrip `_tmp_*`/`check_db_temp.php`, file test (`test_*.php`, `smtp_test_server.py`, `test_inbox.json`), serta mock/aset lama (`index.html`, `contoh.png`, `menara.png`, `residence.jpg`). Jalankan dari folder `archive/` bila benar-benar dibutuhkan.
- Halaman aplikasi tetap di root: `accept_invitation.php` termasuk di antaranya.

## Aturan menulis kode

1. Ikuti gaya yang ada: PHP prosedural, `snake_case`, query **prepared statement** (`mysqli_prepare` + `bind_param`). Jangan menyisipkan input user ke SQL.
2. Semua output user lewat `htmlspecialchars()`. Form wajib `csrfField()`.
3. Otorisasi lewat `can('permission')`; batasi data lewat `getAccessibleBranches()` / scope perusahaan. Jangan pernah query lintas `id_perusahaan`.
4. Helper yang sudah ada dipakai ulang — jangan bikin duplikat `formatRupiah`/`formatTanggalIndo`.
5. Tidak ada framework, tidak ada autoloader selain Composer. Semua include pakai `require_once __DIR__ . '...'`.
6. Pesan UI dan komentar kode: Bahasa Indonesia.

## Aturan UI

- Wajib ikut `DESIGN.md`. Ringkasnya: satu accent (`--primary`), neutral warm, radius 4/6/8, kartu = border bukan shadow, motion 120–160ms.
- Jangan menulis hex/`rgba()` baru di halaman. Tambah token di `:root` bila perlu.
- Jangan pakai emoji sebagai ikon. Ikon = SVG inline 18–20px, `stroke-width` diatur CSS.
- Setiap tabel/list butuh empty state; setiap aksi destruktif butuh konfirmasi yang menyebut objeknya.

## Keamanan & data

- **Jangan** membaca, mencetak, atau mengubah isi `.env` (berisi kredensial DB/SMTP). Kalau butuh variabel baru, tambahkan ke `.env.example` dan pakai `env('KEY', default)`.
- **Jangan** menjalankan `migrate_*.php`, `init_db.php`, atau query `DROP`/`TRUNCATE`/`DELETE` massal tanpa perintah eksplisit dari user.
- **Jangan** mengirim email sungguhan lewat `includes/mailer.php` saat debugging; SMTP default kosong dan status akan "Not Configured".
- Repo ini **belum memakai git**. Sebelum perubahan massal (many-file rewrite), buat backup dulu ke folder temp, dan laporkan lokasinya ke user.

## Verifikasi

- Setelah mengubah PHP: `php -l <file>` untuk semua file yang disentuh.
- Setelah mengubah UI: cek halaman di 1440/1024/768/375px, dan pastikan tidak ada PHP warning/fatal.
- Jalankan `test_all_scenarios.php` bila perubahan menyentuh RBAC, transaksi, atau laporan.
