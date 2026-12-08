<?php
/**
 * LOGOUT TERPADU - RS SKM
 * Satu file untuk logout pasien maupun petugas.
 */

// Tentukan session yang sedang digunakan.
// Pasien menggunakan RSKM_PATIENT_SESSION, petugas menggunakan PHPSESSID.
$allowedSessions = ['PHPSESSID', 'RSKM_PATIENT_SESSION'];
$activeSessionName = session_name();

foreach ($allowedSessions as $sessionName) {
    if (isset($_COOKIE[$sessionName])) {
        $activeSessionName = $sessionName;
        break;
    }
}

session_name($activeSessionName);
session_start();

// Simpan role sebelum data session dihapus.
$role = $_SESSION['role'] ?? '';

// Hapus seluruh data session.
$_SESSION = [];

// Hapus cookie session yang sedang digunakan.
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();

    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params['path'],
        $params['domain'],
        $params['secure'],
        $params['httponly']
    );
}

session_destroy();

// Arahkan kembali sesuai jenis akun.
if (in_array($role, ['admin', 'doctor', 'pharmacist'], true)) {
    header('Location: /MEDICARE/auth/staff_login.php');
    exit;
}

// Pasien diarahkan ke login pasien.
header('Location: /MEDICARE/auth/login.php');
exit;
