<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Kontak & FAQ | MEDICARE HOSPITAL</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="../assets/css/style.css">
</head>

<body>


<!-- NAVBAR -->
<nav class="navbar navbar-expand-lg navbar-light bg-white sticky-top">

    <div class="container">

        <a class="navbar-brand d-flex align-items-center gap-2"
           href="index.php">

            <span class="brand-icon">
                <i class="bi bi-heart-pulse-fill"></i>
            </span>

            <span>
                <strong>MEDICARE</strong>
                <small>HOSPITAL</small>
            </span>

        </a>


        <button class="navbar-toggler"
                type="button"
                data-bs-toggle="collapse"
                data-bs-target="#mainNavbar">

            <span class="navbar-toggler-icon"></span>

        </button>


        <div class="collapse navbar-collapse"
             id="mainNavbar">

            <ul class="navbar-nav mx-auto mb-2 mb-lg-0">

                <li class="nav-item">
                    <a class="nav-link"
                       href="index.php">
                        Beranda
                    </a>
                </li>

                <li class="nav-item">
                    <a class="nav-link"
                       href="services.php">
                        Layanan
                    </a>
                </li>

                <li class="nav-item">
                    <a class="nav-link"
                       href="index.php#doctors">
                        Dokter
                    </a>
                </li>

                <li class="nav-item">
                    <a class="nav-link"
                       href="rooms.php">
                        Fasilitas
                    </a>
                </li>

                <li class="nav-item">
                    <a class="nav-link"
                       href="about.php">
                        Tentang
                    </a>
                </li>

                <li class="nav-item">
                    <a class="nav-link active"
                       href="contact.php">
                        Kontak
                    </a>
                </li>

            </ul>


            <div class="d-flex gap-2">

                <a href="../auth/login.php"
                   class="btn btn-outline-primary-custom">
                    Masuk
                </a>

                <a href="../auth/register.php"
                   class="btn btn-primary-custom">
                    Registrasi
                </a>

            </div>

        </div>

    </div>

</nav>


<!-- PAGE HEADER -->
<section class="page-header">

    <div class="container">

        <div class="breadcrumb-custom">

            <a href="index.php">
                Beranda
            </a>

            <span>/</span>

            <span>
                Kontak
            </span>

        </div>


        <div class="row align-items-center">

            <div class="col-lg-8">

                <span class="section-badge">

                    <i class="bi bi-chat-dots"></i>

                    Hubungi Kami

                </span>


                <h1 class="mt-3">

                    Kami siap membantu
                    <span>Anda.</span>

                </h1>


                <p>

                    Hubungi MEDICARE untuk mendapatkan informasi
                    mengenai layanan, pendaftaran dan pelayanan
                    rumah sakit.

                </p>

            </div>


            <div class="col-lg-4 text-lg-end mt-4 mt-lg-0">

                <div class="page-header-icon">

                    <i class="bi bi-headset"></i>

                </div>

            </div>

        </div>

    </div>

</section>


<!-- CONTACT -->
<section class="section-padding">

    <div class="container">

        <div class="row g-5">


            <!-- CONTACT INFO -->
            <div class="col-lg-5">

                <span class="section-badge">

                    <i class="bi bi-telephone"></i>

                    Informasi Kontak

                </span>


                <h2 class="section-title mt-3">

                    Jangan ragu untuk
                    menghubungi kami.

                </h2>


                <p class="section-description">

                    Tim MEDICARE siap membantu memberikan informasi
                    yang Anda butuhkan.

                </p>


                <div class="contact-info-list">


                    <div class="contact-info-item">

                        <div class="contact-icon">

                            <i class="bi bi-geo-alt-fill"></i>

                        </div>

                        <div>

                            <span>Alamat</span>

                            <strong>
                                Jakarta, Indonesia
                            </strong>

                        </div>

                    </div>


                    <div class="contact-info-item">

                        <div class="contact-icon">

                            <i class="bi bi-telephone-fill"></i>

                        </div>

                        <div>

                            <span>Telepon</span>

                            <strong>
                                (021) 1234-5678
                            </strong>

                        </div>

                    </div>


                    <div class="contact-info-item">

                        <div class="contact-icon">

                            <i class="bi bi-envelope-fill"></i>

                        </div>

                        <div>

                            <span>Email</span>

                            <strong>
                                info@medicarehospital.test
                            </strong>

                        </div>

                    </div>


                    <div class="contact-info-item">

                        <div class="contact-icon">

                            <i class="bi bi-clock-fill"></i>

                        </div>

                        <div>

                            <span>Jam Pelayanan</span>

                            <strong>
                                Senin - Sabtu, 08.00 - 20.00
                            </strong>

                        </div>

                    </div>

                </div>

            </div>


            <!-- CONTACT FORM -->
            <div class="col-lg-7">

                <div class="contact-form-card">

                    <div class="mb-4">

                        <h4>
                            Kirim Pesan
                        </h4>

                        <p>
                            Sampaikan pertanyaan atau pesan Anda
                            melalui formulir berikut.
                        </p>

                    </div>


                    <form action="#" method="POST">

                        <div class="row g-3">


                            <div class="col-md-6">

                                <label class="form-label">
                                    Nama Lengkap
                                </label>

                                <input
                                    type="text"
                                    name="name"
                                    class="form-control"
                                    placeholder="Masukkan nama"
                                    required
                                >

                            </div>


                            <div class="col-md-6">

                                <label class="form-label">
                                    Email
                                </label>

                                <input
                                    type="email"
                                    name="email"
                                    class="form-control"
                                    placeholder="nama@email.com"
                                    required
                                >

                            </div>


                            <div class="col-12">

                                <label class="form-label">
                                    Subjek
                                </label>

                                <input
                                    type="text"
                                    name="subject"
                                    class="form-control"
                                    placeholder="Subjek pesan"
                                    required
                                >

                            </div>


                            <div class="col-12">

                                <label class="form-label">
                                    Pesan
                                </label>

                                <textarea
                                    name="message"
                                    rows="5"
                                    class="form-control"
                                    placeholder="Tuliskan pesan Anda..."
                                    required
                                ></textarea>

                            </div>


                            <div class="col-12">

                                <button
                                    type="submit"
                                    class="btn btn-primary-custom">

                                    <i class="bi bi-send me-2"></i>

                                    Kirim Pesan

                                </button>

                            </div>

                        </div>

                    </form>

                </div>

            </div>

        </div>

    </div>

</section>


<!-- FAQ -->
<section class="section-padding bg-light-custom">

    <div class="container">

        <div class="text-center mb-5">

            <span class="section-badge">

                <i class="bi bi-question-circle"></i>

                FAQ

            </span>


            <h2 class="section-title mt-3">

                Pertanyaan yang sering ditanyakan

            </h2>


            <p class="section-description mx-auto">

                Beberapa pertanyaan umum mengenai pelayanan
                MEDICARE HOSPITAL.

            </p>

        </div>


        <div class="row justify-content-center">

            <div class="col-lg-9">


                <div class="accordion custom-accordion"
                     id="faqAccordion">


                    <!-- FAQ 1 -->
                    <div class="accordion-item">

                        <h2 class="accordion-header">

                            <button
                                class="accordion-button"
                                type="button"
                                data-bs-toggle="collapse"
                                data-bs-target="#faqOne">

                                Bagaimana cara melakukan pendaftaran?

                            </button>

                        </h2>


                        <div id="faqOne"
                             class="accordion-collapse collapse show"
                             data-bs-parent="#faqAccordion">

                            <div class="accordion-body">

                                Pasien dapat melakukan registrasi akun
                                terlebih dahulu. Setelah memiliki akun,
                                pasien dapat login kemudian memilih dokter,
                                poli dan jadwal pemeriksaan yang tersedia.

                            </div>

                        </div>

                    </div>


                    <!-- FAQ 2 -->
                    <div class="accordion-item">

                        <h2 class="accordion-header">

                            <button
                                class="accordion-button collapsed"
                                type="button"
                                data-bs-toggle="collapse"
                                data-bs-target="#faqTwo">

                                Apakah pasien harus memiliki akun?

                            </button>

                        </h2>


                        <div id="faqTwo"
                             class="accordion-collapse collapse"
                             data-bs-parent="#faqAccordion">

                            <div class="accordion-body">

                                Ya. Pasien perlu melakukan registrasi
                                terlebih dahulu agar dapat menggunakan
                                fitur pelayanan pasien.

                            </div>

                        </div>

                    </div>


                    <!-- FAQ 3 -->
                    <div class="accordion-item">

                        <h2 class="accordion-header">

                            <button
                                class="accordion-button collapsed"
                                type="button"
                                data-bs-toggle="collapse"
                                data-bs-target="#faqThree">

                                Bagaimana cara melihat jadwal dokter?

                            </button>

                        </h2>


                        <div id="faqThree"
                             class="accordion-collapse collapse"
                             data-bs-parent="#faqAccordion">

                            <div class="accordion-body">

                                Informasi jadwal dokter dapat dilihat
                                melalui menu Dokter dan fitur pencarian
                                jadwal yang tersedia pada sistem.

                            </div>

                        </div>

                    </div>


                    <!-- FAQ 4 -->
                    <div class="accordion-item">

                        <h2 class="accordion-header">

                            <button
                                class="accordion-button collapsed"
                                type="button"
                                data-bs-toggle="collapse"
                                data-bs-target="#faqFour">

                                Apakah resep dokter dapat dilihat melalui sistem?

                            </button>

                        </h2>


                        <div id="faqFour"
                             class="accordion-collapse collapse"
                             data-bs-parent="#faqAccordion">

                            <div class="accordion-body">

                                Ya. Setelah pemeriksaan selesai dan dokter
                                memberikan resep, informasi resep dapat
                                ditampilkan pada halaman pasien.

                            </div>

                        </div>

                    </div>


                    <!-- FAQ 5 -->
                    <div class="accordion-item">

                        <h2 class="accordion-header">

                            <button
                                class="accordion-button collapsed"
                                type="button"
                                data-bs-toggle="collapse"
                                data-bs-target="#faqFive">

                                Bagaimana dengan pembayaran?

                            </button>

                        </h2>


                        <div id="faqFive"
                             class="accordion-collapse collapse"
                             data-bs-parent="#faqAccordion">

                            <div class="accordion-body">

                                Pasien dapat melihat tagihan kemudian
                                melakukan pembayaran sesuai metode yang
                                tersedia. Pembayaran akan diverifikasi
                                oleh admin.

                            </div>

                        </div>

                    </div>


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

                <span class="section-badge">

                    <i class="bi bi-person-plus-fill"></i>

                    Pasien Baru?

                </span>


                <h2>

                    Daftar akun MEDICARE sekarang.

                </h2>


                <p>

                    Buat akun pasien untuk mulai menggunakan
                    layanan MEDICARE.

                </p>

            </div>


            <a href="../auth/register.php"
               class="btn btn-light-custom">

                Registrasi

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

                <a href="index.php"
                   class="footer-brand">

                    <i class="bi bi-heart-pulse-fill"></i>

                    MEDICARE HOSPITAL

                </a>

                <p>

                    Sistem informasi rumah sakit yang membantu
                    menghubungkan pasien dengan berbagai layanan kesehatan.

                </p>

            </div>


            <div class="col-6 col-lg-2">

                <h5>Menu</h5>

                <ul>

                    <li>
                        <a href="index.php">
                            Beranda
                        </a>
                    </li>

                    <li>
                        <a href="services.php">
                            Layanan
                        </a>
                    </li>

                    <li>
                        <a href="rooms.php">
                            Fasilitas
                        </a>
                    </li>

                    <li>
                        <a href="about.php">
                            Tentang
                        </a>
                    </li>

                </ul>

            </div>


            <div class="col-6 col-lg-2">

                <h5>Layanan</h5>

                <ul>

                    <li>
                        <a href="services.php">
                            Dokter
                        </a>
                    </li>

                    <li>
                        <a href="services.php">
                            Apotek
                        </a>
                    </li>

                    <li>
                        <a href="services.php">
                            Laboratorium
                        </a>
                    </li>

                    <li>
                        <a href="services.php">
                            Rawat Inap
                        </a>
                    </li>

                </ul>

            </div>


            <div class="col-lg-3">

                <h5>Kontak</h5>

                <p class="mb-2">

                    <i class="bi bi-geo-alt me-2"></i>

                    Jakarta, Indonesia

                </p>

                <p class="mb-2">

                    <i class="bi bi-telephone me-2"></i>

                    (021) 1234-5678

                </p>

                <p>

                    <i class="bi bi-envelope me-2"></i>

                    info@medicarehospital.test

                </p>

            </div>

        </div>


        <div class="footer-bottom">

            <span>
                © 2026 MEDICARE HOSPITAL
            </span>

            <span>
                Pemrograman Web 2
            </span>

        </div>

    </div>

</footer>


<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="../assets/js/script.js"></script>

</body>
</html>