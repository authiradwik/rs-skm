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
   FILTER
========================= */
$search = trim($_GET["search"] ?? "");
$specializationFilter = (int) ($_GET["specialization"] ?? 0);
$polyclinicFilter = (int) ($_GET["polyclinic"] ?? 0);
$dayFilter = trim($_GET["day"] ?? "");

/* =========================
   DATA SPESIALISASI
========================= */
$specializations = [];

$resultSpecialization = $conn->query("
    SELECT id, name
    FROM specializations
    ORDER BY name ASC
");

while ($row = $resultSpecialization->fetch_assoc()) {
    $specializations[] = $row;
}

/* =========================
   DATA POLIKLINIK
========================= */
$polyclinics = [];

$resultPolyclinic = $conn->query("
    SELECT id, name
    FROM polyclinics
    ORDER BY name ASC
");

while ($row = $resultPolyclinic->fetch_assoc()) {
    $polyclinics[] = $row;
}

/* =========================
   DATA DOKTER + JADWAL
========================= */
$sql = "
    SELECT
        d.id AS doctor_id,
        d.name AS doctor_name,
        d.photo,
        d.experience,
        d.description,
        d.phone,
        d.sip_number,

        s.name AS specialization_name,

        ds.id AS schedule_id,
        ds.day,
        ds.start_time,
        ds.end_time,
        ds.quota,
        ds.status AS schedule_status,

        p.id AS polyclinic_id,
        p.name AS polyclinic_name

    FROM doctors d

    LEFT JOIN specializations s
        ON s.id = d.specialization_id

    LEFT JOIN doctor_schedules ds
        ON ds.doctor_id = d.id

    LEFT JOIN polyclinics p
        ON p.id = ds.polyclinic_id

    WHERE d.status = 'active'
";

$params = [];
$types = "";

/* SEARCH */
if ($search !== "") {
    $sql .= "
        AND (
            d.name LIKE ?
            OR s.name LIKE ?
            OR d.description LIKE ?
        )
    ";

    $searchValue = "%" . $search . "%";

    $params[] = $searchValue;
    $params[] = $searchValue;
    $params[] = $searchValue;

    $types .= "sss";
}

/* FILTER SPESIALISASI */
if ($specializationFilter > 0) {
    $sql .= " AND d.specialization_id = ?";
    $params[] = $specializationFilter;
    $types .= "i";
}

/* FILTER POLIKLINIK */
if ($polyclinicFilter > 0) {
    $sql .= " AND ds.polyclinic_id = ?";
    $params[] = $polyclinicFilter;
    $types .= "i";
}

/* FILTER HARI */
if ($dayFilter !== "") {
    $sql .= " AND ds.day = ?";
    $params[] = $dayFilter;
    $types .= "s";
}

$sql .= "
    ORDER BY d.name ASC, ds.day ASC, ds.start_time ASC
";

$stmt = $conn->prepare($sql);

if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}

$stmt->execute();

$result = $stmt->get_result();

/* =========================
   KELOMPOKKAN DATA DOKTER
========================= */
$doctors = [];

while ($row = $result->fetch_assoc()) {

    $doctorId = $row["doctor_id"];

    if (!isset($doctors[$doctorId])) {
        $doctors[$doctorId] = [
            "doctor_id" => $row["doctor_id"],
            "doctor_name" => $row["doctor_name"],
            "photo" => $row["photo"],
            "experience" => $row["experience"],
            "description" => $row["description"],
            "phone" => $row["phone"],
            "sip_number" => $row["sip_number"],
            "specialization_name" => $row["specialization_name"],
            "schedules" => []
        ];
    }

    if (!empty($row["schedule_id"])) {
        $doctors[$doctorId]["schedules"][] = [
            "schedule_id" => $row["schedule_id"],
            "day" => $row["day"],
            "start_time" => $row["start_time"],
            "end_time" => $row["end_time"],
            "quota" => $row["quota"],
            "status" => $row["schedule_status"],
            "polyclinic_id" => $row["polyclinic_id"],
            "polyclinic_name" => $row["polyclinic_name"]
        ];
    }
}
?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Dokter & Jadwal - RS SKM</title>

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
            margin-bottom: 26px;
        }

        .page-header h2 {
            color: #173b43;
            font-weight: 800;
            letter-spacing: -0.5px;
            margin-bottom: 5px;
        }

        .page-header p {
            margin: 0;
            color: #777;
        }

        /* =========================
           FILTER
        ========================= */

        .filter-card {
            background: #ffffff;
            border-radius: 14px;
            padding: 20px;
            border: 1px solid #e6edf0;
            box-shadow: 0 8px 24px rgba(25, 62, 72, 0.04);
            margin-bottom: 25px;
        }

        .form-label {
            font-size: 13px;
            font-weight: 700;
        }

        /* =========================
           DOCTOR CARD
        ========================= */

        .doctor-card {
            background: #ffffff;
            border: 1px solid #e5ecef;
            border-radius: 16px;
            overflow: hidden;
            height: 100%;
            transition: 0.2s;
        }

        .doctor-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 12px 28px rgba(24, 65, 76, 0.10);
        }

        .doctor-photo {
            width: 100%;
            height: 240px;
            object-fit: cover;
            background: #eef2f7;
        }

        .doctor-content {
            padding: 20px;
        }

        .doctor-name {
            font-size: 20px;
            font-weight: 800;
            margin-bottom: 5px;
        }

        .doctor-specialization {
            color: #0d6efd;
            font-weight: 600;
            font-size: 14px;
            margin-bottom: 12px;
        }

        .doctor-description {
            color: #666;
            font-size: 13px;
            line-height: 1.6;
            min-height: 62px;
        }

        .schedule-title {
            font-size: 14px;
            font-weight: 800;
            margin-top: 18px;
            margin-bottom: 10px;
        }

        .schedule-item {
            background: #f8fafc;
            border: 1px solid #edf0f3;
            border-radius: 10px;
            padding: 10px 12px;
            margin-bottom: 8px;
        }

        .schedule-day {
            font-weight: 700;
            font-size: 13px;
        }

        .schedule-time {
            font-size: 12px;
            color: #666;
        }

        .schedule-poly {
            font-size: 12px;
            color: #0d6efd;
        }

        .empty-box {
            background: #ffffff;
            border-radius: 14px;
            padding: 60px 20px;
            text-align: center;
            border: 1px solid #e9ecef;
        }

        /* =========================
           MOBILE
        ========================= */

        @media (max-width: 991px) {
            .main-content {
                width: 100%;
                margin-left: 0;
                padding: 22px;
            }

            .doctor-photo {
                height: 230px;
            }
        }

        @media (max-width: 575px) {
            .main-content {
                padding: 16px;
            }

            .filter-card {
                padding: 16px;
            }

            .doctor-photo {
                height: 210px;
            }

            .doctor-content {
                padding: 17px;
            }
        }

    </style>
</head>

<body>

<?php $activePage = "doctors"; include __DIR__ . "/../includes/patient_sidebar.php"; ?>

<!-- =========================
     SIDEBAR PATIENT
========================= -->




<!-- =========================
     MAIN CONTENT
========================= -->

<main class="main-content patient-page-content">

    <div class="page-header">

        <h2>Dokter & Jadwal</h2>

        <p>
            Temukan dokter dan jadwal pemeriksaan yang sesuai dengan kebutuhan Anda.
        </p>

    </div>


    <!-- =========================
         FILTER
    ========================= -->

    <div class="filter-card">

        <form method="GET">

            <div class="row g-3 align-items-end">

                <div class="col-lg-4">

                    <label class="form-label">
                        Cari Dokter
                    </label>

                    <input
                        type="text"
                        name="search"
                        class="form-control"
                        placeholder="Nama dokter atau spesialisasi..."
                        value="<?= htmlspecialchars($search) ?>"
                    >

                </div>

                <div class="col-lg-2">

                    <label class="form-label">
                        Spesialisasi
                    </label>

                    <select
                        name="specialization"
                        class="form-select"
                    >

                        <option value="">
                            Semua
                        </option>

                        <?php foreach ($specializations as $specialization): ?>

                            <option
                                value="<?= $specialization["id"] ?>"
                                <?= $specializationFilter == $specialization["id"] ? "selected" : "" ?>
                            >
                                <?= htmlspecialchars($specialization["name"]) ?>
                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>

                <div class="col-lg-3">

                    <label class="form-label">
                        Poliklinik
                    </label>

                    <select
                        name="polyclinic"
                        class="form-select"
                    >

                        <option value="">
                            Semua
                        </option>

                        <?php foreach ($polyclinics as $polyclinic): ?>

                            <option
                                value="<?= $polyclinic["id"] ?>"
                                <?= $polyclinicFilter == $polyclinic["id"] ? "selected" : "" ?>
                            >
                                <?= htmlspecialchars($polyclinic["name"]) ?>
                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>

                <div class="col-lg-2">

                    <label class="form-label">
                        Hari
                    </label>

                    <select
                        name="day"
                        class="form-select"
                    >

                        <option value="">
                            Semua
                        </option>

                        <?php
                        $days = [
                            "Senin",
                            "Selasa",
                            "Rabu",
                            "Kamis",
                            "Jumat",
                            "Sabtu",
                            "Minggu"
                        ];
                        ?>

                        <?php foreach ($days as $day): ?>

                            <option
                                value="<?= $day ?>"
                                <?= $dayFilter === $day ? "selected" : "" ?>
                            >
                                <?= $day ?>
                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>

                <div class="col-lg-1">

                    <button
                        type="submit"
                        class="btn btn-primary w-100"
                    >
                        <i class="bi bi-search"></i>
                    </button>

                </div>

            </div>

        </form>

    </div>


    <!-- =========================
         DOCTOR LIST
    ========================= -->

    <div class="row g-4">

        <?php if (empty($doctors)): ?>

            <div class="col-12">

                <div class="empty-box">

                    <i
                        class="bi bi-person-x"
                        style="font-size: 45px; color:#999;"
                    ></i>

                    <h5 class="mt-3">
                        Dokter tidak ditemukan
                    </h5>

                    <p class="text-muted mb-0">
                        Coba ubah kata pencarian atau filter dokter.
                    </p>

                </div>

            </div>

        <?php else: ?>

            <?php foreach ($doctors as $doctor): ?>

                <div class="col-xl-4 col-lg-6">

                    <div class="doctor-card">

                        <?php
                        $doctorPhoto = !empty($doctor["photo"])
                            ? "../assets/images/doctors/" . $doctor["photo"]
                            : "../assets/images/doctors/default.jpg";
                        ?>

                        <img
                            src="<?= htmlspecialchars($doctorPhoto) ?>"
                            class="doctor-photo"
                            onerror="this.onerror=null; this.src='../assets/images/doctors/default.jpg';"
                            alt="<?= htmlspecialchars($doctor["doctor_name"]) ?>"
                        >

                        <div class="doctor-content">

                            <div class="doctor-name">
                                <?= htmlspecialchars($doctor["doctor_name"]) ?>
                            </div>

                            <div class="doctor-specialization">

                                <i class="bi bi-award"></i>

                                <?= htmlspecialchars(
                                    $doctor["specialization_name"] ?: "Dokter Umum"
                                ) ?>

                            </div>

                            <?php if (!empty($doctor["experience"])): ?>

                                <span class="badge text-bg-light mb-2">

                                    <i class="bi bi-briefcase"></i>

                                    <?= htmlspecialchars($doctor["experience"]) ?>

                                </span>

                            <?php endif; ?>


                            <div class="doctor-description">

                                <?= !empty($doctor["description"])
                                    ? htmlspecialchars($doctor["description"])
                                    : "Dokter RS SKM siap memberikan pelayanan kesehatan terbaik kepada pasien."
                                ?>

                            </div>


                            <!-- JADWAL -->

                            <div class="schedule-title">

                                <i class="bi bi-calendar-week"></i>

                                Jadwal Praktik

                            </div>


                            <?php if (empty($doctor["schedules"])): ?>

                                <div class="alert alert-light small">
                                    Jadwal belum tersedia.
                                </div>

                            <?php else: ?>

                                <?php foreach ($doctor["schedules"] as $schedule): ?>

                                    <div class="schedule-item">

                                        <div class="d-flex justify-content-between">

                                            <div class="schedule-day">

                                                <?= htmlspecialchars($schedule["day"]) ?>

                                            </div>

                                            <?php if ($schedule["status"] === "active"): ?>

                                                <span class="badge bg-success-subtle text-success">
                                                    Aktif
                                                </span>

                                            <?php else: ?>

                                                <span class="badge bg-secondary-subtle text-secondary">
                                                    Tidak Aktif
                                                </span>

                                            <?php endif; ?>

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


                                        <div class="schedule-poly">

                                            <i class="bi bi-hospital"></i>

                                            <?= htmlspecialchars(
                                                $schedule["polyclinic_name"] ?? "-"
                                            ) ?>

                                        </div>


                                        <?php if ($schedule["quota"] !== null): ?>

                                            <small class="text-muted">

                                                Kuota:
                                                <?= htmlspecialchars($schedule["quota"]) ?>
                                                pasien

                                            </small>

                                        <?php endif; ?>


                                        <?php if ($schedule["status"] === "active"): ?>

                                            <div class="mt-2">

                                                <a
                                                    href="registration.php?doctor_id=<?= $doctor["doctor_id"] ?>&polyclinic_id=<?= $schedule["polyclinic_id"] ?>&schedule_id=<?= $schedule["schedule_id"] ?>"
                                                    class="btn btn-primary btn-sm w-100"
                                                >

                                                    <i class="bi bi-calendar-plus"></i>

                                                    Daftar Pemeriksaan

                                                </a>

                                            </div>

                                        <?php endif; ?>

                                    </div>

                                <?php endforeach; ?>

                            <?php endif; ?>

                        </div>

                    </div>

                </div>

            <?php endforeach; ?>

        <?php endif; ?>

    </div>

</main>


<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

</body>
</html>