<?php

// Session khusus pasien agar tidak bertabrakan dengan session petugas.
session_name('RSKM_PATIENT_SESSION');
session_start();

require_once __DIR__ . "/../config/database.php";

$error = "";

$login_mode =
    $_POST['login_mode']
    ?? $_GET['mode']
    ?? 'general';


/* =========================================================
   JIKA SUDAH LOGIN
   Halaman ini khusus untuk pasien.
   ========================================================= */

if (isset($_SESSION['user_id'], $_SESSION['role'])) {

    if ($_SESSION['role'] === 'patient') {
        header("Location: ../patient/dashboard.php");
        exit;
    }

    // Jangan mengganti sesi petugas melalui halaman login pasien.
    $error = "Kamu sudah login sebagai petugas. Silakan keluar terlebih dahulu untuk masuk sebagai pasien.";
}


/* =========================================================
   CAPTCHA / KODE VALIDASI BPJS
   ========================================================= */

if (
    !isset($_SESSION['bpjs_captcha']) ||
    isset($_GET['refresh_captcha'])
) {

    $_SESSION['bpjs_captcha'] =
        strtoupper(
            substr(
                str_shuffle(
                    'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'
                ),
                0,
                6
            )
        );
}

$bpjs_captcha =
    $_SESSION['bpjs_captcha'];


/* =========================================================
   PROSES LOGIN
   ========================================================= */

if ($_SERVER["REQUEST_METHOD"] === "POST" && !isset($_SESSION['user_id'])) {

    $login_mode =
        $_POST['login_mode']
        ?? 'general';


    /* =====================================================
       LOGIN PASIEN BPJS
       ===================================================== */

    if ($login_mode === 'bpjs') {

        $bpjs_number =
            preg_replace(
                '/\D/',
                '',
                $_POST['bpjs_number'] ?? ''
            );


        $captcha_input =
            strtoupper(
                trim(
                    $_POST['captcha'] ?? ''
                )
            );


        /* ===============================
           VALIDASI INPUT
           =============================== */

        if (
            $bpjs_number === '' ||
            $captcha_input === ''
        ) {

            $error =
                "Nomor BPJS dan kode validasi wajib diisi.";

        } elseif (
            !preg_match(
                '/^\d{13}$/',
                $bpjs_number
            )
        ) {

            $error =
                "Nomor BPJS harus terdiri dari 13 digit.";

        } elseif (
            !hash_equals(
                $_SESSION['bpjs_captcha'] ?? '',
                $captcha_input
            )
        ) {

            $error =
                "Kode validasi BPJS salah.";


            /* ===============================
               REFRESH CAPTCHA
               =============================== */

            $_SESSION['bpjs_captcha'] =
                strtoupper(
                    substr(
                        str_shuffle(
                            'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'
                        ),
                        0,
                        6
                    )
                );


            $bpjs_captcha =
                $_SESSION['bpjs_captcha'];

        } else {


            /* =================================================
               CARI PASIEN BPJS
               ================================================= */

            $stmt =
                $conn->prepare("
                    SELECT
                        u.id,
                        u.username,
                        u.email,
                        u.role,
                        u.status,

                        p.id AS patient_id,
                        p.name AS patient_name,
                        p.patient_type,
                        p.bpjs_number,
                        p.medical_record_number

                    FROM patients p

                    INNER JOIN users u
                        ON u.id = p.user_id

                    WHERE
                        p.bpjs_number = ?
                        AND p.patient_type = 'bpjs'
                        AND u.role = 'patient'

                    LIMIT 1
                ");


            if (!$stmt) {

                $error =
                    "Terjadi kesalahan saat memproses login.";

            } else {

                $stmt->bind_param(
                    "s",
                    $bpjs_number
                );


                $stmt->execute();


                $result =
                    $stmt->get_result();


                $user =
                    $result->fetch_assoc();


                $stmt->close();


                /* ===============================
                   BPJS TIDAK DITEMUKAN
                   =============================== */

                if (!$user) {

                    $error =
                        "Nomor BPJS tidak ditemukan.";

                }

                /* ===============================
                   AKUN TIDAK AKTIF
                   =============================== */

                elseif (
                    $user['status'] !== 'active'
                ) {

                    $error =
                        "Akun pasien BPJS sedang tidak aktif.";

                }

                /* ===============================
                   LOGIN BERHASIL
                   =============================== */

                else {

                    session_regenerate_id(true);


                    $_SESSION['user_id'] =
                        $user['id'];

                    $_SESSION['username'] =
                        $user['username'];

                    $_SESSION['email'] =
                        $user['email'];

                    $_SESSION['role'] =
                        $user['role'];


                    $_SESSION['patient_id'] =
                        $user['patient_id'];

                    $_SESSION['patient_name'] =
                        $user['patient_name'];

                    $_SESSION['patient_type'] =
                        $user['patient_type'];

                    $_SESSION['bpjs_number'] =
                        $user['bpjs_number'];

                    $_SESSION['medical_record_number'] =
                        $user['medical_record_number'];


                    unset(
                        $_SESSION['bpjs_captcha']
                    );


                    header(
                        "Location: ../patient/dashboard.php"
                    );

                    exit;
                }
            }
        }
    }


    /* =====================================================
       LOGIN USERNAME + PASSWORD
       ===================================================== */

    else {

        $username =
            trim(
                $_POST['username'] ?? ''
            );


        $password =
            $_POST['password'] ?? '';


        /* ===============================
           VALIDASI
           =============================== */

        if (
            $username === '' ||
            $password === ''
        ) {

            $error =
                "Username dan password wajib diisi.";

        } else {


            /* =================================================
               CARI USER
               ================================================= */

            $stmt =
                $conn->prepare("
                    SELECT
                        u.id,
                        u.username,
                        u.email,
                        u.password,
                        u.role,
                        u.status,

                        p.id AS patient_id,
                        p.name AS patient_name,
                        p.patient_type,
                        p.bpjs_number,
                        p.medical_record_number

                    FROM users u

                    LEFT JOIN patients p
                        ON p.user_id = u.id

                    WHERE
                        u.username = ?

                    LIMIT 1
                ");


            if (!$stmt) {

                $error =
                    "Terjadi kesalahan saat memproses login.";

            } else {

                $stmt->bind_param(
                    "s",
                    $username
                );


                $stmt->execute();


                $result =
                    $stmt->get_result();


                $user =
                    $result->fetch_assoc();


                $stmt->close();


                /* ===============================
                   USER TIDAK DITEMUKAN
                   =============================== */

                if (!$user) {

                    $error =
                        "Username atau password salah.";

                }

                /* ===============================
                   HALAMAN INI KHUSUS PASIEN
                   =============================== */

                elseif ($user['role'] !== 'patient') {

                    $error =
                        "Akun ini bukan akun pasien. Silakan gunakan halaman Login Petugas.";

                }

                /* ===============================
                   AKUN TIDAK AKTIF
                   =============================== */

                elseif (
                    $user['status'] !== 'active'
                ) {

                    $error =
                        "Akun kamu sedang tidak aktif.";

                }

                /* ===============================
                   PASSWORD SALAH
                   =============================== */

                elseif (
                    empty($user['password']) ||
                    !password_verify(
                        $password,
                        $user['password']
                    )
                ) {

                    $error =
                        "Username atau password salah.";

                }

                /* ===============================
                   LOGIN BERHASIL
                   =============================== */

                else {

                    session_regenerate_id(true);


                    $_SESSION['user_id'] =
                        $user['id'];

                    $_SESSION['username'] =
                        $user['username'];

                    $_SESSION['email'] =
                        $user['email'];

                    $_SESSION['role'] =
                        $user['role'];


                    /* ===============================
                       DATA PASIEN
                       =============================== */

                    if (
                        $user['role'] === 'patient'
                    ) {

                        $_SESSION['patient_id'] =
                            $user['patient_id'];

                        $_SESSION['patient_name'] =
                            $user['patient_name'];

                        $_SESSION['patient_type'] =
                            $user['patient_type'];

                        $_SESSION['bpjs_number'] =
                            $user['bpjs_number'];

                        $_SESSION['medical_record_number'] =
                            $user['medical_record_number'];
                    }


                    /* LOGIN BERHASIL: KHUSUS PASIEN */

                    header("Location: ../patient/dashboard.php");
                    exit;
                }
            }
        }
    }
}


/* =========================================================
   VALIDASI MODE LOGIN
   ========================================================= */

if (
    !in_array(
        $login_mode,
        [
            'general',
            'bpjs'
        ],
        true
    )
) {

    $login_mode = 'general';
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
        Login | RS SKM
    </title>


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

            min-height: 100vh;

            background:
                linear-gradient(
                    135deg,
                    #eaf8f9,
                    #f7fbfc
                );

            font-family:
                Arial,
                Helvetica,
                sans-serif;
        }


        .login-wrapper {

            min-height: 100vh;

            display: flex;

            align-items: center;

            justify-content: center;

            padding: 25px 15px;
        }


        .login-card {

            width: 100%;

            max-width: 460px;

            background: #fff;

            border-radius: 22px;

            overflow: hidden;

            box-shadow:
                0 15px 45px
                rgba(0, 0, 0, .09);
        }


        .login-header {

            background: #087f8c;

            color: #fff;

            text-align: center;

            padding: 32px 25px;
        }


        .hospital-icon {

            width: 62px;

            height: 62px;

            display: flex;

            align-items: center;

            justify-content: center;

            margin: 0 auto 13px;

            border-radius: 17px;

            background:
                rgba(255,255,255,.16);

            font-size: 29px;
        }


        .login-header h1 {

            margin: 0;

            font-size: 25px;

            font-weight: 800;

            letter-spacing: .4px;
        }


        .login-header p {

            margin: 7px 0 0;

            font-size: 13px;

            opacity: .9;
        }


        .login-body {

            padding: 30px;
        }


        .login-tabs {

            display: flex;

            gap: 8px;

            padding: 5px;

            background: #f1f7f8;

            border-radius: 12px;

            margin-bottom: 24px;
        }


        .login-tabs a {

            flex: 1;

            text-align: center;

            text-decoration: none;

            color: #607d83;

            font-size: 12px;

            font-weight: 700;

            padding: 11px 8px;

            border-radius: 9px;

            transition: .2s;
        }


        .login-tabs a.active {

            background: #087f8c;

            color: #fff;

            box-shadow:
                0 3px 10px
                rgba(8,127,140,.18);
        }


        .form-label {

            font-size: 13px;

            font-weight: 700;

            color: #455a64;

            margin-bottom: 7px;
        }


        .form-control {

            padding: 11px 13px;

            border-radius: 9px;

            font-size: 13px;

            border-color: #dce5e8;
        }


        .form-control:focus {

            border-color: #087f8c;

            box-shadow:
                0 0 0 .2rem
                rgba(8,127,140,.12);
        }


        .input-group-text {

            background: #fff;

            border-color: #dce5e8;

            color: #087f8c;
        }


        .btn-login {

            width: 100%;

            border: none;

            background: #087f8c;

            color: #fff;

            padding: 12px;

            border-radius: 9px;

            font-size: 14px;

            font-weight: 700;

            transition: .2s;
        }


        .btn-login:hover {

            background: #066b76;

            color: #fff;

            transform: translateY(-1px);
        }


        .captcha-box {

            display: flex;

            align-items: center;

            gap: 10px;
        }


        .captcha-code {

            min-width: 115px;

            padding: 11px 12px;

            border-radius: 9px;

            background: #eef7f8;

            border: 1px dashed #087f8c;

            color: #087f8c;

            font-weight: 800;

            font-size: 18px;

            letter-spacing: 4px;

            text-align: center;

            user-select: none;

            font-family:
                "Courier New",
                monospace;
        }


        .btn-refresh {

            width: 42px;

            height: 42px;

            border: 1px solid #dce5e8;

            background: #fff;

            color: #087f8c;

            border-radius: 9px;

            text-decoration: none;
        }


        .btn-refresh:hover {

            background: #f1f9fa;

            color: #087f8c;
        }


        .info-box {

            margin-top: 20px;

            padding: 13px 14px;

            border-radius: 11px;

            background: #f1f9fa;

            color: #527078;

            font-size: 11px;

            line-height: 1.65;
        }


        .alert {

            font-size: 13px;

            border-radius: 10px;
        }


        .register-link {

            text-align: center;

            margin-top: 21px;

            color: #78909c;

            font-size: 13px;
        }


        .register-link a {

            color: #087f8c;

            text-decoration: none;

            font-weight: 700;
        }


        .register-link a:hover {

            text-decoration: underline;
        }


        .back-home {

            text-align: center;

            margin-top: 15px;
        }


        .back-home a {

            color: #78909c;

            font-size: 12px;

            text-decoration: none;
        }


        .back-home a:hover {

            color: #087f8c;
        }


        .mode-note {

            color: #78909c;

            font-size: 11px;

            margin-top: -4px;

            margin-bottom: 18px;
        }


        @media (max-width: 480px) {

            .login-body {

                padding: 24px 20px;
            }


            .login-header {

                padding: 28px 20px;
            }


            .captcha-code {

                min-width: 100px;

                font-size: 16px;
            }
        }

    </style>

</head>


<body>


<div class="login-wrapper">

    <div class="login-card">


        <!-- =====================================================
             HEADER
             ===================================================== -->

        <div class="login-header">

            <div class="hospital-icon">

                <i class="bi bi-hospital"></i>

            </div>


            <h1>
                RS SKM
            </h1>


            <p>
                Sentra Kesehatan Masyarakat
            </p>

        </div>


        <!-- =====================================================
             BODY
             ===================================================== -->

        <div class="login-body">


            <!-- ERROR -->

            <?php if ($error !== ""): ?>

                <div class="alert alert-danger">

                    <i
                        class="bi bi-exclamation-circle me-2"
                    ></i>

                    <?= htmlspecialchars($error); ?>

                </div>

            <?php endif; ?>


            <!-- =================================================
                 TAB LOGIN
                 ================================================= -->

            <div class="login-tabs">

                <a
                    href="login.php?mode=general"
                    class="<?= $login_mode === 'general' ? 'active' : ''; ?>"
                >

                    <i class="bi bi-person me-1"></i>

                    Pasien Umum

                </a>


                <a
                    href="login.php?mode=bpjs"
                    class="<?= $login_mode === 'bpjs' ? 'active' : ''; ?>"
                >

                    <i class="bi bi-card-text me-1"></i>

                    Pasien BPJS

                </a>

            </div>


            <!-- =================================================
                 LOGIN BPJS
                 ================================================= -->

            <?php if ($login_mode === 'bpjs'): ?>


                <div class="mode-note">

                    Pasien BPJS dapat masuk menggunakan
                    nomor BPJS yang sudah terdaftar
                    di RS SKM.

                </div>


                <form
                    method="POST"
                    action="login.php?mode=bpjs"
                    autocomplete="off"
                >

                    <input
                        type="hidden"
                        name="login_mode"
                        value="bpjs"
                    >


                    <!-- NOMOR BPJS -->

                    <div class="mb-3">

                        <label class="form-label">

                            Nomor BPJS

                        </label>


                        <div class="input-group">

                            <span class="input-group-text">

                                <i class="bi bi-card-text"></i>

                            </span>


                            <input
                                type="text"
                                name="bpjs_number"
                                class="form-control"
                                value="<?= htmlspecialchars(
                                    $_POST['bpjs_number'] ?? ''
                                ); ?>"
                                placeholder="Masukkan nomor BPJS"
                                inputmode="numeric"
                                maxlength="13"
                                required
                            >

                        </div>

                    </div>


                    <!-- CAPTCHA -->

                    <div class="mb-3">

                        <label class="form-label">

                            Kode Validasi

                        </label>


                        <div class="captcha-box">


                            <div class="captcha-code">

                                <?= htmlspecialchars(
                                    $bpjs_captcha
                                ); ?>

                            </div>


                            <a
                                href="login.php?mode=bpjs&refresh_captcha=1"
                                class="btn-refresh d-flex align-items-center justify-content-center"
                                title="Ganti kode"
                            >

                                <i
                                    class="bi bi-arrow-clockwise"
                                ></i>

                            </a>


                            <input
                                type="text"
                                name="captcha"
                                class="form-control"
                                placeholder="Ketik kode"
                                maxlength="6"
                                autocomplete="off"
                                required
                            >

                        </div>

                    </div>


                    <!-- BUTTON -->

                    <button
                        type="submit"
                        class="btn btn-login"
                    >

                        <i
                            class="bi bi-box-arrow-in-right me-2"
                        ></i>

                        Login Pasien BPJS

                    </button>

                </form>


                <div class="info-box">

                    <i class="bi bi-info-circle me-1"></i>

                    <strong>Catatan:</strong>

                    nomor BPJS harus sudah terdaftar
                    pada data pasien RS SKM.

                    Kode validasi digunakan sebagai
                    pemeriksaan sederhana pada sistem
                    project.

                </div>


            <!-- =================================================
                 LOGIN UMUM / PETUGAS
                 ================================================= -->

            <?php else: ?>


                <div class="mode-note">

                    Masuk menggunakan username dan password
                    yang kamu buat saat registrasi pasien umum.

                </div>


                <form
                    method="POST"
                    action="login.php?mode=general"
                    autocomplete="off"
                >

                    <input
                        type="hidden"
                        name="login_mode"
                        value="general"
                    >


                    <!-- USERNAME -->

                    <div class="mb-3">

                        <label class="form-label">

                            Username

                        </label>


                        <div class="input-group">

                            <span class="input-group-text">

                                <i class="bi bi-person"></i>

                            </span>


                            <input
                                type="text"
                                name="username"
                                class="form-control"
                                value="<?= htmlspecialchars(
                                    $_POST['username'] ?? ''
                                ); ?>"
                                placeholder="Masukkan username"
                                required
                            >

                        </div>

                    </div>


                    <!-- PASSWORD -->

                    <div class="mb-3">

                        <label class="form-label">

                            Password

                        </label>


                        <div class="input-group">

                            <span class="input-group-text">

                                <i class="bi bi-lock"></i>

                            </span>


                            <input
                                type="password"
                                name="password"
                                id="password"
                                class="form-control"
                                placeholder="Masukkan password"
                                required
                            >


                            <button
                                type="button"
                                class="input-group-text"
                                onclick="togglePassword()"
                                style="cursor:pointer;"
                            >

                                <i
                                    class="bi bi-eye"
                                    id="passwordIcon"
                                ></i>

                            </button>

                        </div>

                    </div>


                    <!-- BUTTON -->

                    <button
                        type="submit"
                        class="btn btn-login"
                    >

                        <i
                            class="bi bi-box-arrow-in-right me-2"
                        ></i>

                        Login

                    </button>

                </form>


                <!-- INFO -->

                <div class="info-box">

                    <i class="bi bi-info-circle me-1"></i>

                    <strong>Pasien Umum:</strong>

                    gunakan username dan password
                    saat registrasi.

                    <br>

                    <strong>Pasien BPJS:</strong>

                    gunakan tab login BPJS.

                    <br>

                    Login Admin, Dokter, dan Apoteker tersedia
                    melalui halaman Login Petugas.

                </div>


                <!-- REGISTER -->

                <div class="register-link">

                    Belum memiliki akun?

                    <a href="register.php">

                        Daftar sebagai pasien

                    </a>

                </div>



            <?php endif; ?>


            <!-- =================================================
                 KEMBALI KE HOME
                 ================================================= -->

            <div class="back-home">

                <a href="../public/index.php">

                    <i
                        class="bi bi-arrow-left me-1"
                    ></i>

                    Kembali ke halaman utama

                </a>

            </div>


        </div>

    </div>

</div>


<script>

function togglePassword() {

    const password =
        document.getElementById("password");

    const icon =
        document.getElementById("passwordIcon");


    if (!password || !icon) {

        return;
    }


    if (password.type === "password") {

        password.type = "text";

        icon.classList.remove(
            "bi-eye"
        );

        icon.classList.add(
            "bi-eye-slash"
        );

    } else {

        password.type = "password";

        icon.classList.remove(
            "bi-eye-slash"
        );

        icon.classList.add(
            "bi-eye"
        );
    }
}

</script>


</body>

</html>