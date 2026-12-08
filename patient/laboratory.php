<?php
session_name('RSKM_PATIENT_SESSION');
session_start();

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

requireLogin();
requireRole('patient');

$patient_id = $_SESSION['patient_id'] ?? 0;

if (!$patient_id) {
    die("Data pasien tidak ditemukan.");
}


/* =========================
   DATA LABORATORIUM
========================= */

$stmt = $conn->prepare("
    SELECT
        lr.id,
        lr.result,
        lr.notes,
        lr.test_date,

        lt.name AS test_name,
        lt.description AS test_description,
        lt.normal_range,

        d.name AS doctor_name,

        p.name AS polyclinic_name,

        r.registration_number

    FROM laboratory_results lr

    INNER JOIN laboratory_tests lt
        ON lt.id = lr.test_id

    LEFT JOIN medical_records mr
        ON mr.id = lr.medical_record_id

    LEFT JOIN registrations r
        ON r.id = mr.registration_id

    LEFT JOIN doctors d
        ON d.id = mr.doctor_id

    LEFT JOIN polyclinics p
        ON p.id = r.polyclinic_id

    WHERE lr.patient_id = ?

    ORDER BY lr.test_date DESC, lr.id DESC
");

$stmt->bind_param("i", $patient_id);
$stmt->execute();

$lab_result = $stmt->get_result();

$laboratories = [];

while ($row = $lab_result->fetch_assoc()) {
    $laboratories[] = $row;
}

$stmt->close();


/* =========================
   HELPER
========================= */

function formatLabDate($date)
{
    if (!$date) {
        return '-';
    }

    return date('d/m/Y', strtotime($date));
}

?>

<!DOCTYPE html>
<html lang="id">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Laboratorium - Medicare Hospital</title>

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
        rel="stylesheet"
    >

    <!-- Bootstrap Icons untuk ikon menu sidebar pasien -->
    <link
        rel="stylesheet"
        href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css"
    >

    <style>

        body {
            background: #f5f8fa;
            font-family: Arial, sans-serif;
        }

        .main-content {
            margin-left: 242px;
            padding: 30px;
        }

        .page-title {
            font-weight: bold;
            color: #134e4a;
        }

        .card {
            border: none;
            border-radius: 15px;
            box-shadow: 0 3px 15px rgba(0,0,0,.06);
        }

        .lab-card {
            transition: .2s;
        }

        .lab-card:hover {
            transform: translateY(-2px);
        }

        .lab-icon {
            width: 55px;
            height: 55px;
            border-radius: 12px;
            background: #ccfbf1;
            color: #0f766e;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 25px;
            font-weight: bold;
        }

        .label {
            font-size: 13px;
            color: #6b7280;
        }

        .value {
            font-weight: 600;
            color: #1f2937;
        }

        .result-box {
            background: #f0fdfa;
            border-left: 4px solid #0f766e;
            padding: 15px;
            border-radius: 8px;
        }

        .normal-range {
            background: #f8fafc;
            border-radius: 8px;
            padding: 10px 12px;
            font-size: 14px;
        }

        .empty-state {
            padding: 60px 20px;
            text-align: center;
        }

        @media (max-width: 768px) {

            .main-content {
                margin-left: 242px;
                padding: 20px;
            }

        }

    </style>

</head>

<body>


<!-- SIDEBAR PASIEN: menggunakan sidebar bersama seperti dashboard -->
<?php
$activePage = "laboratory";
include __DIR__ . "/../includes/patient_sidebar.php";
?>


<!-- CONTENT -->

<div class="main-content">

    <div class="mb-4">

        <h2 class="page-title mb-1">
            Laboratorium
        </h2>

        <p class="text-muted mb-0">
            Permintaan pemeriksaan dan hasil laboratorium Anda
        </p>

    </div>


    <!-- INFORMASI -->

    <div class="card mb-4">

        <div class="card-body p-4">

            <div class="d-flex align-items-center">

                <div class="lab-icon me-3">
                    LAB
                </div>

                <div>

                    <h5 class="fw-bold mb-1">
                        Pemeriksaan Laboratorium
                    </h5>

                    <p class="text-muted mb-0">
                        Hasil pemeriksaan laboratorium akan muncul
                        setelah pemeriksaan diproses oleh rumah sakit.
                    </p>

                </div>

            </div>

        </div>

    </div>


    <!-- HASIL LAB -->

    <div class="card">

        <div class="card-body p-4">

            <h5 class="fw-bold mb-4">
                Hasil Pemeriksaan
            </h5>


            <?php if (empty($laboratories)): ?>

                <div class="empty-state">

                    <div class="lab-icon mx-auto mb-3">
                        LAB
                    </div>

                    <h5>
                        Belum Ada Hasil Laboratorium
                    </h5>

                    <p class="text-muted mb-0">
                        Hasil pemeriksaan laboratorium Anda
                        akan ditampilkan di halaman ini.
                    </p>

                </div>

            <?php else: ?>


                <?php foreach ($laboratories as $lab): ?>

                    <div class="card lab-card border mb-3">

                        <div class="card-body p-4">

                            <div class="row">

                                <!-- INFORMASI TES -->

                                <div class="col-md-7">

                                    <div class="d-flex">

                                        <div class="lab-icon me-3">
                                            LAB
                                        </div>

                                        <div>

                                            <h5 class="fw-bold mb-1">

                                                <?= htmlspecialchars(
                                                    $lab['test_name']
                                                ) ?>

                                            </h5>

                                            <div class="text-muted small">

                                                <?= htmlspecialchars(
                                                    $lab['test_description']
                                                    ?? 'Pemeriksaan laboratorium'
                                                ) ?>

                                            </div>

                                        </div>

                                    </div>


                                    <hr>


                                    <div class="row g-3">

                                        <div class="col-md-6">

                                            <div class="label">
                                                Tanggal Pemeriksaan
                                            </div>

                                            <div class="value">

                                                <?= formatLabDate(
                                                    $lab['test_date']
                                                ) ?>

                                            </div>

                                        </div>


                                        <div class="col-md-6">

                                            <div class="label">
                                                Dokter
                                            </div>

                                            <div class="value">

                                                <?= htmlspecialchars(
                                                    $lab['doctor_name']
                                                    ?? '-'
                                                ) ?>

                                            </div>

                                        </div>


                                        <div class="col-md-6">

                                            <div class="label">
                                                Poliklinik
                                            </div>

                                            <div class="value">

                                                <?= htmlspecialchars(
                                                    $lab['polyclinic_name']
                                                    ?? '-'
                                                ) ?>

                                            </div>

                                        </div>


                                        <div class="col-md-6">

                                            <div class="label">
                                                No. Pendaftaran
                                            </div>

                                            <div class="value">

                                                <?= htmlspecialchars(
                                                    $lab['registration_number']
                                                    ?? '-'
                                                ) ?>

                                            </div>

                                        </div>

                                    </div>

                                </div>


                                <!-- HASIL -->

                                <div class="col-md-5 mt-4 mt-md-0">

                                    <div class="result-box">

                                        <div class="label mb-1">
                                            Hasil Pemeriksaan
                                        </div>

                                        <div class="value mb-3">

                                            <?= nl2br(
                                                htmlspecialchars(
                                                    $lab['result']
                                                    ?? '-'
                                                )
                                            ) ?>

                                        </div>


                                        <div class="normal-range">

                                            <div class="label">
                                                Nilai Normal
                                            </div>

                                            <div>

                                                <?= nl2br(
                                                    htmlspecialchars(
                                                        $lab['normal_range']
                                                        ?? '-'
                                                    )
                                                ) ?>

                                            </div>

                                        </div>

                                    </div>


                                    <?php if (!empty($lab['notes'])): ?>

                                        <div class="mt-3">

                                            <div class="label">
                                                Catatan Laboratorium
                                            </div>

                                            <div class="small">

                                                <?= nl2br(
                                                    htmlspecialchars(
                                                        $lab['notes']
                                                    )
                                                ) ?>

                                            </div>

                                        </div>

                                    <?php endif; ?>

                                </div>

                            </div>

                        </div>

                    </div>

                <?php endforeach; ?>


            <?php endif; ?>

        </div>

    </div>

</div>


<script
    src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js">
</script>

</body>

</html>