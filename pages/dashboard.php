<?php
// dashboard.php — Beranda keuangan mode UMKM (satu toko)
require_once __DIR__ . '/../auth_check.php';

$id_prs   = $user_perusahaan_id;
$store_id = (int)$primary_store_id;
$store_name = $primary_store_name;

// ─── Filter periode ──────────────────────────────────────────────────────────
$selected_bulan = isset($_GET['bulan']) && $_GET['bulan'] !== '' ? (int)$_GET['bulan'] : (int)date('m');
$selected_tahun = isset($_GET['tahun']) && $_GET['tahun'] !== '' ? (int)$_GET['tahun'] : (int)date('Y');

if ($selected_bulan < 1 || $selected_bulan > 12) $selected_bulan = (int)date('m');
if ($selected_tahun < 2000 || $selected_tahun > 2100) $selected_tahun = (int)date('Y');

$prev_bulan = $selected_bulan - 1;
$prev_tahun = $selected_tahun;
if ($prev_bulan < 1) {
    $prev_bulan = 12;
    $prev_tahun--;
}

$periode_label = getNamaBulan($selected_bulan) . ' ' . $selected_tahun;
$periode_prev_label = getNamaBulan($prev_bulan) . ' ' . $prev_tahun;
$akhir_bulan = date('Y-m-t', strtotime(sprintf('%04d-%02d-01', $selected_tahun, $selected_bulan)));

// Bulan berjalan & bulan lalu (untuk tombol periode di daftar transaksi)
$today_bulan = (int)date('n');
$today_tahun = (int)date('Y');
$last_bulan = $today_bulan - 1;
$last_tahun = $today_tahun;
if ($last_bulan < 1) {
    $last_bulan = 12;
    $last_tahun--;
}
$is_current_period = ($selected_bulan === $today_bulan && $selected_tahun === $today_tahun);
$is_last_period    = ($selected_bulan === $last_bulan && $selected_tahun === $last_tahun);

// ─── Ringkasan utama ─────────────────────────────────────────────────────────
$sql_sum = "
    SELECT
        COALESCE(SUM(CASE WHEN t.jenis = 'Pemasukan' THEN t.nominal ELSE 0 END), 0) AS total_pemasukan,
        COALESCE(SUM(CASE WHEN t.jenis = 'Pengeluaran' THEN t.nominal ELSE 0 END), 0) AS total_pengeluaran,
        COUNT(t.id_transaksi) AS total_transaksi
    FROM transaksi t
    INNER JOIN cabang c ON t.id_cabang = c.id_cabang
    WHERE c.id_perusahaan = ? AND t.id_cabang = ?
      AND MONTH(t.tanggal) = ? AND YEAR(t.tanggal) = ?
";
$stmt = mysqli_prepare($koneksi, $sql_sum);
mysqli_stmt_bind_param($stmt, "iiii", $id_prs, $store_id, $selected_bulan, $selected_tahun);
mysqli_stmt_execute($stmt);
$summary = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt)) ?: [];
mysqli_stmt_close($stmt);

$total_pemasukan   = (float)($summary['total_pemasukan'] ?? 0);
$total_pengeluaran = (float)($summary['total_pengeluaran'] ?? 0);
$laba_bersih       = $total_pemasukan - $total_pengeluaran;
$total_transaksi   = (int)($summary['total_transaksi'] ?? 0);
$margin_persen     = $total_pemasukan > 0 ? ($laba_bersih / $total_pemasukan) * 100 : 0;

// Bulan sebelumnya untuk pembanding
$stmt = mysqli_prepare($koneksi, "
    SELECT
        COALESCE(SUM(CASE WHEN t.jenis = 'Pemasukan' THEN t.nominal ELSE 0 END), 0) AS total_pemasukan,
        COALESCE(SUM(CASE WHEN t.jenis = 'Pengeluaran' THEN t.nominal ELSE 0 END), 0) AS total_pengeluaran
    FROM transaksi t
    INNER JOIN cabang c ON t.id_cabang = c.id_cabang
    WHERE c.id_perusahaan = ? AND t.id_cabang = ?
      AND MONTH(t.tanggal) = ? AND YEAR(t.tanggal) = ?
");
mysqli_stmt_bind_param($stmt, "iiii", $id_prs, $store_id, $prev_bulan, $prev_tahun);
mysqli_stmt_execute($stmt);
$summary_prev = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt)) ?: [];
mysqli_stmt_close($stmt);

$prev_pemasukan   = (float)($summary_prev['total_pemasukan'] ?? 0);
$prev_pengeluaran = (float)($summary_prev['total_pengeluaran'] ?? 0);

function hitungDelta(float $sekarang, float $sebelumnya): ?float
{
    if ($sebelumnya <= 0) return null;
    return (($sekarang - $sebelumnya) / $sebelumnya) * 100;
}

$delta_pemasukan   = hitungDelta($total_pemasukan, $prev_pemasukan);
$delta_pengeluaran = hitungDelta($total_pengeluaran, $prev_pengeluaran);

// Saldo kas sampai akhir periode terpilih
$stmt = mysqli_prepare($koneksi, "
    SELECT COALESCE(SUM(CASE WHEN t.jenis = 'Pemasukan' THEN t.nominal ELSE -t.nominal END), 0) AS saldo
    FROM transaksi t
    INNER JOIN cabang c ON t.id_cabang = c.id_cabang
    WHERE c.id_perusahaan = ? AND t.id_cabang = ? AND t.tanggal <= ?
");
mysqli_stmt_bind_param($stmt, "iis", $id_prs, $store_id, $akhir_bulan);
mysqli_stmt_execute($stmt);
$saldo_row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt)) ?: [];
mysqli_stmt_close($stmt);
$saldo_kas = (float)($saldo_row['saldo'] ?? 0);

// Rata-rata transaksi per hari yang sudah lewat
$hari_berjalan = ((int)date('Y') === $selected_tahun && (int)date('n') === $selected_bulan)
    ? max(1, (int)date('j'))
    : (int)date('t', strtotime($akhir_bulan));
$rata_per_hari = $hari_berjalan > 0 ? $total_transaksi / $hari_berjalan : 0;

// ─── Rincian pengeluaran per kategori ───────────────────────────────────────
$stmt = mysqli_prepare($koneksi, "
    SELECT t.kategori, SUM(t.nominal) AS total
    FROM transaksi t
    INNER JOIN cabang c ON t.id_cabang = c.id_cabang
    WHERE c.id_perusahaan = ? AND t.id_cabang = ?
      AND t.jenis = 'Pengeluaran'
      AND MONTH(t.tanggal) = ? AND YEAR(t.tanggal) = ?
    GROUP BY t.kategori
    ORDER BY total DESC
    LIMIT 6
");
mysqli_stmt_bind_param($stmt, "iiii", $id_prs, $store_id, $selected_bulan, $selected_tahun);
mysqli_stmt_execute($stmt);
$res_kat = mysqli_stmt_get_result($stmt);
$kategori_pengeluaran = [];
while ($k = mysqli_fetch_assoc($res_kat)) {
    $kategori_pengeluaran[] = [
        'nama'  => $k['kategori'] ?: 'Lain-lain',
        'total' => (float)$k['total'],
    ];
}
mysqli_stmt_close($stmt);

// ─── Segmen busur gauge (setengah lingkaran) kartu rincian kategori ─────────
$gauge_segments = [];
if (!empty($kategori_pengeluaran) && $total_pengeluaran > 0) {
    $g_cx = 100; $g_cy = 96; $g_r = 80; $g_sw = 15;
    $cap_deg = ($g_sw / 2) / $g_r * (180 / M_PI); // ruang untuk ujung membulat
    $ins_deg = $cap_deg + 2;                      // + jarak antar segmen
    $min_deg = 2 * $ins_deg + 3;                  // sudut minimum tiap segmen

    // Sudut proporsional terhadap nominal tiap kategori (total 180°)
    $sudut = [];
    foreach ($kategori_pengeluaran as $kat) {
        $sudut[] = $kat['total'] / $total_pengeluaran * 180;
    }

    // Segmen terlalu kecil dikunci ke sudut minimum, sisanya diskalakan ulang
    $fixed = 0.0;
    $fleks = [];
    foreach ($sudut as $i => $d) {
        if ($d < $min_deg) {
            $sudut[$i] = $min_deg;
            $fixed += $min_deg;
        } else {
            $fleks[$i] = $d;
        }
    }
    $total_fleks = array_sum($fleks);
    if ($total_fleks > 0) {
        $skala = max(0.0, 180 - $fixed) / $total_fleks;
        foreach ($fleks as $i => $d) {
            $sudut[$i] = $d * $skala;
        }
    }

    $warna_gauge = [
        'var(--dash-green)',
        'var(--dash-grad-3)',
        'var(--dash-bar-pale)',
        'var(--dash-bar-deep)',
        'var(--dash-grad-2)',
        'var(--dash-grad-1)',
    ];

    // Busur digambar dari ujung kiri (180°) ke ujung kanan (0°) melewati puncak
    $kursor = 180.0;
    foreach ($sudut as $i => $deg) {
        $mulai = $kursor;
        $akhir = $kursor - $deg;
        $kursor = $akhir;

        $d1 = $mulai - $ins_deg;
        $d2 = $akhir + $ins_deg;
        if ($d1 - $d2 < 1) continue;

        $x1 = $g_cx + $g_r * cos(deg2rad($d1));
        $y1 = $g_cy - $g_r * sin(deg2rad($d1));
        $x2 = $g_cx + $g_r * cos(deg2rad($d2));
        $y2 = $g_cy - $g_r * sin(deg2rad($d2));

        $gauge_segments[] = [
            'path'  => sprintf('M %.2f %.2f A %.2f %.2f 0 0 1 %.2f %.2f', $x1, $y1, $g_r, $g_r, $x2, $y2),
            'warna' => $warna_gauge[$i % count($warna_gauge)],
            'nama'  => $kategori_pengeluaran[$i]['nama'],
            'total' => $kategori_pengeluaran[$i]['total'],
            'porsi' => $total_pengeluaran > 0 ? (int)round($kategori_pengeluaran[$i]['total'] / $total_pengeluaran * 100) : 0,
        ];
    }
}

// ─── Transaksi terbaru ──────────────────────────────────────────────────────
$stmt = mysqli_prepare($koneksi, "
    SELECT t.id_transaksi, t.tanggal, t.jenis, t.kategori, t.nominal, t.keterangan,
           u.nama_lengkap AS dicatat_oleh
    FROM transaksi t
    INNER JOIN cabang c ON t.id_cabang = c.id_cabang
    LEFT JOIN users u ON t.created_by = u.id_users
    WHERE c.id_perusahaan = ? AND t.id_cabang = ?
      AND MONTH(t.tanggal) = ? AND YEAR(t.tanggal) = ?
    ORDER BY t.tanggal DESC, t.id_transaksi DESC
    LIMIT 4
");
mysqli_stmt_bind_param($stmt, "iiii", $id_prs, $store_id, $selected_bulan, $selected_tahun);
mysqli_stmt_execute($stmt);
$res_recent = mysqli_stmt_get_result($stmt);
$recent_rows = [];
while ($r = mysqli_fetch_assoc($res_recent)) {
    $recent_rows[] = $r;
}
mysqli_stmt_close($stmt);

$kategori_map = getKategoriArusKas();

/**
 * Rupiah ringkas untuk angka utama, contoh: Rp 10,5 jt / Rp 450 rb.
 * Nilai lengkap tetap dipakai di baris metrik.
 */
function formatRupiahSingkat(float $angka, int $desimal = 1): string
{
    $negatif = $angka < 0;
    $nilai   = abs($angka);

    if ($nilai >= 1000000000) {
        $teks = number_format($nilai / 1000000000, $desimal, ',', '.') . ' M';
    } elseif ($nilai >= 1000000) {
        $teks = number_format($nilai / 1000000, $desimal, ',', '.') . ' jt';
    } elseif ($nilai >= 1000) {
        $teks = number_format($nilai / 1000, 0, ',', '.') . ' rb';
    } else {
        $teks = number_format($nilai, 0, ',', '.');
    }

    return ($negatif ? '-Rp ' : 'Rp ') . $teks;
}

function renderDelta(?float $delta, bool $invert = false): string
{
    if ($delta === null) {
        return '<span class="dash-delta is-flat" title="Belum ada data bulan lalu">&mdash;</span>';
    }

    $naik = $delta > 0.05;
    $turun = $delta < -0.05;

    // Untuk pengeluaran, turun itu kabar baik (hijau), naik itu kabar buruk (merah).
    if ($naik) {
        $kelas = $invert ? 'is-down' : 'is-up';
    } elseif ($turun) {
        $kelas = $invert ? 'is-up' : 'is-down';
    } else {
        $kelas = 'is-flat';
    }

    $ikon = $naik
        ? '<svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 15l6-6 6 6"></path></svg>'
        : ($turun
            ? '<svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 9l6 6 6-6"></path></svg>'
            : '');

    return '<span class="dash-delta ' . $kelas . '">' . $ikon
        . number_format(abs($delta), 1, ',', '.') . '%'
        . '<span class="dash-delta-suffix">vs bulan lalu</span></span>';
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Dashboard — LabaMetric</title>
  <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body class="dash-theme">
<div class="app-container">
  <?php include __DIR__ . '/../includes/sidebar.php'; ?>

  <div class="main-wrapper">
    <header class="dash-topbar">
      <div class="dash-topbar-left">
        <button type="button" class="dash-menu-btn" id="mobileMenuToggle" aria-label="Buka menu">
          <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="M4 7h16M4 12h16M4 17h16"></path>
          </svg>
        </button>

        <h1 class="dash-page-title">Dashboard</h1>
      </div>

      <div class="dash-topbar-right">
        <?php if (can('business.settings_manage')): ?>
          <a href="pengaturan.php" class="dash-round-btn" title="Pengaturan" aria-label="Pengaturan">
            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
              <path stroke-linecap="round" stroke-linejoin="round" d="M12 15.5a3.5 3.5 0 100-7 3.5 3.5 0 000 7z"></path>
              <path stroke-linecap="round" stroke-linejoin="round" d="M19.4 15a1.7 1.7 0 00.34 1.88l.06.06-2.83 2.83-.06-.06a1.7 1.7 0 00-1.88-.34 1.7 1.7 0 00-1.03 1.56V21h-4v-.09A1.7 1.7 0 008.94 19.4a1.7 1.7 0 00-1.88.34l-.06.06-2.83-2.83.06-.06A1.7 1.7 0 004.57 15a1.7 1.7 0 00-1.56-1.03H3v-4h.09A1.7 1.7 0 004.6 8.94a1.7 1.7 0 00-.34-1.88L4.2 7l2.83-2.83.06.06A1.7 1.7 0 008.97 4.6 1.7 1.7 0 0010 3.04V3h4v.09a1.7 1.7 0 001.03 1.56 1.7 1.7 0 001.88-.34l.06-.06L19.8 7l-.06.06a1.7 1.7 0 00-.34 1.88A1.7 1.7 0 0020.96 10H21v4h-.09A1.7 1.7 0 0019.4 15z"></path>
            </svg>
          </a>
        <?php endif; ?>

        <?php if (can('transaction.view')): ?>
          <a href="buku_catatan.php" class="dash-round-btn" title="Catatan" aria-label="Catatan">
            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
              <path stroke-linecap="round" stroke-linejoin="round" d="M5 4.5A1.5 1.5 0 016.5 3H19v18H6.5A1.5 1.5 0 015 19.5v-15z"></path>
              <path stroke-linecap="round" stroke-linejoin="round" d="M9 7h6M9 11h6M9 15h4"></path>
              <path stroke-linecap="round" stroke-linejoin="round" d="M5 17h14"></path>
            </svg>
          </a>
        <?php endif; ?>

        <?php if (can('transaction.create') && $store_id > 0): ?>
          <button type="button" class="dash-cta" onclick="openQuickCatat('Pemasukan')">
            <span>Catat transaksi</span>
          </button>
        <?php endif; ?>

        <a href="profil.php" class="dash-account" aria-label="Buka profil">
          <span class="dash-account-avatar"><?= htmlspecialchars(strtoupper(substr($current_user['nama_lengkap'] ?? 'US', 0, 2))) ?></span>
          <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="M6 9l6 6 6-6"></path>
          </svg>
        </a>
      </div>
    </header>

    <main class="page-container">
      <?php include __DIR__ . '/../includes/flash.php'; ?>

      <?php if ($store_id <= 0): ?>
        <div class="alert alert-danger">
          <svg width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v4M12 17h.01M10.3 3.9L2.6 17a2 2 0 001.7 3h15.4a2 2 0 001.7-3L13.7 3.9a2 2 0 00-3.4 0z"></path>
          </svg>
          <div>Toko utama belum tersedia untuk akun ini. Hubungi pemilik usaha atau atur toko terlebih dahulu.</div>
        </div>
      <?php endif; ?>

      <?php $bar_width = max(0, min(100, $margin_persen)); ?>

      <div class="dash-period-view is-entering" id="dashPeriodView">
      <!-- Angka utama + progres margin -->
      <section class="dash-hero" aria-label="Saldo kas">
        <div class="dash-hero-main">
          <div class="dash-hero-value <?= $saldo_kas < 0 ? 'is-negative' : '' ?>" title="<?= formatRupiah($saldo_kas) ?>"><?= formatRupiahSingkat($saldo_kas) ?></div>
          <p class="dash-hero-label">saldo kas per <?= formatTanggalIndo($akhir_bulan) ?></p>
        </div>

        <div class="dash-goal">
          <div class="dash-goal-head">
            <span class="dash-goal-pct <?= $margin_persen < 0 ? 'is-negative' : '' ?>"><?= number_format($margin_persen, 1, ',', '.') ?>%</span>
            <span class="dash-goal-note">margin laba dari pemasukan</span>
          </div>

          <div class="dash-bar">
            <?php if ($bar_width > 0): ?>
            <div class="dash-bar-fill <?= $margin_persen < 0 ? 'is-negative' : '' ?>" style="width: <?= number_format($bar_width, 2, '.', '') ?>%;">
              <?php if ($bar_width >= 22): ?>
                <span class="dash-bar-value"><?= formatRupiahSingkat($laba_bersih) ?></span>
              <?php endif; ?>
              <?php if ($bar_width >= 4): ?>
                <span class="dash-bar-marker" aria-hidden="true"></span>
              <?php endif; ?>
            </div>
            <?php endif; ?>
          </div>
        </div>
      </section>

      <!-- Tiga metrik sebaris -->
      <section class="dash-metrics" aria-label="Ringkasan <?= htmlspecialchars($periode_label) ?>">
        <div class="dash-metric">
          <div class="dash-metric-label">Pemasukan</div>
          <div class="dash-metric-row">
            <span class="dash-metric-icon is-in" aria-hidden="true">
              <svg fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14M5 12l7 7 7-7"></path>
              </svg>
            </span>
            <span class="dash-metric-value"><?= formatRupiah($total_pemasukan) ?></span>
            <?= renderDelta($delta_pemasukan) ?>
          </div>
        </div>

        <div class="dash-metric">
          <div class="dash-metric-label">Pengeluaran</div>
          <div class="dash-metric-row">
            <span class="dash-metric-icon is-out" aria-hidden="true">
              <svg fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 19V5M5 12l7-7 7 7"></path>
              </svg>
            </span>
            <span class="dash-metric-value"><?= formatRupiah($total_pengeluaran) ?></span>
            <?= renderDelta($delta_pengeluaran, true) ?>
          </div>
        </div>

        <div class="dash-metric">
          <div class="dash-metric-label">Laba bersih</div>
          <div class="dash-metric-row">
            <span class="dash-metric-icon is-net" aria-hidden="true">
              <svg fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M4 16l5-5 3.5 3.5L20 7"></path>
                <path stroke-linecap="round" stroke-linejoin="round" d="M15 7h5v5"></path>
              </svg>
            </span>
            <span class="dash-metric-value <?= $laba_bersih < 0 ? 'is-negative' : '' ?>"><?= ($laba_bersih < 0 ? '- ' : '') . formatRupiah(abs($laba_bersih)) ?></span>
            <span class="dash-delta <?= $margin_persen > 0 ? 'is-up' : ($margin_persen < 0 ? 'is-down' : 'is-flat') ?>">Margin <?= number_format($margin_persen, 1, ',', '.') ?>%</span>
          </div>
        </div>
      </section>

      <!-- Daftar transaksi + grafik -->
      <section class="dash-split">
        <div class="dash-col">
          <div class="dash-sec-head">
            <div class="dash-sec-heading">
              <h2 class="dash-sec-title">Transaksi terbaru</h2>
              <span class="dash-sec-sep" aria-hidden="true"></span>
              <span class="dash-sec-meta"><?= number_format($total_transaksi, 0, ',', '.') ?> transaksi &middot; <?= htmlspecialchars($periode_label) ?></span>
            </div>

            <div class="dash-seg" role="group" aria-label="Pilih periode">
              <a href="dashboard.php" class="<?= $is_current_period ? 'is-active' : '' ?>">Bulan ini</a>
              <a href="dashboard.php?bulan=<?= $last_bulan ?>&amp;tahun=<?= $last_tahun ?>" class="<?= $is_last_period ? 'is-active' : '' ?>">Bulan lalu</a>
            </div>
          </div>

          <?php if (!empty($recent_rows)): ?>
            <div class="dash-list">
              <?php foreach ($recent_rows as $trx): ?>
                <div class="dash-row">
                  <span class="dash-row-avatar <?= $trx['jenis'] === 'Pemasukan' ? 'is-in' : 'is-out' ?>" aria-hidden="true">
                    <?php if ($trx['jenis'] === 'Pemasukan'): ?>
                      <svg fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14M5 12l7 7 7-7"></path>
                      </svg>
                    <?php else: ?>
                      <svg fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 19V5M5 12l7-7 7 7"></path>
                      </svg>
                    <?php endif; ?>
                  </span>

                  <div class="dash-row-main">
                    <div class="dash-row-title"><?= htmlspecialchars($trx['keterangan']) ?></div>
                    <div class="dash-row-sub">
                      <?php if (!empty($trx['dicatat_oleh'])): ?>
                        dicatat oleh <?= htmlspecialchars($trx['dicatat_oleh']) ?>
                      <?php else: ?>
                        <?= $trx['jenis'] === 'Pemasukan' ? 'Uang masuk' : 'Uang keluar' ?>
                      <?php endif; ?>
                    </div>
                  </div>

                  <span class="dash-chip">
                    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                      <path stroke-linecap="round" stroke-linejoin="round" d="M5 19v-5M10 19V9M15 19v-7M20 19v-3"></path>
                    </svg>
                    <span><?= htmlspecialchars($trx['kategori'] ?: 'Lain-lain') ?></span>
                  </span>

                  <span class="dash-row-date">
                    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                      <path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path>
                    </svg>
                    <?= formatTanggalIndo($trx['tanggal']) ?>
                  </span>

                  <span class="dash-row-amount"><?= ($trx['jenis'] === 'Pemasukan' ? '+' : '&minus;') . ' ' . formatRupiah($trx['nominal']) ?></span>

                  <a href="transaksi.php" class="dash-row-more" title="Lihat di Transaksi" aria-label="Lihat di Transaksi">
                    <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                      <circle cx="12" cy="5" r="1.6"></circle>
                      <circle cx="12" cy="12" r="1.6"></circle>
                      <circle cx="12" cy="19" r="1.6"></circle>
                    </svg>
                  </a>
                </div>
              <?php endforeach; ?>
            </div>
          <?php else: ?>
            <div class="empty-state">
              <h4>Belum ada transaksi pada <?= htmlspecialchars($periode_label) ?></h4>
              <p>Mulai dari catatan pertama. Uang masuk dan keluar yang kamu catat akan muncul di sini.</p>
              <?php if (can('transaction.create') && $store_id > 0): ?>
                <button type="button" class="btn btn-secondary btn-sm" onclick="openQuickCatat('Pemasukan')">Catat transaksi pertama</button>
              <?php endif; ?>
            </div>
          <?php endif; ?>
        </div>

        <div class="dash-col dash-col-side">
          <div class="dash-breakdown-card">
            <div class="dash-breakdown-head">
              <h2 class="dash-breakdown-title">Rincian Kategori</h2>
              <div class="dash-breakdown-count">Total Kategori<b><?= count($kategori_pengeluaran) ?></b></div>
            </div>

            <?php if (!empty($gauge_segments)): ?>
            <div class="dash-gauge" role="img" aria-label="Rincian pengeluaran per kategori <?= htmlspecialchars($periode_label) ?>">
              <svg viewBox="0 0 200 108" fill="none">
                <?php foreach ($gauge_segments as $seg): ?>
                <path d="<?= $seg['path'] ?>" style="stroke: <?= $seg['warna'] ?>;" stroke-width="15" stroke-linecap="round">
                  <title><?= htmlspecialchars($seg['nama']) ?> &mdash; <?= formatRupiah($seg['total']) ?> (<?= $seg['porsi'] ?>%)</title>
                </path>
                <?php endforeach; ?>
              </svg>
              <div class="dash-gauge-center">
                <span class="dash-gauge-label">Total Pengeluaran</span>
                <span class="dash-gauge-value" title="<?= formatRupiah($total_pengeluaran) ?>"><?= formatRupiah($total_pengeluaran) ?></span>
              </div>
            </div>

            <div class="dash-breakdown-legend">
              <?php foreach ($kategori_pengeluaran as $idx => $kat): ?>
              <span><i class="dot-<?= $idx + 1 ?>"></i><?= htmlspecialchars($kat['nama']) ?></span>
              <?php endforeach; ?>
            </div>
            <?php else: ?>
            <div class="dash-breakdown-empty">
              <p>Belum ada pengeluaran pada <?= htmlspecialchars($periode_label) ?>. Rincian kategori muncul setelah ada catatan uang keluar.</p>
            </div>
            <?php endif; ?>
          </div>
        </div>
      </section>
      </div>
    </main>
  </div>
</div>

<!-- MODAL: CATAT CEPAT -->
<?php if (can('transaction.create') && $store_id > 0): ?>
<div class="modal-overlay" id="modalCatat">
  <div class="modal-dialog">
    <div class="modal-header">
      <h3>Catat transaksi</h3>
      <button type="button" class="modal-close-btn" onclick="closeModal('modalCatat')" aria-label="Tutup">&times;</button>
    </div>

    <form method="POST" action="transaksi.php" id="formQuickCatat">
      <?= csrfField() ?>
      <input type="hidden" name="post_action" value="create">
      <input type="hidden" name="redirect_to" value="dashboard.php">
      <input type="hidden" name="id_cabang" value="<?= $store_id ?>">
      <input type="hidden" name="jenis" id="quickJenis" value="Pemasukan">
      <input type="hidden" name="kategori" id="quickKategori" value="Penjualan Produk">

      <div class="modal-body">
        <div class="form-group">
          <label class="form-label">Jenis catatan</label>
          <div class="segmented" role="group" aria-label="Jenis catatan">
            <button type="button" data-mode="Pemasukan" onclick="setQuickMode('Pemasukan')" class="active">Uang Masuk</button>
            <button type="button" data-mode="Pengeluaran" onclick="setQuickMode('Pengeluaran')">Uang Keluar</button>
          </div>
          <div class="field-hint" id="quickModeHint">Penjualan, jasa, atau pendapatan lain.</div>
        </div>

        <div class="form-group">
          <label class="form-label">Kategori</label>
          <div class="category-picker" id="quickKategoriPicker" role="group" aria-label="Pilih kategori"></div>
          <div id="quickKategoriCustomWrap" class="input-hidden" style="margin-top: 8px;">
            <input type="text" id="quickKategoriCustom" class="form-control" placeholder="Tulis kategori sendiri, contoh: Ongkos pasang kanopi" maxlength="100">
            <div class="field-hint">Nama kategori ini akan tersimpan apa adanya di riwayat transaksi.</div>
          </div>
        </div>

        <div class="form-group">
          <label class="form-label" for="quickTanggal">Tanggal <span class="required">*</span></label>
          <input type="date" name="tanggal" id="quickTanggal" class="form-control" value="<?= date('Y-m-d') ?>" required>
        </div>

        <div class="form-group">
          <label class="form-label" for="quickNominal">Nominal <span class="required">*</span></label>
          <div class="input-addon-group">
            <span class="input-addon">Rp</span>
            <input type="text" name="nominal" id="quickNominal" class="form-control input-rupiah font-mono" placeholder="0" inputmode="numeric" required>
          </div>
        </div>

        <div class="form-group" style="margin-bottom: 0;">
          <label class="form-label" for="quickKeterangan">Catatan <span class="required">*</span></label>
          <textarea name="keterangan" id="quickKeterangan" class="form-control" rows="2" placeholder="Contoh: Jual 12 kopi susu / Belanja 5 kg gula" required></textarea>
        </div>
      </div>

      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" onclick="closeModal('modalCatat')">Batal</button>
        <button type="submit" class="btn btn-primary" id="quickSubmitBtn">Simpan Uang Masuk</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<script src="../assets/js/main.js"></script>
<script>
const KATEGORI_MAP = <?= json_encode($kategori_map, JSON_UNESCAPED_UNICODE) ?>;
let quickMode = 'Pemasukan';
let quickKategori = 'Penjualan Produk';

const MODE_META = {
  Pemasukan: {
    jenis: 'Pemasukan',
    defaultKategori: 'Penjualan Produk',
    hint: 'Uang masuk dari penjualan produk, jasa, atau pendapatan toko.',
    submit: 'Simpan Uang Masuk'
  },
  Pengeluaran: {
    jenis: 'Pengeluaran',
    defaultKategori: 'Bahan Baku & Stok',
    hint: 'Uang keluar untuk belanja stok/bahan, gaji, listrik, dan biaya operasional toko.',
    submit: 'Simpan Uang Keluar'
  }
};

function renderKategoriPicker() {
  const wrap = document.getElementById('quickKategoriPicker');
  if (!wrap) return;
  wrap.innerHTML = '';

  (KATEGORI_MAP[quickMode] || []).forEach(function (nama) {
    const btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'category-chip' + (nama === quickKategori ? ' active' : '');
    btn.textContent = nama;
    btn.addEventListener('click', function () {
      pilihKategori(nama);
    });
    wrap.appendChild(btn);
  });
}

function pilihKategori(nama) {
  quickKategori = nama;
  document.getElementById('quickKategori').value = nama;

  const customWrap = document.getElementById('quickKategoriCustomWrap');
  const customInput = document.getElementById('quickKategoriCustom');
  if (nama === 'Lainnya') {
    customWrap.classList.remove('input-hidden');
    customInput.focus();
  } else {
    customWrap.classList.add('input-hidden');
    customInput.value = '';
  }

  document.querySelectorAll('#quickKategoriPicker .category-chip').forEach(function (chip) {
    chip.classList.toggle('active', chip.textContent === nama);
  });
}

function setQuickMode(mode) {
  if (!MODE_META[mode]) return;
  quickMode = mode;

  document.querySelectorAll('.segmented button').forEach(function (btn) {
    btn.classList.toggle('active', btn.dataset.mode === mode);
  });

  document.getElementById('quickJenis').value = MODE_META[mode].jenis;
  document.getElementById('quickModeHint').textContent = MODE_META[mode].hint;
  document.getElementById('quickSubmitBtn').textContent = MODE_META[mode].submit;

  const customWrap = document.getElementById('quickKategoriCustomWrap');
  const customInput = document.getElementById('quickKategoriCustom');
  customWrap.classList.add('input-hidden');
  customInput.value = '';

  quickKategori = MODE_META[mode].defaultKategori;
  document.getElementById('quickKategori').value = quickKategori;
  renderKategoriPicker();
}

function openQuickCatat(mode) {
  setQuickMode(mode || 'Pemasukan');
  document.getElementById('quickTanggal').value = '<?= date('Y-m-d') ?>';
  document.getElementById('quickNominal').value = '';
  document.getElementById('quickKeterangan').value = '';
  openModal('modalCatat');
}

const formQuick = document.getElementById('formQuickCatat');
if (formQuick) {
  formQuick.addEventListener('submit', function (e) {
    const customInput = document.getElementById('quickKategoriCustom');
    const isCustom = quickKategori === 'Lainnya';
    if (isCustom) {
      const nilai = customInput.value.trim();
      if (!nilai) {
        e.preventDefault();
        customInput.focus();
        return;
      }
      document.getElementById('quickKategori').value = nilai;
    }
  });
}

document.addEventListener('DOMContentLoaded', function () {
  renderKategoriPicker();

  // Transisi halus saat ganti periode dashboard
  const periodView = document.getElementById('dashPeriodView');
  document.querySelectorAll('.dash-seg a').forEach(function (link) {
    link.addEventListener('click', function (e) {
      if (e.defaultPrevented) return;
      if (e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
      if (link.classList.contains('is-active')) return;
      if (!periodView) return;
      if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;

      const href = link.getAttribute('href');
      if (!href) return;

      e.preventDefault();
      periodView.classList.remove('is-entering');
      periodView.classList.add('is-leaving');
      setTimeout(function () { window.location.href = href; }, 160);
    });
  });
});

window.addEventListener('pageshow', function () {
  const periodView = document.getElementById('dashPeriodView');
  if (!periodView) return;
  periodView.classList.remove('is-leaving');
});
</script>
</body>
</html>
