<!DOCTYPE html>
<html lang="id">
<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Kamar - MEDICARE HOSPITAL</title>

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
                    <a class="nav-link" href="services.php">
                        Layanan
                    </a>
                </li>

                <li class="nav-item">
                    <a class="nav-link" href="index.php#doctors">
                        Dokter
                    </a>
                </li>

                <li class="nav-item">
                    <a class="nav-link active" href="rooms.php">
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


<!-- HEADER -->

<section class="page-header">

    <div class="container">

        <span class="section-label">
            INFORMASI RAWAT INAP
        </span>

        <h1>
            Pilihan Kamar
            <span>MEDICARE</span>
        </h1>

        <p>
            Pilihan kamar rawat inap yang dapat disesuaikan
            dengan kebutuhan pasien.
        </p>

        <div class="breadcrumb-custom">

            <a href="index.php">Beranda</a>

            <i class="bi bi-chevron-right"></i>

            <span>Kamar</span>

        </div>

    </div>

</section>


<!-- ROOM -->

<section class="section-padding">

    <div class="container">

        <div class="row g-4">


            <!-- VIP -->

            <div class="col-md-6 col-lg-3">

                <div class="room-card">

                    <div class="room-image">

                        <img
                            src="https://images.unsplash.com/photo-1586773860418-d37222d8fce3?auto=format&fit=crop&w=700&q=80"
                            alt="Kamar VIP"
                        >

                        <span class="room-label">
                            VIP
                        </span>

                    </div>

                    <div class="room-content">

                        <h4>Kamar VIP</h4>

                        <p>
                            Kamar dengan fasilitas nyaman
                            untuk memberikan privasi lebih.
                        </p>

                        <div class="room-price">
                            <small>Mulai dari</small>
                            <strong>Rp 1.500.000</strong>
                            <span>/ hari</span>
                        </div>

                        <ul>

                            <li>
                                <i class="bi bi-check-circle-fill"></i>
                                Tempat tidur pasien
                            </li>

                            <li>
                                <i class="bi bi-check-circle-fill"></i>
                                Kamar mandi
                            </li>

                            <li>
                                <i class="bi bi-check-circle-fill"></i>
                                AC
                            </li>

                        </ul>

                    </div>

                </div>

            </div>


            <!-- KELAS 1 -->

            <div class="col-md-6 col-lg-3">

                <div class="room-card">

                    <div class="room-image">

                        <img
                            src="https://images.unsplash.com/photo-1519494026892-80bbd2d6fd0d?auto=format&fit=crop&w=700&q=80"
                            alt="Kamar Kelas 1"
                        >

                        <span class="room-label">
                            KELAS 1
                        </span>

                    </div>

                    <div class="room-content">

                        <h4>Kelas 1</h4>

                        <p>
                            Kamar nyaman dengan fasilitas
                            yang mendukung kebutuhan pasien.
                        </p>

                        <div class="room-price">

                            <small>Mulai dari</small>

                            <strong>Rp 900.000</strong>

                            <span>/ hari</span>

                        </div>

                        <ul>

                            <li>
                                <i class="bi bi-check-circle-fill"></i>
                                Tempat tidur pasien
                            </li>

                            <li>
                                <i class="bi bi-check-circle-fill"></i>
                                Kamar mandi
                            </li>

                            <li>
                                <i class="bi bi-check-circle-fill"></i>
                                AC
                            </li>

                        </ul>

                    </div>

                </div>

            </div>


            <!-- KELAS 2 -->

            <div class="col-md-6 col-lg-3">

                <div class="room-card">

                    <div class="room-image">

                        <img
                            src="https://images.unsplash.com/photo-1538108149393-fbbd81895907?auto=format&fit=crop&w=700&q=80"
                            alt="Kamar Kelas 2"
                        >

                        <span class="room-label">
                            KELAS 2
                        </span>

                    </div>

                    <div class="room-content">

                        <h4>Kelas 2</h4>

                        <p>
                            Fasilitas perawatan yang nyaman
                            dengan harga yang lebih terjangkau.
                        </p>

                        <div class="room-price">

                            <small>Mulai dari</small>

                            <strong>Rp 600.000</strong>

                            <span>/ hari</span>

                        </div>

                        <ul>

                            <li>
                                <i class="bi bi-check-circle-fill"></i>
                                Tempat tidur pasien
                            </li>

                            <li>
                                <i class="bi bi-check-circle-fill"></i>
                                Kamar mandi
                            </li>

                            <li>
                                <i class="bi bi-check-circle-fill"></i>
                                Ventilasi nyaman
                            </li>

                        </ul>

                    </div>

                </div>

            </div>


            <!-- KELAS 3 -->

            <div class="col-md-6 col-lg-3">

                <div class="room-card">

                    <div class="room-image">

                        <img
                            src="https://images.unsplash.com/photo-1587351021759-3e566b6af7cc?auto=format&fit=crop&w=700&q=80"
                            alt="Kamar Kelas 3"
                        >

                        <span class="room-label">
                            KELAS 3
                        </span>

                    </div>

                    <div class="room-content">

                        <h4>Kelas 3</h4>

                        <p>
                            Pilihan kamar ekonomis dengan
                            fasilitas dasar perawatan pasien.
                        </p>

                        <div class="room-price">

                            <small>Mulai dari</small>

                            <strong>Rp 350.000</strong>

                            <span>/ hari</span>

                        </div>

                        <ul>

                            <li>
                                <i class="bi bi-check-circle-fill"></i>
                                Tempat tidur pasien
                            </li>

                            <li>
                                <i class="bi bi-check-circle-fill"></i>
                                Kamar mandi bersama
                            </li>

                            <li>
                                <i class="bi bi-check-circle-fill"></i>
                                Ruang nyaman
                            </li>

                        </ul>

                    </div>

                </div>

            </div>

        </div>

    </div>

</section>


<!-- INFO -->

<section class="room-info-section">

    <div class="container">

        <div class="room-info-box">

            <div class="room-info-icon">

                <i class="bi bi-info-circle-fill"></i>

            </div>

            <div>

                <h4>Informasi Kamar</h4>

                <p>
                    Harga dan ketersediaan kamar pada tampilan
                    ini merupakan informasi contoh. Nantinya
                    data kamar dapat ditampilkan secara dinamis
                    dari sistem MEDICARE.
                </p>

            </div>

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
                    Sistem informasi rumah sakit untuk memberikan
                    kemudahan akses layanan kesehatan.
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