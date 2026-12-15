<?php
// includes/header.php — Top bar ringkas untuk mode satu toko
$store_label = $primary_store_name ?? ($current_user['nama_cabang'] ?? 'Toko Utama');
$first_name  = explode(' ', trim($current_user['nama_lengkap'] ?? 'Pengguna'))[0] ?: 'Pengguna';
?>
<header class="top-header">
  <div class="header-left">
    <button class="mobile-menu-btn" id="mobileMenuToggle" aria-label="Buka menu">
      <svg width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
        <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16"></path>
      </svg>
    </button>

    <div class="header-greeting">
      Selamat datang, <strong><?= htmlspecialchars($first_name) ?></strong>
    </div>

    <div class="header-branch-pill" title="Toko aktif">
      <svg width="14" height="14" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
        <path stroke-linecap="round" stroke-linejoin="round" d="M4 9l1.5-5h13L20 9M4 9h16M5 9v11h14V9M9 20v-6h6v6"></path>
      </svg>
      <span><?= htmlspecialchars($store_label) ?></span>
    </div>
  </div>

  <div class="header-right">
    <?php if (!empty($user_has_multiple_companies)): ?>
      <a href="pilih_perusahaan.php?switch=1" class="btn btn-sm btn-secondary">
        <svg width="13" height="13" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
          <path stroke-linecap="round" stroke-linejoin="round" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4"></path>
        </svg>
        <span>Ganti Usaha</span>
      </a>
    <?php endif; ?>

    <div class="header-date-badge">
      <svg width="14" height="14" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
        <path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path>
      </svg>
      <span><?= date('d') . ' ' . getNamaBulan(date('m')) . ' ' . date('Y') ?></span>
    </div>
  </div>
</header>
