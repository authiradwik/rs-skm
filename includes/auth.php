<?php

/*
|--------------------------------------------------------------------------
| AUTHENTICATION HELPER
| RS SKM - Sentra Kesehatan Masyarakat
| Helper ini memakai session yang sudah dimulai oleh halaman pemanggil.
| Halaman pasien: RSKM_PATIENT_SESSION; halaman petugas: PHPSESSID.
|--------------------------------------------------------------------------
*/


/*
|--------------------------------------------------------------------------
| CEK SUDAH LOGIN ATAU BELUM
|--------------------------------------------------------------------------
*/

function isLoggedIn()
{
    return isset($_SESSION["user_id"]) &&
           !empty($_SESSION["user_id"]);
}


/*
|--------------------------------------------------------------------------
| WAJIB LOGIN
|--------------------------------------------------------------------------
*/

function requireLogin()
{
    if (!isLoggedIn()) {

        header("Location: ../auth/login.php");
        exit;
    }
}


/*
|--------------------------------------------------------------------------
| CEK ROLE
|--------------------------------------------------------------------------
*/

function requireRole($requiredRole)
{
    if (!isLoggedIn()) {

        header("Location: ../auth/login.php");
        exit;
    }


    $currentRole = $_SESSION["role"] ?? "";


    if ($currentRole !== $requiredRole) {

        /*
        |--------------------------------------------------------------
        | Jika role tidak sesuai, arahkan ke halaman utama
        |--------------------------------------------------------------
        */

        header("Location: ../public/index.php");
        exit;
    }
}


/*
|--------------------------------------------------------------------------
| AMBIL ROLE USER
|--------------------------------------------------------------------------
*/

function getUserRole()
{
    return $_SESSION["role"] ?? "";
}


/*
|--------------------------------------------------------------------------
| LOGOUT
|--------------------------------------------------------------------------
*/

function logoutUser()
{
    $_SESSION = [];

    if (ini_get("session.use_cookies")) {

        $params = session_get_cookie_params();

        setcookie(
            session_name(),
            "",
            time() - 42000,
            $params["path"],
            $params["domain"],
            $params["secure"],
            $params["httponly"]
        );
    }

    session_destroy();

    header("Location: ../auth/login.php");
    exit;
}