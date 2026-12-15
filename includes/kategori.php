<?php
/**
 * includes/kategori.php — Daftar kategori arus kas untuk mode UMKM satu toko.
 *
 * 2 Kategori Utama: Uang Masuk (Pemasukan) & Uang Keluar (Pengeluaran).
 * Nilai yang tersimpan tetap fleksibel (VARCHAR), bisa tambah kustom lewat opsi "Lainnya".
 */

function getKategoriArusKas(): array
{
    return [
        'Pemasukan' => [
            'Penjualan Produk',
            'Penjualan Jasa',
            'Pendapatan Lain',
            'Suntikan Modal',
            'Lainnya',
        ],
        'Pengeluaran' => [
            'Bahan Baku & Stok',
            'Kemasan & Wadah',
            'Gaji & Upah',
            'Listrik & Air',
            'Internet & Komunikasi',
            'Sewa Tempat',
            'Transport & Pengiriman',
            'Peralatan & Perbaikan',
            'Marketing & Promosi',
            'Biaya Operasional Lain',
            'Lainnya',
        ],
    ];
}

/**
 * Kategori bawaan saat form dibuka untuk tiap mode.
 */
function getKategoriDefault(string $mode = 'Pemasukan'): string
{
    $map = [
        'Pemasukan'   => 'Penjualan Produk',
        'Pengeluaran' => 'Bahan Baku & Stok',
    ];
    return $map[$mode] ?? 'Penjualan Produk';
}

/**
 * Jenis transaksi yang disimpan di database untuk tiap mode form.
 */
function jenisDariMode(string $mode): string
{
    return $mode === 'Pemasukan' ? 'Pemasukan' : 'Pengeluaran';
}

/**
 * Label ramah pengguna untuk mode pencatatan.
 */
function labelModeCatat(string $mode): string
{
    return match ($mode) {
        'Pemasukan'   => 'Uang Masuk',
        'Pengeluaran' => 'Uang Keluar',
        default       => $mode,
    };
}
