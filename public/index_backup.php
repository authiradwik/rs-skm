<?php
session_start();
require_once __DIR__ . "/../config/database.php";

$reviewNotice = "";
$reviewNoticeType = "success";
$isPatientLoggedIn = isset($_SESSION['user_id'], $_SESSION['role'])
    && $_SESSION['role'] === 'patient'
    && !empty($_SESSION['patient_id']);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'submit_review') {
    if (!$isPatientLoggedIn) {
        $reviewNotice = "Silakan login sebagai pasien terlebih dahulu untuk mengirim ulasan.";
        $reviewNoticeType = "warning";
    } else {
        $rating = filter_input(INPUT_POST, 'rating', FILTER_VALIDATE_INT);
        $reviewText = trim($_POST['review_text'] ?? '');
        if (!$rating || $rating < 1 || $rating > 5 || $reviewText === '') {
            $reviewNotice = "Pilih rating bintang dan isi ulasan terlebih dahulu.";
            $reviewNoticeType = "danger";
        } else {
            $sentiment = $rating >= 3 ? 'positive' : 'negative';
            $patientId = (int)$_SESSION['patient_id'];
            $stmt = $conn->prepare("
                INSERT INTO patient_reviews
                    (patient_id, rating, sentiment, review_text, review_date)
                VALUES (?, ?, ?, ?, CURDATE())
            ");
            if ($stmt) {
                $stmt->bind_param("iiss", $patientId, $rating, $sentiment, $reviewText);
                if ($stmt->execute()) {
                    $reviewNotice = "Terima kasih! Ulasan kamu berhasil dikirim.";
                } else {
                    $reviewNotice = "Ulasan belum dapat disimpan. Pastikan tabel review sudah dibuat.";
                    $reviewNoticeType = "danger";
                }
                $stmt->close();
            } else {
                $reviewNotice = "Fitur review belum siap. Pastikan tabel patient_reviews sudah dibuat.";
                $reviewNoticeType = "danger";
            }
        }
    }
}

$publicReviews = [];
$reviewStats = ['total' => 0, 'average' => 0];
$reviewQuery = $conn->query("
    SELECT pr.rating, pr.review_text, pr.review_date, p.name AS patient_name
    FROM patient_reviews pr
    INNER JOIN patients p ON p.id = pr.patient_id
    ORDER BY pr.review_date DESC, pr.id DESC
    LIMIT 6
");
if ($reviewQuery) {
    while ($review = $reviewQuery->fetch_assoc()) {
        $publicReviews[] = $review;
    }
}
$statsQuery = $conn->query("
    SELECT COUNT(*) AS total, COALESCE(AVG(rating), 0) AS average
    FROM patient_reviews
");
if ($statsQuery) {
    $reviewStats = $statsQuery->fetch_assoc() ?: $reviewStats;
}
function review_escape($value): string {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>RS SKM - Sentra Kesehatan Masyarakat</title>

    <!-- Bootstrap -->
    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
        rel="stylesheet"
    >

    <!-- Bootstrap Icons -->
    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css"
        rel="stylesheet"
    >

    <!-- Google Font -->
    <link
        href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap"
        rel="stylesheet"
    >

    <!-- CSS -->
    <link rel="stylesheet" href="../assets/css/style.css">
</head>

<body>

<!-- =====================================================
     NAVBAR
===================================================== -->
<nav class="navbar navbar-expand-lg navbar-light fixed-top skm-navbar">
    <div class="container">

        <a class="navbar-brand skm-logo" href="index.php">
            <span class="logo-icon">
                <i class="bi bi-heart-pulse-fill"></i>
            </span>

            <span>
                RS SKM
                <small>HOSPITAL</small>
            </span>
        </a>

        <button
            class="navbar-toggler"
            type="button"
            data-bs-toggle="collapse"
            data-bs-target="#mainNavbar"
            aria-controls="mainNavbar"
            aria-expanded="false"
            aria-label="Buka navigasi"
        >
            <span class="navbar-toggler-icon"></span>
        </button>

        <div class="collapse navbar-collapse" id="mainNavbar">

            <ul class="navbar-nav mx-auto">
                <li class="nav-item">
                    <a class="nav-link active" href="#home">Beranda</a>
                </li>

                <li class="nav-item">
                    <a class="nav-link" href="#services">Layanan</a>
                </li>

                <li class="nav-item">
                    <a class="nav-link" href="#doctors">Dokter</a>
                </li>

                <li class="nav-item">
                    <a class="nav-link" href="#facilities">Fasilitas</a>
                </li>

                <li class="nav-item">
                    <a class="nav-link" href="#about">Tentang</a>
                </li>

                <li class="nav-item">
                    <a class="nav-link" href="#reviews">Review</a>
                </li>

                <li class="nav-item">
                    <a class="nav-link" href="#contact">Kontak</a>
                </li>
            </ul>

            <div class="navbar-buttons">
                <a href="../auth/login.php" class="btn btn-login">
                    Login Pasien
                </a>

                <a href="../auth/register.php" class="btn btn-register">
                    Daftar Pasien
                </a>
            </div>

        </div>
    </div>
</nav>


<!-- =====================================================
     HERO
===================================================== -->
<section class="hero-section" id="home">
    <div class="container">
        <div class="row align-items-center g-5">

            <div class="col-lg-6">
                <div class="hero-content">

                    <div class="hero-badge">
                        <i class="bi bi-patch-check-fill"></i>
                        Mengabdi untuk Kesehatan, Hadir untuk Masyarakat.
                    </div>

                    <h1 class="hero-title">
                        Kesehatan Anda,
                        <span>Prioritas Kami.</span>
                    </h1>

                    <p class="hero-description">
                        RS SKM - Sentra Kesehatan Masyarakat menghadirkan
                        pelayanan kesehatan yang profesional, modern, nyaman,
                        dan mudah diakses untuk seluruh keluarga.
                    </p>

                    <p class="hero-tagline">
                        <strong>
                            Mengabdi untuk Kesehatan, Hadir untuk Masyarakat.
                        </strong>
                    </p>

                    <div class="hero-buttons">

                        <a
                            href="../auth/register.php"
                            class="btn btn-primary-custom"
                        >
                            <i class="bi bi-calendar-check"></i>
                            Daftar Pasien
                        </a>

                        <a
                            href="#doctors"
                            class="btn btn-outline-custom"
                        >
                            <i class="bi bi-search"></i>
                            Cari Dokter
                        </a>

                    </div>

                    <div class="hero-info">

                        <div class="hero-info-item">
                            <i class="bi bi-clock-fill"></i>

                            <div>
                                <strong>24 Jam</strong>
                                <small>Pelayanan</small>
                            </div>
                        </div>

                        <div class="hero-info-item">
                            <i class="bi bi-heart-pulse-fill"></i>

                            <div>
                                <strong>Terintegrasi</strong>
                                <small>Pelayanan</small>
                            </div>
                        </div>

                        <div class="hero-info-item">
                            <i class="bi bi-shield-check"></i>

                            <div>
                                <strong>Terpercaya</strong>
                                <small>Untuk Anda</small>
                            </div>
                        </div>

                    </div>

                </div>
            </div>


            <div class="col-lg-6">

                <div class="hero-image-wrapper">

                    <!--
                        GANTI DENGAN FOTO SENDIRI

                        File:
                        assets/images/public/hero.jpg
                    -->
                    <div class="hero-image-card">

                        <img
                            src="../assets/images/public/hero.jpg"
                            alt="RS SKM Hospital"
                        >

                    </div>


                    <div class="floating-card floating-card-one">

                        <div class="floating-icon">
                            <i class="bi bi-person-check-fill"></i>
                        </div>

                        <div>
                            <strong>Dokter Profesional</strong>
                            <small>Siap melayani Anda</small>
                        </div>

                    </div>


                    <div class="floating-card floating-card-two">

                        <i class="bi bi-star-fill"></i>

                        <div>
                            <strong>Pelayanan Terbaik</strong>
                            <small>Untuk kesehatan keluarga</small>
                        </div>

                    </div>

                </div>

            </div>

        </div>
    </div>
</section>


<!-- =====================================================
     QUICK MENU
===================================================== -->
<section class="quick-menu">

    <div class="container">

        <div class="quick-menu-wrapper">

            <a
                href="../auth/register.php"
                class="quick-item"
            >

                <div class="quick-icon">
                    <i class="bi bi-calendar2-plus"></i>
                </div>

                <div>
                    <small>Butuh layanan?</small>
                    <strong>Daftar Pasien</strong>
                </div>

                <i class="bi bi-arrow-right"></i>

            </a>


            <a
                href="#doctors"
                class="quick-item"
            >

                <div class="quick-icon">
                    <i class="bi bi-person-vcard"></i>
                </div>

                <div>
                    <small>Temukan dokter</small>
                    <strong>Jadwal Dokter</strong>
                </div>

                <i class="bi bi-arrow-right"></i>

            </a>


            <a
                href="#facilities"
                class="quick-item"
            >

                <div class="quick-icon">
                    <i class="bi bi-hospital"></i>
                </div>

                <div>
                    <small>Informasi</small>
                    <strong>Fasilitas Rumah Sakit</strong>
                </div>

                <i class="bi bi-arrow-right"></i>

            </a>

        </div>

    </div>

</section>


<!-- =====================================================
     SERVICES
===================================================== -->
<section class="section-padding" id="services">

    <div class="container">

        <div class="section-heading">

            <span class="section-label">
                LAYANAN KAMI
            </span>

            <h2>
                Pelayanan Kesehatan
                <span>Terintegrasi</span>
            </h2>

            <p>
                Berbagai layanan kesehatan tersedia untuk membantu
                memenuhi kebutuhan kesehatan Anda dan keluarga.
            </p>

        </div>


        <div class="row g-4">

            <!-- Pemeriksaan Dokter -->
            <div class="col-md-6 col-lg-4">

                <div class="service-card">

                    <div class="service-icon">
                        <i class="bi bi-person-heart"></i>
                    </div>

                    <h4>Pemeriksaan Dokter</h4>

                    <p>
                        Konsultasikan kondisi kesehatan Anda bersama
                        dokter profesional sesuai kebutuhan.
                    </p>

                    <a href="#doctors">
                        Lihat Dokter
                        <i class="bi bi-arrow-right"></i>
                    </a>

                </div>

            </div>


            <!-- Apotek -->
            <div class="col-md-6 col-lg-4">

                <div class="service-card">

                    <div class="service-icon green">
                        <i class="bi bi-capsule"></i>
                    </div>

                    <h4>Apotek</h4>

                    <p>
                        Layanan obat yang terintegrasi dengan resep
                        dari dokter untuk kebutuhan pasien.
                    </p>

                    <a href="../auth/login.php">
                        Informasi Apotek
                        <i class="bi bi-arrow-right"></i>
                    </a>

                </div>

            </div>


            <!-- Laboratorium -->
            <div class="col-md-6 col-lg-4">

                <div class="service-card">

                    <div class="service-icon purple">
                        <i class="bi bi-eyedropper"></i>
                    </div>

                    <h4>Laboratorium</h4>

                    <p>
                        Pemeriksaan laboratorium untuk membantu dokter
                        mendapatkan informasi kesehatan pasien.
                    </p>

                    <a href="../auth/login.php">
                        Lihat Layanan
                        <i class="bi bi-arrow-right"></i>
                    </a>

                </div>

            </div>


            <!-- Rawat Inap -->
            <div class="col-md-6 col-lg-4">

                <div class="service-card">

                    <div class="service-icon orange">
                        <i class="bi bi-hospital"></i>
                    </div>

                    <h4>Rawat Inap</h4>

                    <p>
                        Fasilitas kamar yang nyaman dengan pilihan
                        kelas sesuai kebutuhan pasien.
                    </p>

                    <a href="rooms.php">
                        Informasi Kamar
                        <i class="bi bi-arrow-right"></i>
                    </a>

                </div>

            </div>


            <!-- Pendaftaran -->
            <div class="col-md-6 col-lg-4">

                <div class="service-card">

                    <div class="service-icon blue">
                        <i class="bi bi-calendar-check"></i>
                    </div>

                    <h4>Pendaftaran Online</h4>

                    <p>
                        Daftarkan pemeriksaan Anda secara online dengan
                        proses yang mudah dan praktis.
                    </p>

                    <a href="../auth/register.php">
                        Mulai Daftar
                        <i class="bi bi-arrow-right"></i>
                    </a>

                </div>

            </div>


            <!-- Rekam Medis -->
            <div class="col-md-6 col-lg-4">

                <div class="service-card">

                    <div class="service-icon pink">
                        <i class="bi bi-clipboard2-pulse"></i>
                    </div>

                    <h4>Rekam Medis</h4>

                    <p>
                        Informasi pemeriksaan dan riwayat kesehatan
                        pasien tersimpan secara terintegrasi.
                    </p>

                    <a href="../auth/login.php">
                        Masuk Sistem
                        <i class="bi bi-arrow-right"></i>
                    </a>

                </div>

            </div>

        </div>

    </div>

</section>


<!-- =====================================================
     DOCTORS
===================================================== -->
<section
    class="section-padding doctors-section"
    id="doctors"
>

    <div class="container">

        <div class="section-heading">

            <span class="section-label">
                TIM MEDIS
            </span>

            <h2>
                Tim Medis
                <span>RS SKM</span>
            </h2>

            <p>
                Tim medis RS SKM siap memberikan pelayanan kesehatan
                yang profesional dan mengutamakan kenyamanan pasien.
            </p>

        </div>


        <div class="row g-4 justify-content-center">

            <!-- Dokter 1 -->
            <div class="col-md-6 col-lg-4">

                <div class="doctor-card">

                    <div class="doctor-image">

                        <img
                            src="../assets/images/doctors/dokter-1.jpg"
                            alt="Dokter RS SKM 1"
                        >

                        <span class="doctor-status">
                            Tersedia
                        </span>

                    </div>

                    <div class="doctor-content">

                        <span>Dokter Umum</span>

                        <h4>
                            Algi Maliki Syahbani
                        </h4>

                        <p>
                            Memberikan pelayanan kesehatan yang profesional
                            dan berorientasi pada kebutuhan pasien.
                        </p>

                        <a href="../auth/login.php">
                            Lihat Profil
                            <i class="bi bi-arrow-right"></i>
                        </a>

                    </div>

                </div>

            </div>


            <!-- Dokter 2 -->
            <div class="col-md-6 col-lg-4">

                <div class="doctor-card">

                    <div class="doctor-image">

                        <img
                            src="../assets/images/doctors/dokter-2.jpg"
                            alt="Dokter RS SKM 2"
                        >

                        <span class="doctor-status">
                            Tersedia
                        </span>

                    </div>

                    <div class="doctor-content">

                        <span>Dokter Umum</span>

                        <h4>
                            Authira Dwi Khairunnisa
                        </h4>

                        <p>
                            Memberikan pelayanan kesehatan dengan
                            mengutamakan kenyamanan dan kepedulian.
                        </p>

                        <a href="../auth/login.php">
                            Lihat Profil
                            <i class="bi bi-arrow-right"></i>
                        </a>

                    </div>

                </div>

            </div>


            <!-- Dokter 3 -->
            <div class="col-md-6 col-lg-4">

                <div class="doctor-card">

                    <div class="doctor-image">

                        <img
                            src="../assets/images/doctors/dokter-3.jpg"
                            alt="Dokter RS SKM 3"
                        >

                        <span class="doctor-status">
                            Tersedia
                        </span>

                    </div>

                    <div class="doctor-content">

                        <span>Dokter Umum</span>

                        <h4>
                            Muhammad Sutan Tanu Mihardja
                        </h4>

                        <p>
                            Mendukung pelayanan kesehatan terpadu
                            dengan pendekatan yang ramah dan profesional.
                        </p>

                        <a href="../auth/login.php">
                            Lihat Profil
                            <i class="bi bi-arrow-right"></i>
                        </a>

                    </div>

                </div>

            </div>

        </div>

    </div>

</section>


<!-- =====================================================
     ABOUT
===================================================== -->
<section
    class="about-section section-padding"
    id="about"
>

    <div class="container">

        <div class="row align-items-center g-5">

            <div class="col-lg-6">

                <div class="about-image">

                    <!-- Ganti gambar sesuai kebutuhan -->
                    <img
                        src="../assets/images/public/about.jpg"
                        alt="Fasilitas RS SKM"
                    >

                    <div class="experience-card">

                        <strong>RS SKM</strong>

                        <span>
                            Sentra Kesehatan Masyarakat
                        </span>

                    </div>

                </div>

            </div>


            <div class="col-lg-6">

                <span class="section-label">
                    TENTANG RS SKM
                </span>

                <h2 class="about-title">
                    Rumah Sakit Modern
                    untuk <span>Keluarga Anda</span>
                </h2>

                <p class="about-text">
                    RS SKM - Sentra Kesehatan Masyarakat merupakan
                    sistem informasi rumah sakit yang dirancang
                    untuk memberikan kemudahan dalam mengakses
                    berbagai layanan kesehatan.
                </p>

                <p class="about-text">
                    Mulai dari pendaftaran pemeriksaan, informasi
                    dokter, jadwal, antrean, rekam medis, resep,
                    laboratorium hingga pembayaran.
                </p>


                <div class="about-list">

                    <div>
                        <i class="bi bi-check-circle-fill"></i>
                        Pendaftaran pemeriksaan secara online
                    </div>

                    <div>
                        <i class="bi bi-check-circle-fill"></i>
                        Informasi dokter dan jadwal terintegrasi
                    </div>

                    <div>
                        <i class="bi bi-check-circle-fill"></i>
                        Sistem resep dan apotek terintegrasi
                    </div>

                    <div>
                        <i class="bi bi-check-circle-fill"></i>
                        Pembayaran dan struk digital
                    </div>

                </div>


                <a
                    href="#services"
                    class="btn btn-primary-custom mt-4"
                >
                    Jelajahi Layanan
                    <i class="bi bi-arrow-right"></i>
                </a>

            </div>

        </div>

    </div>

</section>


<!-- =====================================================
     FACILITIES
===================================================== -->
<section
    class="section-padding facilities-section"
    id="facilities"
>

    <div class="container">

        <div class="section-heading">

            <span class="section-label">
                FASILITAS
            </span>

            <h2>
                Fasilitas untuk
                <span>Kenyamanan Anda</span>
            </h2>

            <p>
                Lingkungan pelayanan yang dirancang untuk memberikan
                rasa nyaman kepada pasien dan keluarga.
            </p>

        </div>


        <div class="row g-4">

            <!-- Fasilitas 1 -->
            <div class="col-lg-4">

                <div class="facility-card">

                    <img
                        src="../assets/images/public/facility-1.jpg"
                        alt="Ruang Perawatan RS SKM"
                    >

                    <div class="facility-overlay">

                        <span>Fasilitas</span>

                        <h4>
                            Ruang Perawatan
                        </h4>

                    </div>

                </div>

            </div>


            <!-- Fasilitas 2 -->
            <div class="col-lg-4">

                <div class="facility-card">

                    <img
                        src="../assets/images/public/facility-2.jpg"
                        alt="Pelayanan Terpadu RS SKM"
                    >

                    <div class="facility-overlay">

                        <span>Fasilitas</span>

                        <h4>
                            Pelayanan Terpadu
                        </h4>

                    </div>

                </div>

            </div>


            <!-- Fasilitas 3 -->
            <div class="col-lg-4">

                <div class="facility-card">

                    <img
                        src="../assets/images/public/facility-3.jpg"
                        alt="Laboratorium RS SKM"
                    >

                    <div class="facility-overlay">

                        <span>Fasilitas</span>

                        <h4>
                            Laboratorium
                        </h4>

                    </div>

                </div>

            </div>

        </div>

    </div>

</section>


<!-- =====================================================
     CTA
===================================================== -->
<section class="cta-section">

    <div class="container">

        <div class="cta-box">

            <div>

                <span>
                    RS SKM - SENTRA KESEHATAN MASYARAKAT
                </span>

                <h2>
                    Mulai perjalanan kesehatan
                    Anda bersama kami.
                </h2>

                <p>
                    Daftarkan diri Anda dan nikmati kemudahan
                    layanan kesehatan dalam satu sistem.
                </p>

            </div>


            <a
                href="../auth/register.php"
                class="btn btn-light-custom"
            >
                Daftar sebagai Pasien
                <i class="bi bi-arrow-right"></i>
            </a>

        </div>

    </div>

</section>



<!-- =====================================================
     REVIEW PASIEN
===================================================== -->
<section class="section-padding" id="reviews" style="background:#f6fbfc;">
    <div class="container">
        <div class="section-heading text-center mb-4">
            <span class="section-label">PENGALAMAN PASIEN</span>
            <h2>Apa Kata <span>Pasien Kami?</span></h2>
            <p>Ulasan pasien membantu kami terus meningkatkan kualitas pelayanan RS SKM.</p>
        </div>

        <div class="row g-4 align-items-stretch mb-4">
            <div class="col-lg-4">
                <div class="h-100 p-4 rounded-4 text-center" style="background:#fff;box-shadow:0 8px 28px #12343b0d;">
                    <div class="display-4 fw-bold" style="color:#087f8c;">
                        <?= number_format((float)$reviewStats['average'], 1) ?>
                        <span class="fs-5">/ 5</span>
                    </div>
                    <div class="fs-4 mb-2" style="color:#e5a323;letter-spacing:3px;">
                        <?php for ($i=1; $i<=5; $i++): ?><?= $i <= (int)round((float)$reviewStats['average']) ? '★' : '☆' ?><?php endfor; ?>
                    </div>
                    <div class="text-muted small">
                        Dari <?= (int)$reviewStats['total'] ?> ulasan pasien
                    </div>
                </div>
            </div>

            <div class="col-lg-8">
                <div class="h-100 p-4 rounded-4" style="background:#fff;box-shadow:0 8px 28px #12343b0d;">
                    <h5 class="fw-bold mb-3">Ulasan Terbaru</h5>
                    <?php if (!$publicReviews): ?>
                        <p class="text-muted mb-0">Belum ada ulasan. Jadilah pasien pertama yang berbagi pengalaman bersama RS SKM.</p>
                    <?php else: ?>
                        <div class="row g-3">
                            <?php foreach ($publicReviews as $review): ?>
                                <div class="col-md-6">
                                    <div class="h-100 p-3 rounded-3" style="background:#f6fbfc;">
                                        <div style="color:#e5a323;letter-spacing:2px;">
                                            <?= str_repeat('★', (int)$review['rating']) . str_repeat('☆', 5-(int)$review['rating']) ?>
                                        </div>
                                        <p class="small my-2"><?= nl2br(review_escape($review['review_text'])) ?></p>
                                        <div class="d-flex justify-content-between gap-2 text-muted" style="font-size:11px;">
                                            <strong><?= review_escape($review['patient_name']) ?></strong>
                                            <span><?= date('d-m-Y', strtotime($review['review_date'])) ?></span>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="row justify-content-center">
            <div class="col-lg-8">
                <div class="p-4 p-md-5 rounded-4" style="background:#fff;box-shadow:0 8px 28px #12343b0d;">
                    <h5 class="fw-bold mb-1">Bagikan Pengalaman Anda</h5>
                    <p class="text-muted small mb-3">Ulasan hanya dapat dikirim oleh pasien yang sudah login.</p>

                    <?php if ($reviewNotice !== ''): ?>
                        <div class="alert alert-<?= review_escape($reviewNoticeType) ?>"><?= review_escape($reviewNotice) ?></div>
                    <?php endif; ?>

                    <?php if ($isPatientLoggedIn): ?>
                        <form method="post" action="#reviews">
                            <input type="hidden" name="action" value="submit_review">
                            <label class="form-label fw-semibold">Berikan rating</label>
                            <div class="d-flex align-items-center gap-2 mb-3">
                                <select class="form-select" name="rating" required style="max-width:180px;">
                                    <option value="">Pilih bintang</option>
                                    <option value="5">★★★★★ - Sangat baik</option>
                                    <option value="4">★★★★☆ - Baik</option>
                                    <option value="3">★★★☆☆ - Cukup</option>
                                    <option value="2">★★☆☆☆ - Kurang</option>
                                    <option value="1">★☆☆☆☆ - Buruk</option>
                                </select>
                            </div>
                            <label class="form-label fw-semibold" for="review_text">Ulasan Anda</label>
                            <textarea class="form-control mb-3" id="review_text" name="review_text" rows="4" maxlength="1500" placeholder="Ceritakan pengalaman Anda mendapatkan pelayanan di RS SKM..." required></textarea>
                            <button type="submit" class="btn btn-primary px-4" style="background:#087f8c;border-color:#087f8c;">Kirim Review</button>
                        </form>
                    <?php else: ?>
                        <div class="d-flex flex-wrap align-items-center gap-3">
                            <a href="../auth/login.php" class="btn btn-primary" style="background:#087f8c;border-color:#087f8c;">Login Pasien untuk Review</a>
                            <span class="text-muted small">Belum punya akun? <a href="../auth/register.php">Daftar sebagai pasien</a>.</span>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- =====================================================
     CONTACT
===================================================== -->
<section
    class="contact-section section-padding"
    id="contact"
>

    <div class="container">

        <div class="section-heading">

            <span class="section-label">
                HUBUNGI KAMI
            </span>

            <h2>
                Kami Siap
                <span>Membantu Anda</span>
            </h2>

        </div>


        <div class="row g-4">

            <!-- Alamat -->
            <div class="col-md-4">

                <div class="contact-card">

                    <div class="contact-icon">
                        <i class="bi bi-geo-alt-fill"></i>
                    </div>

                    <h5>Alamat</h5>

                    <p>
                        Jl. Kesehatan No. 10<br>
                        Indonesia
                    </p>

                </div>

            </div>


            <!-- Telepon -->
            <div class="col-md-4">

                <div class="contact-card">

                    <div class="contact-icon">
                        <i class="bi bi-telephone-fill"></i>
                    </div>

                    <h5>Telepon</h5>

                    <p>
                        (021) 1234 5678<br>
                        0812 3456 7890
                    </p>

                </div>

            </div>


            <!-- Email -->
            <div class="col-md-4">

                <div class="contact-card">

                    <div class="contact-icon">
                        <i class="bi bi-envelope-fill"></i>
                    </div>

                    <h5>Email</h5>

                    <p>
                        info@rsskm.id<br>
                        layanan@rsskm.id
                    </p>

                </div>

            </div>

        </div>

    </div>

</section>


<!-- =====================================================
     FOOTER
===================================================== -->
<footer class="footer">

    <div class="container">

        <div class="row g-4">

            <div class="col-lg-5">

                <div class="footer-brand">

                    <div class="footer-logo">
                        <i class="bi bi-heart-pulse-fill"></i>
                    </div>

                    <div>
                        <strong>RS SKM</strong>
                        <small>HOSPITAL</small>
                    </div>

                </div>

                <p>
                    Sistem informasi rumah sakit untuk memberikan
                    kemudahan akses layanan kesehatan bagi pasien,
                    dokter, apotek, dan admin.
                </p>

            </div>


            <div class="col-md-3 col-lg-2">

                <h6>Menu</h6>

                <a href="#home">Beranda</a>
                <a href="#services">Layanan</a>
                <a href="#doctors">Dokter</a>
                <a href="#facilities">Fasilitas</a>
                <a href="#reviews">Review Pasien</a>
                <a href="../auth/staff_login.php">Login Petugas</a>

            </div>


            <div class="col-md-4 col-lg-2">

                <h6>Layanan</h6>

                <a href="#services">Pemeriksaan</a>
                <a href="../auth/login.php">Apotek</a>
                <a href="../auth/login.php">Laboratorium</a>
                <a href="rooms.php">Rawat Inap</a>

            </div>


            <div class="col-md-5 col-lg-3">

                <h6>Ikuti Kami</h6>

                <div class="social-links">

                    <a href="#" aria-label="Instagram">
                        <i class="bi bi-instagram"></i>
                    </a>

                    <a href="#" aria-label="Facebook">
                        <i class="bi bi-facebook"></i>
                    </a>

                    <a href="#" aria-label="WhatsApp">
                        <i class="bi bi-whatsapp"></i>
                    </a>

                </div>

            </div>

        </div>


        <hr>


        <div class="footer-bottom">

            <span>
                © 2026 RS SKM - Sentra Kesehatan Masyarakat.
                All Rights Reserved.
            </span>

            <span>
                Sistem Informasi Rumah Sakit
            </span>

        </div>

    </div>

</footer>


<!-- Bootstrap JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<!-- JS Project -->
<script src="../assets/js/script.js"></script>

</body>
</html>