<?php
// transaksi.php - Transactions Management Module with RBAC, Scope Isolation, and Audit Trails
require_once __DIR__ . '/../auth_check.php';

// Validasi otorisasi: pengguna harus memiliki izin melihat transaksi
requirePermission('transaction.view', 'dashboard.php');

$id_prs = $user_perusahaan_id; // Multi-tenant isolasi per perusahaan
$accessible_branches = getAccessibleBranches($current_user);

// Handle Actions (Create, Update, Delete)
$action = $_GET['action'] ?? '';

// 1. DELETE ACTION
if ($action === 'delete' && isset($_GET['id'])) {
    if (!can('transaction.delete')) {
        setFlash('error', 'Akses ditolak: Role Anda (' . htmlspecialchars($current_user['role']) . ') tidak memiliki izin menghapus transaksi keuangan.');
        header('Location: transaksi.php');
        exit;
    }

    $id_del = (int)$_GET['id'];
    
    // Verifikasi kepemilikan data: pastikan transaksi ada, milik perusahaan ini, dan berada dalam scope cabang user
    $check_stmt = mysqli_prepare($koneksi, "
        SELECT t.*, c.nama_cabang, c.id_perusahaan 
        FROM transaksi t
        JOIN cabang c ON t.id_cabang = c.id_cabang
        WHERE t.id_transaksi = ? AND c.id_perusahaan = ?
    ");
    mysqli_stmt_bind_param($check_stmt, "ii", $id_del, $id_prs);
    mysqli_stmt_execute($check_stmt);
    $res_check = mysqli_stmt_get_result($check_stmt);
    $row_del = mysqli_fetch_assoc($res_check);
    mysqli_stmt_close($check_stmt);

    if (!$row_del) {
        setFlash('error', 'Transaksi tidak ditemukan atau berada di luar kewenangan perusahaan Anda.');
    } elseif (!hasCabangAccess((int)$row_del['id_cabang'])) {
        setFlash('error', 'Akses ditolak: Transaksi ini berada di cabang yang tidak ditugaskan kepada Anda.');
    } else {
        $del_stmt = mysqli_prepare($koneksi, "DELETE FROM transaksi WHERE id_transaksi = ?");
        mysqli_stmt_bind_param($del_stmt, "i", $id_del);
        if (mysqli_stmt_execute($del_stmt)) {
            logAudit(
                $koneksi,
                'transaction.delete',
                'transaksi',
                $id_del,
                "Menghapus transaksi #$id_del ({$row_del['jenis']} Rp " . number_format($row_del['nominal'], 0, ',', '.') . " - {$row_del['keterangan']}) pada Cabang {$row_del['nama_cabang']}"
            );
            setFlash('success', 'Transaksi berhasil dihapus dari sistem.');
        } else {
            setFlash('error', 'Gagal menghapus transaksi: ' . mysqli_error($koneksi));
        }
        mysqli_stmt_close($del_stmt);
    }
    header('Location: transaksi.php');
    exit;
}

// 2. CREATE / UPDATE POST ACTION
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Target kembali setelah simpan (dipakai form cepat di Beranda / Buku Catatan)
    $post_redirect = 'transaksi.php';
    if (in_array($_POST['redirect_to'] ?? '', ['dashboard.php', 'transaksi.php', 'buku_catatan.php'], true)) {
        $post_redirect = $_POST['redirect_to'];
    }

    if (!validateCsrfToken($_POST['csrf_token'] ?? '')) {
        setFlash('error', 'Sesi form sudah tidak valid. Muat ulang halaman lalu coba lagi.');
        header('Location: ' . $post_redirect);
        exit;
    }

    $post_action  = $_POST['post_action'] ?? 'create';
    $id_transaksi = isset($_POST['id_transaksi']) ? (int)$_POST['id_transaksi'] : 0;

    // Mode satu toko: seluruh transaksi selalu masuk ke toko utama.
    $id_cabang   = $primary_store_id > 0 ? (int)$primary_store_id : (int)($_POST['id_cabang'] ?? 0);
    $tanggal     = cleanInput($_POST['tanggal'] ?? date('Y-m-d'));
    $jenis       = cleanInput($_POST['jenis'] ?? 'Pemasukan');
    if (!in_array($jenis, ['Pemasukan', 'Pengeluaran'], true)) $jenis = 'Pemasukan';

    $kategori    = trim($_POST['kategori'] ?? '');
    $kategori    = $kategori !== '' ? cleanInput($kategori) : 'Lain-lain';
    $keterangan  = cleanInput($_POST['keterangan'] ?? '');
    
    // Bersihkan format nominal Rupiah (misal: "1.250.000" atau "Rp 1.250.000" -> 1250000)
    $nominal_raw = str_replace(['Rp', '.', ' ', ','], '', $_POST['nominal'] ?? '0');
    $nominal     = (float)$nominal_raw;

    // Validasi kepemilikan toko
    if (!hasCabangAccess($id_cabang)) {
        setFlash('error', 'Toko tidak valid atau di luar kewenangan usaha Anda.');
        header('Location: ' . $post_redirect);
        exit;
    }

    if (empty($id_cabang) || empty($tanggal) || $nominal <= 0 || empty($keterangan)) {
        setFlash('error', 'Mohon lengkapi tanggal, nominal, dan catatan transaksi.');
    } else {
        if ($post_action === 'edit' && $id_transaksi > 0) {
            // Cek permission update
            if (!can('transaction.update')) {
                setFlash('error', 'Akses ditolak: Anda tidak memiliki izin mengedit transaksi.');
                header('Location: ' . $post_redirect);
                exit;
            }

            // Validasi bahwa transaksi lama memang milik perusahaan ini dan toko yang diakses
            $stmt_old = mysqli_prepare($koneksi, "
                SELECT t.id_transaksi, t.id_cabang, c.id_perusahaan 
                FROM transaksi t
                JOIN cabang c ON t.id_cabang = c.id_cabang
                WHERE t.id_transaksi = ? AND c.id_perusahaan = ?
            ");
            mysqli_stmt_bind_param($stmt_old, "ii", $id_transaksi, $id_prs);
            mysqli_stmt_execute($stmt_old);
            $res_old = mysqli_stmt_get_result($stmt_old);
            $old_row = mysqli_fetch_assoc($res_old);
            mysqli_stmt_close($stmt_old);

            if (!$old_row || !hasCabangAccess((int)$old_row['id_cabang'])) {
                setFlash('error', 'Transaksi tidak ditemukan atau berada di luar toko Anda.');
                header('Location: ' . $post_redirect);
                exit;
            }

            // Update record
            $stmt = mysqli_prepare($koneksi, "
                UPDATE transaksi 
                SET id_cabang = ?, tanggal = ?, jenis = ?, kategori = ?, nominal = ?, keterangan = ? 
                WHERE id_transaksi = ?
            ");
            mysqli_stmt_bind_param($stmt, "isssdss", $id_cabang, $tanggal, $jenis, $kategori, $nominal, $keterangan, $id_transaksi);
            if (mysqli_stmt_execute($stmt)) {
                logAudit(
                    $koneksi,
                    'transaction.update',
                    'transaksi',
                    $id_transaksi,
                    "Memperbarui transaksi #$id_transaksi ($jenis Rp " . number_format($nominal, 0, ',', '.') . " - $keterangan)"
                );
                setFlash('success', 'Transaksi berhasil diperbarui.');
            } else {
                setFlash('error', 'Gagal memperbarui transaksi: ' . mysqli_error($koneksi));
            }
            mysqli_stmt_close($stmt);

        } else {
            // Cek permission create
            if (!can('transaction.create')) {
                setFlash('error', 'Akses ditolak: Anda tidak memiliki izin mencatat transaksi.');
                header('Location: ' . $post_redirect);
                exit;
            }

            // Create record
            $stmt = mysqli_prepare($koneksi, "
                INSERT INTO transaksi (id_cabang, tanggal, jenis, kategori, nominal, keterangan, created_by) 
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ");
            mysqli_stmt_bind_param($stmt, "isssdss", $id_cabang, $tanggal, $jenis, $kategori, $nominal, $keterangan, $current_user_id);
            if (mysqli_stmt_execute($stmt)) {
                $new_id = (int)mysqli_insert_id($koneksi);
                logAudit(
                    $koneksi,
                    'transaction.create',
                    'transaksi',
                    $new_id,
                    "Mencatat transaksi baru #$new_id ($jenis Rp " . number_format($nominal, 0, ',', '.') . " - $keterangan)"
                );
                setFlash('success', 'Transaksi baru berhasil dicatat.');
            } else {
                setFlash('error', 'Gagal mencatat transaksi: ' . mysqli_error($koneksi));
            }
            mysqli_stmt_close($stmt);
        }
    }
    header('Location: ' . $post_redirect);
    exit;
}

// ─── Filter Parameters ────────────────────────────────────────────────────────
$filter_hari_ini = isset($_GET['hari_ini']) && $_GET['hari_ini'] == '1';
$filter_jenis  = isset($_GET['jenis']) && $_GET['jenis'] !== '' ? cleanInput($_GET['jenis']) : '';
$filter_bulan  = isset($_GET['bulan']) && $_GET['bulan'] !== '' ? (int)$_GET['bulan'] : '';
$filter_tahun  = isset($_GET['tahun']) && $_GET['tahun'] !== '' ? (int)$_GET['tahun'] : (int)date('Y');
$filter_search = isset($_GET['q']) ? cleanInput($_GET['q']) : '';

// Mode satu toko: tidak ada filter cabang.
$filter_cabang = $primary_store_id;

// Bangun SQL WHERE clause dengan isolasi data perusahaan dan toko utama
$where_clauses = [
    "c.id_perusahaan = $id_prs",
    "t.id_cabang = " . (int)$primary_store_id,
];
if ($filter_hari_ini) {
    $where_clauses[] = "t.tanggal = CURDATE()";
} else {
    if (!empty($filter_bulan)) {
        $where_clauses[] = "MONTH(t.tanggal) = $filter_bulan";
    }
    if (!empty($filter_tahun)) {
        $where_clauses[] = "YEAR(t.tanggal) = $filter_tahun";
    }
}
if (!empty($filter_jenis)) {
    $where_clauses[] = "t.jenis = '$filter_jenis'";
}
if (!empty($filter_search)) {
    $esc_search = mysqli_real_escape_string($koneksi, $filter_search);
    $where_clauses[] = "(t.keterangan LIKE '%$esc_search%' OR t.kategori LIKE '%$esc_search%' OR c.nama_cabang LIKE '%$esc_search%')";
}
$where_sql = "WHERE " . implode(" AND ", $where_clauses);

// Fetch summary metrics untuk transaksi yang terfilter
$query_filter_sum = "
    SELECT 
        SUM(CASE WHEN t.jenis = 'Pemasukan' THEN t.nominal ELSE 0 END) AS sum_pemasukan,
        SUM(CASE WHEN t.jenis = 'Pengeluaran' THEN t.nominal ELSE 0 END) AS sum_pengeluaran,
        COUNT(t.id_transaksi) AS total_count
    FROM transaksi t
    JOIN cabang c ON t.id_cabang = c.id_cabang
    $where_sql
";
$res_f_sum = mysqli_query($koneksi, $query_filter_sum);
$filter_summary = mysqli_fetch_assoc($res_f_sum);

$f_pemasukan   = (float)($filter_summary['sum_pemasukan'] ?? 0);
$f_pengeluaran = (float)($filter_summary['sum_pengeluaran'] ?? 0);
$f_selisih     = $f_pemasukan - $f_pengeluaran;
$f_count       = (int)($filter_summary['total_count'] ?? 0);

/**
 * Tanggal ringkas untuk tabel, contoh: Rab, 14 Nov.
 */
function formatTanggalSingkat(string $tanggal): string
{
    $ts = strtotime($tanggal);
    if ($ts === false) return htmlspecialchars($tanggal);

    $hari  = ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'];
    $bulan = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

    return $hari[(int)date('w', $ts)] . ', ' . date('j', $ts) . ' ' . $bulan[(int)date('n', $ts)];
}

// Fetch Daftar Transaksi
$query_transaksi = "
    SELECT 
        t.*,
        c.nama_cabang,
        u.nama_lengkap AS nama_pembuat
    FROM transaksi t
    JOIN cabang c ON t.id_cabang = c.id_cabang
    LEFT JOIN users u ON t.created_by = u.id_users
    $where_sql
    ORDER BY t.tanggal DESC, t.id_transaksi DESC
    LIMIT 200
";
$result_transaksi = mysqli_query($koneksi, $query_transaksi);
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Transaksi — LabaMetric</title>
  <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>
<div class="app-container">
  <?php include __DIR__ . '/../includes/sidebar.php'; ?>
  <div class="main-wrapper">
    <?php include __DIR__ . '/../includes/header.php'; ?>
    <main class="page-container">
      <?php include __DIR__ . '/../includes/flash.php'; ?>

      <!-- Banner Transaksi -->
      <div class="trx-banner">
        <div class="trx-banner-top">
          <div class="trx-banner-text">
            <h1 class="trx-banner-title">Transaksi</h1>
          </div>

          <div class="trx-banner-side">
            <?php if (can('transaction.create')): ?>
              <button type="button" class="btn btn-primary" onclick="openCreateModal()">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6"></path></svg>
                <span>Catat Transaksi</span>
              </button>
            <?php endif; ?>
          </div>
        </div>

        <!-- Pencarian gaya dashboard + filter (satu-satunya pencarian di halaman ini) -->
        <form method="GET" action="transaksi.php" class="trx-filters" id="filterForm" role="search">
          <div class="trx-search">
            <input type="search" name="q" placeholder="Cari transaksi..." aria-label="Cari transaksi" value="<?= htmlspecialchars($filter_search) ?>">
            <button type="submit" aria-label="Cari">
              <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M11 19a8 8 0 100-16 8 8 0 000 16zM21 21l-4.35-4.35"></path>
              </svg>
            </button>
          </div>

          <?php if (!empty($filter_jenis) || !empty($filter_bulan) || !empty($filter_search) || $filter_hari_ini): ?>
            <a href="transaksi.php" class="btn btn-secondary" title="Reset filter">Reset</a>
          <?php endif; ?>
        </form>
      </div>

      <!-- Info periode hari ini -->
      <?php if ($filter_hari_ini): ?>
        <div class="alert alert-info" style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 16px; background-color: var(--bg-surface-subtle); border: 1px solid var(--border-line);">
          <div>Menampilkan transaksi <strong>Hari Ini</strong> (<?= formatTanggalIndo(date('Y-m-d')) ?>)</div>
          <a href="transaksi.php" class="btn btn-secondary btn-sm">Lihat Semua</a>
        </div>
      <?php endif; ?>

      <!-- Tiga kartu statistik -->
      <div class="trx-statgrid">
        <article class="trx-stat">
          <div class="trx-stat-head">
            <span class="trx-stat-icon is-count" aria-hidden="true">
              <svg fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 8h13m0 0-3-3m3 3-3 3M20 16H7m0 0 3-3m-3 3 3 3"></path>
              </svg>
            </span>
            <h3 class="trx-stat-title">Total Transaksi</h3>
          </div>
          <div class="trx-stat-value"><?= number_format($f_count, 0, ',', '.') ?></div>
        </article>

        <article class="trx-stat">
          <div class="trx-stat-head">
            <span class="trx-stat-icon is-in" aria-hidden="true">
              <svg fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 19V5M5 12l7-7 7 7"></path>
              </svg>
            </span>
            <h3 class="trx-stat-title">Total Pemasukan</h3>
          </div>
          <div class="trx-stat-value is-income" title="Uang masuk pada filter ini"><?= formatRupiah($f_pemasukan) ?></div>
        </article>

        <article class="trx-stat">
          <div class="trx-stat-head">
            <span class="trx-stat-icon is-out" aria-hidden="true">
              <svg fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 5v14M5 12l7-7 7 7"></path>
              </svg>
            </span>
            <h3 class="trx-stat-title">Total Pengeluaran</h3>
          </div>
          <div class="trx-stat-value is-expense" title="Uang keluar pada filter ini"><?= formatRupiah($f_pengeluaran) ?></div>
        </article>
      </div>

      <!-- Tabel Transaksi -->
      <div class="trx-tablecard">
        <div class="trx-table-head">
          <div>
            <h2 class="trx-table-title">Semua Transaksi</h2>
          </div>
        </div>

        <div class="trx-table-scroll">
          <table class="trx-table">
            <thead>
              <tr>
                <th scope="col">Transaksi</th>
                <th scope="col">Tanggal</th>
                <th scope="col">Kategori</th>
                <th scope="col" class="is-end">Nominal</th>
                <th scope="col" class="is-end">Aksi</th>
              </tr>
            </thead>
            <tbody>
              <?php if ($result_transaksi && mysqli_num_rows($result_transaksi) > 0): ?>
                <?php while ($row = mysqli_fetch_assoc($result_transaksi)): ?>
                  <tr>
                    <td>
                      <div class="trx-tname">
                        <span class="trx-tavatar <?= $row['jenis'] === 'Pemasukan' ? 'is-in' : 'is-out' ?>" aria-hidden="true">
                          <?php if ($row['jenis'] === 'Pemasukan'): ?>
                            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24">
                              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 5v14M5 12l7 7 7-7"></path>
                            </svg>
                          <?php else: ?>
                            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24">
                              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 19V5M5 12l7-7 7 7"></path>
                            </svg>
                          <?php endif; ?>
                        </span>
                        <div class="trx-tname-main">
                          <b title="<?= htmlspecialchars($row['keterangan']) ?>"><?= htmlspecialchars($row['keterangan']) ?></b>
                        </div>
                      </div>
                    </td>
                    <td class="trx-tdate"><?= formatTanggalSingkat($row['tanggal']) ?></td>
                    <td class="trx-tkat"><?= htmlspecialchars($row['kategori']) ?></td>
                    <td class="is-end trx-tamount <?= $row['jenis'] === 'Pemasukan' ? 'is-in' : '' ?>">
                      <?= ($row['jenis'] === 'Pemasukan' ? '+ ' : '- ') . formatRupiah($row['nominal']) ?>
                    </td>
                    <td class="is-end">
                      <div class="trx-actions">
                        <!-- Detail Button -->
                        <button type="button" class="trx-btn-detail" title="Lihat Detail"
                          onclick='openDetailModal(<?= htmlspecialchars(json_encode($row)) ?>)'>
                          Detail
                        </button>

                        <!-- Edit Button (Checked by Permission) -->
                        <?php if (can('transaction.update')): ?>
                          <button type="button" class="btn btn-secondary btn-icon" title="Edit Transaksi"
                            onclick='openEditModal(<?= htmlspecialchars(json_encode($row)) ?>)'>
                            <svg width="14" height="14" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"></path>
                            </svg>
                          </button>
                        <?php endif; ?>

                        <!-- Delete Button (Checked by Permission) -->
                        <?php if (can('transaction.delete')): ?>
                          <button type="button" class="btn btn-danger btn-icon" title="Hapus Transaksi"
                            onclick="confirmDelete('transaksi.php?action=delete&id=<?= $row['id_transaksi'] ?>', 'Hapus catatan transaksi ini dari pembukuan? Histori audit akan dicatat.')">
                            <svg width="14" height="14" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path>
                            </svg>
                          </button>
                        <?php endif; ?>
                      </div>
                    </td>
                  </tr>
                <?php endwhile; ?>
              <?php else: ?>
                <tr>
                  <td colspan="5">
                    <div class="empty-state">
                      <h4>Tidak ada transaksi ditemukan</h4>
                      <p>Cobalah sesuaikan filter pencarian atau tambahkan transaksi baru.</p>
                    </div>
                  </td>
                </tr>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>

    </main>
  </div>
</div>

<!-- ==========================================================================
     MODAL: TAMBAH / EDIT TRANSAKSI
     ========================================================================== -->
<div class="modal-overlay" id="modalFormTransaksi">
  <div class="modal-dialog">
    <div class="modal-header">
      <h3 id="modalFormTitle">Catat Transaksi Baru</h3>
      <button type="button" class="modal-close-btn" onclick="closeModal('modalFormTransaksi')">&times;</button>
    </div>
    <form method="POST" action="transaksi.php" id="formTransaksi">
      <?= csrfField() ?>
      <input type="hidden" name="post_action" id="postAction" value="create">
      <input type="hidden" name="id_transaksi" id="formIdTransaksi" value="">
      <input type="hidden" name="id_cabang" value="<?= (int)$primary_store_id ?>">
      <input type="hidden" name="kategori" id="formKategori" value="Penjualan Produk">

      <div class="modal-body">
        
        <!-- Tanggal -->
        <div class="form-group">
          <label class="form-label" for="formTanggal">Tanggal Transaksi <span class="required">*</span></label>
          <input type="date" name="tanggal" id="formTanggal" class="form-control" value="<?= date('Y-m-d') ?>" required>
        </div>

        <!-- Jenis Transaksi -->
        <div class="form-group">
          <label class="form-label">Jenis Catatan <span class="required">*</span></label>
          <div style="display: flex; gap: 16px; margin-top: 6px; flex-wrap: wrap;">
            <label style="display: flex; align-items: center; gap: 8px; cursor: pointer;">
              <input type="radio" name="jenis" id="radioPemasukan" value="Pemasukan" checked onchange="handleJenisChange('Pemasukan')">
              <span class="badge badge-income" style="font-size: 13px;">Uang Masuk</span>
            </label>
            <label style="display: flex; align-items: center; gap: 8px; cursor: pointer;">
              <input type="radio" name="jenis" id="radioPengeluaran" value="Pengeluaran" onchange="handleJenisChange('Pengeluaran')">
              <span class="badge badge-expense" style="font-size: 13px;">Uang Keluar</span>
            </label>
          </div>
        </div>

        <!-- Nominal -->
        <div class="form-group">
          <label class="form-label" for="formNominal">Nominal (Rupiah) <span class="required">*</span></label>
          <div class="input-addon-group">
            <span class="input-addon">Rp</span>
            <input type="text" name="nominal" id="formNominal" class="form-control input-rupiah font-mono" placeholder="0" inputmode="numeric" required>
          </div>
        </div>

        <!-- Kategori -->
        <div class="form-group">
          <label class="form-label" for="formKategoriSelect">Kategori</label>
          <select id="formKategoriSelect" class="form-select" onchange="handleKategoriSelect(this.value)"></select>
          <input type="text" id="formKategoriCustom" class="form-control" placeholder="Tulis kategori sendiri, contoh: Ongkos pasang kanopi" maxlength="100" style="display: none; margin-top: 8px;">
        </div>

        <!-- Keterangan -->
        <div class="form-group">
          <label class="form-label" for="formKeterangan">Catatan Transaksi <span class="required">*</span></label>
          <textarea name="keterangan" id="formKeterangan" class="form-control" rows="3" placeholder="Contoh: Jual 12 kopi susu, bayar tunai" required></textarea>
        </div>

      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" onclick="closeModal('modalFormTransaksi')">Batal</button>
        <button type="submit" class="btn btn-primary" id="btnSubmitForm">Simpan Transaksi</button>
      </div>
    </form>
  </div>
</div>

<!-- ==========================================================================
     MODAL: DETAIL TRANSAKSI
     ========================================================================== -->
<div class="modal-overlay" id="modalDetailTransaksi">
  <div class="modal-dialog">
    <div class="modal-header">
      <h3>Detail Transaksi Keuangan</h3>
      <button type="button" class="modal-close-btn" onclick="closeModal('modalDetailTransaksi')">&times;</button>
    </div>
    <div class="modal-body" style="padding: 24px;">
      <div style="display: grid; grid-template-columns: 140px 1fr; gap: 14px; font-size: 13.5px;">
        <div style="color: var(--text-muted);">ID Transaksi:</div>
        <div id="dtId" class="font-mono" style="font-weight: 700;"></div>

        <div style="color: var(--text-muted);">Tanggal:</div>
        <div id="dtTanggal"></div>

        <div style="color: var(--text-muted);">Toko:</div>
        <div id="dtCabang" style="font-weight: 600;"></div>

        <div style="color: var(--text-muted);">Jenis:</div>
        <div id="dtJenis"></div>

        <div style="color: var(--text-muted);">Nominal:</div>
        <div id="dtNominal" class="font-mono" style="font-size: 16px; font-weight: 800;"></div>

        <div style="color: var(--text-muted);">Kategori:</div>
        <div id="dtKategori"></div>

        <div style="color: var(--text-muted);">Keterangan:</div>
        <div id="dtKeterangan" style="font-weight: 500;"></div>

        <div style="color: var(--text-muted);">Dicatat Oleh:</div>
        <div id="dtPembuat"></div>
      </div>
    </div>
    <div class="modal-footer">
      <button type="button" class="btn btn-secondary" onclick="closeModal('modalDetailTransaksi')">Tutup</button>
    </div>
  </div>
</div>

<script src="../assets/js/main.js"></script>
<script>
const KATEGORI_MAP = <?= json_encode(getKategoriArusKas(), JSON_UNESCAPED_UNICODE) ?>;
function daftarKategori(jenis) {
  return jenis === 'Pemasukan' ? KATEGORI_MAP.Pemasukan : KATEGORI_MAP.Pengeluaran;
}

function populateKategoriSelect(jenis, terpilih) {
  const select = document.getElementById('formKategoriSelect');
  const custom = document.getElementById('formKategoriCustom');
  const tersedia = daftarKategori(jenis);

  select.innerHTML = '';

  tersedia.forEach(function (nama) {
    const opt = document.createElement('option');
    opt.value = nama;
    opt.textContent = nama;
    select.appendChild(opt);
  });

  const optCustom = document.createElement('option');
  optCustom.value = '__custom';
  optCustom.textContent = 'Lainnya (tulis sendiri)';
  select.appendChild(optCustom);

  if (terpilih && tersedia.indexOf(terpilih) !== -1) {
    select.value = terpilih;
    custom.value = '';
    custom.style.display = 'none';
  } else if (terpilih) {
    select.value = '__custom';
    custom.value = terpilih;
    custom.style.display = 'block';
  } else {
    select.value = tersedia[0] || '__custom';
    custom.value = '';
    custom.style.display = 'none';
  }

  syncKategoriHidden();
}

function handleKategoriSelect(value) {
  const custom = document.getElementById('formKategoriCustom');
  if (value === '__custom') {
    custom.style.display = 'block';
    custom.focus();
  } else {
    custom.style.display = 'none';
    custom.value = '';
  }
  syncKategoriHidden();
}

function handleJenisChange(jenis) {
  populateKategoriSelect(jenis, null);
}

function syncKategoriHidden() {
  const select = document.getElementById('formKategoriSelect');
  const custom = document.getElementById('formKategoriCustom');
  const hidden = document.getElementById('formKategori');
  const nilai = select.value === '__custom' ? custom.value.trim() : select.value;
  hidden.value = nilai || 'Lain-lain';
}

function openCreateModal() {
  document.getElementById('modalFormTitle').textContent = 'Catat Transaksi Baru';
  document.getElementById('postAction').value = 'create';
  document.getElementById('formIdTransaksi').value = '';
  document.getElementById('formTanggal').value = '<?= date('Y-m-d') ?>';
  document.getElementById('radioPemasukan').checked = true;
  document.getElementById('formNominal').value = '';
  document.getElementById('formKeterangan').value = '';
  document.getElementById('btnSubmitForm').textContent = 'Simpan Transaksi';
  populateKategoriSelect('Pemasukan', 'Penjualan Produk');
  openModal('modalFormTransaksi');
}

function openEditModal(row) {
  document.getElementById('modalFormTitle').textContent = 'Edit Transaksi #' + row.id_transaksi;
  document.getElementById('postAction').value = 'edit';
  document.getElementById('formIdTransaksi').value = row.id_transaksi;
  document.getElementById('formTanggal').value = row.tanggal;

  if (row.jenis === 'Pemasukan') {
    document.getElementById('radioPemasukan').checked = true;
  } else {
    document.getElementById('radioPengeluaran').checked = true;
  }

  const num = parseInt(row.nominal) || 0;
  document.getElementById('formNominal').value = num.toLocaleString('id-ID');
  document.getElementById('formKeterangan').value = row.keterangan || '';
  document.getElementById('btnSubmitForm').textContent = 'Simpan Perubahan';

  populateKategoriSelect(row.jenis, row.kategori || '');
  openModal('modalFormTransaksi');
}

const formTransaksi = document.getElementById('formTransaksi');
if (formTransaksi) {
  formTransaksi.addEventListener('submit', function (e) {
    const select = document.getElementById('formKategoriSelect');
    const custom = document.getElementById('formKategoriCustom');
    if (select.value === '__custom' && !custom.value.trim()) {
      e.preventDefault();
      custom.focus();
      return;
    }
    syncKategoriHidden();
  });
}

function openDetailModal(row) {
  document.getElementById('dtId').textContent = '#' + row.id_transaksi;
  document.getElementById('dtTanggal').textContent = row.tanggal;
  document.getElementById('dtCabang').textContent = row.nama_cabang || '<?= htmlspecialchars($primary_store_name, ENT_QUOTES, 'UTF-8') ?>';

  if (row.jenis === 'Pemasukan') {
    document.getElementById('dtJenis').innerHTML = '<span class="badge badge-income">Pemasukan</span>';
    document.getElementById('dtNominal').className = 'font-mono money-income';
    document.getElementById('dtNominal').textContent = '+ Rp ' + (parseInt(row.nominal)||0).toLocaleString('id-ID');
  } else {
    document.getElementById('dtJenis').innerHTML = '<span class="badge badge-expense">Pengeluaran</span>';
    document.getElementById('dtNominal').className = 'font-mono money-expense';
    document.getElementById('dtNominal').textContent = '- Rp ' + (parseInt(row.nominal)||0).toLocaleString('id-ID');
  }

  document.getElementById('dtKategori').textContent = row.kategori || '-';
  document.getElementById('dtKeterangan').textContent = row.keterangan || '-';
  document.getElementById('dtPembuat').textContent = row.nama_pembuat || 'Sistem';
  
  openModal('modalDetailTransaksi');
}

document.addEventListener('DOMContentLoaded', function () {
  populateKategoriSelect('Pemasukan', 'Penjualan Produk');
});
</script>
</body>
</html>
