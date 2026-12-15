<?php
/**
 * includes/roles.php — Role-Based Access Control (RBAC) & Scope Engine for LabaMetric
 * 
 * 5 CORE ROLES:
 *   1. Owner                 — Pemilik usaha & otoritas tertinggi
 *   2. Direktur              — Pemantau eksekutif performa dan laporan konsolidasi
 *   3. Staff Keuangan Pusat  — Pembukuan dan pencatatan transaksi tingkat perusahaan / pusat
 *   4. Manager Cabang        — Pengawas operasional dan pencatatan cabang yang ditugaskan
 *   5. Staff Keuangan Cabang — Operasional pencatatan transaksi harian cabang yang ditugaskan
 */

// ─── 1. Role Constants ────────────────────────────────────────────────────────
const ROLE_OWNER          = 'Owner';
const ROLE_DIREKTUR       = 'Direktur';
const ROLE_STAFF_PUSAT    = 'Staff Keuangan Pusat';
const ROLE_MANAGER_CABANG = 'Manager Cabang';
const ROLE_STAFF_CABANG   = 'Staff Keuangan Cabang';

// Backward compatibility constants
const ROLE_ADMIN_KEUANGAN = 'Staff Keuangan Pusat';
const ROLE_MANAJER_CABANG = 'Manager Cabang';
const ROLE_STAF           = 'Staff Keuangan Cabang';

// 5 Core Roles list
const CORE_ROLES = [
    ROLE_OWNER,
    ROLE_DIREKTUR,
    ROLE_STAFF_PUSAT,
    ROLE_MANAGER_CABANG,
    ROLE_STAFF_CABANG,
];

// Role yang dapat ditugaskan oleh Owner melalui undangan atau penugasan anggota
// Catatan: Role Owner TIDAK dapat diundang sembarangan (least privilege & protection)
const ASSIGNABLE_ROLES = [
    ROLE_DIREKTUR,
    ROLE_STAFF_PUSAT,
    ROLE_MANAGER_CABANG,
    ROLE_STAFF_CABANG,
];

// ─── 2. Role Normalization (Backward Compatibility & Robust Mapping) ─────────
function normalizeRole(?string $rawRole): string {
    if (!$rawRole) return ROLE_STAFF_CABANG;
    $trimmed = trim($rawRole);
    return match($trimmed) {
        'Owner', 'Owner Perusahaan', 'Pemilik Usaha', 'Super Admin' => ROLE_OWNER,
        'Direktur'                                                  => ROLE_DIREKTUR,
        'Staff Keuangan Pusat', 'Staf Keuangan Pusat', 'Admin Keuangan' => ROLE_STAFF_PUSAT,
        'Manager Cabang', 'Manajer Cabang', 'Pengelola Cabang'      => ROLE_MANAGER_CABANG,
        'Staff Keuangan Cabang', 'Staf Keuangan Cabang', 'Staf', 'Kasir', 'Auditor Internal', 'Staf Kasir' => ROLE_STAFF_CABANG,
        default                                                     => $trimmed,
    };
}

// ─── 3. Granular Permission Matrix ───────────────────────────────────────────
const ROLE_PERMISSIONS = [
    ROLE_OWNER => [
        // Transaksi
        'transaction.view', 'transaction.create', 'transaction.update', 'transaction.delete', 'transaction.cancel',
        // Laporan
        'report.view', 'report.export', 'report.consolidated_view',
        // Cabang
        'branch.view', 'branch.create', 'branch.update', 'branch.deactivate',
        // Pengguna & Undangan
        'user.view', 'user.create', 'user.invite', 'user.update', 'user.deactivate', 'user.assign_branch',
        // Administrasi & Pengaturan
        'role.assign', 'permission.manage', 'business.settings_manage',
    ],
    ROLE_DIREKTUR => [
        // Pemantauan Eksekutif & Laporan Konsolidasi (Read-only Company-wide)
        'transaction.view',
        'report.view', 'report.export', 'report.consolidated_view',
        'branch.view',
    ],
    ROLE_STAFF_PUSAT => [
        // Transaksi Tingkat Pusat / Perusahaan
        'transaction.view', 'transaction.create', 'transaction.update',
        // Laporan
        'report.view', 'report.export', 'report.consolidated_view',
        // Cabang (Melihat seluruh cabang untuk akuntansi pusat)
        'branch.view',
    ],
    ROLE_MANAGER_CABANG => [
        // Transaksi (Cabang yang ditugaskan)
        'transaction.view', 'transaction.create', 'transaction.update',
        // Laporan (Cabang sendiri)
        'report.view',
        // Cabang (Melihat data cabangnya)
        'branch.view',
    ],
    ROLE_STAFF_CABANG => [
        // Transaksi harian (Cabang yang ditugaskan)
        'transaction.view', 'transaction.create', 'transaction.update',
    ],
];

// Mapping Legacy Permission Keys to Granular Keys
const LEGACY_PERMISSION_MAP = [
    'view_dashboard'     => ['transaction.view'],
    'view_all_cabang'    => ['branch.view'],
    'view_own_cabang'    => ['branch.view'],
    'manage_cabang'      => ['branch.create', 'branch.update'],
    'view_all_transaksi' => ['transaction.view'],
    'view_own_transaksi' => ['transaction.view'],
    'create_transaksi'   => ['transaction.create'],
    'edit_transaksi'     => ['transaction.update'],
    'delete_transaksi'   => ['transaction.delete'],
    'view_laporan'       => ['report.view'],
    'manage_users'       => ['user.view', 'user.create', 'user.invite'],
    'view_pengaturan'    => ['business.settings_manage'],
    'manage_pengaturan'  => ['business.settings_manage'],
    'super_admin'        => ['permission.manage'],
    'request_role'       => ['transaction.view'],
];

// ─── 4. Permission Checking Functions ────────────────────────────────────────

/**
 * Cek apakah user memiliki permission tertentu
 */
function can(string $permission, ?array $user = null): bool {
    global $current_user;
    $u = $user ?? $current_user;
    if (!$u) return false;
    
    // Pastikan user aktif
    if (isset($u['status']) && $u['status'] === 'Nonaktif') {
        return false;
    }

    $rawRole = $u['role'] ?? '';
    // Owner selalu memiliki izin mutlak ke seluruh fitur
    if ($rawRole === ROLE_OWNER || normalizeRole($rawRole) === ROLE_OWNER) {
        return true;
    }

    // Cek custom permissions jika ada (disimpan di company_users.permissions)
    if (!empty($u['permissions'])) {
        $userPerms = is_array($u['permissions']) ? $u['permissions'] : json_decode((string)$u['permissions'], true);
        if (is_array($userPerms)) {
            if (in_array($permission, $userPerms, true)) {
                return true;
            }
            if (isset(LEGACY_PERMISSION_MAP[$permission])) {
                foreach (LEGACY_PERMISSION_MAP[$permission] as $mapped) {
                    if (in_array($mapped, $userPerms, true)) {
                        return true;
                    }
                }
            }
            return false;
        }
    }

    $role = normalizeRole($rawRole);
    $rolePerms = ROLE_PERMISSIONS[$role] ?? [];

    // Cek langsung jika exact match
    if (in_array($permission, $rolePerms, true)) {
        return true;
    }

    // Cek jika permission adalah legacy alias
    if (isset(LEGACY_PERMISSION_MAP[$permission])) {
        foreach (LEGACY_PERMISSION_MAP[$permission] as $mapped) {
            if (in_array($mapped, $rolePerms, true)) {
                return true;
            }
        }
    }

    return false;
}

/**
 * Proteksi halaman/endpoint — Redirect dan set flash jika tidak punya permission
 */
function requirePermission(string $permission, string $redirect = 'dashboard.php'): void {
    if (!can($permission)) {
        if (function_exists('setFlash')) {
            setFlash('error', 'Akses ditolak: Anda tidak memiliki izin untuk tindakan atau halaman ini.');
        }
        header("Location: $redirect");
        exit;
    }
}

/**
 * Proteksi HTTP 403 Forbidden untuk direct request / API / AJAX
 */
function denyAccess(string $message = 'Akses ditolak: Anda tidak memiliki izin atau data berada di luar scope Anda.'): void {
    http_response_code(403);
    if (function_exists('setFlash')) {
        setFlash('error', $message);
    }
    header('Location: dashboard.php');
    exit;
}

// ─── 5. Scope & Data Isolation Engine ────────────────────────────────────────

/**
 * Cek apakah user memiliki scope global / seluruh cabang dalam perusahaannya
 */
function isCompanyWideScope(?array $user = null): bool {
    global $current_user;
    $u = $user ?? $current_user;
    if (!$u) return false;
    
    $role = normalizeRole($u['role'] ?? '');
    
    // Owner dan Direktur selalu company-wide scope
    if ($role === ROLE_OWNER || $role === ROLE_DIREKTUR) {
        return true;
    }
    
    // Staff Keuangan Pusat company-wide jika id_cabang NULL / 0 (Semua Cabang)
    if ($role === ROLE_STAFF_PUSAT && (empty($u['id_cabang']) || $u['id_cabang'] == 0)) {
        return true;
    }

    return false;
}

/**
 * Dapatkan daftar ID cabang yang sah diakses oleh user ini dalam perusahaannya.
 * Return:
 *   - null  : User memiliki akses ke seluruh cabang perusahaannya (company-wide scope)
 *   - array : Daftar ID cabang spesifik yang boleh diakses (e.g. [1] atau [1, 3])
 */
function getAllowedCabangIds(?array $user = null): ?array {
    global $current_user, $koneksi;
    $u = $user ?? $current_user;
    if (!$u) return [];

    $id_perusahaan = (int)($u['id_perusahaan'] ?? 0);
    if ($id_perusahaan <= 0) return [];

    // Mode satu toko: seluruh anggota memakai toko utama yang sama.
    $primary_store = getPrimaryStore($u);
    if ($primary_store) {
        return [(int)$primary_store['id_cabang']];
    }

    // Jika company-wide, return null (seluruh cabang perusahaan)
    if (isCompanyWideScope($u)) {
        return null;
    }

    $id_users = (int)($u['id_users'] ?? 0);
    $cabang_ids = [];

    // 1. Ambil dari tabel relasi user_branch_assignments jika ada
    if ($id_users > 0 && isset($koneksi) && $koneksi) {
        $stmt = mysqli_prepare($koneksi, "
            SELECT uba.id_cabang 
            FROM user_branch_assignments uba
            INNER JOIN cabang c ON uba.id_cabang = c.id_cabang
            WHERE uba.id_users = ? AND c.id_perusahaan = ? AND c.status = 'Aktif'
        ");
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, "ii", $id_users, $id_perusahaan);
            mysqli_stmt_execute($stmt);
            $res = mysqli_stmt_get_result($stmt);
            while ($row = mysqli_fetch_assoc($res)) {
                $cabang_ids[] = (int)$row['id_cabang'];
            }
            mysqli_stmt_close($stmt);
        }
    }

    // 2. Fallback ke kolom id_cabang user / company_user
    if (empty($cabang_ids) && !empty($u['id_cabang'])) {
        $primary_cid = (int)$u['id_cabang'];
        if ($primary_cid > 0) {
            $stmt_c = mysqli_prepare($koneksi, "SELECT id_cabang FROM cabang WHERE id_cabang = ? AND id_perusahaan = ?");
            if ($stmt_c) {
                mysqli_stmt_bind_param($stmt_c, "ii", $primary_cid, $id_perusahaan);
                mysqli_stmt_execute($stmt_c);
                if (mysqli_stmt_fetch($stmt_c)) {
                    $cabang_ids[] = $primary_cid;
                }
                mysqli_stmt_close($stmt_c);
            }
        }
    }

    return array_unique($cabang_ids);
}

/**
 * Validasi apakah cabang tertentu boleh diakses oleh user
 */
function hasCabangAccess(int $id_cabang, ?array $user = null): bool {
    global $current_user, $koneksi;
    $u = $user ?? $current_user;
    if (!$u || $id_cabang <= 0) return false;

    $id_perusahaan = (int)($u['id_perusahaan'] ?? 0);
    if ($id_perusahaan <= 0) return false;

    // Pastikan cabang tersebut milik perusahaan user
    $stmt = mysqli_prepare($koneksi, "SELECT id_cabang FROM cabang WHERE id_cabang = ? AND id_perusahaan = ?");
    if (!$stmt) return false;
    mysqli_stmt_bind_param($stmt, "ii", $id_cabang, $id_perusahaan);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    $exists = mysqli_num_rows($res) > 0;
    mysqli_stmt_close($stmt);

    if (!$exists) {
        return false;
    }

    // Jika scope company-wide, langsung izinkan
    if (isCompanyWideScope($u)) {
        return true;
    }

    $allowed = getAllowedCabangIds($u);
    return is_array($allowed) && in_array($id_cabang, $allowed, true);
}

/**
 * Helper untuk membangun SQL WHERE clause aman yang mengisolasi data per perusahaan & cabang
 * @param string $cabang_alias Contoh: "t.id_cabang" atau "c.id_cabang"
 */
function buildCabangWhereClause(string $cabang_alias, ?array $user = null): string {
    global $current_user, $koneksi;
    $u = $user ?? $current_user;
    if (!$u) return " 1=0 ";

    $id_perusahaan = (int)($u['id_perusahaan'] ?? 0);
    if ($id_perusahaan <= 0) return " 1=0 ";

    $allowed = getAllowedCabangIds($u);

    if ($allowed === null) {
        // Akses semua cabang milik perusahaannya
        return " $cabang_alias IN (SELECT id_cabang FROM cabang WHERE id_perusahaan = $id_perusahaan) ";
    }

    if (empty($allowed)) {
        // Tidak ada cabang yang ditugaskan
        return " 1=0 ";
    }

    $id_list = implode(',', array_map('intval', $allowed));
    return " $cabang_alias IN ($id_list) ";
}

/**
 * Dapatkan daftar cabang aktif yang dapat dipilih oleh user untuk dropdown form/filter
 */
function getAccessibleBranches(?array $user = null): array {
    global $current_user, $koneksi;
    $u = $user ?? $current_user;
    if (!$u || !isset($koneksi)) return [];

    $id_perusahaan = (int)($u['id_perusahaan'] ?? 0);
    if ($id_perusahaan <= 0) return [];

    // Mode UMKM: hanya satu toko utama yang ditampilkan/dipakai.
    $primary_store = getPrimaryStore($u);
    if ($primary_store) {
        return [$primary_store];
    }

    $allowed = getAllowedCabangIds($u);

    if ($allowed === null) {
        // Semua cabang aktif perusahaan
        $q = "SELECT id_cabang, nama_cabang, lokasi FROM cabang WHERE id_perusahaan = $id_perusahaan AND status = 'Aktif' ORDER BY nama_cabang ASC";
    } elseif (!empty($allowed)) {
        $id_list = implode(',', array_map('intval', $allowed));
        $q = "SELECT id_cabang, nama_cabang, lokasi FROM cabang WHERE id_perusahaan = $id_perusahaan AND id_cabang IN ($id_list) AND status = 'Aktif' ORDER BY nama_cabang ASC";
    } else {
        return [];
    }

    $res = mysqli_query($koneksi, $q);
    $branches = [];
    if ($res) {
        while ($row = mysqli_fetch_assoc($res)) {
            $branches[] = $row;
        }
    }
    return $branches;
}

/**
 * Deteksi apakah perusahaan berjalan dalam Mode Satu Toko (Single-Store)
 * Return: true jika cabang aktif <= 1, false jika multi-cabang (>= 2 cabang aktif)
 */
function isSingleStoreMode(?int $id_perusahaan = null): bool {
    global $current_user, $koneksi;
    $pid = $id_perusahaan ?? (int)($current_user['id_perusahaan'] ?? 0);
    if ($pid <= 0 || !isset($koneksi)) return true;

    $stmt = mysqli_prepare($koneksi, "SELECT COUNT(*) AS total FROM cabang WHERE id_perusahaan = ? AND status = 'Aktif'");
    if (!$stmt) return true;
    mysqli_stmt_bind_param($stmt, "i", $pid);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    $row = mysqli_fetch_assoc($res);
    mysqli_stmt_close($stmt);

    $total = (int)($row['total'] ?? 0);
    return $total <= 1;
}

/**
 * Ambil satu toko utama (mode UMKM) untuk perusahaan pengguna.
 * Semua anggota perusahaan memakai toko aktif pertama agar data tidak terpecah
 * ke cabang lama saat aplikasi beralih ke mode satu toko.
 */
function getPrimaryStore(?array $user = null): ?array {
    global $current_user, $koneksi;
    $u = $user ?? $current_user;
    if (!$u || !isset($koneksi)) return null;

    $id_perusahaan = (int)($u['id_perusahaan'] ?? 0);
    if ($id_perusahaan <= 0) return null;

    $stmt = mysqli_prepare($koneksi, "
        SELECT id_cabang, nama_cabang, lokasi, penanggung_jawab, kontak, status
        FROM cabang
        WHERE id_perusahaan = ? AND status = 'Aktif'
        ORDER BY id_cabang ASC
        LIMIT 1
    ");
    if (!$stmt) return null;
    mysqli_stmt_bind_param($stmt, "i", $id_perusahaan);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return $row ?: null;
}

// ─── 6. Audit Logging Helper ──────────────────────────────────────────────────

/**
 * Catat aksi sensitif keuangan dan administratif ke dalam audit trail
 */
function logAudit(
    mysqli $koneksi,
    string $action,
    string $entity_type,
    ?int $entity_id = null,
    ?string $details = null,
    ?array $user = null
): bool {
    global $current_user;
    $u = $user ?? $current_user;
    if (!$u) return false;

    $id_perusahaan = (int)($u['id_perusahaan'] ?? 0);
    $id_users      = (int)($u['id_users'] ?? 0);
    $username      = cleanInput($u['username'] ?? 'system');
    $ip_address    = cleanInput($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1');

    $stmt = mysqli_prepare($koneksi, "
        INSERT INTO audit_log (id_perusahaan, id_users, username, action, entity_type, entity_id, details, ip_address)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?)
    ");
    if (!$stmt) return false;

    mysqli_stmt_bind_param(
        $stmt,
        "iisssiss",
        $id_perusahaan,
        $id_users,
        $username,
        $action,
        $entity_type,
        $entity_id,
        $details,
        $ip_address
    );
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
    return $ok;
}

// ─── 7. UI Helper: Role Badge & Descriptions ─────────────────────────────────

// ─── 7. UI Helper: Role Badge & Descriptions ─────────────────────────────────

/**
 * Daftar modul hak akses granular untuk form pembuatan & edit pengelola.
 */
function getPermissionModules(): array {
    return [
        'transaksi' => [
            'key'   => 'transaksi',
            'label' => 'Mencatat & Mengelola Transaksi',
            'desc'  => 'Mencatat pemasukan, pembelian, pengeluaran, dan mengubah transaksi toko.',
            'perms' => ['transaction.view', 'transaction.create', 'transaction.update'],
            'default' => true,
        ],
        'hapus_transaksi' => [
            'key'   => 'hapus_transaksi',
            'label' => 'Menghapus Transaksi',
            'desc'  => 'Dapat menghapus catatan transaksi dari pembukuan.',
            'perms' => ['transaction.delete'],
            'default' => false,
        ],
        'laporan' => [
            'key'   => 'laporan',
            'label' => 'Melihat Laporan Keuangan',
            'desc'  => 'Membuka laporan keuangan dan mengunduh berkas laporan.',
            'perms' => ['report.view', 'report.export'],
            'default' => true,
        ],
        'pengaturan' => [
            'key'   => 'pengaturan',
            'label' => 'Kelola Pengaturan Toko',
            'desc'  => 'Mengubah profil bisnis, alamat, dan kontak toko.',
            'perms' => ['business.settings_manage'],
            'default' => false,
        ],
        'pengelola' => [
            'key'   => 'pengelola',
            'label' => 'Kelola Pengelola Lain',
            'desc'  => 'Melihat daftar staf dan menambah pengelola toko.',
            'perms' => ['user.view', 'user.create', 'user.update'],
            'default' => false,
        ],
    ];
}

function getRoleBadgeClass(string $role): string {
    $r = normalizeRole($role);
    if ($r === ROLE_OWNER) return 'badge-primary';
    if ($r === ROLE_DIREKTUR) return 'badge-info';
    return 'badge-secondary';
}

/**
 * Label ramah pengguna untuk role.
 * Jika role adalah teks yang dibuat owner (misal "Barista", "Kasir"), tampilkan teks tersebut.
 */
function getRoleLabel(string $role): string {
    $norm = normalizeRole($role);
    if ($norm === ROLE_OWNER) return 'Pemilik';
    if ($norm === ROLE_DIREKTUR) return 'Pengawas';
    if ($norm === ROLE_STAFF_PUSAT || $norm === ROLE_MANAGER_CABANG) return 'Admin';
    if ($norm === ROLE_STAFF_CABANG && $role === ROLE_STAFF_CABANG) return 'Kasir';
    return $role ?: 'Pengelola';
}

function getRoleDescription(string $role): string {
    $r = normalizeRole($role);
    return match($r) {
        ROLE_OWNER          => 'Pemilik usaha. Akses penuh ke seluruh fitur dan pengaturan toko.',
        ROLE_DIREKTUR       => 'Pengawas. Dapat melihat transaksi dan laporan keuangan tanpa mengubah data.',
        ROLE_STAFF_PUSAT    => 'Admin. Mencatat transaksi dan melihat laporan toko.',
        ROLE_MANAGER_CABANG => 'Admin. Mencatat transaksi dan melihat laporan toko.',
        ROLE_STAFF_CABANG   => 'Kasir. Mencatat transaksi harian toko.',
        default             => 'Pengelola toko dengan hak akses yang ditentukan oleh Pemilik.',
    };
}

/**
 * Ringkasan singkat hak akses untuk ditampilkan di tabel pengelola.
 */
function getRoleAccessSummary(string $role, ?array $member = null): string {
    $r = normalizeRole($role);
    if ($r === ROLE_OWNER) {
        return 'Semua fitur, pengelola, dan pengaturan';
    }
    
    // Cek custom permissions dari data member jika tersedia
    $permsRaw = $member['permissions'] ?? null;
    if (!empty($permsRaw)) {
        $perms = is_array($permsRaw) ? $permsRaw : json_decode((string)$permsRaw, true);
        if (is_array($perms)) {
            $labels = [];
            if (in_array('transaction.create', $perms, true)) $labels[] = 'Catat transaksi';
            if (in_array('transaction.delete', $perms, true)) $labels[] = 'Hapus transaksi';
            if (in_array('report.view', $perms, true)) $labels[] = 'Lihat laporan';
            if (in_array('business.settings_manage', $perms, true)) $labels[] = 'Pengaturan';
            if (in_array('user.create', $perms, true)) $labels[] = 'Kelola tim';
            return !empty($labels) ? implode(' · ', $labels) : 'Akses terbatas';
        }
    }

    return match ($r) {
        ROLE_DIREKTUR       => 'Lihat transaksi dan laporan',
        ROLE_STAFF_PUSAT    => 'Transaksi dan laporan',
        ROLE_MANAGER_CABANG => 'Transaksi dan laporan',
        ROLE_STAFF_CABANG   => 'Catat transaksi',
        default             => 'Hak akses operasional',
    };
}

// ─── 8. CSRF Protection Helpers ──────────────────────────────────────────────

function generateCsrfToken(): string {
    if (session_status() === PHP_SESSION_NONE) session_start();
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function validateCsrfToken(?string $token): bool {
    if (session_status() === PHP_SESSION_NONE) session_start();
    if (empty($_SESSION['csrf_token']) || empty($token)) return false;
    return hash_equals($_SESSION['csrf_token'], $token);
}

function csrfField(): string {
    $token = htmlspecialchars(generateCsrfToken(), ENT_QUOTES, 'UTF-8');
    return '<input type="hidden" name="csrf_token" value="' . $token . '">';
}
