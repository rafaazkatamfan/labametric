<?php
// profil.php - User Profile & Password Change
require_once __DIR__ . '/../auth_check.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nama_lengkap = cleanInput($_POST['nama_lengkap'] ?? '');
    $pass_lama    = $_POST['pass_lama'] ?? '';
    $pass_baru    = $_POST['pass_baru'] ?? '';
    $pass_konfirm = $_POST['pass_konfirm'] ?? '';

    if (empty($nama_lengkap)) {
        setFlash('error', 'Nama lengkap tidak boleh kosong.');
    } else {
        // If password update requested
        if (!empty($pass_lama) || !empty($pass_baru)) {
            // Verify current password
            $stmt_chk = mysqli_prepare($koneksi, "SELECT password FROM users WHERE id_users = ?");
            mysqli_stmt_bind_param($stmt_chk, "i", $current_user_id);
            mysqli_stmt_execute($stmt_chk);
            $res_chk = mysqli_stmt_get_result($stmt_chk);
            $curr_hash = mysqli_fetch_assoc($res_chk)['password'];
            mysqli_stmt_close($stmt_chk);

            if (!password_verify($pass_lama, $curr_hash)) {
                setFlash('error', 'Kata sandi saat ini yang Anda masukkan salah.');
            } elseif (strlen($pass_baru) < 6) {
                setFlash('error', 'Kata sandi baru minimal harus 6 karakter.');
            } elseif ($pass_baru !== $pass_konfirm) {
                setFlash('error', 'Konfirmasi kata sandi baru tidak cocok.');
            } else {
                $new_hash = password_hash($pass_baru, PASSWORD_DEFAULT);
                $stmt_up = mysqli_prepare($koneksi, "UPDATE users SET nama_lengkap = ?, password = ? WHERE id_users = ?");
                mysqli_stmt_bind_param($stmt_up, "ssi", $nama_lengkap, $new_hash, $current_user_id);
                mysqli_stmt_execute($stmt_up);
                mysqli_stmt_close($stmt_up);
                setFlash('success', 'Profil dan kata sandi Anda berhasil diperbarui.');
            }
        } else {
            // Update name only
            $stmt_up = mysqli_prepare($koneksi, "UPDATE users SET nama_lengkap = ? WHERE id_users = ?");
            mysqli_stmt_bind_param($stmt_up, "si", $nama_lengkap, $current_user_id);
            mysqli_stmt_execute($stmt_up);
            mysqli_stmt_close($stmt_up);
            setFlash('success', 'Profil Anda berhasil diperbarui.');
        }
    }
    header('Location: profil.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Profil Saya — LabaMetric</title>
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

      <div class="page-header">
        <div class="page-title-group">
          <h1>Profil Saya</h1>
          <p>Informasi akun dan keamanan kata sandi Anda.</p>
        </div>
      </div>

      <div style="max-width: 640px;">
        <div class="card">
          <div class="card-header">
            <div class="card-title-group">
              <h2>Perbarui Informasi Akun</h2>
              <p>Username: @<?= htmlspecialchars($current_user['username']) ?></p>
            </div>
            <span class="badge badge-blue"><?= htmlspecialchars(getRoleLabel($current_user['role'])) ?></span>
          </div>
          <form method="POST" action="profil.php" class="card-body">
            
            <div class="form-group">
              <label class="form-label" for="profNama">Nama Lengkap <span class="required">*</span></label>
              <input type="text" name="nama_lengkap" id="profNama" class="form-control" value="<?= htmlspecialchars($current_user['nama_lengkap']) ?>" required>
            </div>

            <div class="form-group">
              <label class="form-label">Username</label>
              <input type="text" class="form-control" value="<?= htmlspecialchars($current_user['username']) ?>" disabled style="background-color: var(--bg-surface-subtle);">
              <small style="font-size: 11px; color: var(--text-muted);">Username tidak dapat diubah secara langsung.</small>
            </div>

            <div class="form-group">
              <label class="form-label">Toko</label>
              <input type="text" class="form-control" value="<?= htmlspecialchars($primary_store_name ?? $current_user['nama_cabang'] ?? 'Toko Utama') ?>" disabled style="background-color: var(--bg-surface-subtle);">
            </div>

            <hr style="border: 0; border-top: 1px solid var(--border-subtle); margin: 20px 0;">

            <div style="font-size: 13.5px; font-weight: 700; color: var(--text-dark); margin-bottom: 12px;">
              Ganti Kata Sandi (Opsional)
            </div>

            <div class="form-group">
              <label class="form-label" for="passLama">Kata Sandi Saat Ini</label>
              <input type="password" name="pass_lama" id="passLama" class="form-control" placeholder="Masukkan kata sandi lama">
            </div>

            <div class="form-group">
              <label class="form-label" for="passBaru">Kata Sandi Baru</label>
              <input type="password" name="pass_baru" id="passBaru" class="form-control" placeholder="Minimal 6 karakter">
            </div>

            <div class="form-group">
              <label class="form-label" for="passKonfirm">Ulangi Kata Sandi Baru</label>
              <input type="password" name="pass_konfirm" id="passKonfirm" class="form-control" placeholder="Ketik ulang kata sandi baru">
            </div>

            <div style="margin-top: 20px; display: flex; justify-content: flex-end;">
              <button type="submit" class="btn btn-primary">Simpan Perubahan</button>
            </div>

          </form>
        </div>
      </div>

    </main>
  </div>
</div>

<script src="../assets/js/main.js"></script>
</body>
</html>
