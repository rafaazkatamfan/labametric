# LabaMetric — Design Rules

Dokumen ini adalah kontrak visual repo ini. Setiap perubahan UI wajib mengikuti aturan di sini.
Sumber kebenaran token: `assets/css/style.css` bagian `:root`.

Prinsipnya satu: **hasilnya harus terasa dibuat oleh orang yang paham produk keuangan, bukan oleh generator template.**

---

## 1. Ciri yang dilarang (AI slop)

Kalau salah satu ini muncul, anggap gagal:

- Gradient ungu→biru, gradient text, glassmorphism, glow neon.
- Hero center + 3 kartu sejajar + "Trusted by", tanpa alasan struktural.
- Emoji sebagai ikon (🚀 ✨ 💡 📊) di UI, apalagi di tombol/nav.
- Copy berbusa: "Seamlessly", "Empower", "Elevate", "Unlock", "Supercharge", "Revolusioner".
- Hex warna ditulis langsung di markup / `<style>` halaman. Semua warna lewat token.
- `box-shadow` di semua kartu. Kartu memakai hairline border, bukan bayangan.
- Animasi di semua properti (`transition: all`), durasi ≥200ms untuk hover.
- Radius campur aduk (10px, 12px, 16px, 9999px) tanpa sistem.
- Teks hitam murni `#000`, abu netral `#808080`, atau palet default Tailwind apa adanya.
- Semua heading 700/800 sehingga tidak ada hierarki.
- Angka keuangan tanpa `tabular-nums`, rata kiri, atau desimal tidak konsisten.

---

## 2. Token warna

Semua warna berasal dari `:root`. Jangan menambah hex baru di tempat lain.

| Token | Nilai | Dipakai untuk |
|---|---|---|
| `--bg-app` | `#F6F4F1` | Latar aplikasi (warm paper, bukan abu dingin) |
| `--bg-surface` | `#FFFFFF` | Kartu, modal, sidebar, header |
| `--bg-surface-subtle` | `#FAF8F5` | Header tabel, footer modal, area sekunder |
| `--bg-hover` | `#F1EEE9` | Hover baris tabel, item nav, tombol ghost |
| `--primary` | `#1E3A5F` | Satu-satunya accent: tombol utama, nav aktif, fokus |
| `--primary-hover` | `#163049` | Hover tombol utama |
| `--primary-light` | `#EDF1F6` | Latar nav aktif, badge netral |
| `--primary-border` | `#C8D3E1` | Border elemen accent |
| `--text-dark` | `#1E1B18` | Judul, angka utama |
| `--text-body` | `#3E3830` | Teks paragraf |
| `--text-secondary` | `#625B51` | Label, metadata |
| `--text-muted` | `#7D766C` | Hint, caption (tetap ≥4.5:1 di putih) |
| `--success` | `#0E7A57` | Pemasukan, status aktif |
| `--danger` | `#C33B3B` | Pengeluaran, error, aksi hapus |
| `--warning` | `#9A5A05` | Pending, peringatan |
| `--border-subtle` | `#E6E1DA` | Garis pemisah utama |
| `--border-strong` | `#D3CCC2` | Border hover, garis total |

Aturan:

1. **Satu accent.** `--primary` untuk aksi/hierarki, bukan dekorasi.
2. Warna status hanya untuk status. Jangan pakai hijau/merah untuk mempercantik.
3. Maksimal **satu** elemen berwarna penuh per layar (biasanya satu tombol primer).
4. Netral harus warm. Jangan masukkan gray/blue Tailwind mentah.
5. Kontras teks minimal 4.5:1. `--text-muted` adalah batas bawah yang boleh dipakai.

---

## 3. Tipografi

- Font: **Plus Jakarta Sans** (UI), **JetBrains Mono** (ID teknis & nominal di tabel).
- Bobot yang boleh: **400, 500, 600, 700**. Tidak ada 800.
- Skala yang dipakai:

| Peran | Ukuran | Bobot |
|---|---|---|
| Judul halaman (`h1`) | 22px | 700, `-0.02em` |
| Judul kartu | 14.5px | 600 |
| Body / kontrol | 13–13.5px | 400–500 |
| Label form | 12.5px | 600 |
| Caption / sublabel | 11.5px | 400–500 |
| Micro-label uppercase | 10.5–11px | 600, `0.06em` |

- `html { font-size: 14px }` — aplikasi operasional, sengaja padat. Jangan naikkan.
- Uppercase hanya untuk **label kategori** (judul section sidebar, header tabel), tidak untuk data (nama cabang, nama orang, nama perusahaan).
- `text-wrap: balance` hanya untuk heading.

---

## 4. Spacing, radius, elevasi, motion

- Spacing: kelipatan **4px**. Yang dipakai: 4, 8, 12, 16, 20, 24, 28.
- Radius: `--radius-sm: 4px`, `--radius-md: 6px`, `--radius-lg: 8px`. Pill (`999px`) **hanya** untuk status/badge dan avatar.
- Elevasi: kartu = border 1px. `--shadow-sm` hanya untuk elemen menempel; `--shadow-modal` hanya modal/dropdown.
- Motion: `--transition-fast` (120ms) / `--transition-base` (160ms), `cubic-bezier(0.2, 0, 0, 1)`.
  Hanya untuk `background-color`, `border-color`, `color`, `opacity`, `transform` yang bermakna.
  Jangan `transition: all`. Selalu hormati `prefers-reduced-motion`.

---

## 5. Komponen

**Tombol** — `.btn` + varian `btn-primary` (satu per layar), `btn-secondary`, `btn-ghost` (aksi baris), `btn-danger`, `btn-success`.
Ukuran `.btn-sm` untuk toolbar/tabel. Ikon 16px, `stroke-width` 1.6 (diatur CSS).

**Form** — `.form-group` > `.form-label` + `.form-control` / `.form-input` / `.form-select`.
Fokus: border `--primary` + `--focus-ring`. Disabled: opacity 0.45. Placeholder = `--text-muted`.

**Tabel** — `.data-table` di dalam `.card` (`card-body.no-padding`).
Header uppercase 11px, `--bg-surface-subtle`. Baris terakhir tanpa border bawah.
Baris total: `tr.total-row`. Hover hanya pada `tbody`.

**Kartu** — `.card` (border, tanpa shadow) dengan `.card-header` + `.card-body`.
Kartu metrik: `.metric-card` (`metric-label`, `metric-value`, `metric-sublabel`).

**Badge** — `badge-income`, `badge-expense`, `badge-blue`, `badge-active`, `badge-inactive`.
Tinggi tetap, teks 11px/600, radius 4px.

**Modal** — pakai `.modal-overlay` + `.modal-dialog` (main.js) atau `.modal-backdrop` + `.modal-card` (halaman pengguna).
Judul 16px/600, footer memakai `--bg-surface-subtle`.

**State** — setiap list/tabel wajib punya empty state (`.empty-state`) dengan kalimat yang menjelaskan langkah berikutnya, bukan "No data".

---

## 6. Data keuangan

1. Semua nominal lewat `formatRupiah()` (PHP) atau `formatRupiah()` (JS). Format `id-ID`, tanpa desimal.
2. Nominal rata kanan (`.text-right`), memakai `tabular-nums`.
3. Tanda negatif konsisten: pakai `-` di depan, bukan kurung.
4. Kenaikan/penurunan: gunakan warna status + tanda, jangan hanya warna (aksesibilitas).
5. Angka besar tetap lengkap (`Rp 1.250.000`), jangan disingkat `1,2jt` kecuali di ruang sangat sempit dan diberi label.
6. Tanggal: `d M Y` atau `formatTanggalIndo()`. Zona waktu `Asia/Jakarta` (sudah di `koneksi.php`).

---

## 7. Copywriting

- Bahasa Indonesia, sentence case untuk kalimat, Title Case hanya untuk menu.
- Label = kata benda ("Total Pemasukan"). Tombol = kata kerja ("Catat Transaksi", "Simpan Perubahan").
- Tanpa kata sifat kosong. Sebut angka/fakta bila memungkinkan.
- Pesan error menjelaskan penyebab + langkah berikutnya.
- Konfirmasi destruktif menyebut objeknya ("Hapus cabang Bandung?"), bukan "Apakah Anda yakin?".

---

## 8. Checklist sebelum selesai

- [ ] Tidak ada hex/`rgba()` baru di luar `:root`.
- [ ] Semua state ada: default, hover, focus-visible, disabled, empty, error.
- [ ] Cek di 1440px, 1024px, 768px, 375px.
- [ ] Nominal rata kanan + `tabular-nums`.
- [ ] Tidak ada emoji, gradient, atau shadow dekoratif.
- [ ] Kontras teks ≥4.5:1.
- [ ] `php -l` bersih untuk file yang diubah.

---

## 9. Drift yang diketahui (utang teknis)

Area berikut belum sepenuhnya memakai sistem ini dan perlu dirapikan bertahap:

- `login.php`, `register.php` — layout dua panel (kiri hitam berisi ilustrasi yang direkreasi dengan CSS, kanan putih berisi form) mengikuti referensi visual yang diberikan, lewat `assets/css/auth.css`. Memakai token `--auth-*` di `:root` `style.css`. Sengaja menyimpang dari aturan "satu accent" (biru cerah + aksen pink/biru di panel kiri) sesuai permintaan eksplisit.
- `accept_invitation.php` — masih punya blok `:root` inline sendiri (warnanya sudah diselaraskan, strukturnya belum).
- `pengguna.php`, `transaksi.php`, `hpp.php`, `laporan.php`, `pengaturan.php`, `pilih_perusahaan.php`, `minta_jabatan.php` — masih ada `style="..."` inline untuk spacing/warna satu-off. Target: pindahkan ke kelas utilitas/token.
- Landing page statis — disajikan di root lewat `index.php` (direstore dari `archive/index.html`); gambar di `assets/menara.png`. Masih memakai palet biru lama, terpisah dari design system aplikasi. Salinan aslinya tetap ada di `archive/index.html`.
