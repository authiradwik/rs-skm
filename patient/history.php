<?php
session_name('RSKM_PATIENT_SESSION');
session_start();

require_once "../config/database.php";
require_once "../includes/auth.php";

requireRole("patient");

$userId = $_SESSION["user_id"] ?? 0;

/* =========================
   DATA PASIEN
========================= */
$patientStmt = $conn->prepare("
    SELECT 
        p.id,
        p.name,
        p.medical_record_number,
        p.patient_type,
        p.bpjs_number
    FROM patients p
    INNER JOIN users u ON u.id = p.user_id
    WHERE p.user_id = ?
    LIMIT 1
");

$patientStmt->bind_param("i", $userId);
$patientStmt->execute();

$patient = $patientStmt->get_result()->fetch_assoc();

if (!$patient) {
    die("Data pasien tidak ditemukan.");
}

$patientId = (int) $patient["id"];

/* =========================
   DETAIL REKAM MEDIS
========================= */
$selectedId = isset($_GET["id"]) ? (int) $_GET["id"] : 0;

$detail = null;

if ($selectedId > 0) {

    $detailStmt = $conn->prepare("
        SELECT
            mr.id,
            mr.complaint,
            mr.diagnosis,
            mr.blood_pressure,
            mr.temperature,
            mr.weight,
            mr.notes,
            mr.created_at,

            r.registration_number,
            r.registration_date,

            d.name AS doctor_name,
            s.name AS specialization_name,

            pc.name AS polyclinic_name

        FROM medical_records mr

        INNER JOIN registrations r 
            ON r.id = mr.registration_id

        INNER JOIN doctors d 
            ON d.id = mr.doctor_id

        LEFT JOIN specializations s 
            ON s.id = d.specialization_id

        INNER JOIN polyclinics pc 
            ON pc.id = r.polyclinic_id

        WHERE mr.id = ?
          AND mr.patient_id = ?

        LIMIT 1
    ");

    $detailStmt->bind_param("ii", $selectedId, $patientId);
    $detailStmt->execute();

    $detail = $detailStmt->get_result()->fetch_assoc();
}

/* =========================
   RIWAYAT KUNJUNGAN
========================= */
$historyStmt = $conn->prepare("
    SELECT
        mr.id,
        mr.complaint,
        mr.diagnosis,
        mr.created_at,

        r.registration_number,
        r.registration_date,
        r.status AS registration_status,

        d.name AS doctor_name,
        s.name AS specialization_name,

        pc.name AS polyclinic_name

    FROM medical_records mr

    INNER JOIN registrations r
        ON r.id = mr.registration_id

    INNER JOIN doctors d
        ON d.id = mr.doctor_id

    LEFT JOIN specializations s
        ON s.id = d.specialization_id

    INNER JOIN polyclinics pc
        ON pc.id = r.polyclinic_id

    WHERE mr.patient_id = ?

    ORDER BY mr.created_at DESC, mr.id DESC
");

$historyStmt->bind_param("i", $patientId);
$historyStmt->execute();

$history = $historyStmt->get_result();

/* =========================
   HELPER STATUS
========================= */
function statusBadge($status)
{
    switch ($status) {
        case "completed":
            return '<span class="badge bg-success">Selesai</span>';

        case "examining":
            return '<span class="badge bg-warning text-dark">Sedang Diperiksa</span>';

        case "called":
            return '<span class="badge bg-primary">Dipanggil</span>';

        case "waiting":
            return '<span class="badge bg-secondary">Menunggu</span>';

        case "cancelled":
            return '<span class="badge bg-danger">Dibatalkan</span>';

        default:
            return '<span class="badge bg-light text-dark">' .
                htmlspecialchars($status) .
                '</span>';
    }
}
?>

<!DOCTYPE html>
<html lang="id">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Riwayat & Rekam Medis - RS SKM</title>

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
        rel="stylesheet"
    >

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css"
        rel="stylesheet"
    >

    <style>

        body {
            background: #f5f7fb;
            font-family: Arial, sans-serif;
        }

        .main-content {
            margin-left: 242px;
            min-height: 100vh;
            padding: 0 28px 30px;
            box-sizing: border-box;
        }

        .page-header {
            background: #ffffff;
            border-radius: 16px;
            padding: 25px;
            margin-bottom: 25px;
            border: 1px solid #e9ecef;
        }

        .card-custom {
            background: #ffffff;
            border: none;
            border-radius: 16px;
            box-shadow: 0 4px 18px rgba(0,0,0,.05);
        }

        .history-item {
            border: 1px solid #e9ecef;
            border-radius: 14px;
            padding: 18px;
            margin-bottom: 15px;
            transition: .2s;
        }

        .history-item:hover {
            border-color: #0d6efd;
            transform: translateY(-2px);
        }

        .medical-box {
            background: #f8f9fa;
            border-radius: 12px;
            padding: 16px;
            height: 100%;
        }

        .label {
            font-size: 12px;
            color: #6c757d;
            margin-bottom: 4px;
        }

        .value {
            font-weight: 600;
            color: #212529;
        }

        @media (max-width: 991px) {

            .main-content {
                margin-left: 0;
                padding: 0 14px 22px;
            }

        }

    </style>

</head>

<body>

<?php
$activePage = "history";
include __DIR__ . "/../includes/patient_sidebar.php";
?>


<!-- MAIN -->
<div class="main-content">

    <div class="page-header">

        <div class="d-flex justify-content-between align-items-center flex-wrap gap-3">

            <div>

                <h3 class="fw-bold mb-1">
                    Riwayat & Rekam Medis
                </h3>

                <p class="text-muted mb-0">
                    Lihat riwayat pemeriksaan dan hasil rekam medis Anda.
                </p>

            </div>

            <div class="text-end">

                <div class="small text-muted">
                    Nomor Rekam Medis
                </div>

                <strong>
                    <?= htmlspecialchars($patient["medical_record_number"]) ?>
                </strong>

            </div>

        </div>

    </div>


    <div class="row g-4">

        <!-- RIWAYAT -->
        <div class="<?= $detail ? 'col-lg-5' : 'col-12' ?>">

            <div class="card card-custom">

                <div class="card-body">

                    <h5 class="fw-bold mb-4">
                        <i class="bi bi-clock-history text-primary"></i>
                        Riwayat Kunjungan
                    </h5>

                    <?php if ($history->num_rows === 0): ?>

                        <div class="text-center py-5">

                            <i
                                class="bi bi-folder2-open fs-1 text-muted"
                            ></i>

                            <h6 class="mt-3">
                                Belum Ada Riwayat
                            </h6>

                            <p class="text-muted small">
                                Rekam medis akan muncul setelah Anda diperiksa dokter.
                            </p>

                            <a
                                href="registration.php"
                                class="btn btn-primary"
                            >
                                <i class="bi bi-calendar-plus"></i>
                                Daftar Pemeriksaan
                            </a>

                        </div>

                    <?php else: ?>

                        <?php while ($row = $history->fetch_assoc()): ?>

                            <div class="history-item">

                                <div class="d-flex justify-content-between align-items-start gap-3">

                                    <div>

                                        <div class="fw-bold">
                                            <?= htmlspecialchars($row["polyclinic_name"]) ?>
                                        </div>

                                        <div class="small text-muted mt-1">
                                            <i class="bi bi-person-badge"></i>
                                            Dr. <?= htmlspecialchars($row["doctor_name"]) ?>
                                        </div>

                                        <?php if (!empty($row["specialization_name"])): ?>

                                            <div class="small text-muted">
                                                <?= htmlspecialchars($row["specialization_name"]) ?>
                                            </div>

                                        <?php endif; ?>

                                    </div>

                                    <?= statusBadge($row["registration_status"]) ?>

                                </div>

                                <hr>

                                <div class="small text-muted mb-2">

                                    <i class="bi bi-calendar3"></i>

                                    <?= date(
                                        "d F Y",
                                        strtotime($row["registration_date"])
                                    ) ?>

                                </div>

                                <div class="mb-2">

                                    <span class="small text-muted">
                                        Keluhan:
                                    </span>

                                    <div>
                                        <?= htmlspecialchars(
                                            $row["complaint"] ?: "-"
                                        ) ?>
                                    </div>

                                </div>

                                <div class="mb-3">

                                    <span class="small text-muted">
                                        Diagnosis:
                                    </span>

                                    <div class="fw-semibold">
                                        <?= htmlspecialchars(
                                            $row["diagnosis"] ?: "Belum tersedia"
                                        ) ?>
                                    </div>

                                </div>

                                <a
                                    href="history.php?id=<?= $row["id"] ?>"
                                    class="btn btn-outline-primary btn-sm"
                                >
                                    <i class="bi bi-file-medical"></i>
                                    Lihat Rekam Medis
                                </a>

                            </div>

                        <?php endwhile; ?>

                    <?php endif; ?>

                </div>

            </div>

        </div>


        <!-- DETAIL REKAM MEDIS -->
        <?php if ($detail): ?>

            <div class="col-lg-7">

                <div class="card card-custom">

                    <div class="card-body">

                        <div class="d-flex justify-content-between align-items-start mb-4">

                            <div>

                                <h5 class="fw-bold mb-1">
                                    <i class="bi bi-file-medical text-primary"></i>
                                    Detail Rekam Medis
                                </h5>

                                <div class="small text-muted">
                                    <?= htmlspecialchars(
                                        $detail["registration_number"]
                                    ) ?>
                                </div>

                            </div>

                            <a
                                href="history.php"
                                class="btn btn-light btn-sm"
                            >
                                <i class="bi bi-arrow-left"></i>
                                Kembali
                            </a>

                        </div>


                        <!-- INFORMASI KUNJUNGAN -->
                        <div class="row g-3 mb-4">

                            <div class="col-md-6">

                                <div class="medical-box">

                                    <div class="label">
                                        Tanggal Pemeriksaan
                                    </div>

                                    <div class="value">
                                        <?= date(
                                            "d F Y",
                                            strtotime($detail["registration_date"])
                                        ) ?>
                                    </div>

                                </div>

                            </div>

                            <div class="col-md-6">

                                <div class="medical-box">

                                    <div class="label">
                                        Poliklinik
                                    </div>

                                    <div class="value">
                                        <?= htmlspecialchars(
                                            $detail["polyclinic_name"]
                                        ) ?>
                                    </div>

                                </div>

                            </div>

                            <div class="col-md-6">

                                <div class="medical-box">

                                    <div class="label">
                                        Dokter
                                    </div>

                                    <div class="value">
                                        Dr. <?= htmlspecialchars(
                                            $detail["doctor_name"]
                                        ) ?>
                                    </div>

                                </div>

                            </div>

                            <div class="col-md-6">

                                <div class="medical-box">

                                    <div class="label">
                                        Spesialisasi
                                    </div>

                                    <div class="value">
                                        <?= htmlspecialchars(
                                            $detail["specialization_name"] ?: "-"
                                        ) ?>
                                    </div>

                                </div>

                            </div>

                        </div>


                        <!-- HASIL PEMERIKSAAN -->
                        <h6 class="fw-bold mb-3">
                            Hasil Pemeriksaan
                        </h6>

                        <div class="row g-3 mb-4">

                            <div class="col-md-6">

                                <div class="medical-box">

                                    <div class="label">
                                        Keluhan
                                    </div>

                                    <div class="value">
                                        <?= nl2br(
                                            htmlspecialchars(
                                                $detail["complaint"] ?: "-"
                                            )
                                        ) ?>
                                    </div>

                                </div>

                            </div>

                            <div class="col-md-6">

                                <div class="medical-box">

                                    <div class="label">
                                        Diagnosis
                                    </div>

                                    <div class="value">
                                        <?= nl2br(
                                            htmlspecialchars(
                                                $detail["diagnosis"] ?: "-"
                                            )
                                        ) ?>
                                    </div>

                                </div>

                            </div>

                        </div>


                        <!-- TANDA VITAL -->
                        <h6 class="fw-bold mb-3">
                            Pemeriksaan Fisik
                        </h6>

                        <div class="row g-3 mb-4">

                            <div class="col-md-4">

                                <div class="medical-box text-center">

                                    <i class="bi bi-heart-pulse fs-3 text-danger"></i>

                                    <div class="label mt-2">
                                        Tekanan Darah
                                    </div>

                                    <div class="value">
                                        <?= htmlspecialchars(
                                            $detail["blood_pressure"] ?: "-"
                                        ) ?>
                                    </div>

                                </div>

                            </div>

                            <div class="col-md-4">

                                <div class="medical-box text-center">

                                    <i class="bi bi-thermometer-half fs-3 text-danger"></i>

                                    <div class="label mt-2">
                                        Suhu Tubuh
                                    </div>

                                    <div class="value">
                                        <?= htmlspecialchars(
                                            $detail["temperature"] ?: "-"
                                        ) ?>
                                        <?= !empty($detail["temperature"]) ? "°C" : "" ?>
                                    </div>

                                </div>

                            </div>

                            <div class="col-md-4">

                                <div class="medical-box text-center">

                                    <i class="bi bi-speedometer2 fs-3 text-primary"></i>

                                    <div class="label mt-2">
                                        Berat Badan
                                    </div>

                                    <div class="value">
                                        <?= htmlspecialchars(
                                            $detail["weight"] ?: "-"
                                        ) ?>
                                        <?= !empty($detail["weight"]) ? " kg" : "" ?>
                                    </div>

                                </div>

                            </div>

                        </div>


                        <!-- CATATAN DOKTER -->
                        <h6 class="fw-bold mb-3">
                            Catatan Dokter
                        </h6>

                        <div class="medical-box">

                            <?php if (!empty($detail["notes"])): ?>

                                <?= nl2br(
                                    htmlspecialchars($detail["notes"])
                                ) ?>

                            <?php else: ?>

                                <span class="text-muted">
                                    Tidak ada catatan tambahan dari dokter.
                                </span>

                            <?php endif; ?>

                        </div>

                    </div>

                </div>

            </div>

        <?php endif; ?>

    </div>

</div>

<script
    src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"
></script>

</body>
</html>