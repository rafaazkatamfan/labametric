<?php
// koneksi.php - Database connection and utility helper functions for LabaMetric

require_once __DIR__ . '/includes/env.php';

$host = env('DB_HOST', 'localhost');
$user = env('DB_USER', 'root');
$pass = env('DB_PASS', '');
$db   = env('DB_NAME', 'labametric');

$koneksi = mysqli_connect($host, $user, $pass, $db);

if (!$koneksi) {
    die("Koneksi database gagal: " . mysqli_connect_error());
}

// Set timezone to Asia/Jakarta
date_default_timezone_set('Asia/Jakarta');

/**
 * Format number to Indonesian Rupiah currency string
 * Example: 82450000 -> Rp 82.450.000
 */
function formatRupiah($angka, $withPrefix = true) {
    $formatted = number_format((float)$angka, 0, ',', '.');
    return $withPrefix ? 'Rp ' . $formatted : $formatted;
}

/**
 * Format MySQL Date to Indonesian Date format
 * Example: 2026-10-05 -> 05 Okt 2026
 */
function formatTanggalIndo($tanggal, $showDay = false) {
    if (!$tanggal || $tanggal == '0000-00-00') return '-';
    
    $bulanIndo = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
        5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
        9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'
    ];
    
    $bulanSingkat = [
        1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr',
        5 => 'Mei', 6 => 'Jun', 7 => 'Jul', 8 => 'Ags',
        9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des'
    ];

    $time = strtotime($tanggal);
    $tgl = date('d', $time);
    $bln = (int)date('m', $time);
    $thn = date('Y', $time);

    return $tgl . ' ' . $bulanSingkat[$bln] . ' ' . $thn;
}

/**
 * Get Indonesian month name from number
 */
function getNamaBulan($bulan) {
    $bulanIndo = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
        5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
        9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'
    ];
    return $bulanIndo[(int)$bulan] ?? '';
}

/**
 * Helper to safely sanitize input
 */
function cleanInput($data) {
    global $koneksi;
    $data = trim($data);
    $data = stripslashes($data);
    return htmlspecialchars($data, ENT_QUOTES, 'UTF-8');
}

/**
 * Flash message helper for alerts & notifications
 */
function setFlash($type, $message) {
    if (session_status() === PHP_SESSION_NONE) session_start();
    $_SESSION['flash'] = [
        'type' => $type, // 'success', 'error', 'info', 'warning'
        'message' => $message
    ];
}

function getFlash() {
    if (session_status() === PHP_SESSION_NONE) session_start();
    if (isset($_SESSION['flash'])) {
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $flash;
    }
    return null;
}
?>