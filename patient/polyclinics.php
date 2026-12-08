<?php
session_name('RSKM_PATIENT_SESSION');
session_start();

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

requireLogin();
requireRole('patient');

/* =========================
   DATA PASIEN
========================= */
$userId = $_SESSION["user_id"];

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

/* =========================
   FILTER POLIKLINIK
========================= */
$search = trim($_GET["search"] ?? "");

/* =========================
   DATA POLIKLINIK
========================= */
$sql = "
    SELECT
        p.id AS polyclinic_id,
        p.name AS polyclinic_name,
        p.description AS polyclinic_description,
        p.location,
        p.image,

        d.id AS doctor_id,
        d.name AS doctor_name,
        d.photo AS doctor_photo,
        d.experience,
        d.description AS doctor_description,

        s.name AS specialization_name,

        ds.id AS schedule_id,
        ds.day,
        ds.start_time,
        ds.end_time,
        ds.quota,
        ds.status AS schedule_status

    FROM polyclinics p

    LEFT JOIN doctor_schedules ds
        ON ds.polyclinic_id = p.id

    LEFT JOIN doctors d
        ON d.id = ds.doctor_id
        AND d.status = 'active'

    LEFT JOIN specializations s
        ON s.id = d.specialization_id

    WHERE p.status = 'active'
";

$params = [];
$types = "";

if ($search !== "") {

    $sql .= "
        AND (
            p.name LIKE ?
            OR p.description LIKE ?
            OR p.location LIKE ?
            OR d.name LIKE ?
            OR s.name LIKE ?
        )
    ";

    $searchValue = "%" . $search . "%";

    $params[] = $searchValue;
    $params[] = $searchValue;
    $params[] = $searchValue;
    $params[] = $searchValue;
    $params[] = $searchValue;

    $types .= "sssss";
}

$sql .= "
    ORDER BY p.name ASC, d.name ASC, ds.day ASC, ds.start_time ASC
";

$stmt = $conn->prepare($sql);

if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}

$stmt->execute();

$result = $stmt->get_result();

/* =========================
   KELOMPOKKAN POLIKLINIK
========================= */
$polyclinics = [];

while ($row = $result->fetch_assoc()) {

    $polyclinicId = $row["polyclinic_id"];

    if (!isset($polyclinics[$polyclinicId])) {

        $polyclinics[$polyclinicId] = [
            "id" => $row["polyclinic_id"],
            "name" => $row["polyclinic_name"],
            "description" => $row["polyclinic_description"],
            "location" => $row["location"],
            "image" => $row["image"],
            "doctors" => []
        ];
    }

    if (!empty($row["doctor_id"])) {

        $doctorId = $row["doctor_id"];

        if (!isset($polyclinics[$polyclinicId]["doctors"][$doctorId])) {

            $polyclinics[$polyclinicId]["doctors"][$doctorId] = [
                "id" => $row["doctor_id"],
                "name" => $row["doctor_name"],
                "photo" => $row["doctor_photo"],
                "experience" => $row["experience"],
                "description" => $row["doctor_description"],
                "specialization" => $row["specialization_name"],
                "schedules" => []
            ];
        }

        if (!empty($row["schedule_id"])) {

            $polyclinics[$polyclinicId]["doctors"][$doctorId]["schedules"][] = [
                "id" => $row["schedule_id"],
                "day" => $row["day"],
                "start_time" => $row["start_time"],
                "end_time" => $row["end_time"],
                "quota" => $row["quota"],
                "status" => $row["schedule_status"]
            ];
        }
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

    <title>Poliklinik - RS SKM</title>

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
            font-weight: 800;
            margin-bottom: 5px;
        }

        .page-header p {
            margin: 0;
            color: #777;
        }

        /* =========================
           SEARCH
        ========================= */

        .search-card {
            background: #ffffff;
            border: 1px solid #e8ebef;
            border-radius: 14px;
            padding: 20px;
            margin-bottom: 25px;
            box-shadow: 0 8px 24px rgba(25, 62, 72, 0.04);
        }

        .form-label {
            font-size: 13px;
            font-weight: 700;
        }

        /* =========================
           POLYCLINIC
        ========================= */

        .polyclinic-card {
            background: #ffffff;
            border: 1px solid #e8ebef;
            border-radius: 16px;
            overflow: hidden;
            margin-bottom: 25px;
            box-shadow: 0 6px 20px rgba(25, 62, 72, 0.04);
        }

        .polyclinic-image {
            width: 100%;
            height: 220px;
            object-fit: cover;
            background: #edf2f7;
        }

        .polyclinic-content {
            padding: 24px;
        }

        .polyclinic-name {
            font-size: 23px;
            font-weight: 800;
            margin-bottom: 8px;
        }

        .polyclinic-description {
            color: #666;
            line-height: 1.6;
            font-size: 14px;
        }

        .location {
            color: #0d6efd;
            font-size: 13px;
            font-weight: 600;
        }

        /* =========================
           DOCTOR
        ========================= */

        .doctor-box {
            border: 1px solid #edf0f3;
            border-radius: 12px;
            padding: 15px;
            margin-top: 15px;
            background: #fafbfc;
            overflow-wrap: anywhere;
        }

        .doctor-photo {
            width: 65px;
            height: 65px;
            object-fit: cover;
            border-radius: 12px;
            background: #e9ecef;
        }

        .doctor-name {
            font-weight: 800;
            font-size: 16px;
        }

        .doctor-specialization {
            color: #0d6efd;
            font-size: 13px;
            font-weight: 600;
        }

        .schedule-box {
            background: #ffffff;
            border: 1px solid #e8ebef;
            border-radius: 9px;
            padding: 9px 11px;
            margin-top: 8px;
        }

        .schedule-day {
            font-size: 12px;
            font-weight: 700;
        }

        .schedule-time {
            font-size: 12px;
            color: #666;
        }

        .empty-box {
            background: #ffffff;
            border-radius: 14px;
            padding: 60px 20px;
            text-align: center;
            border: 1px solid #e9ecef;
        }

        @media (max-width: 991px) {
            .main-content {
                width: 100%;
                margin-left: 0;
                padding: 22px;
            }

            .polyclinic-image {
                height: 220px;
            }
        }

        @media (max-width: 575px) {
            .main-content {
                padding: 16px;
            }

            .search-card,
            .polyclinic-content {
                padding: 16px;
            }

            .polyclinic-name {
                font-size: 20px;
            }

            .doctor-box {
                padding: 12px;
            }
        }

    </style>

</head>

<body>

<?php
$activePage = "polyclinics";
include __DIR__ . "/../includes/patient_sidebar.php";
?>

<!-- =========================
     MAIN CONTENT
========================= -->

<main class="main-content patient-page-content">

    <div class="page-header">

        <h2>Poliklinik</h2>

        <p>
            Lihat layanan poliklinik, dokter, dan jadwal pemeriksaan RS SKM.
        </p>

    </div>


    <!-- =========================
         SEARCH
    ========================= -->

    <div class="search-card">

        <form method="GET">

            <div class="row g-3 align-items-end">

                <div class="col-md-10">

                    <label class="form-label">
                        Cari Poliklinik
                    </label>

                    <input
                        type="text"
                        name="search"
                        class="form-control"
                        value="<?= htmlspecialchars($search) ?>"
                        placeholder="Cari poliklinik, lokasi, dokter, atau spesialisasi..."
                    >

                </div>


                <div class="col-md-2">

                    <button
                        type="submit"
                        class="btn btn-primary w-100"
                    >

                        <i class="bi bi-search"></i>

                        Cari

                    </button>

                </div>

            </div>

        </form>

    </div>


    <!-- =========================
         DATA POLIKLINIK
    ========================= -->

    <?php if (empty($polyclinics)): ?>

        <div class="empty-box">

            <i
                class="bi bi-hospital"
                style="font-size:50px;color:#999;"
            ></i>

            <h5 class="mt-3">
                Poliklinik tidak ditemukan
            </h5>

            <p class="text-muted mb-0">
                Belum ada poliklinik yang sesuai dengan pencarian.
            </p>

        </div>

    <?php else: ?>


        <?php foreach ($polyclinics as $polyclinic): ?>

            <div class="polyclinic-card">

                <?php

                $polyclinicImage = !empty($polyclinic["image"])
                    ? "../assets/images/polyclinics/" . $polyclinic["image"]
                    : "../assets/images/polyclinics/default.jpg";

                ?>

                <img
                    src="<?= htmlspecialchars($polyclinicImage) ?>"
                    class="polyclinic-image"
                    onerror="this.onerror=null; this.src='../assets/images/polyclinics/default.jpg';"
                    alt="<?= htmlspecialchars($polyclinic["name"]) ?>"
                >


                <div class="polyclinic-content">

                    <div class="polyclinic-name">

                        <?= htmlspecialchars($polyclinic["name"]) ?>

                    </div>


                    <?php if (!empty($polyclinic["location"])): ?>

                        <div class="location mb-3">

                            <i class="bi bi-geo-alt"></i>

                            <?= htmlspecialchars($polyclinic["location"]) ?>

                        </div>

                    <?php endif; ?>


                    <div class="polyclinic-description">

                        <?= !empty($polyclinic["description"])
                            ? htmlspecialchars($polyclinic["description"])
                            : "Poliklinik RS SKM menyediakan pelayanan kesehatan sesuai kebutuhan masyarakat."
                        ?>

                    </div>


                    <hr>


                    <h6 class="fw-bold mb-3">

                        <i class="bi bi-person-badge"></i>

                        Dokter yang Tersedia

                    </h6>


                    <?php if (empty($polyclinic["doctors"])): ?>

                        <div class="alert alert-light">

                            <i class="bi bi-info-circle"></i>

                            Jadwal dokter untuk poliklinik ini belum tersedia.

                        </div>

                    <?php else: ?>


                        <?php foreach ($polyclinic["doctors"] as $doctor): ?>

                            <div class="doctor-box">

                                <div class="d-flex gap-3">

                                    <?php

                                    $doctorPhoto = !empty($doctor["photo"])
                                        ? "../assets/images/doctors/" . $doctor["photo"]
                                        : "../assets/images/doctors/default.jpg";

                                    ?>

                                    <img
                                        src="<?= htmlspecialchars($doctorPhoto) ?>"
                                        class="doctor-photo"
                                        onerror="this.onerror=null; this.src='../assets/images/doctors/default.jpg';"
                                        alt="<?= htmlspecialchars($doctor["name"]) ?>"
                                    >


                                    <div class="flex-grow-1">

                                        <div class="doctor-name">

                                            <?= htmlspecialchars($doctor["name"]) ?>

                                        </div>


                                        <div class="doctor-specialization">

                                            <?= htmlspecialchars(
                                                $doctor["specialization"]
                                                ?: "Dokter Umum"
                                            ) ?>

                                        </div>


                                        <?php if (!empty($doctor["experience"])): ?>

                                            <small class="text-muted">

                                                <i class="bi bi-briefcase"></i>

                                                <?= htmlspecialchars($doctor["experience"]) ?>

                                            </small>

                                        <?php endif; ?>

                                    </div>

                                </div>


                                <!-- JADWAL DOKTER -->

                                <?php if (!empty($doctor["schedules"])): ?>

                                    <div class="mt-3">

                                        <small class="fw-bold">
                                            Jadwal Praktik
                                        </small>


                                        <?php foreach ($doctor["schedules"] as $schedule): ?>

                                            <div class="schedule-box">

                                                <div class="d-flex justify-content-between align-items-center">

                                                    <div>

                                                        <div class="schedule-day">

                                                            <i class="bi bi-calendar3"></i>

                                                            <?= htmlspecialchars($schedule["day"]) ?>

                                                        </div>


                                                        <div class="schedule-time">

                                                            <i class="bi bi-clock"></i>

                                                            <?= date(
                                                                "H:i",
                                                                strtotime($schedule["start_time"])
                                                            ) ?>

                                                            -
                                                            <?= date(
                                                                "H:i",
                                                                strtotime($schedule["end_time"])
                                                            ) ?>

                                                        </div>

                                                    </div>


                                                    <?php if ($schedule["status"] === "active"): ?>

                                                        <span class="badge bg-success">
                                                            Aktif
                                                        </span>

                                                    <?php else: ?>

                                                        <span class="badge bg-secondary">
                                                            Tidak Aktif
                                                        </span>

                                                    <?php endif; ?>

                                                </div>


                                                <?php if ($schedule["quota"] !== null): ?>

                                                    <div class="mt-1">

                                                        <small class="text-muted">

                                                            Kuota:
                                                            <?= htmlspecialchars($schedule["quota"]) ?>
                                                            pasien

                                                        </small>

                                                    </div>

                                                <?php endif; ?>


                                                <?php if ($schedule["status"] === "active"): ?>

                                                    <div class="mt-2">

                                                        <a
                                                            href="registration.php?doctor_id=<?= $doctor["id"] ?>&polyclinic_id=<?= $polyclinic["id"] ?>&schedule_id=<?= $schedule["id"] ?>"
                                                            class="btn btn-primary btn-sm"
                                                        >

                                                            <i class="bi bi-calendar-plus"></i>

                                                            Daftar Pemeriksaan

                                                        </a>

                                                    </div>

                                                <?php endif; ?>

                                            </div>

                                        <?php endforeach; ?>

                                    </div>

                                <?php else: ?>

                                    <div class="alert alert-light mt-3 mb-0 small">

                                        Jadwal dokter belum tersedia.

                                    </div>

                                <?php endif; ?>

                            </div>

                        <?php endforeach; ?>

                    <?php endif; ?>

                </div>

            </div>

        <?php endforeach; ?>

    <?php endif; ?>

</main>


<script
    src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"
></script>

</body>
</html>