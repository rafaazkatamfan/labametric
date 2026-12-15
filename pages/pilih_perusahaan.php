<?php
// pilih_perusahaan.php — Pemilih Perusahaan & Alur Akun Terpusat LabaMetric
session_start();
require_once __DIR__ . '/../koneksi.php';
require_once __DIR__ . '/../includes/roles.php';

// Pastikan pengguna sudah login
if (!isset($_SESSION['id_users']) || empty($_SESSION['id_users'])) {
    header('Location: login.php');
    exit;
}

$current_user_id = (int)$_SESSION['id_users'];

// Ambil info profil akun pengguna
$stmt_u = mysqli_prepare($koneksi, "SELECT id_users, nama_lengkap, username, email, status FROM users WHERE id_users = ?");
mysqli_stmt_bind_param($stmt_u, "i", $current_user_id);
mysqli_stmt_execute($stmt_u);
$user_info = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_u));
mysqli_stmt_close($stmt_u);

if (!$user_info || $user_info['status'] === 'Nonaktif') {
    session_unset();
    session_destroy();
    setFlash('error', 'Akun Anda tidak aktif.');
    header('Location: login.php');
    exit;
}

// ─── Handle Pemilihan Perusahaan (POST) ───────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_select_company'])) {
    if (!validateCsrfToken($_POST['csrf_token'] ?? '')) {
        setFlash('error', 'Token keamanan tidak valid.');
        header('Location: pilih_perusahaan.php');
        exit;
    }

    $selected_pid = (int)($_POST['id_perusahaan'] ?? 0);

    // Validasi server-side ketat: pastikan pengguna benar-benar memiliki keanggotaan aktif di perusahaan ini
    $stmt_val = mysqli_prepare($koneksi, "
        SELECT cu.id_perusahaan, cu.role, cu.id_cabang, p.nama_perusahaan, p.status AS status_perusahaan
        FROM company_users cu
        INNER JOIN perusahaan p ON cu.id_perusahaan = p.id_perusahaan
        WHERE cu.id_users = ? AND cu.id_perusahaan = ? AND cu.status = 'Aktif' AND p.status = 'Aktif'
    ");
    mysqli_stmt_bind_param($stmt_val, "ii", $current_user_id, $selected_pid);
    mysqli_stmt_execute($stmt_val);
    $res_val = mysqli_stmt_get_result($stmt_val);
    $target_co = mysqli_fetch_assoc($res_val);
    mysqli_stmt_close($stmt_val);

    if (!$target_co) {
        setFlash('error', 'Akses ditolak: Anda tidak memiliki keanggotaan aktif pada perusahaan yang dipilih.');
    } else {
        // Regenerasi session ID untuk keamanan perpindahan konteks tenant
        session_regenerate_id(true);

        $_SESSION['id_perusahaan'] = (int)$target_co['id_perusahaan'];
        $_SESSION['role']          = normalizeRole($target_co['role']);
        $_SESSION['id_cabang']     = !empty($target_co['id_cabang']) ? (int)$target_co['id_cabang'] : null;

        // Sync default context ke tabel `users`
        $stmt_sync = mysqli_prepare($koneksi, "UPDATE users SET id_perusahaan = ?, role = ?, id_cabang = ? WHERE id_users = ?");
        $norm_r = $_SESSION['role'];
        mysqli_stmt_bind_param($stmt_sync, "isii", $target_co['id_perusahaan'], $norm_r, $target_co['id_cabang'], $current_user_id);
        mysqli_stmt_execute($stmt_sync);
        mysqli_stmt_close($stmt_sync);

        logAudit($koneksi, 'company.switch', 'perusahaan', $selected_pid, "Beralih ke perusahaan '{$target_co['nama_perusahaan']}'", [
            'id_perusahaan' => $selected_pid,
            'id_users'      => $current_user_id,
            'username'      => $user_info['username']
        ]);

        setFlash('success', "Berhasil masuk ke dashboard {$target_co['nama_perusahaan']}.");
        header('Location: dashboard.php');
        exit;
    }
}

// ─── Ambil Seluruh Keanggotaan Perusahaan Aktif ───────────────────────────────
$stmt_comps = mysqli_prepare($koneksi, "
    SELECT cu.id_perusahaan, cu.role, cu.id_cabang, cu.status AS member_status, cu.created_at AS joined_at,
           p.nama_perusahaan, p.alamat, p.status AS company_status,
           c.nama_cabang
    FROM company_users cu
    INNER JOIN perusahaan p ON cu.id_perusahaan = p.id_perusahaan
    LEFT JOIN cabang c ON cu.id_cabang = c.id_cabang
    WHERE cu.id_users = ? AND cu.status = 'Aktif' AND p.status = 'Aktif'
    ORDER BY cu.id_company_user ASC
");
mysqli_stmt_bind_param($stmt_comps, "i", $current_user_id);
mysqli_stmt_execute($stmt_comps);
$res_comps = mysqli_stmt_get_result($stmt_comps);

$companies = [];
while ($row = mysqli_fetch_assoc($res_comps)) {
    $companies[] = $row;
}
mysqli_stmt_close($stmt_comps);

// Jika hanya 1 perusahaan dan tidak sedang sengaja meminta halaman switch
if (count($companies) === 1 && !isset($_GET['switch'])) {
    $single = $companies[0];
    $_SESSION['id_perusahaan'] = (int)$single['id_perusahaan'];
    $_SESSION['role']          = normalizeRole($single['role']);
    $_SESSION['id_cabang']     = !empty($single['id_cabang']) ? (int)$single['id_cabang'] : null;
    header('Location: dashboard.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Pilih Perusahaan — LabaMetric</title>
  
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="../assets/css/style.css">
  
  <style>
    body {
      background-color: #FAF8F5;
      min-height: 100vh;
      display: flex;
      flex-direction: column;
      align-items: center;
      justify-content: center;
      padding: 40px 20px;
      font-family: 'Plus Jakarta Sans', sans-serif;
    }

    .selector-container {
      width: 100%;
      max-width: 680px;
    }

    .brand-header {
      text-align: center;
      margin-bottom: 32px;
    }

    .brand-badge {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      width: 48px;
      height: 48px;
      background: #1E3A5F;
      color: #fff;
      font-weight: 800;
      font-size: 20px;
      border-radius: 12px;
      box-shadow: 0 4px 10px rgba(30, 64, 175, 0.25);
      margin-bottom: 14px;
    }

    .brand-title {
      font-size: 24px;
      font-weight: 800;
      color: #1E1B18;
      letter-spacing: -0.02em;
    }

    .brand-sub {
      font-size: 14px;
      color: #625B51;
      margin-top: 4px;
    }

    .card-panel {
      background: #FFFFFF;
      border-radius: 14px;
      border: 1px solid #E6E1DA;
      box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.05);
      padding: 32px;
    }

    .user-pill {
      display: flex;
      align-items: center;
      justify-content: space-between;
      background: #F1EEE9;
      border-radius: 8px;
      padding: 12px 16px;
      margin-bottom: 24px;
      font-size: 13px;
    }

    .company-grid {
      display: flex;
      flex-direction: column;
      gap: 14px;
      margin-bottom: 24px;
    }

    .company-card {
      display: flex;
      align-items: center;
      justify-content: space-between;
      padding: 18px 20px;
      border-radius: 10px;
      border: 1px solid #E6E1DA;
      background: #FFFFFF;
      transition: all 0.2s ease;
      cursor: pointer;
    }

    .company-card:hover {
      border-color: #1E3A5F;
      box-shadow: 0 4px 12px rgba(30, 58, 95, 0.08);
      transform: translateY(-1px);
    }

    .company-card.current {
      border-color: #1E3A5F;
      background: #FAF8F5;
    }

    .company-name {
      font-size: 16px;
      font-weight: 700;
      color: #1E1B18;
      display: flex;
      align-items: center;
      gap: 8px;
    }

    .company-meta {
      font-size: 12px;
      color: #625B51;
      margin-top: 4px;
      display: flex;
      align-items: center;
      gap: 12px;
    }

    .badge-role {
      display: inline-block;
      padding: 3px 10px;
      border-radius: 9999px;
      font-size: 11px;
      font-weight: 600;
    }

    .btn-select {
      background-color: #1E3A5F;
      color: #FFFFFF;
      border: none;
      padding: 8px 18px;
      border-radius: 6px;
      font-size: 13px;
      font-weight: 600;
      cursor: pointer;
      transition: background 0.15s;
    }

    .btn-select:hover {
      background-color: #163049;
    }

    .empty-state {
      text-align: center;
      padding: 36px 16px;
    }

    .empty-icon {
      width: 56px;
      height: 56px;
      border-radius: 50%;
      background: #EDF1F6;
      color: #1E3A5F;
      display: flex;
      align-items: center;
      justify-content: center;
      margin: 0 auto 16px;
    }
  </style>
</head>
<body>

<div class="selector-container">
  <div class="brand-header">
    <div class="brand-badge">LM</div>
    <h1 class="brand-title">Pusat Akun LabaMetric</h1>
    <p class="brand-sub">Pilih ruang kerja perusahaan yang ingin Anda kelola</p>
  </div>

  <?php $flash = getFlash(); if ($flash): ?>
    <div style="margin-bottom: 20px; padding: 12px 16px; border-radius: 8px; font-size: 13px; font-weight: 500; <?= $flash['type'] === 'error' ? 'background: #FBEDEC; color: #C33B3B; border: 1px solid #EDC6C3;' : 'background: #E9F4EF; color: #0E7A57; border: 1px solid #B7DCCB;' ?>">
      <?= htmlspecialchars($flash['message']) ?>
    </div>
  <?php endif; ?>

  <div class="card-panel">
    <div class="user-pill">
      <div>
        <span style="color: #625B51;">Masuk sebagai:</span>
        <strong style="color: #1E1B18; margin-left: 4px;"><?= htmlspecialchars($user_info['nama_lengkap']) ?></strong>
        <span style="color: #7D766C; margin-left: 6px;">(<?= htmlspecialchars($user_info['email'] ?: $user_info['username']) ?>)</span>
      </div>
      <a href="logout.php" style="color: #C33B3B; font-weight: 600; font-size: 12px; text-decoration: none;">Keluar Akun</a>
    </div>

    <?php if (empty($companies)): ?>
      <div class="empty-state">
        <div class="empty-icon">
          <svg width="28" height="28" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"></path>
          </svg>
        </div>
        <h3 style="font-size: 16px; font-weight: 700; color: #1E1B18; margin-bottom: 8px;">Belum Terhubung ke Perusahaan</h3>
        <p style="font-size: 13px; color: #625B51; max-width: 440px; margin: 0 auto 20px; line-height: 1.5;">
          Akun Anda telah aktif, namun Anda belum menjadi anggota dari perusahaan mana pun. Silakan hubungi Owner perusahaan untuk mengirimkan undangan melalui email, atau buat perusahaan baru.
        </p>
        <div style="display: flex; gap: 12px; justify-content: center;">
          <a href="register.php" class="btn-select" style="text-decoration: none; padding: 10px 20px;">Daftarkan Perusahaan Baru</a>
          <a href="logout.php" style="border: 1px solid #D3CCC2; background: #fff; color: #3E3830; padding: 9px 18px; border-radius: 6px; font-size: 13px; font-weight: 600; text-decoration: none;">Keluar</a>
        </div>
      </div>
    <?php else: ?>
      <h2 style="font-size: 15px; font-weight: 700; color: #3E3830; margin-bottom: 14px; text-transform: uppercase; letter-spacing: 0.04em;">Daftar Perusahaan Anda (<?= count($companies) ?>)</h2>
      
      <div class="company-grid">
        <?php foreach ($companies as $c): 
          $is_active_session = (isset($_SESSION['id_perusahaan']) && $_SESSION['id_perusahaan'] == $c['id_perusahaan']);
          $badgeClass = getRoleBadgeClass($c['role']);
        ?>
          <form method="POST" action="pilih_perusahaan.php" style="margin: 0;">
            <?= csrfField() ?>
            <input type="hidden" name="action_select_company" value="1">
            <input type="hidden" name="id_perusahaan" value="<?= (int)$c['id_perusahaan'] ?>">
            
            <div class="company-card <?= $is_active_session ? 'current' : '' ?>" onclick="this.closest('form').submit();">
              <div>
                <div class="company-name">
                  <?= htmlspecialchars($c['nama_perusahaan']) ?>
                  <?php if ($is_active_session): ?>
                    <span style="font-size: 10px; background: #E7EBF3; color: #1E3A5F; padding: 2px 8px; border-radius: 9999px; font-weight: 600;">Sesi Aktif</span>
                  <?php endif; ?>
                </div>
                <div class="company-meta">
                  <span class="badge-role <?= $badgeClass ?>">
                    <?= htmlspecialchars(getRoleLabel($c['role'])) ?>
                  </span>
                  <span>• Toko: <?= htmlspecialchars($c['nama_cabang'] ?? 'Toko Utama') ?></span>
                </div>
              </div>

              <div>
                <button type="submit" class="btn-select">
                  <?= $is_active_session ? 'Lanjutkan' : 'Buka' ?> →
                </button>
              </div>
            </div>
          </form>
        <?php endforeach; ?>
      </div>

      <div style="border-top: 1px solid #E6E1DA; padding-top: 20px; display: flex; justify-content: space-between; align-items: center; font-size: 13px;">
        <span style="color: #625B51;">Ingin mendirikan usaha lain?</span>
        <a href="register.php" style="color: #1E3A5F; font-weight: 600; text-decoration: none;">+ Daftarkan Usaha Baru</a>
      </div>
    <?php endif; ?>
  </div>
</div>

</body>
</html>
