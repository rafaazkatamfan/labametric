<?php
// laporan.php — Ringkasan laporan keuangan: saldo, laba, pengeluaran, pemasukan, transaksi
require_once __DIR__ . '/../auth_check.php';

// Validasi otorisasi: pengguna harus memiliki izin melihat laporan
requirePermission('report.view', 'dashboard.php');

$id_prs = $user_perusahaan_id;
$accessible_branches = getAccessibleBranches($current_user);
$can_consolidate = can('report.consolidated_view') && isCompanyWideScope($current_user);

// ─── Filter periode & cabang ─────────────────────────────────────────────────
$selected_cabang = isset($_GET['cabang']) && $_GET['cabang'] !== '' ? (int)$_GET['cabang'] : '';
$selected_bulan  = isset($_GET['bulan']) && $_GET['bulan'] !== '' ? (int)$_GET['bulan'] : (int)date('m');
$selected_tahun  = isset($_GET['tahun']) && $_GET['tahun'] !== '' ? (int)$_GET['tahun'] : (int)date('Y');

if ($selected_bulan < 1 || $selected_bulan > 12) $selected_bulan = (int)date('m');
if ($selected_tahun < 2000 || $selected_tahun > 2100) $selected_tahun = (int)date('Y');

// Mode satu toko: laporan selalu terikat ke toko utama.
if ($is_single_store && $primary_store_id > 0) {
    $selected_cabang = $primary_store_id;
}

// Otorisasi scope: tanpa izin konsolidasi, paksa ke cabang milik user saja.
if (!$can_consolidate) {
    $allowed_ids = getAllowedCabangIds($current_user);
    if (!empty($allowed_ids)) {
        if (empty($selected_cabang) || !in_array($selected_cabang, $allowed_ids, true)) {
            $selected_cabang = (int)$allowed_ids[0];
        }
    } else {
        $selected_cabang = -1; // Tidak punya akses cabang
    }
} elseif (!empty($selected_cabang) && !hasCabangAccess($selected_cabang)) {
    // Pencegahan parameter tampering: reset jika cabang di luar scope
    $selected_cabang = '';
}

// Scope transaksi: isolasi perusahaan + cabang yang boleh dilihat user
$trx_where = [
    "cb.id_perusahaan = " . (int)$id_prs,
    "cb.status = 'Aktif'",
    buildCabangWhereClause("t.id_cabang", $current_user),
];
if (!empty($selected_cabang) && $selected_cabang > 0) {
    $trx_where[] = "t.id_cabang = " . (int)$selected_cabang;
}
$trx_where_base = "WHERE " . implode(" AND ", $trx_where);

// ─── Helper tampilan ─────────────────────────────────────────────────────────
/**
 * Persen perbandingan vs periode sebelumnya; null jika pembanding kosong.
 */
function lapPct(float $cur, float $prev): ?float
{
    return ($prev > 0) ? (($cur - $prev) / $prev) * 100 : null;
}

/**
 * Catatan kecil di kartu: "<b>+12,5%</b> dari bulan lalu".
 */
function lapDeltaNote(?float $pct): string
{
    if ($pct === null || !is_finite($pct)) {
        return 'belum ada pembanding';
    }
    $tanda = $pct >= 0 ? '+' : '-';
    return '<b>' . $tanda . number_format(abs($pct), 1, ',', '.') . '%</b> dari bulan lalu';
}

/**
 * Inisial pertama untuk avatar kategori.
 */
function lapInisial(string $s): string
{
    $s = trim($s);
    if ($s === '') return '?';
    return function_exists('mb_substr') ? mb_strtoupper(mb_substr($s, 0, 1)) : strtoupper(substr($s, 0, 1));
}

/**
 * Dua inisial untuk avatar pengguna: "Rafa Azka" -> "RA".
 */
function lapInisialDua(string $s): string
{
    $bagian = preg_split('/\s+/', trim($s)) ?: [];
    if (empty($bagian)) return '?';
    $awal = lapInisial($bagian[0]);
    if (count($bagian) < 2) return $awal;
    return $awal . lapInisial((string)end($bagian));
}

/**
 * Tanggal ringkas, contoh: 13 Nov.
 */
function lapTanggalSingkat(string $tanggal): string
{
    $ts = strtotime($tanggal);
    if ($ts === false) return htmlspecialchars($tanggal);

    $bulan = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    return date('j', $ts) . ' ' . $bulan[(int)date('n', $ts)];
}

/**
 * Rentang periode ringkas: "01–30 Nov 2026".
 */
function lapRentang(string $awal, string $akhir): string
{
    $bulan = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    $a = strtotime($awal);
    $b = strtotime($akhir);
    if (!$a || !$b) return '-';

    if (date('n Y', $a) === date('n Y', $b)) {
        return date('j', $a) . '–' . date('j', $b) . ' ' . $bulan[(int)date('n', $b)] . ' ' . date('Y', $b);
    }
    return date('j', $a) . ' ' . $bulan[(int)date('n', $a)] . ' – ' . date('j', $b) . ' ' . $bulan[(int)date('n', $b)] . ' ' . date('Y', $b);
}

/**
 * Rupiah ringkas: "Rp 1,2 jt".
 */
function formatRupiahPendek($v): string
{
    $v = (float)$v;
    $tanda = $v < 0 ? '- ' : '';
    $a = abs($v);
    if ($a >= 1e9) return $tanda . 'Rp ' . number_format($a / 1e9, 1, ',', '.') . ' M';
    if ($a >= 1e6) return $tanda . 'Rp ' . number_format($a / 1e6, 1, ',', '.') . ' jt';
    if ($a >= 1e3) return $tanda . 'Rp ' . number_format($a / 1e3, 0, ',', '.') . ' rb';
    return $tanda . 'Rp ' . number_format($a, 0, ',', '.');
}

/**
 * Ambil beberapa kategori terbesar; sisanya digabung jadi "Lainnya".
 */
function lapKategori(array $rows, int $batas = 5): array
{
    if (empty($rows)) return [];

    $hasil = [];
    $total_semua = 0.0;
    $jml_semua   = 0;
    foreach ($rows as $r) {
        $total_semua += (float)$r['total'];
        $jml_semua   += (int)($r['jml'] ?? 0);
    }

    $batas = max(1, min($batas, count($rows)));
    $total_teratas = 0.0;
    $jml_teratas   = 0;
    for ($i = 0; $i < $batas; $i++) {
        $hasil[] = [
            'nama'  => ($rows[$i]['kategori'] !== null && $rows[$i]['kategori'] !== '') ? $rows[$i]['kategori'] : 'Tanpa Kategori',
            'total' => (float)$rows[$i]['total'],
            'jml'   => (int)($rows[$i]['jml'] ?? 0),
        ];
        $total_teratas += (float)$rows[$i]['total'];
        $jml_teratas   += (int)($rows[$i]['jml'] ?? 0);
    }

    if (count($rows) > $batas) {
        $hasil[] = ['nama' => 'Lainnya', 'total' => $total_semua - $total_teratas, 'jml' => $jml_semua - $jml_teratas];
    }

    return $hasil;
}

/**
 * Baris tren kecil (panah + persen) untuk kartu ringkasan.
 */
function stTren(?float $pct): string
{
    if ($pct === null || !is_finite($pct)) {
        return '<span class="st-trend is-flat">belum ada pembanding</span>';
    }
    $naik = $pct >= 0;
    $arah = $naik
        ? '<path stroke-linecap="round" stroke-linejoin="round" d="M7 17L17 7M9 7h8v8"></path>'
        : '<path stroke-linecap="round" stroke-linejoin="round" d="M7 7l10 10M17 9v8H9"></path>';

    return '<span class="st-trend ' . ($naik ? 'is-up' : 'is-down') . '">'
        . '<span class="st-trend-icon" aria-hidden="true"><svg fill="none" stroke="currentColor" viewBox="0 0 24 24">' . $arah . '</svg></span>'
        . '<b>' . ($naik ? '+' : '-') . number_format(abs($pct), 1, ',', '.') . '%</b> vs bulan lalu'
        . '</span>';
}

// ─── Periode: label, rentang, tab cepat ──────────────────────────────────────
$awal_periode  = sprintf('%04d-%02d-01', $selected_tahun, $selected_bulan);
$akhir_periode = date('Y-m-t', strtotime($awal_periode));
$periode_label = getNamaBulan($selected_bulan) . ' ' . $selected_tahun;
$rentang_label = lapRentang($awal_periode, $akhir_periode);

$bulan_ini = (int)date('n');
$tahun_ini = (int)date('Y');
$bulan_lalu = $bulan_ini - 1;
$tahun_lalu = $tahun_ini;
if ($bulan_lalu < 1) { $bulan_lalu = 12; $tahun_lalu--; }
$bulan_dua = $bulan_lalu - 1;
$tahun_dua = $tahun_lalu;
if ($bulan_dua < 1) { $bulan_dua = 12; $tahun_dua--; }

$tab_periode = [
    ['label' => 'Bulan ini',  'bulan' => $bulan_ini,  'tahun' => $tahun_ini],
    ['label' => 'Bulan lalu', 'bulan' => $bulan_lalu, 'tahun' => $tahun_lalu],
    ['label' => '2 bln lalu', 'bulan' => $bulan_dua,  'tahun' => $tahun_dua],
];

/**
 * URL laporan dengan periode & cabang aktif.
 */
function lapUrl(int $bulan, int $tahun, $cabang): string
{
    $q = ['bulan' => $bulan, 'tahun' => $tahun];
    if ($cabang !== '' && (int)$cabang > 0) $q['cabang'] = (int)$cabang;
    return 'laporan.php?' . http_build_query($q);
}

$excel_url = 'export_laporan.php?type=excel&bulan=' . $selected_bulan . '&tahun=' . $selected_tahun . '&cabang=' . urlencode((string)$selected_cabang);
$trx_url   = 'transaksi.php?bulan=' . $selected_bulan . '&tahun=' . $selected_tahun;
$can_export = can('report.export');

// ─── 1. Rekap bulan terpilih (pemasukan, pengeluaran, jumlah transaksi) ──────
$stmt_sum = mysqli_prepare($koneksi, "
    SELECT
        COALESCE(SUM(CASE WHEN t.jenis = 'Pemasukan'   THEN t.nominal ELSE 0 END), 0) AS total_in,
        COALESCE(SUM(CASE WHEN t.jenis = 'Pengeluaran' THEN t.nominal ELSE 0 END), 0) AS total_out,
        COUNT(t.id_transaksi) AS jml
    FROM transaksi t
    JOIN cabang cb ON t.id_cabang = cb.id_cabang
    {$trx_where_base} AND MONTH(t.tanggal) = ? AND YEAR(t.tanggal) = ?
");
mysqli_stmt_bind_param($stmt_sum, "ii", $selected_bulan, $selected_tahun);
mysqli_stmt_execute($stmt_sum);
$row_sum = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_sum));
mysqli_stmt_close($stmt_sum);

$sum_in  = (float)($row_sum['total_in'] ?? 0);
$sum_out = (float)($row_sum['total_out'] ?? 0);
$jml_trx = (int)($row_sum['jml'] ?? 0);
$laba    = $sum_in - $sum_out;
$margin  = ($sum_in > 0) ? ($laba / $sum_in) * 100 : 0;

// ─── 2. Bulan sebelumnya (pembanding delta kartu, lintas tahun dihitung) ─────
$prev_bulan = $selected_bulan - 1;
$prev_tahun = $selected_tahun;
if ($prev_bulan < 1) {
    $prev_bulan = 12;
    $prev_tahun--;
}

$stmt_prev = mysqli_prepare($koneksi, "
    SELECT
        COALESCE(SUM(CASE WHEN t.jenis = 'Pemasukan'   THEN t.nominal ELSE 0 END), 0) AS prev_in,
        COALESCE(SUM(CASE WHEN t.jenis = 'Pengeluaran' THEN t.nominal ELSE 0 END), 0) AS prev_out
    FROM transaksi t
    JOIN cabang cb ON t.id_cabang = cb.id_cabang
    {$trx_where_base} AND MONTH(t.tanggal) = ? AND YEAR(t.tanggal) = ?
");
mysqli_stmt_bind_param($stmt_prev, "ii", $prev_bulan, $prev_tahun);
mysqli_stmt_execute($stmt_prev);
$row_prev = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_prev));
mysqli_stmt_close($stmt_prev);

$prev_in  = (float)($row_prev['prev_in'] ?? 0);
$prev_out = (float)($row_prev['prev_out'] ?? 0);

$delta_laba = lapPct($laba, $prev_in - $prev_out);
$delta_in   = lapPct($sum_in, $prev_in);
$delta_out  = lapPct($sum_out, $prev_out);

// ─── 3. Saldo kas sampai akhir periode terpilih ──────────────────────────────
$stmt_saldo = mysqli_prepare($koneksi, "
    SELECT COALESCE(SUM(CASE WHEN t.jenis = 'Pemasukan' THEN t.nominal ELSE -t.nominal END), 0) AS saldo
    FROM transaksi t
    JOIN cabang cb ON t.id_cabang = cb.id_cabang
    {$trx_where_base} AND t.tanggal <= ?
");
mysqli_stmt_bind_param($stmt_saldo, "s", $akhir_periode);
mysqli_stmt_execute($stmt_saldo);
$row_saldo = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_saldo));
mysqli_stmt_close($stmt_saldo);
$saldo_kas = (float)($row_saldo['saldo'] ?? 0);

// Rata-rata pemasukan per hari pada periode
$hari_periode = (int)date('t', strtotime($awal_periode));
if ($selected_bulan === (int)date('n') && $selected_tahun === (int)date('Y')) {
    $hari_periode = max(1, (int)date('j'));
}
$rata_harian = $hari_periode > 0 ? $sum_in / $hari_periode : 0;

// ─── 4. Kategori pengeluaran (donut + legenda) ───────────────────────────────
$stmt_kat = mysqli_prepare($koneksi, "
    SELECT t.kategori AS kategori, SUM(t.nominal) AS total, COUNT(t.id_transaksi) AS jml
    FROM transaksi t
    JOIN cabang cb ON t.id_cabang = cb.id_cabang
    {$trx_where_base} AND t.jenis = 'Pengeluaran' AND MONTH(t.tanggal) = ? AND YEAR(t.tanggal) = ?
    GROUP BY t.kategori
    ORDER BY total DESC
");
mysqli_stmt_bind_param($stmt_kat, "ii", $selected_bulan, $selected_tahun);
mysqli_stmt_execute($stmt_kat);
$res_kat = mysqli_stmt_get_result($stmt_kat);
$expense_rows = $res_kat ? mysqli_fetch_all($res_kat, MYSQLI_ASSOC) : [];
mysqli_stmt_close($stmt_kat);

$kategori_biaya = lapKategori($expense_rows, 3);
$total_biaya    = 0.0;
foreach ($kategori_biaya as $kb) $total_biaya += (float)$kb['total'];

$top_biaya = $kategori_biaya[0] ?? null;
$top_share = ($top_biaya && $sum_out > 0) ? ((float)$top_biaya['total'] / $sum_out) * 100 : 0;

// Segmen donut (SVG): r=56, keliling 2πr
$donut_r = 56.0;
$donut_c = 2 * M_PI * $donut_r;
$donut_seg = [];
$jalan = 0.0;
foreach ($kategori_biaya as $i => $kb) {
    $porsi = ($total_biaya > 0) ? ((float)$kb['total'] / $total_biaya) : 0;
    $panjang = $porsi * $donut_c;
    $donut_seg[] = [
        'no'      => $i + 1,
        'panjang' => max(0, $panjang - 4),
        'offset'  => $jalan,
    ];
    $jalan += $panjang;
}

// ─── 5. Kategori pemasukan teratas (bar vertikal kartu pemasukan) ────────────
$stmt_kat_in = mysqli_prepare($koneksi, "
    SELECT t.kategori AS kategori, SUM(t.nominal) AS total, COUNT(t.id_transaksi) AS jml
    FROM transaksi t
    JOIN cabang cb ON t.id_cabang = cb.id_cabang
    {$trx_where_base} AND t.jenis = 'Pemasukan' AND MONTH(t.tanggal) = ? AND YEAR(t.tanggal) = ?
    GROUP BY t.kategori
    ORDER BY total DESC
");
mysqli_stmt_bind_param($stmt_kat_in, "ii", $selected_bulan, $selected_tahun);
mysqli_stmt_execute($stmt_kat_in);
$res_kat_in = mysqli_stmt_get_result($stmt_kat_in);
$income_rows = $res_kat_in ? mysqli_fetch_all($res_kat_in, MYSQLI_ASSOC) : [];
mysqli_stmt_close($stmt_kat_in);

$kategori_masuk = lapKategori($income_rows, 4);
$max_masuk = 0.0;
foreach ($kategori_masuk as $km) {
    if ((float)$km['total'] > $max_masuk) $max_masuk = (float)$km['total'];
}

// ─── 5b. Pemasukan 12 bulan terakhir (grafik ringkasan) ──────────────────────
$stmt_chart = mysqli_prepare($koneksi, "
    SELECT MONTH(t.tanggal) AS bulan, YEAR(t.tanggal) AS tahun, SUM(t.nominal) AS total
    FROM transaksi t
    JOIN cabang cb ON t.id_cabang = cb.id_cabang
    {$trx_where_base} AND t.jenis = 'Pemasukan'
      AND t.tanggal >= ? AND t.tanggal <= ?
    GROUP BY YEAR(t.tanggal), MONTH(t.tanggal)
    ORDER BY tahun, bulan
");
$chart_awal = date('Y-m-01', strtotime($awal_periode . ' -11 months'));
mysqli_stmt_bind_param($stmt_chart, "ss", $chart_awal, $akhir_periode);
mysqli_stmt_execute($stmt_chart);
$res_chart = mysqli_stmt_get_result($stmt_chart);
$chart_rows = $res_chart ? mysqli_fetch_all($res_chart, MYSQLI_ASSOC) : [];
mysqli_stmt_close($stmt_chart);

$chart_map = [];
foreach ($chart_rows as $cr) {
    $chart_map[(int)$cr['tahun'] . '-' . (int)$cr['bulan']] = (float)$cr['total'];
}

$bulan_singkat = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
$chart_bulanan = [];
$chart_max = 1.0;
$cursor = strtotime($chart_awal);
for ($i = 0; $i < 12; $i++) {
    $b = (int)date('n', $cursor);
    $t = (int)date('Y', $cursor);
    $total_b = $chart_map[$t . '-' . $b] ?? 0.0;
    if ($total_b > $chart_max) $chart_max = $total_b;
    $chart_bulanan[] = [
        'label' => $bulan_singkat[$b],
        'total' => $total_b,
        'aktif' => ($b === $selected_bulan && $t === $selected_tahun),
    ];
    $cursor = strtotime('+1 month', $cursor);
}

// ─── 6. Transaksi terakhir ───────────────────────────────────────────────────
$res_recent = mysqli_query($koneksi, "
    SELECT t.id_transaksi, t.tanggal, t.jenis, t.kategori, t.nominal, t.keterangan
    FROM transaksi t
    JOIN cabang cb ON t.id_cabang = cb.id_cabang
    {$trx_where_base}
    ORDER BY t.tanggal DESC, t.id_transaksi DESC
    LIMIT 8
");
$recent_trx = $res_recent ? mysqli_fetch_all($res_recent, MYSQLI_ASSOC) : [];
$recent_tampil = array_slice($recent_trx, 0, 4);

// ─── Identitas pengguna untuk sapaan ─────────────────────────────────────────
$nama_lengkap = trim((string)($current_user['nama_lengkap'] ?? 'Pengguna')) ?: 'Pengguna';
$nama_depan   = explode(' ', $nama_lengkap)[0] ?: 'Pengguna';
$avatar_teks  = lapInisialDua($nama_lengkap);
$scope_label  = (!$is_single_store && empty($selected_cabang)) ? 'Semua Cabang' : $primary_store_name;
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= $is_single_store ? 'Laporan Keuangan Usaha' : 'Laporan Konsolidasi' ?> — LabaMetric</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="../assets/css/style.css?v=steadi1">
</head>
<body class="st-body">
<div class="app-container">

  <!-- Sidebar -->
  <?php include __DIR__ . '/../includes/sidebar.php'; ?>

  <div class="main-wrapper st-shell">
    <main class="page-container st-page">

      <!-- ─── Bar atas ─── -->
      <header class="st-topbar">
        <a href="dashboard.php" class="st-brand" aria-label="Beranda LabaMetric">
          <span class="st-brand-mark" aria-hidden="true">
            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 7h16M4 12h11M4 17h7"></path></svg>
          </span>
          <b>LabaMetric</b>
        </a>

        <nav class="st-nav" aria-label="Navigasi laporan">
          <a href="laporan.php" class="is-active" aria-current="page">Ringkasan</a>
          <a href="<?= htmlspecialchars($trx_url) ?>">Transaksi</a>
          <?php if ($can_export): ?>
            <a href="<?= htmlspecialchars($excel_url) ?>">Ekspor</a>
          <?php endif; ?>
        </nav>

        <div class="st-top-actions">
          <a href="<?= htmlspecialchars(lapUrl($selected_bulan, $selected_tahun, $selected_cabang)) ?>" class="st-icon-btn" title="Muat ulang" aria-label="Muat ulang">
            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M20 11a8 8 0 10-2.3 5.7M20 4v7h-7"></path></svg>
          </a>
          <?php if (can('business.settings_manage')): ?>
            <a href="pengaturan.php" class="st-icon-btn" title="Pengaturan" aria-label="Pengaturan">
              <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 15.5a3.5 3.5 0 100-7 3.5 3.5 0 000 7z"></path><path stroke-linecap="round" stroke-linejoin="round" d="M19.4 15a1.7 1.7 0 00.34 1.88l.06.06-2.83 2.83-.06-.06a1.7 1.7 0 00-1.88-.34 1.7 1.7 0 00-1.03 1.56V21h-4v-.09A1.7 1.7 0 008.94 19.4a1.7 1.7 0 00-1.88.34l-.06.06-2.83-2.83.06-.06A1.7 1.7 0 004.57 15a1.7 1.7 0 00-1.56-1.03H3v-4h.09A1.7 1.7 0 004.6 8.94a1.7 1.7 0 00-.34-1.88L4.2 7l2.83-2.83.06.06A1.7 1.7 0 008.97 4.6 1.7 1.7 0 0010 3.04V3h4v.09a1.7 1.7 0 001.03 1.56 1.7 1.7 0 001.88-.34l.06-.06L19.8 7l-.06.06a1.7 1.7 0 00-.34 1.88A1.7 1.7 0 0020.96 10H21v4h-.09A1.7 1.7 0 0019.4 15z"></path></svg>
            </a>
          <?php endif; ?>
          <span class="st-lang" title="Bahasa Indonesia">ID</span>
          <a href="profil.php" class="st-user" title="Profil <?= htmlspecialchars($nama_lengkap) ?>" aria-label="Buka profil">
            <?= htmlspecialchars($avatar_teks) ?>
          </a>
        </div>
      </header>

      <!-- ─── Judul halaman ─── -->
      <div class="st-head">
        <div class="st-head-text">
          <h1>Ringkasan Keuangan</h1>
          <p>Informasi keuangan terkini untuk membantu Anda mengambil keputusan.</p>
        </div>

        <form method="GET" action="laporan.php" class="st-period no-print">
          <?php if ($selected_cabang !== '' && (int)$selected_cabang > 0): ?>
            <input type="hidden" name="cabang" value="<?= (int)$selected_cabang ?>">
          <?php endif; ?>
          <svg class="st-period-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path></svg>
          <select name="bulan" onchange="this.form.submit()" aria-label="Pilih bulan">
            <?php for ($b = 1; $b <= 12; $b++): ?>
              <option value="<?= $b ?>" <?= $selected_bulan === $b ? 'selected' : '' ?>><?= htmlspecialchars(getNamaBulan($b)) ?></option>
            <?php endfor; ?>
          </select>
          <select name="tahun" onchange="this.form.submit()" aria-label="Pilih tahun">
            <?php $cur_y = (int)date('Y'); for ($y = $cur_y; $y >= $cur_y - 4; $y--): ?>
              <option value="<?= $y ?>" <?= $selected_tahun === $y ? 'selected' : '' ?>><?= $y ?></option>
            <?php endfor; ?>
          </select>
          <svg class="st-period-chevron" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6"></path></svg>
        </form>
      </div>

      

      <?php include __DIR__ . '/../includes/flash.php'; ?>

      <!-- ─── Grid kartu ─── -->
      <section class="st-grid" id="ringkasan">
        <div class="st-left">

          <!-- Saldo kas -->
          <article class="st-card st-balance">
            <div class="st-card-head">
              <span class="st-card-title">
                <span class="st-card-icon" aria-hidden="true"><svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 7.5A2.5 2.5 0 016.5 5H19v14H6.5A2.5 2.5 0 014 16.5v-9zM4 8h16M16 13h3"></path></svg></span>
                Saldo Kas
              </span>

              <?php if (!$is_single_store && $can_consolidate && count($accessible_branches) > 1): ?>
                <form method="GET" action="laporan.php" class="st-scope no-print">
                  <input type="hidden" name="bulan" value="<?= (int)$selected_bulan ?>">
                  <input type="hidden" name="tahun" value="<?= (int)$selected_tahun ?>">
                  <select name="cabang" onchange="this.form.submit()" aria-label="Filter cabang">
                    <option value="">Semua Cabang</option>
                    <?php foreach ($accessible_branches as $cb): ?>
                      <option value="<?= (int)$cb['id_cabang'] ?>" <?= (int)$selected_cabang === (int)$cb['id_cabang'] ? 'selected' : '' ?>><?= htmlspecialchars($cb['nama_cabang']) ?></option>
                    <?php endforeach; ?>
                  </select>
                  <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6"></path></svg>
                </form>
              <?php else: ?>
                <span class="st-scope-static">
                  <?= htmlspecialchars($scope_label) ?>
                  <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6"></path></svg>
                </span>
              <?php endif; ?>
            </div>

            <div class="st-balance-main">
              <div class="st-balance-row">
                <strong class="st-balance-value" data-mask title="<?= formatRupiah($saldo_kas) ?>"><?= formatRupiah($saldo_kas) ?></strong>
                <button type="button" class="st-eye" data-mask-toggle aria-pressed="false" aria-label="Sembunyikan nominal">
                  <svg class="is-eye" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M2.5 12S6 5.5 12 5.5 21.5 12 21.5 12 18 18.5 12 18.5 2.5 12 2.5 12z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                  <svg class="is-eye-off" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3 3l18 18M10.6 6.1A9.9 9.9 0 0112 6c6 0 9.5 6 9.5 6a17 17 0 01-2.3 3M6.3 7.9A17 17 0 002.5 12S6 18 12 18a9.7 9.7 0 004.2-.9M9.9 9.9a3 3 0 004.2 4.2"></path></svg>
                </button>
              </div>
              <?= stTren($delta_laba) ?>
            </div>

            <div class="st-pixels" aria-hidden="true">
              <span></span><span></span><span></span><span></span><span></span><span></span>
              <span></span><span></span><span></span><span></span><span></span><span></span>
              <span></span><span></span><span></span><span></span><span></span><span></span>
            </div>

            <div class="st-balance-actions no-print">
              <?php if (can('transaction.create')): ?>
                <a href="transaksi.php" class="st-btn st-btn-dark">
                  <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14M5 12h14"></path></svg>
                  Catat Transaksi
                </a>
              <?php endif; ?>
              <a href="<?= htmlspecialchars($trx_url) ?>" class="st-btn">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M21 3L10 14m0 0V7m0 7h7M4 17v2a2 2 0 002 2h12a2 2 0 002-2v-2"></path></svg>
                Lihat Transaksi
              </a>
              <?php if ($can_export): ?>
                <a href="<?= htmlspecialchars($excel_url) ?>" class="st-btn">
                  <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
                  Unduh Excel
                </a>
              <?php endif; ?>
            </div>
          </article>

          <!-- Grafik pemasukan -->
          <article class="st-card st-chart" id="pemasukan">
            <div class="st-card-head">
              <div>
                <h2 class="st-card-h">Ringkasan Pemasukan</h2>
                <div class="st-chart-total">
                  <strong data-mask><?= formatRupiah($sum_in) ?></strong>
                  <?= stTren($delta_in) ?>
                </div>
              </div>
              <span class="st-pill"><?= htmlspecialchars($periode_label) ?></span>
            </div>

            <div class="st-chart-area">
              <div class="st-chart-y" aria-hidden="true">
                <span>100%</span><span>75%</span><span>50%</span><span>25%</span><span>0%</span>
              </div>
              <div class="st-chart-plot">
                <?php foreach ($chart_bulanan as $cm): ?>
                  <?php $tinggi = max(2, ($cm['total'] / $chart_max) * 100); ?>
                  <div class="st-bar-wrap" title="<?= htmlspecialchars($cm['label']) ?> &mdash; <?= formatRupiah($cm['total']) ?>">
                    <div class="st-bar <?= $cm['aktif'] ? 'is-active' : '' ?>" style="height: <?= round($tinggi, 1) ?>%;">
                      <?php if ($cm['aktif']): ?>
                        <span class="st-bar-label"><?= formatRupiahPendek($cm['total']) ?></span>
                      <?php endif; ?>
                    </div>
                    <span class="st-bar-x"><?= htmlspecialchars($cm['label']) ?></span>
                  </div>
                <?php endforeach; ?>
              </div>
            </div>
          </article>

        </div>

        <div class="st-right">

          <!-- Pemasukan & pengeluaran -->
          <div class="st-minis">
            <article class="st-card st-mini">
              <div class="st-card-head">
                <span class="st-card-title">
                  <span class="st-card-icon is-in" aria-hidden="true"><svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14M5 12l7 7 7-7"></path></svg></span>
                  Pemasukan
                </span>
              </div>
              <strong class="st-mini-value" data-mask><?= formatRupiah($sum_in) ?></strong>
              <?= stTren($delta_in) ?>
            </article>

            <article class="st-card st-mini">
              <div class="st-card-head">
                <span class="st-card-title">
                  <span class="st-card-icon is-out" aria-hidden="true"><svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 19V5M5 12l7-7 7 7"></path></svg></span>
                  Total Pengeluaran
                </span>
              </div>
              <strong class="st-mini-value" data-mask><?= formatRupiah($sum_out) ?></strong>
              <?= stTren($delta_out) ?>
            </article>
          </div>

          <!-- Laba bersih -->
          <article class="st-card st-profit">
            <div class="st-card-head">
              <span class="st-card-title">
                <span class="st-card-icon" aria-hidden="true"><svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16l5-5 3.5 3.5L20 7M15 7h5v5"></path></svg></span>
                Laba Bersih
              </span>
            </div>
            <strong class="st-mini-value" data-mask><?= formatRupiah($laba) ?></strong>
            <?= stTren($delta_laba) ?>

            <div class="st-split-bar" aria-hidden="true">
              <span class="st-split-dark" style="width: <?= round(min(100, $sum_in > 0 ? ($sum_out / $sum_in) * 100 : 0), 1) ?>%"></span>
              <span class="st-split-green" style="width: <?= round(min(100, max(0, $margin)), 1) ?>%"></span>
            </div>
            <div class="st-split-legend">
              <span><i class="dot-dark"></i>Pengeluaran <b><?= number_format($sum_in > 0 ? ($sum_out / $sum_in) * 100 : 0, 0, ',', '.') ?>%</b></span>
              <span><i class="dot-green"></i>Laba <b><?= number_format($margin, 0, ',', '.') ?>%</b></span>
              <span><i class="dot-soft"></i>Pemasukan <b>100%</b></span>
            </div>
          </article>

          <!-- Kartu laporan (aksen hijau, dulu oranye) -->
          <article class="st-report">
            <div class="st-report-paper" aria-hidden="true">
              <span></span><span></span><span></span>
            </div>
            <span class="st-report-tag">Laporan</span>
            <h3>Ringkasan Periode</h3>
            <p><?= htmlspecialchars($periode_label) ?></p>
            <div class="st-report-cols">
              <div><span>Pemasukan</span><b><?= formatRupiahPendek($sum_in) ?></b></div>
              <div><span>Pengeluaran</span><b><?= formatRupiahPendek($sum_out) ?></b></div>
              <div><span>Laba Bersih</span><b><?= formatRupiahPendek($laba) ?></b></div>
            </div>
          </article>

          <!-- Rincian pengeluaran (kartu gelap) -->
          <article class="st-dark" id="pengeluaran">
            <div class="st-dark-head">
              <h2>Rincian Pengeluaran</h2>
              <a href="<?= htmlspecialchars($trx_url) ?>" class="st-dark-link no-print">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14M5 12h14"></path></svg>
                Lihat Semua
              </a>
            </div>

            <?php if (!empty($kategori_biaya)): ?>
              <div class="st-goals">
                <?php foreach ($kategori_biaya as $kb): ?>
                  <?php $porsi = $total_biaya > 0 ? ((float)$kb['total'] / $total_biaya) * 100 : 0; ?>
                  <div class="st-goal">
                    <span class="st-goal-icon" aria-hidden="true"><svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M20 12l-8 8-8-8V4h8l8 8z"></path><circle cx="8.5" cy="8.5" r="1.2"></circle></svg></span>
                    <div class="st-goal-main">
                      <div class="st-goal-top">
                        <b title="<?= htmlspecialchars($kb['nama']) ?>"><?= htmlspecialchars($kb['nama']) ?></b>
                        <span><?= number_format($porsi, 0, ',', '.') ?>%</span>
                        <em data-mask><?= formatRupiahPendek($kb['total']) ?> / <?= formatRupiahPendek($total_biaya) ?></em>
                      </div>
                      <div class="st-goal-track"><span style="width: <?= round($porsi, 1) ?>%"></span></div>
                    </div>
                    <svg class="st-goal-chevron" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6"></path></svg>
                  </div>
                <?php endforeach; ?>
              </div>
            <?php else: ?>
              <div class="st-empty">
                Belum ada pengeluaran pada <?= htmlspecialchars($periode_label) ?>.
                <?php if (can('transaction.create')): ?>
                  <a href="transaksi.php">Catat pengeluaran</a>
                <?php endif; ?>
              </div>
            <?php endif; ?>
          </article>

        </div>
      </section>

    </main>
  </div>
</div>

<script>
(function () {
  var toggle = document.querySelector('[data-mask-toggle]');
  if (toggle) {
    toggle.addEventListener('click', function () {
      var masked = document.body.classList.toggle('st-masked');
      toggle.setAttribute('aria-pressed', masked ? 'true' : 'false');
      toggle.setAttribute('aria-label', masked ? 'Tampilkan nominal' : 'Sembunyikan nominal');
      var items = document.querySelectorAll('[data-mask]');
      for (var i = 0; i < items.length; i++) {
        items[i].classList.toggle('is-masked', masked);
      }
    });
  }
})();
</script>
</body>
</html>
