<?php
// detail_cabang.php - Specific Branch Financial & Performance Detail
require_once __DIR__ . '/../auth_check.php';

// Mode satu toko: detail cabang tidak lagi dipakai.
header('Location: dashboard.php');
exit;

$id_cabang = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($id_cabang <= 0 || !hasCabangAccess($id_cabang)) {
    setFlash('error', 'Akses ditolak: Cabang tidak ditemukan atau berada di luar kewenangan/scope Anda.');
    header('Location: ' . ($current_user['role'] === ROLE_OWNER ? 'cabang.php' : 'dashboard.php'));
    exit;
}

// Fetch branch details dengan isolasi tenant per perusahaan
$stmt_c = mysqli_prepare($koneksi, "SELECT * FROM cabang WHERE id_cabang = ? AND id_perusahaan = ?");
mysqli_stmt_bind_param($stmt_c, "ii", $id_cabang, $user_perusahaan_id);
mysqli_stmt_execute($stmt_c);
$res_c = mysqli_stmt_get_result($stmt_c);
$cabang = mysqli_fetch_assoc($res_c);
mysqli_stmt_close($stmt_c);

if (!$cabang) {
    setFlash('error', 'Cabang tidak ditemukan.');
    header('Location: cabang.php');
    exit;
}

// Branch Financial Summary (All time & this month)
$cur_month = (int)date('m');
$cur_year  = (int)date('Y');

// Month summary
$q_m_sum = "
    SELECT 
        SUM(CASE WHEN jenis = 'Pemasukan' THEN nominal ELSE 0 END) AS m_pemasukan,
        SUM(CASE WHEN jenis = 'Pengeluaran' THEN nominal ELSE 0 END) AS m_pengeluaran,
        COUNT(id_transaksi) AS m_trx
    FROM transaksi 
    WHERE id_cabang = $id_cabang AND MONTH(tanggal) = $cur_month AND YEAR(tanggal) = $cur_year
";
$r_m_sum = mysqli_query($koneksi, $q_m_sum);
$m_data = mysqli_fetch_assoc($r_m_sum);

$b_m_pemasukan   = (float)($m_data['m_pemasukan'] ?? 0);
$b_m_pengeluaran = (float)($m_data['m_pengeluaran'] ?? 0);
$b_m_laba        = $b_m_pemasukan - $b_m_pengeluaran;

// Fetch branch transactions (Recent 15)
$q_b_trx = "SELECT * FROM transaksi WHERE id_cabang = $id_cabang ORDER BY tanggal DESC, id_transaksi DESC LIMIT 15";
$r_b_trx = mysqli_query($koneksi, $q_b_trx);
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Detail Cabang <?= htmlspecialchars($cabang['nama_cabang']) ?> — LabaMetric</title>
  <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>
<div class="app-container">
  
  <!-- Sidebar -->
  <?php include __DIR__ . '/../includes/sidebar.php'; ?>

  <!-- Main Content Wrapper -->
  <div class="main-wrapper">
    <!-- Top Header -->
    <?php include __DIR__ . '/../includes/header.php'; ?>

    <main class="page-container">
      <?php include __DIR__ . '/../includes/flash.php'; ?>

      <!-- Page Header & Breadcrumb -->
      <div style="margin-bottom: 12px;">
        <a href="cabang.php" style="font-size: 12px; color: var(--primary); display: inline-flex; align-items: center; gap: 4px; font-weight: 600;">
          <svg width="14" height="14" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"></path>
          </svg>
          Kembali ke Manajemen Cabang
        </a>
      </div>

      <div class="page-header">
        <div class="page-title-group">
          <h1>Cabang <?= htmlspecialchars($cabang['nama_cabang']) ?></h1>
          <p><?= htmlspecialchars($cabang['lokasi']) ?> • PIC: <?= htmlspecialchars($cabang['penanggung_jawab'] ?: '-') ?> (<?= htmlspecialchars($cabang['kontak'] ?: '-') ?>)</p>
        </div>
        <div class="page-actions">
          <?php if ($cabang['status'] === 'Aktif'): ?>
            <span class="badge badge-active" style="font-size: 13px; padding: 6px 12px;">Operasional Aktif</span>
          <?php else: ?>
            <span class="badge badge-inactive" style="font-size: 13px; padding: 6px 12px;">Nonaktif</span>
          <?php endif; ?>
        </div>
      </div>

      <!-- Financial Metrics Grid -->
      <div class="stats-grid">
        <div class="stat-card">
          <span class="stat-label">Pemasukan Bulan Ini</span>
          <div class="stat-value money-income font-mono"><?= formatRupiah($b_m_pemasukan) ?></div>
          <div class="stat-footer"><?= getNamaBulan($cur_month) . ' ' . $cur_year ?></div>
        </div>
        <div class="stat-card">
          <span class="stat-label">Pengeluaran Bulan Ini</span>
          <div class="stat-value money-expense font-mono"><?= formatRupiah($b_m_pengeluaran) ?></div>
          <div class="stat-footer"><?= getNamaBulan($cur_month) . ' ' . $cur_year ?></div>
        </div>
        <div class="stat-card">
          <span class="stat-label">Laba Bersih Bulan Ini</span>
          <div class="stat-value <?= $b_m_laba >= 0 ? 'success' : 'danger' ?> font-mono"><?= formatRupiah($b_m_laba) ?></div>
          <div class="stat-footer">Pemasukan - Pengeluaran</div>
        </div>
        <div class="stat-card">
          <span class="stat-label">Total Aktivitas Transaksi</span>
          <div class="stat-value font-mono"><?= (int)($m_data['m_trx'] ?? 0) ?> <span style="font-size: 13px; font-weight: 500; color: var(--text-secondary);">trx</span></div>
          <div class="stat-footer">Bulan berjalan</div>
        </div>
      </div>

      <!-- Recent Transactions of this branch -->
      <div class="card">
        <div class="card-header">
          <div class="card-title-group">
            <h2>Aktivitas Transaksi Cabang</h2>
            <p>Mutasi keuangan terkini untuk cabang ini</p>
          </div>
          <a href="transaksi.php?cabang=<?= $id_cabang ?>" class="btn btn-secondary btn-sm">Lihat Semua</a>
        </div>
        <div class="card-body no-padding">
          <div class="table-responsive">
            <table class="data-table">
              <thead>
                <tr>
                  <th>Tanggal</th>
                  <th>Jenis</th>
                  <th>Keterangan</th>
                  <th class="text-right">Nominal</th>
                </tr>
              </thead>
              <tbody>
                <?php if (mysqli_num_rows($r_b_trx) > 0): ?>
                  <?php while ($t = mysqli_fetch_assoc($r_b_trx)): ?>
                    <tr>
                      <td style="white-space: nowrap; color: var(--text-secondary);"><?= formatTanggalIndo($t['tanggal']) ?></td>
                      <td>
                        <?php if ($t['jenis'] === 'Pemasukan'): ?>
                          <span class="badge badge-income">Pemasukan</span>
                        <?php else: ?>
                          <span class="badge badge-expense">Pengeluaran</span>
                        <?php endif; ?>
                      </td>
                      <td><?= htmlspecialchars($t['keterangan']) ?></td>
                      <td class="text-right font-mono money-figure <?= $t['jenis'] === 'Pemasukan' ? 'money-income' : 'money-expense' ?>">
                        <?= ($t['jenis'] === 'Pemasukan' ? '+ ' : '- ') . formatRupiah($t['nominal']) ?>
                      </td>
                    </tr>
                  <?php endwhile; ?>
                <?php else: ?>
                  <tr>
                    <td colspan="4" class="text-center" style="padding: 24px; color: var(--text-muted);">
                      Belum ada transaksi di cabang ini.
                    </td>
                  </tr>
                <?php endif; ?>
              </tbody>
            </table>
          </div>
        </div>
      </div>

    </main>
  </div>
</div>

<script src="../assets/js/main.js"></script>
</body>
</html>
