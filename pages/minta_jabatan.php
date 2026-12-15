<?php
// minta_jabatan.php — Pengajuan permohonan jabatan oleh pengguna
require_once __DIR__ . '/../auth_check.php';

// Mode satu toko: pengajuan jabatan berbasis cabang tidak lagi dipakai.
setFlash('info', 'Hak akses kini dikelola langsung oleh Pemilik melalui menu Pengelola & Hak Akses.');
header('Location: dashboard.php');
exit;

$id_prs = $user_perusahaan_id;

// Handle submit
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $role_diminta   = cleanInput($_POST['role_diminta'] ?? '');
    $id_cab_diminta = (int)($_POST['id_cabang_diminta'] ?? 0);
    $alasan         = cleanInput($_POST['alasan'] ?? '');
    $id_pemohon     = (int)$current_user['id_users'];
    $role_lama      = $current_user['role'];

    if (!in_array($role_diminta, ASSIGNABLE_ROLES)) {
        setFlash('error', 'Role yang diminta tidak valid.');
    } elseif ($role_diminta === $role_lama) {
        setFlash('info', 'Role yang diminta sama dengan role Anda saat ini.');
    } else {
        // Cek tidak ada permintaan pending sebelumnya
        $stmt_chk = mysqli_prepare($koneksi,
            "SELECT id_persetujuan FROM persetujuan_jabatan WHERE id_pemohon = ? AND id_perusahaan = ? AND status = 'Pending' LIMIT 1");
        mysqli_stmt_bind_param($stmt_chk, "ii", $id_pemohon, $id_prs);
        mysqli_stmt_execute($stmt_chk);
        mysqli_stmt_store_result($stmt_chk);
        $has_pending = mysqli_stmt_num_rows($stmt_chk) > 0;
        mysqli_stmt_close($stmt_chk);

        if ($has_pending) {
            setFlash('warning', 'Anda sudah memiliki permintaan jabatan yang sedang menunggu keputusan.');
        } else {
            $cab_val = $id_cab_diminta > 0 ? $id_cab_diminta : null;
            $stmt_ins = mysqli_prepare($koneksi,
                "INSERT INTO persetujuan_jabatan (id_perusahaan, id_pemohon, role_diminta, role_sebelumnya, id_cabang_diminta, alasan, status)
                 VALUES (?, ?, ?, ?, ?, ?, 'Pending')");
            mysqli_stmt_bind_param($stmt_ins, "iissss", $id_prs, $id_pemohon, $role_diminta, $role_lama, $cab_val, $alasan);
            if (mysqli_stmt_execute($stmt_ins)) {
                setFlash('success', 'Permintaan jabatan berhasil diajukan. Tunggu persetujuan Owner perusahaan.');
            } else {
                setFlash('error', 'Gagal mengajukan permintaan: ' . mysqli_error($koneksi));
            }
            mysqli_stmt_close($stmt_ins);
        }
    }
    header('Location: minta_jabatan.php');
    exit;
}

// Riwayat permintaan pengguna ini
$id_me = (int)$current_user['id_users'];
$stmt_hist = mysqli_prepare($koneksi,
    "SELECT pj.*, c.nama_cabang AS cabang_diminta,
            ou.nama_lengkap AS nama_pemberi_keputusan
     FROM persetujuan_jabatan pj
     LEFT JOIN cabang c ON pj.id_cabang_diminta = c.id_cabang
     LEFT JOIN users ou ON pj.id_pemberi_keputusan = ou.id_users
     WHERE pj.id_pemohon = ? AND pj.id_perusahaan = ?
     ORDER BY pj.created_at DESC LIMIT 20");
mysqli_stmt_bind_param($stmt_hist, "ii", $id_me, $id_prs);
mysqli_stmt_execute($stmt_hist);
$res_hist = mysqli_stmt_get_result($stmt_hist);

// Daftar cabang untuk pilihan
$res_cabs = mysqli_query($koneksi,
    "SELECT id_cabang, nama_cabang FROM cabang WHERE id_perusahaan = $id_prs AND status = 'Aktif' ORDER BY nama_cabang ASC");
$daftar_cabang = [];
while ($c = mysqli_fetch_assoc($res_cabs)) { $daftar_cabang[] = $c; }
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Ajukan Jabatan — LabaMetric</title>
  <link rel="stylesheet" href="../assets/css/style.css">
  <style>
    .status-pill { display:inline-flex;align-items:center;padding:3px 10px;border-radius:9999px;font-size:11px;font-weight:700; }
    .status-pill-pending  { background:#FAF0DF; color:#7C4A0E; }
    .status-pill-approved { background:#E9F4EF; color:#0B5E44; }
    .status-pill-rejected { background:#FBEDEC; color:#9E3129; }
  </style>
</head>
<body>
<div class="app-container">
  <?php include __DIR__ . '/../includes/sidebar.php'; ?>
  <div class="main-wrapper">
    <?php include __DIR__ . '/../includes/header.php'; ?>
    <main class="page-container">
      <?php include __DIR__ . '/../includes/flash.php'; ?>

      <div class="page-header">
        <div class="page-title-group">
          <h1>Ajukan Perubahan Jabatan</h1>
          <p>Jabatan Anda saat ini: <strong><?= htmlspecialchars($current_user['role']) ?></strong>. Ajukan perubahan jabatan kepada Owner perusahaan.</p>
        </div>
      </div>

      <div class="grid-2-col" style="gap: 24px; align-items: start;">
        <!-- Form Ajukan -->
        <div class="card">
          <div class="card-header">
            <h3 class="card-title">Form Permohonan Jabatan</h3>
          </div>
          <div class="card-body">
            <form method="POST" action="minta_jabatan.php">
              <div class="form-group">
                <label class="form-label">Jabatan yang Diminta <span class="required">*</span></label>
                <select name="role_diminta" class="form-control" required>
                  <option value="">— Pilih Jabatan —</option>
                  <?php foreach (ASSIGNABLE_ROLES as $r): ?>
                    <option value="<?= $r ?>" <?= $current_user['role'] === $r ? 'disabled' : '' ?>>
                      <?= $r ?> <?= $current_user['role'] === $r ? '(jabatan saat ini)' : '' ?>
                    </option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="form-group">
                <label class="form-label">Cabang yang Diminta</label>
                <select name="id_cabang_diminta" class="form-control">
                  <option value="">— Tidak spesifik —</option>
                  <?php foreach ($daftar_cabang as $dc): ?>
                    <option value="<?= $dc['id_cabang'] ?>"><?= htmlspecialchars($dc['nama_cabang']) ?></option>
                  <?php endforeach; ?>
                </select>
                <small style="color:var(--text-muted);font-size:11px;">Opsional. Pilih jika Anda mengajukan jabatan di cabang tertentu.</small>
              </div>
              <div class="form-group">
                <label class="form-label">Alasan Permohonan</label>
                <textarea name="alasan" class="form-control" rows="3" placeholder="Tuliskan alasan pengajuan jabatan..."></textarea>
              </div>
              <div style="display:flex;justify-content:flex-end;">
                <button type="submit" class="btn btn-primary">Kirim Permohonan</button>
              </div>
            </form>
          </div>
        </div>

        <!-- Riwayat Permohonan -->
        <div class="card">
          <div class="card-header">
            <h3 class="card-title">Riwayat Permohonan Saya</h3>
          </div>
          <div class="card-body no-padding">
            <?php if (mysqli_num_rows($res_hist) > 0): ?>
              <div class="table-responsive">
                <table class="data-table">
                  <thead>
                    <tr>
                      <th>Jabatan Diminta</th>
                      <th>Status</th>
                      <th>Diputuskan Oleh</th>
                      <th>Tanggal</th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php while ($h = mysqli_fetch_assoc($res_hist)): ?>
                      <?php
                        $pill_class = match($h['status']) {
                            'Approved' => 'status-pill-approved',
                            'Rejected' => 'status-pill-rejected',
                            default    => 'status-pill-pending',
                        };
                      ?>
                      <tr>
                        <td><strong><?= htmlspecialchars($h['role_diminta']) ?></strong><?= $h['cabang_diminta'] ? '<br><small style="color:var(--text-secondary);">' . htmlspecialchars($h['cabang_diminta']) . '</small>' : '' ?></td>
                        <td><span class="status-pill <?= $pill_class ?>"><?= $h['status'] ?></span></td>
                        <td style="font-size:12px;"><?= $h['nama_pemberi_keputusan'] ? htmlspecialchars($h['nama_pemberi_keputusan']) : '—' ?><?= $h['catatan_keputusan'] ? '<br><small style="color:var(--text-secondary);">' . htmlspecialchars($h['catatan_keputusan']) . '</small>' : '' ?></td>
                        <td style="font-size:11.5px;color:var(--text-secondary);"><?= date('d M Y', strtotime($h['created_at'])) ?></td>
                      </tr>
                    <?php endwhile; ?>
                  </tbody>
                </table>
              </div>
            <?php else: ?>
              <div class="empty-state" style="padding: 40px;">
                <h4>Belum ada riwayat</h4>
                <p>Anda belum pernah mengajukan permohonan jabatan.</p>
              </div>
            <?php endif; ?>
          </div>
        </div>
      </div>

    </main>
  </div>
</div>
<script src="../assets/js/main.js"></script>
</body>
</html>
