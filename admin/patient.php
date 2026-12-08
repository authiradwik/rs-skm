
<?php
session_start();

require_once __DIR__ . "/../config/database.php";

/* =========================================
   CEK AKSES ADMIN
========================================= */
if (
    !isset($_SESSION['user_id'], $_SESSION['role']) ||
    $_SESSION['role'] !== 'admin'
) {
    header("Location: ../auth/login.php");
    exit;
}

/* =========================================
   TOKEN KEAMANAN FORM
========================================= */
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$message = "";
$error = "";

/* =========================================
   KELOLA AKUN DAN PENGHAPUSAN DATA PASIEN
========================================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';

    if (
        !is_string($token) ||
        !hash_equals($_SESSION['csrf_token'], $token)
    ) {
        $error = "Permintaan tidak valid. Muat ulang halaman.";
    } else {

        $action = $_POST['action'] ?? '';

        /*
         * HAPUS SELURUH DATA PASIEN
         * Proses dibungkus transaksi agar seluruh perubahan dibatalkan
         * jika salah satu query gagal.
         */
        if ($action === 'delete_all_patients') {
            $confirmation = trim($_POST['confirmation'] ?? '');

            if ($confirmation !== 'HAPUS SEMUA') {
                $error = "Ketik HAPUS SEMUA dengan benar untuk mengonfirmasi.";
            } else {
                try {
                    $conn->begin_transaction();

                    $queries = [
                        // Hapus pembayaran dan tagihan pasien.
                        "DELETE pay FROM payments pay
                         INNER JOIN bills b ON b.id = pay.bill_id
                         INNER JOIN patients p ON p.id = b.patient_id
                         INNER JOIN users u ON u.id = p.user_id
                         WHERE u.role = 'patient'",

                        "DELETE b FROM bills b
                         INNER JOIN patients p ON p.id = b.patient_id
                         INNER JOIN users u ON u.id = p.user_id
                         WHERE u.role = 'patient'",

                        // Hasil lab mempunyai relasi langsung ke pasien.
                        "DELETE lr FROM laboratory_results lr
                         INNER JOIN patients p ON p.id = lr.patient_id
                         INNER JOIN users u ON u.id = p.user_id
                         WHERE u.role = 'patient'",

                        // Detail resep terhapus melalui cascade dari prescriptions.
                        "DELETE pr FROM prescriptions pr
                         INNER JOIN patients p ON p.id = pr.patient_id
                         INNER JOIN users u ON u.id = p.user_id
                         WHERE u.role = 'patient'",

                        // Queue dan medical_records terhapus melalui cascade registrations.
                        "DELETE r FROM registrations r
                         INNER JOIN patients p ON p.id = r.patient_id
                         INNER JOIN users u ON u.id = p.user_id
                         WHERE u.role = 'patient'",

                        "DELETE p FROM patients p
                         INNER JOIN users u ON u.id = p.user_id
                         WHERE u.role = 'patient'",

                        // Hanya akun role patient; akun staf tetap aman.
                        "DELETE FROM users WHERE role = 'patient'"
                    ];

                    foreach ($queries as $sql) {
                        if (!$conn->query($sql)) {
                            throw new Exception("Query penghapusan gagal.");
                        }
                    }

                    $conn->commit();
                    $message = "Seluruh data pasien beserta akun, pendaftaran, antrean, rekam medis, resep, hasil laboratorium, tagihan, dan pembayaran berhasil dihapus.";
                } catch (Throwable $e) {
                    $conn->rollback();
                    $error = "Penghapusan dibatalkan. Tidak ada perubahan yang disimpan. Periksa relasi database atau backup database.";
                }
            }
        } else {
            $userId = filter_input(
                INPUT_POST,
                'user_id',
                FILTER_VALIDATE_INT
            );

            if (
                !$userId ||
                !in_array($action, ['activate', 'deactivate'], true)
            ) {
                $error = "Data permintaan tidak valid.";
            } else {
                $status = $action === 'activate' ? 'active' : 'inactive';

                /*
                 * UPDATE hanya akun dengan role patient.
                 * Akun admin, dokter, dan apoteker tidak terpengaruh.
                 */
                $stmt = $conn->prepare("
                    UPDATE users
                    SET status = ?
                    WHERE id = ?
                      AND role = 'patient'
                ");

                if (!$stmt) {
                    $error = "Gagal memproses permintaan.";
                } else {
                    $stmt->bind_param("si", $status, $userId);

                    if ($stmt->execute()) {
                        if ($stmt->affected_rows > 0) {
                            $message = $action === 'activate'
                                ? "Akun pasien berhasil diaktifkan kembali."
                                : "Akun pasien berhasil dinonaktifkan. Data medis tetap tersimpan.";
                        } else {
                            $check = $conn->prepare("
                                SELECT id
                                FROM users
                                WHERE id = ?
                                  AND role = 'patient'
                                LIMIT 1
                            ");

                            $check->bind_param("i", $userId);
                            $check->execute();
                            $exists = $check->get_result()->num_rows > 0;
                            $check->close();

                            if ($exists) {
                                $message = $action === 'activate'
                                    ? "Akun pasien sudah aktif."
                                    : "Akun pasien sudah nonaktif.";
                            } else {
                                $error = "Akun pasien tidak ditemukan.";
                            }
                        }
                    } else {
                        $error = "Status akun gagal diperbarui.";
                    }

                    $stmt->close();
                }
            }
        }
    }
}

/* =========================================
   PENCARIAN PASIEN
========================================= */
$search = trim($_GET['q'] ?? '');
$patients = [];

$sql = "
    SELECT
        p.id AS patient_id,
        p.user_id,
        p.medical_record_number,
        p.nik,
        p.patient_type,
        p.bpjs_number,
        p.name,
        p.gender,
        p.birth_date,
        p.phone,
        p.address,
        p.blood_type,
        u.username,
        u.email,
        u.status

    FROM patients p

    INNER JOIN users u
        ON u.id = p.user_id

    WHERE u.role = 'patient'
";

if ($search !== '') {
    $sql .= "
        AND (
            p.name LIKE ?
            OR p.nik LIKE ?
            OR p.medical_record_number LIKE ?
            OR u.username LIKE ?
        )
    ";
}

$sql .= " ORDER BY p.name ASC";

$stmt = $conn->prepare($sql);

if (!$stmt) {
    die("Gagal mengambil data pasien.");
}

if ($search !== '') {
    $keyword = "%" . $search . "%";

    $stmt->bind_param(
        "ssss",
        $keyword,
        $keyword,
        $keyword,
        $keyword
    );
}

$stmt->execute();

$result = $stmt->get_result();

while ($row = $result->fetch_assoc()) {
    $patients[] = $row;
}

$stmt->close();

/* =========================================
   FUNGSI KEAMANAN OUTPUT HTML
========================================= */
function e($value): string
{
    return htmlspecialchars(
        (string) ($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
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

    <title>Data Pasien - Admin RS SKM</title>

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
        rel="stylesheet"
    >

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css"
        rel="stylesheet"
    >

    <link
        href="../assets/css/style.css"
        rel="stylesheet"
    >

    <style>
        body {
            background: #f5fafb;
            color: #12343b;
        }

        .main-content {
            margin-left: 250px;
            min-height: 100vh;
        }

        .topbar {
            min-height: 75px;
            background: white;
            border-bottom: 1px solid #e8eeee;
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 0 30px;
        }

        .page-content {
            padding: 30px;
        }

        .page-title h2 {
            color: #12343b;
            font-weight: 750;
            margin-bottom: 5px;
        }

        .page-title p {
            color: #718589;
        }

        .patient-panel {
            background: white;
            border-radius: 18px;
            padding: 24px;
            box-shadow: 0 5px 25px rgba(0, 0, 0, .045);
        }

        .search-input {
            border-radius: 10px;
            padding: 11px 14px;
            border-color: #dce8ea;
        }

        .btn-skm {
            background: #087f8c;
            color: white;
            border: none;
            border-radius: 10px;
            padding: 11px 17px;
            font-weight: 600;
        }

        .btn-skm:hover {
            background: #05616b;
            color: white;
        }

        .table thead th {
            color: #61767a;
            font-size: 12px;
            text-transform: uppercase;
            white-space: nowrap;
            background: #f7fbfc;
        }

        .table td {
            vertical-align: middle;
        }

        .patient-name {
            color: #12343b;
            font-weight: 700;
        }

        .subtext {
            color: #7b8d91;
            font-size: 12px;
        }

        .status-pill {
            display: inline-block;
            border-radius: 999px;
            padding: 6px 11px;
            font-size: 12px;
            font-weight: 700;
        }

        .status-active {
            color: #157347;
            background: #dff5e9;
        }

        .status-inactive {
            color: #a52834;
            background: #fbe4e6;
        }

        .btn-action {
            border-radius: 8px;
            font-size: 13px;
            font-weight: 600;
            white-space: nowrap;
        }

        .modal-content {
            border: 0;
            border-radius: 18px;
        }

        @media (max-width: 991px) {
            .main-content {
                margin-left: 0;
            }

            .page-content {
                padding: 20px;
            }
        }

        @media (max-width: 575px) {
            .topbar {
                padding: 15px 20px;
            }

            .patient-panel {
                padding: 14px;
            }
        }
    </style>
</head>

<body>

<?php
/*
 * Menggunakan sidebar Admin yang sudah ada.
 * File sidebar tidak diubah.
 */
$activePage = "patients";

include __DIR__ . "/../includes/admin_sidebar.php";
?>

<main class="main-content">

    <!-- TOPBAR -->
    <div class="topbar">

        <strong>
            <i class="bi bi-people me-2"></i>
            Data Pasien
        </strong>

        <div class="d-flex align-items-center gap-2">
            <i class="bi bi-person-circle fs-4 text-secondary"></i>

            <span>
                <?= e($_SESSION['username'] ?? 'Admin') ?>
            </span>
        </div>

    </div>

    <div class="page-content">

        <!-- JUDUL -->
        <div class="page-title">

            <h2>Data Pasien</h2>

            <p>
                Kelola data pasien serta status akun pasien RS SKM.
            </p>

        </div>

        <!-- NOTIFIKASI -->
        <?php if ($message !== ''): ?>
            <div class="alert alert-success mt-3">
                <i class="bi bi-check-circle me-2"></i>
                <?= e($message) ?>
            </div>
        <?php endif; ?>

        <?php if ($error !== ''): ?>
            <div class="alert alert-danger mt-3">
                <i class="bi bi-exclamation-circle me-2"></i>
                <?= e($error) ?>
            </div>
        <?php endif; ?>

        <section class="patient-panel mt-4">

            <!-- PENCARIAN -->
            <form method="GET" class="row g-2 mb-4">

                <div class="col-md">

                    <input
                        type="search"
                        name="q"
                        class="form-control search-input"
                        value="<?= e($search) ?>"
                        placeholder="Cari nama, NIK, no. rekam medis, username..."
                    >

                </div>

                <div class="col-auto">

                    <button
                        type="submit"
                        class="btn btn-skm"
                    >
                        <i class="bi bi-search me-1"></i>
                        Cari
                    </button>

                    <?php if ($search !== ''): ?>
                        <a
                            href="patients.php"
                            class="btn btn-outline-secondary rounded-3"
                        >
                            Reset
                        </a>
                    <?php endif; ?>

                </div>

            </form>

            <div class="d-flex justify-content-between flex-wrap gap-2 mb-3">

                <span class="text-muted small">
                    Total hasil:
                    <strong><?= count($patients) ?></strong> pasien
                </span>

                <span class="text-muted small">
                    Menonaktifkan akun tidak menghapus riwayat medis.
                </span>

            </div>

            <!-- HAPUS SELURUH DATA PASIEN -->
            <div class="alert alert-warning border-warning-subtle d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-3">
                <div>
                    <strong><i class="bi bi-exclamation-triangle me-2"></i>Hapus seluruh data pasien</strong>
                    <div class="small mt-1">
                        Menghapus semua akun pasien dan data terkaitnya secara permanen.
                        Data admin, dokter, apoteker, obat, laboratorium, poli, jadwal, spesialisasi, dan kamar tetap dipertahankan.
                    </div>
                </div>
                <button type="button" class="btn btn-danger btn-action flex-shrink-0"
                    data-bs-toggle="modal" data-bs-target="#deleteAllPatientsModal">
                    <i class="bi bi-trash3 me-1"></i> Hapus Semua Pasien
                </button>
            </div>

            <!-- MODAL KONFIRMASI PENGHAPUSAN MASSAL -->
            <div class="modal fade" id="deleteAllPatientsModal" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <div class="modal-content">
                        <form method="POST" onsubmit="return confirm('PERINGATAN TERAKHIR: seluruh data pasien akan dihapus permanen. Lanjutkan?')">
                            <div class="modal-header bg-danger text-white">
                                <h5 class="modal-title">
                                    <i class="bi bi-exclamation-triangle me-2"></i>Konfirmasi Penghapusan
                                </h5>
                                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Tutup"></button>
                            </div>
                            <div class="modal-body">
                                <p class="fw-semibold">Apakah kamu yakin ingin menghapus SELURUH data pasien?</p>
                                <p class="small text-muted">
                                    Tindakan ini menghapus profil dan akun pasien, pendaftaran, antrean, rekam medis,
                                    resep, hasil laboratorium, tagihan, serta pembayaran. Tindakan ini tidak dapat dibatalkan.
                                </p>
                                <label for="deleteConfirmation" class="form-label">
                                    Ketik <strong>HAPUS SEMUA</strong> untuk melanjutkan:
                                </label>
                                <input type="text" class="form-control" id="deleteConfirmation"
                                    name="confirmation" autocomplete="off" required
                                    pattern="HAPUS SEMUA" title="Ketik tepat: HAPUS SEMUA"
                                    placeholder="HAPUS SEMUA">
                                <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                                <input type="hidden" name="action" value="delete_all_patients">
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
                                <button type="submit" class="btn btn-danger">
                                    <i class="bi bi-trash3 me-1"></i> Ya, Hapus Semua
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <!-- TABEL PASIEN -->
            <div class="table-responsive">

                <table class="table table-hover align-middle">

                    <thead>
                        <tr>
                            <th>Pasien</th>
                            <th>No. Rekam Medis</th>
                            <th>NIK</th>
                            <th>Jenis Pasien</th>
                            <th>Telepon</th>
                            <th>Status</th>
                            <th class="text-end">Aksi</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php if (empty($patients)): ?>

                        <tr>
                            <td colspan="7" class="text-center py-5 text-muted">
                                <i class="bi bi-person-x fs-2 d-block mb-2"></i>
                                Data pasien tidak ditemukan.
                            </td>
                        </tr>

                    <?php else: ?>

                        <?php foreach ($patients as $patient): ?>

                            <tr>

                                <td>
                                    <div class="patient-name">
                                        <?= e($patient['name']) ?>
                                    </div>

                                    <div class="subtext">
                                        @<?= e($patient['username']) ?>
                                    </div>

                                    <div class="subtext">
                                        <?= e($patient['email']) ?>
                                    </div>
                                </td>

                                <td>
                                    <?= e($patient['medical_record_number']) ?>
                                </td>

                                <td>
                                    <?= e($patient['nik']) ?>
                                </td>

                                <td>
                                    <?= e(strtoupper($patient['patient_type'])) ?>

                                    <?php if (!empty($patient['bpjs_number'])): ?>
                                        <div class="subtext">
                                            BPJS: <?= e($patient['bpjs_number']) ?>
                                        </div>
                                    <?php endif; ?>
                                </td>

                                <td>
                                    <?= e($patient['phone']) ?>
                                </td>

                                <td>

                                    <?php if ($patient['status'] === 'active'): ?>

                                        <span class="status-pill status-active">
                                            <i class="bi bi-check-circle me-1"></i>
                                            Aktif
                                        </span>

                                    <?php else: ?>

                                        <span class="status-pill status-inactive">
                                            <i class="bi bi-lock me-1"></i>
                                            Nonaktif
                                        </span>

                                    <?php endif; ?>

                                </td>

                                <td class="text-end">

                                    <!-- DETAIL -->
                                    <button
                                        type="button"
                                        class="btn btn-outline-primary btn-action mb-1"
                                        data-bs-toggle="modal"
                                        data-bs-target="#detail<?= (int)$patient['patient_id'] ?>"
                                    >
                                        <i class="bi bi-eye me-1"></i>
                                        Detail
                                    </button>

                                    <!-- AKTIF / NONAKTIF -->
                                    <form
                                        method="POST"
                                        class="d-inline"
                                        onsubmit="return confirm(this.dataset.confirm)"
                                        data-confirm="<?= $patient['status'] === 'active'
                                            ? 'Nonaktifkan akun pasien ini? Riwayat medis tetap disimpan.'
                                            : 'Aktifkan kembali akun pasien ini?' ?>"
                                    >

                                        <input
                                            type="hidden"
                                            name="csrf_token"
                                            value="<?= e($_SESSION['csrf_token']) ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="user_id"
                                            value="<?= (int)$patient['user_id'] ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="action"
                                            value="<?= $patient['status'] === 'active'
                                                ? 'deactivate'
                                                : 'activate' ?>"
                                        >

                                        <?php if ($patient['status'] === 'active'): ?>

                                            <button
                                                type="submit"
                                                class="btn btn-outline-danger btn-action mb-1"
                                            >
                                                <i class="bi bi-person-lock me-1"></i>
                                                Nonaktifkan
                                            </button>

                                        <?php else: ?>

                                            <button
                                                type="submit"
                                                class="btn btn-outline-success btn-action mb-1"
                                            >
                                                <i class="bi bi-person-check me-1"></i>
                                                Aktifkan
                                            </button>

                                        <?php endif; ?>

                                    </form>

                                </td>

                            </tr>

                            <!-- MODAL DETAIL -->
                            <div
                                class="modal fade"
                                id="detail<?= (int)$patient['patient_id'] ?>"
                                tabindex="-1"
                                aria-hidden="true"
                            >

                                <div class="modal-dialog modal-dialog-centered">

                                    <div class="modal-content">

                                        <div class="modal-header">

                                            <h5 class="modal-title">
                                                <i class="bi bi-person-vcard me-2"></i>
                                                Detail Pasien
                                            </h5>

                                            <button
                                                type="button"
                                                class="btn-close"
                                                data-bs-dismiss="modal"
                                                aria-label="Tutup"
                                            ></button>

                                        </div>

                                        <div class="modal-body">

                                            <dl class="row mb-0">

                                                <dt class="col-5">Nama</dt>
                                                <dd class="col-7">
                                                    <?= e($patient['name']) ?>
                                                </dd>

                                                <dt class="col-5">No. Rekam Medis</dt>
                                                <dd class="col-7">
                                                    <?= e($patient['medical_record_number']) ?>
                                                </dd>

                                                <dt class="col-5">NIK</dt>
                                                <dd class="col-7">
                                                    <?= e($patient['nik']) ?>
                                                </dd>

                                                <dt class="col-5">Jenis Pasien</dt>
                                                <dd class="col-7">
                                                    <?= e($patient['patient_type']) ?>
                                                </dd>

                                                <dt class="col-5">Nomor BPJS</dt>
                                                <dd class="col-7">
                                                    <?= e($patient['bpjs_number'] ?: '-') ?>
                                                </dd>

                                                <dt class="col-5">Jenis Kelamin</dt>
                                                <dd class="col-7">
                                                    <?= e($patient['gender']) ?>
                                                </dd>

                                                <dt class="col-5">Tanggal Lahir</dt>
                                                <dd class="col-7">
                                                    <?= e($patient['birth_date']) ?>
                                                </dd>

                                                <dt class="col-5">Telepon</dt>
                                                <dd class="col-7">
                                                    <?= e($patient['phone']) ?>
                                                </dd>

                                                <dt class="col-5">Golongan Darah</dt>
                                                <dd class="col-7">
                                                    <?= e($patient['blood_type'] ?: '-') ?>
                                                </dd>

                                                <dt class="col-5">Email</dt>
                                                <dd class="col-7">
                                                    <?= e($patient['email']) ?>
                                                </dd>

                                                <dt class="col-5">Alamat</dt>
                                                <dd class="col-7">
                                                    <?= nl2br(e($patient['address'])) ?>
                                                </dd>

                                            </dl>

                                        </div>

                                    </div>

                                </div>

                            </div>

                        <?php endforeach; ?>

                    <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </section>

    </div>

</main>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

</body>
</html>