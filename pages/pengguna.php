<?php
// pengguna.php — Pengelola & Hak Akses (mode satu toko / UMKM)
require_once __DIR__ . '/../auth_check.php';

requirePermission('user.view', 'dashboard.php');

$id_prs = (int)$user_perusahaan_id;
$primary_cabang_id = $primary_store_id > 0 ? (int)$primary_store_id : null;
$permission_modules = getPermissionModules();

// ─── 1. HANDLE ACTION: Buat Pengelola Baru (Username & Password) ─────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_create_user'])) {
    requirePermission('user.create', 'pengguna.php');

    if (!validateCsrfToken($_POST['csrf_token'] ?? '')) {
        setFlash('error', 'Token keamanan tidak valid. Silakan coba kembali.');
        header('Location: pengguna.php');
        exit;
    }

    $nama_lengkap = trim($_POST['nama_lengkap'] ?? '');
    $raw_username = trim($_POST['username'] ?? '');
    $username     = strtolower(preg_replace('/[^a-zA-Z0-9_\.]/', '', $raw_username));
    $password     = $_POST['password'] ?? '';
    $role_input   = trim($_POST['role'] ?? '');
    $selected_mods = isset($_POST['modules']) && is_array($_POST['modules']) ? $_POST['modules'] : [];

    // Validasi input
    if ($nama_lengkap === '') {
        setFlash('error', 'Nama lengkap pengelola wajib diisi.');
        header('Location: pengguna.php');
        exit;
    }

    if (strlen($username) < 3 || strlen($username) > 40) {
        setFlash('error', 'Username minimal 3 karakter dan maksimal 40 karakter (hanya huruf, angka, titik, atau garis bawah).');
        header('Location: pengguna.php');
        exit;
    }

    if (strlen($password) < 6) {
        setFlash('error', 'Password minimal 6 karakter.');
        header('Location: pengguna.php');
        exit;
    }

    if ($role_input === '') {
        $role_input = 'Kasir';
    }

    // Role Owner tidak boleh dibuat sembarangan melalui menu staf
    if (strcasecmp($role_input, 'Owner') === 0 || strcasecmp($role_input, 'Pemilik') === 0) {
        setFlash('error', 'Peran Pemilik/Owner tidak dapat ditambahkan sebagai staf baru.');
        header('Location: pengguna.php');
        exit;
    }

    // Bangun permissions dari modul yang dipilih
    $granted_perms = [];
    foreach ($selected_mods as $mod_key) {
        if (isset($permission_modules[$mod_key])) {
            foreach ($permission_modules[$mod_key]['perms'] as $p) {
                $granted_perms[] = $p;
            }
        }
    }
    // Minimal izin melihat transaksi jika tidak ada yang dicentang
    if (empty($granted_perms)) {
        $granted_perms = ['transaction.view'];
    }
    $granted_perms = array_values(array_unique($granted_perms));
    $perms_json    = json_encode($granted_perms, JSON_UNESCAPED_UNICODE);

    // Email internal unik untuk kompatibilitas skema database
    $final_email = $username . '_' . $id_prs . '@local';

    // 1. Cek apakah username sudah ada
    $stmt_chk_u = mysqli_prepare($koneksi, "SELECT id_users FROM users WHERE username = ?");
    mysqli_stmt_bind_param($stmt_chk_u, "s", $username);
    mysqli_stmt_execute($stmt_chk_u);
    $res_chk_u = mysqli_stmt_get_result($stmt_chk_u);
    $exists_u = mysqli_fetch_assoc($res_chk_u);
    mysqli_stmt_close($stmt_chk_u);

    if ($exists_u) {
        setFlash('error', "Username @$username sudah digunakan. Silakan pilih username yang lain.");
        header('Location: pengguna.php');
        exit;
    }

    // Eksekusi pembuatan akun
    mysqli_begin_transaction($koneksi);
    try {
        $pw_hash = password_hash($password, PASSWORD_DEFAULT);

        // 1. Insert ke tabel users
        $stmt_ins_u = mysqli_prepare($koneksi, "
            INSERT INTO users (nama_lengkap, username, email, password, role, id_perusahaan, id_cabang, status)
            VALUES (?, ?, ?, ?, ?, ?, ?, 'Aktif')
        ");
        mysqli_stmt_bind_param($stmt_ins_u, "sssssii", $nama_lengkap, $username, $final_email, $pw_hash, $role_input, $id_prs, $primary_cabang_id);
        if (!mysqli_stmt_execute($stmt_ins_u)) {
            throw new Exception("Gagal membuat akun pengguna: " . mysqli_error($koneksi));
        }
        $new_uid = (int)mysqli_insert_id($koneksi);
        mysqli_stmt_close($stmt_ins_u);

        // 2. Insert ke company_users
        $stmt_ins_cu = mysqli_prepare($koneksi, "
            INSERT INTO company_users (id_perusahaan, id_users, role, permissions, id_cabang, status)
            VALUES (?, ?, ?, ?, ?, 'Aktif')
        ");
        mysqli_stmt_bind_param($stmt_ins_cu, "iissi", $id_prs, $new_uid, $role_input, $perms_json, $primary_cabang_id);
        if (!mysqli_stmt_execute($stmt_ins_cu)) {
            throw new Exception("Gagal menghubungkan pengelola ke toko: " . mysqli_error($koneksi));
        }
        mysqli_stmt_close($stmt_ins_cu);

        // 3. User branch assignment
        if ($primary_cabang_id) {
            $stmt_as = mysqli_prepare($koneksi, "INSERT INTO user_branch_assignments (id_users, id_cabang) VALUES (?, ?)");
            mysqli_stmt_bind_param($stmt_as, "ii", $new_uid, $primary_cabang_id);
            mysqli_stmt_execute($stmt_as);
            mysqli_stmt_close($stmt_as);
        }

        logAudit($koneksi, 'user.create', 'users', $new_uid, "Membuat pengelola baru @$username dengan peran: $role_input");
        mysqli_commit($koneksi);

        setFlash('success', "Pengelola baru <strong>@" . htmlspecialchars($username) . "</strong> berhasil dibuat! Staf dapat langsung login menggunakan username dan password yang telah dibuatkan.");
    } catch (Exception $e) {
        mysqli_rollback($koneksi);
        setFlash('error', $e->getMessage());
    }

    header('Location: pengguna.php');
    exit;
}

// ─── 2. HANDLE ACTION: Edit Pengelola ─────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_edit_user'])) {
    requirePermission('user.update', 'pengguna.php');

    if (!validateCsrfToken($_POST['csrf_token'] ?? '')) {
        setFlash('error', 'Token keamanan tidak valid.');
        header('Location: pengguna.php');
        exit;
    }

    $edit_id       = (int)($_POST['id_users'] ?? 0);
    $nama_lgkp     = trim($_POST['nama_lengkap'] ?? '');
    $role_input    = trim($_POST['role'] ?? '');
    $status_br     = cleanInput($_POST['status'] ?? 'Aktif');
    $status_br     = in_array($status_br, ['Aktif', 'Nonaktif'], true) ? $status_br : 'Aktif';
    $pw_baru       = $_POST['password'] ?? '';
    $selected_mods = isset($_POST['modules']) && is_array($_POST['modules']) ? $_POST['modules'] : [];

    if ($nama_lgkp === '') {
        setFlash('error', 'Nama pengelola wajib diisi.');
        header('Location: pengguna.php');
        exit;
    }

    $stmt_target = mysqli_prepare($koneksi, "
        SELECT cu.id_company_user, cu.role, cu.permissions, cu.status AS member_status, u.username, u.email
        FROM company_users cu
        INNER JOIN users u ON cu.id_users = u.id_users
        WHERE cu.id_users = ? AND cu.id_perusahaan = ?
    ");
    mysqli_stmt_bind_param($stmt_target, "ii", $edit_id, $id_prs);
    mysqli_stmt_execute($stmt_target);
    $target_member = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_target));
    mysqli_stmt_close($stmt_target);

    if (!$target_member) {
        setFlash('error', 'Pengelola tidak ditemukan pada toko ini.');
    } elseif ($edit_id === (int)$current_user['id_users'] && $status_br === 'Nonaktif') {
        setFlash('error', 'Anda tidak dapat menonaktifkan akun Anda sendiri.');
    } else {
        $is_owner_target = (normalizeRole($target_member['role']) === ROLE_OWNER);

        // Jika target adalah owner, pertahankan role Owner
        if ($is_owner_target) {
            $role_input = ROLE_OWNER;
            $perms_json = null;
            if ($status_br === 'Nonaktif') {
                $r_own = mysqli_query($koneksi, "SELECT COUNT(*) AS c FROM company_users WHERE id_perusahaan = $id_prs AND role = 'Owner' AND status = 'Aktif'");
                $count_owner = (int)(mysqli_fetch_assoc($r_own)['c'] ?? 0);
                if ($count_owner <= 1) {
                    setFlash('error', 'Tidak dapat menonaktifkan satu-satunya Pemilik aktif.');
                    header('Location: pengguna.php');
                    exit;
                }
            }
        } else {
            if ($role_input === '') {
                $role_input = $target_member['role'] ?: 'Kasir';
            }
            // Bangun permissions
            $granted_perms = [];
            foreach ($selected_mods as $mod_key) {
                if (isset($permission_modules[$mod_key])) {
                    foreach ($permission_modules[$mod_key]['perms'] as $p) {
                        $granted_perms[] = $p;
                    }
                }
            }
            if (empty($granted_perms)) {
                $granted_perms = ['transaction.view'];
            }
            $granted_perms = array_values(array_unique($granted_perms));
            $perms_json    = json_encode($granted_perms, JSON_UNESCAPED_UNICODE);
        }

        mysqli_begin_transaction($koneksi);
        try {
            $stmt_cu_up = mysqli_prepare($koneksi, "
                UPDATE company_users 
                SET role = ?, permissions = ?, status = ? 
                WHERE id_users = ? AND id_perusahaan = ?
            ");
            mysqli_stmt_bind_param($stmt_cu_up, "sssii", $role_input, $perms_json, $status_br, $edit_id, $id_prs);
            if (!mysqli_stmt_execute($stmt_cu_up)) throw new Exception("Gagal memperbarui data pengelola.");
            mysqli_stmt_close($stmt_cu_up);

            if (!empty($pw_baru)) {
                if (strlen($pw_baru) < 6) throw new Exception("Password baru minimal 6 karakter.");
                $pw_hash = password_hash($pw_baru, PASSWORD_DEFAULT);
                $stmt_u_up = mysqli_prepare($koneksi, "UPDATE users SET nama_lengkap = ?, password = ? WHERE id_users = ?");
                mysqli_stmt_bind_param($stmt_u_up, "ssi", $nama_lgkp, $pw_hash, $edit_id);
            } else {
                $stmt_u_up = mysqli_prepare($koneksi, "UPDATE users SET nama_lengkap = ? WHERE id_users = ?");
                mysqli_stmt_bind_param($stmt_u_up, "si", $nama_lgkp, $edit_id);
            }
            if (!mysqli_stmt_execute($stmt_u_up)) throw new Exception("Gagal memperbarui profil pengguna.");
            mysqli_stmt_close($stmt_u_up);

            logAudit($koneksi, 'user.update', 'users', $edit_id, "Update pengelola @{$target_member['username']}: Role=$role_input, Status=$status_br");
            mysqli_commit($koneksi);
            setFlash('success', "Data pengelola <strong>@" . htmlspecialchars($target_member['username']) . "</strong> berhasil diperbarui.");
        } catch (Exception $e) {
            mysqli_rollback($koneksi);
            setFlash('error', $e->getMessage());
        }
    }
    header('Location: pengguna.php');
    exit;
}

// ─── 3. HANDLE ACTION: Aktifkan / Nonaktifkan Pengelola ───────────────────────
if (isset($_GET['action']) && $_GET['action'] === 'toggle_status' && isset($_GET['id'])) {
    requirePermission('user.deactivate', 'pengguna.php');

    $id_target = (int)$_GET['id'];
    $self_id   = (int)$current_user['id_users'];

    if ($id_target === $self_id) {
        setFlash('error', 'Anda tidak dapat menonaktifkan akun Anda sendiri.');
    } else {
        $stmt_t = mysqli_prepare($koneksi, "
            SELECT cu.role, cu.status AS member_status, u.username 
            FROM company_users cu
            INNER JOIN users u ON cu.id_users = u.id_users
            WHERE cu.id_users = ? AND cu.id_perusahaan = ?
        ");
        mysqli_stmt_bind_param($stmt_t, "ii", $id_target, $id_prs);
        mysqli_stmt_execute($stmt_t);
        $target = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_t));
        mysqli_stmt_close($stmt_t);

        if (!$target) {
            setFlash('error', 'Pengelola tidak ditemukan.');
        } else {
            $new_st = ($target['member_status'] === 'Aktif') ? 'Nonaktif' : 'Aktif';

            if (normalizeRole($target['role']) === ROLE_OWNER && $new_st === 'Nonaktif') {
                $r_own = mysqli_query($koneksi, "SELECT COUNT(*) AS c FROM company_users WHERE id_perusahaan = $id_prs AND role = 'Owner' AND status = 'Aktif'");
                $count_owner = (int)(mysqli_fetch_assoc($r_own)['c'] ?? 0);
                if ($count_owner <= 1) {
                    setFlash('error', 'Tidak dapat menonaktifkan satu-satunya Pemilik aktif.');
                    header('Location: pengguna.php');
                    exit;
                }
            }

            $up_st = mysqli_prepare($koneksi, "UPDATE company_users SET status = ? WHERE id_users = ? AND id_perusahaan = ?");
            mysqli_stmt_bind_param($up_st, "sii", $new_st, $id_target, $id_prs);
            if (mysqli_stmt_execute($up_st)) {
                logAudit($koneksi, 'user.status_toggle', 'company_users', $id_target, "Status keanggotaan @{$target['username']} diubah menjadi $new_st");
                setFlash('success', "Status pengelola @{$target['username']} diubah menjadi $new_st.");
            } else {
                setFlash('error', 'Gagal mengubah status pengelola.');
            }
            mysqli_stmt_close($up_st);
        }
    }
    header('Location: pengguna.php');
    exit;
}

// ─── 4. HANDLE ACTION: Hapus Pengelola ────────────────────────────────────────
if (isset($_GET['action']) && $_GET['action'] === 'delete' && isset($_GET['id'])) {
    requirePermission('user.update', 'pengguna.php');

    $id_del  = (int)$_GET['id'];
    $self_id = (int)$current_user['id_users'];

    if ($id_del === $self_id) {
        setFlash('error', 'Anda tidak dapat menghapus akun Anda sendiri.');
    } else {
        $stmt_trx_chk = mysqli_prepare($koneksi, "SELECT COUNT(*) AS c FROM transaksi WHERE created_by = ?");
        mysqli_stmt_bind_param($stmt_trx_chk, "i", $id_del);
        mysqli_stmt_execute($stmt_trx_chk);
        $trx_count = (int)(mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_trx_chk))['c'] ?? 0);
        mysqli_stmt_close($stmt_trx_chk);

        if ($trx_count > 0) {
            setFlash('error', "Pengelola ini memiliki $trx_count catatan transaksi historis. Demi integritas pembukuan, gunakan opsi Nonaktifkan.");
        } else {
            $stmt_d = mysqli_prepare($koneksi, "DELETE FROM company_users WHERE id_users = ? AND id_perusahaan = ? AND role != 'Owner'");
            mysqli_stmt_bind_param($stmt_d, "ii", $id_del, $id_prs);
            if (mysqli_stmt_execute($stmt_d) && mysqli_stmt_affected_rows($stmt_d) > 0) {
                mysqli_query($koneksi, "DELETE FROM user_branch_assignments WHERE id_users = $id_del");
                logAudit($koneksi, 'user.remove_member', 'company_users', $id_del, "Menghapus keanggotaan perusahaan");
                setFlash('success', 'Pengelola berhasil dihapus dari toko.');
            } else {
                setFlash('error', 'Gagal menghapus pengelola. Akun Pemilik tidak dapat dihapus melalui menu ini.');
            }
            mysqli_stmt_close($stmt_d);
        }
    }
    header('Location: pengguna.php');
    exit;
}

// ─── 5. FETCH DATA PENGELOLA ─────────────────────────────────────────────────
$stmt_users = mysqli_prepare($koneksi, "
    SELECT u.id_users, u.nama_lengkap, u.username, u.email,
           cu.role, cu.permissions, cu.status AS member_status, cu.created_at AS joined_at
    FROM company_users cu
    INNER JOIN users u ON cu.id_users = u.id_users
    WHERE cu.id_perusahaan = ?
    ORDER BY (cu.role = 'Owner') DESC, u.nama_lengkap ASC
");
mysqli_stmt_bind_param($stmt_users, "i", $id_prs);
mysqli_stmt_execute($stmt_users);
$res_users = mysqli_stmt_get_result($stmt_users);
$daftar_anggota = [];
while ($u = mysqli_fetch_assoc($res_users)) {
    $daftar_anggota[] = $u;
}
mysqli_stmt_close($stmt_users);
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Pengelola & Hak Akses — LabaMetric</title>
  <link rel="stylesheet" href="../assets/css/style.css">
  <style>
    .perm-grid {
      display: grid;
      grid-template-columns: 1fr;
      gap: 10px;
      margin-top: 6px;
    }
    .perm-card {
      display: flex;
      align-items: flex-start;
      gap: 12px;
      padding: 10px 14px;
      border: 1px solid var(--border-subtle);
      border-radius: var(--radius-md);
      background-color: var(--bg-surface);
      cursor: pointer;
      transition: border-color var(--transition-fast), background-color var(--transition-fast);
    }
    .perm-card:hover {
      border-color: var(--border-focus);
      background-color: var(--bg-surface-subtle);
    }
    .perm-card input[type="checkbox"] {
      margin-top: 3px;
      width: 16px;
      height: 16px;
      cursor: pointer;
      accent-color: var(--primary);
    }
    .perm-card-content {
      flex: 1;
      min-width: 0;
    }
    .perm-card-title {
      font-size: 13px;
      font-weight: 600;
      color: var(--text-primary);
      margin-bottom: 2px;
    }
    .perm-card-desc {
      font-size: 12px;
      color: var(--text-muted);
      line-height: 1.4;
    }
    .user-cell {
      display: flex;
      align-items: center;
      gap: 12px;
    }
    .user-avatar-sm {
      width: 34px;
      height: 34px;
      border-radius: 50%;
      background: var(--bg-surface-subtle);
      border: 1px solid var(--border-subtle);
      display: flex;
      align-items: center;
      justify-content: center;
      font-weight: 700;
      font-size: 13px;
      color: var(--text-secondary);
    }
    .user-cell-name {
      font-weight: 600;
      color: var(--text-primary);
      display: flex;
      align-items: center;
      gap: 6px;
    }
    .self-chip {
      font-size: 11px;
      font-weight: 700;
      padding: 1px 6px;
      border-radius: var(--radius-sm);
      background-color: var(--primary-light);
      color: var(--primary);
    }
    .user-cell-meta {
      font-size: 12px;
      color: var(--text-muted);
    }
    .mono-cell {
      font-family: var(--font-mono, monospace);
      font-size: 13px;
      color: var(--text-secondary);
    }
    .role-summary-text {
      font-size: 12px;
      color: var(--text-muted);
      margin-top: 3px;
    }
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
          <h1>Pengelola & Hak Akses</h1>
          <p>Kelola staf toko <strong><?= htmlspecialchars($user_perusahaan_name) ?></strong>. Buat akun dengan username dan password, serta atur izin akses untuk setiap anggota.</p>
        </div>
        <div class="page-actions">
          <?php if (can('user.create')): ?>
          <button type="button" class="btn btn-primary" onclick="openModal('modalCreateUser')">
            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" width="18" height="18" aria-hidden="true">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"></path>
            </svg>
            <span>Tambah Pengelola</span>
          </button>
          <?php endif; ?>
        </div>
      </div>

      <!-- Tabel Pengelola Tim Toko -->
      <div class="card">
        <div class="card-header">
          <div class="card-title-group">
            <h2>Daftar Pengelola Toko</h2>
            <p>Total <?= count($daftar_anggota) ?> orang terdaftar di toko ini</p>
          </div>
        </div>
        <div class="card-body no-padding">
          <div class="table-responsive">
            <table class="data-table">
              <thead>
                <tr>
                  <th>Pengelola</th>
                  <th>Username</th>
                  <th>Peran / Jabatan</th>
                  <th>Hak Akses</th>
                  <th>Status</th>
                  <th>Bergabung</th>
                  <th style="text-align: right;">Tindakan</th>
                </tr>
              </thead>
              <tbody>
                <?php if (empty($daftar_anggota)): ?>
                  <tr>
                    <td colspan="7">
                      <div class="empty-state">
                        <h4>Belum ada pengelola lain</h4>
                        <p>Klik tombol <strong>Tambah Pengelola</strong> untuk membuat akun bagi kasir atau staf toko Anda.</p>
                      </div>
                    </td>
                  </tr>
                <?php else: ?>
                  <?php foreach ($daftar_anggota as $m):
                    $is_self     = ((int)$m['id_users'] === (int)$current_user['id_users']);
                    $roleLabel   = getRoleLabel($m['role']);
                    $roleBadge   = getRoleBadgeClass($m['role']);
                    $roleSummary = getRoleAccessSummary($m['role'], $m);
                    $initial     = strtoupper(substr($m['nama_lengkap'] ?: $m['username'], 0, 1));
                    $isOwner     = (normalizeRole($m['role']) === ROLE_OWNER);
                  ?>
                    <tr>
                      <td>
                        <div class="user-cell">
                          <div class="user-avatar-sm"><?= htmlspecialchars($initial) ?></div>
                          <div>
                            <div class="user-cell-name">
                              <?= htmlspecialchars($m['nama_lengkap'] ?: $m['username']) ?>
                              <?php if ($is_self): ?><span class="self-chip">Anda</span><?php endif; ?>
                            </div>
                          </div>
                        </div>
                      </td>
                      <td class="mono-cell">@<?= htmlspecialchars($m['username']) ?></td>
                      <td>
                        <span class="badge <?= $roleBadge ?>"><?= htmlspecialchars($roleLabel) ?></span>
                      </td>
                      <td>
                        <div class="role-summary-text"><?= htmlspecialchars($roleSummary) ?></div>
                      </td>
                      <td>
                        <span class="badge <?= $m['member_status'] === 'Aktif' ? 'badge-income' : 'badge-expense' ?>">
                          <?= htmlspecialchars($m['member_status']) ?>
                        </span>
                      </td>
                      <td style="color: var(--text-muted); font-size: 12px; white-space: nowrap;">
                        <?= formatTanggalIndo(date('Y-m-d', strtotime($m['joined_at']))) ?>
                      </td>
                      <td style="text-align: right; white-space: nowrap;">
                        <div class="action-btn-group" style="justify-content: flex-end;">
                          <?php if (can('user.update')): ?>
                          <button type="button" class="btn btn-sm btn-ghost" title="Edit pengelola"
                            data-user="<?= htmlspecialchars(json_encode($m, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>"
                            onclick="openEditModal(this)">
                            Edit
                          </button>
                          <?php endif; ?>

                          <?php if (!$is_self && can('user.deactivate')): ?>
                            <a href="pengguna.php?action=toggle_status&id=<?= (int)$m['id_users'] ?>"
                               class="btn btn-sm btn-ghost"
                               onclick="return confirm(<?= htmlspecialchars(json_encode(($m['member_status'] === 'Aktif' ? 'Nonaktifkan akses pengelola ' : 'Aktifkan kembali akses ') . ($m['nama_lengkap'] ?: $m['username']) . '?'), ENT_QUOTES, 'UTF-8') ?>);">
                              <?= $m['member_status'] === 'Aktif' ? 'Nonaktifkan' : 'Aktifkan' ?>
                            </a>
                          <?php endif; ?>

                          <?php if (!$is_self && !$isOwner && can('user.update')): ?>
                            <a href="pengguna.php?action=delete&id=<?= (int)$m['id_users'] ?>"
                               class="btn btn-sm btn-ghost danger-text"
                               onclick="return confirm(<?= htmlspecialchars(json_encode('Hapus pengelola ' . ($m['nama_lengkap'] ?: $m['username']) . ' dari toko?'), ENT_QUOTES, 'UTF-8') ?>);">
                              Hapus
                            </a>
                          <?php endif; ?>
                        </div>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                <?php endif; ?>
              </tbody>
            </table>
          </div>
        </div>
      </div>

    </main>
  </div>
</div>

<!-- ─── MODAL: TAMBAH PENGELOLA BARU ──────────────────────────────────────── -->
<div class="modal-backdrop" id="modalCreateUser" style="display: none;">
  <div class="modal-card" style="max-width: 560px;">
    <div class="modal-header">
      <h3 style="font-size: 17px; font-weight: 700;">Tambah Pengelola Baru</h3>
      <button type="button" class="modal-close-btn" onclick="closeModal('modalCreateUser')">&times;</button>
    </div>

    <form method="POST" action="pengguna.php">
      <?= csrfField() ?>
      <input type="hidden" name="action_create_user" value="1">

      <div class="modal-body">
        <div class="form-group">
          <label class="form-label" for="create_nama_lengkap">Nama Lengkap <span class="required">*</span></label>
          <input type="text" name="nama_lengkap" id="create_nama_lengkap" class="form-input" placeholder="Contoh: Budi Santoso" required autocomplete="name">
        </div>

        <div class="form-row" style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px;">
          <div class="form-group">
            <label class="form-label" for="create_username">Username Login <span class="required">*</span></label>
            <input type="text" name="username" id="create_username" class="form-input font-mono" placeholder="contoh: budi" required autocomplete="username" pattern="[a-zA-Z0-9_\.]{3,40}">
            <div class="form-hint">Tanpa spasi, min. 3 karakter.</div>
          </div>
          <div class="form-group">
            <label class="form-label" for="create_password">Password Login <span class="required">*</span></label>
            <input type="password" name="password" id="create_password" class="form-input" placeholder="Minimal 6 karakter" required minlength="6" autocomplete="new-password">
            <div class="form-hint">Diberikan ke staf untuk login.</div>
          </div>
        </div>

        <div class="form-group">
          <label class="form-label" for="create_role">Nama Peran / Jabatan <span class="required">*</span></label>
          <input type="text" name="role" id="create_role" class="form-input" placeholder="Contoh: Kasir, Barista, Admin Toko, Staf Gudang" value="Kasir" required maxlength="50">
          <div class="form-hint">Tulis nama jabatan atau peran staf sesuai kebutuhan toko Anda.</div>
        </div>

        <div class="form-group" style="margin-bottom: 0;">
          <label class="form-label">Hak Akses yang Diberikan</label>
          <div class="perm-grid">
            <?php foreach ($permission_modules as $modKey => $mod): ?>
              <label class="perm-card">
                <input type="checkbox" name="modules[]" value="<?= htmlspecialchars($modKey) ?>" <?= $mod['default'] ? 'checked' : '' ?>>
                <div class="perm-card-content">
                  <div class="perm-card-title"><?= htmlspecialchars($mod['label']) ?></div>
                  <div class="perm-card-desc"><?= htmlspecialchars($mod['desc']) ?></div>
                </div>
              </label>
            <?php endforeach; ?>
          </div>
        </div>
      </div>

      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" onclick="closeModal('modalCreateUser')">Batal</button>
        <button type="submit" class="btn btn-primary">Simpan & Buat Akun</button>
      </div>
    </form>
  </div>
</div>

<!-- ─── MODAL: EDIT PENGELOLA ──────────────────────────────────────────────── -->
<div class="modal-backdrop" id="modalEditUser" style="display: none;">
  <div class="modal-card" style="max-width: 560px;">
    <div class="modal-header">
      <h3 style="font-size: 17px; font-weight: 700;">Edit Pengelola</h3>
      <button type="button" class="modal-close-btn" onclick="closeModal('modalEditUser')">&times;</button>
    </div>

    <form method="POST" action="pengguna.php">
      <?= csrfField() ?>
      <input type="hidden" name="action_edit_user" value="1">
      <input type="hidden" name="id_users" id="edit_id_users">

      <div class="modal-body">
        <div class="form-group">
          <label class="form-label" for="edit_nama_lengkap">Nama Lengkap <span class="required">*</span></label>
          <input type="text" name="nama_lengkap" id="edit_nama_lengkap" class="form-input" required>
        </div>

        <div class="form-group">
          <label class="form-label">Username</label>
          <input type="text" id="edit_username" class="form-input font-mono" disabled>
        </div>

        <div class="form-group" id="wrap_edit_role">
          <label class="form-label" for="edit_role">Nama Peran / Jabatan <span class="required">*</span></label>
          <input type="text" name="role" id="edit_role" class="form-input" placeholder="Contoh: Kasir, Barista, Admin Toko" required maxlength="50">
          <div class="form-hint">Nama peran bebas sesuai yang Anda tentukan.</div>
        </div>

        <div class="form-group" id="wrap_edit_status">
          <label class="form-label" for="edit_status">Status</label>
          <select name="status" id="edit_status" class="form-select" required>
            <option value="Aktif">Aktif</option>
            <option value="Nonaktif">Nonaktif</option>
          </select>
        </div>

        <div class="form-group" id="wrap_edit_permissions">
          <label class="form-label">Hak Akses yang Diberikan</label>
          <div class="perm-grid">
            <?php foreach ($permission_modules as $modKey => $mod): ?>
              <label class="perm-card">
                <input type="checkbox" name="modules[]" id="edit_mod_<?= htmlspecialchars($modKey) ?>" value="<?= htmlspecialchars($modKey) ?>">
                <div class="perm-card-content">
                  <div class="perm-card-title"><?= htmlspecialchars($mod['label']) ?></div>
                  <div class="perm-card-desc"><?= htmlspecialchars($mod['desc']) ?></div>
                </div>
              </label>
            <?php endforeach; ?>
          </div>
        </div>

        <div class="form-group" style="margin-bottom: 0;">
          <label class="form-label" for="edit_password">Reset Password <span class="label-optional">(opsional)</span></label>
          <input type="password" name="password" id="edit_password" class="form-input" placeholder="Biarkan kosong jika tidak ingin mengubah password" minlength="6" autocomplete="new-password">
          <div class="form-hint">Isi jika pengelola lupa password dan ingin dibuatkan password baru.</div>
        </div>
      </div>

      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" onclick="closeModal('modalEditUser')">Batal</button>
        <button type="submit" class="btn btn-primary">Simpan Perubahan</button>
      </div>
    </form>
  </div>
</div>

<script>
const PERMISSION_MODULE_KEYS = <?= json_encode(array_keys($permission_modules)) ?>;
const PERMISSION_MODULE_MAP = <?= json_encode($permission_modules) ?>;

function openModal(id) {
  const m = document.getElementById(id);
  if (m) m.style.display = 'flex';
}

function closeModal(id) {
  const m = document.getElementById(id);
  if (m) m.style.display = 'none';
}

function openEditModal(btn) {
  let user = {};
  try {
    user = JSON.parse(btn.dataset.user || '{}');
  } catch (e) {
    user = {};
  }

  document.getElementById('edit_id_users').value = user.id_users || '';
  document.getElementById('edit_nama_lengkap').value = user.nama_lengkap || user.username || '';
  document.getElementById('edit_username').value = '@' + (user.username || '');
  document.getElementById('edit_role').value = user.role || '';
  document.getElementById('edit_status').value = user.member_status || 'Aktif';
  document.getElementById('edit_password').value = '';

  const isOwner = (user.role === 'Owner' || user.role === 'Pemilik');
  const roleInput = document.getElementById('edit_role');
  const permWrap = document.getElementById('wrap_edit_permissions');

  if (isOwner) {
    roleInput.disabled = true;
    permWrap.style.display = 'none';
  } else {
    roleInput.disabled = false;
    permWrap.style.display = 'block';

    let perms = [];
    if (user.permissions) {
      if (Array.isArray(user.permissions)) {
        perms = user.permissions;
      } else {
        try { perms = JSON.parse(user.permissions || '[]'); } catch (e) { perms = []; }
      }
    }

    // Centang checkbox modul jika ada setidaknya satu permission terkait
    PERMISSION_MODULE_KEYS.forEach(function (key) {
      const chk = document.getElementById('edit_mod_' + key);
      if (!chk) return;
      const modPerms = PERMISSION_MODULE_MAP[key].perms || [];
      const hasAny = modPerms.some(function (p) {
        return perms.includes(p);
      });
      chk.checked = hasAny;
    });
  }

  openModal('modalEditUser');
}

// Tutup modal bila klik backdrop luar
document.querySelectorAll('.modal-backdrop').forEach(function (backdrop) {
  backdrop.addEventListener('click', function (e) {
    if (e.target === backdrop) {
      backdrop.style.display = 'none';
    }
  });
});

<?php if (isset($_GET['tambah']) || isset($_GET['invite'])): ?>
document.addEventListener('DOMContentLoaded', function () {
  openModal('modalCreateUser');
});
<?php endif; ?>
</script>
</body>
</html>
