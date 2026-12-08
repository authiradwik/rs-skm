<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Layanan - MEDICARE HOSPITAL</title>

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
        rel="stylesheet"
    >

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css"
        rel="stylesheet"
    >

    <link
        href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap"
        rel="stylesheet"
    >

    <link rel="stylesheet" href="../assets/css/style.css">
</head>

<body>

<!-- NAVBAR -->

<nav class="navbar navbar-expand-lg navbar-light fixed-top medicare-navbar">

    <div class="container">

        <a class="navbar-brand medicare-logo" href="index.php">

            <span class="logo-icon">
                <i class="bi bi-heart-pulse-fill"></i>
            </span>

            <span>
                MEDICARE
                <small>HOSPITAL</small>
            </span>

        </a>

        <button
            class="navbar-toggler"
            type="button"
            data-bs-toggle="collapse"
            data-bs-target="#mainNavbar"
        >
            <span class="navbar-toggler-icon"></span>
        </button>

        <div class="collapse navbar-collapse" id="mainNavbar">

            <ul class="navbar-nav mx-auto">

                <li class="nav-item">
                    <a class="nav-link" href="index.php">
                        Beranda
                    </a>
                </li>

                <li class="nav-item">
                    <a class="nav-link active" href="services.php">
                        Layanan
                    </a>
                </li>

                <li class="nav-item">
                    <a class="nav-link" href="index.php#doctors">
                        Dokter
                    </a>
                </li>

                <li class="nav-item">
                    <a class="nav-link" href="rooms.php">
                        Kamar
                    </a>
                </li>

                <li class="nav-item">
                    <a class="nav-link" href="about.php">
                        Tentang
                    </a>
                </li>

                <li class="nav-item">
                    <a class="nav-link" href="contact.php">
                        Kontak
                    </a>
                </li>

            </ul>

            <div class="navbar-buttons">

                <a href="../auth/login.php" class="btn btn-login">
                    Masuk
                </a>

                <a href="../auth/register.php" class="btn btn-register">
                    Registrasi
                </a>

            </div>

        </div>

    </div>

</nav>


<!-- PAGE HEADER -->

<section class="page-header">

    <div class="container">

        <span class="section-label">
            LAYANAN MEDICARE
        </span>

        <h1>
            Pelayanan Kesehatan
            <span>Terintegrasi</span>
        </h1>

        <p>
            Temukan berbagai layanan kesehatan yang tersedia
            di MEDICARE HOSPITAL.
        </p>

        <div class="breadcrumb-custom">
            <a href="index.php">Beranda</a>
            <i class="bi bi-chevron-right"></i>
            <span>Layanan</span>
        </div>

    </div>

</section>


<!-- SERVICES -->

<section class="section-padding">

    <div class="container">

        <div class="row g-4">

            <!-- 1 -->

            <div class="col-md-6 col-lg-4">

                <div class="service-card service-page-card">

                    <div class="service-icon">
                        <i class="bi bi-person-heart"></i>
                    </div>

                    <h4>Pemeriksaan Dokter</h4>

                    <p>
                        Konsultasi dan pemeriksaan kesehatan
                        bersama dokter sesuai kebutuhan pasien.
                    </p>

                    <ul>
                        <li>
                            <i class="bi bi-check-circle-fill"></i>
                            Pemeriksaan umum
                        </li>

                        <li>
                            <i class="bi bi-check-circle-fill"></i>
                            Konsultasi dokter
                        </li>

                        <li>
                            <i class="bi bi-check-circle-fill"></i>
                            Pemeriksaan lanjutan
                        </li>
                    </ul>

                    <a href="../auth/register.php">
                        Daftar Pemeriksaan
                        <i class="bi bi-arrow-right"></i>
                    </a>

                </div>

            </div>


            <!-- 2 -->

            <div class="col-md-6 col-lg-4">

                <div class="service-card service-page-card">

                    <div class="service-icon green">
                        <i class="bi bi-capsule"></i>
                    </div>

                    <h4>Apotek</h4>

                    <p>
                        Pelayanan obat berdasarkan resep dokter
                        dengan pengelolaan obat yang terintegrasi.
                    </p>

                    <ul>
                        <li>
                            <i class="bi bi-check-circle-fill"></i>
                            Resep dokter
                        </li>

                        <li>
                            <i class="bi bi-check-circle-fill"></i>
                            Pengelolaan obat
                        </li>

                        <li>
                            <i class="bi bi-check-circle-fill"></i>
                            Informasi obat
                        </li>
                    </ul>

                    <a href="../auth/login.php">
                        Masuk Sistem
                        <i class="bi bi-arrow-right"></i>
                    </a>

                </div>

            </div>


            <!-- 3 -->

            <div class="col-md-6 col-lg-4">

                <div class="service-card service-page-card">

                    <div class="service-icon purple">
                        <i class="bi bi-eyedropper"></i>
                    </div>

                    <h4>Laboratorium</h4>

                    <p>
                        Pemeriksaan laboratorium sebagai pendukung
                        diagnosis dan pelayanan kesehatan pasien.
                    </p>

                    <ul>
                        <li>
                            <i class="bi bi-check-circle-fill"></i>
                            Pemeriksaan laboratorium
                        </li>

                        <li>
                            <i class="bi bi-check-circle-fill"></i>
                            Hasil pemeriksaan
                        </li>

                        <li>
                            <i class="bi bi-check-circle-fill"></i>
                            Riwayat hasil
                        </li>
                    </ul>

                    <a href="../auth/login.php">
                        Lihat Hasil
                        <i class="bi bi-arrow-right"></i>
                    </a>

                </div>

            </div>


            <!-- 4 -->

            <div class="col-md-6 col-lg-4">

                <div class="service-card service-page-card">

                    <div class="service-icon orange">
                        <i class="bi bi-hospital"></i>
                    </div>

                    <h4>Rawat Inap</h4>

                    <p>
                        Informasi kamar dan fasilitas rawat inap
                        untuk kebutuhan pasien.
                    </p>

                    <ul>
                        <li>
                            <i class="bi bi-check-circle-fill"></i>
                            Pilihan kelas kamar
                        </li>

                        <li>
                            <i class="bi bi-check-circle-fill"></i>
                            Informasi harga
                        </li>

                        <li>
                            <i class="bi bi-check-circle-fill"></i>
                            Status kamar
                        </li>
                    </ul>

                    <a href="rooms.php">
                        Lihat Kamar
                        <i class="bi bi-arrow-right"></i>
                    </a>

                </div>

            </div>


            <!-- 5 -->

            <div class="col-md-6 col-lg-4">

                <div class="service-card service-page-card">

                    <div class="service-icon blue">
                        <i class="bi bi-calendar-check"></i>
                    </div>

                    <h4>Pendaftaran Online</h4>

                    <p>
                        Daftarkan pemeriksaan tanpa harus melakukan
                        proses pendaftaran secara manual.
                    </p>

                    <ul>
                        <li>
                            <i class="bi bi-check-circle-fill"></i>
                            Pilih dokter
                        </li>

                        <li>
                            <i class="bi bi-check-circle-fill"></i>
                            Pilih jadwal
                        </li>

                        <li>
                            <i class="bi bi-check-circle-fill"></i>
                            Nomor antrean
                        </li>
                    </ul>

                    <a href="../auth/register.php">
                        Mulai Pendaftaran
                        <i class="bi bi-arrow-right"></i>
                    </a>

                </div>

            </div>


            <!-- 6 -->

            <div class="col-md-6 col-lg-4">

                <div class="service-card service-page-card">

                    <div class="service-icon pink">
                        <i class="bi bi-clipboard2-pulse"></i>
                    </div>

                    <h4>Rekam Medis</h4>

                    <p>
                        Riwayat pemeriksaan pasien tersimpan
                        dalam sistem secara terintegrasi.
                    </p>

                    <ul>
                        <li>
                            <i class="bi bi-check-circle-fill"></i>
                            Diagnosis
                        </li>

                        <li>
                            <i class="bi bi-check-circle-fill"></i>
                            Hasil pemeriksaan
                        </li>

                        <li>
                            <i class="bi bi-check-circle-fill"></i>
                            Riwayat kunjungan
                        </li>
                    </ul>

                    <a href="../auth/login.php">
                        Masuk Sistem
                        <i class="bi bi-arrow-right"></i>
                    </a>

                </div>

            </div>

        </div>

    </div>

</section>


<!-- CTA -->

<section class="cta-section">

    <div class="container">

        <div class="cta-box">

            <div>

                <span>PELAYANAN MEDICARE</span>

                <h2>
                    Butuh pemeriksaan kesehatan?
                </h2>

                <p>
                    Daftarkan diri Anda dan pilih layanan
                    yang sesuai dengan kebutuhan.
                </p>

            </div>

            <a href="../auth/register.php" class="btn btn-light-custom">
                Daftar Sekarang
                <i class="bi bi-arrow-right"></i>
            </a>

        </div>

    </div>

</section>


<!-- FOOTER -->

<footer class="footer">

    <div class="container">

        <div class="row g-4">

            <div class="col-lg-5">

                <div class="footer-brand">

                    <div class="footer-logo">
                        <i class="bi bi-heart-pulse-fill"></i>
                    </div>

                    <div>
                        <strong>MEDICARE</strong>
                        <small>HOSPITAL</small>
                    </div>

                </div>

                <p>
                    Sistem informasi rumah sakit yang membantu
                    pasien mendapatkan akses layanan kesehatan
                    dengan mudah.
                </p>

            </div>


            <div class="col-md-3 col-lg-2">

                <h6>Menu</h6>

                <a href="index.php">Beranda</a>
                <a href="services.php">Layanan</a>
                <a href="rooms.php">Kamar</a>
                <a href="about.php">Tentang</a>

            </div>


            <div class="col-md-4 col-lg-2">

                <h6>Akun</h6>

                <a href="../auth/login.php">Masuk</a>
                <a href="../auth/register.php">Registrasi</a>

            </div>


            <div class="col-md-5 col-lg-3">

                <h6>Ikuti Kami</h6>

                <div class="social-links">

                    <a href="#">
                        <i class="bi bi-instagram"></i>
                    </a>

                    <a href="#">
                        <i class="bi bi-facebook"></i>
                    </a>

                    <a href="#">
                        <i class="bi bi-whatsapp"></i>
                    </a>

                </div>

            </div>

        </div>

        <hr>

        <div class="footer-bottom">

            <span>
                © 2026 MEDICARE HOSPITAL.
                All Rights Reserved.
            </span>

            <span>
                Sistem Informasi Rumah Sakit
            </span>

        </div>

    </div>

</footer>


<script
    src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js">
</script>

<script src="../assets/js/script.js"></script>

</body>
</html>