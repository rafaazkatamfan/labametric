<?php
// cabang.php - Branch Management Module with RBAC & Multi-tenant Scope Protection
require_once __DIR__ . '/../auth_check.php';

// Mode satu toko: modul cabang tidak lagi dipakai.
setFlash('info', 'Mode satu toko aktif. Kelola informasi toko melalui menu Pengaturan.');
header('Location: dashboard.php');
exit;

$id_prs = $user_perusahaan_id;

// Handle Branch Actions (Create, Edit, Toggle Status, Delete)
$action = $_GET['action'] ?? '';

// 1. DELETE ACTION
if ($action === 'delete' && isset($_GET['id'])) {
    if (!can('branch.deactivate')) {
        setFlash('error', 'Akses ditolak: Anda tidak memiliki izin menghapus cabang.');
        header('Location: cabang.php');
        exit;
    }
    $id_del = (int)$_GET['id'];
    
    // Pastikan cabang milik perusahaan yang sama
    $stmt_del = mysqli_prepare($koneksi, "DELETE FROM cabang WHERE id_cabang = ? AND id_perusahaan = ?");
    mysqli_stmt_bind_param($stmt_del, "ii", $id_del, $id_prs);
    if (mysqli_stmt_execute($stmt_del) && mysqli_stmt_affected_rows($stmt_del) > 0) {
        logAudit($koneksi, 'branch.delete', 'cabang', $id_del, "Menghapus cabang ID #$id_del");
        setFlash('success', 'Cabang usaha berhasil dihapus.');
    } else {
        setFlash('error', 'Gagal menghapus cabang atau tidak ditemukan: ' . mysqli_error($koneksi));
    }
    mysqli_stmt_close($stmt_del);
    header('Location: cabang.php');
    exit;
}

// 2. TOGGLE STATUS (Aktif / Nonaktif)
if ($action === 'toggle' && isset($_GET['id'])) {
    if (!can('branch.deactivate') && !can('branch.update')) {
        setFlash('error', 'Akses ditolak: Anda tidak memiliki izin mengubah status cabang.');
        header('Location: cabang.php');
        exit;
    }
    $id_toggle = (int)$_GET['id'];
    $status_now = cleanInput($_GET['status'] ?? 'Aktif');
    $new_status = ($status_now === 'Aktif') ? 'Nonaktif' : 'Aktif';

    $stmt_toggle = mysqli_prepare($koneksi, "UPDATE cabang SET status = ? WHERE id_cabang = ? AND id_perusahaan = ?");
    mysqli_stmt_bind_param($stmt_toggle, "sii", $new_status, $id_toggle, $id_prs);
    if (mysqli_stmt_execute($stmt_toggle)) {
        logAudit($koneksi, 'branch.toggle_status', 'cabang', $id_toggle, "Status cabang diubah menjadi $new_status");
        setFlash('success', "Status cabang berhasil diubah menjadi $new_status.");
    } else {
        setFlash('error', 'Gagal mengubah status cabang: ' . mysqli_error($koneksi));
    }
    mysqli_stmt_close($stmt_toggle);
    header('Location: cabang.php');
    exit;
}

// 3. POST CREATE / UPDATE
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $post_action = $_POST['post_action'] ?? 'create';
    $id_cabang   = isset($_POST['id_cabang']) ? (int)$_POST['id_cabang'] : 0;
    
    $nama_cabang      = cleanInput($_POST['nama_cabang'] ?? '');
    $nama_usaha       = cleanInput($_POST['nama_usaha'] ?? $nama_cabang);
    $lokasi           = cleanInput($_POST['lokasi'] ?? '');
    $penanggung_jawab = cleanInput($_POST['penanggung_jawab'] ?? '');
    $kontak           = cleanInput($_POST['kontak'] ?? '');
    $status           = cleanInput($_POST['status'] ?? 'Aktif');

    if (empty($nama_cabang) || empty($lokasi)) {
        setFlash('error', 'Nama cabang dan lokasi wajib diisi.');
    } else {
        if ($post_action === 'edit' && $id_cabang > 0) {
            if (!can('branch.update')) {
                setFlash('error', 'Akses ditolak: Anda tidak memiliki izin memperbarui informasi cabang.');
                header('Location: cabang.php');
                exit;
            }

            $stmt = mysqli_prepare($koneksi, "
                UPDATE cabang 
                SET nama_cabang = ?, nama_usaha = ?, lokasi = ?, penanggung_jawab = ?, kontak = ?, status = ? 
                WHERE id_cabang = ? AND id_perusahaan = ?
            ");
            mysqli_stmt_bind_param($stmt, "ssssssii", $nama_cabang, $nama_usaha, $lokasi, $penanggung_jawab, $kontak, $status, $id_cabang, $id_prs);
            if (mysqli_stmt_execute($stmt)) {
                logAudit($koneksi, 'branch.update', 'cabang', $id_cabang, "Memperbarui informasi cabang '$nama_cabang'");
                setFlash('success', "Informasi Cabang $nama_cabang berhasil diperbarui.");
            } else {
                setFlash('error', 'Gagal memperbarui cabang: ' . mysqli_error($koneksi));
            }
            mysqli_stmt_close($stmt);

        } else {
            if (!can('branch.create')) {
                setFlash('error', 'Akses ditolak: Anda tidak memiliki izin menambahkan cabang baru.');
                header('Location: cabang.php');
                exit;
            }

            $stmt = mysqli_prepare($koneksi, "
                INSERT INTO cabang (id_perusahaan, nama_cabang, nama_usaha, lokasi, penanggung_jawab, kontak, status) 
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ");
            mysqli_stmt_bind_param($stmt, "issssss", $id_prs, $nama_cabang, $nama_usaha, $lokasi, $penanggung_jawab, $kontak, $status);
            if (mysqli_stmt_execute($stmt)) {
                $new_id = (int)mysqli_insert_id($koneksi);
                logAudit($koneksi, 'branch.create', 'cabang', $new_id, "Menambahkan cabang baru '$nama_cabang'");
                setFlash('success', "Cabang baru ($nama_cabang) berhasil ditambahkan.");
            } else {
                setFlash('error', 'Gagal menambahkan cabang: ' . mysqli_error($koneksi));
            }
            mysqli_stmt_close($stmt);
        }
    }
    header('Location: cabang.php');
    exit;
}

// Fetch branches filtered by perusahaan and user branch scope
$scope_where = buildCabangWhereClause("c.id_cabang", $current_user);
$query_branches = "
    SELECT 
        c.*,
        COALESCE(SUM(CASE WHEN t.jenis = 'Pemasukan' THEN t.nominal ELSE 0 END), 0) AS total_pemasukan,
        COALESCE(SUM(CASE WHEN t.jenis = 'Pengeluaran' THEN t.nominal ELSE 0 END), 0) AS total_pengeluaran,
        COUNT(t.id_transaksi) AS total_transaksi
    FROM cabang c
    LEFT JOIN transaksi t ON c.id_cabang = t.id_cabang
    WHERE c.id_perusahaan = $id_prs AND $scope_where
    GROUP BY c.id_cabang
    ORDER BY c.nama_cabang ASC
";
$res_branches = mysqli_query($koneksi, $query_branches);
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Manajemen Cabang — LabaMetric</title>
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

      <!-- Page Header -->
      <div class="page-header">
        <div class="page-title-group">
          <h1>Manajemen Cabang Usaha</h1>
          <p>Pantau performa dan kelola data operasional lokasi cabang <strong><?= htmlspecialchars($user_perusahaan_name) ?></strong>.</p>
        </div>
        <div class="page-actions">
          <?php if (can('branch.create')): ?>
            <button type="button" class="btn btn-primary" onclick="openAddBranchModal()">
              <svg fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path>
              </svg>
              <span>+ Tambah Cabang Baru</span>
            </button>
          <?php endif; ?>
        </div>
      </div>

      <!-- Branch Cards Grid -->
      <div class="branch-grid">
        <?php if ($res_branches && mysqli_num_rows($res_branches) > 0): ?>
          <?php while ($b = mysqli_fetch_assoc($res_branches)): 
            $laba_cabang = (float)$b['total_pemasukan'] - (float)$b['total_pengeluaran'];
          ?>
            <div class="branch-card">
              <div class="branch-card-header">
                <div>
                  <h3 class="branch-card-title"><?= htmlspecialchars($b['nama_cabang']) ?></h3>
                  <div class="branch-card-location">
                    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"></path>
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"></path>
                    </svg>
                    <span><?= htmlspecialchars($b['lokasi']) ?></span>
                  </div>
                </div>
                <span class="badge <?= $b['status'] === 'Aktif' ? 'badge-income' : 'badge-expense' ?>">
                  <?= $b['status'] ?>
                </span>
              </div>

              <!-- Financial Metrics for Branch -->
              <div class="branch-metrics-box">
                <div class="b-metric-item">
                  <span class="b-metric-label">Pemasukan</span>
                  <span class="b-metric-val font-mono" style="color: var(--success);">
                    <?= formatRupiah($b['total_pemasukan']) ?>
                  </span>
                </div>
                <div class="b-metric-item">
                  <span class="b-metric-label">Pengeluaran</span>
                  <span class="b-metric-val font-mono" style="color: var(--danger);">
                    <?= formatRupiah($b['total_pengeluaran']) ?>
                  </span>
                </div>
                <div class="b-metric-item">
                  <span class="b-metric-label">Laba Bersih</span>
                  <span class="b-metric-val font-mono" style="font-weight: 700; color: <?= $laba_cabang >= 0 ? 'var(--primary)' : 'var(--danger)' ?>;">
                    <?= ($laba_cabang >= 0 ? '+ ' : '- ') . formatRupiah(abs($laba_cabang)) ?>
                  </span>
                </div>
                <div class="b-metric-item">
                  <span class="b-metric-label">Total Transaksi</span>
                  <span class="b-metric-val font-mono">
                    <?= number_format($b['total_transaksi'], 0, ',', '.') ?> Trx
                  </span>
                </div>
              </div>

              <!-- Details info -->
              <div style="font-size: 12px; color: var(--text-secondary); margin-bottom: 16px; line-height: 1.6;">
                <div><strong>PIC:</strong> <?= htmlspecialchars($b['penanggung_jawab'] ?: '-') ?></div>
                <div><strong>Kontak:</strong> <?= htmlspecialchars($b['kontak'] ?: '-') ?></div>
              </div>

              <!-- Action Footer -->
              <div class="branch-card-footer">
                <a href="detail_cabang.php?id=<?= $b['id_cabang'] ?>" class="btn btn-secondary btn-sm" style="flex: 1; text-align: center;">
                  Lihat Detail Performa
                </a>
                
                <?php if (can('branch.update')): ?>
                  <button type="button" class="btn btn-secondary btn-sm btn-icon" title="Edit Cabang"
                    onclick='openEditBranchModal(<?= htmlspecialchars(json_encode($b)) ?>)'>
                    <svg width="14" height="14" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"></path>
                    </svg>
                  </button>
                <?php endif; ?>

                <?php if (can('branch.deactivate')): ?>
                  <a href="cabang.php?action=toggle&id=<?= $b['id_cabang'] ?>&status=<?= $b['status'] ?>" 
                     class="btn btn-sm btn-icon <?= $b['status'] === 'Aktif' ? 'btn-secondary' : 'btn-success' ?>"
                     title="<?= $b['status'] === 'Aktif' ? 'Nonaktifkan Cabang' : 'Aktifkan Cabang' ?>"
                     onclick="return confirm('Ubah status cabang ini menjadi <?= $b['status'] === 'Aktif' ? 'Nonaktif' : 'Aktif' ?>?')">
                    <svg width="14" height="14" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636"></path>
                    </svg>
                  </a>

                  <a href="cabang.php?action=delete&id=<?= $b['id_cabang'] ?>" 
                     class="btn btn-danger btn-sm btn-icon"
                     title="Hapus Cabang"
                     onclick="return confirm('Hapus cabang <?= htmlspecialchars($b['nama_cabang']) ?> secara permanen? Perhatian: Data transaksi terkait juga akan terhapus.')">
                    <svg width="14" height="14" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path>
                    </svg>
                  </a>
                <?php endif; ?>
              </div>
            </div>
          <?php endwhile; ?>
        <?php else: ?>
          <div style="grid-column: 1 / -1;">
            <div class="empty-state">
              <h4>Tidak ada data cabang usaha</h4>
              <p>Belum ada data cabang yang terdaftar atau ditugaskan kepada Anda.</p>
            </div>
          </div>
        <?php endif; ?>
      </div>

    </main>
  </div>
</div>

<!-- Modal Form Tambah / Edit Cabang -->
<div class="modal-overlay" id="modalFormBranch">
  <div class="modal-dialog">
    <div class="modal-header">
      <h3 id="modalBranchTitle">Tambah Cabang Usaha Baru</h3>
      <button type="button" class="modal-close-btn" onclick="closeModal('modalFormBranch')">&times;</button>
    </div>
    <form method="POST" action="cabang.php" id="formBranch">
      <input type="hidden" name="post_action" id="postActionBranch" value="create">
      <input type="hidden" name="id_cabang" id="formIdCabang" value="">

      <div class="modal-body">
        <div class="form-group">
          <label class="form-label" for="formNamaCabang">Nama Cabang <span class="required">*</span></label>
          <input type="text" name="nama_cabang" id="formNamaCabang" class="form-control" placeholder="Contoh: Cabang Bekasi, Outlet BSD" required>
        </div>

        <div class="form-group">
          <label class="form-label" for="formNamaUsaha">Nama Usaha / Brand</label>
          <input type="text" name="nama_usaha" id="formNamaUsaha" class="form-control" value="<?= htmlspecialchars($user_perusahaan_name) ?>">
        </div>

        <div class="form-group">
          <label class="form-label" for="formLokasi">Lokasi / Alamat Lengkap <span class="required">*</span></label>
          <textarea name="lokasi" id="formLokasi" class="form-control" rows="2" placeholder="Alamat lengkap outlet atau ruko..." required></textarea>
        </div>

        <div class="form-group">
          <label class="form-label" for="formPIC">Penanggung Jawab (PIC)</label>
          <input type="text" name="penanggung_jawab" id="formPIC" class="form-control" placeholder="Nama pengelola / manajer cabang">
        </div>

        <div class="form-group">
          <label class="form-label" for="formKontak">Kontak Cabang</label>
          <input type="text" name="kontak" id="formKontak" class="form-control" placeholder="Nomor telepon / WhatsApp cabang">
        </div>

        <div class="form-group">
          <label class="form-label" for="formStatus">Status Operasional <span class="required">*</span></label>
          <select name="status" id="formStatus" class="form-control" required>
            <option value="Aktif">Aktif</option>
            <option value="Nonaktif">Nonaktif</option>
          </select>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" onclick="closeModal('modalFormBranch')">Batal</button>
        <button type="submit" class="btn btn-primary" id="btnSubmitBranch">Simpan Cabang</button>
      </div>
    </form>
  </div>
</div>

<script src="../assets/js/main.js"></script>
<script>
function openAddBranchModal() {
  document.getElementById('modalBranchTitle').textContent = 'Tambah Cabang Usaha Baru';
  document.getElementById('postActionBranch').value = 'create';
  document.getElementById('formIdCabang').value = '';
  document.getElementById('formNamaCabang').value = '';
  document.getElementById('formNamaUsaha').value = '<?= htmlspecialchars($user_perusahaan_name) ?>';
  document.getElementById('formLokasi').value = '';
  document.getElementById('formPIC').value = '';
  document.getElementById('formKontak').value = '';
  document.getElementById('formStatus').value = 'Aktif';
  document.getElementById('btnSubmitBranch').textContent = 'Simpan Cabang';
  openModal('modalFormBranch');
}

function openEditBranchModal(b) {
  document.getElementById('modalBranchTitle').textContent = 'Edit Informasi Cabang';
  document.getElementById('postActionBranch').value = 'edit';
  document.getElementById('formIdCabang').value = b.id_cabang;
  document.getElementById('formNamaCabang').value = b.nama_cabang;
  document.getElementById('formNamaUsaha').value = b.nama_usaha || '';
  document.getElementById('formLokasi').value = b.lokasi || '';
  document.getElementById('formPIC').value = b.penanggung_jawab || '';
  document.getElementById('formKontak').value = b.kontak || '';
  document.getElementById('formStatus').value = b.status || 'Aktif';
  document.getElementById('btnSubmitBranch').textContent = 'Simpan Perubahan';
  openModal('modalFormBranch');
}
</script>
</body>
</html>
