<?php
session_name('RSKM_PATIENT_SESSION');
session_start();

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

requireLogin();
requireRole('patient');

/* =========================
   DATA KAMAR
========================= */

$stmt = $conn->prepare("
    SELECT
        id,
        room_number,
        class,
        floor,
        price_per_day,
        status
    FROM rooms
    WHERE status IN ('available', 'occupied', 'maintenance')
    ORDER BY
        FIELD(class, 'VIP', 'Kelas 1', 'Kelas 2', 'Kelas 3'),
        room_number ASC
");

$stmt->execute();

$result = $stmt->get_result();

$rooms = [];

while ($row = $result->fetch_assoc()) {
    $rooms[] = $row;
}

$stmt->close();


/* =========================
   HELPER
========================= */

function rupiah($number)
{
    return 'Rp ' . number_format(
        (float) $number,
        0,
        ',',
        '.'
    );
}


function roomStatus($status)
{
    switch ($status) {

        case 'available':
            return [
                'Tersedia',
                'success'
            ];

        case 'occupied':
            return [
                'Terisi',
                'danger'
            ];

        case 'maintenance':
            return [
                'Pemeliharaan',
                'warning'
            ];

        default:
            return [
                ucfirst($status),
                'secondary'
            ];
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

    <title>
        Informasi Kamar - Medicare Hospital
    </title>

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
        rel="stylesheet"
    >

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css"
        rel="stylesheet"
    >

    <style>

        body {
            background: #f5f8fa;
            font-family: Arial, sans-serif;
        }

        .content {
            margin-left: 242px;
            padding: 30px;
        }

        .page-title {
            color: #134e4a;
            font-weight: bold;
        }

        .card {
            border: none;
            border-radius: 15px;
            box-shadow: 0 3px 15px rgba(0,0,0,.06);
        }

        .room-card {
            transition: .2s;
            height: 100%;
        }

        .room-card:hover {
            transform: translateY(-3px);
        }

        .room-icon {
            width: 60px;
            height: 60px;
            background: #ccfbf1;
            color: #0f766e;
            border-radius: 14px;

            display: flex;
            align-items: center;
            justify-content: center;

            font-weight: bold;
            font-size: 17px;
        }

        .room-number {
            font-size: 20px;
            font-weight: bold;
            color: #134e4a;
        }

        .room-class {
            color: #6b7280;
        }

        .price {
            color: #0f766e;
            font-size: 18px;
            font-weight: bold;
        }

        .label {
            color: #6b7280;
            font-size: 13px;
        }

        .value {
            font-weight: 600;
        }

        .empty-state {
            padding: 60px 20px;
            text-align: center;
        }

        @media (max-width: 768px) {

            .content {
                margin-left: 0;
                padding: 20px;
            }

        }

    </style>

</head>

<body>


<!-- SIDEBAR PATIENT -->
<?php
$activePage = "rooms";
include __DIR__ . "/../includes/patient_sidebar.php";
?>

<!-- CONTENT -->

<div class="content">

    <div class="mb-4">

        <h2 class="page-title mb-1">
            Informasi Kamar
        </h2>

        <p class="text-muted mb-0">
            Informasi kamar dan harga perawatan rumah sakit
        </p>

    </div>


    <!-- INFORMASI -->

    <div class="card mb-4">

        <div class="card-body p-4">

            <div class="row align-items-center">

                <div class="col-md-8">

                    <h5 class="fw-bold">
                        Informasi Rawat Inap
                    </h5>

                    <p class="text-muted mb-0">
                        Silakan lihat ketersediaan kamar,
                        kelas kamar, lantai, dan tarif per hari.
                    </p>

                </div>

                <div class="col-md-4 text-md-end mt-3 mt-md-0">

                    <span class="badge bg-success">
                        Data Real-Time Sistem
                    </span>

                </div>

            </div>

        </div>

    </div>


    <!-- DAFTAR KAMAR -->

    <div class="card">

        <div class="card-body p-4">

            <div class="d-flex
                        justify-content-between
                        align-items-center
                        mb-4">

                <h5 class="fw-bold mb-0">
                    Daftar Kamar
                </h5>

                <span class="text-muted small">

                    <?= count($rooms) ?> kamar

                </span>

            </div>


            <?php if (empty($rooms)): ?>

                <div class="empty-state">

                    <div class="room-icon mx-auto mb-3">
                        KAMAR
                    </div>

                    <h5>
                        Data Kamar Belum Tersedia
                    </h5>

                    <p class="text-muted mb-0">
                        Informasi kamar akan muncul setelah
                        data dimasukkan oleh admin.
                    </p>

                </div>

            <?php else: ?>

                <div class="row g-4">

                    <?php foreach ($rooms as $room): ?>

                        <?php
                        [
                            $statusText,
                            $statusColor
                        ] = roomStatus(
                            $room['status']
                        );
                        ?>

                        <div class="col-md-6 col-lg-4">

                            <div class="card room-card border">

                                <div class="card-body p-4">

                                    <!-- HEADER -->

                                    <div class="d-flex
                                                justify-content-between
                                                align-items-start">

                                        <div class="d-flex
                                                    align-items-center">

                                            <div class="room-icon me-3">
                                                K
                                            </div>

                                            <div>

                                                <div class="label">
                                                    Nomor Kamar
                                                </div>

                                                <div class="room-number">

                                                    <?= htmlspecialchars(
                                                        $room['room_number']
                                                    ) ?>

                                                </div>

                                            </div>

                                        </div>


                                        <span
                                            class="badge bg-<?= $statusColor ?>"
                                        >

                                            <?= $statusText ?>

                                        </span>

                                    </div>


                                    <hr>


                                    <!-- DETAIL -->

                                    <div class="row g-3">

                                        <div class="col-6">

                                            <div class="label">
                                                Kelas
                                            </div>

                                            <div class="value">

                                                <?= htmlspecialchars(
                                                    $room['class']
                                                ) ?>

                                            </div>

                                        </div>


                                        <div class="col-6">

                                            <div class="label">
                                                Lantai
                                            </div>

                                            <div class="value">

                                                <?= htmlspecialchars(
                                                    $room['floor']
                                                ) ?>

                                            </div>

                                        </div>

                                    </div>


                                    <div class="mt-4">

                                        <div class="label">
                                            Tarif Per Hari
                                        </div>

                                        <div class="price">

                                            <?= rupiah(
                                                $room['price_per_day']
                                            ) ?>

                                        </div>

                                    </div>


                                    <?php if (
                                        $room['status'] === 'available'
                                    ): ?>

                                        <div class="alert alert-success
                                                    mt-3 mb-0 py-2">

                                            <small>
                                                Kamar tersedia.
                                            </small>

                                        </div>

                                    <?php elseif (
                                        $room['status'] === 'occupied'
                                    ): ?>

                                        <div class="alert alert-danger
                                                    mt-3 mb-0 py-2">

                                            <small>
                                                Kamar sedang terisi.
                                            </small>

                                        </div>

                                    <?php elseif (
                                        $room['status'] === 'maintenance'
                                    ): ?>

                                        <div class="alert alert-warning
                                                    mt-3 mb-0 py-2">

                                            <small>
                                                Kamar sedang dalam
                                                pemeliharaan.
                                            </small>

                                        </div>

                                    <?php endif; ?>

                                </div>

                            </div>

                        </div>

                    <?php endforeach; ?>

                </div>

            <?php endif; ?>

        </div>

    </div>

</div>


<script
    src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js">
</script>

</body>

</html>