<?php
session_start();

require_once __DIR__ . "/../config/database.php";

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'doctor') {
    header("Location: ../auth/staff_login.php");
    exit;
}

$doctor_id = 0;
$doctor_name = "Dokter";

/*
|--------------------------------------------------------------------------
| Ambil data dokter berdasarkan akun yang sedang login
|--------------------------------------------------------------------------
*/
$stmt = $conn->prepare("
    SELECT 
        d.id,
        d.name,
        d.photo,
        s.name AS specialization
    FROM doctors d
    LEFT JOIN specializations s ON s.id = d.specialization_id
    WHERE d.user_id = ?
    LIMIT 1
");

$stmt->bind_param("i", $_SESSION['user_id']);
$stmt->execute();

$doctor = $stmt->get_result()->fetch_assoc();

if ($doctor) {
    $doctor_id = $doctor['id'];
    $doctor_name = $doctor['name'];
}

/*
|--------------------------------------------------------------------------
| Statistik
|--------------------------------------------------------------------------
*/

$total_today = 0;
$total_waiting = 0;
$total_completed = 0;
$total_records = 0;

if ($doctor_id > 0) {

    // Pendaftaran hari ini
    $stmt = $conn->prepare("
        SELECT COUNT(*) AS total
        FROM registrations
        WHERE doctor_id = ?
        AND registration_date = CURDATE()
    ");

    $stmt->bind_param("i", $doctor_id);
    $stmt->execute();

    $result = $stmt->get_result()->fetch_assoc();
    $total_today = $result['total'] ?? 0;


    // Pasien menunggu
    $stmt = $conn->prepare("
        SELECT COUNT(*) AS total
        FROM registrations
        WHERE doctor_id = ?
        AND registration_date = CURDATE()
        AND status IN ('waiting', 'called', 'examining')
    ");

    $stmt->bind_param("i", $doctor_id);
    $stmt->execute();

    $result = $stmt->get_result()->fetch_assoc();
    $total_waiting = $result['total'] ?? 0;


    // Pemeriksaan selesai
    $stmt = $conn->prepare("
        SELECT COUNT(*) AS total
        FROM registrations
        WHERE doctor_id = ?
        AND status = 'completed'
        AND registration_date = CURDATE()
    ");

    $stmt->bind_param("i", $doctor_id);
    $stmt->execute();

    $result = $stmt->get_result()->fetch_assoc();
    $total_completed = $result['total'] ?? 0;


    // Rekam medis
    $stmt = $conn->prepare("
        SELECT COUNT(*) AS total
        FROM medical_records
        WHERE doctor_id = ?
    ");

    $stmt->bind_param("i", $doctor_id);
    $stmt->execute();

    $result = $stmt->get_result()->fetch_assoc();
    $total_records = $result['total'] ?? 0;
}


/*
|--------------------------------------------------------------------------
| Pendaftaran hari ini
|--------------------------------------------------------------------------
*/

$registrations = [];

if ($doctor_id > 0) {

    $stmt = $conn->prepare("
        SELECT
            r.id,
            r.registration_number,
            r.registration_date,
            r.complaint,
            r.status,
            p.name AS patient_name,
            p.medical_record_number,
            q.queue_number,
            q.status AS queue_status,
            pc.name AS polyclinic_name
        FROM registrations r

        INNER JOIN patients p
            ON p.id = r.patient_id

        LEFT JOIN queues q
            ON q.registration_id = r.id

        LEFT JOIN polyclinics pc
            ON pc.id = r.polyclinic_id

        WHERE r.doctor_id = ?

        ORDER BY
            r.registration_date DESC,
            CASE
                WHEN r.status = 'examining' THEN 1
                WHEN r.status = 'called' THEN 2
                WHEN r.status = 'waiting' THEN 3
                WHEN r.status = 'completed' THEN 4
                ELSE 5
            END,
            q.queue_number ASC
    ");

    $stmt->bind_param("i", $doctor_id);
    $stmt->execute();

    $result = $stmt->get_result();

    while ($row = $result->fetch_assoc()) {
        $registrations[] = $row;
    }
}

function statusLabel($status)
{
    $labels = [
        'waiting'   => 'Menunggu',
        'called'    => 'Dipanggil',
        'examining' => 'Sedang Diperiksa',
        'completed' => 'Selesai',
        'cancelled' => 'Dibatalkan'
    ];

    return $labels[$status] ?? ucfirst($status);
}

function statusClass($status)
{
    $classes = [
        'waiting'   => 'warning',
        'called'    => 'info',
        'examining' => 'primary',
        'completed' => 'success',
        'cancelled' => 'danger'
    ];

    return $classes[$status] ?? 'secondary';
}
?>

<!DOCTYPE html>
<html lang="id">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Dashboard Dokter - RS SKM Hospital</title>

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
        rel="stylesheet">

    <style>
        :root {
            --primary: #087f8c;
            --primary-dark: #05616b;
            --primary-soft: #e8f8f9;
            --green: #20a67a;
            --dark: #173b43;
            --text: #667d83;
            --page: #f4f8fa;
            --border: #e7eef1;
            --white: #ffffff;
            --shadow: 0 10px 30px rgba(20, 65, 75, .06);
        }

        * { box-sizing: border-box; }

        body {
            margin: 0;
            background: var(--page);
            color: var(--dark);
            font-family: Inter, "Segoe UI", Arial, sans-serif;
            font-size: 14px;
        }

        .sidebar {
            width: 258px;
            min-height: 100vh;
            position: fixed;
            inset: 0 auto 0 0;
            z-index: 1000;
            background: linear-gradient(165deg, #087f8c 0%, #05616b 100%);
            color: var(--white);
            padding: 28px 18px;
            box-shadow: 8px 0 28px rgba(5, 97, 107, .08);
        }

        .brand {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 4px 8px 28px;
            margin-bottom: 22px;
            border-bottom: 1px solid rgba(255,255,255,.17);
        }

        .brand-mark {
            width: 46px;
            height: 46px;
            display: grid;
            place-items: center;
            flex: 0 0 46px;
            background: rgba(255,255,255,.16);
            border: 1px solid rgba(255,255,255,.2);
            border-radius: 15px;
            font-size: 25px;
            font-weight: 800;
        }

        .brand-name { font-size: 19px; font-weight: 800; letter-spacing: .5px; line-height: 1.2; }
        .brand-subtitle { display: block; margin-top: 5px; color: rgba(255,255,255,.72); font-size: 10px; letter-spacing: 1.5px; }

        .menu-label {
            margin: 20px 12px 10px;
            color: rgba(255,255,255,.57);
            font-size: 10px;
            font-weight: 700;
            letter-spacing: 1.5px;
            text-transform: uppercase;
        }

        .sidebar a {
            display: flex;
            align-items: center;
            gap: 12px;
            color: rgba(255,255,255,.86);
            text-decoration: none;
            padding: 13px 14px;
            margin: 5px 0;
            border-radius: 12px;
            font-weight: 600;
            transition: background .2s ease, transform .2s ease;
        }

        .sidebar a:hover { color: #fff; background: rgba(255,255,255,.12); transform: translateX(2px); }
        .sidebar a.active { color: var(--primary-dark); background: #fff; box-shadow: 0 7px 18px rgba(0,0,0,.08); }
        .menu-icon { width: 22px; text-align: center; font-size: 17px; }

        .sidebar-footer {
            position: absolute;
            left: 18px;
            right: 18px;
            bottom: 22px;
            padding: 14px;
            border: 1px solid rgba(255,255,255,.15);
            border-radius: 14px;
            color: rgba(255,255,255,.75);
            font-size: 11px;
            line-height: 1.6;
        }

        .content { margin-left: 258px; padding: 32px; max-width: 1800px; }

        .topbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 18px;
            background: var(--white);
            padding: 23px 26px;
            border: 1px solid var(--border);
            border-radius: 20px;
            margin-bottom: 26px;
            box-shadow: var(--shadow);
        }

        .eyebrow { color: var(--primary); font-size: 11px; font-weight: 800; letter-spacing: 1.4px; text-transform: uppercase; }
        .page-title { margin: 5px 0 5px; color: var(--dark); font-size: clamp(21px, 2.2vw, 28px); font-weight: 800; letter-spacing: -.6px; }
        .subheading { color: var(--text); font-size: 13px; }
        .doctor-chip { display: flex; align-items: center; gap: 10px; padding: 9px 13px; border-radius: 14px; background: var(--primary-soft); }
        .doctor-chip-icon { width: 38px; height: 38px; display: grid; place-items: center; border-radius: 12px; color: var(--primary); background: #fff; font-size: 19px; }
        .doctor-chip strong { display: block; font-size: 12px; }
        .doctor-chip small { color: var(--text); font-size: 11px; }

        .stat-card {
            position: relative;
            overflow: hidden;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            min-height: 135px;
            background: var(--white);
            border: 1px solid var(--border);
            border-radius: 18px;
            padding: 22px;
            box-shadow: var(--shadow);
            height: 100%;
            transition: transform .2s ease, box-shadow .2s ease;
        }

        .stat-card:hover { transform: translateY(-3px); box-shadow: 0 14px 32px rgba(20,65,75,.1); }
        .stat-label { color: var(--text); font-size: 12px; font-weight: 600; }
        .stat-number { margin-top: 10px; font-size: 32px; line-height: 1; font-weight: 800; letter-spacing: -1px; }
        .stat-icon { display: grid; place-items: center; width: 50px; height: 50px; flex: 0 0 50px; border-radius: 16px; font-size: 22px; }
        .icon-blue { background: #e9f2ff; }
        .icon-yellow { background: #fff5dc; }
        .icon-green { background: #e2f8ef; }
        .icon-cyan { background: #e1f8fb; }

        .table-card {
            background: var(--white);
            padding: 26px;
            border: 1px solid var(--border);
            border-radius: 20px;
            box-shadow: var(--shadow);
        }

        .section-title { margin: 0 0 5px; font-size: 18px; font-weight: 800; color: var(--dark); }
        .section-description { color: var(--text); font-size: 12px; }
        .btn-primary { background: var(--primary); border-color: var(--primary); border-radius: 10px; padding: 10px 15px; font-size: 12px; font-weight: 700; }
        .btn-primary:hover { background: var(--primary-dark); border-color: var(--primary-dark); }
        .table { margin-bottom: 0; color: var(--dark); font-size: 12px; }
        .table thead th { padding: 14px 12px; color: #71858b; background: #f7fafb; border-bottom: 1px solid var(--border); font-size: 10px; font-weight: 800; letter-spacing: .6px; text-transform: uppercase; white-space: nowrap; }
        .table tbody td { padding: 16px 12px; border-bottom: 1px solid #edf2f4; vertical-align: middle; }
        .table tbody tr:last-child td { border-bottom: 0; }
        .table tbody tr:hover { background: #fbfefe; }
        .patient-name { color: var(--dark); font-weight: 700; }
        .patient-caption { display: block; margin-top: 4px; color: var(--text); font-size: 10px; }
        .queue-number { display: inline-grid; min-width: 34px; min-height: 34px; place-items: center; border-radius: 10px; background: var(--primary-soft); color: var(--primary-dark); font-weight: 800; }
        .badge { padding: 7px 10px; border-radius: 8px; font-size: 10px; font-weight: 700; }
        .empty-state { padding: 48px 15px; text-align: center; }
        .empty-icon { display: grid; place-items: center; width: 76px; height: 76px; margin: 0 auto 18px; border-radius: 24px; background: var(--primary-soft); font-size: 32px; }
        .empty-state h5 { margin-bottom: 8px; font-weight: 800; }
        .empty-state p { max-width: 390px; margin: 0 auto; color: var(--text); line-height: 1.7; }
        .footer-note { padding: 22px 4px 0; color: #8a9ba0; text-align: center; font-size: 11px; }

        @media (max-width: 991.98px) {
            .sidebar { width: 220px; padding: 22px 14px; }
            .content { margin-left: 220px; padding: 22px; }
            .topbar { padding: 20px; }
            .table-card { padding: 20px; }
        }

        @media (max-width: 767.98px) {
            .sidebar { position: relative; width: 100%; min-height: auto; padding: 15px; }
            .brand { padding-bottom: 15px; margin-bottom: 12px; }
            .menu-label, .sidebar-footer { display: none; }
            .sidebar a { display: inline-flex; padding: 10px 12px; margin: 3px; font-size: 12px; }
            .content { margin-left: 0; padding: 16px; }
            .topbar { align-items: flex-start; flex-direction: column; padding: 19px; border-radius: 16px; }
            .doctor-chip { width: 100%; }
            .stat-card { min-height: 115px; padding: 17px; }
            .stat-number { font-size: 28px; }
            .stat-icon { width: 42px; height: 42px; flex-basis: 42px; }
            .table-card { padding: 17px; border-radius: 16px; }
            .section-header { align-items: flex-start !important; flex-direction: column; }
        }
    </style>

</head>

<body>

<!-- SIDEBAR -->

<div class="sidebar">

    <div class="brand">
        <div class="brand-mark">+</div>
        <div>
            <div class="brand-name">RS SKM</div>
            <small class="brand-subtitle">HOSPITAL • DOCTOR</small>
        </div>
    </div>

    <div class="menu-label">Menu utama</div>
    <a href="dashboard.php" class="active">
        <span class="menu-icon">⌂</span> Dashboard
    </a>

    <a href="examination.php">
        <span class="menu-icon">✚</span> Pemeriksaan Pasien
    </a>

    <div class="menu-label">Akun</div>
    <a href="../auth/logout.php">
        <span class="menu-icon">↪</span> Logout
    </a>

    <div class="sidebar-footer">
        <strong>RS SKM Hospital</strong><br>
        Sistem Informasi Pelayanan Kesehatan
    </div>

</div>


<!-- CONTENT -->

<div class="content">

    <div class="topbar">
        <div>
            <div class="eyebrow">Doctor workspace</div>
            <h1 class="page-title">Selamat datang, <?= htmlspecialchars($doctor_name); ?>!</h1>
            <div class="subheading">Pantau jadwal dan aktivitas pelayanan Anda hari ini.</div>
        </div>

        <div class="doctor-chip">
            <div class="doctor-chip-icon">🩺</div>
            <div>
                <strong><?= htmlspecialchars($doctor['specialization'] ?? 'Dokter'); ?></strong>
                <small>Panel Dokter</small>
            </div>
        </div>
    </div>


    <!-- STATISTIK -->

    <div class="row g-4 mb-4">

        <div class="col-md-3">

            <div class="stat-card">

                <div class="stat-label">Pasien Hari Ini</div>

                <div class="stat-number text-primary"><?= $total_today; ?></div>
                <div class="stat-icon icon-blue">👥</div>

            </div>

        </div>


        <div class="col-md-3">

            <div class="stat-card">

                <div class="stat-label">Menunggu</div>

                <div class="stat-number text-warning"><?= $total_waiting; ?></div>
                <div class="stat-icon icon-yellow">⏳</div>

            </div>

        </div>


        <div class="col-md-3">

            <div class="stat-card">

                <div class="stat-label">Pemeriksaan Selesai Hari Ini</div>

                <div class="stat-number text-success"><?= $total_completed; ?></div>
                <div class="stat-icon icon-green">✓</div>

            </div>

        </div>


        <div class="col-md-3">

            <div class="stat-card">

                <div class="stat-label">Rekam Medis</div>

                <div class="stat-number text-info"><?= $total_records; ?></div>
                <div class="stat-icon icon-cyan">▤</div>

            </div>

        </div>

    </div>


    <!-- DAFTAR PASIEN -->

    <div class="table-card">

        <div class="d-flex justify-content-between align-items-center section-header mb-4">

            <div>

                <h2 class="section-title">Daftar Kunjungan & Riwayat Pasien</h2>
                <div class="section-description">Seluruh pasien yang terdaftar pada dokter ini, termasuk kunjungan sebelumnya.</div>

            </div>

            <a href="examination.php" class="btn btn-primary">＋ Buka Pemeriksaan</a>

        </div>


        <?php if (empty($registrations)): ?>

            <div class="empty-state">
                <div class="empty-icon">📋</div>
                <h5>Belum ada pendaftaran pasien</h5>
                <p>Pasien yang mendaftar dan memilih dokter ini akan muncul di sini. Daftar ini juga menampilkan kunjungan sebelumnya.</p>
            </div>

        <?php else: ?>

            <div class="table-responsive">

                <table class="table align-middle">

                    <thead>

                        <tr>

                            <th>No</th>

                            <th>Antrean</th>

                            <th>Pasien</th>

                            <th>No. RM</th>

                            <th>Poliklinik</th>

                            <th>Tanggal Kunjungan</th>

                            <th>Keluhan</th>

                            <th>Status</th>

                            <th>Aksi</th>

                        </tr>

                    </thead>

                    <tbody>

                    <?php foreach ($registrations as $index => $row): ?>

                        <tr>

                            <td>
                                <?= $index + 1; ?>
                            </td>

                            <td>

                                <span class="queue-number"><?= htmlspecialchars($row['queue_number'] ?? '-'); ?></span>

                            </td>

                            <td>

                                <span class="patient-name"><?= htmlspecialchars($row['patient_name']); ?></span>

                            </td>

                            <td>
                                <?= htmlspecialchars($row['medical_record_number']); ?>
                            </td>

                            <td>
                                <?= htmlspecialchars($row['polyclinic_name'] ?? '-'); ?>
                            </td>

                            <td>
                                <?= htmlspecialchars(date('d-m-Y', strtotime($row['registration_date']))); ?>
                            </td>

                            <td>
                                <?= htmlspecialchars($row['complaint'] ?? '-'); ?>
                            </td>

                            <td>

                                <span class="badge bg-<?= statusClass($row['status']); ?>">

                                    <?= statusLabel($row['status']); ?>

                                </span>

                            </td>

                            <td>

                                <a href="examination.php?id=<?= $row['id']; ?>"
                                   class="btn btn-sm btn-primary">

                                    Periksa

                                </a>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                    </tbody>

                </table>

            </div>

        <?php endif; ?>

    </div>

    <div class="footer-note">© <?= date("Y"); ?> RS SKM Hospital · Sistem Informasi Rumah Sakit</div>
</div>

</body>
</html>