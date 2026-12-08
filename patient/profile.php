<?php
session_name('RSKM_PATIENT_SESSION');
session_start();

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

requireLogin();
requireRole('patient');

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'patient') {
    header("Location: ../auth/login.php");
    exit;
}

$user_id = (int) $_SESSION['user_id'];

$message = "";
$error = "";

/* =========================================================
   UPDATE PROFIL
========================================================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $name = trim($_POST['name'] ?? '');
    $nik = trim($_POST['nik'] ?? '');
    $bpjs_number = trim($_POST['bpjs_number'] ?? '');
    $gender = $_POST['gender'] ?? '';
    $birth_date = $_POST['birth_date'] ?? '';
    $phone = trim($_POST['phone'] ?? '');
    $address = trim($_POST['address'] ?? '');
    $blood_type = $_POST['blood_type'] ?? '';

    if ($name === '' || $nik === '' || $gender === '' || $birth_date === '' || $phone === '' || $address === '') {
        $error = "Data yang wajib diisi belum lengkap.";
    } elseif (!preg_match('/^[0-9]{16}$/', $nik)) {
        $error = "NIK harus terdiri dari 16 digit.";
    } elseif ($bpjs_number !== '' && !preg_match('/^[0-9]{13}$/', $bpjs_number)) {
        $error = "Nomor BPJS harus terdiri dari 13 digit.";
    } else {

        /* Cek NIK milik pasien lain */
        $stmt = $conn->prepare("
            SELECT id
            FROM patients
            WHERE nik = ?
              AND user_id != ?
            LIMIT 1
        ");

        $stmt->bind_param("si", $nik, $user_id);
        $stmt->execute();

        $nikResult = $stmt->get_result();

        if ($nikResult->num_rows > 0) {

            $error = "NIK sudah digunakan oleh pasien lain.";

        } else {

            /* Cek BPJS jika diisi */
            if ($bpjs_number !== '') {

                $stmt = $conn->prepare("
                    SELECT id
                    FROM patients
                    WHERE bpjs_number = ?
                      AND user_id != ?
                    LIMIT 1
                ");

                $stmt->bind_param("si", $bpjs_number, $user_id);
                $stmt->execute();

                $bpjsResult = $stmt->get_result();

                if ($bpjsResult->num_rows > 0) {
                    $error = "Nomor BPJS sudah digunakan oleh pasien lain.";
                }
            }
        }

        if ($error === '') {

            $stmt = $conn->prepare("
                UPDATE patients
                SET
                    name = ?,
                    nik = ?,
                    bpjs_number = NULLIF(?, ''),
                    gender = ?,
                    birth_date = ?,
                    phone = ?,
                    address = ?,
                    blood_type = NULLIF(?, '')
                WHERE user_id = ?
            ");

            $stmt->bind_param(
                "ssssssssi",
                $name,
                $nik,
                $bpjs_number,
                $gender,
                $birth_date,
                $phone,
                $address,
                $blood_type,
                $user_id
            );

            if ($stmt->execute()) {

                $_SESSION['patient_name'] = $name;

                $message = "Profil berhasil diperbarui.";

            } else {

                $error = "Profil gagal diperbarui. Silakan coba lagi.";
            }
        }
    }
}


/* =========================================================
   AMBIL DATA PASIEN
========================================================= */

$stmt = $conn->prepare("
    SELECT
        p.id,
        p.medical_record_number,
        p.nik,
        p.bpjs_number,
        p.name,
        p.gender,
        p.birth_date,
        p.phone,
        p.address,
        p.photo,
        p.blood_type,

        u.username,
        u.email

    FROM patients p

    INNER JOIN users u
        ON u.id = p.user_id

    WHERE p.user_id = ?

    LIMIT 1
");

$stmt->bind_param("i", $user_id);
$stmt->execute();

$result = $stmt->get_result();

$patient = $result->fetch_assoc();

if (!$patient) {
    die("Data pasien tidak ditemukan.");
}


/* =========================================================
   FOTO PASIEN
========================================================= */

$photo = "../assets/images/patients/default.jpg";

if (!empty($patient['photo'])) {

    $photoPath = __DIR__ . "/../assets/images/patients/" . $patient['photo'];

    if (file_exists($photoPath)) {
        $photo = "../assets/images/patients/" . $patient['photo'];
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

    <title>Profil Pasien - RS SKM</title>

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
        rel="stylesheet"
    >

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css"
        rel="stylesheet"
    >

    <link
        href="../assets/css/style.css"
        rel="stylesheet"
    >

    <style>

        body {
            background: #f5fafb;
        }

        /* Sidebar utama menggunakan includes/patient_sidebar.php */

        /* =========================
           MAIN
        ========================= */

        .main-content {
            margin-left: 242px;
            min-height: 100vh;
        }

        .topbar {
            height: 75px;
            background: white;
            border-bottom: 1px solid #e8eeee;
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 0 35px;
        }

        .page-content {
            padding: 35px;
        }

        .page-title h2 {
            color: #12343b;
            font-weight: 700;
            margin-bottom: 5px;
        }

        .page-title p {
            color: #718589;
            margin-bottom: 0;
        }

        /* =========================
           PROFILE
        ========================= */

        .profile-card {
            background: white;
            border-radius: 20px;
            padding: 30px;
            margin-top: 25px;
            box-shadow: 0 5px 25px rgba(0,0,0,.05);
        }

        .profile-header {
            display: flex;
            align-items: center;
            gap: 20px;
            padding-bottom: 25px;
            margin-bottom: 25px;
            border-bottom: 1px solid #edf2f3;
        }

        .profile-photo {
            width: 100px;
            height: 100px;
            object-fit: cover;
            border-radius: 50%;
            border: 5px solid #e8f8f9;
        }

        .profile-name {
            color: #12343b;
            font-size: 24px;
            font-weight: 700;
            margin-bottom: 5px;
        }

        .profile-rm {
            color: #087f8c;
            font-size: 14px;
            font-weight: 600;
        }

        .form-label {
            color: #456066;
            font-size: 13px;
            font-weight: 600;
        }

        .form-control,
        .form-select {
            border-radius: 10px;
            padding: 11px 14px;
            border-color: #dce8ea;
        }

        .form-control:focus,
        .form-select:focus {
            border-color: #087f8c;
            box-shadow: 0 0 0 .2rem rgba(8,127,140,.1);
        }

        .readonly-box {
            background: #f5fafb;
        }

        .btn-primary-custom {
            background: #087f8c;
            color: white;
            border: none;
            border-radius: 10px;
            padding: 11px 22px;
            font-weight: 600;
        }

        .btn-primary-custom:hover {
            background: #05616b;
            color: white;
        }

        .required {
            color: #dc3545;
        }

        @media (max-width: 991px) {
            .page-content {
                padding: 25px;
            }
        }

        @media (max-width: 767px) {
            .main-content {
                margin-left: 0;
            }

            .topbar {
                padding: 0 20px;
            }

            .page-content {
                padding: 20px 16px;
            }

            .profile-card {
                padding: 22px 18px;
            }

            .profile-header {
                flex-direction: column;
                align-items: flex-start;
            }
        }

            .main-content {
                margin-left: 0;
            }

            .topbar {
                padding: 0 20px;
            }

            .page-content {
                padding: 20px;
            }

            .profile-header {
                flex-direction: column;
                align-items: flex-start;
            }

        }

    </style>

</head>

<body>

<?php $activePage = "profile"; include __DIR__ . "/../includes/patient_sidebar.php"; ?>

<!-- =====================================================
     SIDEBAR
===================================================== -->




<!-- =====================================================
     MAIN
===================================================== -->

<main class="main-content patient-page-content">

    <div class="topbar">

        <div>
            <strong>Profil Saya</strong>
        </div>

        <div class="d-flex align-items-center gap-2">

            <i class="bi bi-person-circle fs-4 text-secondary"></i>

            <span>
                <?= htmlspecialchars($_SESSION['username']) ?>
            </span>

        </div>

    </div>


    <div class="page-content">

        <div class="page-title">

            <h2>Profil Saya</h2>

            <p>
                Lihat dan perbarui informasi pribadi pasien.
            </p>

        </div>


        <?php if ($message !== ''): ?>

            <div class="alert alert-success mt-4">

                <i class="bi bi-check-circle me-2"></i>

                <?= htmlspecialchars($message) ?>

            </div>

        <?php endif; ?>


        <?php if ($error !== ''): ?>

            <div class="alert alert-danger mt-4">

                <i class="bi bi-exclamation-circle me-2"></i>

                <?= htmlspecialchars($error) ?>

            </div>

        <?php endif; ?>


        <div class="profile-card">


            <!-- PROFILE HEADER -->

            <div class="profile-header">

                <img
                    src="<?= htmlspecialchars($photo) ?>"
                    alt="Foto Pasien"
                    class="profile-photo"
                >

                <div>

                    <div class="profile-name">

                        <?= htmlspecialchars($patient['name']) ?>

                    </div>

                    <div class="profile-rm">

                        <i class="bi bi-card-text me-1"></i>

                        No. Rekam Medis:

                        <?= htmlspecialchars(
                            $patient['medical_record_number']
                        ) ?>

                    </div>

                </div>

            </div>


            <!-- FORM -->

            <form method="POST">

                <div class="row g-4">


                    <!-- NAMA -->

                    <div class="col-md-6">

                        <label class="form-label">

                            Nama Lengkap
                            <span class="required">*</span>

                        </label>

                        <input
                            type="text"
                            name="name"
                            class="form-control"
                            value="<?= htmlspecialchars($patient['name']) ?>"
                            required
                        >

                    </div>


                    <!-- USERNAME -->

                    <div class="col-md-6">

                        <label class="form-label">

                            Username

                        </label>

                        <input
                            type="text"
                            class="form-control readonly-box"
                            value="<?= htmlspecialchars($patient['username']) ?>"
                            readonly
                        >

                    </div>


                    <!-- EMAIL -->

                    <div class="col-md-6">

                        <label class="form-label">

                            Email

                        </label>

                        <input
                            type="email"
                            class="form-control readonly-box"
                            value="<?= htmlspecialchars($patient['email']) ?>"
                            readonly
                        >

                    </div>


                    <!-- NIK -->

                    <div class="col-md-6">

                        <label class="form-label">

                            NIK
                            <span class="required">*</span>

                        </label>

                        <input
                            type="text"
                            name="nik"
                            class="form-control"
                            maxlength="16"
                            value="<?= htmlspecialchars($patient['nik']) ?>"
                            required
                        >

                    </div>


                    <!-- BPJS -->

                    <div class="col-md-6">

                        <label class="form-label">

                            No. BPJS / JKN

                        </label>

                        <input
                            type="text"
                            name="bpjs_number"
                            class="form-control"
                            maxlength="13"
                            value="<?= htmlspecialchars($patient['bpjs_number'] ?? '') ?>"
                            placeholder="13 digit, jika ada"
                        >

                        <small class="text-muted">

                            Kosongkan jika tidak menggunakan BPJS.

                        </small>

                    </div>


                    <!-- JENIS KELAMIN -->

                    <div class="col-md-6">

                        <label class="form-label">

                            Jenis Kelamin
                            <span class="required">*</span>

                        </label>

                        <select
                            name="gender"
                            class="form-select"
                            required
                        >

                            <option value="">
                                Pilih jenis kelamin
                            </option>

                            <option
                                value="Laki-laki"
                                <?= $patient['gender'] === 'Laki-laki' ? 'selected' : '' ?>
                            >
                                Laki-laki
                            </option>

                            <option
                                value="Perempuan"
                                <?= $patient['gender'] === 'Perempuan' ? 'selected' : '' ?>
                            >
                                Perempuan
                            </option>

                        </select>

                    </div>


                    <!-- TANGGAL LAHIR -->

                    <div class="col-md-6">

                        <label class="form-label">

                            Tanggal Lahir
                            <span class="required">*</span>

                        </label>

                        <input
                            type="date"
                            name="birth_date"
                            class="form-control"
                            value="<?= htmlspecialchars($patient['birth_date']) ?>"
                            required
                        >

                    </div>


                    <!-- GOLONGAN DARAH -->

                    <div class="col-md-6">

                        <label class="form-label">

                            Golongan Darah

                        </label>

                        <select
                            name="blood_type"
                            class="form-select"
                        >

                            <option value="">
                                Pilih golongan darah
                            </option>

                            <?php
                            $bloodTypes = [
                                'A',
                                'B',
                                'AB',
                                'O'
                            ];
                            ?>

                            <?php foreach ($bloodTypes as $blood): ?>

                                <option
                                    value="<?= $blood ?>"
                                    <?= ($patient['blood_type'] ?? '') === $blood ? 'selected' : '' ?>
                                >
                                    <?= $blood ?>
                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>


                    <!-- TELEPON -->

                    <div class="col-md-6">

                        <label class="form-label">

                            Nomor Telepon
                            <span class="required">*</span>

                        </label>

                        <input
                            type="text"
                            name="phone"
                            class="form-control"
                            value="<?= htmlspecialchars($patient['phone']) ?>"
                            required
                        >

                    </div>


                    <!-- ALAMAT -->

                    <div class="col-12">

                        <label class="form-label">

                            Alamat
                            <span class="required">*</span>

                        </label>

                        <textarea
                            name="address"
                            class="form-control"
                            rows="4"
                            required
                        ><?= htmlspecialchars($patient['address']) ?></textarea>

                    </div>


                    <!-- BUTTON -->

                    <div class="col-12">

                        <button
                            type="submit"
                            class="btn btn-primary-custom"
                        >

                            <i class="bi bi-save me-1"></i>

                            Simpan Perubahan

                        </button>

                    </div>

                </div>

            </form>

        </div>

    </div>

</main>


<script
    src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js">
</script>

</body>
</html>