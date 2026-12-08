<?php
session_start();

require_once __DIR__ . "/../config/database.php";

$error = "";

/* =========================================================
   REDIRECT JIKA SUDAH LOGIN
   ========================================================= */

if (isset($_SESSION['user_id'], $_SESSION['role'])) {
    switch ($_SESSION['role']) {
        case 'admin':
            header("Location: ../admin/dashboard.php");
            exit;

        case 'doctor':
            header("Location: ../doctor/dashboard.php");
            exit;

        case 'pharmacist':
            header("Location: ../pharmacist/dashboard.php");
            exit;

        case 'patient':
            $error = "Kamu sedang login sebagai pasien. Silakan logout terlebih dahulu sebelum masuk sebagai petugas.";
            break;
    }
}

/* =========================================================
   PROSES LOGIN PETUGAS
   ========================================================= */

if ($_SERVER["REQUEST_METHOD"] === "POST" && !isset($_SESSION['user_id'])) {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($username === '' || $password === '') {
        $error = "Username dan password wajib diisi.";
    } else {
        $stmt = $conn->prepare("
            SELECT
                id,
                username,
                email,
                password,
                role,
                status
            FROM users
            WHERE username = ?
            LIMIT 1
        ");

        if (!$stmt) {
            $error = "Terjadi kesalahan saat memproses login. Silakan coba kembali.";
        } else {
            $stmt->bind_param("s", $username);
            $stmt->execute();

            $result = $stmt->get_result();
            $user = $result->fetch_assoc();

            $stmt->close();

            if (!$user) {
                $error = "Username atau password salah.";
            } elseif (!in_array($user['role'], ['admin', 'doctor', 'pharmacist'], true)) {
                $error = "Akun ini bukan akun petugas. Silakan gunakan halaman Login Pasien.";
            } elseif ($user['status'] !== 'active') {
                $error = "Akun petugas sedang tidak aktif. Hubungi administrator.";
            } elseif (
                empty($user['password']) ||
                !password_verify($password, $user['password'])
            ) {
                $error = "Username atau password salah.";
            } else {
                session_regenerate_id(true);

                $_SESSION['user_id'] = $user['id'];
                $_SESSION['username'] = $user['username'];
                $_SESSION['email'] = $user['email'];
                $_SESSION['role'] = $user['role'];

                switch ($user['role']) {
                    case 'admin':
                        header("Location: ../admin/dashboard.php");
                        exit;

                    case 'doctor':
                        header("Location: ../doctor/dashboard.php");
                        exit;

                    case 'pharmacist':
                        header("Location: ../pharmacist/dashboard.php");
                        exit;
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login Petugas | RS SKM</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            min-height: 100vh;
            background: linear-gradient(135deg, #eaf8f9, #f7fbfc);
            font-family: Arial, Helvetica, sans-serif;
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
            box-shadow: 0 15px 45px rgba(0, 0, 0, .09);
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
            background: rgba(255,255,255,.16);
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

        .mode-note {
            color: #78909c;
            font-size: 12px;
            line-height: 1.6;
            margin-bottom: 22px;
            text-align: center;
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
            box-shadow: 0 0 0 .2rem rgba(8,127,140,.12);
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

        .alert {
            font-size: 13px;
            border-radius: 10px;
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

        .back-link {
            text-align: center;
            margin-top: 20px;
            font-size: 12px;
        }

        .back-link a {
            color: #087f8c;
            text-decoration: none;
            font-weight: 700;
        }

        .back-link a:hover {
            text-decoration: underline;
        }

        @media (max-width: 480px) {
            .login-body {
                padding: 24px 20px;
            }

            .login-header {
                padding: 28px 20px;
            }
        }
    </style>
</head>
<body>

<div class="login-wrapper">
    <div class="login-card">

        <div class="login-header">
            <div class="hospital-icon">
                <i class="bi bi-hospital"></i>
            </div>
            <h1>RS SKM</h1>
            <p>Portal Login Petugas</p>
        </div>

        <div class="login-body">

            <?php if ($error !== ""): ?>
                <div class="alert alert-danger">
                    <i class="bi bi-exclamation-circle me-2"></i>
                    <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?>
                </div>
            <?php endif; ?>

            <div class="mode-note">
                Halaman ini khusus untuk Admin, Dokter, dan Apoteker.
                Masuk menggunakan akun petugas yang telah terdaftar.
            </div>

            <form method="POST" action="staff_login.php" autocomplete="off">
                <div class="mb-3">
                    <label for="username" class="form-label">Username</label>
                    <div class="input-group">
                        <span class="input-group-text">
                            <i class="bi bi-person"></i>
                        </span>
                        <input
                            type="text"
                            name="username"
                            id="username"
                            class="form-control"
                            value="<?= htmlspecialchars($_POST['username'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                            placeholder="Masukkan username petugas"
                            autocomplete="username"
                            required
                        >
                    </div>
                </div>

                <div class="mb-3">
                    <label for="password" class="form-label">Password</label>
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
                            autocomplete="current-password"
                            required
                        >
                        <button
                            type="button"
                            class="input-group-text"
                            onclick="togglePassword()"
                            style="cursor:pointer;"
                            aria-label="Tampilkan atau sembunyikan password"
                        >
                            <i class="bi bi-eye" id="passwordIcon"></i>
                        </button>
                    </div>
                </div>

                <button type="submit" class="btn btn-login">
                    <i class="bi bi-box-arrow-in-right me-2"></i>
                    Login Petugas
                </button>
            </form>

            <div class="info-box">
                <i class="bi bi-info-circle me-1"></i>
                <strong>Informasi:</strong>
                Akun pasien tidak dapat digunakan pada halaman ini.
                Pasien umum dan BPJS dapat masuk melalui halaman Login Pasien.
            </div>

            <div class="back-link">
                <a href="login.php">
                    <i class="bi bi-arrow-left me-1"></i>
                    Kembali ke Login Pasien
                </a>
            </div>

            <div class="back-link" style="margin-top: 11px;">
                <a href="../public/index.php">
                    Kembali ke Halaman Utama RS SKM
                </a>
            </div>

        </div>
    </div>
</div>

<script>
function togglePassword() {
    const password = document.getElementById("password");
    const icon = document.getElementById("passwordIcon");

    if (!password || !icon) {
        return;
    }

    if (password.type === "password") {
        password.type = "text";
        icon.classList.remove("bi-eye");
        icon.classList.add("bi-eye-slash");
    } else {
        password.type = "password";
        icon.classList.remove("bi-eye-slash");
        icon.classList.add("bi-eye");
    }
}
</script>

</body>
</html>
