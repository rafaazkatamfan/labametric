<?php
// register.php — Pendaftaran Induk Perusahaan LabaMetric
// Mendaftarkan: 1 Perusahaan Induk + 1 Akun Owner Perusahaan
session_start();
require_once __DIR__ . '/../koneksi.php';
require_once __DIR__ . '/../includes/roles.php';

$error_msg = '';

if (isset($_POST['register'])) {
    $nama_perusahaan = trim($_POST['nama_perusahaan'] ?? '');
    $username        = strtolower(preg_replace('/[^a-zA-Z0-9_\.]/', '', trim($_POST['username'] ?? '')));
    $nama_lengkap    = $nama_perusahaan; // nama lengkap diisi dari nama perusahaan
    $password_raw    = $_POST['password'] ?? '';
    $email           = $username . '@local';

    // === VALIDASI ===
    if (empty($nama_perusahaan) || empty($username) || empty($password_raw)) {
        $error_msg = 'Semua kolom bertanda bintang (*) wajib diisi.';
    } elseif (strlen($username) < 3 || strlen($username) > 40) {
        $error_msg = 'Username minimal 3 karakter (hanya huruf, angka, titik, atau garis bawah).';
    } elseif (strlen($password_raw) < 6) {
        $error_msg = 'Kata sandi minimal 6 karakter.';
    } else {
        // Cek username duplikat
        $stmt_chk = mysqli_prepare($koneksi, "SELECT id_users FROM users WHERE username = ?");
        mysqli_stmt_bind_param($stmt_chk, "s", $username);
        mysqli_stmt_execute($stmt_chk);
        mysqli_stmt_store_result($stmt_chk);
        $dup_user = mysqli_stmt_num_rows($stmt_chk) > 0;
        mysqli_stmt_close($stmt_chk);

        if ($dup_user) {
            $error_msg = 'Username sudah digunakan. Silakan pilih username lain.';
        } else {
            $password_hash = password_hash($password_raw, PASSWORD_DEFAULT);
            mysqli_begin_transaction($koneksi);

            try {
                // 1. Buat Perusahaan Induk
                $ins_prs = mysqli_prepare($koneksi, "INSERT INTO perusahaan (nama_perusahaan, email, status) VALUES (?, ?, 'Aktif')");
                mysqli_stmt_bind_param($ins_prs, "ss", $nama_perusahaan, $email);
                if (!mysqli_stmt_execute($ins_prs)) throw new Exception("Gagal membuat perusahaan.");
                $id_perusahaan = (int)mysqli_insert_id($koneksi);
                mysqli_stmt_close($ins_prs);

                // 2. Buat Cabang Pusat (representasi induk perusahaan)
                $lokasi_pusat = 'Kantor Pusat';
                $ins_cab = mysqli_prepare($koneksi, "INSERT INTO cabang (id_perusahaan, nama_cabang, nama_usaha, lokasi, status) VALUES (?, ?, ?, ?, 'Aktif')");
                mysqli_stmt_bind_param($ins_cab, "isss", $id_perusahaan, $nama_perusahaan, $nama_perusahaan, $lokasi_pusat);
                if (!mysqli_stmt_execute($ins_cab)) throw new Exception("Gagal membuat cabang pusat.");
                $id_cabang_pusat = (int)mysqli_insert_id($koneksi);
                mysqli_stmt_close($ins_cab);

                // 3. Buat Akun Owner Perusahaan
                $role = ROLE_OWNER;
                $ins_usr = mysqli_prepare($koneksi, "INSERT INTO users (id_perusahaan, id_cabang, nama_lengkap, username, email, password, role, status) VALUES (?, ?, ?, ?, ?, ?, ?, 'Aktif')");
                mysqli_stmt_bind_param($ins_usr, "iisssss", $id_perusahaan, $id_cabang_pusat, $nama_lengkap, $username, $email, $password_hash, $role);
                if (!mysqli_stmt_execute($ins_usr)) throw new Exception("Gagal membuat akun pengguna.");
                $id_owner = (int)mysqli_insert_id($koneksi);
                mysqli_stmt_close($ins_usr);

                // 4. Buat Keanggotaan di tabel `company_users`
                $ins_cu = mysqli_prepare($koneksi, "INSERT INTO company_users (id_perusahaan, id_users, role, id_cabang, status) VALUES (?, ?, ?, ?, 'Aktif')");
                mysqli_stmt_bind_param($ins_cu, "iisi", $id_perusahaan, $id_owner, $role, $id_cabang_pusat);
                if (!mysqli_stmt_execute($ins_cu)) throw new Exception("Gagal mencatat keanggotaan perusahaan.");
                mysqli_stmt_close($ins_cu);

                // 5. Catat penugasan cabang pusat di user_branch_assignments
                $ins_as = mysqli_prepare($koneksi, "INSERT INTO user_branch_assignments (id_users, id_cabang) VALUES (?, ?)");
                mysqli_stmt_bind_param($ins_as, "ii", $id_owner, $id_cabang_pusat);
                mysqli_stmt_execute($ins_as);
                mysqli_stmt_close($ins_as);

                // 6. Buat profil pengaturan default untuk perusahaan baru
                $ins_set = mysqli_prepare($koneksi, "INSERT INTO pengaturan (id_perusahaan, nama_bisnis, tagline, email_kontak) VALUES (?, ?, 'Kelola usaha, tahu ke mana uang pergi.', ?)");
                mysqli_stmt_bind_param($ins_set, "iss", $id_perusahaan, $nama_perusahaan, $email);
                mysqli_stmt_execute($ins_set);
                mysqli_stmt_close($ins_set);

                // 7. Audit log pendaftaran
                $u_ctx = ['id_perusahaan' => $id_perusahaan, 'id_users' => $id_owner, 'username' => $username];
                logAudit($koneksi, 'company.register', 'perusahaan', $id_perusahaan, "Pendaftaran perusahaan baru '$nama_perusahaan'", $u_ctx);

                mysqli_commit($koneksi);
                setFlash('success', 'Perusahaan berhasil didaftarkan! Silakan masuk ke akun Owner Anda.');
                header('Location: login.php');
                exit;

            } catch (Exception $e) {
                mysqli_rollback($koneksi);
                $error_msg = $e->getMessage();
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="color-scheme" content="light">
  <title>Daftar — LabaMetric</title>

  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link rel="stylesheet" href="../assets/css/style.css">
  <link rel="stylesheet" href="../assets/css/auth.css">
</head>
<body class="auth-page">
<div class="auth-stage">
  <div class="auth-panel">

    <!-- Panel kiri: ilustrasi (direkreasi dengan CSS, bukan gambar) -->
    <aside class="auth-showcase" aria-hidden="true">
      <span class="showcase-orb showcase-orb--top"></span>
      <span class="showcase-orb showcase-orb--bottom"></span>

      <div class="showcase-stack">
        <div class="showcase-app">
          <div class="app-top">
            <span class="app-pill">Pemula</span>
            <span class="app-mini-tag"></span>
            <div class="app-bars"><i></i><i></i><i></i><i></i></div>
          </div>
          <div class="app-body">
            <div class="app-eyebrow">by labametric</div>
            <div class="app-title">Kelola keuangan dari dasar</div>
            <div class="app-meta">17 modul &nbsp;•&nbsp; 2 jam &nbsp;•&nbsp; 59 komentar</div>
          </div>
        </div>

        <div class="showcase-metric">
          <div class="metric-head">
            <span class="metric-label">Total Laba</span>
            <span class="metric-date">Jul '26</span>
          </div>
          <div class="metric-row">
            <span class="metric-value">Rp120.290</span>
            <span class="metric-badge">+12,5%</span>
          </div>
          <div class="metric-bar"></div>
        </div>

        <div class="showcase-lesson">
          <span class="lesson-pill">Menengah</span>
          <div class="lesson-canvas">
            <div class="lc-row"></div>
            <div class="lc-row lc-row--short"></div>
            <div class="lc-block"></div>
            <div class="lc-line"><i></i><i></i><i></i></div>
          </div>
        </div>

        <div class="showcase-rating">
          <div class="rating-label">Pengguna Puas</div>
          <div class="rating-score">4,9 (240 ulasan)</div>
          <div class="rating-avatars">
            <span>R</span><span>A</span><span>F</span><span>D</span><span>M</span>
            <span class="rating-more">2K+</span>
          </div>
        </div>
      </div>
    </aside>

    <!-- Panel kanan: formulir pendaftaran -->
    <section class="auth-pane">
      <div class="auth-pane-inner">
        <div class="auth-wordmark">LabaMetric</div>
        <p class="auth-kicker">Buat akun Owner baru</p>
        <h1 class="auth-headline"><span>Welcome to</span><span>LabaMetric</span></h1>

        <?php if (!empty($error_msg)): ?>
          <div class="auth-alert auth-alert-danger" role="alert">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="8" x2="12" y2="12"></line><line x1="12" y1="16" x2="12.01" y2="16"></line></svg>
            <span><?= htmlspecialchars($error_msg) ?></span>
          </div>
        <?php endif; ?>

        <form method="POST" action="" class="auth-form" id="registerForm">
          <?= csrfField() ?>
          <!-- Penanda submit: tombol sengaja tanpa name karena di-disable saat submit -->
          <input type="hidden" name="register" value="1">

          <div class="field">
            <label for="nama_perusahaan" class="field-label">Nama perusahaan <span class="required">*</span></label>
            <input type="text" id="nama_perusahaan" name="nama_perusahaan" class="field-input"
              placeholder="PT Maju Jaya"
              required autocomplete="organization"
              value="<?= htmlspecialchars($_POST['nama_perusahaan'] ?? '') ?>">
          </div>

          <div class="field">
            <label for="username" class="field-label">Username <span class="required">*</span></label>
            <input type="text" id="username" name="username" class="field-input"
              placeholder="tokoku"
              required autocomplete="username"
              value="<?= htmlspecialchars($_POST['username'] ?? '') ?>">
          </div>

          <div class="field field-wrap">
            <label for="password" class="field-label">Kata sandi <span class="required">*</span></label>
            <input type="password" id="password" name="password" class="field-input"
              placeholder="Minimal 6 karakter" minlength="6" required autocomplete="new-password">
            <button type="button" class="password-eye" aria-label="Tampilkan kata sandi" onclick="togglePassword('password', this)">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>
            </button>
          </div>

          <button type="submit" class="auth-submit" id="registerBtn">
            <span class="btn-label">Daftar</span>
          </button>

          <p class="auth-bottom-note">Sudah punya akun? <a href="login.php">Masuk</a></p>
        </form>
      </div>
    </section>

  </div>
</div>
<script>
  function togglePassword(id, btn) {
    const input = document.getElementById(id);
    const isPassword = input.type === 'password';
    input.type = isPassword ? 'text' : 'password';
    btn.setAttribute('aria-label', isPassword ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi');
  }

  const registerForm = document.getElementById('registerForm');
  const registerBtn = document.getElementById('registerBtn');
  if (registerForm && registerBtn) {
    registerForm.addEventListener('submit', function () {
      registerBtn.disabled = true;
      registerBtn.querySelector('.btn-label').textContent = 'Memproses...';
      registerBtn.insertAdjacentHTML('afterbegin', '<span class="btn-loader"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"></circle><path d="M12 6v6l4 2"></path></svg></span>');
    });
  }
</script>
</body>
</html>
