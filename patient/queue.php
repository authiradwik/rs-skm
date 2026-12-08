<?php
session_name('RSKM_PATIENT_SESSION');
session_start();

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

requireLogin();
requireRole('patient');

$userId = $_SESSION["user_id"];

/* =========================
   DATA PASIEN
========================= */

$stmtPatient = $conn->prepare("
    SELECT
        p.id,
        p.name,
        p.medical_record_number,
        p.photo
    FROM patients p
    WHERE p.user_id = ?
    LIMIT 1
");

$stmtPatient->bind_param("i", $userId);
$stmtPatient->execute();

$patient = $stmtPatient->get_result()->fetch_assoc();

if (!$patient) {
    die("Data pasien tidak ditemukan.");
}

$patientId = (int) $patient["id"];


/* =========================
   ANTREAN AKTIF / TERBARU
========================= */

$stmtActive = $conn->prepare("
    SELECT
        q.id AS queue_id,
        q.queue_number,
        q.queue_date,
        q.status AS queue_status,
        q.called_at,

        r.id AS registration_id,
        r.registration_number,
        r.registration_date,
        r.complaint,
        r.status AS registration_status,

        d.name AS doctor_name,

        s.name AS specialization_name,

        p.name AS polyclinic_name,

        ds.day,
        ds.start_time,
        ds.end_time

    FROM queues q

    INNER JOIN registrations r
        ON r.id = q.registration_id

    INNER JOIN doctors d
        ON d.id = r.doctor_id

    LEFT JOIN specializations s
        ON s.id = d.specialization_id

    INNER JOIN polyclinics p
        ON p.id = r.polyclinic_id

    LEFT JOIN doctor_schedules ds
        ON ds.id = r.schedule_id

    WHERE r.patient_id = ?

    ORDER BY
        CASE
            WHEN q.status = 'waiting' THEN 1
            WHEN q.status = 'called' THEN 2
            WHEN q.status = 'completed' THEN 3
            ELSE 4
        END,
        q.queue_date DESC,
        q.id DESC

    LIMIT 1
");

$stmtActive->bind_param("i", $patientId);
$stmtActive->execute();

$activeQueue = $stmtActive->get_result()->fetch_assoc();


/* =========================
   RIWAYAT ANTREAN
========================= */

$stmtHistory = $conn->prepare("
    SELECT
        q.id AS queue_id,
        q.queue_number,
        q.queue_date,
        q.status AS queue_status,

        r.registration_number,
        r.status AS registration_status,

        d.name AS doctor_name,

        p.name AS polyclinic_name

    FROM queues q

    INNER JOIN registrations r
        ON r.id = q.registration_id

    INNER JOIN doctors d
        ON d.id = r.doctor_id

    INNER JOIN polyclinics p
        ON p.id = r.polyclinic_id

    WHERE r.patient_id = ?

    ORDER BY q.queue_date DESC, q.id DESC

    LIMIT 10
");

$stmtHistory->bind_param("i", $patientId);
$stmtHistory->execute();

$historyResult = $stmtHistory->get_result();


/* =========================
   FUNGSI STATUS
========================= */

function queueStatusBadge($status)
{
    switch ($status) {

        case "waiting":
            return [
                "label" => "Menunggu",
                "class" => "bg-warning text-dark",
                "icon" => "bi-hourglass-split"
            ];

        case "called":
            return [
                "label" => "Sedang Dipanggil",
                "class" => "bg-primary",
                "icon" => "bi-megaphone"
            ];

        case "completed":
            return [
                "label" => "Selesai",
                "class" => "bg-success",
                "icon" => "bi-check-circle"
            ];

        case "cancelled":
            return [
                "label" => "Dibatalkan",
                "class" => "bg-danger",
                "icon" => "bi-x-circle"
            ];

        default:
            return [
                "label" => ucfirst($status),
                "class" => "bg-secondary",
                "icon" => "bi-info-circle"
            ];
    }
}

function formatTanggalIndonesia($tanggal, $format = "d F Y")
{
    if (empty($tanggal)) {
        return "-";
    }

    $timestamp = strtotime($tanggal);
    if ($timestamp === false) {
        return "-";
    }

    $bulan = [
        1 => "Januari", "Februari", "Maret", "April", "Mei", "Juni",
        "Juli", "Agustus", "September", "Oktober", "November", "Desember"
    ];

    if ($format === "d-m-Y") {
        return date("d-m-Y", $timestamp);
    }

    return date("d", $timestamp) . " " . $bulan[(int) date("n", $timestamp)] . " " . date("Y", $timestamp);
}

function formatJam($waktu)
{
    if (empty($waktu)) {
        return "-";
    }

    $timestamp = strtotime($waktu);
    return $timestamp === false ? "-" : date("H:i", $timestamp);
}

?>

<!DOCTYPE html>
<html lang="id">

<head>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title>Antrean Pasien - RS SKM</title>

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
        rel="stylesheet"
    >

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css"
        rel="stylesheet"
    >

    <style>

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            background: #f5f7fb;
            font-family: Arial, Helvetica, sans-serif;
            color: #263238;
        }




        /* CONTENT */
        .patient-page-content {
            min-height: 100vh;
            padding: 30px;
        }

        .page-header {
            margin-bottom: 25px;
        }

        .page-header h2 {
            font-weight: 800;
            margin-bottom: 5px;
        }

        .page-header p {
            margin: 0;
            color: #777;
        }


        /* =========================
           QUEUE CARD
        ========================= */

        .queue-card {
            background: #ffffff;
            border: 1px solid #e5e9ef;
            border-radius: 18px;
            overflow: hidden;
            margin-bottom: 25px;
        }

        .queue-header {
            padding: 20px 25px;
            background: #f8fbff;
            border-bottom: 1px solid #e5e9ef;
        }

        .queue-header h5 {
            margin: 0;
            font-weight: 800;
        }

        .queue-body {
            padding: 30px;
        }

        .queue-number-box {
            text-align: center;
            background: #f4f8ff;
            border: 2px dashed #bcd5ff;
            border-radius: 16px;
            padding: 25px;
        }

        .queue-label {
            color: #777;
            font-size: 14px;
            font-weight: 600;
        }

        .queue-number {
            font-size: 80px;
            line-height: 1;
            font-weight: 900;
            color: #0d6efd;
            margin: 12px 0;
        }

        .queue-date {
            font-size: 14px;
            color: #555;
        }


        /* =========================
           INFORMATION
        ========================= */

        .info-item {
            padding: 13px 0;
            border-bottom: 1px solid #eeeeee;
        }

        .info-item:last-child {
            border-bottom: none;
        }

        .info-label {
            color: #777;
            font-size: 12px;
            margin-bottom: 3px;
        }

        .info-value {
            font-weight: 700;
            font-size: 14px;
        }


        /* =========================
           STATUS
        ========================= */

        .status-box {
            border-radius: 12px;
            padding: 18px;
            margin-top: 20px;
        }

        .status-box.waiting {
            background: #fff8e1;
            border: 1px solid #ffe082;
        }

        .status-box.called {
            background: #e8f1ff;
            border: 1px solid #b6d0ff;
        }

        .status-box.completed {
            background: #eaf8ef;
            border: 1px solid #b9e5c7;
        }

        .status-box.cancelled {
            background: #fff0f0;
            border: 1px solid #f3b8b8;
        }


        /* =========================
           EMPTY
        ========================= */

        .empty-box {
            background: #ffffff;
            border: 1px solid #e5e9ef;
            border-radius: 16px;
            padding: 60px 20px;
            text-align: center;
        }

        .empty-icon {
            font-size: 55px;
            color: #adb5bd;
        }


        /* =========================
           TABLE
        ========================= */

        .history-card {
            background: #ffffff;
            border: 1px solid #e5e9ef;
            border-radius: 16px;
            overflow: hidden;
        }

        .history-header {
            padding: 20px 25px;
            border-bottom: 1px solid #e5e9ef;
        }

        .history-header h5 {
            margin: 0;
            font-weight: 800;
        }

        .table {
            margin-bottom: 0;
        }

        .table th {
            font-size: 12px;
            color: #666;
            background: #f8f9fa;
            white-space: nowrap;
        }

        .table td {
            font-size: 13px;
            vertical-align: middle;
        }


        /* =========================
           MOBILE
        ========================= */

        @media (max-width: 991px) {
            .patient-page-content {
                padding: 20px;
            }

            .queue-number {
                font-size: 60px;
            }

            .queue-body {
                padding: 22px;
            }
        }

        @media (max-width: 576px) {
            .patient-page-content {
                padding: 16px 12px;
            }

            .page-header h2 {
                font-size: 1.45rem;
            }

            .queue-header,
            .history-header {
                padding: 16px;
            }

            .queue-header .d-flex {
                align-items: flex-start !important;
                gap: 10px;
                flex-wrap: wrap;
            }

            .queue-body {
                padding: 16px;
            }

            .queue-number-box {
                padding: 22px 12px;
            }

            .queue-number {
                font-size: clamp(48px, 16vw, 64px);
            }

            .status-box {
                padding: 14px;
            }

            .queue-body .text-end {
                display: flex;
                flex-direction: column;
                gap: 10px;
            }

            .queue-body .text-end .btn {
                width: 100%;
            }

            .empty-box {
                padding: 42px 16px;
            }

            .table th,
            .table td {
                padding: 11px 12px;
            }
        }

    </style>

</head>

<body>


<?php $activePage = "queue"; include __DIR__ . "/../includes/patient_sidebar.php"; ?>


<!-- =========================
     MAIN CONTENT
========================= -->

<main class="patient-page-content">


    <div class="page-header">

        <h2>
            Antrean Saya
        </h2>

        <p>
            Pantau nomor dan status antrean pemeriksaan Anda.
        </p>

    </div>


    <?php if ($activeQueue): ?>

        <?php

        $statusData = queueStatusBadge(
            $activeQueue["queue_status"]
        );

        ?>


        <!-- =========================
             ANTREAN TERBARU
        ========================= -->

        <div class="queue-card">

            <div class="queue-header">

                <div class="d-flex justify-content-between align-items-center">

                    <div>

                        <h5>
                            <i class="bi bi-ticket-perforated"></i>

                            Antrean Pemeriksaan
                        </h5>

                    </div>

                    <span
                        class="badge <?= $statusData["class"] ?>"
                    >

                        <i
                            class="bi <?= $statusData["icon"] ?>"
                        ></i>

                        <?= htmlspecialchars($statusData["label"]) ?>

                    </span>

                </div>

            </div>


            <div class="queue-body">

                <div class="row g-4">


                    <!-- NOMOR ANTREAN -->

                    <div class="col-lg-5">

                        <div class="queue-number-box">

                            <div class="queue-label">
                                NOMOR ANTREAN
                            </div>

                            <div class="queue-number">

                                <?= htmlspecialchars(
                                    $activeQueue["queue_number"]
                                ) ?>

                            </div>

                            <div class="queue-date">

                                <i class="bi bi-calendar3"></i>

                                <?= htmlspecialchars(formatTanggalIndonesia($activeQueue["queue_date"])) ?>

                            </div>

                        </div>


                        <?php

                        $statusClass =
                            $activeQueue["queue_status"];

                        ?>


                        <div
                            class="status-box <?= htmlspecialchars(
                                $statusClass
                            ) ?>"
                        >

                            <div class="fw-bold">

                                <i
                                    class="bi <?= $statusData["icon"] ?>"
                                ></i>

                                Status Antrean:
                                <?= htmlspecialchars($statusData["label"]) ?>

                            </div>


                            <?php if (
                                $activeQueue["queue_status"]
                                === "waiting"
                            ): ?>

                                <small class="d-block mt-2">

                                    Silakan menunggu sampai
                                    nomor antrean Anda dipanggil.

                                </small>

                            <?php elseif (
                                $activeQueue["queue_status"]
                                === "called"
                            ): ?>

                                <small class="d-block mt-2">

                                    Nomor antrean Anda sedang dipanggil.
                                    Silakan menuju poliklinik.

                                </small>

                            <?php elseif (
                                $activeQueue["queue_status"]
                                === "completed"
                            ): ?>

                                <small class="d-block mt-2">

                                    Pemeriksaan untuk antrean ini
                                    telah selesai.

                                </small>

                            <?php elseif (
                                $activeQueue["queue_status"]
                                === "cancelled"
                            ): ?>

                                <small class="d-block mt-2">

                                    Antrean ini telah dibatalkan.

                                </small>

                            <?php endif; ?>

                        </div>

                    </div>


                    <!-- DETAIL -->

                    <div class="col-lg-7">

                        <h5 class="fw-bold mb-3">

                            Detail Pemeriksaan

                        </h5>


                        <div class="info-item">

                            <div class="info-label">
                                Nomor Pendaftaran
                            </div>

                            <div class="info-value">

                                <?= htmlspecialchars(
                                    $activeQueue["registration_number"]
                                ) ?>

                            </div>

                        </div>


                        <div class="info-item">

                            <div class="info-label">
                                Dokter
                            </div>

                            <div class="info-value">

                                <?= htmlspecialchars(
                                    $activeQueue["doctor_name"]
                                ) ?>

                            </div>

                            <?php if (
                                !empty(
                                    $activeQueue[
                                        "specialization_name"
                                    ]
                                )
                            ): ?>

                                <small class="text-muted">

                                    <?= htmlspecialchars(
                                        $activeQueue[
                                            "specialization_name"
                                        ]
                                    ) ?>

                                </small>

                            <?php endif; ?>

                        </div>


                        <div class="info-item">

                            <div class="info-label">
                                Poliklinik
                            </div>

                            <div class="info-value">

                                <?= htmlspecialchars(
                                    $activeQueue["polyclinic_name"]
                                ) ?>

                            </div>

                        </div>


                        <div class="info-item">

                            <div class="info-label">
                                Jadwal Praktik
                            </div>

                            <div class="info-value">

                                <?= htmlspecialchars($activeQueue["day"] ?? "-") ?>

                                ,

                                <?= htmlspecialchars(formatJam($activeQueue["start_time"])) ?>

                                -

                                <?= htmlspecialchars(formatJam($activeQueue["end_time"])) ?>

                            </div>

                        </div>


                        <div class="info-item">

                            <div class="info-label">
                                Keluhan
                            </div>

                            <div class="info-value">

                                <?= nl2br(
                                    htmlspecialchars(
                                        $activeQueue["complaint"]
                                    )
                                ) ?>

                            </div>

                        </div>


                        <?php if (
                            !empty(
                                $activeQueue["called_at"]
                            )
                        ): ?>

                            <div class="info-item">

                                <div class="info-label">
                                    Waktu Dipanggil
                                </div>

                                <div class="info-value">

                                    <?= date(
                                        "d-m-Y H:i",
                                        strtotime(
                                            $activeQueue["called_at"]
                                        )
                                    ) ?>

                                </div>

                            </div>

                        <?php endif; ?>

                    </div>

                </div>


                <div class="text-end mt-4">

                    <button
                        type="button"
                        onclick="window.print()"
                        class="btn btn-outline-primary"
                    >

                        <i class="bi bi-printer"></i>

                        Cetak Antrean

                    </button>

                    <a
                        href="registration.php"
                        class="btn btn-primary"
                    >

                        <i class="bi bi-calendar-plus"></i>

                        Pendaftaran Baru

                    </a>

                </div>

            </div>

        </div>


    <?php else: ?>


        <!-- =========================
             BELUM ADA ANTREAN
        ========================= -->

        <div class="empty-box">

            <i class="bi bi-ticket-perforated empty-icon"></i>

            <h4 class="fw-bold mt-3">

                Belum Ada Antrean

            </h4>

            <p class="text-muted">

                Anda belum memiliki antrean pemeriksaan.

            </p>

            <a
                href="doctors.php"
                class="btn btn-primary"
            >

                <i class="bi bi-person-badge"></i>

                Cari Dokter

            </a>

        </div>

    <?php endif; ?>


    <!-- =========================
         RIWAYAT ANTREAN
    ========================= -->

    <div class="history-card mt-4">

        <div class="history-header">

            <h5>

                <i class="bi bi-clock-history"></i>

                Riwayat Antrean

            </h5>

        </div>


        <div class="table-responsive">

            <table class="table table-hover">

                <thead>

                    <tr>

                        <th>
                            Tanggal
                        </th>

                        <th>
                            Nomor
                        </th>

                        <th>
                            Dokter
                        </th>

                        <th>
                            Poliklinik
                        </th>

                        <th>
                            No. Pendaftaran
                        </th>

                        <th>
                            Status
                        </th>

                    </tr>

                </thead>


                <tbody>

                    <?php if (
                        $historyResult->num_rows === 0
                    ): ?>

                        <tr>

                            <td
                                colspan="6"
                                class="text-center text-muted py-4"
                            >

                                Belum ada riwayat antrean.

                            </td>

                        </tr>

                    <?php else: ?>


                        <?php while (
                            $history =
                                $historyResult->fetch_assoc()
                        ): ?>

                            <?php

                            $historyStatus =
                                queueStatusBadge(
                                    $history["queue_status"]
                                );

                            ?>


                            <tr>

                                <td>

                                    <?= htmlspecialchars(formatTanggalIndonesia($history["queue_date"], "d-m-Y")) ?>

                                </td>


                                <td>

                                    <strong>

                                        <?= htmlspecialchars(
                                            $history["queue_number"]
                                        ) ?>

                                    </strong>

                                </td>


                                <td>

                                    <?= htmlspecialchars(
                                        $history["doctor_name"]
                                    ) ?>

                                </td>


                                <td>

                                    <?= htmlspecialchars(
                                        $history["polyclinic_name"]
                                    ) ?>

                                </td>


                                <td>

                                    <?= htmlspecialchars(
                                        $history[
                                            "registration_number"
                                        ]
                                    ) ?>

                                </td>


                                <td>

                                    <span
                                        class="badge <?= $historyStatus["class"] ?>"
                                    >

                                        <i
                                            class="bi <?= $historyStatus["icon"] ?>"
                                        ></i>

                                        <?= htmlspecialchars($historyStatus["label"]) ?>

                                    </span>

                                </td>

                            </tr>

                        <?php endwhile; ?>

                    <?php endif; ?>

                </tbody>

            </table>

        </div>

    </div>

</main>


<script
    src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"
></script>


<style>

    @media print {

        body {
            background: #ffffff !important;
            color: #000000 !important;
        }

        .sidebar,
        .patient-sidebar,
        .page-header,
        .history-card,
        .btn {
            display: none !important;
        }

        .patient-page-content {
            min-height: auto;
            margin: 0 !important;
            padding: 0 !important;
        }

        .queue-card {
            border: 1px solid #cccccc;
            border-radius: 10px;
            box-shadow: none;
            break-inside: avoid;
        }

        .queue-header {
            background: #ffffff !important;
        }

        .queue-body {
            padding: 20px;
        }

        .queue-number-box {
            background: #ffffff !important;
            border: 2px dashed #777777;
        }

        .status-box {
            break-inside: avoid;
        }

    }

</style>

</body>

</html>