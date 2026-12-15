<?php
// export_laporan.php - Export consolidated report to Excel / CSV with RBAC and Tenant Isolation
require_once __DIR__ . '/../auth_check.php';

// Validasi otorisasi: pengguna harus memiliki izin report.export
requirePermission('report.export', 'laporan.php');

$id_prs = $user_perusahaan_id;
$can_consolidate = can('report.consolidated_view') && isCompanyWideScope($current_user);

$selected_cabang = isset($_GET['cabang']) && $_GET['cabang'] !== '' ? (int)$_GET['cabang'] : '';
$selected_bulan  = isset($_GET['bulan']) && $_GET['bulan'] !== '' ? (int)$_GET['bulan'] : (int)date('m');
$selected_tahun  = isset($_GET['tahun']) && $_GET['tahun'] !== '' ? (int)$_GET['tahun'] : (int)date('Y');

// Mode satu toko: ekspor selalu dari toko utama.
if ($is_single_store && $primary_store_id > 0) {
    $selected_cabang = $primary_store_id;
}

// Otorisasi Scope Cabang untuk ekspor
if (!$can_consolidate) {
    $allowed_ids = getAllowedCabangIds($current_user);
    if (!empty($allowed_ids)) {
        if (!empty($selected_cabang) && in_array($selected_cabang, $allowed_ids, true)) {
            // Cabang valid
        } else {
            $selected_cabang = (int)$allowed_ids[0];
        }
    } else {
        $selected_cabang = -1;
    }
} elseif (!empty($selected_cabang) && !hasCabangAccess($selected_cabang)) {
    $selected_cabang = '';
}

// Bangun WHERE clause aman
$branch_where = ["c.id_perusahaan = $id_prs", "c.status = 'Aktif'"];
$branch_where[] = buildCabangWhereClause("c.id_cabang", $current_user);

if (!empty($selected_cabang) && $selected_cabang > 0) {
    $branch_where[] = "c.id_cabang = $selected_cabang";
}
$branch_where_sql = "WHERE " . implode(" AND ", $branch_where);

$query_consolidation = "
    SELECT 
        c.nama_cabang,
        c.lokasi,
        COALESCE(t_in.pemasukan, 0) AS total_pemasukan,
        COALESCE(t_out.pengeluaran, 0) AS total_pengeluaran
    FROM cabang c
    LEFT JOIN (
        SELECT t.id_cabang, SUM(t.nominal) AS pemasukan 
        FROM transaksi t
        JOIN cabang cb ON t.id_cabang = cb.id_cabang
        WHERE cb.id_perusahaan = $id_prs AND t.jenis = 'Pemasukan' AND MONTH(t.tanggal) = $selected_bulan AND YEAR(t.tanggal) = $selected_tahun
        GROUP BY t.id_cabang
    ) t_in ON c.id_cabang = t_in.id_cabang
    LEFT JOIN (
        SELECT t.id_cabang, SUM(t.nominal) AS pengeluaran 
        FROM transaksi t
        JOIN cabang cb ON t.id_cabang = cb.id_cabang
        WHERE cb.id_perusahaan = $id_prs AND t.jenis = 'Pengeluaran' AND MONTH(t.tanggal) = $selected_bulan AND YEAR(t.tanggal) = $selected_tahun
        GROUP BY t.id_cabang
    ) t_out ON c.id_cabang = t_out.id_cabang
    $branch_where_sql
    ORDER BY c.nama_cabang ASC
";

$res = mysqli_query($koneksi, $query_consolidation);

logAudit(
    $koneksi,
    'report.export',
    'laporan',
    null,
    "Ekspor laporan keuangan periode " . getNamaBulan($selected_bulan) . " $selected_tahun (Toko: " . $primary_store_name . ")"
);

$safe_prs_name = preg_replace('/[^a-zA-Z0-9_-]/', '_', $user_perusahaan_name);
$filename = "Laporan_Keuangan_{$safe_prs_name}_" . getNamaBulan($selected_bulan) . "_{$selected_tahun}.xls";

// Output Excel headers
header("Content-Type: application/vnd.ms-excel; charset=UTF-8");
header("Content-Disposition: attachment; filename=\"$filename\"");
header("Pragma: no-cache");
header("Expires: 0");

echo "<html xmlns:x=\"urn:schemas-microsoft-com:office:excel\">";
echo "<head><meta http-equiv=\"content-type\" content=\"text/plain; charset=UTF-8\"/></head>";
echo "<body>";
echo "<table border='1'>";
echo "<tr><th colspan='6' style='font-size: 16px; font-weight: bold; text-align: center; height: 35px;'>LAPORAN KEUANGAN — " . strtoupper(htmlspecialchars($user_perusahaan_name)) . "</th></tr>";
echo "<tr><th colspan='6' style='text-align: center;'>Periode: " . getNamaBulan($selected_bulan) . " " . $selected_tahun . "</th></tr>";
echo "<tr><th colspan='6'></th></tr>";
echo "<tr style='background-color: #1E3A5F; color: #FFFFFF;'>
        <th>No</th>
        <th>Toko</th>
        <th>Lokasi</th>
        <th>Total Pemasukan (Rp)</th>
        <th>Total Pengeluaran (Rp)</th>
        <th>Laba Bersih (Rp)</th>
      </tr>";

$no = 1;
$grand_pemasukan   = 0;
$grand_pengeluaran = 0;
$grand_laba        = 0;

if ($res) {
    while ($row = mysqli_fetch_assoc($res)) {
        $p = (float)$row['total_pemasukan'];
        $e = (float)$row['total_pengeluaran'];
        $l = $p - $e;

        $grand_pemasukan   += $p;
        $grand_pengeluaran += $e;
        $grand_laba        += $l;

        echo "<tr>";
        echo "<td style='text-align: center;'>$no</td>";
        echo "<td>" . htmlspecialchars($row['nama_cabang']) . "</td>";
        echo "<td>" . htmlspecialchars($row['lokasi']) . "</td>";
        echo "<td style='text-align: right;'>" . number_format($p, 0, ',', '.') . "</td>";
        echo "<td style='text-align: right;'>" . number_format($e, 0, ',', '.') . "</td>";
        echo "<td style='text-align: right; font-weight: bold; color: " . ($l >= 0 ? '#0E7A57' : '#B3372F') . ";'>" . number_format($l, 0, ',', '.') . "</td>";
        echo "</tr>";
        $no++;
    }
}

echo "<tr style='background-color: #F1EEE9; font-weight: bold;'>";
echo "<td colspan='3' style='text-align: center;'>TOTAL</td>";
echo "<td style='text-align: right;'>" . number_format($grand_pemasukan, 0, ',', '.') . "</td>";
echo "<td style='text-align: right;'>" . number_format($grand_pengeluaran, 0, ',', '.') . "</td>";
echo "<td style='text-align: right; color: " . ($grand_laba >= 0 ? '#0E7A57' : '#B3372F') . ";'>" . number_format($grand_laba, 0, ',', '.') . "</td>";
echo "</tr>";

echo "</table>";
echo "</body></html>";
exit;
