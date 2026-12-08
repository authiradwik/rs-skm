<?php
session_name('RSKM_PATIENT_SESSION');
session_start();

require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../includes/auth.php";

requireLogin();
requireRole("patient");

$userId = $_SESSION["user_id"];

/* =========================
   DATA PASIEN
========================= */
$stmtPatient = $conn->prepare("
    SELECT
        p.id,
        p.name,
        p.nik,
        p.bpjs_number,
        p.patient_type,
        p.gender,
        p.birth_date,
        p.phone,
        p.address,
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
   PARAMETER DARI HALAMAN DOKTER
========================= */
$selectedDoctor = (int) ($_GET["doctor_id"] ?? $_POST["doctor_id"] ?? 0);
$selectedPolyclinic = (int) ($_GET["polyclinic_id"] ?? $_POST["polyclinic_id"] ?? 0);
$selectedSchedule = (int) ($_GET["schedule_id"] ?? $_POST["schedule_id"] ?? 0);


/* =========================
   PESAN
========================= */
$errors = [];
$success = "";
$registrationData = null;

/** Tarif konsultasi default berdasarkan spesialisasi dokter. */
function rskmConsultationFee(string $specialization): float
{
    $specialization = strtolower(trim($specialization));

    if (str_contains($specialization, 'umum')) {
        return 100000;
    }
    if (str_contains($specialization, 'gigi') || str_contains($specialization, 'dent')) {
        return 150000;
    }
    if ($specialization !== '') {
        return 175000;
    }
    return 125000;
}


/* =========================
   PROSES PENDAFTARAN
========================= */
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $doctorId = (int) ($_POST["doctor_id"] ?? 0);
    $polyclinicId = (int) ($_POST["polyclinic_id"] ?? 0);
    $scheduleId = (int) ($_POST["schedule_id"] ?? 0);

    $registrationDate = trim($_POST["registration_date"] ?? "");
    $complaint = trim($_POST["complaint"] ?? "");

    $patientType = trim($_POST["patient_type"] ?? "");

    /* =========================
       VALIDASI
    ========================= */

    if ($doctorId <= 0) {
        $errors[] = "Dokter harus dipilih.";
    }

    if ($polyclinicId <= 0) {
        $errors[] = "Poliklinik harus dipilih.";
    }

    if ($scheduleId <= 0) {
        $errors[] = "Jadwal dokter harus dipilih.";
    }

    if ($registrationDate === "") {
        $errors[] = "Tanggal pemeriksaan harus dipilih.";
    }

    if ($complaint === "") {
        $errors[] = "Keluhan harus diisi.";
    }

    if (!in_array($patientType, ["umum", "bpjs"], true)) {
        $errors[] = "Jenis pasien tidak valid.";
    }


    /* =========================
       VALIDASI BPJS
    ========================= */

    if ($patientType === "bpjs") {

        if (
            empty($patient["bpjs_number"]) ||
            $patient["bpjs_number"] === "-"
        ) {
            $errors[] = "Nomor BPJS belum tersedia pada profil pasien.";
        }
    }


    /* =========================
       VALIDASI TANGGAL
    ========================= */

    if ($registrationDate !== "") {

        $dateObject = DateTime::createFromFormat(
            "Y-m-d",
            $registrationDate
        );

        if (
            !$dateObject ||
            $dateObject->format("Y-m-d") !== $registrationDate
        ) {
            $errors[] = "Format tanggal pemeriksaan tidak valid.";
        } elseif ($registrationDate < date("Y-m-d")) {
            $errors[] = "Tanggal pemeriksaan tidak boleh sebelum hari ini.";
        }
    }


    /* =========================
       CEK JADWAL
    ========================= */

    if (
        empty($errors) &&
        $doctorId > 0 &&
        $polyclinicId > 0 &&
        $scheduleId > 0
    ) {

        $stmtSchedule = $conn->prepare("
            SELECT
                ds.id,
                ds.doctor_id,
                ds.polyclinic_id,
                ds.day,
                ds.start_time,
                ds.end_time,
                ds.quota,
                ds.status,

                d.name AS doctor_name,
                p.name AS polyclinic_name,
                COALESCE(sp.name, '') AS specialization_name

            FROM doctor_schedules ds

            INNER JOIN doctors d
                ON d.id = ds.doctor_id

            LEFT JOIN specializations sp
                ON sp.id = d.specialization_id

            INNER JOIN polyclinics p
                ON p.id = ds.polyclinic_id

            WHERE ds.id = ?
              AND ds.doctor_id = ?
              AND ds.polyclinic_id = ?
              AND ds.status = 'active'
              AND d.status = 'active'
              AND p.status = 'active'

            LIMIT 1
        ");

        $stmtSchedule->bind_param(
            "iii",
            $scheduleId,
            $doctorId,
            $polyclinicId
        );

        $stmtSchedule->execute();

        $schedule = $stmtSchedule->get_result()->fetch_assoc();

        if (!$schedule) {

            $errors[] = "Jadwal dokter tidak ditemukan atau sudah tidak aktif.";

        } else {

            /* =========================
               CEK HARI JADWAL
            ========================= */

            $dayMap = [
                "Sunday" => "Minggu",
                "Monday" => "Senin",
                "Tuesday" => "Selasa",
                "Wednesday" => "Rabu",
                "Thursday" => "Kamis",
                "Friday" => "Jumat",
                "Saturday" => "Sabtu"
            ];

            $selectedDayEnglish = date(
                "l",
                strtotime($registrationDate)
            );

            $selectedDay = $dayMap[$selectedDayEnglish] ?? "";

            if ($selectedDay !== $schedule["day"]) {

                $errors[] =
                    "Dokter tidak memiliki jadwal pada hari " .
                    $selectedDay .
                    ". Jadwal dokter adalah hari " .
                    $schedule["day"] .
                    ".";

            }
        }
    }


    /* =========================
       CEK PENDAFTARAN GANDA
    ========================= */

    if (
        empty($errors) &&
        $registrationDate !== ""
    ) {

        $stmtDuplicate = $conn->prepare("
            SELECT id
            FROM registrations
            WHERE patient_id = ?
              AND registration_date = ?
              AND status IN ('waiting', 'called', 'examining')
            LIMIT 1
        ");

        $stmtDuplicate->bind_param(
            "is",
            $patientId,
            $registrationDate
        );

        $stmtDuplicate->execute();

        $duplicate = $stmtDuplicate->get_result()->fetch_assoc();

        if ($duplicate) {
            $errors[] =
                "Anda sudah memiliki pendaftaran aktif pada tanggal tersebut.";
        }
    }


    /* =========================
       SIMPAN PENDAFTARAN
    ========================= */

    if (empty($errors)) {

        try {

            $conn->begin_transaction();


            /* =========================
               NOMOR PENDAFTARAN
            ========================= */

            $registrationNumber =
                "REG-" .
                date("Ymd") .
                "-" .
                strtoupper(substr(uniqid(), -6));


            /* =========================
               INSERT REGISTRASI
            ========================= */

            $registrationStatus = "waiting";

            $stmtRegistration = $conn->prepare("
                INSERT INTO registrations
                (
                    registration_number,
                    patient_id,
                    doctor_id,
                    polyclinic_id,
                    schedule_id,
                    registration_date,
                    complaint,
                    status,
                    created_at
                )
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())
            ");

            $stmtRegistration->bind_param(
                "siiiisss",
                $registrationNumber,
                $patientId,
                $doctorId,
                $polyclinicId,
                $scheduleId,
                $registrationDate,
                $complaint,
                $registrationStatus
            );

            $stmtRegistration->execute();

            $registrationId = (int) $conn->insert_id;

            /* =========================
               BUAT TAGIHAN AWAL
               Satu tagihan untuk satu pendaftaran.
            ========================= */
            $consultationFee = rskmConsultationFee(
                (string) ($schedule["specialization_name"] ?? "")
            );
            $medicineFee = 0.0;
            $laboratoryFee = 0.0;
            $roomFee = 0.0;
            $initialTotal = $consultationFee;
            $billStatus = "unpaid";
            $billNumber = "BILL-" . date("Ymd") . "-" . str_pad((string) $registrationId, 6, "0", STR_PAD_LEFT);

            $stmtBill = $conn->prepare("
                INSERT INTO bills
                (patient_id, registration_id, bill_number, consultation_fee, medicine_fee, laboratory_fee, room_fee, total, status, created_at, updated_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())
            ");
            if (!$stmtBill) {
                throw new RuntimeException("Tagihan awal gagal disiapkan.");
            }
            $stmtBill->bind_param(
                "iisddddds",
                $patientId,
                $registrationId,
                $billNumber,
                $consultationFee,
                $medicineFee,
                $laboratoryFee,
                $roomFee,
                $initialTotal,
                $billStatus
            );
            if (!$stmtBill->execute()) {
                throw new RuntimeException("Tagihan awal gagal dibuat: " . $stmtBill->error);
            }
            $stmtBill->close();


            /* =========================
               CARI NOMOR ANTREAN
            ========================= */

            $stmtLastQueue = $conn->prepare("
                SELECT MAX(queue_number) AS last_queue
                FROM queues
                WHERE polyclinic_id = ?
                  AND queue_date = ?
            ");

            $stmtLastQueue->bind_param(
                "is",
                $polyclinicId,
                $registrationDate
            );

            $stmtLastQueue->execute();

            $lastQueueData =
                $stmtLastQueue->get_result()->fetch_assoc();

            $lastQueue = (int) ($lastQueueData["last_queue"] ?? 0);

            $queueNumber = $lastQueue + 1;


            /* =========================
               INSERT ANTREAN
            ========================= */

            $queueStatus = "waiting";

            $stmtQueue = $conn->prepare("
                INSERT INTO queues
                (
                    registration_id,
                    polyclinic_id,
                    queue_number,
                    queue_date,
                    status,
                    created_at
                )
                VALUES (?, ?, ?, ?, ?, NOW())
            ");

            $stmtQueue->bind_param(
                "iiiss",
                $registrationId,
                $polyclinicId,
                $queueNumber,
                $registrationDate,
                $queueStatus
            );

            $stmtQueue->execute();


            $conn->commit();


            /* =========================
               DATA KONFIRMASI
            ========================= */

            $registrationData = [
                "registration_number" => $registrationNumber,
                "queue_number" => $queueNumber,
                "doctor_name" => $schedule["doctor_name"],
                "polyclinic_name" => $schedule["polyclinic_name"],
                "day" => $schedule["day"],
                "start_time" => $schedule["start_time"],
                "end_time" => $schedule["end_time"],
                "registration_date" => $registrationDate,
                "complaint" => $complaint,
                "patient_type" => $patientType,
                "bill_number" => $billNumber,
                "consultation_fee" => $consultationFee
            ];

            $success = "Pendaftaran berhasil dibuat.";


            /* =========================
               RESET PARAMETER
            ========================= */

            $selectedDoctor = 0;
            $selectedPolyclinic = 0;
            $selectedSchedule = 0;

        } catch (Throwable $e) {

            $conn->rollback();

            $errors[] =
                "Pendaftaran gagal diproses. Silakan coba kembali.";
        }
    }
}


/* =========================
   DATA DOKTER
========================= */

$doctorList = [];

$resultDoctor = $conn->query("
    SELECT
        d.id,
        d.name,
        s.name AS specialization_name
    FROM doctors d
    LEFT JOIN specializations s
        ON s.id = d.specialization_id
    WHERE d.status = 'active'
    ORDER BY d.name ASC
");

while ($row = $resultDoctor->fetch_assoc()) {
    $doctorList[] = $row;
}


/* =========================
   DATA POLIKLINIK
========================= */

$polyclinicList = [];

$resultPolyclinic = $conn->query("
    SELECT
        id,
        name
    FROM polyclinics
    WHERE status = 'active'
    ORDER BY name ASC
");

while ($row = $resultPolyclinic->fetch_assoc()) {
    $polyclinicList[] = $row;
}


/* =========================
   DATA JADWAL
========================= */

$scheduleList = [];

if ($selectedDoctor > 0 || $selectedPolyclinic > 0) {

    $scheduleSql = "
        SELECT
            ds.id,
            ds.doctor_id,
            ds.polyclinic_id,
            ds.day,
            ds.start_time,
            ds.end_time,
            ds.quota,

            d.name AS doctor_name,
            p.name AS polyclinic_name

        FROM doctor_schedules ds

        INNER JOIN doctors d
            ON d.id = ds.doctor_id

        INNER JOIN polyclinics p
            ON p.id = ds.polyclinic_id

        WHERE ds.status = 'active'
          AND d.status = 'active'
          AND p.status = 'active'
    ";

    $scheduleParams = [];
    $scheduleTypes = "";

    if ($selectedDoctor > 0) {
        $scheduleSql .= " AND ds.doctor_id = ?";
        $scheduleParams[] = $selectedDoctor;
        $scheduleTypes .= "i";
    }

    if ($selectedPolyclinic > 0) {
        $scheduleSql .= " AND ds.polyclinic_id = ?";
        $scheduleParams[] = $selectedPolyclinic;
        $scheduleTypes .= "i";
    }

    $scheduleSql .= "
        ORDER BY
            d.name ASC,
            FIELD(
                ds.day,
                'Senin',
                'Selasa',
                'Rabu',
                'Kamis',
                'Jumat',
                'Sabtu',
                'Minggu'
            ),
            ds.start_time ASC
    ";

    $stmtScheduleList = $conn->prepare($scheduleSql);

    if (!empty($scheduleParams)) {
        $stmtScheduleList->bind_param(
            $scheduleTypes,
            ...$scheduleParams
        );
    }

    $stmtScheduleList->execute();

    $resultSchedule =
        $stmtScheduleList->get_result();

    while ($row = $resultSchedule->fetch_assoc()) {
        $scheduleList[] = $row;
    }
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

    <title>Pendaftaran Pemeriksaan - RS SKM</title>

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

        /* =========================
           CONTENT
        ========================= */

        .main-content {
            margin-left: 242px;
            width: calc(100% - 242px);
            min-height: 100vh;
            padding: 32px;
        }

        .patient-page-content {
            max-width: 1800px;
        }

        .page-header {
            margin-bottom: 25px;
        }

        .page-header h2 {
            color: #173b43;
            font-weight: 800;
            letter-spacing: -0.5px;
            margin-bottom: 5px;
        }

        .page-header p {
            color: #777;
            margin: 0;
        }

        .card-box {
            background: #ffffff;
            border: 1px solid #e8ebef;
            border-radius: 15px;
            padding: 24px;
            margin-bottom: 22px;
            box-shadow: 0 8px 24px rgba(25, 62, 72, 0.04);
        }

        .card-title {
            font-weight: 800;
            margin-bottom: 20px;
        }

        .form-label {
            font-size: 13px;
            font-weight: 700;
        }

        .patient-summary {
            background: #f8fbff;
            border: 1px solid #e3efff;
            border-radius: 12px;
            padding: 18px;
        }

        .patient-summary strong {
            font-size: 14px;
        }

        .schedule-option {
            border: 1px solid #e3e7ec;
            border-radius: 10px;
            padding: 13px;
            margin-bottom: 8px;
            cursor: pointer;
            transition: .2s;
        }

        .schedule-option:hover {
            border-color: #0d6efd;
            background: #f8fbff;
            box-shadow: 0 4px 14px rgba(13, 110, 253, 0.08);
        }

        .schedule-option:has(input:checked) {
            border-color: #0d6efd;
            background: #f0f6ff;
        }

        .form-control,
        .form-select {
            min-height: 44px;
            border-color: #dce4e9;
        }

        .form-control:focus,
        .form-select:focus {
            border-color: #70a8f8;
            box-shadow: 0 0 0 3px rgba(13, 110, 253, 0.10);
        }

        .btn {
            border-radius: 9px;
            font-weight: 600;
            padding: 10px 17px;
        }

        .confirmation {
            border: 2px solid #198754;
            background: #f0fff7;
            border-radius: 16px;
            padding: 25px;
        }

        .queue-number {
            font-size: 55px;
            font-weight: 900;
            color: #0d6efd;
        }

        .success-icon {
            font-size: 50px;
            color: #198754;
        }

        @media (max-width: 991px) {
            .main-content {
                margin-left: 0;
                width: 100%;
                padding: 22px;
            }
        }

        @media (max-width: 575px) {
            .main-content {
                padding: 16px;
            }

            .card-box {
                padding: 17px;
                border-radius: 12px;
            }

            .queue-number {
                font-size: 44px;
            }

            .confirmation {
                padding: 18px;
            }
        }

    </style>

</head>

<body>


<!-- =========================
     SIDEBAR
========================= -->
<?php
$activePage = "registration";
include __DIR__ . "/../includes/patient_sidebar.php";
?>


<!-- =========================
     CONTENT
========================= -->

<main class="main-content patient-page-content">

    <div class="page-header">

        <h2>Pendaftaran Pemeriksaan</h2>

        <p>
            Daftarkan diri Anda untuk melakukan pemeriksaan di RS SKM.
        </p>

    </div>


    <!-- =========================
         ERROR
    ========================= -->

    <?php if (!empty($errors)): ?>

        <div class="alert alert-danger">

            <strong>
                Pendaftaran belum dapat diproses.
            </strong>

            <ul class="mb-0 mt-2">

                <?php foreach ($errors as $error): ?>

                    <li>
                        <?= htmlspecialchars($error) ?>
                    </li>

                <?php endforeach; ?>

            </ul>

        </div>

    <?php endif; ?>


    <!-- =========================
         KONFIRMASI BERHASIL
    ========================= -->

    <?php if ($registrationData): ?>

        <div class="confirmation mb-4">

            <div class="text-center">

                <i class="bi bi-check-circle-fill success-icon"></i>

                <h3 class="fw-bold mt-2">
                    Pendaftaran Berhasil
                </h3>

                <p class="text-muted">
                    Pendaftaran pemeriksaan Anda berhasil dibuat.
                </p>

            </div>


            <div class="row g-3 mt-2">

                <div class="col-md-6">

                    <div class="card border-0">

                        <div class="card-body">

                            <small class="text-muted">
                                Nomor Pendaftaran
                            </small>

                            <h5 class="fw-bold">
                                <?= htmlspecialchars(
                                    $registrationData["registration_number"]
                                ) ?>
                            </h5>

                        </div>

                    </div>

                </div>


                <div class="col-md-6">

                    <div class="card border-0 text-center">

                        <div class="card-body">

                            <small class="text-muted">
                                Nomor Antrean
                            </small>

                            <div class="queue-number">
                                <?= htmlspecialchars(
                                    $registrationData["queue_number"]
                                ) ?>
                            </div>

                        </div>

                    </div>

                </div>


                <div class="col-md-6">

                    <strong>Pasien</strong>

                    <div>
                        <?= htmlspecialchars($patient["name"]) ?>
                    </div>

                </div>


                <div class="col-md-6">

                    <strong>Jenis Pasien</strong>

                    <div>
                        <?= strtoupper(
                            htmlspecialchars(
                                $registrationData["patient_type"]
                            )
                        ) ?>
                    </div>

                </div>


                <div class="col-md-6">

                    <strong>Dokter</strong>

                    <div>
                        <?= htmlspecialchars(
                            $registrationData["doctor_name"]
                        ) ?>
                    </div>

                </div>


                <div class="col-md-6">

                    <strong>Poliklinik</strong>

                    <div>
                        <?= htmlspecialchars(
                            $registrationData["polyclinic_name"]
                        ) ?>
                    </div>

                </div>


                <div class="col-md-6">

                    <strong>Biaya Konsultasi</strong>

                    <div class="fw-bold text-success">
                        Rp <?= number_format((float) $registrationData["consultation_fee"], 0, ",", ".") ?>
                    </div>
                    <small class="text-muted">Nomor tagihan: <?= htmlspecialchars($registrationData["bill_number"]) ?></small>

                </div>

                <div class="col-md-6">

                    <strong>Tanggal</strong>

                    <div>
                        <?= date(
                            "d-m-Y",
                            strtotime(
                                $registrationData["registration_date"]
                            )
                        ) ?>
                    </div>

                </div>


                <div class="col-md-6">

                    <strong>Jam Praktik</strong>

                    <div>

                        <?= date(
                            "H:i",
                            strtotime(
                                $registrationData["start_time"]
                            )
                        ) ?>

                        -

                        <?= date(
                            "H:i",
                            strtotime(
                                $registrationData["end_time"]
                            )
                        ) ?>

                    </div>

                </div>


                <div class="col-12">

                    <strong>Keluhan</strong>

                    <div class="mt-1">

                        <?= nl2br(
                            htmlspecialchars(
                                $registrationData["complaint"]
                            )
                        ) ?>

                    </div>

                </div>

            </div>


            <div class="text-center mt-4">

                <a
                    href="queue.php"
                    class="btn btn-primary"
                >
                    <i class="bi bi-ticket-perforated"></i>
                    Lihat Antrean
                </a>

                <a
                    href="bills.php"
                    class="btn btn-success"
                >
                    <i class="bi bi-receipt"></i>
                    Lihat Tagihan
                </a>

                <a
                    href="dashboard.php"
                    class="btn btn-outline-secondary"
                >
                    Dashboard
                </a>

            </div>

        </div>


    <?php else: ?>


        <!-- =========================
             FORM
        ========================= -->

        <form method="POST">

            <input
                type="hidden"
                name="doctor_id"
                value="<?= $selectedDoctor ?>"
            >

            <input
                type="hidden"
                name="polyclinic_id"
                value="<?= $selectedPolyclinic ?>"
            >

            <input
                type="hidden"
                name="schedule_id"
                value="<?= $selectedSchedule ?>"
            >


            <!-- DATA PASIEN -->

            <div class="card-box">

                <div class="card-title">

                    <i class="bi bi-person-vcard"></i>

                    Data Pasien

                </div>


                <div class="patient-summary">

                    <div class="row g-3">

                        <div class="col-md-6">

                            <small class="text-muted">
                                Nama
                            </small>

                            <div>
                                <strong>
                                    <?= htmlspecialchars(
                                        $patient["name"]
                                    ) ?>
                                </strong>
                            </div>

                        </div>


                        <div class="col-md-3">

                            <small class="text-muted">
                                No. Rekam Medis
                            </small>

                            <div>
                                <strong>
                                    <?= htmlspecialchars(
                                        $patient["medical_record_number"]
                                    ) ?>
                                </strong>
                            </div>

                        </div>


                        <div class="col-md-3">

                            <small class="text-muted">
                                No. BPJS
                            </small>

                            <div>
                                <strong>
                                    <?= htmlspecialchars(
                                        $patient["bpjs_number"] ?: "-"
                                    ) ?>
                                </strong>
                            </div>

                        </div>

                    </div>

                </div>

            </div>


            <!-- PILIH PEMERIKSAAN -->

            <div class="card-box">

                <div class="card-title">

                    <i class="bi bi-hospital"></i>

                    Pilih Pemeriksaan

                </div>


                <div class="row g-3">


                    <!-- DOKTER -->

                    <div class="col-md-6">

                        <label class="form-label">
                            Dokter
                        </label>

                        <select
                            name="doctor_select"
                            id="doctor_select"
                            class="form-select"
                            required
                        >

                            <option value="">
                                -- Pilih Dokter --
                            </option>

                            <?php foreach ($doctorList as $doctor): ?>

                                <option
                                    value="<?= $doctor["id"] ?>"
                                    <?= $selectedDoctor == $doctor["id"]
                                        ? "selected"
                                        : "" ?>
                                >

                                    <?= htmlspecialchars(
                                        $doctor["name"]
                                    ) ?>

                                    -

                                    <?= htmlspecialchars(
                                        $doctor["specialization_name"]
                                        ?: "Dokter Umum"
                                    ) ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>


                    <!-- POLIKLINIK -->

                    <div class="col-md-6">

                        <label class="form-label">
                            Poliklinik
                        </label>

                        <select
                            name="polyclinic_select"
                            id="polyclinic_select"
                            class="form-select"
                            required
                        >

                            <option value="">
                                -- Pilih Poliklinik --
                            </option>

                            <?php foreach ($polyclinicList as $polyclinic): ?>

                                <option
                                    value="<?= $polyclinic["id"] ?>"
                                    <?= $selectedPolyclinic == $polyclinic["id"]
                                        ? "selected"
                                        : "" ?>
                                >

                                    <?= htmlspecialchars(
                                        $polyclinic["name"]
                                    ) ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>


                    <!-- JADWAL -->

                    <div class="col-12">

                        <label class="form-label">
                            Jadwal Dokter
                        </label>

                        <?php if (empty($scheduleList)): ?>

                            <div class="alert alert-info">

                                <i class="bi bi-info-circle"></i>

                                Pilih dokter dan poliklinik untuk melihat
                                jadwal yang tersedia.

                            </div>

                        <?php else: ?>

                            <div class="row">

                                <?php foreach ($scheduleList as $schedule): ?>

                                    <div class="col-md-6 col-xl-4">

                                        <label
                                            class="schedule-option d-block"
                                        >

                                            <input
                                                type="radio"
                                                name="schedule_radio"
                                                value="<?= $schedule["id"] ?>"
                                                class="form-check-input me-2"
                                                <?= $selectedSchedule == $schedule["id"]
                                                    ? "checked"
                                                    : "" ?>
                                                required
                                            >

                                            <strong>
                                                <?= htmlspecialchars(
                                                    $schedule["doctor_name"]
                                                ) ?>
                                            </strong>

                                            <br>

                                            <small>

                                                <?= htmlspecialchars(
                                                    $schedule["polyclinic_name"]
                                                ) ?>

                                                <br>

                                                <?= htmlspecialchars(
                                                    $schedule["day"]
                                                ) ?>

                                                ·

                                                <?= date(
                                                    "H:i",
                                                    strtotime(
                                                        $schedule["start_time"]
                                                    )
                                                ) ?>

                                                -

                                                <?= date(
                                                    "H:i",
                                                    strtotime(
                                                        $schedule["end_time"]
                                                    )
                                                ) ?>

                                            </small>

                                        </label>

                                    </div>

                                <?php endforeach; ?>

                            </div>

                        <?php endif; ?>

                    </div>


                    <!-- TANGGAL -->

                    <div class="col-md-6">

                        <label class="form-label">
                            Tanggal Pemeriksaan
                        </label>

                        <input
                            type="date"
                            name="registration_date"
                            id="registration_date"
                            class="form-control"
                            min="<?= date("Y-m-d") ?>"
                            required
                        >

                    </div>


                    <!-- JENIS PASIEN -->

                    <div class="col-md-6">

                        <label class="form-label">
                            Jenis Pasien
                        </label>

                        <select
                            name="patient_type"
                            class="form-select"
                            required
                        >

                            <option value="">
                                -- Pilih Jenis Pasien --
                            </option>

                            <option value="umum">
                                Umum
                            </option>

                            <?php if (
                                !empty($patient["bpjs_number"]) &&
                                $patient["bpjs_number"] !== "-"
                            ): ?>

                                <option value="bpjs">
                                    BPJS
                                </option>

                            <?php endif; ?>

                        </select>

                    </div>


                    <!-- KELUHAN -->

                    <div class="col-12">

                        <label class="form-label">
                            Keluhan
                        </label>

                        <textarea
                            name="complaint"
                            class="form-control"
                            rows="4"
                            placeholder="Tuliskan keluhan atau alasan pemeriksaan..."
                            required
                        ></textarea>

                    </div>

                </div>

            </div>


            <!-- BUTTON -->

            <div class="text-end">

                <a
                    href="doctors.php"
                    class="btn btn-outline-secondary"
                >
                    Batal
                </a>

                <button
                    type="submit"
                    class="btn btn-primary"
                >

                    <i class="bi bi-check-circle"></i>

                    Konfirmasi Pendaftaran

                </button>

            </div>

        </form>

    <?php endif; ?>

</main>


<script>

    /*
     * Ketika dokter/poliklinik berubah,
     * halaman akan memuat ulang untuk mengambil
     * jadwal yang sesuai.
     */

    const doctorSelect =
        document.getElementById("doctor_select");

    const polyclinicSelect =
        document.getElementById("polyclinic_select");

    const registrationForm = document.querySelector('form[method="POST"]');
    const doctorIdInput = registrationForm?.querySelector('input[name="doctor_id"]');
    const polyclinicIdInput = registrationForm?.querySelector('input[name="polyclinic_id"]');
    const scheduleIdInput = registrationForm?.querySelector('input[name="schedule_id"]');


    function reloadSchedule() {

        const doctorId =
            doctorSelect.value;

        const polyclinicId =
            polyclinicSelect.value;

        let url =
            "registration.php?";

        const params = [];

        if (doctorId) {
            params.push(
                "doctor_id=" + encodeURIComponent(doctorId)
            );
        }

        if (polyclinicId) {
            params.push(
                "polyclinic_id=" + encodeURIComponent(polyclinicId)
            );
        }

        window.location.href =
            url + params.join("&");
    }


    if (doctorSelect) {

        doctorSelect.addEventListener(
            "change",
            reloadSchedule
        );

    }


    if (polyclinicSelect) {

        polyclinicSelect.addEventListener(
            "change",
            reloadSchedule
        );

    }

    /*
     * Sinkronkan pilihan form ke input tersembunyi sebelum dikirim.
     * Ini memastikan jadwal radio yang dipilih benar-benar diterima PHP.
     */
    if (registrationForm) {
        registrationForm.addEventListener("submit", function () {
            if (doctorIdInput && doctorSelect) {
                doctorIdInput.value = doctorSelect.value;
            }

            if (polyclinicIdInput && polyclinicSelect) {
                polyclinicIdInput.value = polyclinicSelect.value;
            }

            const selectedScheduleRadio =
                registrationForm.querySelector('input[name="schedule_radio"]:checked');

            if (scheduleIdInput && selectedScheduleRadio) {
                scheduleIdInput.value = selectedScheduleRadio.value;
            }
        });
    }

</script>


<script
    src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"
></script>

</body>
</html>