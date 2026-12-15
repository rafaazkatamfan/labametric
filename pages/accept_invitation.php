<?php
// accept_invitation.php — Alur Penerimaan Undangan Anggota Perusahaan LabaMetric
session_start();
require_once __DIR__ . '/../koneksi.php';
require_once __DIR__ . '/../includes/roles.php';

$raw_token = trim($_GET['token'] ?? ($_POST['token'] ?? ''));
$error_state = null;
$invitation  = null;
$company     = null;
$inviter     = null;
$target_cabang = null;

if (empty($raw_token)) {
    $error_state = 'Token undangan tidak disertakan atau tautan tidak lengkap.';
} else {
    // Cari undangan berdasarkan SHA-256 hash
    $token_hash = hash('sha256', $raw_token);
    $stmt_inv = mysqli_prepare($koneksi, "
        SELECT i.*, p.nama_perusahaan, p.status AS status_perusahaan,
               u.nama_lengkap AS nama_pengundang, u.username AS username_pengundang
        FROM invitations i
        INNER JOIN perusahaan p ON i.id_perusahaan = p.id_perusahaan
        LEFT JOIN users u ON i.invited_by = u.id_users
        WHERE i.token_hash = ?
        LIMIT 1
    ");
    mysqli_stmt_bind_param($stmt_inv, "s", $token_hash);
    mysqli_stmt_execute($stmt_inv);
    $res_inv = mysqli_stmt_get_result($stmt_inv);
    $invitation = mysqli_fetch_assoc($res_inv);
    mysqli_stmt_close($stmt_inv);

    if (!$invitation) {
        $error_state = 'Tautan undangan tidak valid atau tidak ditemukan dalam sistem.';
    } elseif ($invitation['status_perusahaan'] === 'Nonaktif') {
        $error_state = 'Perusahaan pengundang saat ini sedang tidak aktif.';
    } elseif ($invitation['status'] === 'Accepted') {
        $error_state = 'Undangan ini sudah pernah diterima sebelumnya.';
    } elseif ($invitation['status'] === 'Revoked') {
        $error_state = 'Undangan ini telah dibatalkan oleh pihak pengundang.';
    } elseif (strtotime($invitation['expires_at']) < time() || $invitation['status'] === 'Expired') {
        // Tandai sebagai Expired jika belum
        if ($invitation['status'] !== 'Expired') {
            mysqli_query($koneksi, "UPDATE invitations SET status = 'Expired' WHERE id_invitation = " . (int)$invitation['id_invitation']);
        }
        $error_state = 'Undangan ini telah kedaluwarsa. Silakan hubungi Owner perusahaan untuk meminta undangan baru.';
    } else {
        // Ambil info cabang jika ditugaskan
        if (!empty($invitation['id_cabang'])) {
            $cid = (int)$invitation['id_cabang'];
            $rc = mysqli_query($koneksi, "SELECT nama_cabang, lokasi FROM cabang WHERE id_cabang = $cid");
            $target_cabang = mysqli_fetch_assoc($rc);
        }
    }
}

// ─── ACTION: Tolak Undangan ───────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_reject_invitation']) && !$error_state && $invitation) {
    if (!validateCsrfToken($_POST['csrf_token'] ?? '')) {
        $error_state = 'Token keamanan tidak valid.';
    } else {
        $stmt_rej = mysqli_prepare($koneksi, "UPDATE invitations SET status = 'Revoked' WHERE id_invitation = ?");
        $inv_id = (int)$invitation['id_invitation'];
        mysqli_stmt_bind_param($stmt_rej, "i", $inv_id);
        mysqli_stmt_execute($stmt_rej);
        mysqli_stmt_close($stmt_rej);

        setFlash('info', 'Anda telah menolak undangan tersebut.');
        header('Location: login.php');
        exit;
    }
}

// ─── ACTION: Terima Undangan (Bagi Pengguna yang Sudah Login) ──────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_accept_invitation']) && !$error_state && $invitation) {
    if (!validateCsrfToken($_POST['csrf_token'] ?? '')) {
        $error_state = 'Token keamanan tidak valid.';
    } elseif (!isset($_SESSION['id_users'])) {
        $error_state = 'Silakan masuk ke akun Anda terlebih dahulu untuk menerima undangan.';
    } else {
        $current_user_id = (int)$_SESSION['id_users'];
        
        // Ambil info email user login
        $r_u = mysqli_query($koneksi, "SELECT id_users, email, username FROM users WHERE id_users = $current_user_id");
        $logged_user = mysqli_fetch_assoc($r_u);

        // Verifikasi kesesuaian email
        if (!$logged_user || strtolower($logged_user['email']) !== strtolower($invitation['email'])) {
            $error_state = "Akun yang sedang login ({$logged_user['email']}) tidak sesuai dengan email penerima undangan ({$invitation['email']}).";
        } else {
            // PROSES PENERIMAAN UNDANGAN (Transaction-safe)
            mysqli_begin_transaction($koneksi);
            try {
                $pid   = (int)$invitation['id_perusahaan'];
                $role  = normalizeRole($invitation['role']);
                $cid   = !empty($invitation['id_cabang']) ? (int)$invitation['id_cabang'] : null;
                $invid = (int)$invitation['id_invitation'];

                // 1. Update status undangan menjadi Accepted
                $up_inv = mysqli_prepare($koneksi, "UPDATE invitations SET status = 'Accepted', accepted_at = NOW() WHERE id_invitation = ?");
                mysqli_stmt_bind_param($up_inv, "i", $invid);
                if (!mysqli_stmt_execute($up_inv)) throw new Exception("Gagal memperbarui status undangan.");
                mysqli_stmt_close($up_inv);

                // 2. Hubungkan akun ke perusahaan di tabel `company_users`
                $ins_cu = mysqli_prepare($koneksi, "
                    INSERT INTO company_users (id_perusahaan, id_users, role, id_cabang, status)
                    VALUES (?, ?, ?, ?, 'Aktif')
                    ON DUPLICATE KEY UPDATE role = VALUES(role), id_cabang = VALUES(id_cabang), status = 'Aktif'
                ");
                mysqli_stmt_bind_param($ins_cu, "iisi", $pid, $current_user_id, $role, $cid);
                if (!mysqli_stmt_execute($ins_cu)) throw new Exception("Gagal mendaftarkan keanggotaan perusahaan.");
                mysqli_stmt_close($ins_cu);

                // 3. Catat penugasan cabang di user_branch_assignments jika cabang ditentukan
                if ($cid) {
                    $ins_uba = mysqli_prepare($koneksi, "
                        INSERT INTO user_branch_assignments (id_users, id_cabang)
                        VALUES (?, ?)
                        ON DUPLICATE KEY UPDATE id_cabang = VALUES(id_cabang)
                    ");
                    mysqli_stmt_bind_param($ins_uba, "ii", $current_user_id, $cid);
                    mysqli_stmt_execute($ins_uba);
                    mysqli_stmt_close($ins_uba);
                }

                // 4. Set konteks aktif sesi ke perusahaan yang baru diikuti
                $_SESSION['id_perusahaan'] = $pid;
                $_SESSION['role']          = $role;
                $_SESSION['id_cabang']     = $cid;

                // Sync ke tabel `users` untuk konsistensi query legacy
                $up_u = mysqli_prepare($koneksi, "UPDATE users SET id_perusahaan = ?, role = ?, id_cabang = ? WHERE id_users = ?");
                mysqli_stmt_bind_param($up_u, "isii", $pid, $role, $cid, $current_user_id);
                mysqli_stmt_execute($up_u);
                mysqli_stmt_close($up_u);

                // 5. Catat audit log
                logAudit($koneksi, 'invitation.accept', 'invitations', $invid, "Menerima undangan ke perusahaan {$invitation['nama_perusahaan']} sebagai $role", [
                    'id_perusahaan' => $pid,
                    'id_users'      => $current_user_id,
                    'username'      => $logged_user['username']
                ]);

                mysqli_commit($koneksi);
                setFlash('success', "Selamat datang di {$invitation['nama_perusahaan']}! Anda telah resmi bergabung sebagai " . getRoleLabel($role) . ".");
                header('Location: dashboard.php');
                exit;

            } catch (Exception $e) {
                mysqli_rollback($koneksi);
                $error_state = "Terjadi kesalahan saat menerima undangan: " . $e->getMessage();
            }
        }
    }
}

// ─── ACTION: Registrasi Akun Baru Sekaligus Terima Undangan ────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_register_and_accept']) && !$error_state && $invitation) {
    if (!validateCsrfToken($_POST['csrf_token'] ?? '')) {
        $error_state = 'Token keamanan tidak valid.';
    } else {
        $nama_lengkap = trim($_POST['nama_lengkap'] ?? '');
        $username     = trim($_POST['username'] ?? '');
        $password_raw = $_POST['password'] ?? '';
        $konfirmasi   = $_POST['confirm_password'] ?? '';
        $email        = strtolower(trim($invitation['email']));

        if (empty($nama_lengkap) || empty($username) || empty($password_raw)) {
            $error_state = 'Semua kolom wajib diisi.';
        } elseif (strlen($password_raw) < 6) {
            $error_state = 'Kata sandi minimal 6 karakter.';
        } elseif ($password_raw !== $konfirmasi) {
            $error_state = 'Konfirmasi kata sandi tidak cocok.';
        } else {
            // Cek duplikat username
            $chk_u = mysqli_prepare($koneksi, "SELECT id_users FROM users WHERE username = ?");
            mysqli_stmt_bind_param($chk_u, "s", $username);
            mysqli_stmt_execute($chk_u);
            mysqli_stmt_store_result($chk_u);
            $dup_u = mysqli_stmt_num_rows($chk_u) > 0;
            mysqli_stmt_close($chk_u);

            if ($dup_u) {
                $error_state = "Username '$username' sudah digunakan. Silakan pilih username lain.";
            } else {
                $password_hash = password_hash($password_raw, PASSWORD_DEFAULT);
                mysqli_begin_transaction($koneksi);

                try {
                    $pid   = (int)$invitation['id_perusahaan'];
                    $role  = normalizeRole($invitation['role']);
                    $cid   = !empty($invitation['id_cabang']) ? (int)$invitation['id_cabang'] : null;
                    $invid = (int)$invitation['id_invitation'];

                    // 1. Buat Akun Pengguna Baru
                    $ins_user = mysqli_prepare($koneksi, "
                        INSERT INTO users (id_perusahaan, id_cabang, nama_lengkap, username, email, password, role, status)
                        VALUES (?, ?, ?, ?, ?, ?, ?, 'Aktif')
                    ");
                    mysqli_stmt_bind_param($ins_user, "iisssss", $pid, $cid, $nama_lengkap, $username, $email, $password_hash, $role);
                    if (!mysqli_stmt_execute($ins_user)) throw new Exception("Gagal membuat akun pengguna.");
                    $new_user_id = (int)mysqli_insert_id($koneksi);
                    mysqli_stmt_close($ins_user);

                    // 2. Hubungkan ke perusahaan di `company_users`
                    $ins_cu = mysqli_prepare($koneksi, "
                        INSERT INTO company_users (id_perusahaan, id_users, role, id_cabang, status)
                        VALUES (?, ?, ?, ?, 'Aktif')
                    ");
                    mysqli_stmt_bind_param($ins_cu, "iisi", $pid, $new_user_id, $role, $cid);
                    if (!mysqli_stmt_execute($ins_cu)) throw new Exception("Gagal mendaftarkan keanggotaan.");
                    mysqli_stmt_close($ins_cu);

                    // 3. Catat penugasan cabang
                    if ($cid) {
                        $ins_as = mysqli_prepare($koneksi, "INSERT INTO user_branch_assignments (id_users, id_cabang) VALUES (?, ?)");
                        mysqli_stmt_bind_param($ins_as, "ii", $new_user_id, $cid);
                        mysqli_stmt_execute($ins_as);
                        mysqli_stmt_close($ins_as);
                    }

                    // 4. Update status undangan menjadi Accepted
                    $up_inv = mysqli_prepare($koneksi, "UPDATE invitations SET status = 'Accepted', accepted_at = NOW() WHERE id_invitation = ?");
                    mysqli_stmt_bind_param($up_inv, "i", $invid);
                    if (!mysqli_stmt_execute($up_inv)) throw new Exception("Gagal memperbarui status undangan.");
                    mysqli_stmt_close($up_inv);

                    // 5. Inisialisasi sesi login otomatis
                    session_regenerate_id(true);
                    $_SESSION['id_users']      = $new_user_id;
                    $_SESSION['username']      = $username;
                    $_SESSION['email']         = $email;
                    $_SESSION['id_perusahaan'] = $pid;
                    $_SESSION['role']          = $role;
                    $_SESSION['id_cabang']     = $cid;

                    logAudit($koneksi, 'invitation.register_accept', 'invitations', $invid, "Membuat akun dan menerima undangan ke {$invitation['nama_perusahaan']} sebagai $role", [
                        'id_perusahaan' => $pid,
                        'id_users'      => $new_user_id,
                        'username'      => $username
                    ]);

                    mysqli_commit($koneksi);
                    setFlash('success', "Akun Anda berhasil dibuat! Selamat bergabung di {$invitation['nama_perusahaan']}.");
                    header('Location: dashboard.php');
                    exit;

                } catch (Exception $e) {
                    mysqli_rollback($koneksi);
                    $error_state = "Terjadi kesalahan saat membuat akun: " . $e->getMessage();
                }
            }
        }
    }
}

// ─── Cek Kondisi Autentikasi Pengguna Saat Ini ────────────────────────────────
$is_logged_in = isset($_SESSION['id_users']) && !empty($_SESSION['id_users']);
$logged_user_info = null;
$account_exists_for_email = false;

if ($invitation && !$error_state) {
    // Cek apakah email undangan sudah punya akun terdaftar di sistem
    $stmt_exist = mysqli_prepare($koneksi, "SELECT id_users, username, nama_lengkap, email FROM users WHERE email = ? LIMIT 1");
    mysqli_stmt_bind_param($stmt_exist, "s", $invitation['email']);
    mysqli_stmt_execute($stmt_exist);
    $res_exist = mysqli_stmt_get_result($stmt_exist);
    $account_exists_for_email = mysqli_fetch_assoc($res_exist);
    mysqli_stmt_close($stmt_exist);

    if ($is_logged_in) {
        $stmt_cur = mysqli_prepare($koneksi, "SELECT id_users, username, nama_lengkap, email FROM users WHERE id_users = ?");
        mysqli_stmt_bind_param($stmt_cur, "i", $_SESSION['id_users']);
        mysqli_stmt_execute($stmt_cur);
        $logged_user_info = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_cur));
        mysqli_stmt_close($stmt_cur);
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Penerimaan Undangan Anggota — LabaMetric</title>
  
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  
  <style>
    :root {
      --primary: #1E3A5F;
      --primary-hover: #163049;
      --primary-light: #EDF1F6;
      --bg-page: #FAF8F5;
      --text-dark: #1E1B18;
      --text-body: #3E3830;
      --text-muted: #625B51;
      --border-line: #E6E1DA;
    }

    * { margin: 0; padding: 0; box-sizing: border-box; font-family: 'Plus Jakarta Sans', sans-serif; }
    body {
      background-color: var(--bg-page);
      color: var(--text-dark);
      min-height: 100vh;
      display: flex;
      flex-direction: column;
      align-items: center;
      justify-content: center;
      padding: 32px 16px;
      -webkit-font-smoothing: antialiased;
    }

    .invite-container {
      width: 100%;
      max-width: 540px;
    }

    .brand-header {
      text-align: center;
      margin-bottom: 24px;
    }

    .brand-logo-pill {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      width: 44px;
      height: 44px;
      background: #1E3A5F;
      color: #FFFFFF;
      font-weight: 800;
      font-size: 18px;
      border-radius: 12px;
      box-shadow: 0 4px 12px rgba(30, 64, 175, 0.25);
      margin-bottom: 12px;
    }

    .main-card {
      background: #FFFFFF;
      border: 1px solid var(--border-line);
      border-radius: 16px;
      padding: 32px;
      box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.05);
    }

    .summary-box {
      background: #F1EEE9;
      border-radius: 10px;
      padding: 18px 20px;
      margin: 20px 0 24px;
      border-left: 4px solid #1E3A5F;
    }

    .summary-row {
      display: flex;
      justify-content: space-between;
      padding: 6px 0;
      font-size: 13px;
    }

    .summary-label { color: var(--text-muted); }
    .summary-value { color: var(--text-dark); font-weight: 600; text-align: right; }

    .btn-action {
      display: inline-block;
      width: 100%;
      padding: 12px 20px;
      border-radius: 8px;
      font-size: 14px;
      font-weight: 600;
      text-align: center;
      cursor: pointer;
      border: none;
      transition: all 0.15s ease;
      text-decoration: none;
    }

    .btn-primary { background: #1E3A5F; color: #FFFFFF; }
    .btn-primary:hover { background: #163049; }

    .btn-secondary { background: #F1EEE9; color: #5A5348; border: 1px solid #D3CCC2; margin-top: 10px; }
    .btn-secondary:hover { background: #E6E1DA; }

    .field-group { margin-bottom: 16px; text-align: left; }
    .field-label { display: block; font-size: 13px; font-weight: 600; color: #3E3830; margin-bottom: 6px; }
    .field-input {
      width: 100%;
      padding: 10px 14px;
      border-radius: 8px;
      border: 1px solid #D3CCC2;
      font-size: 14px;
      color: #1E1B18;
      outline: none;
      transition: border-color 0.15s;
    }
    .field-input:focus { border-color: #1E3A5F; box-shadow: 0 0 0 3px rgba(30, 58, 95, 0.12); }
    .field-input:disabled { background: #FAF8F5; color: #625B51; cursor: not-allowed; }

    .error-banner {
      background: #FBEDEC;
      color: #C33B3B;
      border: 1px solid #EDC6C3;
      border-radius: 8px;
      padding: 14px 16px;
      font-size: 13px;
      margin-bottom: 20px;
      line-height: 1.5;
    }

    .warning-banner {
      background: #FAF0DF;
      color: #8F5A12;
      border: 1px solid #E8CFA6;
      border-radius: 8px;
      padding: 14px 16px;
      font-size: 13px;
      margin-bottom: 20px;
      line-height: 1.5;
    }
  </style>
</head>
<body>

<div class="invite-container">
  <div class="brand-header">
    <div class="brand-logo-pill">LM</div>
    <h1 style="font-size: 22px; font-weight: 800; color: #1E1B18;">Undangan Anggota LabaMetric</h1>
    <p style="font-size: 13px; color: #625B51; margin-top: 4px;">Bergabung ke sistem keuangan & operasional perusahaan</p>
  </div>

  <div class="main-card">
    <?php if ($error_state): ?>
      <div class="error-banner">
        <strong>Pemberitahuan:</strong><br>
        <?= htmlspecialchars($error_state) ?>
      </div>
      <div style="text-align: center; margin-top: 20px;">
        <a href="login.php" class="btn-action btn-primary">Kembali ke Halaman Masuk</a>
      </div>

    <?php elseif ($invitation): 
      $display_branch = $target_cabang ? $target_cabang['nama_cabang'] : 'Toko Utama';
      $role_badge = getRoleBadgeClass($invitation['role']);
    ?>

      <div style="text-align: center;">
        <h2 style="font-size: 18px; font-weight: 700; color: #1E1B18;">Undangan Bergabung</h2>
        <p style="font-size: 13px; color: #625B51; margin-top: 4px;">
          Anda diundang oleh <strong><?= htmlspecialchars($invitation['nama_pengundang'] ?: 'Owner') ?></strong>
        </p>
      </div>

      <div class="summary-box">
        <div class="summary-row">
          <span class="summary-label">Perusahaan</span>
          <span class="summary-value" style="color: #1E3A5F;"><?= htmlspecialchars($invitation['nama_perusahaan']) ?></span>
        </div>
        <div class="summary-row">
          <span class="summary-label">Hak Akses</span>
          <span class="summary-value"><?= htmlspecialchars(getRoleLabel($invitation['role'])) ?></span>
        </div>
        <div class="summary-row">
          <span class="summary-label">Toko</span>
          <span class="summary-value"><?= htmlspecialchars($display_branch) ?></span>
        </div>
        <div class="summary-row">
          <span class="summary-label">Email Tujuan</span>
          <span class="summary-value"><?= htmlspecialchars($invitation['email']) ?></span>
        </div>
        <div class="summary-row">
          <span class="summary-label">Berlaku Sampai</span>
          <span class="summary-value" style="color: #9A5A05;"><?= date('d M Y, H:i', strtotime($invitation['expires_at'])) ?> WIB</span>
        </div>
      </div>

      <?php if ($is_logged_in): ?>
        <?php if (strtolower($logged_user_info['email'] ?? '') === strtolower($invitation['email'])): ?>
          <!-- SKENARIO 1: Pengguna sudah login dengan email yang sesuai -->
          <div style="background: #E9F4EF; border: 1px solid #B7DCCB; color: #0E7A57; border-radius: 8px; padding: 12px 16px; font-size: 13px; margin-bottom: 20px;">
            Terverifikasi: Anda sedang masuk sebagai <strong><?= htmlspecialchars($logged_user_info['nama_lengkap']) ?></strong> (<?= htmlspecialchars($logged_user_info['email']) ?>).
          </div>

          <form method="POST" action="">
            <?= csrfField() ?>
            <input type="hidden" name="token" value="<?= htmlspecialchars($raw_token) ?>">
            <input type="hidden" name="action_accept_invitation" value="1">
            <button type="submit" class="btn-action btn-primary" style="font-size: 15px; padding: 14px;">
              Terima Undangan & Masuk Dashboard
            </button>
          </form>

          <form method="POST" action="" onsubmit="return confirm('Apakah Anda yakin ingin menolak undangan ini?');">
            <?= csrfField() ?>
            <input type="hidden" name="token" value="<?= htmlspecialchars($raw_token) ?>">
            <input type="hidden" name="action_reject_invitation" value="1">
            <button type="submit" class="btn-action btn-secondary">
              Tolak Undangan
            </button>
          </form>

        <?php else: ?>
          <!-- SKENARIO 2: Pengguna login dengan email berbeda -->
          <div class="warning-banner">
            Anda sedang masuk dengan akun <strong><?= htmlspecialchars($logged_user_info['email']) ?></strong>.
            Undangan ini secara khusus ditujukan untuk <strong><?= htmlspecialchars($invitation['email']) ?></strong>.<br><br>
            Silakan keluar terlebih dahulu agar dapat menerima undangan dengan akun yang sesuai.
          </div>
          <a href="logout.php" class="btn-action btn-primary">Keluar & Beralih Akun</a>
        <?php endif; ?>

      <?php else: ?>
        <!-- PENGGUNA BELUM LOGIN -->
        <?php if ($account_exists_for_email): ?>
          <!-- SKENARIO 3: Akun dengan email tersebut sudah terdaftar, minta login -->
          <div style="background: #EDF1F6; border: 1px solid #C8D3E1; color: #1E3A5F; border-radius: 8px; padding: 14px 16px; font-size: 13px; margin-bottom: 20px; line-height: 1.5;">
            Akun LabaMetric untuk <strong><?= htmlspecialchars($invitation['email']) ?></strong> sudah terdaftar.<br>
            Silakan masuk dengan kata sandi Anda untuk mengonfirmasi penerimaan undangan.
          </div>

          <form method="POST" action="login.php">
            <input type="hidden" name="redirect" value="accept_invitation.php?token=<?= urlencode($raw_token) ?>">
            <input type="hidden" name="username" value="<?= htmlspecialchars($account_exists_for_email['username']) ?>">
            <div class="field-group">
              <label class="field-label">Username</label>
              <input type="text" class="field-input" value="<?= htmlspecialchars($account_exists_for_email['username']) ?>" disabled>
            </div>
            <div class="field-group">
              <label class="field-label">Kata Sandi</label>
              <input type="password" name="password" class="field-input" placeholder="Masukkan kata sandi akun Anda" required autofocus>
            </div>
            <button type="submit" name="login" class="btn-action btn-primary">
              Masuk & Lanjutkan Penerimaan Undangan
            </button>
          </form>

        <?php else: ?>
          <!-- SKENARIO 4: Belum memiliki akun, tampilkan formulir pembuatan akun cepat -->
          <div style="margin-bottom: 18px; text-align: left;">
            <h3 style="font-size: 15px; font-weight: 700; color: #1E1B18; margin-bottom: 4px;">Buat Akun Anda</h3>
            <p style="font-size: 12px; color: #625B51;">Lengkapi identitas untuk menerima undangan dan bergabung ke perusahaan.</p>
          </div>

          <form method="POST" action="">
            <?= csrfField() ?>
            <input type="hidden" name="token" value="<?= htmlspecialchars($raw_token) ?>">
            <input type="hidden" name="action_register_and_accept" value="1">

            <div class="field-group">
              <label class="field-label">Alamat Email Terverifikasi</label>
              <input type="email" class="field-input" value="<?= htmlspecialchars($invitation['email']) ?>" disabled>
            </div>

            <div class="field-group">
              <label class="field-label">Nama Lengkap *</label>
              <input type="text" name="nama_lengkap" class="field-input" placeholder="Nama lengkap Anda" required value="<?= htmlspecialchars($_POST['nama_lengkap'] ?? '') ?>">
            </div>

            <div class="field-group">
              <label class="field-label">Username Baru *</label>
              <input type="text" name="username" class="field-input" placeholder="Pilih username unik" required value="<?= htmlspecialchars($_POST['username'] ?? '') ?>">
            </div>

            <div class="field-group">
              <label class="field-label">Kata Sandi * (min. 6 karakter)</label>
              <input type="password" name="password" class="field-input" placeholder="••••••••••••" minlength="6" required>
            </div>

            <div class="field-group">
              <label class="field-label">Konfirmasi Kata Sandi *</label>
              <input type="password" name="confirm_password" class="field-input" placeholder="Ulangi kata sandi" minlength="6" required>
            </div>

            <button type="submit" class="btn-action btn-primary" style="margin-top: 8px;">
              Buat Akun & Terima Undangan
            </button>
          </form>
        <?php endif; ?>

      <?php endif; ?>

    <?php endif; ?>
  </div>
</div>

</body>
</html>
