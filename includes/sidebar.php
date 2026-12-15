<?php
// includes/sidebar.php — Navigasi aplikasi mode UMKM (satu toko)
$current_page = basename($_SERVER['PHP_SELF']);
$norm_role = normalizeRole($current_user['role'] ?? '');
$store_label = $primary_store_name ?? ($current_user['nama_cabang'] ?? 'Toko Utama');
?>
<div class="sidebar-backdrop" id="sidebarBackdrop"></div>

<aside class="app-sidebar" id="appSidebar">
  <div class="sidebar-header">
    <div class="brand-logo-wrapper">
      <div class="brand-icon-box">LM</div>
      <div class="brand-title">
        LabaMetric
        <span class="brand-tagline"><?= htmlspecialchars($store_label) ?></span>
      </div>
    </div>
  </div>

  <nav class="sidebar-nav">
    <div class="nav-section">
      <div class="nav-section-title">Menu</div>
      <ul class="nav-list">
        <li class="nav-item">
          <a href="dashboard.php" data-label="Beranda" class="nav-link <?= $current_page === 'dashboard.php' ? 'active' : '' ?>">
            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
              <path stroke-linecap="round" stroke-linejoin="round" d="M3 10.5L12 3l9 7.5M5 9.5V21h5v-6h4v6h5V9.5"></path>
            </svg>
            <span>Beranda</span>
          </a>
        </li>

        <?php if (can('transaction.view')): ?>
        <li class="nav-item">
          <a href="transaksi.php" data-label="Transaksi" class="nav-link <?= in_array($current_page, ['transaksi.php', 'detail_transaksi.php'], true) ? 'active' : '' ?>">
            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
              <path stroke-linecap="round" stroke-linejoin="round" d="M7 4h10a2 2 0 012 2v14l-3-2-3 2-3-2-3 2V6a2 2 0 012-2z"></path>
              <path stroke-linecap="round" stroke-linejoin="round" d="M9 9h6M9 13h4"></path>
            </svg>
            <span>Transaksi</span>
          </a>
        </li>
        <?php endif; ?>

        <?php if (can('transaction.view')): ?>
        <li class="nav-item">
          <a href="buku_catatan.php" data-label="Catatan" class="nav-link <?= $current_page === 'buku_catatan.php' ? 'active' : '' ?>">
            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
              <path stroke-linecap="round" stroke-linejoin="round" d="M5 4.5A1.5 1.5 0 016.5 3H19v18H6.5A1.5 1.5 0 015 19.5v-15z"></path>
              <path stroke-linecap="round" stroke-linejoin="round" d="M9 7h6M9 11h6M9 15h4"></path>
              <path stroke-linecap="round" stroke-linejoin="round" d="M5 17h14"></path>
            </svg>
            <span>Catatan</span>
          </a>
        </li>
        <?php endif; ?>

        <?php if (can('report.view')): ?>
        <li class="nav-item">
          <a href="laporan.php" data-label="Laporan" class="nav-link <?= $current_page === 'laporan.php' ? 'active' : '' ?>">
            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
              <path stroke-linecap="round" stroke-linejoin="round" d="M4 20V4M4 20h16"></path>
              <path stroke-linecap="round" stroke-linejoin="round" d="M8 16v-5M12 16V8M16 16v-3M20 16v-7"></path>
            </svg>
            <span>Laporan</span>
          </a>
        </li>
        <?php endif; ?>
      </ul>
    </div>

    <?php if (can('user.view') || can('business.settings_manage')): ?>
    <div class="nav-section">
      <div class="nav-section-title">Kelola</div>
      <ul class="nav-list">
        <?php if (can('user.view')): ?>
        <li class="nav-item">
          <a href="pengguna.php" data-label="Pengelola &amp; Hak Akses" class="nav-link <?= $current_page === 'pengguna.php' ? 'active' : '' ?>">
            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
              <path stroke-linecap="round" stroke-linejoin="round" d="M16 19v-1.5a3.5 3.5 0 00-3.5-3.5h-4A3.5 3.5 0 005 17.5V19"></path>
              <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 11a3.5 3.5 0 100-7 3.5 3.5 0 000 7z"></path>
              <path stroke-linecap="round" stroke-linejoin="round" d="M17 8h4M19 6v4"></path>
            </svg>
            <span>Pengelola &amp; Hak Akses</span>
          </a>
        </li>
        <?php endif; ?>

        <?php if (can('business.settings_manage')): ?>
        <li class="nav-item">
          <a href="pengaturan.php" data-label="Pengaturan" class="nav-link <?= $current_page === 'pengaturan.php' ? 'active' : '' ?>">
            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
              <path stroke-linecap="round" stroke-linejoin="round" d="M12 15.5a3.5 3.5 0 100-7 3.5 3.5 0 000 7z"></path>
              <path stroke-linecap="round" stroke-linejoin="round" d="M19.4 15a1.7 1.7 0 00.34 1.88l.06.06-2.83 2.83-.06-.06a1.7 1.7 0 00-1.88-.34 1.7 1.7 0 00-1.03 1.56V21h-4v-.09A1.7 1.7 0 008.94 19.4a1.7 1.7 0 00-1.88.34l-.06.06-2.83-2.83.06-.06A1.7 1.7 0 004.57 15a1.7 1.7 0 00-1.56-1.03H3v-4h.09A1.7 1.7 0 004.6 8.94a1.7 1.7 0 00-.34-1.88L4.2 7l2.83-2.83.06.06A1.7 1.7 0 008.97 4.6 1.7 1.7 0 0010 3.04V3h4v.09a1.7 1.7 0 001.03 1.56 1.7 1.7 0 001.88-.34l.06-.06L19.8 7l-.06.06a1.7 1.7 0 00-.34 1.88A1.7 1.7 0 0020.96 10H21v4h-.09A1.7 1.7 0 0019.4 15z"></path>
            </svg>
            <span>Pengaturan</span>
          </a>
        </li>
        <?php endif; ?>
      </ul>
    </div>
    <?php endif; ?>
  </nav>

  <div class="sidebar-footer">
    <ul class="nav-list">
      <li class="nav-item">
        <a href="profil.php" data-label="Profil" class="nav-link <?= $current_page === 'profil.php' ? 'active' : '' ?>">
          <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"></path>
          </svg>
          <span>Profil</span>
        </a>
      </li>
      <li class="nav-item">
        <a href="logout.php" data-label="Keluar" class="nav-link" onclick="return confirm('Keluar dari akun ini?');">
          <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="M15 16l4-4-4-4M19 12H9M11 20H6a2 2 0 01-2-2V6a2 2 0 012-2h5"></path>
          </svg>
          <span>Keluar</span>
        </a>
      </li>
    </ul>

    <div class="user-profile-badge">
      <div class="user-avatar">
        <?= htmlspecialchars(strtoupper(substr($current_user['nama_lengkap'] ?? 'US', 0, 2))) ?>
      </div>
      <div class="user-meta">
        <div class="user-name"><?= htmlspecialchars($current_user['nama_lengkap'] ?? 'Pengguna') ?></div>
        <div class="user-role"><?= htmlspecialchars(getRoleLabel($norm_role)) ?></div>
      </div>
    </div>
  </div>
</aside>

<!-- Navigasi bawah khusus ponsel -->
<nav class="mobile-tabbar" aria-label="Navigasi utama">
  <a href="dashboard.php" class="mobile-tab <?= $current_page === 'dashboard.php' ? 'active' : '' ?>">
    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
      <path stroke-linecap="round" stroke-linejoin="round" d="M3 10.5L12 3l9 7.5M5 9.5V21h5v-6h4v6h5V9.5"></path>
    </svg>
    <span>Beranda</span>
  </a>
  <a href="transaksi.php" class="mobile-tab <?= $current_page === 'transaksi.php' ? 'active' : '' ?>">
    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
      <path stroke-linecap="round" stroke-linejoin="round" d="M7 4h10a2 2 0 012 2v14l-3-2-3 2-3-2-3 2V6a2 2 0 012-2z"></path>
      <path stroke-linecap="round" stroke-linejoin="round" d="M9 9h6M9 13h4"></path>
    </svg>
    <span>Transaksi</span>
  </a>
  <a href="buku_catatan.php" class="mobile-tab <?= $current_page === 'buku_catatan.php' ? 'active' : '' ?>">
    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
      <path stroke-linecap="round" stroke-linejoin="round" d="M5 4.5A1.5 1.5 0 016.5 3H19v18H6.5A1.5 1.5 0 015 19.5v-15z"></path>
      <path stroke-linecap="round" stroke-linejoin="round" d="M9 7h6M9 11h6M9 15h4"></path>
    </svg>
    <span>Catatan</span>
  </a>
  <a href="profil.php" class="mobile-tab <?= $current_page === 'profil.php' ? 'active' : '' ?>">
    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
      <path stroke-linecap="round" stroke-linejoin="round" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"></path>
    </svg>
    <span>Profil</span>
  </a>
</nav>
