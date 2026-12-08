<?php
session_start();

require_once __DIR__ . "/../config/database.php";

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'doctor') {
    header("Location: ../auth/staff_login.php");
    exit;
}

$doctor_id = 0;
$doctor_name = "Dokter";

$stmt = $conn->prepare("
    SELECT id, name
    FROM doctors
    WHERE user_id = ?
    LIMIT 1
");

$stmt->bind_param("i", $_SESSION['user_id']);
$stmt->execute();

$doctor = $stmt->get_result()->fetch_assoc();

if ($doctor) {
    $doctor_id = $doctor['id'];
    $doctor_name = $doctor['name'];
}

$registration_id = isset($_GET['id'])
    ? (int) $_GET['id']
    : 0;

$message = "";
$message_type = "success";


/*
|--------------------------------------------------------------------------
| SIMPAN PEMERIKSAAN
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST'
    && isset($_POST['save_examination'])) {

    $registration_id = (int) $_POST['registration_id'];

    $complaint = trim($_POST['complaint'] ?? '');
    $diagnosis = trim($_POST['diagnosis'] ?? '');
    $blood_pressure = trim($_POST['blood_pressure'] ?? '');
    $temperature = trim($_POST['temperature'] ?? '');
    $weight = trim($_POST['weight'] ?? '');
    $notes = trim($_POST['notes'] ?? '');

    // Surat dokter dan rekomendasi rawat inap diisi oleh dokter.
    $rest_days = max(0, (int) ($_POST['rest_days'] ?? 0));
    $rest_start_date = trim($_POST['rest_start_date'] ?? '');
    $rest_end_date = trim($_POST['rest_end_date'] ?? '');
    $inpatient_recommended = isset($_POST['inpatient_recommended']) ? 1 : 0;
    $inpatient_days = $inpatient_recommended
        ? max(1, (int) ($_POST['inpatient_days'] ?? 1))
        : 0;
    $recommended_room_class = $inpatient_recommended
        ? trim($_POST['recommended_room_class'] ?? '')
        : '';
    $approve_certificate = isset($_POST['approve_certificate']) ? 1 : 0;

    // Jenis tindak lanjut setelah pemeriksaan: rawat jalan, rawat inap, atau rujukan.
    $care_type = $_POST['care_type'] ?? 'outpatient';
    $allowedCareTypes = ['outpatient', 'inpatient', 'referral'];
    if (!in_array($care_type, $allowedCareTypes, true)) {
        $care_type = 'outpatient';
    }

    // Sinkronkan checkbox lama dengan pilihan tindak lanjut yang baru.
    $inpatient_recommended = ($care_type === 'inpatient') ? 1 : 0;
    $inpatient_days = $inpatient_recommended ? max(1, (int) ($_POST['inpatient_days'] ?? 1)) : 0;
    $recommended_room_class = $inpatient_recommended ? trim($_POST['recommended_room_class'] ?? '') : '';

    $referral_specialty = ($care_type === 'referral') ? trim($_POST['referral_specialty'] ?? '') : '';
    $referral_other_specialty = ($care_type === 'referral') ? trim($_POST['referral_other_specialty'] ?? '') : '';
    if ($referral_specialty === 'Lainnya') {
        $referral_specialty = $referral_other_specialty;
    }
    $referral_destination = ($care_type === 'referral') ? trim($_POST['referral_destination'] ?? '') : '';
    $referral_reason = ($care_type === 'referral') ? trim($_POST['referral_reason'] ?? '') : '';

    $allowedRoomClasses = ['VIP', 'Kelas 1', 'Kelas 2', 'Kelas 3'];
    if ($care_type === 'inpatient' && !in_array($recommended_room_class, $allowedRoomClasses, true)) {
        $message = "Pilih kelas kamar untuk rekomendasi rawat inap.";
        $message_type = "danger";
    } elseif ($care_type === 'referral' && $referral_specialty === '') {
        $message = "Pilih poli atau spesialis tujuan rujukan.";
        $message_type = "danger";
    } elseif ($care_type === 'referral' && ($_POST['referral_specialty'] ?? '') === 'Lainnya' && $referral_other_specialty === '') {
        $message = "Isi nama spesialis tujuan rujukan lainnya.";
        $message_type = "danger";
    } elseif ($registration_id <= 0) {

        $message = "Pendaftaran pasien tidak valid.";
        $message_type = "danger";

    } else {

        // Pastikan pendaftaran memang milik dokter
        $stmt = $conn->prepare("
            SELECT patient_id
            FROM registrations
            WHERE id = ?
            AND doctor_id = ?
            LIMIT 1
        ");

        $stmt->bind_param(
            "ii",
            $registration_id,
            $doctor_id
        );

        $stmt->execute();

        $registration = $stmt->get_result()->fetch_assoc();

        if (!$registration) {

            $message = "Data pendaftaran tidak ditemukan.";
            $message_type = "danger";

        } else {

            $patient_id = $registration['patient_id'];

            /*
            |--------------------------------------------------------------------------
            | Cek apakah rekam medis sudah ada
            |--------------------------------------------------------------------------
            */

            $stmt = $conn->prepare("
                SELECT id
                FROM medical_records
                WHERE registration_id = ?
                LIMIT 1
            ");

            $stmt->bind_param("i", $registration_id);
            $stmt->execute();

            $existing = $stmt->get_result()->fetch_assoc();

            if ($existing) {

                $stmt = $conn->prepare("
                    UPDATE medical_records
                    SET
                        complaint = ?,
                        diagnosis = ?,
                        blood_pressure = ?,
                        temperature = ?,
                        weight = ?,
                        notes = ?,
                        rest_days = ?,
                        rest_start_date = NULLIF(?, ''),
                        rest_end_date = NULLIF(?, ''),
                        inpatient_recommended = ?,
                        inpatient_days = ?,
                        recommended_room_class = NULLIF(?, ''),
                        certificate_approved_at = CASE WHEN ? = 1 THEN COALESCE(certificate_approved_at, NOW()) ELSE NULL END,
                        care_type = ?,
                        referral_specialty = NULLIF(?, ''),
                        referral_destination = NULLIF(?, ''),
                        referral_reason = NULLIF(?, '')
                    WHERE registration_id = ?
                    AND doctor_id = ?
                ");

                $stmt->bind_param(
                    "ssssssissiisissssii",
                    $complaint,
                    $diagnosis,
                    $blood_pressure,
                    $temperature,
                    $weight,
                    $notes,
                    $rest_days,
                    $rest_start_date,
                    $rest_end_date,
                    $inpatient_recommended,
                    $inpatient_days,
                    $recommended_room_class,
                    $approve_certificate,
                    $care_type,
                    $referral_specialty,
                    $referral_destination,
                    $referral_reason,
                    $registration_id,
                    $doctor_id
                );

            } else {

                $stmt = $conn->prepare("
                    INSERT INTO medical_records
                    (
                        registration_id,
                        patient_id,
                        doctor_id,
                        complaint,
                        diagnosis,
                        blood_pressure,
                        temperature,
                        weight,
                        notes,
                        rest_days,
                        rest_start_date,
                        rest_end_date,
                        inpatient_recommended,
                        inpatient_days,
                        recommended_room_class,
                        certificate_approved_at,
                        care_type,
                        referral_specialty,
                        referral_destination,
                        referral_reason
                    )
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NULLIF(?, ''), NULLIF(?, ''), ?, ?, NULLIF(?, ''), CASE WHEN ? = 1 THEN NOW() ELSE NULL END, ?, NULLIF(?, ''), NULLIF(?, ''), NULLIF(?, ''))
                ");

                $stmt->bind_param(
                    "iiissssssissiisissss",
                    $registration_id,
                    $patient_id,
                    $doctor_id,
                    $complaint,
                    $diagnosis,
                    $blood_pressure,
                    $temperature,
                    $weight,
                    $notes,
                    $rest_days,
                    $rest_start_date,
                    $rest_end_date,
                    $inpatient_recommended,
                    $inpatient_days,
                    $recommended_room_class,
                    $approve_certificate,
                    $care_type,
                    $referral_specialty,
                    $referral_destination,
                    $referral_reason
                );
            }

            if ($stmt->execute()) {

                // Update status pendaftaran
                $stmt = $conn->prepare("
                    UPDATE registrations
                    SET status = 'completed'
                    WHERE id = ?
                    AND doctor_id = ?
                ");

                $stmt->bind_param(
                    "ii",
                    $registration_id,
                    $doctor_id
                );

                $stmt->execute();


                // Update antrean
                $stmt = $conn->prepare("
                    UPDATE queues
                    SET status = 'completed'
                    WHERE registration_id = ?
                ");

                $stmt->bind_param(
                    "i",
                    $registration_id
                );

                $stmt->execute();

                $message = "Pemeriksaan dan rekam medis berhasil disimpan.";

            } else {

                $message = "Gagal menyimpan pemeriksaan.";
                $message_type = "danger";
            }
        }
    }
}


/*
|--------------------------------------------------------------------------
| SIMPAN RESEP
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST'
    && isset($_POST['save_prescription'])) {

    $registration_id = (int) $_POST['registration_id'];
    $medicine_id = (int) $_POST['medicine_id'];
    $quantity = (int) $_POST['quantity'];
    $dosage = trim($_POST['dosage'] ?? '');
    $instruction = trim($_POST['instruction'] ?? '');
    $prescription_notes = trim($_POST['prescription_notes'] ?? '');

    if (
        $registration_id <= 0 ||
        $medicine_id <= 0 ||
        $quantity <= 0
    ) {

        $message = "Data resep belum lengkap.";
        $message_type = "danger";

    } else {

        // Pastikan registrasi milik dokter
        $stmt = $conn->prepare("
            SELECT patient_id
            FROM registrations
            WHERE id = ?
            AND doctor_id = ?
            LIMIT 1
        ");

        $stmt->bind_param(
            "ii",
            $registration_id,
            $doctor_id
        );

        $stmt->execute();

        $registration = $stmt->get_result()->fetch_assoc();

        if (!$registration) {

            $message = "Pendaftaran tidak ditemukan.";
            $message_type = "danger";

        } else {

            $patient_id = $registration['patient_id'];

            /*
            |--------------------------------------------------------------------------
            | Cari medical record
            |--------------------------------------------------------------------------
            */

            $stmt = $conn->prepare("
                SELECT id
                FROM medical_records
                WHERE registration_id = ?
                LIMIT 1
            ");

            $stmt->bind_param(
                "i",
                $registration_id
            );

            $stmt->execute();

            $medical_record = $stmt->get_result()->fetch_assoc();

            if (!$medical_record) {

                $message = "Simpan pemeriksaan terlebih dahulu sebelum membuat resep.";
                $message_type = "danger";

            } else {

                $medical_record_id = $medical_record['id'];

                /*
                |--------------------------------------------------------------------------
                | Cari / buat resep
                |--------------------------------------------------------------------------
                */

                $stmt = $conn->prepare("
                    SELECT id
                    FROM prescriptions
                    WHERE medical_record_id = ?
                    LIMIT 1
                ");

                $stmt->bind_param(
                    "i",
                    $medical_record_id
                );

                $stmt->execute();

                $prescription = $stmt->get_result()->fetch_assoc();

                if ($prescription) {

                    $prescription_id = $prescription['id'];

                    $stmt = $conn->prepare("
                        UPDATE prescriptions
                        SET notes = ?
                        WHERE id = ?
                    ");

                    $stmt->bind_param(
                        "si",
                        $prescription_notes,
                        $prescription_id
                    );

                    $stmt->execute();

                } else {

                    $stmt = $conn->prepare("
                        INSERT INTO prescriptions
                        (
                            medical_record_id,
                            doctor_id,
                            patient_id,
                            notes
                        )
                        VALUES (?, ?, ?, ?)
                    ");

                    $stmt->bind_param(
                        "iiis",
                        $medical_record_id,
                        $doctor_id,
                        $patient_id,
                        $prescription_notes
                    );

                    $stmt->execute();

                    $prescription_id = $conn->insert_id;
                }


                /*
                |--------------------------------------------------------------------------
                | Tambahkan obat ke resep
                |--------------------------------------------------------------------------
                */

                $stmt = $conn->prepare("
                    INSERT INTO prescription_details
                    (
                        prescription_id,
                        medicine_id,
                        quantity,
                        dosage,
                        instruction
                    )
                    VALUES (?, ?, ?, ?, ?)
                ");

                $stmt->bind_param(
                    "iiiss",
                    $prescription_id,
                    $medicine_id,
                    $quantity,
                    $dosage,
                    $instruction
                );

                if ($stmt->execute()) {

                    // Jika kolom status sudah ditambahkan
                    $stmt_status = $conn->prepare("
                        UPDATE prescriptions
                        SET status = 'pending'
                        WHERE id = ?
                    ");

                    if ($stmt_status) {

                        $stmt_status->bind_param(
                            "i",
                            $prescription_id
                        );

                        $stmt_status->execute();
                    }

                    $message = "Resep berhasil dikirim ke apotek.";

                } else {

                    $message = "Gagal menyimpan resep.";
                    $message_type = "danger";
                }
            }
        }
    }
}


/*
|--------------------------------------------------------------------------
| SIMPAN PERMINTAAN LABORATORIUM
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST'
    && isset($_POST['save_lab'])) {

    $registration_id = (int) $_POST['registration_id'];
    $test_id = (int) $_POST['test_id'];

    if (
        $registration_id <= 0 ||
        $test_id <= 0
    ) {

        $message = "Pilih pemeriksaan laboratorium.";
        $message_type = "danger";

    } else {

        $stmt = $conn->prepare("
            SELECT
                patient_id
            FROM registrations
            WHERE id = ?
            AND doctor_id = ?
            LIMIT 1
        ");

        $stmt->bind_param(
            "ii",
            $registration_id,
            $doctor_id
        );

        $stmt->execute();

        $registration = $stmt->get_result()->fetch_assoc();

        if (!$registration) {

            $message = "Pendaftaran pasien tidak ditemukan.";
            $message_type = "danger";

        } else {

            $patient_id = $registration['patient_id'];

            $stmt = $conn->prepare("
                SELECT id
                FROM medical_records
                WHERE registration_id = ?
                LIMIT 1
            ");

            $stmt->bind_param(
                "i",
                $registration_id
            );

            $stmt->execute();

            $medical_record = $stmt->get_result()->fetch_assoc();

            if (!$medical_record) {

                $message = "Simpan pemeriksaan terlebih dahulu.";
                $message_type = "danger";

            } else {

                $medical_record_id = $medical_record['id'];

                /*
                |--------------------------------------------------------------------------
                | Untuk sistem sederhana:
                | permintaan lab langsung dibuat sebagai hasil kosong.
                | Admin/lab nantinya mengisi result.
                |--------------------------------------------------------------------------
                */

                $stmt = $conn->prepare("
                    INSERT INTO laboratory_results
                    (
                        patient_id,
                        medical_record_id,
                        test_id,
                        result,
                        notes,
                        test_date
                    )
                    VALUES (?, ?, ?, '', '', CURDATE())
                ");

                $stmt->bind_param(
                    "iii",
                    $patient_id,
                    $medical_record_id,
                    $test_id
                );

                if ($stmt->execute()) {

                    $message = "Permintaan pemeriksaan laboratorium berhasil dibuat.";

                } else {

                    $message = "Gagal membuat permintaan laboratorium.";
                    $message_type = "danger";
                }
            }
        }
    }
}


/*
|--------------------------------------------------------------------------
| LOAD DATA PASIEN
|--------------------------------------------------------------------------
*/

$registration = null;
$medical_record = null;
$prescription = null;
$prescription_details = [];
$available_registrations = [];

// Daftar kunjungan milik dokter untuk dipilih jika halaman dibuka tanpa ID.
if ($doctor_id > 0 && $registration_id <= 0) {
    $stmt = $conn->prepare("
        SELECT r.id, r.registration_number, r.registration_date, r.status,
               p.name AS patient_name, p.medical_record_number,
               pc.name AS polyclinic_name
        FROM registrations r
        INNER JOIN patients p ON p.id = r.patient_id
        LEFT JOIN polyclinics pc ON pc.id = r.polyclinic_id
        WHERE r.doctor_id = ?
        ORDER BY r.registration_date DESC, r.id DESC
        LIMIT 50
    ");
    $stmt->bind_param("i", $doctor_id);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $available_registrations[] = $row;
    }
}

if ($registration_id > 0) {

    $stmt = $conn->prepare("
        SELECT
            r.*,

            p.name AS patient_name,
            p.medical_record_number,
            p.nik,
            p.gender,
            p.birth_date,
            p.phone,
            p.address,
            p.bpjs_number,

            pc.name AS polyclinic_name,

            ds.day,
            ds.start_time,
            ds.end_time

        FROM registrations r

        INNER JOIN patients p
            ON p.id = r.patient_id

        LEFT JOIN polyclinics pc
            ON pc.id = r.polyclinic_id

        LEFT JOIN doctor_schedules ds
            ON ds.id = r.schedule_id

        WHERE r.id = ?
        AND r.doctor_id = ?

        LIMIT 1
    ");

    $stmt->bind_param(
        "ii",
        $registration_id,
        $doctor_id
    );

    $stmt->execute();

    $registration = $stmt->get_result()->fetch_assoc();


    if ($registration) {

        /*
        |--------------------------------------------------------------------------
        | Rekam medis
        |--------------------------------------------------------------------------
        */

        $stmt = $conn->prepare("
            SELECT *
            FROM medical_records
            WHERE registration_id = ?
            LIMIT 1
        ");

        $stmt->bind_param(
            "i",
            $registration_id
        );

        $stmt->execute();

        $medical_record = $stmt->get_result()->fetch_assoc();


        /*
        |--------------------------------------------------------------------------
        | Resep
        |--------------------------------------------------------------------------
        */

        if ($medical_record) {

            $stmt = $conn->prepare("
                SELECT *
                FROM prescriptions
                WHERE medical_record_id = ?
                LIMIT 1
            ");

            $stmt->bind_param(
                "i",
                $medical_record['id']
            );

            $stmt->execute();

            $prescription = $stmt->get_result()->fetch_assoc();


            if ($prescription) {

                $stmt = $conn->prepare("
                    SELECT
                        pd.*,
                        m.name AS medicine_name,
                        m.unit
                    FROM prescription_details pd

                    INNER JOIN medicines m
                        ON m.id = pd.medicine_id

                    WHERE pd.prescription_id = ?

                    ORDER BY pd.id DESC
                ");

                $stmt->bind_param(
                    "i",
                    $prescription['id']
                );

                $stmt->execute();

                $result = $stmt->get_result();

                while ($row = $result->fetch_assoc()) {
                    $prescription_details[] = $row;
                }
            }
        }
    }
}


/*
|--------------------------------------------------------------------------
| DATA OBAT
|--------------------------------------------------------------------------
*/

$medicines = [];

$result = $conn->query("
    SELECT id, name, stock, unit
    FROM medicines
    WHERE status = 'available'
    AND stock > 0
    ORDER BY name ASC
");

if ($result) {

    while ($row = $result->fetch_assoc()) {
        $medicines[] = $row;
    }
}


/*
|--------------------------------------------------------------------------
| DATA LAB
|--------------------------------------------------------------------------
*/

$laboratory_tests = [];

$result = $conn->query("
    SELECT id, name, normal_range, price
    FROM laboratory_tests
    WHERE status = 'active'
    ORDER BY name ASC
");

if ($result) {

    while ($row = $result->fetch_assoc()) {
        $laboratory_tests[] = $row;
    }
}
?>

<!DOCTYPE html>
<html lang="id">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Pemeriksaan Pasien - RS SKM Hospital</title>

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
        rel="stylesheet">

    <style>
        :root {
            --primary: #087f8c;
            --primary-dark: #05616b;
            --primary-soft: #e8f8f9;
            --green: #20a67a;
            --dark: #173b43;
            --text: #667d83;
            --page: #f4f8fa;
            --border: #e7eef1;
            --shadow: 0 10px 30px rgba(20, 65, 75, .06);
        }
        * { box-sizing: border-box; }
        body { margin: 0; background: var(--page); color: var(--dark); font-family: Inter, "Segoe UI", Arial, sans-serif; font-size: 14px; }
        .sidebar {
            width: 258px; min-height: 100vh; position: fixed; inset: 0 auto 0 0; z-index: 1000;
            background: linear-gradient(165deg, #087f8c 0%, #05616b 100%); color: #fff; padding: 28px 18px;
            box-shadow: 8px 0 28px rgba(5, 97, 107, .08);
        }
        .brand { display: flex; align-items: center; gap: 12px; padding: 4px 8px 28px; margin-bottom: 22px; border-bottom: 1px solid rgba(255,255,255,.17); }
        .brand-mark { width: 46px; height: 46px; display: grid; place-items: center; flex: 0 0 46px; background: rgba(255,255,255,.16); border: 1px solid rgba(255,255,255,.2); border-radius: 15px; font-size: 25px; font-weight: 800; }
        .brand-name { font-size: 19px; font-weight: 800; letter-spacing: .5px; line-height: 1.2; }
        .brand-subtitle { display: block; margin-top: 5px; color: rgba(255,255,255,.72); font-size: 10px; letter-spacing: 1.5px; }
        .menu-label { margin: 20px 12px 10px; color: rgba(255,255,255,.57); font-size: 10px; font-weight: 700; letter-spacing: 1.5px; text-transform: uppercase; }
        .sidebar a { display: flex; align-items: center; gap: 12px; color: rgba(255,255,255,.86); text-decoration: none; padding: 13px 14px; margin: 5px 0; border-radius: 12px; font-weight: 600; transition: background .2s ease, transform .2s ease; }
        .sidebar a:hover { color: #fff; background: rgba(255,255,255,.12); transform: translateX(2px); }
        .sidebar a.active { color: var(--primary-dark); background: #fff; box-shadow: 0 7px 18px rgba(0,0,0,.08); }
        .menu-icon { width: 22px; text-align: center; font-size: 17px; }
        .sidebar-footer { position: absolute; left: 18px; right: 18px; bottom: 22px; padding: 14px; border: 1px solid rgba(255,255,255,.15); border-radius: 14px; color: rgba(255,255,255,.75); font-size: 11px; line-height: 1.6; }
        .content { margin-left: 258px; padding: 32px; max-width: 1800px; }
        .page-heading { margin-bottom: 24px; }
        .eyebrow { color: var(--primary); font-size: 11px; font-weight: 800; letter-spacing: 1.4px; text-transform: uppercase; }
        .page-title { margin: 5px 0; color: var(--dark); font-size: clamp(23px, 2.2vw, 30px); font-weight: 800; letter-spacing: -.6px; }
        .subheading { color: var(--text); font-size: 13px; }
        .card-box { background: #fff; border: 1px solid var(--border); border-radius: 18px; padding: 26px; margin-bottom: 22px; box-shadow: var(--shadow); }
        .patient-header { position: relative; overflow: hidden; background: linear-gradient(125deg, #087f8c 0%, #05616b 100%); color: #fff; border-radius: 20px; padding: 27px; margin-bottom: 22px; box-shadow: 0 12px 28px rgba(8,127,140,.15); }
        .patient-header:after { content: "+"; position: absolute; right: 28px; top: -36px; color: rgba(255,255,255,.08); font-size: 190px; font-weight: 800; line-height: 1; pointer-events: none; }
        .patient-header .row { position: relative; z-index: 1; }
        .patient-header h4 { font-size: 23px; font-weight: 800; margin-bottom: 14px; }
        .patient-header .patient-meta { display: flex; flex-wrap: wrap; gap: 9px; margin-top: 16px; }
        .patient-header .meta-chip { display: inline-flex; align-items: center; padding: 7px 10px; border: 1px solid rgba(255,255,255,.2); background: rgba(255,255,255,.1); border-radius: 9px; font-size: 11px; }
        .patient-header .patient-details { padding-left: 20px; border-left: 1px solid rgba(255,255,255,.22); line-height: 2; font-size: 12px; }
        .section-heading { display: flex; align-items: center; gap: 12px; margin-bottom: 22px; }
        .section-icon { width: 42px; height: 42px; flex: 0 0 42px; display: grid; place-items: center; background: var(--primary-soft); color: var(--primary); border-radius: 13px; font-size: 20px; }
        .section-heading h2 { margin: 0 0 4px; font-size: 17px; font-weight: 800; }
        .section-heading p { margin: 0; color: var(--text); font-size: 12px; }
        .form-label { margin-bottom: 7px; color: #415e65; font-size: 12px; font-weight: 700; }
        .form-control, .form-select { min-height: 43px; border: 1px solid #dce7ea; border-radius: 10px; color: var(--dark); font-size: 13px; }
        textarea.form-control { min-height: 94px; }
        .form-control:focus, .form-select:focus { border-color: #67bbc2; box-shadow: 0 0 0 .2rem rgba(8,127,140,.1); }
        .btn { border-radius: 10px; font-size: 12px; font-weight: 700; padding: 10px 15px; }
        .btn-primary { background: var(--primary); border-color: var(--primary); }
        .btn-primary:hover { background: var(--primary-dark); border-color: var(--primary-dark); }
        .btn-success { background: var(--green); border-color: var(--green); }
        .btn-info { background: #148fa1; border-color: #148fa1; }
        .alert { border: 0; border-radius: 12px; padding: 14px 17px; font-size: 13px; }
        .alert-warning { background: #fff7e4; color: #805e17; }
        .alert-success { background: #e6f8ef; color: #16734f; }
        .alert-danger { background: #fff0f0; color: #a32c36; }
        .table { font-size: 12px; color: var(--dark); }
        .table thead th { padding: 12px; color: #71858b; background: #f7fafb; border-bottom: 1px solid var(--border); font-size: 10px; font-weight: 800; text-transform: uppercase; letter-spacing: .5px; }
        .table tbody td { padding: 13px 12px; vertical-align: middle; border-color: #edf2f4; }
        .empty-state { padding: 46px 20px; text-align: center; background: #fff; border: 1px solid var(--border); border-radius: 20px; box-shadow: var(--shadow); }
        .empty-icon { display: grid; place-items: center; width: 76px; height: 76px; margin: 0 auto 18px; border-radius: 24px; background: var(--primary-soft); font-size: 32px; }
        .empty-state h2 { margin-bottom: 8px; font-size: 19px; font-weight: 800; }
        .empty-state p { max-width: 430px; margin: 0 auto 20px; color: var(--text); line-height: 1.7; }
        .footer-note { padding: 4px 4px 20px; color: #8a9ba0; text-align: center; font-size: 11px; }
        @media (max-width: 991.98px) { .sidebar { width: 220px; padding: 22px 14px; } .content { margin-left: 220px; padding: 22px; } .card-box { padding: 21px; } }
        @media (max-width: 767.98px) {
            .sidebar { position: relative; width: 100%; min-height: auto; padding: 15px; }
            .brand { padding-bottom: 15px; margin-bottom: 12px; }
            .menu-label, .sidebar-footer { display: none; }
            .sidebar a { display: inline-flex; padding: 10px 12px; margin: 3px; font-size: 12px; }
            .content { margin-left: 0; padding: 16px; }
            .card-box { padding: 17px; border-radius: 15px; }
            .patient-header { padding: 21px; }
            .patient-header .patient-details { margin-top: 18px; padding-left: 0; padding-top: 12px; border-left: 0; border-top: 1px solid rgba(255,255,255,.22); }
            .patient-header:after { right: -5px; font-size: 130px; }
        }
    </style>

</head>

<body>

<div class="sidebar">

    <div class="brand">
        <div class="brand-mark">+</div>
        <div>
            <div class="brand-name">RS SKM</div>
            <small class="brand-subtitle">HOSPITAL • DOCTOR</small>
        </div>
    </div>

    <div class="menu-label">Menu utama</div>
    <a href="dashboard.php">
        <span class="menu-icon">⌂</span> Dashboard
    </a>

    <a href="examination.php" class="active">
        <span class="menu-icon">✚</span> Pemeriksaan Pasien
    </a>

    <div class="menu-label">Akun</div>
    <a href="../auth/logout.php">
        <span class="menu-icon">↪</span> Logout
    </a>

    <div class="sidebar-footer">
        <strong>RS SKM Hospital</strong><br>
        Sistem Informasi Pelayanan Kesehatan
    </div>

</div>


<div class="content">

    <div class="page-heading">
        <div class="eyebrow">Doctor workspace</div>
        <h1 class="page-title">Pemeriksaan Pasien</h1>
        <div class="subheading">Kelola rekam medis, resep obat, dan permintaan laboratorium.</div>
    </div>


    <?php if ($message): ?>

        <div class="alert alert-<?= $message_type; ?>">
            <?= htmlspecialchars($message); ?>
        </div>

    <?php endif; ?>


    <?php if (!$registration): ?>

        <div class="card-box">
            <div class="section-heading">
                <div class="section-icon">🩺</div>
                <div>
                    <h2>Pilih Pasien untuk Diperiksa</h2>
                    <p>Pilih salah satu kunjungan yang terdaftar pada akun dokter ini.</p>
                </div>
            </div>
            <?php if (empty($available_registrations)): ?>
                <div class="empty-state">
                    <div class="empty-icon">📋</div>
                    <h2>Belum Ada Pendaftaran Pasien</h2>
                    <p>Jika pasien sudah mendaftar tetapi belum terlihat, pastikan pasien memilih dokter yang sesuai dengan akun ini.</p>
                    <a href="dashboard.php" class="btn btn-primary">← Kembali ke Dashboard</a>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table align-middle">
                        <thead><tr><th>Pasien</th><th>No. RM</th><th>No. Pendaftaran</th><th>Tanggal</th><th>Poliklinik</th><th>Status</th><th>Aksi</th></tr></thead>
                        <tbody>
                        <?php foreach ($available_registrations as $item): ?>
                            <tr>
                                <td><strong><?= htmlspecialchars($item['patient_name']); ?></strong></td>
                                <td><?= htmlspecialchars($item['medical_record_number'] ?? '-'); ?></td>
                                <td><?= htmlspecialchars($item['registration_number'] ?? '-'); ?></td>
                                <td><?= htmlspecialchars(date('d-m-Y', strtotime($item['registration_date']))); ?></td>
                                <td><?= htmlspecialchars($item['polyclinic_name'] ?? '-'); ?></td>
                                <td><span class="badge bg-secondary"><?= htmlspecialchars(ucfirst($item['status'] ?? '-')); ?></span></td>
                                <td><a class="btn btn-sm btn-primary" href="examination.php?id=<?= (int)$item['id']; ?>">Pilih Pasien</a></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>

    <?php else: ?>


        <!-- DATA PASIEN -->

        <div class="patient-header">

            <div class="row">

                <div class="col-md-8">

                    <h4>
                        <?= htmlspecialchars($registration['patient_name']); ?>
                    </h4>

                    <div>No. RM: <strong><?= htmlspecialchars($registration['medical_record_number']); ?></strong></div>
                    <div>No. Pendaftaran: <?= htmlspecialchars($registration['registration_number']); ?></div>
                    <div class="patient-meta">
                        <span class="meta-chip">🏥 <?= htmlspecialchars($registration['polyclinic_name'] ?? '-'); ?></span>
                        <span class="meta-chip">📅 <?= htmlspecialchars($registration['registration_date'] ?? '-'); ?></span>
                    </div>

                </div>

                <div class="col-md-4">

                    <div>
                        NIK:
                        <?= htmlspecialchars($registration['nik']); ?>
                    </div>

                    <div>
                        Jenis Kelamin:
                        <?= htmlspecialchars($registration['gender']); ?>
                    </div>

                    <div>
                        Tanggal Lahir:
                        <?= htmlspecialchars($registration['birth_date']); ?>
                    </div>

                    <div>
                        BPJS:
                        <?= htmlspecialchars($registration['bpjs_number'] ?? '-'); ?>
                    </div>

                </div>

            </div>

        </div>


        <!-- PEMERIKSAAN -->

        <div class="card-box">

            <div class="section-heading">
                <div class="section-icon">🩺</div>
                <div><h2>Pemeriksaan & Rekam Medis</h2><p>Catat keluhan, hasil pemeriksaan, dan diagnosis pasien.</p></div>
            </div>

            <form method="POST">

                <input type="hidden"
                       name="registration_id"
                       value="<?= $registration_id; ?>">

                <div class="row g-3">

                    <div class="col-md-6">

                        <label class="form-label">
                            Keluhan
                        </label>

                        <textarea
                            name="complaint"
                            class="form-control"
                            rows="3"
                            required><?= htmlspecialchars(
                                $medical_record['complaint']
                                ?? $registration['complaint']
                                ?? ''
                            ); ?></textarea>

                    </div>


                    <div class="col-md-6">

                        <label class="form-label">
                            Diagnosis
                        </label>

                        <textarea
                            name="diagnosis"
                            class="form-control"
                            rows="3"
                            required><?= htmlspecialchars(
                                $medical_record['diagnosis']
                                ?? ''
                            ); ?></textarea>

                    </div>


                    <div class="col-md-3">

                        <label class="form-label">
                            Tekanan Darah
                        </label>

                        <input
                            type="text"
                            name="blood_pressure"
                            class="form-control"
                            placeholder="120/80"
                            value="<?= htmlspecialchars(
                                $medical_record['blood_pressure']
                                ?? ''
                            ); ?>">

                    </div>


                    <div class="col-md-3">

                        <label class="form-label">
                            Suhu
                        </label>

                        <input
                            type="text"
                            name="temperature"
                            class="form-control"
                            placeholder="36.5"
                            value="<?= htmlspecialchars(
                                $medical_record['temperature']
                                ?? ''
                            ); ?>">

                    </div>


                    <div class="col-md-3">

                        <label class="form-label">
                            Berat Badan
                        </label>

                        <input
                            type="text"
                            name="weight"
                            class="form-control"
                            placeholder="60"
                            value="<?= htmlspecialchars(
                                $medical_record['weight']
                                ?? ''
                            ); ?>">

                    </div>


                    <div class="col-md-3">

                        <label class="form-label">
                            Catatan
                        </label>

                        <input
                            type="text"
                            name="notes"
                            class="form-control"
                            value="<?= htmlspecialchars(
                                $medical_record['notes']
                                ?? ''
                            ); ?>">

                    </div>

                </div>

                <hr class="my-4">
                <div class="section-heading mb-3">
                    <div class="section-icon">📄</div>
                    <div>
                        <h2>Hasil Pemeriksaan & Tindak Lanjut</h2>
                        <p>Tentukan tindak lanjut pasien berdasarkan hasil pemeriksaan.</p>
                    </div>
                </div>

                <div class="row g-3">
                    <div class="col-12">
                        <label class="form-label fw-semibold">Tindak Lanjut Pasien</label>
                        <select name="care_type" id="care_type" class="form-select"
                                onchange="toggleCareFields()">
                            <option value="outpatient" <?= ($medical_record['care_type'] ?? 'outpatient') === 'outpatient' ? 'selected' : ''; ?>>
                                Berobat Jalan
                            </option>
                            <option value="inpatient" <?= ($medical_record['care_type'] ?? (!empty($medical_record['inpatient_recommended']) ? 'inpatient' : 'outpatient')) === 'inpatient' ? 'selected' : ''; ?>>
                                Rawat Inap
                            </option>
                            <option value="referral" <?= ($medical_record['care_type'] ?? 'outpatient') === 'referral' ? 'selected' : ''; ?>>
                                Rujukan ke Dokter Spesialis / Poli Lain
                            </option>
                        </select>
                        <small class="text-muted">Pilih berobat jalan jika pasien cukup menjalani pengobatan dan kontrol tanpa rawat inap atau rujukan.</small>
                    </div>

                    <div class="col-12" id="outpatient-fields">
                        <div class="p-3 rounded-3" style="background:#f5f9fb;">
                            <strong><i class="bi bi-hospital me-1"></i> Berobat Jalan</strong>
                            <p class="mb-0 mt-1 text-muted">Pasien dapat pulang, menjalani pengobatan sesuai resep, dan melakukan kontrol sesuai jadwal dokter.</p>
                        </div>
                    </div>

                    <div class="col-12" id="inpatient-fields" hidden>
                        <div class="row g-3 p-3 rounded-3" style="background:#f5f9fb;">
                            <div class="col-12">
                                <strong><i class="bi bi-bed me-1"></i> Rekomendasi Rawat Inap</strong>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Lama Rawat Inap (hari)</label>
                                <input type="number" min="1" max="365" name="inpatient_days" class="form-control"
                                       value="<?= max(1, (int) ($medical_record['inpatient_days'] ?? 1)); ?>">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Rekomendasi Kelas Kamar</label>
                                <select name="recommended_room_class" class="form-select">
                                    <option value="">Pilih kelas kamar</option>
                                    <?php foreach (['VIP', 'Kelas 1', 'Kelas 2', 'Kelas 3'] as $roomClass): ?>
                                        <option value="<?= htmlspecialchars($roomClass); ?>"
                                            <?= ($medical_record['recommended_room_class'] ?? '') === $roomClass ? 'selected' : ''; ?>>
                                            <?= htmlspecialchars($roomClass); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-12 text-muted small">Rekomendasi ini menjadi dasar tindak lanjut admin. Penempatan kamar tetap dilakukan oleh admin sesuai ketersediaan.</div>
                        </div>
                    </div>

                    <div class="col-12" id="referral-fields" hidden>
                        <div class="row g-3 p-3 rounded-3" style="background:#f5f9fb;">
                            <div class="col-12">
                                <strong><i class="bi bi-arrow-left-right me-1"></i> Detail Rujukan</strong>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Tujuan Spesialis / Poli</label>
                                <select name="referral_specialty" id="referral_specialty" class="form-select"
                                        onchange="toggleOtherReferral()">
                                    <?php
                                    $referralOptions = [
                                        'Penyakit Dalam', 'Jantung dan Pembuluh Darah', 'Saraf / Neurologi',
                                        'Bedah Umum', 'Anak', 'Kebidanan dan Kandungan', 'Mata',
                                        'THT-KL', 'Kulit dan Kelamin', 'Paru', 'Ortopedi',
                                        'Urologi', 'Kesehatan Jiwa', 'Rehabilitasi Medik', 'Gigi dan Mulut',
                                        'Gizi Klinik', 'Lainnya'
                                    ];
                                    $savedReferral = $medical_record['referral_specialty'] ?? '';
                                    ?>
                                    <option value="">Pilih tujuan rujukan</option>
                                    <?php foreach ($referralOptions as $specialty): ?>
                                        <option value="<?= htmlspecialchars($specialty); ?>"
                                            <?= ($savedReferral === $specialty || ($specialty === 'Lainnya' && $savedReferral !== '' && !in_array($savedReferral, $referralOptions, true))) ? 'selected' : ''; ?>>
                                            <?= htmlspecialchars($specialty); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-6" id="other-referral-field" hidden>
                                <label class="form-label">Nama Spesialis / Poli Lainnya</label>
                                <input type="text" name="referral_other_specialty" class="form-control"
                                       value="<?= htmlspecialchars(($savedReferral !== '' && !in_array($savedReferral, $referralOptions, true)) ? $savedReferral : ''); ?>"
                                       placeholder="Contoh: Onkologi">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Rumah Sakit / Fasilitas Tujuan (opsional)</label>
                                <input type="text" name="referral_destination" class="form-control"
                                       value="<?= htmlspecialchars($medical_record['referral_destination'] ?? ''); ?>"
                                       placeholder="Nama rumah sakit atau fasilitas kesehatan">
                            </div>
                            <div class="col-12">
                                <label class="form-label">Alasan / Catatan Rujukan</label>
                                <textarea name="referral_reason" class="form-control" rows="2"
                                          placeholder="Jelaskan alasan pasien perlu dirujuk"><?= htmlspecialchars($medical_record['referral_reason'] ?? ''); ?></textarea>
                            </div>
                        </div>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label">Lama Istirahat (hari)</label>
                        <input type="number" min="0" max="365" name="rest_days" class="form-control"
                               value="<?= (int) ($medical_record['rest_days'] ?? 0); ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Tanggal Mulai Istirahat</label>
                        <input type="date" name="rest_start_date" class="form-control"
                               value="<?= htmlspecialchars($medical_record['rest_start_date'] ?? ''); ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Tanggal Selesai Istirahat</label>
                        <input type="date" name="rest_end_date" class="form-control"
                               value="<?= htmlspecialchars($medical_record['rest_end_date'] ?? ''); ?>">
                    </div>
                    <div class="col-12">
                        <div class="form-check mt-2">
                            <input class="form-check-input" type="checkbox" id="approve_certificate"
                                   name="approve_certificate" value="1"
                                   <?= !empty($medical_record['certificate_approved_at']) ? 'checked' : ''; ?>>
                            <label class="form-check-label fw-semibold" for="approve_certificate">
                                Sahkan surat dokter setelah data diperiksa
                            </label>
                        </div>
                    </div>
                </div>

                <script>
                function toggleCareFields() {
                    const type = document.getElementById('care_type').value;
                    document.getElementById('outpatient-fields').hidden = type !== 'outpatient';
                    document.getElementById('inpatient-fields').hidden = type !== 'inpatient';
                    document.getElementById('referral-fields').hidden = type !== 'referral';
                    toggleOtherReferral();
                }
                function toggleOtherReferral() {
                    const select = document.getElementById('referral_specialty');
                    const other = document.getElementById('other-referral-field');
                    if (select && other) other.hidden = select.value !== 'Lainnya';
                }
                document.addEventListener('DOMContentLoaded', toggleCareFields);
                </script>

                <button
                    type="submit"
                    name="save_examination"
                    class="btn btn-primary mt-4">

                    Simpan Pemeriksaan

                </button>

            </form>

        </div>


        <!-- RESEP -->

        <div class="card-box">

            <div class="section-heading">
                <div class="section-icon">💊</div>
                <div><h2>Resep Obat</h2><p>Tentukan obat dan aturan pakai untuk diteruskan ke apotek.</p></div>
            </div>

            <?php if (!$medical_record): ?>

                <div class="alert alert-warning">

                    Simpan pemeriksaan terlebih dahulu
                    sebelum membuat resep.

                </div>

            <?php else: ?>

                <form method="POST">

                    <input type="hidden"
                           name="registration_id"
                           value="<?= $registration_id; ?>">

                    <div class="row g-3">

                        <div class="col-md-5">

                            <label class="form-label">
                                Obat
                            </label>

                            <select
                                name="medicine_id"
                                class="form-select"
                                required>

                                <option value="">
                                    -- Pilih Obat --
                                </option>

                                <?php foreach ($medicines as $medicine): ?>

                                    <option value="<?= $medicine['id']; ?>">

                                        <?= htmlspecialchars($medicine['name']); ?>

                                        -
                                        Stok:
                                        <?= $medicine['stock']; ?>

                                        <?= htmlspecialchars($medicine['unit']); ?>

                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>


                        <div class="col-md-2">

                            <label class="form-label">
                                Jumlah
                            </label>

                            <input
                                type="number"
                                name="quantity"
                                class="form-control"
                                min="1"
                                required>

                        </div>


                        <div class="col-md-5">

                            <label class="form-label">
                                Dosis
                            </label>

                            <input
                                type="text"
                                name="dosage"
                                class="form-control"
                                placeholder="Contoh: 3 x 1 tablet"
                                required>

                        </div>


                        <div class="col-md-6">

                            <label class="form-label">
                                Aturan Pakai
                            </label>

                            <input
                                type="text"
                                name="instruction"
                                class="form-control"
                                placeholder="Sesudah makan"
                                required>

                        </div>


                        <div class="col-md-6">

                            <label class="form-label">
                                Catatan Resep
                            </label>

                            <input
                                type="text"
                                name="prescription_notes"
                                class="form-control"
                                placeholder="Catatan tambahan">

                        </div>

                    </div>


                    <button
                        type="submit"
                        name="save_prescription"
                        class="btn btn-success mt-4">

                        Kirim Resep ke Apotek

                    </button>

                </form>


                <?php if (!empty($prescription_details)): ?>

                    <hr class="my-4">

                    <h6>
                        Resep yang Sudah Dibuat
                    </h6>

                    <div class="table-responsive">

                        <table class="table">

                            <thead>

                                <tr>

                                    <th>Obat</th>
                                    <th>Jumlah</th>
                                    <th>Dosis</th>
                                    <th>Aturan Pakai</th>

                                </tr>

                            </thead>

                            <tbody>

                            <?php foreach (
                                $prescription_details
                                as $detail
                            ): ?>

                                <tr>

                                    <td>
                                        <?= htmlspecialchars(
                                            $detail['medicine_name']
                                        ); ?>
                                    </td>

                                    <td>
                                        <?= $detail['quantity']; ?>

                                        <?= htmlspecialchars(
                                            $detail['unit']
                                        ); ?>
                                    </td>

                                    <td>
                                        <?= htmlspecialchars(
                                            $detail['dosage']
                                        ); ?>
                                    </td>

                                    <td>
                                        <?= htmlspecialchars(
                                            $detail['instruction']
                                        ); ?>
                                    </td>

                                </tr>

                            <?php endforeach; ?>

                            </tbody>

                        </table>

                    </div>

                <?php endif; ?>

            <?php endif; ?>

        </div>


        <!-- LABORATORIUM -->

        <div class="card-box">

            <div class="section-heading">
                <div class="section-icon">🧪</div>
                <div><h2>Permintaan Laboratorium</h2><p>Pilih jenis pemeriksaan laboratorium yang dibutuhkan.</p></div>
            </div>

            <?php if (!$medical_record): ?>

                <div class="alert alert-warning">

                    Simpan pemeriksaan terlebih dahulu.

                </div>

            <?php else: ?>

                <form method="POST">

                    <input type="hidden"
                           name="registration_id"
                           value="<?= $registration_id; ?>">

                    <div class="row g-3">

                        <div class="col-md-8">

                            <label class="form-label">
                                Jenis Pemeriksaan
                            </label>

                            <select
                                name="test_id"
                                class="form-select"
                                required>

                                <option value="">
                                    -- Pilih Pemeriksaan --
                                </option>

                                <?php foreach (
                                    $laboratory_tests
                                    as $test
                                ): ?>

                                    <option value="<?= $test['id']; ?>">

                                        <?= htmlspecialchars(
                                            $test['name']
                                        ); ?>

                                        -
                                        Rp
                                        <?= number_format(
                                            $test['price'],
                                            0,
                                            ',',
                                            '.'
                                        ); ?>

                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>


                        <div class="col-md-4 d-flex align-items-end">

                            <button
                                type="submit"
                                name="save_lab"
                                class="btn btn-info text-white w-100">

                                Minta Pemeriksaan Lab

                            </button>

                        </div>

                    </div>

                </form>

            <?php endif; ?>

        </div>


        <a href="dashboard.php"
           class="btn btn-secondary">

            ← Kembali ke Daftar Pasien

        </a>

    <?php endif; ?>

    <div class="footer-note">© <?= date("Y"); ?> RS SKM Hospital · Sistem Informasi Rumah Sakit</div>
</div>

</body>
</html>