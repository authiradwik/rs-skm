<?php
session_start();
require_once __DIR__ . "/../config/database.php";

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'admin') {
    header("Location: ../auth/login.php");
    exit;
}

function e($value): string {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}
function rupiah($value): string {
    return 'Rp ' . number_format((float)$value, 0, ',', '.');
}
function fetchAllRows(mysqli $conn, string $sql, string $types = '', array $params = []): array {
    $stmt = $conn->prepare($sql);
    if (!$stmt) return [];
    if ($types !== '') $stmt->bind_param($types, ...$params);
    if (!$stmt->execute()) { $stmt->close(); return []; }
    $result = $stmt->get_result();
    $rows = $result ? $result->fetch_all(MYSQLI_ASSOC) : [];
    $stmt->close();
    return $rows;
}
function fetchOneRow(mysqli $conn, string $sql, string $types = '', array $params = []): array {
    $rows = fetchAllRows($conn, $sql, $types, $params);
    return $rows[0] ?? [];
}

$currentYear = (int)date('Y');
$selectedYear = filter_input(INPUT_GET, 'year', FILTER_VALIDATE_INT);
if (!$selectedYear || $selectedYear < 2000 || $selectedYear > $currentYear + 1) $selectedYear = $currentYear;
$activeReport = $_GET['report'] ?? 'yearly';
$allowedReports = ['yearly', 'bpjs', 'specialists', 'revenue', 'reviews'];
if (!in_array($activeReport, $allowedReports, true)) $activeReport = 'yearly';

$monthlyPatients = fetchAllRows($conn, "
    SELECT MONTH(registration_date) AS month_number, COUNT(*) AS total
    FROM registrations
    WHERE YEAR(registration_date) = ?
      AND status <> 'cancelled'
    GROUP BY MONTH(registration_date)
", "i", [$selectedYear]);
$monthTotals = array_fill(1, 12, 0);
foreach ($monthlyPatients as $row) $monthTotals[(int)$row['month_number']] = (int)$row['total'];
$totalYearPatients = array_sum($monthTotals);
$yearPatientCount = fetchOneRow($conn, "
    SELECT COUNT(DISTINCT patient_id) AS total
    FROM registrations
    WHERE YEAR(registration_date) = ? AND status <> 'cancelled'
", "i", [$selectedYear]);

$bpjsHistory = fetchAllRows($conn, "
    SELECT r.registration_date, r.registration_number, p.name AS patient_name,
           p.medical_record_number, p.bpjs_number, d.name AS doctor_name,
           pc.name AS polyclinic_name, r.complaint, r.status,
           mr.diagnosis, mr.notes
    FROM patients p
    INNER JOIN registrations r ON r.patient_id = p.id
    LEFT JOIN doctors d ON d.id = r.doctor_id
    LEFT JOIN polyclinics pc ON pc.id = r.polyclinic_id
    LEFT JOIN medical_records mr ON mr.registration_id = r.id
    WHERE p.patient_type = 'bpjs'
    ORDER BY r.registration_date DESC, r.id DESC
    LIMIT 300
");

$specialistRanking = fetchAllRows($conn, "
    SELECT d.id, d.name AS doctor_name, s.name AS specialization,
           COUNT(DISTINCT r.id) AS patient_visits,
           COUNT(DISTINCT r.patient_id) AS unique_patients
    FROM doctors d
    INNER JOIN specializations s ON s.id = d.specialization_id
    LEFT JOIN registrations r
      ON r.doctor_id = d.id AND r.status <> 'cancelled'
    WHERE d.status = 'active'
    GROUP BY d.id, d.name, s.name
    ORDER BY patient_visits DESC, unique_patients DESC, d.name ASC
");

$revenueYears = [$currentYear - 1, $currentYear];
$revenueRows = fetchAllRows($conn, "
    SELECT YEAR(r.registration_date) AS report_year,
           SUM(b.consultation_fee) AS consultation_income,
           SUM(b.laboratory_fee) AS laboratory_income,
           SUM(b.medicine_fee) AS medicine_income,
           SUM(b.room_fee) AS room_income,
           SUM(b.total) AS total_income,
           COUNT(b.id) AS paid_bills
    FROM bills b
    INNER JOIN registrations r ON r.id = b.registration_id
    WHERE b.status = 'paid'
      AND r.registration_date >= CONCAT(?, '-01-01')
      AND r.registration_date < CONCAT(?, '-01-01')
    GROUP BY YEAR(r.registration_date)
    ORDER BY report_year
", "ii", [$currentYear - 1, $currentYear + 1]);
$revenueByYear = [];
foreach ($revenueRows as $row) $revenueByYear[(int)$row['report_year']] = $row;

$reviewTableExists = false;
$checkReviewTable = $conn->query("SHOW TABLES LIKE 'patient_reviews'");
if ($checkReviewTable && $checkReviewTable->num_rows > 0) $reviewTableExists = true;
$reviewRows = [];
$reviewSummary = ['positive' => 0, 'negative' => 0, 'all_reviews' => 0];
if ($reviewTableExists) {
    $reviewSummary = fetchOneRow($conn, "
        SELECT COUNT(*) AS all_reviews,
               SUM(sentiment = 'positive') AS positive,
               SUM(sentiment = 'negative') AS negative
        FROM patient_reviews
        WHERE review_date >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
          AND review_date <= CURDATE()
    ") + $reviewSummary;
    $reviewRows = fetchAllRows($conn, "
        SELECT pr.review_date, pr.sentiment, pr.rating, pr.review_text,
               p.name AS patient_name
        FROM patient_reviews pr
        INNER JOIN patients p ON p.id = pr.patient_id
        WHERE pr.review_date >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
          AND pr.review_date <= CURDATE()
        ORDER BY pr.review_date DESC, pr.id DESC
        LIMIT 300
    ");
}
$monthNames = ['Jan','Feb','Mar','Apr','Mei','Jun','Jul','Agu','Sep','Okt','Nov','Des'];
$maxMonth = max(1, max($monthTotals));
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Laporan & Statistik | RS SKM</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<style>
:root{--primary:#087f8c;--dark:#12343b;--muted:#6b7c80;--bg:#f4f8f9}
*{box-sizing:border-box}body{margin:0;background:var(--bg);font-family:Arial,sans-serif;color:var(--dark)}
.sidebar{position:fixed;inset:0 auto 0 0;width:245px;background:#fff;padding:25px 17px;box-shadow:3px 0 18px #12343b0b;z-index:5}
.brand{font-weight:800;font-size:21px;color:var(--primary);padding:8px 12px 28px}.brand small{display:block;font-size:9px;letter-spacing:1px;color:var(--muted);margin-top:5px}
.nav-label{font-size:10px;font-weight:700;color:#9aa8aa;text-transform:uppercase;letter-spacing:1px;padding:10px 12px}
.sidebar a{display:block;text-decoration:none;color:#53676b;padding:12px;border-radius:10px;margin:4px 0;font-size:13px}
.sidebar a.active,.sidebar a:hover{background:#e8f8f9;color:var(--primary);font-weight:700}
.content{margin-left:245px;padding:30px;max-width:1600px}.topbar{display:flex;justify-content:space-between;align-items:center;margin-bottom:24px}
h1{font-size:26px;font-weight:800;margin:0}.sub{font-size:13px;color:var(--muted);margin-top:7px}
.panel{background:#fff;border-radius:16px;padding:22px;box-shadow:0 5px 22px #12343b08;margin-bottom:20px}
.tabs{display:flex;gap:8px;flex-wrap:wrap;margin-bottom:20px}.tabs a{padding:10px 14px;border-radius:10px;background:#fff;color:#587075;text-decoration:none;font-size:12px;font-weight:700}
.tabs a.active{background:var(--primary);color:#fff}
.metric{border:1px solid #e8eff0;border-radius:13px;padding:17px;height:100%}.metric small{color:var(--muted);font-size:11px}.metric strong{display:block;font-size:25px;margin-top:7px}
.bar-row{display:grid;grid-template-columns:42px 1fr 42px;gap:12px;align-items:center;margin:13px 0;font-size:12px}
.bar-track{height:12px;background:#edf3f4;border-radius:20px;overflow:hidden}.bar-fill{height:100%;background:linear-gradient(90deg,#087f8c,#39b7a2);border-radius:20px}
.table-responsive{border:1px solid #edf1f2;border-radius:12px}table{font-size:12px!important;margin:0!important}thead th{background:#f5f9fa!important;color:#5d7378!important;white-space:nowrap}
.empty{padding:35px 15px;text-align:center;color:var(--muted);font-size:13px}
@media(max-width:900px){.sidebar{position:static;width:auto}.content{margin:0;padding:18px}.topbar{align-items:flex-start;gap:15px;flex-direction:column}}
@media print{.sidebar,.tabs,.no-print{display:none!important}.content{margin:0;padding:0}.panel{box-shadow:none;border:1px solid #ddd}}
</style>
</head>
<body>
<aside class="sidebar">
  <div class="brand">RS SKM<small>SENTRA KESEHATAN MASYARAKAT</small></div>
  <div class="nav-label">Menu Admin</div>
  <a href="dashboard.php">🏠 Dashboard</a>
  <a href="dashboard.php?tab=doctors">👨‍⚕️ Data Dokter</a>
  <a href="dashboard.php?tab=patients">👤 Data Pasien</a>
  <a href="dashboard.php?tab=polyclinics">🏥 Poliklinik</a>
  <a href="dashboard.php?tab=rooms">🛏️ Kamar</a>
  <a href="dashboard.php?tab=inpatient">📝 Permohonan Rawat Inap</a>
  <a href="dashboard.php?tab=laboratory">🧪 Laboratorium</a>
  <a href="dashboard.php?tab=registrations">📋 Pendaftaran</a>
  <a href="dashboard.php?tab=bills">💰 Tagihan</a>
  <a href="dashboard.php?tab=payments">💳 Pembayaran</a>
  <a class="active" href="reports.php">📊 Laporan &amp; Statistik</a>
  <div class="nav-label mt-4">Akun</div>
  <a href="../auth/logout.php">🚪 Logout</a>
</aside>
<main class="content">
  <div class="topbar">
    <div><h1>Laporan & Statistik Rumah Sakit</h1><div class="sub">Fitur tambahan untuk memantau pelayanan, pasien, pendapatan, dan ulasan RS SKM.</div></div>
    <button class="btn btn-outline-secondary btn-sm no-print" onclick="window.print()">Cetak Laporan</button>
  </div>
  <nav class="tabs no-print">
    <a class="<?= $activeReport==='yearly'?'active':'' ?>" href="?report=yearly&year=<?= $selectedYear ?>">Rekap Pasien Tahunan</a>
    <a class="<?= $activeReport==='bpjs'?'active':'' ?>" href="?report=bpjs">Riwayat Pasien BPJS</a>
    <a class="<?= $activeReport==='specialists'?'active':'' ?>" href="?report=specialists">Dokter Spesialis</a>
    <a class="<?= $activeReport==='revenue'?'active':'' ?>" href="?report=revenue">Pendapatan 2 Tahun</a>
    <a class="<?= $activeReport==='reviews'?'active':'' ?>" href="?report=reviews">Review Pasien</a>
  </nav>

  <?php if ($activeReport === 'yearly'): ?>
  <section class="panel">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4">
      <div><h5 class="fw-bold mb-1">Rekap Pasien Selama Setahun</h5><div class="sub">Berdasarkan tanggal pendaftaran dan tidak termasuk pendaftaran yang dibatalkan.</div></div>
      <form class="d-flex gap-2 no-print" method="get"><input type="hidden" name="report" value="yearly"><select class="form-select form-select-sm" name="year" onchange="this.form.submit()">
      <?php for($y=$currentYear;$y>=$currentYear-8;$y--): ?><option value="<?= $y ?>" <?= $selectedYear===$y?'selected':'' ?>><?= $y ?></option><?php endfor; ?>
      </select></form>
    </div>
    <div class="row g-3 mb-4">
      <div class="col-md-6"><div class="metric"><small>Total kunjungan tahun <?= $selectedYear ?></small><strong><?= number_format($totalYearPatients) ?></strong></div></div>
      <div class="col-md-6"><div class="metric"><small>Pasien berbeda tahun <?= $selectedYear ?></small><strong><?= number_format((int)($yearPatientCount['total']??0)) ?></strong></div></div>
    </div>
    <h6 class="fw-bold">Jumlah kunjungan per bulan</h6>
    <?php foreach($monthTotals as $m=>$total): ?><div class="bar-row"><span><?= $monthNames[$m-1] ?></span><div class="bar-track"><div class="bar-fill" style="width:<?= ($total/$maxMonth)*100 ?>%"></div></div><strong class="text-end"><?= $total ?></strong></div><?php endforeach; ?>
  </section>

  <?php elseif ($activeReport === 'bpjs'): ?>
  <section class="panel">
    <h5 class="fw-bold mb-1">Riwayat Pasien BPJS</h5><div class="sub mb-3">Riwayat pendaftaran dan pemeriksaan pasien dengan jenis kepesertaan BPJS.</div>
    <?php if (!$bpjsHistory): ?><div class="empty">Belum ada riwayat kunjungan pasien BPJS.</div><?php else: ?>
    <div class="table-responsive"><table class="table table-hover align-middle"><thead><tr><th>Tanggal</th><th>Pasien / No. RM</th><th>No. BPJS</th><th>Dokter</th><th>Poliklinik</th><th>Keluhan</th><th>Diagnosis</th></tr></thead><tbody>
    <?php foreach($bpjsHistory as $r): ?><tr><td><?= e(date('d-m-Y',strtotime($r['registration_date']))) ?></td><td><strong><?= e($r['patient_name']) ?></strong><br><small><?= e($r['medical_record_number']) ?></small></td><td><?= e($r['bpjs_number']) ?></td><td><?= e($r['doctor_name']) ?></td><td><?= e($r['polyclinic_name']) ?></td><td><?= e($r['complaint']) ?></td><td><?= e($r['diagnosis'] ?: 'Belum ada pemeriksaan') ?></td></tr><?php endforeach; ?>
    </tbody></table></div><?php endif; ?>
  </section>

  <?php elseif ($activeReport === 'specialists'): ?>
  <section class="panel">
    <h5 class="fw-bold mb-1">Dokter Spesialis dengan Pasien Terbanyak</h5><div class="sub mb-3">Peringkat dihitung dari jumlah kunjungan yang terdaftar pada setiap dokter aktif.</div>
    <?php if (!$specialistRanking): ?><div class="empty">Belum ada data dokter atau kunjungan.</div><?php else: ?>
    <div class="table-responsive"><table class="table table-hover align-middle"><thead><tr><th>Peringkat</th><th>Dokter</th><th>Spesialisasi</th><th>Jumlah Kunjungan</th><th>Pasien Berbeda</th></tr></thead><tbody>
    <?php foreach($specialistRanking as $i=>$r): ?><tr><td><strong>#<?= $i+1 ?></strong></td><td><?= e($r['doctor_name']) ?></td><td><?= e($r['specialization']) ?></td><td><?= number_format((int)$r['patient_visits']) ?></td><td><?= number_format((int)$r['unique_patients']) ?></td></tr><?php endforeach; ?>
    </tbody></table></div><?php endif; ?>
  </section>

  <?php elseif ($activeReport === 'revenue'): ?>
  <section class="panel">
    <h5 class="fw-bold mb-1">Laporan Pendapatan Rumah Sakit</h5><div class="sub mb-3">Dua tahun kalender terakhir. Hanya tagihan berstatus paid yang dihitung.</div>
    <div class="table-responsive"><table class="table table-hover align-middle"><thead><tr><th>Tahun</th><th>Konsultasi</th><th>Laboratorium</th><th>Obat</th><th>Kamar</th><th>Total Pendapatan</th><th>Tagihan Lunas</th></tr></thead><tbody>
    <?php foreach($revenueYears as $yr): $v=$revenueByYear[$yr]??[]; ?><tr><td><strong><?= $yr ?></strong></td><td><?= rupiah($v['consultation_income']??0) ?></td><td><?= rupiah($v['laboratory_income']??0) ?></td><td><?= rupiah($v['medicine_income']??0) ?></td><td><?= rupiah($v['room_income']??0) ?></td><td class="fw-bold text-success"><?= rupiah($v['total_income']??0) ?></td><td><?= (int)($v['paid_bills']??0) ?></td></tr><?php endforeach; ?>
    </tbody></table></div>
    <div class="alert alert-info mt-3 mb-0 small">Catatan: laporan ini menggunakan komponen tagihan yang tersedia pada database. Pendapatan tindakan konsultasi, laboratorium, obat, dan kamar ditampilkan terpisah.</div>
  </section>

  <?php elseif ($activeReport === 'reviews'): ?>
  <section class="panel">
    <h5 class="fw-bold mb-1">Rekap Review Pasien</h5><div class="sub mb-3">Review positif dan negatif dalam enam bulan terakhir.</div>
    <?php if (!$reviewTableExists): ?>
      <div class="alert alert-warning">Struktur penyimpanan review belum tersedia. Jalankan file <strong>tambahan_tabel_review.sql</strong> satu kali melalui phpMyAdmin. Setelah itu fitur ini siap menerima review pasien.</div>
    <?php else: ?>
      <div class="row g-3 mb-4"><div class="col-md-4"><div class="metric"><small>Total review</small><strong><?= (int)$reviewSummary['all_reviews'] ?></strong></div></div><div class="col-md-4"><div class="metric"><small>Review positif</small><strong class="text-success"><?= (int)$reviewSummary['positive'] ?></strong></div></div><div class="col-md-4"><div class="metric"><small>Review negatif</small><strong class="text-danger"><?= (int)$reviewSummary['negative'] ?></strong></div></div></div>
      <?php if (!$reviewRows): ?><div class="empty">Belum ada review pasien dalam enam bulan terakhir.</div><?php else: ?>
      <div class="table-responsive"><table class="table table-hover align-middle"><thead><tr><th>Tanggal</th><th>Pasien</th><th>Kategori</th><th>Rating</th><th>Ulasan</th></tr></thead><tbody>
      <?php foreach($reviewRows as $r): ?><tr><td><?= e(date('d-m-Y',strtotime($r['review_date']))) ?></td><td><?= e($r['patient_name']) ?></td><td><span class="badge <?= $r['sentiment']==='positive'?'bg-success':'bg-danger' ?>"><?= $r['sentiment']==='positive'?'Positif':'Negatif' ?></span></td><td><?= (int)$r['rating'] ?>/5</td><td><?= e($r['review_text']) ?></td></tr><?php endforeach; ?>
      </tbody></table></div><?php endif; ?>
    <?php endif; ?>
  </section>
  <?php endif; ?>
</main>
</body>
</html>
