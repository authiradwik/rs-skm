<?php
session_name('RSKM_PATIENT_SESSION');
session_start();

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

requireLogin();
requireRole('patient');

/* =========================
   CEK LOGIN
========================= */
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'patient') {
    header("Location: ../auth/login.php");
    exit;
}

$patient_id = $_SESSION['patient_id'] ?? 0;

if (!$patient_id) {
    die("Data pasien tidak ditemukan.");
}


/* =========================
   FUNGSI STATUS RESEP
========================= */
function prescriptionStatus($status)
{
    switch ($status) {

        case 'pending':
            return [
                'text' => 'Menunggu Diproses',
                'class' => 'bg-warning text-dark',
                'icon' => 'bi-hourglass-split'
            ];

        case 'processing':
            return [
                'text' => 'Sedang Diproses Apotek',
                'class' => 'bg-info text-dark',
                'icon' => 'bi-capsule'
            ];

        case 'completed':
            return [
                'text' => 'Selesai',
                'class' => 'bg-success',
                'icon' => 'bi-check-circle'
            ];

        case 'cancelled':
            return [
                'text' => 'Dibatalkan',
                'class' => 'bg-danger',
                'icon' => 'bi-x-circle'
            ];

        default:
            return [
                'text' => 'Menunggu',
                'class' => 'bg-warning text-dark',
                'icon' => 'bi-hourglass-split'
            ];
    }
}


/* =========================
   FUNGSI TANGGAL
========================= */
function tanggalIndonesia($date)
{
    if (!$date) {
        return '-';
    }

    $bulan = [
        1 => 'Januari',
        2 => 'Februari',
        3 => 'Maret',
        4 => 'April',
        5 => 'Mei',
        6 => 'Juni',
        7 => 'Juli',
        8 => 'Agustus',
        9 => 'September',
        10 => 'Oktober',
        11 => 'November',
        12 => 'Desember'
    ];

    $timestamp = strtotime($date);

    return date('d', $timestamp) .
        ' ' .
        $bulan[(int) date('m', $timestamp)] .
        ' ' .
        date('Y', $timestamp);
}


/* =====================================================
   AMBIL DATA RESEP
===================================================== */

$prescriptions = [];

$sql = "
    SELECT
        pr.id AS prescription_id,
        pr.medical_record_id,
        pr.doctor_id,
        pr.patient_id,
        pr.notes,
        pr.created_at,
        pr.status,

        d.name AS doctor_name,
        d.photo AS doctor_photo,

        s.name AS specialization_name,

        mr.diagnosis,
        mr.registration_id,

        r.registration_number,
        r.registration_date,

        p.name AS polyclinic_name

    FROM prescriptions pr

    INNER JOIN doctors d
        ON d.id = pr.doctor_id

    LEFT JOIN specializations s
        ON s.id = d.specialization_id

    LEFT JOIN medical_records mr
        ON mr.id = pr.medical_record_id

    LEFT JOIN registrations r
        ON r.id = mr.registration_id

    LEFT JOIN polyclinics p
        ON p.id = r.polyclinic_id

    WHERE pr.patient_id = ?

    ORDER BY pr.created_at DESC
";

$stmt = $conn->prepare($sql);

$stmt->bind_param(
    "i",
    $patient_id
);

$stmt->execute();

$result = $stmt->get_result();

while ($row = $result->fetch_assoc()) {
    $prescriptions[] = $row;
}

$stmt->close();


/* =====================================================
   AMBIL DETAIL OBAT UNTUK SEMUA RESEP
===================================================== */

$prescriptionDetails = [];

if (count($prescriptions) > 0) {

    $sqlDetails = "
        SELECT
            pd.id,
            pd.prescription_id,
            pd.medicine_id,
            pd.quantity,
            pd.dosage,
            pd.instruction,

            m.name AS medicine_name,
            m.category,
            m.unit,
            m.description

        FROM prescription_details pd

        INNER JOIN medicines m
            ON m.id = pd.medicine_id

        INNER JOIN prescriptions pr
            ON pr.id = pd.prescription_id

        WHERE pr.patient_id = ?

        ORDER BY pd.id ASC
    ";

    $stmtDetails =
        $conn->prepare($sqlDetails);

    $stmtDetails->bind_param(
        "i",
        $patient_id
    );

    $stmtDetails->execute();

    $resultDetails =
        $stmtDetails->get_result();

    while ($row = $resultDetails->fetch_assoc()) {

        $prescriptionDetails[
            $row['prescription_id']
        ][] = $row;
    }

    $stmtDetails->close();
}

?>

<!DOCTYPE html>
<html lang="id">

<head>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0">

    <title>
        Resep Obat - Medicare Hospital
    </title>

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
        rel="stylesheet">

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css"
        rel="stylesheet">


    <style>

        body {
            background: #f4f8f9;
            font-family: Arial, sans-serif;
        }

        /* MAIN */

        .main-content {
            margin-left: 242px;
            min-height: 100vh;
            padding: 0 28px 30px;
        }

        .topbar {
            min-height: 82px;
            display: flex;
            flex-direction: column;
            justify-content: center;
            background: #fff;
            margin: 0 -28px 26px;
            padding: 16px 28px;
            border-bottom: 1px solid #e6edf1;
        }

        .page-title {
            color: #164e63;
            font-weight: bold;
            margin-bottom: 5px;
        }

        /* RESEP */

        .prescription-card {
            background: white;
            border-radius: 20px;
            padding: 28px;
            margin-bottom: 25px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.06);
        }

        .doctor-box {
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .doctor-photo {
            width: 65px;
            height: 65px;
            object-fit: cover;
            border-radius: 50%;
            background: #e2e8f0;
        }

        .doctor-name {
            color: #164e63;
            font-size: 19px;
            font-weight: bold;
        }

        .medicine-card {
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            padding: 18px;
            margin-bottom: 12px;
            background: #fafafa;
        }

        .medicine-card:last-child {
            margin-bottom: 0;
        }

        .medicine-name {
            color: #0f766e;
            font-size: 17px;
            font-weight: bold;
        }

        .medicine-icon {
            width: 45px;
            height: 45px;
            background: #ccfbf1;
            color: #0f766e;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 22px;
        }

        .medicine-info {
            font-size: 13px;
            color: #64748b;
        }

        .medicine-value {
            font-weight: 600;
            color: #334155;
        }

        .notes-box {
            background: #f0fdfa;
            border: 1px solid #ccfbf1;
            border-radius: 12px;
            padding: 15px;
        }

        .diagnosis-box {
            background: #f8fafc;
            border-radius: 12px;
            padding: 15px;
        }

        .empty-box {
            background: white;
            border-radius: 18px;
            padding: 60px 20px;
            text-align: center;
            box-shadow: 0 4px 18px rgba(0,0,0,0.05);
        }

        .empty-box i {
            font-size: 60px;
            color: #94a3b8;
        }

        .section-title {
            color: #0f766e;
            font-weight: bold;
        }

        @media (max-width: 768px) {

            .main-content {
                margin-left: 0;
                padding: 0 14px 22px;
            }
            .topbar {
                margin: 0 -14px 18px;
                padding: 15px 14px;
            }

        }

    </style>

</head>


<body>


<!-- SIDEBAR PATIENT -->
<?php
$activePage = "prescriptions";
include __DIR__ . "/../includes/patient_sidebar.php";
?>


<!-- =========================
     MAIN
========================= -->

<main class="main-content">


    <div class="topbar">

        <h4 class="page-title">

            <i class="bi bi-capsule me-2"></i>

            Resep Obat

        </h4>

        <div class="text-muted">

            Lihat resep obat yang diberikan oleh dokter.

        </div>

    </div>


    <!-- =================================================
         DAFTAR RESEP
    ================================================== -->

    <?php if (count($prescriptions) > 0): ?>


        <?php foreach ($prescriptions as $prescription): ?>

            <?php

            $status =
                prescriptionStatus(
                    $prescription['status'] ?? 'pending'
                );

            $details =
                $prescriptionDetails[
                    $prescription['prescription_id']
                ] ?? [];

            ?>


            <div class="prescription-card">


                <!-- HEADER -->

                <div class="row align-items-center mb-4">


                    <div class="col-lg-8">

                        <div class="doctor-box">


                            <?php

                            $doctorPhoto =
                                "../assets/images/doctors/default.jpg";

                            if (!empty(
                                $prescription['doctor_photo']
                            )) {

                                $doctorPhoto =
                                    "../assets/images/doctors/" .
                                    $prescription['doctor_photo'];
                            }

                            ?>


                            <img
                                src="<?= htmlspecialchars(
                                    $doctorPhoto
                                ) ?>"
                                class="doctor-photo"
                                alt="Foto Dokter"
                                onerror="this.onerror=null; this.src='../assets/images/doctors/default.jpg';">


                            <div>

                                <div class="doctor-name">

                                    <?= htmlspecialchars(
                                        $prescription['doctor_name']
                                    ) ?>

                                </div>


                                <div class="text-muted">

                                    <?= htmlspecialchars(
                                        $prescription[
                                            'specialization_name'
                                        ] ?? 'Dokter'
                                    ) ?>

                                </div>

                            </div>


                        </div>

                    </div>


                    <div class="col-lg-4 text-lg-end mt-3 mt-lg-0">

                        <span
                            class="badge <?= $status['class'] ?> px-3 py-2">

                            <i
                                class="bi <?= $status['icon'] ?> me-1">
                            </i>

                            <?= htmlspecialchars(
                                $status['text']
                            ) ?>

                        </span>

                    </div>


                </div>


                <!-- INFORMASI RESEP -->

                <div class="row g-3 mb-4">


                    <div class="col-md-4">

                        <div class="diagnosis-box">

                            <div class="text-muted small">

                                Tanggal Resep

                            </div>

                            <div class="fw-bold">

                                <?= tanggalIndonesia(
                                    $prescription['created_at']
                                ) ?>

                            </div>

                        </div>

                    </div>


                    <div class="col-md-4">

                        <div class="diagnosis-box">

                            <div class="text-muted small">

                                Nomor Pendaftaran

                            </div>

                            <div class="fw-bold">

                                <?= htmlspecialchars(
                                    $prescription[
                                        'registration_number'
                                    ] ?? '-'
                                ) ?>

                            </div>

                        </div>

                    </div>


                    <div class="col-md-4">

                        <div class="diagnosis-box">

                            <div class="text-muted small">

                                Poliklinik

                            </div>

                            <div class="fw-bold">

                                <?= htmlspecialchars(
                                    $prescription[
                                        'polyclinic_name'
                                    ] ?? '-'
                                ) ?>

                            </div>

                        </div>

                    </div>


                </div>


                <!-- DIAGNOSIS -->

                <?php if (!empty(
                    $prescription['diagnosis']
                )): ?>

                    <div class="mb-4">

                        <h6 class="section-title">

                            <i class="bi bi-clipboard2-pulse me-2"></i>

                            Diagnosis

                        </h6>


                        <div class="diagnosis-box">

                            <?= nl2br(
                                htmlspecialchars(
                                    $prescription['diagnosis']
                                )
                            ) ?>

                        </div>

                    </div>

                <?php endif; ?>


                <!-- DAFTAR OBAT -->

                <div>

                    <h6 class="section-title mb-3">

                        <i class="bi bi-capsule-pill me-2"></i>

                        Obat yang Diresepkan

                    </h6>


                    <?php if (count($details) > 0): ?>


                        <?php foreach ($details as $medicine): ?>

                            <div class="medicine-card">


                                <div class="row align-items-center g-3">


                                    <div class="col-lg-5">

                                        <div class="d-flex align-items-center gap-3">

                                            <div class="medicine-icon">

                                                <i class="bi bi-capsule"></i>

                                            </div>


                                            <div>

                                                <div class="medicine-name">

                                                    <?= htmlspecialchars(
                                                        $medicine[
                                                            'medicine_name'
                                                        ]
                                                    ) ?>

                                                </div>


                                                <?php if (!empty(
                                                    $medicine['category']
                                                )): ?>

                                                    <div class="medicine-info">

                                                        <?= htmlspecialchars(
                                                            $medicine[
                                                                'category'
                                                            ]
                                                        ) ?>

                                                    </div>

                                                <?php endif; ?>

                                            </div>

                                        </div>

                                    </div>


                                    <div class="col-md-4 col-lg-3">

                                        <div class="medicine-info">

                                            Jumlah

                                        </div>

                                        <div class="medicine-value">

                                            <?= htmlspecialchars(
                                                $medicine[
                                                    'quantity'
                                                ]
                                            ) ?>

                                            <?= htmlspecialchars(
                                                $medicine[
                                                    'unit'
                                                ] ?? ''
                                            ) ?>

                                        </div>

                                    </div>


                                    <div class="col-md-4 col-lg-2">

                                        <div class="medicine-info">

                                            Dosis

                                        </div>

                                        <div class="medicine-value">

                                            <?= !empty(
                                                $medicine['dosage']
                                            )
                                                ? htmlspecialchars(
                                                    $medicine['dosage']
                                                )
                                                : '-'
                                            ?>

                                        </div>

                                    </div>


                                    <div class="col-md-4 col-lg-2">

                                        <div class="medicine-info">

                                            Aturan Pakai

                                        </div>

                                        <div class="medicine-value">

                                            <?= !empty(
                                                $medicine['instruction']
                                            )
                                                ? htmlspecialchars(
                                                    $medicine[
                                                        'instruction'
                                                    ]
                                                )
                                                : '-'
                                            ?>

                                        </div>

                                    </div>


                                </div>

                            </div>

                        <?php endforeach; ?>


                    <?php else: ?>


                        <div class="alert alert-light border">

                            <i class="bi bi-info-circle me-2"></i>

                            Detail obat belum tersedia.

                        </div>

                    <?php endif; ?>


                </div>


                <!-- CATATAN DOKTER -->

                <?php if (!empty(
                    $prescription['notes']
                )): ?>


                    <div class="mt-4">

                        <h6 class="section-title">

                            <i class="bi bi-journal-text me-2"></i>

                            Catatan Dokter

                        </h6>


                        <div class="notes-box">

                            <?= nl2br(
                                htmlspecialchars(
                                    $prescription['notes']
                                )
                            ) ?>

                        </div>

                    </div>


                <?php endif; ?>


                <!-- STATUS -->

                <div class="mt-4 pt-3 border-top">

                    <?php if (
                        ($prescription['status'] ?? 'pending')
                        === 'pending'
                    ): ?>

                        <div class="alert alert-warning mb-0">

                            <i
                                class="bi bi-hourglass-split me-2">
                            </i>

                            Resep telah dibuat oleh dokter dan
                            sedang menunggu diproses oleh apotek.

                        </div>


                    <?php elseif (
                        $prescription['status']
                        === 'processing'
                    ): ?>

                        <div class="alert alert-info mb-0">

                            <i
                                class="bi bi-capsule me-2">
                            </i>

                            Resep sedang diproses oleh apotek.

                        </div>


                    <?php elseif (
                        $prescription['status']
                        === 'completed'
                    ): ?>

                        <div class="alert alert-success mb-0">

                            <i
                                class="bi bi-check-circle me-2">
                            </i>

                            Resep sudah selesai diproses oleh apotek. Biaya obat telah dimasukkan ke tagihan kunjungan.
                            <div class="mt-3">
                                <a href="bills.php" class="btn btn-success btn-sm">
                                    <i class="bi bi-receipt me-1"></i> Lihat Tagihan &amp; Pembayaran
                                </a>
                            </div>

                        </div>


                    <?php elseif (
                        $prescription['status']
                        === 'cancelled'
                    ): ?>

                        <div class="alert alert-danger mb-0">

                            <i
                                class="bi bi-x-circle me-2">
                            </i>

                            Resep ini telah dibatalkan.

                        </div>

                    <?php endif; ?>

                </div>


            </div>


        <?php endforeach; ?>


    <?php else: ?>


        <!-- TIDAK ADA RESEP -->

        <div class="empty-box">

            <i class="bi bi-capsule"></i>

            <h4 class="mt-3">

                Belum Ada Resep Obat

            </h4>

            <p class="text-muted">

                Resep obat dari dokter akan muncul di halaman ini
                setelah dokter membuat resep.

            </p>


            <a
                href="history.php"
                class="btn btn-outline-success">

                <i class="bi bi-clock-history me-2"></i>

                Lihat Riwayat Kunjungan

            </a>

        </div>

    <?php endif; ?>


</main>


<script
    src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js">
</script>


</body>

</html>