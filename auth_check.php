<?php
// auth_check.php - Session guard, RBAC enforcement, status check, & multi-tenant isolation
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/koneksi.php';
require_once __DIR__ . '/includes/roles.php';
require_once __DIR__ . '/includes/kategori.php';

// 1. Cek autentikasi sesi login
if (!isset($_SESSION['id_users']) || empty($_SESSION['id_users'])) {
    header('Location: login.php');
    exit;
}

$current_user_id = (int)$_SESSION['id_users'];

// 2. Ambil data akun pengguna dari tabel `users`
$stmt_user = mysqli_prepare($koneksi, "
    SELECT id_users, nama_lengkap, username, email, status, id_perusahaan, id_cabang, role
    FROM users 
    WHERE id_users = ?
");
mysqli_stmt_bind_param($stmt_user, "i", $current_user_id);
mysqli_stmt_execute($stmt_user);
$res_user = mysqli_stmt_get_result($stmt_user);
$current_user = mysqli_fetch_assoc($res_user);
mysqli_stmt_close($stmt_user);

if (!$current_user) {
    session_unset();
    session_destroy();
    header('Location: login.php?msg=session_invalid');
    exit;
}

// 3. Cek apakah akun pengguna dinonaktifkan
if (isset($current_user['status']) && $current_user['status'] === 'Nonaktif') {
    session_unset();
    session_destroy();
    setFlash('error', 'Akun Anda telah dinonaktifkan oleh Administrator / Owner. Silakan hubungi pemilik usaha.');
    header('Location: login.php');
    exit;
}

// 4. Validasi Keanggotaan Perusahaan Aktif (Centralized Account & Multi-Tenant Membership)
$session_company_id = isset($_SESSION['id_perusahaan']) ? (int)$_SESSION['id_perusahaan'] : 0;

// Cari keanggotaan aktif di tabel `company_users`
$membership = null;
if ($session_company_id > 0) {
    $stmt_cu = mysqli_prepare($koneksi, "
        SELECT cu.id_perusahaan, cu.role, cu.id_cabang, cu.permissions, cu.status AS membership_status,
               p.nama_perusahaan, p.status AS status_perusahaan
        FROM company_users cu
        INNER JOIN perusahaan p ON cu.id_perusahaan = p.id_perusahaan
        WHERE cu.id_users = ? AND cu.id_perusahaan = ? AND cu.status = 'Aktif'
    ");
    mysqli_stmt_bind_param($stmt_cu, "ii", $current_user_id, $session_company_id);
    mysqli_stmt_execute($stmt_cu);
    $res_cu = mysqli_stmt_get_result($stmt_cu);
    $membership = mysqli_fetch_assoc($res_cu);
    mysqli_stmt_close($stmt_cu);
}

// Jika sesi belum diset atau perusahaan sesi saat ini tidak aktif lagi, cari perusahaan aktif pertama
if (!$membership) {
    $stmt_any_cu = mysqli_prepare($koneksi, "
        SELECT cu.id_perusahaan, cu.role, cu.id_cabang, cu.permissions, cu.status AS membership_status,
               p.nama_perusahaan, p.status AS status_perusahaan
        FROM company_users cu
        INNER JOIN perusahaan p ON cu.id_perusahaan = p.id_perusahaan
        WHERE cu.id_users = ? AND cu.status = 'Aktif' AND p.status = 'Aktif'
        ORDER BY cu.id_company_user ASC
        LIMIT 1
    ");
    mysqli_stmt_bind_param($stmt_any_cu, "i", $current_user_id);
    mysqli_stmt_execute($stmt_any_cu);
    $res_any_cu = mysqli_stmt_get_result($stmt_any_cu);
    $membership = mysqli_fetch_assoc($res_any_cu);
    mysqli_stmt_close($stmt_any_cu);

    if ($membership) {
        // Sinkronisasi sesi ke perusahaan aktif yang ditemukan
        $_SESSION['id_perusahaan'] = (int)$membership['id_perusahaan'];
        $session_company_id = (int)$membership['id_perusahaan'];
    }
}

// Fallback backward compatibility: jika belum ada di company_users tetapi user punya id_perusahaan lama
if (!$membership && !empty($current_user['id_perusahaan'])) {
    $pid_legacy = (int)$current_user['id_perusahaan'];
    $stmt_p = mysqli_prepare($koneksi, "SELECT nama_perusahaan, status AS status_perusahaan FROM perusahaan WHERE id_perusahaan = ?");
    mysqli_stmt_bind_param($stmt_p, "i", $pid_legacy);
    mysqli_stmt_execute($stmt_p);
    $r_p = mysqli_stmt_get_result($stmt_p);
    $p_row = mysqli_fetch_assoc($r_p);
    mysqli_stmt_close($stmt_p);

    if ($p_row && $p_row['status_perusahaan'] === 'Aktif') {
        // Penting: hanya buat keanggotaan jika barisnya belum ada.
        // INSERT IGNORE sengaja dipakai agar keanggotaan yang dinonaktifkan Owner
        // TIDAK diaktifkan kembali oleh fallback kompatibilitas lama.
        $ins_cu_auto = mysqli_prepare($koneksi, "
            INSERT IGNORE INTO company_users (id_perusahaan, id_users, role, id_cabang, status)
            VALUES (?, ?, ?, ?, 'Aktif')
        ");
        $norm_r = normalizeRole($current_user['role']);
        $cid_leg = $current_user['id_cabang'] ? (int)$current_user['id_cabang'] : null;
        mysqli_stmt_bind_param($ins_cu_auto, "iisi", $pid_legacy, $current_user_id, $norm_r, $cid_leg);
        mysqli_stmt_execute($ins_cu_auto);
        mysqli_stmt_close($ins_cu_auto);

        $membership = [
            'id_perusahaan'     => $pid_legacy,
            'role'              => $norm_r,
            'id_cabang'         => $cid_leg,
            'membership_status' => 'Aktif',
            'nama_perusahaan'   => $p_row['nama_perusahaan'],
            'status_perusahaan' => $p_row['status_perusahaan']
        ];
        $_SESSION['id_perusahaan'] = $pid_legacy;
        $session_company_id = $pid_legacy;
    }
}

// Jika pengguna tidak terhubung ke perusahaan aktif mana pun
if (!$membership) {
    // Jika sedang tidak di halaman pilih_perusahaan.php atau logout.php
    $current_script = basename($_SERVER['PHP_SELF']);
    if (!in_array($current_script, ['pilih_perusahaan.php', 'logout.php', 'accept_invitation.php'])) {
        header('Location: pilih_perusahaan.php');
        exit;
    }
} else {
    // 5. Cek status perusahaan
    if ($membership['status_perusahaan'] === 'Nonaktif') {
        session_unset();
        session_destroy();
        setFlash('error', 'Akun perusahaan telah dinonaktifkan. Hubungi Administrator.');
        header('Location: login.php');
        exit;
    }

    // 6. Sinkronisasi role dan scope langsung dari database (segera berlaku tiap request)
    $current_user['role']             = $membership['role'];
    $current_user['permissions']      = $membership['permissions'] ?? null;
    $current_user['id_perusahaan']    = (int)$membership['id_perusahaan'];
    $current_user['id_cabang']        = !empty($membership['id_cabang']) ? (int)$membership['id_cabang'] : null;
    $current_user['nama_perusahaan']  = $membership['nama_perusahaan'];
    $_SESSION['role']                 = $current_user['role'];
    $_SESSION['permissions']          = $current_user['permissions'];
    $_SESSION['id_perusahaan']        = $current_user['id_perusahaan'];
    $_SESSION['id_cabang']            = $current_user['id_cabang'];

    // Ambil nama cabang jika ada
    if (!empty($current_user['id_cabang'])) {
        $cid_target = (int)$current_user['id_cabang'];
        $stmt_cb = mysqli_prepare($koneksi, "SELECT nama_cabang, lokasi FROM cabang WHERE id_cabang = ?");
        mysqli_stmt_bind_param($stmt_cb, "i", $cid_target);
        mysqli_stmt_execute($stmt_cb);
        $res_cb = mysqli_stmt_get_result($stmt_cb);
        $cb_data = mysqli_fetch_assoc($res_cb);
        mysqli_stmt_close($stmt_cb);
        $current_user['nama_cabang'] = $cb_data['nama_cabang'] ?? null;
        $current_user['lokasi_cabang'] = $cb_data['lokasi'] ?? null;
    } else {
        $current_user['nama_cabang'] = null;
        $current_user['lokasi_cabang'] = null;
    }
}

// 7. Cek apakah user memiliki lebih dari 1 perusahaan aktif
$user_companies_count = 0;
$stmt_cnt = mysqli_prepare($koneksi, "
    SELECT COUNT(*) AS total 
    FROM company_users cu
    INNER JOIN perusahaan p ON cu.id_perusahaan = p.id_perusahaan
    WHERE cu.id_users = ? AND cu.status = 'Aktif' AND p.status = 'Aktif'
");
if ($stmt_cnt) {
    mysqli_stmt_bind_param($stmt_cnt, "i", $current_user_id);
    mysqli_stmt_execute($stmt_cnt);
    $res_cnt = mysqli_stmt_get_result($stmt_cnt);
    $row_cnt = mysqli_fetch_assoc($res_cnt);
    $user_companies_count = (int)($row_cnt['total'] ?? 0);
    mysqli_stmt_close($stmt_cnt);
}
$user_has_multiple_companies = ($user_companies_count > 1);

// Global convenience variables
$user_perusahaan_id      = (int)($current_user['id_perusahaan'] ?? 0);
$user_perusahaan_name    = $current_user['nama_perusahaan'] ?? 'Usaha Anda';
$id_prs                  = $user_perusahaan_id;

// Mode UMKM: satu usaha = satu toko. Toko utama dipakai oleh seluruh modul.
$primary_store           = getPrimaryStore($current_user);
$primary_store_id        = (int)($primary_store['id_cabang'] ?? 0);
$primary_store_name      = $primary_store['nama_cabang'] ?? ($user_perusahaan_name . ' - Toko Utama');
$primary_store_location  = $primary_store['lokasi'] ?? '';

if ($primary_store) {
    $current_user['nama_cabang'] = $primary_store['nama_cabang'];
    $current_user['lokasi_cabang'] = $primary_store['lokasi'] ?? null;
}

$user_cabang_id          = $primary_store_id > 0 ? $primary_store_id : (!empty($current_user['id_cabang']) ? (int)$current_user['id_cabang'] : null);
$user_cabang_name        = $primary_store_name;

// Mode satu toko selalu aktif (tanpa konsep cabang di UI)
$is_single_store         = true;

// Istilah UI: mode satu toko menyembunyikan konsep "cabang"
$label_cabang            = 'Toko';
$label_cabang_lower      = 'toko';

// Allowed branch IDs for this user
$user_allowed_cabang_ids = $primary_store_id > 0 ? [$primary_store_id] : getAllowedCabangIds($current_user);

// Backward-compatible variable for legacy sections
$is_admin                = ($current_user['role'] === ROLE_OWNER || isCompanyWideScope($current_user));
