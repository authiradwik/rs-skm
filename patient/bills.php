<?php
session_name('RSKM_PATIENT_SESSION');
session_start();

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

requireLogin();
requireRole('patient');

$patient_id = $_SESSION['patient_id'] ?? 0;

if (!$patient_id) {
    die("Data pasien tidak ditemukan.");
}

$message = "";
$message_type = "success";


/* =====================================================
   PROSES PEMBAYARAN
===================================================== */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $bill_id = isset($_POST['bill_id']) ? (int) $_POST['bill_id'] : 0;
    $payment_method = trim($_POST['payment_method'] ?? '');

    $allowed_methods = [
        'Transfer Bank',
        'E-Wallet',
        'Tunai'
    ];

    if ($bill_id <= 0) {

        $message = "Tagihan tidak valid.";
        $message_type = "danger";

    } elseif (!in_array($payment_method, $allowed_methods, true)) {

        $message = "Metode pembayaran tidak valid.";
        $message_type = "danger";

    } else {

        /*
         * Pastikan tagihan memang milik pasien
         * dan masih belum lunas.
         */
        $stmt = $conn->prepare("
            SELECT
                id,
                bill_number,
                total,
                status
            FROM bills
            WHERE id = ?
            AND patient_id = ?
            LIMIT 1
        ");

        $stmt->bind_param("ii", $bill_id, $patient_id);
        $stmt->execute();

        $bill_result = $stmt->get_result();
        $bill = $bill_result->fetch_assoc();

        $stmt->close();


        if (!$bill) {

            $message = "Tagihan tidak ditemukan.";
            $message_type = "danger";

        } elseif ($bill['status'] === 'paid') {

            $message = "Tagihan ini sudah dibayar.";
            $message_type = "warning";

        } else {

            $proof_name = null;

            if (
                $payment_method !== 'Tunai' &&
                (!isset($_FILES['proof']) || $_FILES['proof']['error'] === UPLOAD_ERR_NO_FILE)
            ) {
                $message = 'Bukti pembayaran wajib diunggah untuk Transfer Bank atau E-Wallet.';
                $message_type = 'danger';
            }

            /*
             * Upload bukti pembayaran jika ada.
             */
            if (
                $message === '' &&
                isset($_FILES['proof']) &&
                $_FILES['proof']['error'] !== UPLOAD_ERR_NO_FILE
            ) {

                if ($_FILES['proof']['error'] !== UPLOAD_ERR_OK) {

                    $message = "Upload bukti pembayaran gagal.";
                    $message_type = "danger";

                } else {

                    $allowed_extensions = [
                        'jpg',
                        'jpeg',
                        'png',
                        'webp'
                    ];

                    $file_name = $_FILES['proof']['name'];
                    $tmp_name = $_FILES['proof']['tmp_name'];
                    $file_size = $_FILES['proof']['size'];

                    $extension = strtolower(
                        pathinfo($file_name, PATHINFO_EXTENSION)
                    );

                    /*
                     * Maksimal 2 MB
                     */
                    if ($file_size > 2 * 1024 * 1024) {

                        $message = "Ukuran bukti pembayaran maksimal 2 MB.";
                        $message_type = "danger";

                    } elseif (!in_array($extension, $allowed_extensions, true)) {

                        $message = "Format bukti harus JPG, JPEG, PNG, atau WEBP.";
                        $message_type = "danger";

                    } else {

                        /*
                         * Nama file dibuat unik.
                         */
                        $proof_name =
                            'payment_' .
                            $bill_id . '_' .
                            time() . '_' .
                            bin2hex(random_bytes(4)) .
                            '.' .
                            $extension;

                        $upload_dir =
                            __DIR__ . "/../assets/uploads/payments/";

                        if (!is_dir($upload_dir)) {
                            mkdir($upload_dir, 0777, true);
                        }

                        $upload_path =
                            $upload_dir . $proof_name;

                        if (!move_uploaded_file(
                            $tmp_name,
                            $upload_path
                        )) {

                            $message =
                                "Bukti pembayaran gagal disimpan.";

                            $message_type = "danger";

                            $proof_name = null;
                        }
                    }
                }
            }


            /*
             * Jika tidak ada error upload,
             * simpan pembayaran.
             */
            if ($message === "") {

                $conn->begin_transaction();

                try {

                    /*
                     * Cek apakah sudah ada pembayaran aktif.
                     */
                    $stmt = $conn->prepare("
                        SELECT id
                        FROM payments
                        WHERE bill_id = ?
                        AND status IN ('pending', 'verified')
                        ORDER BY id DESC
                        LIMIT 1
                    ");

                    $stmt->bind_param("i", $bill_id);
                    $stmt->execute();

                    $existing_result = $stmt->get_result();
                    $existing_payment = $existing_result->fetch_assoc();

                    $stmt->close();


                    if ($existing_payment) {

                        throw new Exception(
                            "Pembayaran untuk tagihan ini sudah diajukan."
                        );
                    }


                    /*
                     * Masukkan pembayaran.
                     */
                    $amount = (float) $bill['total'];

                    $stmt = $conn->prepare("
                        INSERT INTO payments
                        (
                            bill_id,
                            payment_method,
                            amount,
                            proof,
                            status,
                            payment_date
                        )
                        VALUES
                        (
                            ?,
                            ?,
                            ?,
                            ?,
                            'pending',
                            NOW()
                        )
                    ");

                    $stmt->bind_param(
                        "isds",
                        $bill_id,
                        $payment_method,
                        $amount,
                        $proof_name
                    );

                    if (!$stmt->execute()) {
                        throw new Exception(
                            "Pembayaran gagal disimpan."
                        );
                    }

                    $stmt->close();


                    /*
                     * Status tagihan menjadi pending.
                     */
                    $stmt = $conn->prepare("
                        UPDATE bills
                        SET status = 'pending',
                            updated_at = NOW()
                        WHERE id = ?
                        AND patient_id = ?
                    ");

                    $stmt->bind_param(
                        "ii",
                        $bill_id,
                        $patient_id
                    );

                    if (!$stmt->execute()) {
                        throw new Exception(
                            "Status tagihan gagal diperbarui."
                        );
                    }

                    $stmt->close();


                    $conn->commit();

                    $message =
                        "Pembayaran berhasil diajukan. " .
                        "Silakan menunggu verifikasi admin.";

                    $message_type = "success";

                } catch (Exception $e) {

                    $conn->rollback();

                    /*
                     * Jika transaksi gagal dan file sudah terupload,
                     * hapus file tersebut agar tidak menjadi file yatim.
                     */
                    if ($proof_name) {

                        $uploaded_file =
                            __DIR__ .
                            "/../assets/uploads/payments/" .
                            $proof_name;

                        if (file_exists($uploaded_file)) {
                            unlink($uploaded_file);
                        }
                    }

                    $message = $e->getMessage();
                    $message_type = "danger";
                }
            }
        }
    }
}


/* =====================================================
   DATA TAGIHAN
===================================================== */

$stmt = $conn->prepare("
    SELECT
        b.id,
        b.bill_number,
        b.registration_id,
        b.consultation_fee,
        b.medicine_fee,
        b.laboratory_fee,
        b.room_fee,
        b.total,
        b.status,
        b.created_at,
        b.updated_at,

        r.registration_number,

        d.name AS doctor_name,

        p.name AS polyclinic_name

    FROM bills b

    LEFT JOIN registrations r
        ON r.id = b.registration_id

    LEFT JOIN doctors d
        ON d.id = r.doctor_id

    LEFT JOIN polyclinics p
        ON p.id = r.polyclinic_id

    WHERE b.patient_id = ?

    ORDER BY b.created_at DESC, b.id DESC
");

$stmt->bind_param("i", $patient_id);
$stmt->execute();

$bill_result = $stmt->get_result();

$bills = [];

while ($row = $bill_result->fetch_assoc()) {
    $bills[] = $row;
}

$stmt->close();


/* =====================================================
   SURAT DOKTER YANG SUDAH DISETUJUI
===================================================== */

$doctor_certificates = [];

$stmt = $conn->prepare("
    SELECT
        mr.id AS medical_record_id,
        mr.diagnosis,
        mr.rest_days,
        mr.rest_start_date,
        mr.rest_end_date,
        mr.certificate_approved_at,
        mr.care_type,
        r.registration_number,
        r.registration_date,
        p.name AS patient_name,
        p.medical_record_number,
        d.name AS doctor_name,
        d.sip_number,
        pc.name AS polyclinic_name
    FROM medical_records mr
    INNER JOIN registrations r
        ON r.id = mr.registration_id
    INNER JOIN patients p
        ON p.id = mr.patient_id
    LEFT JOIN doctors d
        ON d.id = mr.doctor_id
    LEFT JOIN polyclinics pc
        ON pc.id = r.polyclinic_id
    WHERE mr.patient_id = ?
      AND mr.certificate_approved_at IS NOT NULL
      AND mr.rest_days > 0
    ORDER BY mr.certificate_approved_at DESC, mr.id DESC
");

$stmt->bind_param("i", $patient_id);
$stmt->execute();
$certificate_result = $stmt->get_result();

while ($row = $certificate_result->fetch_assoc()) {
    $doctor_certificates[] = $row;
}

$stmt->close();


/* =====================================================
   DATA PEMBAYARAN
===================================================== */

$payments = [];

if (!empty($bills)) {

    $bill_ids = array_column($bills, 'id');

    $placeholders = implode(
        ',',
        array_fill(0, count($bill_ids), '?')
    );

    $types = str_repeat('i', count($bill_ids));

    $sql = "
        SELECT
            id,
            bill_id,
            payment_method,
            amount,
            proof,
            status,
            payment_date,
            created_at

        FROM payments

        WHERE bill_id IN ($placeholders)

        ORDER BY id DESC
    ";

    $stmt = $conn->prepare($sql);

    $stmt->bind_param(
        $types,
        ...$bill_ids
    );

    $stmt->execute();

    $payment_result = $stmt->get_result();

    while ($row = $payment_result->fetch_assoc()) {

        /*
         * Ambil pembayaran terbaru
         * untuk setiap tagihan.
         */
        if (!isset($payments[$row['bill_id']])) {
            $payments[$row['bill_id']] = $row;
        }
    }

    $stmt->close();
}


/* =====================================================
   HELPER
===================================================== */

function rupiah($number)
{
    return 'Rp ' . number_format(
        (float) $number,
        0,
        ',',
        '.'
    );
}


function tanggalIndonesia($date)
{
    if (!$date) {
        return '-';
    }

    return date('d/m/Y H:i', strtotime($date));
}


function billStatus($status)
{
    switch ($status) {

        case 'unpaid':
            return [
                'Belum Dibayar',
                'danger'
            ];

        case 'pending':
            return [
                'Menunggu Verifikasi',
                'warning'
            ];

        case 'paid':
            return [
                'Lunas',
                'success'
            ];

        case 'cancelled':
            return [
                'Dibatalkan',
                'secondary'
            ];

        default:
            return [
                ucfirst($status),
                'secondary'
            ];
    }
}


function paymentStatus($status)
{
    switch ($status) {

        case 'pending':
            return [
                'Menunggu Verifikasi',
                'warning'
            ];

        case 'verified':
            return [
                'Terverifikasi',
                'success'
            ];

        case 'rejected':
            return [
                'Ditolak',
                'danger'
            ];

        default:
            return [
                ucfirst($status),
                'secondary'
            ];
    }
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

    <title>
        Tagihan & Pembayaran - Medicare Hospital
    </title>

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
        rel="stylesheet"
    >

    <!-- Bootstrap Icons untuk ikon sidebar pasien -->
    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css"
        rel="stylesheet"
    >

    <style>

        body {
            background: #f5f8fa;
            font-family: Arial, sans-serif;
        }

        .content {
            margin-left: 242px;
            padding: 30px;
        }

        .page-title {
            color: #134e4a;
            font-weight: bold;
        }

        .card {
            border: none;
            border-radius: 15px;
            box-shadow: 0 3px 15px rgba(0,0,0,.06);
        }

        .bill-card {
            transition: .2s;
        }

        .bill-card:hover {
            transform: translateY(-2px);
        }

        .bill-number {
            font-weight: bold;
            color: #134e4a;
        }

        .amount {
            font-size: 22px;
            font-weight: bold;
            color: #0f766e;
        }

        .label {
            color: #6b7280;
            font-size: 13px;
        }

        .value {
            font-weight: 600;
        }

        .summary-box {
            background: #f0fdfa;
            border-radius: 12px;
            padding: 15px;
        }

        .receipt-box {
            border: 1px dashed #9ca3af;
            border-radius: 12px;
            padding: 20px;
            background: white;
        }

        .empty-state {
            padding: 60px 20px;
            text-align: center;
        }
        @media (max-width: 768px) {
            .content {
                margin-left: 0;
                padding: 20px;
            }
        }

        @media print {

            body {
                background: white;
            }

            .sidebar,
            .no-print {
                display: none !important;
            }

            .content {
                margin-left: 0;
                padding: 0;
            }

            .card {
                box-shadow: none;
                border: 1px solid #ddd;
            }

        }

    </style>

</head>

<body>


<!-- SIDEBAR PATIENT: shared sidebar used by patient dashboard -->
<?php
$activePage = "bills";
include __DIR__ . "/../includes/patient_sidebar.php";
?>

<!-- CONTENT -->

<div class="content">

    <div class="mb-4">

        <h2 class="page-title mb-1">
            Tagihan & Pembayaran
        </h2>

        <p class="text-muted mb-0">
            Lihat tagihan, lakukan pembayaran, dan cetak bukti pembayaran.
        </p>

    </div>


    <?php if ($message !== ""): ?>

        <div class="alert alert-<?= $message_type ?> alert-dismissible fade show">

            <?= htmlspecialchars($message) ?>

            <button
                type="button"
                class="btn-close"
                data-bs-dismiss="alert">
            </button>

        </div>

    <?php endif; ?>


    <!-- SURAT DOKTER -->
    <div class="card mb-4">
        <div class="card-body p-4">
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
                <div>
                    <h5 class="fw-bold mb-1"><i class="bi bi-file-earmark-medical text-primary"></i> Surat Dokter</h5>
                    <p class="text-muted mb-0">Surat istirahat yang sudah disahkan dokter dapat dicetak di sini.</p>
                </div>
            </div>

            <?php if (empty($doctor_certificates)): ?>
                <div class="text-center py-4">
                    <i class="bi bi-file-earmark-text text-muted" style="font-size: 2rem;"></i>
                    <p class="text-muted mt-2 mb-0">Belum ada surat dokter yang disahkan.</p>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Tanggal Pemeriksaan</th>
                                <th>Dokter</th>
                                <th>Diagnosis</th>
                                <th>Lama Istirahat</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($doctor_certificates as $certificate): ?>
                            <tr>
                                <td><?= htmlspecialchars(date('d/m/Y', strtotime($certificate['registration_date']))) ?></td>
                                <td><?= htmlspecialchars($certificate['doctor_name'] ?? '-') ?></td>
                                <td><?= htmlspecialchars($certificate['diagnosis'] ?? '-') ?></td>
                                <td><?= (int) $certificate['rest_days'] ?> hari</td>
                                <td>
                                    <button
                                        type="button"
                                        class="btn btn-sm btn-outline-primary no-print"
                                        onclick="printDoctorCertificate(<?= (int) $certificate['medical_record_id'] ?>)">
                                        <i class="bi bi-printer"></i> Cetak Surat Dokter
                                    </button>
                                </td>
                            </tr>

                            <tr class="d-none">
                                <td colspan="5">
                                    <div id="doctor-certificate-<?= (int) $certificate['medical_record_id'] ?>">
                                        <div class="print-document">
                                            <header>
                                                <h2>RS SKM</h2>
                                                <p>Sentra Kesehatan Masyarakat</p>
                                                <h3>SURAT KETERANGAN ISTIRAHAT</h3>
                                            </header>
                                            <hr>
                                            <p>Yang bertanda tangan di bawah ini, dokter RS SKM, menerangkan bahwa:</p>
                                            <table>
                                                <tr><td>Nama Pasien</td><td><?= htmlspecialchars($certificate['patient_name']) ?></td></tr>
                                                <tr><td>Nomor Rekam Medis</td><td><?= htmlspecialchars($certificate['medical_record_number'] ?? '-') ?></td></tr>
                                                <tr><td>Nomor Pendaftaran</td><td><?= htmlspecialchars($certificate['registration_number'] ?? '-') ?></td></tr>
                                                <tr><td>Diagnosis</td><td><?= htmlspecialchars($certificate['diagnosis'] ?? '-') ?></td></tr>
                                            </table>
                                            <p>Pasien tersebut memerlukan istirahat selama <strong><?= (int) $certificate['rest_days'] ?> hari</strong>, terhitung sejak tanggal
                                                <strong><?= !empty($certificate['rest_start_date']) ? htmlspecialchars(date('d/m/Y', strtotime($certificate['rest_start_date']))) : '-' ?></strong>
                                                sampai dengan
                                                <strong><?= !empty($certificate['rest_end_date']) ? htmlspecialchars(date('d/m/Y', strtotime($certificate['rest_end_date']))) : '-' ?></strong>.
                                            </p>
                                            <p>Demikian surat keterangan ini dibuat agar dapat dipergunakan sebagaimana mestinya.</p>
                                            <div class="signature">
                                                <p><?= htmlspecialchars(date('d F Y', strtotime($certificate['certificate_approved_at']))) ?></p>
                                                <p>Dokter Pemeriksa,</p>
                                                <div class="signature-mark">
                                                    <div class="hospital-stamp" aria-label="Logo RS SKM">
                                                        <span class="stamp-ring">
                                                            <span class="stamp-symbol">+</span>
                                                            <span class="stamp-name">RS SKM</span>
                                                            <span class="stamp-tagline">SENTRA KESEHATAN MASYARAKAT</span>
                                                        </span>
                                                    </div>
                                                </div>
                                                <strong><?= htmlspecialchars($certificate['doctor_name'] ?? '-') ?></strong><br>
                                                <span>SIP: <?= htmlspecialchars($certificate['sip_number'] ?? '-') ?></span>
                                            </div>
                                            <footer>RS SKM — Sentra Kesehatan Masyarakat</footer>
                                        </div>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>


    <!-- DAFTAR TAGIHAN -->

    <div class="card">

        <div class="card-body p-4">

            <h5 class="fw-bold mb-4">
                Daftar Tagihan
            </h5>


            <?php if (empty($bills)): ?>

                <div class="empty-state">

                    <h5>
                        Belum Ada Tagihan
                    </h5>

                    <p class="text-muted">
                        Tagihan Anda akan muncul setelah
                        administrasi rumah sakit membuat tagihan.
                    </p>

                </div>

            <?php else: ?>


                <?php foreach ($bills as $bill): ?>

                    <?php

                    [$bill_status_text, $bill_status_color]
                        = billStatus($bill['status']);

                    $payment =
                        $payments[$bill['id']]
                        ?? null;

                    ?>

                    <div class="card bill-card border mb-4">

                        <div class="card-body p-4">

                            <!-- HEADER -->

                            <div class="d-flex justify-content-between
                                        align-items-start flex-wrap gap-2">

                                <div>

                                    <div class="label">
                                        Nomor Tagihan
                                    </div>

                                    <div class="bill-number">

                                        <?= htmlspecialchars(
                                            $bill['bill_number']
                                        ) ?>

                                    </div>

                                    <?php if (!empty($bill['registration_number'])): ?>

                                        <small class="text-muted">

                                            No. Pendaftaran:
                                            <?= htmlspecialchars(
                                                $bill['registration_number']
                                            ) ?>

                                        </small>

                                    <?php endif; ?>

                                </div>


                                <span class="badge bg-<?= $bill_status_color ?>">

                                    <?= $bill_status_text ?>

                                </span>

                            </div>


                            <hr>


                            <!-- DETAIL TAGIHAN -->

                            <div class="row g-3">

                                <div class="col-md-6">

                                    <div class="summary-box">

                                        <div class="label">
                                            Dokter
                                        </div>

                                        <div class="value">

                                            <?= htmlspecialchars(
                                                $bill['doctor_name'] ?? '-'
                                            ) ?>

                                        </div>


                                        <div class="label mt-3">
                                            Poliklinik
                                        </div>

                                        <div class="value">

                                            <?= htmlspecialchars(
                                                $bill['polyclinic_name'] ?? '-'
                                            ) ?>

                                        </div>

                                    </div>

                                </div>


                                <div class="col-md-6">

                                    <div class="summary-box">

                                        <div class="d-flex
                                                    justify-content-between
                                                    mb-2">

                                            <span>
                                                Konsultasi
                                            </span>

                                            <span>
                                                <?= rupiah(
                                                    $bill['consultation_fee']
                                                ) ?>
                                            </span>

                                        </div>


                                        <div class="d-flex
                                                    justify-content-between
                                                    mb-2">

                                            <span>
                                                Obat
                                            </span>

                                            <span>
                                                <?= rupiah(
                                                    $bill['medicine_fee']
                                                ) ?>
                                            </span>

                                        </div>


                                        <div class="d-flex
                                                    justify-content-between
                                                    mb-2">

                                            <span>
                                                Laboratorium
                                            </span>

                                            <span>
                                                <?= rupiah(
                                                    $bill['laboratory_fee']
                                                ) ?>
                                            </span>

                                        </div>


                                        <div class="d-flex
                                                    justify-content-between
                                                    mb-2">

                                            <span>
                                                Kamar
                                            </span>

                                            <span>
                                                <?= rupiah(
                                                    $bill['room_fee']
                                                ) ?>
                                            </span>

                                        </div>


                                        <hr>


                                        <div class="d-flex
                                                    justify-content-between
                                                    align-items-center">

                                            <strong>
                                                Total
                                            </strong>

                                            <span class="amount">

                                                <?= rupiah(
                                                    $bill['total']
                                                ) ?>

                                            </span>

                                        </div>

                                    </div>

                                </div>

                            </div>


                            <!-- PEMBAYARAN SUDAH ADA -->

                            <?php if ($payment): ?>

                                <div class="mt-4">

                                    <h6 class="fw-bold">
                                        Pembayaran
                                    </h6>

                                    <?php
                                    [
                                        $payment_status_text,
                                        $payment_status_color
                                    ] = paymentStatus(
                                        $payment['status']
                                    );
                                    ?>

                                    <div class="receipt-box">

                                        <div class="row g-3">

                                            <div class="col-md-4">

                                                <div class="label">
                                                    Metode
                                                </div>

                                                <div class="value">

                                                    <?= htmlspecialchars(
                                                        $payment['payment_method']
                                                    ) ?>

                                                </div>

                                            </div>


                                            <div class="col-md-4">

                                                <div class="label">
                                                    Jumlah
                                                </div>

                                                <div class="value">

                                                    <?= rupiah(
                                                        $payment['amount']
                                                    ) ?>

                                                </div>

                                            </div>


                                            <div class="col-md-4">

                                                <div class="label">
                                                    Status
                                                </div>

                                                <span
                                                    class="badge bg-<?= $payment_status_color ?>"
                                                >

                                                    <?= $payment_status_text ?>

                                                </span>

                                            </div>


                                            <div class="col-md-6">

                                                <div class="label">
                                                    Tanggal Pembayaran
                                                </div>

                                                <div class="value">

                                                    <?= tanggalIndonesia(
                                                        $payment['payment_date']
                                                    ) ?>

                                                </div>

                                            </div>


                                            <?php if (!empty($payment['proof'])): ?>

                                                <div class="col-md-6">

                                                    <div class="label">
                                                        Bukti Pembayaran
                                                    </div>

                                                    <a
                                                        href="../assets/uploads/payments/<?= htmlspecialchars($payment['proof']) ?>"
                                                        target="_blank"
                                                        class="btn btn-sm btn-outline-primary"
                                                    >
                                                        Lihat Bukti
                                                    </a>

                                                </div>

                                            <?php endif; ?>

                                        </div>


                                        <?php if ($payment['status'] === 'verified'): ?>

                                            <hr>

                                            <div class="d-flex
                                                        justify-content-between
                                                        align-items-center
                                                        flex-wrap gap-2">

                                                <div>

                                                    <strong>
                                                        Pembayaran telah
                                                        diverifikasi admin.
                                                    </strong>

                                                    <br>

                                                    <small class="text-muted">
                                                        Anda dapat mencetak
                                                        bukti pembayaran.
                                                    </small>

                                                </div>

                                                <button
                                                    type="button"
                                                    class="btn btn-success no-print"
                                                    onclick="printReceipt('payment', <?= (int) $bill['id'] ?>)"
                                                >
                                                    <i class="bi bi-receipt"></i> Cetak Bukti Pembayaran
                                                </button>

                                            </div>

                                            </div>


                                        <!-- TEMPLATE CETAK BUKTI PEMBAYARAN -->
                                        <div id="receipt-payment-<?= (int) $bill['id'] ?>" class="d-none">
                                            <div class="print-receipt">
                                                <header>
                                                    <h2>RS SKM</h2>
                                                    <p>Sentra Kesehatan Masyarakat</p>
                                                    <h3>BUKTI PEMBAYARAN</h3>
                                                </header>
                                                <hr>
                                                <table>
                                                    <tr><td>Nomor Tagihan</td><td><?= htmlspecialchars($bill['bill_number']) ?></td></tr>
                                                    <tr><td>No. Pendaftaran</td><td><?= htmlspecialchars($bill['registration_number'] ?? '-') ?></td></tr>
                                                    <tr><td>Dokter</td><td><?= htmlspecialchars($bill['doctor_name'] ?? '-') ?></td></tr>
                                                    <tr><td>Poliklinik</td><td><?= htmlspecialchars($bill['polyclinic_name'] ?? '-') ?></td></tr>
                                                    <tr><td>Metode Pembayaran</td><td><?= htmlspecialchars($payment['payment_method']) ?></td></tr>
                                                    <tr><td>Tanggal Pembayaran</td><td><?= tanggalIndonesia($payment['payment_date']) ?></td></tr>
                                                    <tr><td>Status Pembayaran</td><td>LUNAS / TERVERIFIKASI</td></tr>
                                                </table>
                                                <hr>
                                                <div class="total">JUMLAH DIBAYAR: <?= rupiah($payment['amount']) ?></div>
                                                <p class="note">Pembayaran telah diverifikasi oleh petugas RS SKM.</p>
                                                <footer>Terima kasih. Simpan bukti pembayaran ini sebagai arsip.</footer>
                                            </div>
                                        </div>
                                        <?php endif; ?>

                                    </div>

                                </div>


                            <?php endif; ?>


                            <!-- FORM BAYAR -->

                            <?php if (
                                $bill['status'] === 'unpaid'
                                && (!$payment || $payment['status'] === 'rejected')
                            ): ?>

                                <div class="mt-4">

                                    <h6 class="fw-bold">
                                        Ajukan Pembayaran
                                    </h6>

                                    <form
                                        method="POST"
                                        enctype="multipart/form-data"
                                    >

                                        <input
                                            type="hidden"
                                            name="bill_id"
                                            value="<?= (int) $bill['id'] ?>"
                                        >


                                        <div class="row g-3">

                                            <div class="col-md-5">

                                                <label
                                                    class="form-label"
                                                >
                                                    Metode Pembayaran
                                                </label>

                                                <select
                                                    name="payment_method"
                                                    class="form-select"
                                                    required
                                                >

                                                    <option value="">
                                                        -- Pilih Metode --
                                                    </option>

                                                    <option value="Transfer Bank">
                                                        Transfer Bank
                                                    </option>

                                                    <option value="E-Wallet">
                                                        E-Wallet
                                                    </option>

                                                    <option value="Tunai">
                                                        Tunai
                                                    </option>

                                                </select>

                                            </div>


                                            <div class="col-md-7">

                                                <label
                                                    class="form-label"
                                                >
                                                    Bukti Pembayaran
                                                    <small class="text-muted">
                                                        (wajib untuk Transfer Bank/E-Wallet, tidak wajib untuk Tunai)
                                                    </small>
                                                </label>

                                                <input
                                                    type="file"
                                                    name="proof"
                                                    class="form-control"
                                                    accept=".jpg,.jpeg,.png,.webp"
                                                    id="proof-<?= (int) $bill['id'] ?>"
                                                >

                                                <small class="text-muted">
                                                    Maksimal 2 MB.
                                                </small>

                                            </div>

                                        </div>


                                        <div class="mt-3">

                                            <button
                                                type="submit"
                                                class="btn btn-success"
                                            >
                                                Ajukan Pembayaran
                                            </button>

                                        </div>

                                    </form>

                                </div>

                            <?php endif; ?>


                            <!-- MENUNGGU VERIFIKASI -->

                            <?php if (
                                $bill['status'] === 'pending'
                                && $payment
                                && $payment['status'] === 'pending'
                            ): ?>

                                <div class="alert alert-warning mt-4 mb-0">

                                    <strong>
                                        <?= $payment['payment_method'] === 'Tunai'
                                            ? 'Menunggu konfirmasi pembayaran tunai.'
                                            : 'Pembayaran sedang diverifikasi.' ?>
                                    </strong>

                                    <br>

                                    <?php if ($payment['payment_method'] === 'Tunai'): ?>
                                        Silakan serahkan pembayaran secara langsung kepada admin rumah sakit. Tagihan akan lunas setelah admin mengonfirmasi penerimaan uang.
                                    <?php else: ?>
                                        Admin akan memeriksa bukti pembayaran Anda terlebih dahulu.
                                    <?php endif; ?>

                                </div>

                            <?php endif; ?>


                            <!-- PEMBAYARAN DITOLAK -->

                            <?php if (
                                $payment
                                && $payment['status'] === 'rejected'
                            ): ?>

                                <div class="alert alert-danger mt-4 mb-0">

                                    <strong>
                                        Pembayaran ditolak.
                                    </strong>

                                    <br>

                                    Silakan ajukan pembayaran kembali. Jika memilih Tunai,
                                    serahkan uang langsung kepada admin untuk dikonfirmasi.

                                </div>

                            <?php endif; ?>


                        </div>

                    </div>

                <?php endforeach; ?>


            <?php endif; ?>

        </div>

    </div>

</div>


<script>
function openPrintWindow(title, html) {
    const printWindow = window.open('', '_blank', 'width=850,height=750');
    if (!printWindow) {
        alert('Popup diblokir browser. Izinkan popup untuk localhost, lalu coba lagi.');
        return;
    }

    printWindow.document.open();
    printWindow.document.write(`
        <!DOCTYPE html>
        <html lang="id">
        <head>
            <meta charset="UTF-8">
            <title>${title} - RS SKM</title>
            <style>
                * { box-sizing: border-box; }
                body { font-family: Arial, sans-serif; color: #222; padding: 24px; line-height: 1.5; }
                .print-receipt, .print-document { max-width: 680px; margin: 0 auto; }
                header { text-align: center; }
                header h2 { margin: 0 0 5px; color: #087f8c; }
                header p { margin: 0 0 18px; font-size: 13px; }
                header h3 { margin: 8px 0; letter-spacing: 1px; }
                table { width: 100%; border-collapse: collapse; font-size: 14px; }
                td { padding: 7px 4px; vertical-align: top; }
                td:first-child { width: 42%; }
                .print-receipt table td:last-child { text-align: right; font-weight: 600; }
                .charges td { border-bottom: 1px dashed #bbb; }
                .total { text-align: right; font-size: 20px; font-weight: 700; margin: 18px 0; }
                .note { font-size: 12px; color: #555; text-align: center; margin-top: 24px; }
                .signature { width: 260px; margin: 45px 0 0 auto; text-align: center; }
                .signature-mark { height: 88px; display: flex; justify-content: center; align-items: center; }
                .hospital-stamp {
                    width: 88px; height: 88px; display: flex; justify-content: center;
                    align-items: center; color: #087f8c; transform: rotate(-8deg);
                    opacity: .92; font-family: Arial, sans-serif;
                }
                .stamp-ring {
                    width: 82px; height: 82px; border: 3px solid #087f8c;
                    outline: 1px solid #087f8c; outline-offset: 3px; border-radius: 50%;
                    display: flex; flex-direction: column; justify-content: center;
                    align-items: center; text-align: center; line-height: 1.05;
                    position: relative; box-sizing: border-box; padding: 7px 5px;
                }
                .stamp-symbol {
                    width: 23px; height: 23px; border-radius: 50%;
                    background: #087f8c; color: #fff; font-size: 21px;
                    font-weight: 700; line-height: 23px; margin-bottom: 3px;
                }
                .stamp-name { font-size: 13px; font-weight: 800; letter-spacing: 1px; }
                .stamp-tagline {
                    max-width: 66px; font-size: 4.7px; font-weight: 700;
                    letter-spacing: .25px; margin-top: 3px;
                }
                footer { text-align: center; font-size: 12px; margin-top: 28px; }
                @page { margin: 15mm; }
                @media print { body { padding: 0; } }
            </style>
        </head>
        <body>${html}</body>
        </html>
    `);
    printWindow.document.close();
    printWindow.focus();
    printWindow.onload = function () {
        printWindow.print();
    };
}

function printReceipt(type, billId) {
    const receipt = document.getElementById('receipt-' + type + '-' + billId);
    if (!receipt) {
        alert('Bukti pembayaran tidak ditemukan.');
        return;
    }
    openPrintWindow('Bukti Pembayaran', receipt.innerHTML);
}

function printDoctorCertificate(recordId) {
    const certificate = document.getElementById('doctor-certificate-' + recordId);
    if (!certificate) {
        alert('Surat dokter tidak ditemukan.');
        return;
    }
    openPrintWindow('Surat Keterangan Istirahat', certificate.innerHTML);
}
</script>


<script
    src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js">
</script>

<script>
document.querySelectorAll('form[enctype="multipart/form-data"]').forEach(function(form) {
    const method = form.querySelector('[name="payment_method"]');
    const proof = form.querySelector('[name="proof"]');
    if (!method || !proof) return;
    const sync = () => { proof.required = method.value !== 'Tunai'; };
    method.addEventListener('change', sync); sync();
});
</script>
</body>

</html>