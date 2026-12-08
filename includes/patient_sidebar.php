<?php
/*
 * SIDEBAR PATIENT RS SKM
 * Simpan sebagai MEDICARE/includes/patient_sidebar.php
 * Di tiap halaman: $activePage = 'dashboard'; include __DIR__ . '/../includes/patient_sidebar.php';
 * activePage: dashboard, profile, doctors, polyclinics, registration, queue,
 * history, prescriptions, laboratory, bills, rooms
 */
// Base URL dibuat absolut agar link tetap benar dari halaman mana pun.
$patientBaseUrl = '/MEDICARE/patient/';

if (!isset($activePage) || $activePage === '') {
    $activePage = basename($_SERVER['PHP_SELF'], '.php');
}

$patientMenus = [
    'dashboard' => ['Dashboard', 'bi-grid-1x2-fill', 'dashboard.php'],
    'registration' => ['Pendaftaran', 'bi-calendar-plus-fill', 'registration.php'],
    'doctors' => ['Dokter & Jadwal', 'bi-person-badge-fill', 'doctors.php'],
    'bills' => ['Pembayaran', 'bi-receipt', 'bills.php'],
];

?>
<style>
:root { --patient-sidebar-width: 242px; --patient-sidebar-bg: #11796f; }
.patient-sidebar {
    position: fixed; top: 0; left: 0; width: var(--patient-sidebar-width);
    height: 100vh; min-height: 100vh; box-sizing: border-box;
    padding: 20px 14px 14px; overflow-y: auto; overflow-x: hidden;
    z-index: 1030; color: #fff; background: var(--patient-sidebar-bg);
}
.patient-sidebar::-webkit-scrollbar { width: 4px; }
.patient-sidebar::-webkit-scrollbar-thumb { background: rgba(255,255,255,.22); border-radius: 8px; }
.patient-sidebar-brand { padding: 7px 10px 25px; margin-bottom: 4px; border-bottom: 1px solid rgba(255,255,255,.16); }
.patient-sidebar-brand h4 { margin: 0; color: #fff; font-size: 21px; line-height: 1.2; font-weight: 800; }
.patient-sidebar-brand p { margin: 7px 0 0; color: rgba(255,255,255,.94); font-size: 10px; line-height: 1.4; }
.patient-sidebar-heading { margin: 20px 10px 9px; color: rgba(255,255,255,.66); font-size: 11px; line-height: 1.2; font-weight: 700; letter-spacing: 1px; text-transform: uppercase; }
.patient-sidebar-menu { display: flex; flex-direction: column; gap: 3px; }
.patient-sidebar-menu a, .patient-sidebar-logout a {
    display: flex; align-items: center; width: 100%; min-height: 42px;
    box-sizing: border-box; padding: 10px; border-radius: 9px;
    color: #fff !important; text-decoration: none !important;
    font-size: 14px; font-weight: 500; line-height: 1.2; transition: background-color .15s ease;
}
.patient-sidebar-menu a i, .patient-sidebar-logout a i {
    flex: 0 0 22px; width: 22px; margin-right: 10px; color: #fff; font-size: 15px; text-align: center;
}
.patient-sidebar-menu a:hover, .patient-sidebar-logout a:hover { background: rgba(255,255,255,.13); }
.patient-sidebar-menu a.active { background: rgba(255,255,255,.18); }
.patient-sidebar-logout { margin-top: 18px; padding-top: 9px; border-top: 1px solid rgba(255,255,255,.16); }
.patient-page-content { min-height: 100vh; margin-left: var(--patient-sidebar-width); box-sizing: border-box; }
@media (max-width: 991.98px) {
    :root { --patient-sidebar-width: 230px; }
    .patient-sidebar-menu a, .patient-sidebar-logout a { font-size: 13.5px; }
}
@media (max-width: 767.98px) {
    .patient-sidebar { position: relative; width: 100%; height: auto; min-height: auto; }
    .patient-page-content { margin-left: 0; }
}
</style>

<aside class="patient-sidebar">
    <div class="patient-sidebar-brand">
        <h4>RS SKM</h4>
        <p>Sentra Kesehatan Masyarakat</p>
    </div>
    <div class="patient-sidebar-heading">Menu Pasien</div>
    <nav class="patient-sidebar-menu">
        <?php foreach ($patientMenus as $key => $menu): ?>
            <a href="<?= htmlspecialchars($patientBaseUrl . $menu[2], ENT_QUOTES, 'UTF-8') ?>"
               class="<?= $activePage === $key ? 'active' : '' ?>"
               <?= $activePage === $key ? 'aria-current="page"' : '' ?>>
                <i class="bi <?= htmlspecialchars($menu[1], ENT_QUOTES, 'UTF-8') ?>"></i>
                <span><?= htmlspecialchars($menu[0], ENT_QUOTES, 'UTF-8') ?></span>
            </a>
        <?php endforeach; ?>
    </nav>
    <div class="patient-sidebar-logout">
        <a href="/MEDICARE/auth/logout.php"><i class="bi bi-box-arrow-right"></i><span>Logout</span></a>
    </div>
</aside>
