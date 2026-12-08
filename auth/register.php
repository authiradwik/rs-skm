<?php
session_start();

require_once __DIR__ . "/../config/database.php";

$error = "";
$success = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    // =========================
    // DATA FORM
    // =========================
    $name       = trim($_POST["name"] ?? "");
    $nik        = trim($_POST["nik"] ?? "");
    $bpjsInput  = trim($_POST["bpjs_number"] ?? "");
    $gender     = trim($_POST["gender"] ?? "");
    $birth_date = trim($_POST["birth_date"] ?? "");
    $phone      = trim($_POST["phone"] ?? "");
    $address    = trim($_POST["address"] ?? "");
    $blood_type = trim($_POST["blood_type"] ?? "");
    $username   = trim($_POST["username"] ?? "");
    $email      = trim($_POST["email"] ?? "");
    $password   = $_POST["password"] ?? "";
    $password2  = $_POST["password2"] ?? "";

    // =========================
    // BPJS
    // Jika kosong atau "-"
    // maka disimpan sebagai "-"
    // =========================
    if ($bpjsInput === "" || $bpjsInput === "-") {

        $bpjs_number = "-";

    } else {

        // Ambil angka saja
        $bpjs_number = preg_replace("/\D/", "", $bpjsInput);

        if (!preg_match("/^\d{10,20}$/", $bpjs_number)) {
            $error = "Nomor BPJS harus terdiri dari 10 sampai 20 digit.";
        }
    }

    // =========================
    // VALIDASI WAJIB
    // =========================
    if ($error === "") {

        if (
            $name === "" ||
            $nik === "" ||
            $gender === "" ||
            $birth_date === "" ||
            $phone === "" ||
            $address === "" ||
            $username === "" ||
            $email === "" ||
            $password === "" ||
            $password2 === ""
        ) {
            $error = "Semua field wajib diisi kecuali No. BPJS.";
        }
    }

    // =========================
    // VALIDASI NIK
    // =========================
    if ($error === "") {

        $nikClean = preg_replace("/\D/", "", $nik);

        if (!preg_match("/^\d{16}$/", $nikClean)) {
            $error = "NIK harus terdiri dari 16 digit.";
        } else {
            $nik = $nikClean;
        }
    }

    // =========================
    // VALIDASI EMAIL
    // =========================
    if ($error === "") {

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = "Format email tidak valid.";
        }
    }

    // =========================
    // VALIDASI PASSWORD
    // =========================
    if ($error === "") {

        if (strlen($password) < 6) {
            $error = "Password minimal 6 karakter.";
        } elseif ($password !== $password2) {
            $error = "Konfirmasi password tidak sama.";
        }
    }

    // =========================
    // VALIDASI GENDER
    // =========================
    if ($error === "") {

        if (!in_array($gender, ["L", "P"])) {
            $error = "Jenis kelamin tidak valid.";
        }
    }

    // =========================
    // CEK USERNAME
    // =========================
    if ($error === "") {

        $stmt = $conn->prepare("
            SELECT id
            FROM users
            WHERE username = ?
            LIMIT 1
        ");

        $stmt->bind_param("s", $username);
        $stmt->execute();

        $result = $stmt->get_result();

        if ($result->num_rows > 0) {
            $error = "Username sudah digunakan. Silakan pilih username lain.";
        }

        $stmt->close();
    }

    // =========================
    // CEK EMAIL
    // =========================
    if ($error === "") {

        $stmt = $conn->prepare("
            SELECT id
            FROM users
            WHERE email = ?
            LIMIT 1
        ");

        $stmt->bind_param("s", $email);
        $stmt->execute();

        $result = $stmt->get_result();

        if ($result->num_rows > 0) {
            $error = "Email sudah terdaftar.";
        }

        $stmt->close();
    }

    // =========================
    // CEK NIK
    // =========================
    if ($error === "") {

        $stmt = $conn->prepare("
            SELECT id
            FROM patients
            WHERE nik = ?
            LIMIT 1
        ");

        $stmt->bind_param("s", $nik);
        $stmt->execute();

        $result = $stmt->get_result();

        if ($result->num_rows > 0) {
            $error = "NIK sudah terdaftar sebagai pasien.";
        }

        $stmt->close();
    }

    // =========================
    // CEK BPJS
    // Hanya dilakukan jika
    // pasien memasukkan nomor BPJS
    // =========================
    if ($error === "" && $bpjs_number !== "-") {

        $stmt = $conn->prepare("
            SELECT id
            FROM patients
            WHERE bpjs_number = ?
            LIMIT 1
        ");

        $stmt->bind_param("s", $bpjs_number);
        $stmt->execute();

        $result = $stmt->get_result();

        if ($result->num_rows > 0) {
            $error = "Nomor BPJS sudah terdaftar.";
        }

        $stmt->close();
    }

    // =========================
    // PROSES REGISTRASI
    // =========================
    if ($error === "") {

        $conn->begin_transaction();

        try {

            // =========================
            // HASH PASSWORD
            // =========================
            $hashedPassword = password_hash(
                $password,
                PASSWORD_DEFAULT
            );

            // =========================
            // BUAT USER
            // =========================
            $role   = "patient";
            $status = "active";

            $stmtUser = $conn->prepare("
                INSERT INTO users (
                    username,
                    email,
                    password,
                    role,
                    status
                )
                VALUES (?, ?, ?, ?, ?)
            ");

            $stmtUser->bind_param(
                "sssss",
                $username,
                $email,
                $hashedPassword,
                $role,
                $status
            );

            if (!$stmtUser->execute()) {
                throw new Exception(
                    "Gagal membuat akun pasien."
                );
            }

            $user_id = $stmtUser->insert_id;

            $stmtUser->close();

            // =========================
            // NOMOR REKAM MEDIS SEMENTARA
            // =========================
            $temporaryRM = "TEMP-" . time() . "-" . $user_id;

            // =========================
            // DATA PASIEN
            // =========================
            $photo = "default.jpg";

            // Registrasi dari halaman ini
            // adalah pasien umum
            $patient_type = "umum";

            $stmtPatient = $conn->prepare("
                INSERT INTO patients (
                    user_id,
                    medical_record_number,
                    nik,
                    name,
                    gender,
                    birth_date,
                    phone,
                    address,
                    photo,
                    blood_type,
                    bpjs_number,
                    patient_type
                )
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");

            $stmtPatient->bind_param(
                "isssssssssss",
                $user_id,
                $temporaryRM,
                $nik,
                $name,
                $gender,
                $birth_date,
                $phone,
                $address,
                $photo,
                $blood_type,
                $bpjs_number,
                $patient_type
            );

            if (!$stmtPatient->execute()) {
                throw new Exception(
                    "Gagal menyimpan data pasien."
                );
            }

            $patient_id = $stmtPatient->insert_id;

            $stmtPatient->close();

            // =========================
            // BUAT NOMOR REKAM MEDIS
            // =========================
            $medical_record_number =
                "RM" . str_pad(
                    $patient_id,
                    6,
                    "0",
                    STR_PAD_LEFT
                );

            $stmtRM = $conn->prepare("
                UPDATE patients
                SET medical_record_number = ?
                WHERE id = ?
            ");

            $stmtRM->bind_param(
                "si",
                $medical_record_number,
                $patient_id
            );

            if (!$stmtRM->execute()) {
                throw new Exception(
                    "Gagal membuat nomor rekam medis."
                );
            }

            $stmtRM->close();

            // =========================
            // COMMIT
            // =========================
            $conn->commit();

            // =========================
            // NOMOR REGISTRASI
            // =========================
            $registration_number =
                "REG" . date("Ymd") . str_pad(
                    $patient_id,
                    4,
                    "0",
                    STR_PAD_LEFT
                );

            $success = "
                <strong>Registrasi berhasil!</strong><br>
                Nomor Registrasi: 
                <strong>{$registration_number}</strong><br>
                Nomor Rekam Medis:
                <strong>{$medical_record_number}</strong>
            ";

            // Simpan informasi sementara
            $_SESSION["registration_success"] = [
                "registration_number" => $registration_number,
                "medical_record_number" => $medical_record_number,
                "name" => $name
            ];

            // Kosongkan data password
            $password = "";
            $password2 = "";

        } catch (Exception $e) {

            // =========================
            // ROLLBACK
            // =========================
            $conn->rollback();

            $error = $e->getMessage();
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

    <title>Registrasi Pasien - RS SKM</title>

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
        rel="stylesheet"
    >

    <style>

        body {
            background:
                linear-gradient(
                    135deg,
                    #f0fdf4,
                    #ecfeff
                );
            min-height: 100vh;
            font-family: Arial, sans-serif;
        }

        .register-wrapper {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 40px 15px;
        }

        .register-card {
            width: 100%;
            max-width: 950px;
            background: #ffffff;
            border-radius: 22px;
            overflow: hidden;
            box-shadow:
                0 15px 45px rgba(0, 0, 0, 0.10);
        }

        .register-header {
            background:
                linear-gradient(
                    135deg,
                    #0f766e,
                    #0d9488
                );
            color: white;
            padding: 30px;
        }

        .register-header h2 {
            font-weight: 700;
            margin-bottom: 5px;
        }

        .register-header p {
            margin-bottom: 0;
            opacity: 0.9;
        }

        .register-body {
            padding: 35px;
        }

        .form-label {
            font-weight: 600;
            color: #334155;
        }

        .form-control,
        .form-select {
            border-radius: 10px;
            padding: 11px 13px;
            border: 1px solid #cbd5e1;
        }

        .form-control:focus,
        .form-select:focus {
            border-color: #0d9488;
            box-shadow:
                0 0 0 0.2rem rgba(
                    13,
                    148,
                    136,
                    0.15
                );
        }

        .section-title {
            font-size: 18px;
            font-weight: 700;
            color: #0f766e;
            margin-bottom: 18px;
            padding-bottom: 10px;
            border-bottom: 2px solid #e2e8f0;
        }

        .bpjs-note {
            font-size: 13px;
            color: #64748b;
            margin-top: 5px;
        }

        .btn-register {
            background: #0f766e;
            border: none;
            color: white;
            padding: 12px 28px;
            border-radius: 10px;
            font-weight: 600;
        }

        .btn-register:hover {
            background: #115e59;
            color: white;
        }

        .btn-login {
            color: #0f766e;
            text-decoration: none;
            font-weight: 600;
        }

        .btn-login:hover {
            text-decoration: underline;
        }

        .success-box {
            background: #ecfdf5;
            border: 1px solid #86efac;
            color: #166534;
            border-radius: 12px;
            padding: 18px;
            margin-bottom: 25px;
        }

        .info-box {
            background: #f0fdfa;
            border: 1px solid #99f6e4;
            color: #115e59;
            border-radius: 12px;
            padding: 15px;
            margin-bottom: 25px;
            font-size: 14px;
        }

        .required {
            color: #dc2626;
        }

        @media (max-width: 768px) {

            .register-body {
                padding: 25px 20px;
            }

            .register-header {
                padding: 25px 20px;
            }

        }

    </style>

</head>

<body>

<div class="register-wrapper">

    <div class="register-card">

        <!-- HEADER -->
        <div class="register-header">

            <h2>
                RS SKM
            </h2>

            <p>
                Sentra Kesehatan Masyarakat
            </p>

            <small>
                Registrasi Pasien Baru
            </small>

        </div>

        <!-- BODY -->
        <div class="register-body">

            <?php if ($error !== ""): ?>

                <div class="alert alert-danger">
                    <?= htmlspecialchars($error) ?>
                </div>

            <?php endif; ?>


            <?php if ($success !== ""): ?>

                <div class="success-box">

                    <?= $success ?>

                    <hr>

                    <div class="mt-3">

                        <a
                            href="login.php"
                            class="btn btn-success"
                        >
                            Login Sekarang
                        </a>

                    </div>

                </div>

            <?php endif; ?>


            <div class="info-box">

                <strong>Informasi Registrasi</strong><br>

                Halaman ini digunakan untuk
                pendaftaran pasien umum secara online.

                <br><br>

                <strong>No. BPJS bersifat opsional.</strong>
                Jika tidak memiliki BPJS, cukup isi
                dengan tanda <strong>-</strong>.

                <br><br>

                Pastikan data yang dimasukkan sudah benar
                karena akan digunakan sebagai data pasien
                di RS SKM.

            </div>


            <?php if ($success === ""): ?>

            <form
                method="POST"
                action=""
            >

                <!-- =========================
                     DATA PASIEN
                ========================== -->

                <div class="section-title">
                    Data Pasien
                </div>

                <div class="row g-3">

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
                            value="<?= htmlspecialchars($_POST["name"] ?? "") ?>"
                            placeholder="Masukkan nama lengkap"
                            required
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
                            value="<?= htmlspecialchars($_POST["nik"] ?? "") ?>"
                            placeholder="16 digit NIK"
                            maxlength="16"
                            required
                        >

                    </div>


                    <!-- BPJS -->
                    <div class="col-md-6">

                        <label class="form-label">
                            No. BPJS
                        </label>

                        <input
                            type="text"
                            name="bpjs_number"
                            class="form-control"
                            value="<?= htmlspecialchars($_POST["bpjs_number"] ?? "") ?>"
                            placeholder="Masukkan No. BPJS atau -"
                        >

                        <div class="bpjs-note">
                            Opsional. Jika tidak memiliki BPJS,
                            isi dengan <strong>-</strong>.
                        </div>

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
                                -- Pilih Jenis Kelamin --
                            </option>

                            <option
                                value="L"
                                <?= (($_POST["gender"] ?? "") === "L") ? "selected" : "" ?>
                            >
                                Laki-laki
                            </option>

                            <option
                                value="P"
                                <?= (($_POST["gender"] ?? "") === "P") ? "selected" : "" ?>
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
                            value="<?= htmlspecialchars($_POST["birth_date"] ?? "") ?>"
                            required
                        >

                    </div>


                    <!-- TELEPON -->
                    <div class="col-md-6">

                        <label class="form-label">
                            No. Telepon
                            <span class="required">*</span>
                        </label>

                        <input
                            type="text"
                            name="phone"
                            class="form-control"
                            value="<?= htmlspecialchars($_POST["phone"] ?? "") ?>"
                            placeholder="Contoh: 081234567890"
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
                                -- Pilih Golongan Darah --
                            </option>

                            <option
                                value="A"
                                <?= (($_POST["blood_type"] ?? "") === "A") ? "selected" : "" ?>
                            >
                                A
                            </option>

                            <option
                                value="B"
                                <?= (($_POST["blood_type"] ?? "") === "B") ? "selected" : "" ?>
                            >
                                B
                            </option>

                            <option
                                value="AB"
                                <?= (($_POST["blood_type"] ?? "") === "AB") ? "selected" : "" ?>
                            >
                                AB
                            </option>

                            <option
                                value="O"
                                <?= (($_POST["blood_type"] ?? "") === "O") ? "selected" : "" ?>
                            >
                                O
                            </option>

                        </select>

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
                            rows="3"
                            placeholder="Masukkan alamat lengkap"
                            required
                        ><?= htmlspecialchars($_POST["address"] ?? "") ?></textarea>

                    </div>

                </div>


                <!-- =========================
                     DATA AKUN
                ========================== -->

                <div class="section-title mt-5">
                    Data Akun Login
                </div>

                <div class="row g-3">

                    <!-- USERNAME -->
                    <div class="col-md-6">

                        <label class="form-label">
                            Username
                            <span class="required">*</span>
                        </label>

                        <input
                            type="text"
                            name="username"
                            class="form-control"
                            value="<?= htmlspecialchars($_POST["username"] ?? "") ?>"
                            placeholder="Buat username"
                            required
                        >

                    </div>


                    <!-- EMAIL -->
                    <div class="col-md-6">

                        <label class="form-label">
                            Email
                            <span class="required">*</span>
                        </label>

                        <input
                            type="email"
                            name="email"
                            class="form-control"
                            value="<?= htmlspecialchars($_POST["email"] ?? "") ?>"
                            placeholder="contoh@email.com"
                            required
                        >

                    </div>


                    <!-- PASSWORD -->
                    <div class="col-md-6">

                        <label class="form-label">
                            Password
                            <span class="required">*</span>
                        </label>

                        <input
                            type="password"
                            name="password"
                            class="form-control"
                            placeholder="Minimal 6 karakter"
                            required
                        >

                    </div>


                    <!-- KONFIRMASI PASSWORD -->
                    <div class="col-md-6">

                        <label class="form-label">
                            Konfirmasi Password
                            <span class="required">*</span>
                        </label>

                        <input
                            type="password"
                            name="password2"
                            class="form-control"
                            placeholder="Ulangi password"
                            required
                        >

                    </div>

                </div>


                <!-- BUTTON -->
                <div class="d-flex justify-content-between align-items-center mt-5 flex-wrap gap-3">

                    <a
                        href="../public/index.php"
                        class="btn-login"
                    >
                        ← Kembali ke Beranda
                    </a>

                    <button
                        type="submit"
                        class="btn btn-register"
                    >
                        Daftar Sebagai Pasien
                    </button>

                </div>

            </form>

            <?php endif; ?>


            <?php if ($success === ""): ?>

                <div class="text-center mt-4">

                    Sudah memiliki akun?

                    <a
                        href="login.php"
                        class="btn-login"
                    >
                        Login di sini
                    </a>

                </div>

            <?php endif; ?>

        </div>

    </div>

</div>

<script
    src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"
></script>

</body>

</html>