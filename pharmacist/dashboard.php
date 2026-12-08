<?php
session_start();
require_once __DIR__ . "/../config/database.php";

/*
 * Dashboard Apoteker RS SKM
 * Simpan file ini sebagai: MEDICARE/pharmacist/dashboard.php
 * Menggunakan database yang sudah ada; tidak membuat/mengubah tabel.
 */

if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'pharmacist') {
    header("Location: ../auth/login.php");
    exit;
}

if (!isset($conn) || !($conn instanceof mysqli)) {
    exit("Koneksi database tidak tersedia. Periksa config/database.php.");
}

if (empty($_SESSION['csrf_pharmacist'])) {
    $_SESSION['csrf_pharmacist'] = bin2hex(random_bytes(32));
}

function h($value): string {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}
function rupiah($value): string {
    return 'Rp ' . number_format((float)$value, 0, ',', '.');
}
function tableExists(mysqli $conn, string $table): bool {
    $table = $conn->real_escape_string($table);
    $res = $conn->query("SHOW TABLES LIKE '{$table}'");
    return $res instanceof mysqli_result && $res->num_rows > 0;
}
function columnExists(mysqli $conn, string $table, string $column): bool {
    $table = str_replace('`', '', $table);
    $column = $conn->real_escape_string($column);
    $res = $conn->query("SHOW COLUMNS FROM `{$table}` LIKE '{$column}'");
    return $res instanceof mysqli_result && $res->num_rows > 0;
}
function scalarQuery(mysqli $conn, string $sql, string $field = 'total'): int {
    $res = $conn->query($sql);
    if (!$res) return 0;
    $row = $res->fetch_assoc();
    return (int)($row[$field] ?? 0);
}

$pharmacistName = $_SESSION['name'] ?? $_SESSION['username'] ?? 'Apoteker';
$userId = (int)$_SESSION['user_id'];

/* Ambil nama dari tabel users bila kolomnya tersedia. */
if (tableExists($conn, 'users') && columnExists($conn, 'users', 'name')) {
    $stmt = $conn->prepare("SELECT name FROM users WHERE id = ? LIMIT 1");
    if ($stmt) {
        $stmt->bind_param("i", $userId);
        if ($stmt->execute()) {
            $row = $stmt->get_result()->fetch_assoc();
            if (!empty($row['name'])) $pharmacistName = $row['name'];
        }
        $stmt->close();
    }
}

$flash = '';
$flashType = 'success';

/* Perbarui status resep setelah obat disiapkan/diserahkan. */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_status') {
    $token = (string)($_POST['csrf_token'] ?? '');
    $prescriptionId = filter_input(INPUT_POST, 'prescription_id', FILTER_VALIDATE_INT);
    $newStatus = (string)($_POST['status'] ?? '');
    $allowedStatuses = ['diproses', 'selesai'];

    if (!hash_equals($_SESSION['csrf_pharmacist'], $token)) {
        $flash = 'Sesi keamanan tidak valid. Muat ulang halaman lalu coba lagi.';
        $flashType = 'danger';
    } elseif (!$prescriptionId || !in_array($newStatus, $allowedStatuses, true)) {
        $flash = 'Data perubahan status tidak valid.';
        $flashType = 'danger';
    } elseif (!tableExists($conn, 'prescriptions') || !columnExists($conn, 'prescriptions', 'status')) {
        $flash = 'Kolom status pada tabel prescriptions belum tersedia. Status tidak diubah.';
        $flashType = 'danger';
    } else {
        $stmt = $conn->prepare("UPDATE prescriptions SET status = ? WHERE id = ?");
        if ($stmt) {
            $stmt->bind_param("si", $newStatus, $prescriptionId);
            if ($stmt->execute() && $stmt->affected_rows >= 0) {
                $flash = 'Status resep berhasil diperbarui.';
            } else {
                $flash = 'Status resep gagal diperbarui.';
                $flashType = 'danger';
            }
            $stmt->close();
        } else {
            $flash = 'Perintah database gagal disiapkan.';
            $flashType = 'danger';
        }
    }
}

/* Ringkasan resep */
$prescriptionAvailable = tableExists($conn, 'prescriptions');
$medicineAvailable = tableExists($conn, 'medicines');
$hasPrescriptionStatus = $prescriptionAvailable && columnExists($conn, 'prescriptions', 'status');
$hasMedicineStock = $medicineAvailable && columnExists($conn, 'medicines', 'stock');
$hasMedicineName = $medicineAvailable && columnExists($conn, 'medicines', 'name');

$totalPrescriptions = $prescriptionAvailable
    ? scalarQuery($conn, "SELECT COUNT(*) AS total FROM prescriptions") : 0;
$pendingPrescriptions = 0;
$processingPrescriptions = 0;
$completedPrescriptions = 0;

if ($prescriptionAvailable && $hasPrescriptionStatus) {
    $pendingPrescriptions = scalarQuery($conn, "SELECT COUNT(*) AS total FROM prescriptions WHERE LOWER(status) IN ('pending','menunggu','baru','menunggu apoteker')");
    $processingPrescriptions = scalarQuery($conn, "SELECT COUNT(*) AS total FROM prescriptions WHERE LOWER(status) IN ('diproses','processing','diproses apoteker')");
    $completedPrescriptions = scalarQuery($conn, "SELECT COUNT(*) AS total FROM prescriptions WHERE LOWER(status) IN ('selesai','completed','diserahkan')");
}

$medicineCount = $medicineAvailable
    ? scalarQuery($conn, "SELECT COUNT(*) AS total FROM medicines") : 0;
$lowStockCount = ($medicineAvailable && $hasMedicineStock)
    ? scalarQuery($conn, "SELECT COUNT(*) AS total FROM medicines WHERE stock <= 10") : 0;

/* Daftar resep terbaru. Relasi pasien/dokter dibuat LEFT JOIN agar data kosong tetap aman. */
$prescriptions = [];
if ($prescriptionAvailable) {
    $select = "SELECT pr.id, pr.patient_id, pr.doctor_id";
    $select .= columnExists($conn, 'prescriptions', 'status') ? ", pr.status" : ", 'pending' AS status";
    $select .= columnExists($conn, 'prescriptions', 'created_at') ? ", pr.created_at" : ", NULL AS created_at";
    $select .= columnExists($conn, 'prescriptions', 'notes') ? ", pr.notes" : ", '' AS notes";

    $joins = "";
    $patientNameExpr = "'Pasien'";
    if (tableExists($conn, 'patients') && columnExists($conn, 'patients', 'id') && columnExists($conn, 'patients', 'name')) {
        $joins .= " LEFT JOIN patients p ON p.id = pr.patient_id";
        $patientNameExpr = "COALESCE(p.name, 'Pasien')";
    } elseif (tableExists($conn, 'medical_records') && tableExists($conn, 'registrations') && tableExists($conn, 'patients')) {
        $joins .= " LEFT JOIN medical_records mr ON mr.id = pr.medical_record_id LEFT JOIN registrations rg ON rg.id = mr.registration_id LEFT JOIN patients p ON p.id = rg.patient_id";
        $patientNameExpr = "COALESCE(p.name, 'Pasien')";
    }
    $doctorNameExpr = "'Dokter'";
    if (tableExists($conn, 'doctors') && columnExists($conn, 'doctors', 'id') && columnExists($conn, 'doctors', 'name')) {
        $joins .= " LEFT JOIN doctors d ON d.id = pr.doctor_id";
        $doctorNameExpr = "COALESCE(d.name, 'Dokter')";
    }

    $sql = $select . ", {$patientNameExpr} AS patient_name, {$doctorNameExpr} AS doctor_name FROM prescriptions pr {$joins} ORDER BY pr.id DESC LIMIT 8";
    $res = $conn->query($sql);
    if ($res) {
        while ($row = $res->fetch_assoc()) $prescriptions[] = $row;
    }
}

/* Persediaan obat terbaru */
$medicines = [];
if ($medicineAvailable && $hasMedicineName) {
    $stockExpr = $hasMedicineStock ? "stock" : "NULL";
    $unitExpr = columnExists($conn, 'medicines', 'unit') ? "unit" : "''";
    $categoryExpr = columnExists($conn, 'medicines', 'category') ? "category" : "''";
    $res = $conn->query("SELECT id, name, {$stockExpr} AS stock, {$unitExpr} AS unit, {$categoryExpr} AS category FROM medicines ORDER BY name ASC LIMIT 6");
    if ($res) while ($row = $res->fetch_assoc()) $medicines[] = $row;
}

function statusLabel($status): array {
    $s = strtolower(trim((string)$status));
    if (in_array($s, ['selesai','completed','diserahkan'], true)) return ['Selesai', 'success'];
    if (in_array($s, ['diproses','processing','diproses apoteker'], true)) return ['Diproses', 'info'];
    if (in_array($s, ['pending','menunggu','baru','menunggu apoteker',''], true)) return ['Menunggu', 'warning'];
    return [ucfirst((string)$status), 'secondary'];
}
?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Dashboard Apoteker | RS SKM</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
<style>
:root{--teal:#087f8c;--teal-dark:#05616b;--dark:#05616b;--mint:#e8f8f9;--ink:#17383e;--muted:#71858a;--bg:#f4f8fa;--line:#e8eef0}
*{box-sizing:border-box}body{margin:0;background:var(--bg);color:var(--ink);font-family:Inter,system-ui,-apple-system,"Segoe UI",sans-serif}
.layout{min-height:100vh;display:flex}.sidebar{width:255px;background:#fff;border-right:1px solid var(--line);padding:25px 17px;display:flex;flex-direction:column;flex-shrink:0}.brand{display:flex;gap:12px;align-items:center;padding:0 8px 28px}.brand-icon{width:44px;height:44px;border-radius:14px;background:var(--teal);color:#fff;display:grid;place-items:center;font-size:22px}.brand strong{display:block;font-size:16px}.brand small{color:var(--muted);font-size:10px;letter-spacing:2px}.nav-caption{font-size:10px;color:#98a7ab;font-weight:800;letter-spacing:1.5px;padding:12px 12px 8px}.nav-link-custom{display:flex;align-items:center;gap:12px;padding:12px;border-radius:12px;text-decoration:none;color:#657a80;font-size:13px;font-weight:600;margin:2px 0}.nav-link-custom i{font-size:17px;width:22px;text-align:center}.nav-link-custom.active,.nav-link-custom:hover{background:var(--mint);color:var(--dark)}.sidebar-bottom{margin-top:auto;padding:15px 8px 0}.profile-mini{display:flex;align-items:center;gap:10px;padding:14px 5px;border-top:1px solid var(--line)}.avatar{width:38px;height:38px;border-radius:12px;background:var(--mint);color:var(--teal);display:grid;place-items:center;font-size:18px}.profile-mini strong{font-size:12px;display:block;max-width:145px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}.profile-mini small{font-size:11px;color:var(--muted)}.main{flex:1;min-width:0;padding:27px 32px 35px}.topbar{display:flex;align-items:center;justify-content:space-between;gap:15px;margin-bottom:28px}.eyebrow{color:var(--teal);font-size:11px;font-weight:800;letter-spacing:1.4px;text-transform:uppercase}.topbar h1{font-size:25px;font-weight:800;margin:4px 0 0;letter-spacing:-.7px}.date-pill{background:#fff;border:1px solid var(--line);border-radius:12px;padding:11px 14px;color:#61777d;font-size:12px;white-space:nowrap}
.welcome{background:linear-gradient(115deg,#087f8c,#0e9b9d);color:white;border-radius:20px;padding:27px 30px;display:flex;justify-content:space-between;align-items:center;gap:20px;overflow:hidden;margin-bottom:24px}.welcome h2{font-size:23px;font-weight:800;margin:8px 0}.welcome p{font-size:13px;opacity:.88;margin:0;max-width:520px;line-height:1.7}.welcome-icon{width:95px;height:95px;border-radius:28px;background:#ffffff20;display:grid;place-items:center;font-size:48px;flex-shrink:0}
.stats{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:15px;margin-bottom:25px}.stat{background:white;border:1px solid var(--line);border-radius:17px;padding:19px;min-width:0}.stat-top{display:flex;justify-content:space-between;align-items:center;gap:8px}.stat-label{font-size:11px;color:var(--muted);font-weight:700}.stat-icon{width:37px;height:37px;border-radius:12px;background:var(--mint);color:var(--teal);display:grid;place-items:center;font-size:17px}.stat-number{font-size:28px;font-weight:800;margin:12px 0 2px;letter-spacing:-1px}.stat-note{font-size:11px;color:var(--muted)}
.content-grid{display:grid;grid-template-columns:minmax(0,1.55fr) minmax(280px,1fr);gap:20px}.panel{background:white;border:1px solid var(--line);border-radius:17px;overflow:hidden;margin-bottom:20px}.panel-head{padding:20px 21px;border-bottom:1px solid var(--line);display:flex;align-items:center;justify-content:space-between;gap:10px}.panel-head h3{font-size:15px;font-weight:800;margin:0}.panel-head p{font-size:11px;color:var(--muted);margin:5px 0 0}.panel-body{padding:18px 21px}.table-wrap{overflow-x:auto}.table{margin:0;white-space:nowrap}.table th{font-size:10px;letter-spacing:.6px;text-transform:uppercase;color:#91a0a4;font-weight:800;border-bottom-color:var(--line);padding:12px 10px}.table td{font-size:12px;padding:14px 10px;vertical-align:middle;border-bottom-color:#f0f3f4}.table tr:last-child td{border-bottom:0}.person{display:flex;align-items:center;gap:9px}.person-icon{width:33px;height:33px;border-radius:11px;background:#f0f7f8;color:var(--teal);display:grid;place-items:center}.person strong{display:block;font-size:12px}.person small{display:block;font-size:10px;color:var(--muted);margin-top:3px}.status{font-size:10px;font-weight:800;padding:6px 9px;border-radius:30px;display:inline-block}.status-success{background:#e7f8ef;color:#198754}.status-info{background:#e7f5fb;color:#147a9a}.status-warning{background:#fff4d9;color:#a66b00}.status-secondary{background:#edf0f2;color:#66757a}.btn-small{border:0;border-radius:8px;padding:7px 9px;font-size:10px;font-weight:800;background:var(--mint);color:var(--teal-dark)}.btn-small:hover{background:#d4f0f2}.medicine-row{display:flex;align-items:center;gap:12px;padding:12px 0;border-bottom:1px solid #f0f3f4}.medicine-row:last-child{border-bottom:0}.medicine-icon{width:39px;height:39px;display:grid;place-items:center;border-radius:12px;background:#eff8f5;color:#249c78;font-size:18px}.medicine-info{flex:1;min-width:0}.medicine-info strong{display:block;font-size:12px}.medicine-info small{color:var(--muted);font-size:10px}.stock{font-size:12px;font-weight:800;text-align:right}.stock.low{color:#d97706}.stock small{display:block;font-size:10px;font-weight:500;color:var(--muted)}.quick-link{display:flex;gap:12px;align-items:center;text-decoration:none;color:var(--ink);padding:13px;border:1px solid var(--line);border-radius:12px;margin-bottom:10px}.quick-link:last-child{margin-bottom:0}.quick-link:hover{border-color:#b9e1e4;background:#f8fcfc}.quick-link i{font-size:19px;color:var(--teal)}.quick-link strong{font-size:12px;display:block}.quick-link small{font-size:10px;color:var(--muted)}.empty{text-align:center;padding:25px 10px;color:var(--muted);font-size:12px}.empty i{font-size:28px;color:#b7c8cc;display:block;margin-bottom:8px}.alert{font-size:12px;border-radius:12px}
@media(max-width:1100px){.stats{grid-template-columns:repeat(2,minmax(0,1fr))}.content-grid{grid-template-columns:1fr}.sidebar{width:220px}.main{padding:24px}}
@media(max-width:680px){.layout{display:block}.sidebar{width:100%;padding:15px;display:block;border-right:0;border-bottom:1px solid var(--line)}.brand{padding-bottom:12px}.sidebar nav,.nav-caption,.sidebar-bottom{display:none}.main{padding:20px 14px}.topbar{align-items:flex-start}.topbar h1{font-size:21px}.date-pill{font-size:10px;padding:9px}.welcome{padding:22px;border-radius:16px}.welcome h2{font-size:20px}.welcome-icon{width:60px;height:60px;border-radius:18px;font-size:30px}.stats{gap:10px}.stat{padding:14px}.stat-number{font-size:24px}.panel-head,.panel-body{padding:16px}}
</style>
</head>
<body>
<div class="layout">
<aside class="sidebar"><div class="brand"><div class="brand-icon"><i class="bi bi-heart-pulse-fill"></i></div><div><strong>RS SKM</strong><small>SENTRA KESEHATAN MASYARAKAT</small></div></div><nav><div class="nav-caption">MENU APOTEK</div><a class="nav-link-custom active" href="dashboard.php"><i class="bi bi-grid-1x2-fill"></i> Dashboard</a><a class="nav-link-custom" href="prescriptions.php"><i class="bi bi-prescription2"></i> Resep Masuk</a><a class="nav-link-custom" href="medicines.php"><i class="bi bi-capsule"></i> Data Obat</a><a class="nav-link-custom" href="stock.php"><i class="bi bi-box-seam"></i> Stok Obat</a></nav><div class="sidebar-bottom"><a class="nav-link-custom" href="../auth/logout.php"><i class="bi bi-box-arrow-left"></i> Keluar</a><div class="profile-mini"><div class="avatar"><i class="bi bi-person-fill"></i></div><div><strong><?= h($pharmacistName) ?></strong><small>Petugas Apotek</small></div></div></div></aside>

<main class="main">
  <header class="topbar">
    <div><div class="eyebrow">Sistem Informasi Rumah Sakit</div><h1>Dashboard Apoteker</h1></div>
    <div class="date-pill"><i class="bi bi-calendar3 me-2"></i><?= h(date('d/m/Y')) ?></div>
  </header>

  <?php if ($flash !== ''): ?>
    <div class="alert alert-<?= h($flashType) ?> alert-dismissible fade show" role="alert">
      <?= h($flash) ?><button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
    </div>
  <?php endif; ?>

  <section class="welcome">
    <div>
      <div class="eyebrow" style="color:#d5ffff">Halo, <?= h($pharmacistName) ?></div>
      <h2>Pelayanan obat lebih teratur.</h2>
      <p>Pantau resep dari dokter, siapkan obat pasien, dan periksa persediaan obat dari satu halaman.</p>
    </div>
    <div class="welcome-icon"><i class="bi bi-capsule-pill"></i></div>
  </section>

  <section class="stats">
    <div class="stat"><div class="stat-top"><span class="stat-label">Total Resep</span><span class="stat-icon"><i class="bi bi-prescription2"></i></span></div><div class="stat-number"><?= number_format($totalPrescriptions) ?></div><div class="stat-note">Seluruh resep tercatat</div></div>
    <div class="stat"><div class="stat-top"><span class="stat-label">Menunggu</span><span class="stat-icon"><i class="bi bi-hourglass-split"></i></span></div><div class="stat-number"><?= number_format($pendingPrescriptions) ?></div><div class="stat-note">Perlu diperiksa apoteker</div></div>
    <div class="stat"><div class="stat-top"><span class="stat-label">Sedang Diproses</span><span class="stat-icon"><i class="bi bi-arrow-repeat"></i></span></div><div class="stat-number"><?= number_format($processingPrescriptions) ?></div><div class="stat-note">Dalam penyiapan obat</div></div>
    <div class="stat"><div class="stat-top"><span class="stat-label">Obat Stok Menipis</span><span class="stat-icon"><i class="bi bi-exclamation-triangle"></i></span></div><div class="stat-number"><?= number_format($lowStockCount) ?></div><div class="stat-note"><?= number_format($medicineCount) ?> jenis obat terdaftar</div></div>
  </section>

  <div class="content-grid">
    <section class="panel">
      <div class="panel-head"><div><h3>Resep Terbaru</h3><p>Resep yang tercatat dalam sistem</p></div><a href="prescriptions.php" class="btn-small text-decoration-none">Lihat semua <i class="bi bi-arrow-up-right"></i></a></div>
      <?php if (!$prescriptionAvailable): ?>
        <div class="empty"><i class="bi bi-database-exclamation"></i>Tabel resep belum ditemukan pada database.</div>
      <?php elseif (!$prescriptions): ?>
        <div class="empty"><i class="bi bi-clipboard2-check"></i>Belum ada resep masuk.<br><span>Resep akan muncul setelah dokter membuat resep pasien.</span></div>
      <?php else: ?>
        <div class="table-wrap"><table class="table">
          <thead><tr><th>Pasien / Dokter</th><th>Tanggal</th><th>Status</th><th>Aksi</th></tr></thead>
          <tbody>
          <?php foreach ($prescriptions as $rx): [$label,$color] = statusLabel($rx['status'] ?? 'pending'); ?>
            <tr>
              <td><div class="person"><div class="person-icon"><i class="bi bi-person"></i></div><div><strong><?= h($rx['patient_name'] ?? 'Pasien') ?></strong><small>dr. <?= h($rx['doctor_name'] ?? 'Dokter') ?> · Resep #<?= (int)$rx['id'] ?></small></div></div></td>
              <td><?= !empty($rx['created_at']) ? h(date('d/m/Y', strtotime($rx['created_at']))) : '—' ?></td>
              <td><span class="status status-<?= h($color) ?>"><?= h($label) ?></span></td>
              <td>
                <?php if (in_array(strtolower((string)($rx['status'] ?? 'pending')), ['pending','menunggu','baru','menunggu apoteker','diproses','processing','diproses apoteker',''], true)): ?>
                  <form method="post" class="d-inline">
                    <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_pharmacist']) ?>">
                    <input type="hidden" name="action" value="update_status">
                    <input type="hidden" name="prescription_id" value="<?= (int)$rx['id'] ?>">
                    <input type="hidden" name="status" value="<?= in_array(strtolower((string)($rx['status'] ?? '')), ['diproses','processing','diproses apoteker'], true) ? 'selesai' : 'diproses' ?>">
                    <button class="btn-small" type="submit" onclick="return confirm('Perbarui status resep ini?')"><?= in_array(strtolower((string)($rx['status'] ?? '')), ['diproses','processing','diproses apoteker'], true) ? 'Tandai selesai' : 'Proses resep' ?></button>
                  </form>
                <?php else: ?><span class="text-secondary small">Selesai</span><?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table></div>
      <?php endif; ?>
    </section>

    <div>
      <section class="panel">
        <div class="panel-head"><div><h3>Persediaan Obat</h3><p>Ringkasan obat di apotek</p></div><a href="medicines.php" class="btn-small text-decoration-none">Kelola</a></div>
        <div class="panel-body">
          <?php if (!$medicineAvailable): ?>
            <div class="empty"><i class="bi bi-database-exclamation"></i>Tabel obat belum ditemukan.</div>
          <?php elseif (!$medicines): ?>
            <div class="empty"><i class="bi bi-capsule"></i>Belum ada data obat.</div>
          <?php else: foreach ($medicines as $med): $isLow = isset($med['stock']) && (int)$med['stock'] <= 10; ?>
            <div class="medicine-row">
              <div class="medicine-icon"><i class="bi bi-capsule"></i></div>
              <div class="medicine-info"><strong><?= h($med['name']) ?></strong><small><?= h($med['category'] ?: 'Obat') ?></small></div>
              <div class="stock <?= $isLow ? 'low' : '' ?>"><?= $med['stock'] === null ? '—' : number_format((int)$med['stock']) ?><small><?= h($med['unit'] ?: 'stok') ?></small></div>
            </div>
          <?php endforeach; endif; ?>
          <?php if ($lowStockCount > 0): ?><div class="alert alert-warning mt-3 mb-0"><i class="bi bi-exclamation-circle me-1"></i><?= number_format($lowStockCount) ?> jenis obat memiliki stok 10 atau kurang.</div><?php endif; ?>
        </div>
      </section>

      <section class="panel">
        <div class="panel-head"><div><h3>Akses Cepat</h3><p>Menu utama pekerjaan apotek</p></div></div>
        <div class="panel-body">
          <a class="quick-link" href="prescriptions.php"><i class="bi bi-clipboard2-pulse"></i><div><strong>Resep Masuk</strong><small>Periksa resep dari dokter</small></div></a>
          <a class="quick-link" href="medicines.php"><i class="bi bi-capsule"></i><div><strong>Data Obat</strong><small>Lihat dan kelola daftar obat</small></div></a>
          <a class="quick-link" href="stock.php"><i class="bi bi-box-seam"></i><div><strong>Stok Obat</strong><small>Pantau ketersediaan obat</small></div></a>
        </div>
      </section>
    </div>
  </div>
  <div class="text-center small text-secondary mt-2">© <?= date('Y') ?> RS SKM — Sentra Kesehatan Masyarakat</div>
</main>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
