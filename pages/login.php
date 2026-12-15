<?php
// login.php — Masuk ke akun LabaMetric
session_start();
require_once __DIR__ . '/../koneksi.php';
require_once __DIR__ . '/../includes/roles.php';

$error = '';
$notice = '';
$flash = getFlash();
if ($flash && $flash['type'] === 'error') {
    $error = $flash['message'];
} elseif ($flash && $flash['type'] === 'success') {
    $notice = $flash['message'];
}

if (isset($_POST['login'])) {
    $identifier = trim($_POST['username'] ?? '');
    $password   = $_POST['password'] ?? '';

    // Cari akun pengguna berdasarkan username ATAU email
    $stmt = mysqli_prepare($koneksi, "
        SELECT u.id_users, u.id_perusahaan, u.id_cabang, u.nama_lengkap, u.username, u.email, u.password, u.role, u.status
        FROM users u
        WHERE u.username = ? OR u.email = ?
        LIMIT 1
    ");
    mysqli_stmt_bind_param($stmt, "ss", $identifier, $identifier);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $user = mysqli_fetch_assoc($result);
    mysqli_stmt_close($stmt);

    // Cek keanggotaan perusahaan. Pengguna yang memiliki keanggotaan tetapi
    // semuanya Nonaktif tidak boleh masuk. Akun yang belum punya keanggotaan
    // sama sekali tetap diizinkan (misal untuk menerima undangan).
    $all_memberships_inactive = false;
    if ($user) {
        $stmt_mem = mysqli_prepare($koneksi, "
            SELECT COUNT(*) AS total,
                   SUM(CASE WHEN cu.status = 'Aktif' AND p.status = 'Aktif' THEN 1 ELSE 0 END) AS aktif
            FROM company_users cu
            INNER JOIN perusahaan p ON cu.id_perusahaan = p.id_perusahaan
            WHERE cu.id_users = ?
        ");
        mysqli_stmt_bind_param($stmt_mem, "i", $user['id_users']);
        mysqli_stmt_execute($stmt_mem);
        $mem_row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_mem));
        mysqli_stmt_close($stmt_mem);
        $all_memberships_inactive = ((int)($mem_row['total'] ?? 0) > 0 && (int)($mem_row['aktif'] ?? 0) === 0);
    }

    if ($user && password_verify($password, $user['password'])) {
        // Cek status keaktifan akun pengguna
        if (isset($user['status']) && $user['status'] === 'Nonaktif') {
            $error = 'Akun Anda telah dinonaktifkan oleh Administrator. Silakan hubungi pemilik usaha.';
        } elseif ($all_memberships_inactive) {
            $error = 'Akun Anda telah dinonaktifkan oleh Administrator / Owner. Silakan hubungi pemilik usaha.';
        } else {
            // Regenerasi session ID untuk mencegah session fixation attack
            session_regenerate_id(true);

            $_SESSION['id_users']   = (int)$user['id_users'];
            $_SESSION['username']   = $user['username'];
            $_SESSION['email']      = $user['email'];

            // Ambil daftar perusahaan aktif dari `company_users`
            $stmt_cu = mysqli_prepare($koneksi, "
                SELECT cu.id_perusahaan, cu.role, cu.id_cabang, p.nama_perusahaan, p.status AS status_perusahaan
                FROM company_users cu
                INNER JOIN perusahaan p ON cu.id_perusahaan = p.id_perusahaan
                WHERE cu.id_users = ? AND cu.status = 'Aktif' AND p.status = 'Aktif'
                ORDER BY cu.id_company_user ASC
            ");
            mysqli_stmt_bind_param($stmt_cu, "i", $user['id_users']);
            mysqli_stmt_execute($stmt_cu);
            $res_cu = mysqli_stmt_get_result($stmt_cu);

            $user_companies = [];
            while ($c_row = mysqli_fetch_assoc($res_cu)) {
                $user_companies[] = $c_row;
            }
            mysqli_stmt_close($stmt_cu);

            // Audit log login
            logAudit($koneksi, 'auth.login', 'users', $user['id_users'], 'Login berhasil ke dalam sistem', [
                'id_perusahaan' => !empty($user_companies) ? $user_companies[0]['id_perusahaan'] : 0,
                'id_users'      => $user['id_users'],
                'username'      => $user['username']
            ]);

            // Safe redirect support (e.g. from invitation link)
            $redirect = trim($_POST['redirect'] ?? ($_GET['redirect'] ?? ''));
            if (!empty($redirect) && !preg_match('#^(https?:)?//#i', $redirect) && !str_starts_with($redirect, '\\')) {
                header('Location: ' . $redirect);
                exit;
            }

            $total_comps = count($user_companies);

            if ($total_comps === 1) {
                // Tepat 1 perusahaan: langsung arahkan ke dashboard perusahaan tersebut
                $target_c = $user_companies[0];
                $_SESSION['id_perusahaan'] = (int)$target_c['id_perusahaan'];
                $_SESSION['role']          = normalizeRole($target_c['role']);
                $_SESSION['id_cabang']     = !empty($target_c['id_cabang']) ? (int)$target_c['id_cabang'] : null;

                // Sync ke record users untuk kompatibilitas legacy
                $up_sync = mysqli_prepare($koneksi, "UPDATE users SET id_perusahaan = ?, role = ?, id_cabang = ? WHERE id_users = ?");
                $sync_r = $_SESSION['role'];
                mysqli_stmt_bind_param($up_sync, "isii", $_SESSION['id_perusahaan'], $sync_r, $_SESSION['id_cabang'], $user['id_users']);
                mysqli_stmt_execute($up_sync);
                mysqli_stmt_close($up_sync);

                header('Location: dashboard.php');
                exit;
            } elseif ($total_comps > 1) {
                // Memiliki beberapa perusahaan: tampilkan pemilih perusahaan
                header('Location: pilih_perusahaan.php');
                exit;
            } else {
                // Belum terhubung ke perusahaan mana pun (akun mandiri / baru)
                header('Location: pilih_perusahaan.php');
                exit;
            }
        }
    } else {
        $error = 'Kredensial tidak valid. Periksa kembali username dan kata sandi Anda.';
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="color-scheme" content="light">
  <title>Masuk — LabaMetric</title>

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

    <!-- Panel kanan: formulir masuk -->
    <section class="auth-pane">
      <div class="auth-pane-inner">
        <div class="auth-wordmark">LabaMetric</div>
        <p class="auth-kicker">Masuk ke akun Anda</p>
        <h1 class="auth-headline"><span>Welcome back</span><span>to LabaMetric</span></h1>

        <?php if (!empty($notice)): ?>
          <div class="auth-alert auth-alert-success" role="status">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"></polyline><path d="M20 12H4"></path></svg>
            <span><?= htmlspecialchars($notice) ?></span>
          </div>
        <?php endif; ?>

        <?php if (!empty($error)): ?>
          <div class="auth-alert auth-alert-danger" role="alert">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="8" x2="12" y2="12"></line><line x1="12" y1="16" x2="12.01" y2="16"></line></svg>
            <span><?= htmlspecialchars($error) ?></span>
          </div>
        <?php endif; ?>

        <form method="POST" action="" class="auth-form" id="loginForm">
          <?= csrfField() ?>
          <!-- Penanda submit: tombol sengaja tanpa name karena di-disable saat submit -->
          <input type="hidden" name="login" value="1">

          <?php
            $curr_redirect = trim($_POST['redirect'] ?? ($_GET['redirect'] ?? ''));
            if (!empty($curr_redirect)):
          ?>
            <input type="hidden" name="redirect" value="<?= htmlspecialchars($curr_redirect) ?>">
          <?php endif; ?>

          <div class="field">
            <label for="username" class="field-label">Username atau email</label>
            <input
              type="text"
              id="username"
              name="username"
              class="field-input"
              placeholder="budi atau budi@email.com"
              required
              autocomplete="username"
              value="<?= isset($_POST['username']) ? htmlspecialchars($_POST['username']) : '' ?>"
            >
          </div>

          <div class="field field-wrap">
            <label for="password" class="field-label">Kata sandi</label>
            <input
              type="password"
              id="password"
              name="password"
              class="field-input"
              placeholder="Masukkan kata sandi"
              required
              autocomplete="current-password"
            >
            <button type="button" class="password-eye" aria-label="Tampilkan kata sandi" onclick="togglePassword('password', this)">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>
            </button>
          </div>

          <div class="auth-meta">
            <label class="auth-check">
              <input type="checkbox" name="remember">
              <span>Ingat saya</span>
            </label>
            <a href="#" class="auth-forgot-link" onclick="alert('Hubungi Owner atau administrator usaha Anda untuk mereset kata sandi.'); return false;">Lupa kata sandi?</a>
          </div>

          <button type="submit" class="auth-submit" id="loginBtn">
            <span class="btn-label">Masuk</span>
          </button>

          <p class="auth-bottom-note">Belum punya akun? <a href="register.php">Daftar akun Owner</a></p>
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

  const loginForm = document.getElementById('loginForm');
  const loginBtn = document.getElementById('loginBtn');
  if (loginForm && loginBtn) {
    loginForm.addEventListener('submit', function () {
      loginBtn.disabled = true;
      loginBtn.querySelector('.btn-label').textContent = 'Memproses...';
      loginBtn.insertAdjacentHTML('afterbegin', '<span class="btn-loader"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"></circle><path d="M12 6v6l4 2"></path></svg></span>');
    });
  }
</script>
</body>
</html>
