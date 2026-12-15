<?php
// pengaturan.php - Business Settings & Information Module with RBAC & Tenant Isolation
require_once __DIR__ . '/../auth_check.php';

// Validasi otorisasi: hanya user dengan izin business.settings_manage (Owner)
requirePermission('business.settings_manage', 'dashboard.php');

$id_prs = $user_perusahaan_id;

// Handle Form Submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nama_bisnis    = cleanInput($_POST['nama_bisnis'] ?? $user_perusahaan_name);
    $tagline        = cleanInput($_POST['tagline'] ?? '');
    $alamat_kantor  = cleanInput($_POST['alamat_kantor'] ?? '');
    $email_kontak   = cleanInput($_POST['email_kontak'] ?? '');
    $telepon_kontak = cleanInput($_POST['telepon_kontak'] ?? '');

    if (empty($nama_bisnis)) {
        setFlash('error', 'Nama bisnis / usaha tidak boleh kosong.');
    } else {
        mysqli_begin_transaction($koneksi);
        try {
            // 1. Simpan ke tabel pengaturan per perusahaan
            $chk_set = mysqli_prepare($koneksi, "SELECT id FROM pengaturan WHERE id_perusahaan = ? LIMIT 1");
            mysqli_stmt_bind_param($chk_set, "i", $id_prs);
            mysqli_stmt_execute($chk_set);
            $res_set = mysqli_stmt_get_result($chk_set);
            $existing_set = mysqli_fetch_assoc($res_set);
            mysqli_stmt_close($chk_set);

            if ($existing_set) {
                $stmt_upd = mysqli_prepare($koneksi, "
                    UPDATE pengaturan 
                    SET nama_bisnis = ?, tagline = ?, alamat_kantor = ?, email_kontak = ?, telepon_kontak = ? 
                    WHERE id_perusahaan = ?
                ");
                mysqli_stmt_bind_param($stmt_upd, "sssssi", $nama_bisnis, $tagline, $alamat_kantor, $email_kontak, $telepon_kontak, $id_prs);
                mysqli_stmt_execute($stmt_upd);
                mysqli_stmt_close($stmt_upd);
            } else {
                $stmt_ins = mysqli_prepare($koneksi, "
                    INSERT INTO pengaturan (id_perusahaan, nama_bisnis, tagline, alamat_kantor, email_kontak, telepon_kontak) 
                    VALUES (?, ?, ?, ?, ?, ?)
                ");
                mysqli_stmt_bind_param($stmt_ins, "isssss", $id_prs, $nama_bisnis, $tagline, $alamat_kantor, $email_kontak, $telepon_kontak);
                mysqli_stmt_execute($stmt_ins);
                mysqli_stmt_close($stmt_ins);
            }

            // 2. Sinkronisasi ke tabel perusahaan induk
            $stmt_prs = mysqli_prepare($koneksi, "
                UPDATE perusahaan 
                SET nama_perusahaan = ?, alamat = ?, email = ?, telepon = ? 
                WHERE id_perusahaan = ?
            ");
            mysqli_stmt_bind_param($stmt_prs, "ssssi", $nama_bisnis, $alamat_kantor, $email_kontak, $telepon_kontak, $id_prs);
            mysqli_stmt_execute($stmt_prs);
            mysqli_stmt_close($stmt_prs);

            logAudit($koneksi, 'business.settings_update', 'perusahaan', $id_prs, "Memperbarui profil bisnis menjadi '$nama_bisnis'");
            mysqli_commit($koneksi);
            setFlash('success', 'Pengaturan profil bisnis berhasil disimpan.');
        } catch (Exception $e) {
            mysqli_rollback($koneksi);
            setFlash('error', 'Gagal menyimpan pengaturan: ' . $e->getMessage());
        }
    }
    header('Location: pengaturan.php');
    exit;
}

// Fetch Settings untuk perusahaan user ini
$stmt_fetch = mysqli_prepare($koneksi, "SELECT * FROM pengaturan WHERE id_perusahaan = ? LIMIT 1");
mysqli_stmt_bind_param($stmt_fetch, "i", $id_prs);
mysqli_stmt_execute($stmt_fetch);
$res_set = mysqli_stmt_get_result($stmt_fetch);
$settings = mysqli_fetch_assoc($res_set);
mysqli_stmt_close($stmt_fetch);

if (!$settings) {
    // Ambil default dari tabel perusahaan
    $stmt_p = mysqli_prepare($koneksi, "SELECT * FROM perusahaan WHERE id_perusahaan = ? LIMIT 1");
    mysqli_stmt_bind_param($stmt_p, "i", $id_prs);
    mysqli_stmt_execute($stmt_p);
    $prs_row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_p));
    mysqli_stmt_close($stmt_p);

    $settings = [
        'nama_bisnis'    => $prs_row['nama_perusahaan'] ?? $user_perusahaan_name,
        'tagline'        => 'Manajemen Keuangan UMKM Terintegrasi',
        'alamat_kantor'  => $prs_row['alamat'] ?? '',
        'email_kontak'   => $prs_row['email'] ?? '',
        'telepon_kontak' => $prs_row['telepon'] ?? ''
    ];
}

// Fetch Users perusahaan ini untuk ringkasan cepat
$query_users = "
    SELECT u.*
    FROM users u 
    WHERE u.id_perusahaan = $id_prs
    ORDER BY FIELD(u.role, 'Owner', 'Staff Keuangan Pusat', 'Manager Cabang', 'Direktur', 'Staff Keuangan Cabang'), u.nama_lengkap ASC
";
$res_users = mysqli_query($koneksi, $query_users);
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Pengaturan Usaha — LabaMetric</title>
  <link rel="stylesheet" href="../assets/css/style.css">
  <style>
    .grid-2-col {
      display: grid;
      grid-template-columns: 1fr 1fr;
      gap: 24px;
    }
    @media (max-width: 900px) {
      .grid-2-col {
        grid-template-columns: 1fr;
      }
    }
  </style>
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
          <h1>Pengaturan Usaha</h1>
          <p>Konfigurasi profil bisnis dan ringkasan tim untuk <strong><?= htmlspecialchars($user_perusahaan_name) ?></strong>.</p>
        </div>
      </div>

      <div class="grid-2-col">
        
        <!-- Left: Form Profil Bisnis -->
        <div class="card">
          <div class="card-header">
            <div class="card-title-group">
              <h2>Identitas & Kontak Usaha</h2>
              <p>Informasi yang ditampilkan pada laporan keuangan dan dokumen resmi</p>
            </div>
          </div>
          <form method="POST" action="pengaturan.php" class="card-body">
            <div class="form-group">
              <label class="form-label" for="namaBisnis">Nama Usaha / Perusahaan <span class="required">*</span></label>
              <input type="text" name="nama_bisnis" id="namaBisnis" class="form-control" value="<?= htmlspecialchars($settings['nama_bisnis'] ?? $user_perusahaan_name) ?>" required>
            </div>

            <div class="form-group">
              <label class="form-label" for="taglineBisnis">Slogan / Tagline Usaha</label>
              <input type="text" name="tagline" id="taglineBisnis" class="form-control" value="<?= htmlspecialchars($settings['tagline'] ?? '') ?>">
            </div>

            <div class="form-group">
              <label class="form-label" for="emailBisnis">Email Usaha</label>
              <input type="email" name="email_kontak" id="emailBisnis" class="form-control" value="<?= htmlspecialchars($settings['email_kontak'] ?? '') ?>">
            </div>

            <div class="form-group">
              <label class="form-label" for="telpBisnis">Nomor Telepon / WhatsApp</label>
              <input type="text" name="telepon_kontak" id="telpBisnis" class="form-control" value="<?= htmlspecialchars($settings['telepon_kontak'] ?? '') ?>">
            </div>

            <div class="form-group">
              <label class="form-label" for="alamatBisnis">Alamat Toko</label>
              <textarea name="alamat_kantor" id="alamatBisnis" class="form-control" rows="3"><?= htmlspecialchars($settings['alamat_kantor'] ?? '') ?></textarea>
            </div>

            <div style="margin-top: 24px;">
              <button type="submit" class="btn btn-primary">Simpan Profil Usaha</button>
            </div>
          </form>
        </div>

        <!-- Right: Ringkasan Pengguna & Pintasan Manajemen RBAC -->
        <div class="card">
          <div class="card-header">
            <div class="card-title-group">
              <h2>Pengguna & Hak Akses Tim</h2>
              <p>Kelola anggota tim dan hak akses berbasis role (RBAC)</p>
            </div>
            <a href="pengguna.php" class="btn btn-primary btn-sm">
              <span>Buka Menu Pengguna</span>
              <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" width="14" height="14">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path>
              </svg>
            </a>
          </div>
          <div class="card-body no-padding">
            <div class="table-responsive">
              <table class="data-table">
                <thead>
                  <tr>
                    <th>Nama & Username</th>
                    <th>Hak Akses</th>
                    <th>Status</th>
                  </tr>
                </thead>
                <tbody>
                  <?php while ($u = mysqli_fetch_assoc($res_users)): 
                    $norm_r = normalizeRole($u['role']);
                  ?>
                    <tr>
                      <td>
                        <div style="font-weight: 600;"><?= htmlspecialchars($u['nama_lengkap']) ?></div>
                        <div style="font-size: 11px; color: var(--text-muted);">@<?= htmlspecialchars($u['username']) ?></div>
                      </td>
                      <td>
                        <span class="badge <?= getRoleBadgeClass($norm_r) ?>">
                          <?= htmlspecialchars(getRoleLabel($norm_r)) ?>
                        </span>
                      </td>
                      <td>
                        <span class="badge <?= ($u['status'] ?? 'Aktif') === 'Aktif' ? 'badge-income' : 'badge-expense' ?>" style="font-size: 10px;">
                          <?= htmlspecialchars($u['status'] ?? 'Aktif') ?>
                        </span>
                      </td>
                    </tr>
                  <?php endwhile; ?>
                </tbody>
              </table>
            </div>
          </div>
          <div style="padding: 16px; background: #FAF8F5; border-top: 1px solid var(--border-line); font-size: 12px; color: var(--text-muted);">
            Untuk menambah pengelola, mengubah hak akses, atau menonaktifkan akun, gunakan modul lengkap di menu <strong><a href="pengguna.php" style="color: var(--primary);">Pengelola &amp; Hak Akses</a></strong>.
          </div>
        </div>

      </div>

    </main>
  </div>
</div>

<script src="../assets/js/main.js"></script>
</body>
</html>
