<?php
session_name('RSKM_PATIENT_SESSION');
session_start();

require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../includes/auth.php";

requireLogin();
requireRole("patient");

$user_id = $_SESSION["user_id"] ?? 0;

if (!$user_id) {
    header("Location: ../auth/login.php");
    exit;
}

/*
|--------------------------------------------------------------------------
| AMBIL DATA PASIEN
|--------------------------------------------------------------------------
*/

$stmt = $conn->prepare("
    SELECT
        p.id,
        p.user_id,
        p.medical_record_number,
        p.nik,
        p.name,
        p.gender,
        p.birth_date,
        p.phone,
        p.address,
        p.photo,
        p.blood_type,
        p.bpjs_number,
        p.patient_type,
        u.username,
        u.email
    FROM patients p
    INNER JOIN users u ON u.id = p.user_id
    WHERE p.user_id = ?
    LIMIT 1
");

$stmt->bind_param("i", $user_id);
$stmt->execute();

$result = $stmt->get_result();
$patient = $result->fetch_assoc();

$stmt->close();

if (!$patient) {
    session_destroy();

    header("Location: ../auth/login.php");
    exit;
}

$patient_id = (int) $patient["id"];


/*
|--------------------------------------------------------------------------
| STATISTIK PENDAFTARAN
|--------------------------------------------------------------------------
*/

$total_registrations = 0;

$stmt = $conn->prepare("
    SELECT COUNT(*) AS total
    FROM registrations
    WHERE patient_id = ?
");

$stmt->bind_param("i", $patient_id);
$stmt->execute();

$result = $stmt->get_result();
$row = $result->fetch_assoc();

$total_registrations = (int) ($row["total"] ?? 0);

$stmt->close();


/*
|--------------------------------------------------------------------------
| STATISTIK REKAM MEDIS
|--------------------------------------------------------------------------
*/

$total_medical_records = 0;

$stmt = $conn->prepare("
    SELECT COUNT(*) AS total
    FROM medical_records
    WHERE patient_id = ?
");

$stmt->bind_param("i", $patient_id);
$stmt->execute();

$result = $stmt->get_result();
$row = $result->fetch_assoc();

$total_medical_records = (int) ($row["total"] ?? 0);

$stmt->close();


/*
|--------------------------------------------------------------------------
| TAGIHAN BELUM LUNAS
|--------------------------------------------------------------------------
*/

$unpaid_bills = 0;

$stmt = $conn->prepare("
    SELECT COUNT(*) AS total
    FROM bills
    WHERE patient_id = ?
    AND status IN ('unpaid', 'pending')
");

$stmt->bind_param("i", $patient_id);
$stmt->execute();

$result = $stmt->get_result();
$row = $result->fetch_assoc();

$unpaid_bills = (int) ($row["total"] ?? 0);

$stmt->close();


/*
|--------------------------------------------------------------------------
| TAGIHAN SUDAH LUNAS
|--------------------------------------------------------------------------
*/

$paid_bills = 0;

$stmt = $conn->prepare("
    SELECT COUNT(*) AS total
    FROM bills
    WHERE patient_id = ?
    AND status = 'paid'
");

$stmt->bind_param("i", $patient_id);
$stmt->execute();

$result = $stmt->get_result();
$row = $result->fetch_assoc();

$paid_bills = (int) ($row["total"] ?? 0);

$stmt->close();


/*
|--------------------------------------------------------------------------
| PENDAFTARAN TERBARU
|--------------------------------------------------------------------------
*/

$latest_registration = null;

$stmt = $conn->prepare("
    SELECT
        r.id,
        r.registration_number,
        r.registration_date,
        r.complaint,
        r.status,

        d.name AS doctor_name,

        s.name AS specialization_name,

        p.name AS polyclinic_name,

        q.queue_number,
        q.status AS queue_status

    FROM registrations r

    LEFT JOIN doctors d
        ON d.id = r.doctor_id

    LEFT JOIN specializations s
        ON s.id = d.specialization_id

    LEFT JOIN polyclinics p
        ON p.id = r.polyclinic_id

    LEFT JOIN queues q
        ON q.registration_id = r.id

    WHERE r.patient_id = ?

    ORDER BY r.id DESC

    LIMIT 1
");

$stmt->bind_param("i", $patient_id);
$stmt->execute();

$result = $stmt->get_result();

$latest_registration = $result->fetch_assoc();

$stmt->close();


/*
|--------------------------------------------------------------------------
| FORMAT DATA
|--------------------------------------------------------------------------
*/

$patient_name = htmlspecialchars(
    $patient["name"] ?? "Pasien"
);

$medical_record_number = htmlspecialchars(
    $patient["medical_record_number"] ?? "-"
);

$patient_photo = trim($patient["photo"] ?? "");

if ($patient_photo === "") {
    $patient_photo = "default.jpg";
}


/*
|--------------------------------------------------------------------------
| TANGGAL
|--------------------------------------------------------------------------
*/

function formatTanggalIndonesia($date)
{
    if (!$date) {
        return "-";
    }

    $bulan = [
        1 => "Januari",
        2 => "Februari",
        3 => "Maret",
        4 => "April",
        5 => "Mei",
        6 => "Juni",
        7 => "Juli",
        8 => "Agustus",
        9 => "September",
        10 => "Oktober",
        11 => "November",
        12 => "Desember"
    ];

    $timestamp = strtotime($date);

    if (!$timestamp) {
        return $date;
    }

    return date("d", $timestamp)
        . " "
        . $bulan[(int) date("n", $timestamp)]
        . " "
        . date("Y", $timestamp);
}


/*
|--------------------------------------------------------------------------
| STATUS PENDAFTARAN
|--------------------------------------------------------------------------
*/

function badgeStatus($status)
{
    switch (strtolower($status ?? "")) {

        case "waiting":
            return '<span class="status-badge waiting">
                        Menunggu
                    </span>';

        case "called":
            return '<span class="status-badge called">
                        Dipanggil
                    </span>';

        case "examining":
            return '<span class="status-badge examining">
                        Sedang Diperiksa
                    </span>';

        case "completed":
            return '<span class="status-badge completed">
                        Selesai
                    </span>';

        case "cancelled":
            return '<span class="status-badge cancelled">
                        Dibatalkan
                    </span>';

        default:
            return '<span class="status-badge">
                        ' . htmlspecialchars($status ?? "-") . '
                    </span>';
    }
}

?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Pasien - RS SKM</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0;
            background: linear-gradient(180deg, #f7fbfc 0%, #f2f7fa 100%);
            color: #18343a;
            font-family: Inter, Arial, Helvetica, sans-serif;
            -webkit-font-smoothing: antialiased;
        }
        a:focus-visible, button:focus-visible {
            outline: 3px solid rgba(8,127,140,.35);
            outline-offset: 3px;
        }
        .patient-page-content {
            margin-left: 242px;
            min-height: 100vh;
            padding: 0 28px 30px;
        }
        .page-topbar {
            min-height: 82px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 18px;
            border-bottom: 1px solid #e6edf1;
            background: #fff;
            margin: 0 -28px 26px;
            padding: 16px 28px;
        }
        .page-topbar h1 { font-size: 21px; font-weight: 800; margin: 0 0 4px; }
        .page-topbar p { margin: 0; color: #718096; font-size: 13px; }
        .patient-mini { display: flex; align-items: center; gap: 11px; min-width: 0; }
        .patient-avatar {
            width: 43px; height: 43px; border-radius: 50%;
            object-fit: cover; border: 2px solid #ccefe8;
        }
        .patient-mini strong, .patient-mini small { display: block; }
        .patient-mini strong { font-size: 13px; }
        .patient-mini small { color: #718096; font-size: 12px; }
        .welcome-box {
            position: relative; overflow: hidden;
            padding: 30px 32px; margin-bottom: 22px;
            color: #fff; border-radius: 18px;
            background: linear-gradient(120deg, #087f8c 0%, #099b91 52%, #20a67a 100%);
            box-shadow: 0 12px 28px rgba(8,127,140,.13);
        }
        .welcome-box::after {
            content: ""; position: absolute; width: 175px; height: 175px;
            right: -42px; top: -75px; border-radius: 50%;
            background: rgba(255,255,255,.10);
        }
        .welcome-box h2 { font-size: 25px; font-weight: 800; margin: 0 0 8px; }
        .welcome-box p { margin: 0; max-width: 720px; font-size: 14px; line-height: 1.7; opacity: .94; }
        .stat-card, .content-card {
            background: #fff; border: 1px solid #e6edf1; border-radius: 15px;
            height: 100%; box-shadow: 0 4px 16px rgba(23,55,65,.035);
        }
        .stat-card {
            display: flex; align-items: center; gap: 14px; padding: 20px;
            transition: transform .18s ease, box-shadow .18s ease;
        }
        .stat-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 9px 22px rgba(23,55,65,.08);
        }
        .stat-icon {
            width: 48px; height: 48px; flex: 0 0 48px; border-radius: 13px;
            display: grid; place-items: center; background: #e2f5f1; color: #087f8c; font-size: 21px;
        }
        .stat-card h3 { margin: 0; font-size: 24px; font-weight: 800; color: #18343a; }
        .stat-card p { margin: 4px 0 0; color: #718096; font-size: 12px; }
        .content-card { overflow: hidden; }
        .content-card .card-heading { background: #fff; }
        .card-heading h2 i { vertical-align: -1px; }
        .card-body { min-width: 0; }
        .registration-item, .quick-link { overflow-wrap: anywhere; }
        .card-heading {
            display: flex; align-items: center; justify-content: space-between; gap: 12px;
            padding: 18px 20px; border-bottom: 1px solid #edf1f4;
        }
        .card-heading h2 { font-size: 16px; font-weight: 800; margin: 0; }
        .card-body { padding: 20px; }
        .btn-skm {
            display: inline-flex; align-items: center; gap: 7px;
            border: 0; border-radius: 9px; padding: 9px 13px;
            background: #087f8c; color: #fff; text-decoration: none;
            font-size: 12px; font-weight: 700;
        }
        .btn-skm:hover { color: #fff; background: #05616b; }
        .btn-skm-outline {
            display: inline-flex; align-items: center; gap: 6px;
            border: 1px solid #b7dedd; border-radius: 9px; padding: 8px 12px;
            color: #087f8c; text-decoration: none; font-size: 12px; font-weight: 700;
            background: #fff;
        }
        .btn-skm-outline:hover { background: #effaf8; color: #05616b; }
        .registration-grid { display: grid; grid-template-columns: repeat(2, minmax(0,1fr)); gap: 11px; }
        .registration-item { min-width: 0; background: #f7fafc; border-radius: 10px; padding: 12px; }
        .registration-item small { display: block; color: #718096; font-size: 11px; margin-bottom: 5px; }
        .registration-item strong { font-size: 13px; overflow-wrap: anywhere; }
        .status-badge {
            display: inline-block; border-radius: 20px; padding: 5px 9px;
            background: #edf1f5; color: #52616b; font-size: 11px; font-weight: 700;
        }
        .status-badge.waiting { background: #fff3cd; color: #946200; }
        .status-badge.called { background: #dcecff; color: #1b5db5; }
        .status-badge.examining { background: #eee5ff; color: #6941a5; }
        .status-badge.completed { background: #dff6e8; color: #197044; }
        .status-badge.cancelled { background: #ffe4e4; color: #a52a2a; }
        .profile-summary { display: flex; align-items: center; gap: 14px; }
        .profile-photo { width: 74px; height: 74px; object-fit: cover; border-radius: 15px; border: 3px solid #d8f2ed; }
        .profile-summary h3 { font-size: 16px; font-weight: 800; margin: 0 0 5px; }
        .profile-summary p { margin: 0; color: #718096; font-size: 12px; }
        .detail-list { margin-top: 17px; }
        .detail-row {
            display: flex; justify-content: space-between; gap: 15px;
            padding: 10px 0; border-bottom: 1px solid #edf1f4; font-size: 12px;
        }
        .detail-row:last-child { border-bottom: 0; }
        .detail-label { color: #718096; }
        .detail-value { font-weight: 700; text-align: right; overflow-wrap: anywhere; }
        .quick-grid { display: grid; grid-template-columns: repeat(4, minmax(0,1fr)); gap: 10px; }
        .quick-link {
            display: flex; align-items: center; gap: 9px; padding: 13px 12px;
            border: 1px solid #e6edf1; border-radius: 11px; background: #f9fbfc;
            color: #35535a; text-decoration: none; font-size: 12px; font-weight: 700;
        }
        .quick-link i { color: #087f8c; font-size: 17px; }
        .quick-link { transition: border-color .18s ease, background .18s ease, transform .18s ease; }
        .quick-link:hover { border-color: #a8dcd5; background: #f0faf8; color: #05616b; transform: translateY(-1px); }
        .empty-state { text-align: center; padding: 22px 8px; color: #718096; }
        .empty-state i { display: block; font-size: 35px; margin-bottom: 9px; color: #9aaab3; }
        @media (max-width: 1100px) {
            .patient-page-content { padding-left: 20px; padding-right: 20px; }
            .page-topbar { margin-left: -20px; margin-right: -20px; padding-left: 20px; padding-right: 20px; }
            .quick-grid { grid-template-columns: repeat(2, minmax(0,1fr)); }
        }
        @media (max-width: 768px) {
            .patient-page-content { margin-left: 0; padding: 0 14px 22px; }
            .page-topbar { margin: 0 -14px 18px; padding: 15px 14px; align-items: flex-start; flex-wrap: wrap; }
            .page-topbar h1 { font-size: 18px; }
            .patient-mini { gap: 7px; }
            .patient-avatar { width: 36px; height: 36px; }
            .patient-mini strong { max-width: 115px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
            .welcome-box { padding: 22px 20px; border-radius: 14px; }
            .welcome-box h2 { font-size: 21px; }
            .stat-card { padding: 16px; }
            .card-heading { align-items: flex-start; flex-wrap: wrap; }
            .card-body { padding: 16px; }
            .registration-grid, .quick-grid { grid-template-columns: 1fr; }
        }
        @media (min-width: 769px) and (max-width: 900px) {
            .patient-page-content { margin-left: 230px; }
            .quick-grid { grid-template-columns: repeat(2, minmax(0,1fr)); }
            .page-topbar { flex-wrap: wrap; }
        }
        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after { scroll-behavior: auto !important; transition: none !important; }
        }
    </style>
</head>
<body>

<?php
$activePage = "dashboard";
include __DIR__ . "/../includes/patient_sidebar.php";
?>

<main class="patient-page-content">
    <header class="page-topbar">
        <div>
            <h1>Dashboard Pasien</h1>
            <p>Selamat datang di RS SKM — Sentra Kesehatan Masyarakat</p>
        </div>
        <div class="patient-mini">
            <img
                src="../assets/images/patients/<?= htmlspecialchars($patient_photo, ENT_QUOTES, 'UTF-8') ?>"
                alt="Foto pasien"
                class="patient-avatar"
                onerror="this.onerror=null;this.src='../assets/images/patients/default.jpg';"
            >
            <div>
                <strong><?= $patient_name ?></strong>
                <small>No. RM: <?= $medical_record_number ?></small>
            </div>
        </div>
    </header>

    <section class="welcome-box">
        <h2>Halo, <?= $patient_name ?> 👋</h2>
        <p>Selamat datang di Dashboard Pasien RS SKM. Kelola pendaftaran, lihat informasi dokter dan jadwal, serta pantau pembayaran Anda dari satu tempat.</p>
    </section>

    <section class="row g-3 mb-4">
        <div class="col-12 col-sm-6 col-xl-3">
            <div class="stat-card">
                <div class="stat-icon"><i class="bi bi-calendar-check"></i></div>
                <div><h3><?= $total_registrations ?></h3><p>Total Pendaftaran</p></div>
            </div>
        </div>
        <div class="col-12 col-sm-6 col-xl-3">
            <div class="stat-card">
                <div class="stat-icon"><i class="bi bi-credit-card"></i></div>
                <div><h3><?= $unpaid_bills ?></h3><p>Tagihan Belum Lunas</p></div>
            </div>
        </div>
        <div class="col-12 col-sm-6 col-xl-3">
            <div class="stat-card">
                <div class="stat-icon"><i class="bi bi-check-circle"></i></div>
                <div><h3><?= $paid_bills ?></h3><p>Tagihan Lunas</p></div>
            </div>
        </div>
    </section>

    <section class="row g-4">
        <div class="col-12 col-xl-7">
            <div class="content-card">
                <div class="card-heading">
                    <h2><i class="bi bi-calendar2-week me-2 text-success"></i>Pendaftaran Terbaru</h2>
                    <a href="registration.php" class="btn-skm-outline">Daftar Pemeriksaan</a>
                </div>
                <div class="card-body">
                    <?php if ($latest_registration): ?>
                        <div class="registration-grid">
                            <div class="registration-item"><small>Nomor Registrasi</small><strong><?= htmlspecialchars($latest_registration["registration_number"] ?? "-", ENT_QUOTES, "UTF-8") ?></strong></div>
                            <div class="registration-item"><small>Tanggal</small><strong><?= htmlspecialchars(formatTanggalIndonesia($latest_registration["registration_date"] ?? null), ENT_QUOTES, "UTF-8") ?></strong></div>
                            <div class="registration-item"><small>Dokter</small><strong><?= htmlspecialchars($latest_registration["doctor_name"] ?? "-", ENT_QUOTES, "UTF-8") ?></strong></div>
                            <div class="registration-item"><small>Poliklinik</small><strong><?= htmlspecialchars($latest_registration["polyclinic_name"] ?? "-", ENT_QUOTES, "UTF-8") ?></strong></div>
                            <div class="registration-item"><small>Spesialisasi</small><strong><?= htmlspecialchars($latest_registration["specialization_name"] ?? "-", ENT_QUOTES, "UTF-8") ?></strong></div>
                            <div class="registration-item"><small>Keluhan</small><strong><?= htmlspecialchars($latest_registration["complaint"] ?? "-", ENT_QUOTES, "UTF-8") ?></strong></div>
                            <div class="registration-item"><small>Status</small><div class="mt-1"><?= badgeStatus($latest_registration["status"] ?? "") ?></div></div>
                        </div>
                        <div class="d-flex flex-wrap gap-2 mt-4">
                            <a href="registration.php" class="btn-skm"><i class="bi bi-calendar-plus"></i>Daftar Pemeriksaan</a>
                            <a href="bills.php" class="btn-skm-outline"><i class="bi bi-receipt"></i>Lihat Pembayaran</a>
                        </div>
                    <?php else: ?>
                        <div class="empty-state">
                            <i class="bi bi-calendar2-x"></i>
                            <p>Belum ada data pendaftaran.</p>
                            <a href="registration.php" class="btn-skm">Buat Pendaftaran</a>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="col-12 col-xl-5">
            <div class="content-card">
                <div class="card-heading">
                    <h2><i class="bi bi-person-vcard me-2 text-success"></i>Data Pasien</h2>
                </div>
                <div class="card-body">
                    <div class="profile-summary">
                        <img
                            src="../assets/images/patients/<?= htmlspecialchars($patient_photo, ENT_QUOTES, 'UTF-8') ?>"
                            alt="Foto pasien"
                            class="profile-photo"
                            onerror="this.onerror=null;this.src='../assets/images/patients/default.jpg';"
                        >
                        <div>
                            <h3><?= $patient_name ?></h3>
                            <p>No. RM: <?= $medical_record_number ?></p>
                        </div>
                    </div>
                    <div class="detail-list">
                        <div class="detail-row"><span class="detail-label">NIK</span><span class="detail-value"><?= htmlspecialchars($patient["nik"] ?? "-", ENT_QUOTES, "UTF-8") ?></span></div>
                        <div class="detail-row"><span class="detail-label">Jenis Pasien</span><span class="detail-value">
                            <?php if (($patient["patient_type"] ?? "") === "bpjs"): ?>
                                <span class="status-badge completed">BPJS</span>
                            <?php else: ?>
                                <span class="status-badge">Umum</span>
                            <?php endif; ?>
                        </span></div>
                        <div class="detail-row"><span class="detail-label">No. BPJS</span><span class="detail-value"><?= htmlspecialchars($patient["bpjs_number"] ?? "-", ENT_QUOTES, "UTF-8") ?></span></div>
                        <div class="detail-row"><span class="detail-label">Jenis Kelamin</span><span class="detail-value"><?php
                            if (($patient["gender"] ?? "") === "L") echo "Laki-laki";
                            elseif (($patient["gender"] ?? "") === "P") echo "Perempuan";
                            else echo "-";
                        ?></span></div>
                        <div class="detail-row"><span class="detail-label">No. Telepon</span><span class="detail-value"><?= htmlspecialchars($patient["phone"] ?? "-", ENT_QUOTES, "UTF-8") ?></span></div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <section class="content-card mt-4">
        <div class="card-heading">
            <h2><i class="bi bi-grid me-2 text-success"></i>Layanan Pasien</h2>
            <span class="text-muted small">Pilih layanan yang dibutuhkan</span>
        </div>
        <div class="card-body">
            <div class="quick-grid">
                <a href="registration.php" class="quick-link"><i class="bi bi-calendar-plus-fill"></i><span>Pendaftaran</span></a>
                <a href="doctors.php" class="quick-link"><i class="bi bi-person-badge-fill"></i><span>Dokter & Jadwal</span></a>
                <a href="bills.php" class="quick-link"><i class="bi bi-receipt-cutoff"></i><span>Pembayaran</span></a>
            </div>
        </div>
    </section>
</main>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
