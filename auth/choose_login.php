<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pilih Login - RS SKM</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root { --primary:#087f8c; --dark:#12343b; --muted:#647b80; }
        * { box-sizing:border-box; }
        body { min-height:100vh; margin:0; display:flex; align-items:center; justify-content:center;
            padding:28px 16px; font-family:'Inter',sans-serif; color:var(--dark);
            background:linear-gradient(135deg,#f4fbfc,#e8f8f7 55%,#f8fcfd); }
        .wrap { width:100%; max-width:960px; }
        .back { display:inline-flex; gap:8px; align-items:center; color:var(--primary);
            text-decoration:none; font-weight:600; margin-bottom:20px; }
        .panel { overflow:hidden; background:#fff; border-radius:25px;
            box-shadow:0 18px 55px rgba(18,52,59,.10); }
        .intro { height:100%; padding:48px 38px; color:#fff;
            background:linear-gradient(145deg,#087f8c,#05616b); display:flex; flex-direction:column; justify-content:center; }
        .logo { width:58px; height:58px; display:grid; place-items:center; border-radius:17px;
            background:#ffffff2b; font-size:27px; margin-bottom:24px; }
        .intro h1 { font-size:clamp(28px,4vw,38px); font-weight:800; line-height:1.2; }
        .intro p { color:#ffffffd9; line-height:1.8; }
        .choices { padding:46px 42px; }
        .eyebrow { color:var(--primary); font-size:12px; font-weight:800; letter-spacing:1.5px; }
        .choices h2 { font-size:27px; font-weight:800; margin:8px 0; }
        .subtitle { color:var(--muted); margin-bottom:25px; }
        .choice { display:flex; align-items:center; gap:16px; padding:18px; border:1px solid #e2eef0;
            border-radius:17px; color:var(--dark); text-decoration:none; margin-top:14px; transition:.2s; }
        .choice:hover { border-color:var(--primary); transform:translateY(-2px);
            box-shadow:0 10px 25px #087f8c17; color:var(--dark); }
        .choice-icon { flex:0 0 50px; width:50px; height:50px; display:grid; place-items:center;
            border-radius:14px; background:#e8f8f9; color:var(--primary); font-size:23px; }
        .choice strong { display:block; margin-bottom:4px; }
        .choice small { color:var(--muted); line-height:1.5; }
        .arrow { margin-left:auto; color:var(--primary); font-size:20px; }
        .register { text-align:center; margin-top:25px; color:var(--muted); font-size:14px; }
        .register a { color:var(--primary); font-weight:700; text-decoration:none; }
        @media(max-width:767px) { .intro { padding:30px; } .choices { padding:32px 24px; } }
    </style>
</head>
<body>
<main class="wrap">
    <a class="back" href="../public/index.php"><i class="bi bi-arrow-left"></i> Kembali ke Beranda</a>
    <div class="panel">
        <div class="row g-0">
            <div class="col-md-5">
                <section class="intro">
                    <div class="logo"><i class="bi bi-heart-pulse-fill"></i></div>
                    <div class="small fw-bold mb-2" style="letter-spacing:2px;">RS SKM HOSPITAL</div>
                    <h1>Selamat Datang di RS SKM</h1>
                    <p class="mb-0">Sentra Kesehatan Masyarakat. Silakan pilih jenis akun untuk melanjutkan ke layanan rumah sakit.</p>
                </section>
            </div>
            <div class="col-md-7">
                <section class="choices">
                    <div class="eyebrow">AKSES SISTEM</div>
                    <h2>Masuk ke Akun Anda</h2>
                    <p class="subtitle">Pilih sesuai jenis akun yang Anda gunakan.</p>
                    <a class="choice" href="login.php">
                        <span class="choice-icon"><i class="bi bi-person-heart"></i></span>
                        <span><strong>Login Pasien</strong><small>Untuk pasien yang sudah memiliki akun RS SKM.</small></span>
                        <i class="bi bi-chevron-right arrow"></i>
                    </a>
                    <a class="choice" href="staff_login.php">
                        <span class="choice-icon"><i class="bi bi-shield-lock"></i></span>
                        <span><strong>Login Petugas</strong><small>Untuk admin, dokter, dan apoteker RS SKM.</small></span>
                        <i class="bi bi-chevron-right arrow"></i>
                    </a>
                    <div class="register">Belum memiliki akun pasien? <a href="register.php">Daftar Akun Pasien</a></div>
                </section>
            </div>
        </div>
    </div>
</main>
</body>
</html>
