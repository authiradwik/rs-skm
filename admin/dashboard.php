<?php
session_start();

require_once __DIR__ . "/../config/database.php";

if (
    !isset($_SESSION['user_id']) ||
    $_SESSION['role'] !== 'admin'
) {
    header("Location: ../auth/login.php");
    exit;
}

$message = "";
$message_type = "success";

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

/*
|--------------------------------------------------------------------------
| KELOLA AKUN PASIEN
|--------------------------------------------------------------------------
| Tombol "Hapus Akun" menonaktifkan akses login pasien. Data pasien dan
| riwayat medis tidak dihapus agar relasi database tetap aman.
*/
if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    isset($_POST['delete_patient_account'])
) {
    $_GET['tab'] = 'patients';
    $csrf_token = $_POST['csrf_token'] ?? '';
    $patient_user_id = filter_input(INPUT_POST, 'user_id', FILTER_VALIDATE_INT);

    if (!is_string($csrf_token) || !hash_equals($_SESSION['csrf_token'], $csrf_token)) {
        $message = "Permintaan tidak valid. Muat ulang halaman lalu coba lagi.";
        $message_type = "danger";
    } elseif (!$patient_user_id || $patient_user_id <= 0) {
        $message = "Akun pasien tidak valid.";
        $message_type = "danger";
    } else {
        $stmt = $conn->prepare("
            UPDATE users
            SET status = 'inactive'
            WHERE id = ? AND role = 'patient' AND status = 'active'
        ");

        if (!$stmt) {
            $message = "Gagal menyiapkan proses penonaktifan akun.";
            $message_type = "danger";
        } else {
            $stmt->bind_param("i", $patient_user_id);

            if ($stmt->execute()) {
                if ($stmt->affected_rows > 0) {
                    $message = "Akun pasien berhasil dinonaktifkan. Data dan riwayat medis tetap tersimpan.";
                    $message_type = "success";
                } else {
                    $message = "Akun pasien tidak ditemukan atau sudah nonaktif.";
                    $message_type = "warning";
                }
            } else {
                $message = "Akun pasien gagal dinonaktifkan.";
                $message_type = "danger";
            }
            $stmt->close();
        }
    }
}

/*
|--------------------------------------------------------------------------
| TAB AKTIF
|--------------------------------------------------------------------------
*/

$active_tab = $_GET['tab'] ?? 'dashboard';

$allowed_tabs = [
    'dashboard',
    'doctors',
    'patients',
    'polyclinics',
    'rooms',
    'inpatient',
    'laboratory',
    'registrations',
    'bills',
    'payments'
];

if (!in_array($active_tab, $allowed_tabs, true)) {
    $active_tab = 'dashboard';
}


/*
|--------------------------------------------------------------------------
| PERMOHONAN RAWAT INAP LANGSUNG
|--------------------------------------------------------------------------
*/
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (isset($_POST['approve_inpatient']) || isset($_POST['reject_inpatient']) || isset($_POST['complete_inpatient']))) {
    $_GET['tab'] = 'inpatient';
    $active_tab = 'inpatient';
    $token = $_POST['csrf_token'] ?? '';
    $requestId = (int)($_POST['request_id'] ?? 0);

    if (!is_string($token) || !hash_equals($_SESSION['csrf_token'], $token) || $requestId <= 0) {
        $message = 'Permintaan tidak valid. Muat ulang halaman lalu coba lagi.';
        $message_type = 'danger';
    } elseif (isset($_POST['reject_inpatient'])) {
        $stmt = $conn->prepare("UPDATE inpatient_admissions SET status = 'rejected', admin_note = ?, updated_at = NOW() WHERE id = ? AND status = 'pending'");
        $note = trim($_POST['admin_note'] ?? '');
        $stmt->bind_param('si', $note, $requestId);
        if ($stmt->execute() && $stmt->affected_rows > 0) {
            $message = 'Permohonan rawat inap berhasil ditolak.';
        } else {
            $message = 'Permohonan tidak ditemukan atau sudah diproses.';
            $message_type = 'warning';
        }
        $stmt->close();
    } elseif (isset($_POST['complete_inpatient'])) {
        $conn->begin_transaction();
        try {
            $stmt = $conn->prepare("SELECT room_id, status FROM inpatient_admissions WHERE id = ? FOR UPDATE");
            $stmt->bind_param('i', $requestId);
            $stmt->execute();
            $admission = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if (!$admission || $admission['status'] !== 'approved' || empty($admission['room_id'])) {
                throw new Exception('Data rawat inap tidak berstatus aktif.');
            }
            $roomId = (int)$admission['room_id'];
            $stmt = $conn->prepare("UPDATE rooms SET status = 'available' WHERE id = ? AND status = 'occupied'");
            $stmt->bind_param('i', $roomId);
            $stmt->execute();
            if ($stmt->affected_rows !== 1) throw new Exception('Status kamar tidak dapat diperbarui.');
            $stmt->close();
            $stmt = $conn->prepare("UPDATE inpatient_admissions SET status = 'completed', discharge_date = CURDATE(), updated_at = NOW() WHERE id = ? AND status = 'approved'");
            $stmt->bind_param('i', $requestId);
            $stmt->execute();
            if ($stmt->affected_rows !== 1) throw new Exception('Data rawat inap gagal diselesaikan.');
            $stmt->close();
            $conn->commit();
            $message = 'Rawat inap selesai dan kamar dikembalikan menjadi tersedia.';
        } catch (Throwable $e) {
            $conn->rollback();
            $message = $e->getMessage();
            $message_type = 'danger';
        }
    } else {
        $roomId = (int)($_POST['room_id'] ?? 0);
        $conn->begin_transaction();
        try {
            $stmt = $conn->prepare("SELECT id, preferred_class, status FROM inpatient_admissions WHERE id = ? FOR UPDATE");
            $stmt->bind_param('i', $requestId);
            $stmt->execute();
            $request = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if (!$request || $request['status'] !== 'pending') throw new Exception('Permohonan tidak ditemukan atau sudah diproses.');
            $stmt = $conn->prepare("SELECT id, class, status FROM rooms WHERE id = ? FOR UPDATE");
            $stmt->bind_param('i', $roomId);
            $stmt->execute();
            $room = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if (!$room || $room['status'] !== 'available') throw new Exception('Kamar tidak tersedia. Silakan pilih kamar lain.');
            if ($room['class'] !== $request['preferred_class']) throw new Exception('Kelas kamar tidak sesuai dengan permohonan pasien.');
            $stmt = $conn->prepare("UPDATE rooms SET status = 'occupied' WHERE id = ? AND status = 'available'");
            $stmt->bind_param('i', $roomId);
            $stmt->execute();
            if ($stmt->affected_rows !== 1) throw new Exception('Kamar baru saja digunakan pasien lain.');
            $stmt->close();
            $note = trim($_POST['admin_note'] ?? '');
            $stmt = $conn->prepare("UPDATE inpatient_admissions SET room_id = ?, status = 'approved', admin_note = ?, approved_at = NOW(), updated_at = NOW() WHERE id = ? AND status = 'pending'");
            $stmt->bind_param('isi', $roomId, $note, $requestId);
            $stmt->execute();
            if ($stmt->affected_rows !== 1) throw new Exception('Permohonan gagal diperbarui.');
            $stmt->close();
            $conn->commit();
            $message = 'Permohonan disetujui dan kamar berhasil ditetapkan.';
        } catch (Throwable $e) {
            $conn->rollback();
            $message = $e->getMessage();
            $message_type = 'danger';
        }
    }
}

/*
|--------------------------------------------------------------------------
| TAMBAH DOKTER
|--------------------------------------------------------------------------
*/

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    isset($_POST['add_doctor'])
) {

    $name = trim($_POST['name'] ?? '');
    $username = trim($_POST['username'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $specialization_id = (int) ($_POST['specialization_id'] ?? 0);
    $sip_number = trim($_POST['sip_number'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $experience = trim($_POST['experience'] ?? '');
    $description = trim($_POST['description'] ?? '');

    if (
        $name === '' ||
        $username === '' ||
        $email === '' ||
        $password === '' ||
        $specialization_id <= 0
    ) {

        $message = "Data dokter dan akun wajib diisi.";
        $message_type = "danger";

    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {

        $message = "Format email tidak valid.";
        $message_type = "danger";

    } elseif (strlen($password) < 6) {

        $message = "Password minimal 6 karakter.";
        $message_type = "danger";

    } else {

        $stmt = $conn->prepare("
            SELECT id
            FROM users
            WHERE username = ?
               OR email = ?
            LIMIT 1
        ");

        $stmt->bind_param(
            "ss",
            $username,
            $email
        );

        $stmt->execute();

        $existing_user = $stmt->get_result()->fetch_assoc();

        if ($existing_user) {

            $message = "Username atau email sudah digunakan.";
            $message_type = "danger";

        } else {

            $hashed_password = password_hash(
                $password,
                PASSWORD_DEFAULT
            );

            $conn->begin_transaction();

            try {

                /*
                |--------------------------------------------------------------------------
                | BUAT AKUN DOKTER
                |--------------------------------------------------------------------------
                */

                $stmt = $conn->prepare("
                    INSERT INTO users
                    (
                        username,
                        email,
                        password,
                        role,
                        status
                    )
                    VALUES (?, ?, ?, 'doctor', 'active')
                ");

                $stmt->bind_param(
                    "sss",
                    $username,
                    $email,
                    $hashed_password
                );

                $stmt->execute();

                $user_id = $conn->insert_id;


                /*
                |--------------------------------------------------------------------------
                | BUAT DATA DOKTER
                |--------------------------------------------------------------------------
                */

                $status = 'active';

                $stmt = $conn->prepare("
                    INSERT INTO doctors
                    (
                        user_id,
                        specialization_id,
                        name,
                        sip_number,
                        phone,
                        experience,
                        description,
                        status
                    )
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                ");

                $stmt->bind_param(
                    "iissssss",
                    $user_id,
                    $specialization_id,
                    $name,
                    $sip_number,
                    $phone,
                    $experience,
                    $description,
                    $status
                );

                $stmt->execute();

                $conn->commit();

                $message = "Dokter dan akun login berhasil dibuat.";
                $active_tab = 'doctors';

            } catch (Exception $e) {

                $conn->rollback();

                $message = "Gagal membuat data dokter.";
                $message_type = "danger";
            }
        }
    }
}


/*
|--------------------------------------------------------------------------
| EDIT, NONAKTIFKAN, DAN AKTIFKAN DOKTER
|--------------------------------------------------------------------------
*/
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_doctor'])) {
    $doctor_id = (int) ($_POST['doctor_id'] ?? 0);
    $name = trim($_POST['name'] ?? '');
    $specialization_id = (int) ($_POST['specialization_id'] ?? 0);
    $sip_number = trim($_POST['sip_number'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $experience = trim($_POST['experience'] ?? '');
    $description = trim($_POST['description'] ?? '');

    if ($doctor_id > 0 && $name !== '' && $specialization_id > 0) {
        $stmt = $conn->prepare("UPDATE doctors SET name = ?, specialization_id = ?, sip_number = ?, phone = ?, experience = ?, description = ? WHERE id = ?");
        $stmt->bind_param("sissssi", $name, $specialization_id, $sip_number, $phone, $experience, $description, $doctor_id);
        if ($stmt->execute()) {
            $message = "Data dokter berhasil diperbarui.";
            $message_type = "success";
        } else {
            $message = "Data dokter gagal diperbarui.";
            $message_type = "danger";
        }
    } else {
        $message = "Nama dan spesialisasi dokter wajib diisi.";
        $message_type = "danger";
    }
    $active_tab = 'doctors';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && (isset($_POST['deactivate_doctor']) || isset($_POST['activate_doctor']))) {
    $doctor_id = (int) ($_POST['doctor_id'] ?? 0);
    $new_status = isset($_POST['activate_doctor']) ? 'active' : 'inactive';
    if ($doctor_id > 0) {
        $stmt = $conn->prepare("UPDATE doctors SET status = ? WHERE id = ?");
        $stmt->bind_param("si", $new_status, $doctor_id);
        if ($stmt->execute()) {
            // Sinkronkan status akun login dengan status data dokter.
            $user_stmt = $conn->prepare("UPDATE users u INNER JOIN doctors d ON d.user_id = u.id SET u.status = ? WHERE d.id = ?");
            $user_stmt->bind_param("si", $new_status, $doctor_id);
            $user_stmt->execute();
            $message = $new_status === 'active' ? "Dokter berhasil diaktifkan kembali." : "Dokter berhasil dinonaktifkan.";
            $message_type = "success";
        } else {
            $message = "Status dokter gagal diperbarui.";
            $message_type = "danger";
        }
    }
    $active_tab = 'doctors';
}


/*
|--------------------------------------------------------------------------
| TAMBAH PASIEN BPJS
|--------------------------------------------------------------------------
*/

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    isset($_POST['add_bpjs_patient'])
) {

    $name = trim($_POST['name'] ?? '');
    $nik = trim($_POST['nik'] ?? '');
    $bpjs_number = preg_replace('/\D/', '', $_POST['bpjs_number'] ?? '');
    $gender = $_POST['gender'] ?? '';
    $birth_date = $_POST['birth_date'] ?? '';
    $phone = trim($_POST['phone'] ?? '');
    $address = trim($_POST['address'] ?? '');
    $blood_type = trim($_POST['blood_type'] ?? '');

    if ($name === '' || $nik === '' || $bpjs_number === '' || $gender === '' || $birth_date === '') {

        $message = "Nama, NIK, BPJS, jenis kelamin, dan tanggal lahir wajib diisi.";
        $message_type = "danger";

    } elseif (!preg_match('/^\d{10,20}$/', $bpjs_number)) {

        $message = "Nomor BPJS harus berupa 10-20 digit angka.";
        $message_type = "danger";

    } elseif (!preg_match('/^\d{10,20}$/', preg_replace('/\D/', '', $nik))) {

        $message = "NIK harus berupa 10-20 digit angka.";
        $message_type = "danger";

    } else {

        $stmt = $conn->prepare("
            SELECT id
            FROM patients
            WHERE bpjs_number = ?
               OR nik = ?
            LIMIT 1
        ");

        $stmt->bind_param("ss", $bpjs_number, $nik);
        $stmt->execute();
        $existing_patient = $stmt->get_result()->fetch_assoc();

        if ($existing_patient) {

            $message = "Nomor BPJS atau NIK sudah terdaftar.";
            $message_type = "danger";

        } else {

            $conn->begin_transaction();

            try {

                $digits = $bpjs_number;
                $username = 'bpjs_' . $digits;
                $email = 'bpjs.' . $digits . '@rsskm.local';
                $random_password = password_hash(
                    bin2hex(random_bytes(16)),
                    PASSWORD_DEFAULT
                );

                $stmt = $conn->prepare("
                    SELECT id
                    FROM users
                    WHERE username = ?
                       OR email = ?
                    LIMIT 1
                ");
                $stmt->bind_param("ss", $username, $email);
                $stmt->execute();

                if ($stmt->get_result()->fetch_assoc()) {
                    throw new Exception("Akun BPJS sudah tersedia.");
                }

                $stmt = $conn->prepare("
                    INSERT INTO users
                    (username, email, password, role, status)
                    VALUES (?, ?, ?, 'patient', 'active')
                ");
                $stmt->bind_param("sss", $username, $email, $random_password);
                $stmt->execute();

                $user_id = $conn->insert_id;
                $patient_type = 'bpjs';
                $temporary_rm = 'TMP' . date('YmdHis') . random_int(100, 999);

                $stmt = $conn->prepare("
                    INSERT INTO patients
                    (
                        user_id,
                        medical_record_number,
                        nik,
                        name,
                        gender,
                        birth_date,
                        phone,
                        address,
                        blood_type,
                        bpjs_number,
                        patient_type
                    )
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");

                $stmt->bind_param(
                    "issssssssss",
                    $user_id,
                    $temporary_rm,
                    $nik,
                    $name,
                    $gender,
                    $birth_date,
                    $phone,
                    $address,
                    $blood_type,
                    $bpjs_number,
                    $patient_type
                );
                $stmt->execute();

                $patient_id = $conn->insert_id;
                $medical_record_number = 'RM' . str_pad($patient_id, 6, '0', STR_PAD_LEFT);

                $stmt = $conn->prepare("
                    UPDATE patients
                    SET medical_record_number = ?
                    WHERE id = ?
                ");
                $stmt->bind_param("si", $medical_record_number, $patient_id);
                $stmt->execute();

                $conn->commit();

                $message = "Pasien BPJS berhasil ditambahkan. Login menggunakan nomor BPJS dan kode validasi.";
                $active_tab = 'patients';

            } catch (Throwable $e) {

                $conn->rollback();

                $message = "Gagal menambahkan pasien BPJS.";
                $message_type = "danger";
            }
        }
    }
}


/*
|--------------------------------------------------------------------------
| TAMBAH POLIKLINIK
|--------------------------------------------------------------------------
*/

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    isset($_POST['add_polyclinic'])
) {

    $name = trim($_POST['name'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $location = trim($_POST['location'] ?? '');

    if ($name === '') {

        $message = "Nama poliklinik wajib diisi.";
        $message_type = "danger";

    } else {

        $status = 'active';

        $stmt = $conn->prepare("
            INSERT INTO polyclinics
            (
                name,
                description,
                location,
                status
            )
            VALUES (?, ?, ?, ?)
        ");

        $stmt->bind_param(
            "ssss",
            $name,
            $description,
            $location,
            $status
        );

        if ($stmt->execute()) {

            $message = "Poliklinik berhasil ditambahkan.";
            $active_tab = 'polyclinics';

        } else {

            $message = "Gagal menambahkan poliklinik.";
            $message_type = "danger";
        }
    }
}


/*
|--------------------------------------------------------------------------
| TAMBAH KAMAR
|--------------------------------------------------------------------------
*/

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    isset($_POST['add_room'])
) {

    $room_number = trim($_POST['room_number'] ?? '');
    $class = $_POST['class'] ?? '';
    $floor = trim($_POST['floor'] ?? '');
    $price_per_day = (float) ($_POST['price_per_day'] ?? 0);

    $allowed_classes = [
        'VIP',
        'Kelas 1',
        'Kelas 2',
        'Kelas 3'
    ];

    if (
        $room_number === '' ||
        !in_array($class, $allowed_classes, true)
    ) {

        $message = "Data kamar belum lengkap.";
        $message_type = "danger";

    } else {

        $status = 'available';

        $stmt = $conn->prepare("
            INSERT INTO rooms
            (
                room_number,
                class,
                floor,
                price_per_day,
                status
            )
            VALUES (?, ?, ?, ?, ?)
        ");

        $stmt->bind_param(
            "sssds",
            $room_number,
            $class,
            $floor,
            $price_per_day,
            $status
        );

        if ($stmt->execute()) {

            $message = "Kamar berhasil ditambahkan.";
            $active_tab = 'rooms';

        } else {

            $message = "Gagal menambahkan kamar.";
            $message_type = "danger";
        }
    }
}


/*
|--------------------------------------------------------------------------
| UPDATE STATUS KAMAR
|--------------------------------------------------------------------------
*/

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    isset($_POST['update_room_status'])
) {

    $room_id = (int) ($_POST['room_id'] ?? 0);
    $room_status = $_POST['room_status'] ?? '';

    $allowed_status = [
        'available',
        'occupied',
        'maintenance'
    ];

    if (
        $room_id > 0 &&
        in_array($room_status, $allowed_status, true)
    ) {

        $stmt = $conn->prepare("
            UPDATE rooms
            SET status = ?
            WHERE id = ?
        ");

        $stmt->bind_param(
            "si",
            $room_status,
            $room_id
        );

        $stmt->execute();

        $message = "Status kamar berhasil diperbarui.";
        $active_tab = 'rooms';
    }
}


/*
|--------------------------------------------------------------------------
| TAMBAH PEMERIKSAAN LAB
|--------------------------------------------------------------------------
*/

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    isset($_POST['add_lab_test'])
) {

    $name = trim($_POST['name'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $normal_range = trim($_POST['normal_range'] ?? '');
    $price = (float) ($_POST['price'] ?? 0);

    if ($name === '') {

        $message = "Nama pemeriksaan wajib diisi.";
        $message_type = "danger";

    } else {

        $status = 'active';

        $stmt = $conn->prepare("
            INSERT INTO laboratory_tests
            (
                name,
                description,
                normal_range,
                price,
                status
            )
            VALUES (?, ?, ?, ?, ?)
        ");

        $stmt->bind_param(
            "sssds",
            $name,
            $description,
            $normal_range,
            $price,
            $status
        );

        if ($stmt->execute()) {

            $message = "Pemeriksaan laboratorium berhasil ditambahkan.";
            $active_tab = 'laboratory';

        } else {

            $message = "Gagal menambahkan pemeriksaan laboratorium.";
            $message_type = "danger";
        }
    }
}


/*
|--------------------------------------------------------------------------
| VERIFIKASI PEMBAYARAN
|--------------------------------------------------------------------------
*/

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    isset($_POST['verify_payment'])
) {

    $payment_id = (int) ($_POST['payment_id'] ?? 0);
    $payment_status = $_POST['payment_status'] ?? '';

    if (
        $payment_id <= 0 ||
        !in_array(
            $payment_status,
            ['verified', 'rejected'],
            true
        )
    ) {

        $message = "Data pembayaran tidak valid.";
        $message_type = "danger";

    } else {

        $conn->begin_transaction();

        try {

            /*
            |--------------------------------------------------------------------------
            | Ambil bill
            |--------------------------------------------------------------------------
            */

            $stmt = $conn->prepare("
                SELECT bill_id, amount
                FROM payments
                WHERE id = ?
                LIMIT 1
            ");

            $stmt->bind_param(
                "i",
                $payment_id
            );

            $stmt->execute();

            $payment = $stmt->get_result()->fetch_assoc();

            if (!$payment) {
                throw new Exception("Pembayaran tidak ditemukan.");
            }

            /*
            |--------------------------------------------------------------------------
            | Update pembayaran
            |--------------------------------------------------------------------------
            */

            $stmt = $conn->prepare("
                UPDATE payments
                SET
                    status = ?,
                    payment_date = NOW()
                WHERE id = ?
            ");

            $stmt->bind_param(
                "si",
                $payment_status,
                $payment_id
            );

            $stmt->execute();


            /*
            |--------------------------------------------------------------------------
            | Update tagihan
            |--------------------------------------------------------------------------
            */

            if ($payment_status === 'verified') {

                $bill_status = 'paid';

            } else {

                $bill_status = 'unpaid';
            }

            $stmt = $conn->prepare("
                UPDATE bills
                SET
                    status = ?,
                    updated_at = NOW()
                WHERE id = ?
            ");

            $stmt->bind_param(
                "si",
                $bill_status,
                $payment['bill_id']
            );

            $stmt->execute();

            $conn->commit();

            if ($payment_status === 'verified') {

                $message = "Pembayaran berhasil diverifikasi.";

            } else {

                $message = "Pembayaran ditolak.";

            }

            $active_tab = 'payments';

        } catch (Exception $e) {

            $conn->rollback();

            $message = "Gagal memproses pembayaran.";
            $message_type = "danger";
        }
    }
}


/*
|--------------------------------------------------------------------------
| STATISTIK
|--------------------------------------------------------------------------
*/

function getCount($conn, $sql)
{
    $result = $conn->query($sql);

    if (!$result) {
        return 0;
    }

    $row = $result->fetch_assoc();

    return (int) ($row['total'] ?? 0);
}

$total_doctors = getCount(
    $conn,
    "SELECT COUNT(*) AS total FROM doctors WHERE status = 'active'"
);

$total_patients = getCount(
    $conn,
    "SELECT COUNT(*) AS total FROM patients"
);

$total_polyclinics = getCount(
    $conn,
    "SELECT COUNT(*) AS total FROM polyclinics WHERE status = 'active'"
);

$total_rooms = getCount(
    $conn,
    "SELECT COUNT(*) AS total FROM rooms"
);

$total_today = getCount(
    $conn,
    "SELECT COUNT(*) AS total
     FROM registrations
     WHERE registration_date = CURDATE()"
);

$total_unpaid = getCount(
    $conn,
    "SELECT COUNT(*) AS total
     FROM bills
     WHERE status IN ('unpaid','pending')"
);

$total_pending_payments = getCount(
    $conn,
    "SELECT COUNT(*) AS total
     FROM payments
     WHERE status = 'pending'"
);


/*
|--------------------------------------------------------------------------
| DATA DOKTER
|--------------------------------------------------------------------------
*/

$doctors = [];

$result = $conn->query("
    SELECT
        d.*,
        s.name AS specialization,
        u.username,
        u.email
    FROM doctors d

    LEFT JOIN specializations s
        ON s.id = d.specialization_id

    LEFT JOIN users u
        ON u.id = d.user_id

    ORDER BY d.name ASC
");

if ($result) {

    while ($row = $result->fetch_assoc()) {
        $doctors[] = $row;
    }
}


/*
|--------------------------------------------------------------------------
| DATA SPESIALISASI
|--------------------------------------------------------------------------
*/

$specializations = [];

$result = $conn->query("
    SELECT id, name
    FROM specializations
    ORDER BY name ASC
");

if ($result) {

    while ($row = $result->fetch_assoc()) {
        $specializations[] = $row;
    }
}


/*
|--------------------------------------------------------------------------
| DATA PASIEN
|--------------------------------------------------------------------------
*/

$patients = [];

$result = $conn->query("
    SELECT
        p.*,
        u.username,
        u.email,
        u.status AS account_status
    FROM patients p
    INNER JOIN users u
        ON u.id = p.user_id
    ORDER BY p.created_at DESC
");

if ($result) {

    while ($row = $result->fetch_assoc()) {
        $patients[] = $row;
    }
}


/*
|--------------------------------------------------------------------------
| DATA POLIKLINIK
|--------------------------------------------------------------------------
*/

$polyclinics = [];

$result = $conn->query("
    SELECT *
    FROM polyclinics
    ORDER BY name ASC
");

if ($result) {

    while ($row = $result->fetch_assoc()) {
        $polyclinics[] = $row;
    }
}


/*
|--------------------------------------------------------------------------
| DATA KAMAR
|--------------------------------------------------------------------------
*/

$rooms = [];

$result = $conn->query("
    SELECT *
    FROM rooms
    ORDER BY
        CASE
            WHEN status = 'available' THEN 1
            WHEN status = 'occupied' THEN 2
            ELSE 3
        END,
        room_number ASC
");

if ($result) {

    while ($row = $result->fetch_assoc()) {
        $rooms[] = $row;
    }
}


/*
|--------------------------------------------------------------------------
| DATA PERMOHONAN RAWAT INAP
|--------------------------------------------------------------------------
*/
$inpatient_requests = [];
$result = $conn->query("SELECT ia.*, p.name AS patient_name, p.phone AS patient_phone, d.name AS doctor_name, r.room_number, r.floor AS room_floor, r.price_per_day FROM inpatient_admissions ia INNER JOIN patients p ON p.id = ia.patient_id LEFT JOIN doctors d ON d.id = ia.preferred_doctor_id LEFT JOIN rooms r ON r.id = ia.room_id ORDER BY FIELD(ia.status, 'pending', 'approved', 'rejected', 'completed'), ia.created_at DESC");
if ($result) {
    while ($row = $result->fetch_assoc()) $inpatient_requests[] = $row;
}
$available_inpatient_rooms = [];
$result = $conn->query("SELECT id, room_number, class, floor, price_per_day FROM rooms WHERE status = 'available' ORDER BY class, room_number");
if ($result) {
    while ($row = $result->fetch_assoc()) $available_inpatient_rooms[] = $row;
}

/*
|--------------------------------------------------------------------------
| DATA LAB
|--------------------------------------------------------------------------
*/

$laboratory_tests = [];

$result = $conn->query("
    SELECT *
    FROM laboratory_tests
    ORDER BY name ASC
");

if ($result) {

    while ($row = $result->fetch_assoc()) {
        $laboratory_tests[] = $row;
    }
}


/*
|--------------------------------------------------------------------------
| DATA PENDAFTARAN
|--------------------------------------------------------------------------
*/

$registrations = [];

$result = $conn->query("
    SELECT
        r.id,
        r.registration_number,
        r.registration_date,
        r.complaint,
        r.status,

        p.name AS patient_name,
        p.medical_record_number,

        d.name AS doctor_name,

        pc.name AS polyclinic_name,

        q.queue_number

    FROM registrations r

    INNER JOIN patients p
        ON p.id = r.patient_id

    INNER JOIN doctors d
        ON d.id = r.doctor_id

    INNER JOIN polyclinics pc
        ON pc.id = r.polyclinic_id

    LEFT JOIN queues q
        ON q.registration_id = r.id

    ORDER BY r.registration_date DESC, r.id DESC

    LIMIT 100
");

if ($result) {

    while ($row = $result->fetch_assoc()) {
        $registrations[] = $row;
    }
}


/*
|--------------------------------------------------------------------------
| DATA TAGIHAN
|--------------------------------------------------------------------------
*/

$bills = [];

$result = $conn->query("
    SELECT
        b.*,

        p.name AS patient_name,
        p.medical_record_number,

        r.registration_number

    FROM bills b

    INNER JOIN patients p
        ON p.id = b.patient_id

    LEFT JOIN registrations r
        ON r.id = b.registration_id

    ORDER BY b.created_at DESC

    LIMIT 100
");

if ($result) {

    while ($row = $result->fetch_assoc()) {
        $bills[] = $row;
    }
}


/*
|--------------------------------------------------------------------------
| DATA PEMBAYARAN
|--------------------------------------------------------------------------
*/

$payments = [];

$result = $conn->query("
    SELECT
        pay.*,

        b.bill_number,
        b.total AS bill_total,

        p.name AS patient_name,
        p.medical_record_number

    FROM payments pay

    INNER JOIN bills b
        ON b.id = pay.bill_id

    INNER JOIN patients p
        ON p.id = b.patient_id

    ORDER BY
        CASE
            WHEN pay.status = 'pending' THEN 1
            ELSE 2
        END,
        pay.created_at DESC

    LIMIT 100
");

if ($result) {

    while ($row = $result->fetch_assoc()) {
        $payments[] = $row;
    }
}


/*
|--------------------------------------------------------------------------
| HELPER
|--------------------------------------------------------------------------
*/

function roomStatusLabel($status)
{
    $labels = [
        'available' => 'Tersedia',
        'occupied' => 'Terisi',
        'maintenance' => 'Perbaikan'
    ];

    return $labels[$status] ?? ucfirst($status);
}


function roomStatusClass($status)
{
    $classes = [
        'available' => 'success',
        'occupied' => 'danger',
        'maintenance' => 'warning'
    ];

    return $classes[$status] ?? 'secondary';
}


function paymentStatusLabel($status)
{
    $labels = [
        'pending' => 'Menunggu Verifikasi',
        'verified' => 'Terverifikasi',
        'rejected' => 'Ditolak'
    ];

    return $labels[$status] ?? ucfirst($status);
}


function paymentStatusClass($status)
{
    $classes = [
        'pending' => 'warning',
        'verified' => 'success',
        'rejected' => 'danger'
    ];

    return $classes[$status] ?? 'secondary';
}


function billStatusLabel($status)
{
    $labels = [
        'unpaid' => 'Belum Bayar',
        'pending' => 'Menunggu',
        'paid' => 'Lunas',
        'cancelled' => 'Dibatalkan'
    ];

    return $labels[$status] ?? ucfirst($status);
}


function registrationStatusLabel($status)
{
    $labels = [
        'waiting' => 'Menunggu',
        'called' => 'Dipanggil',
        'examining' => 'Diperiksa',
        'completed' => 'Selesai',
        'cancelled' => 'Dibatalkan'
    ];

    return $labels[$status] ?? ucfirst($status);
}


function registrationStatusClass($status)
{
    $classes = [
        'waiting' => 'warning',
        'called' => 'info',
        'examining' => 'primary',
        'completed' => 'success',
        'cancelled' => 'danger'
    ];

    return $classes[$status] ?? 'secondary';
}
?>

<!DOCTYPE html>
<html lang="id">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Admin - RS SKM</title>

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
        rel="stylesheet">

    <style>

        body {
            background: #f5f8fa;
            font-family: Arial, sans-serif;
        }

        .sidebar{position:fixed;inset:0 auto 0 0;width:245px;background:#fff;padding:25px 17px;box-shadow:3px 0 18px #12343b0b;z-index:5}

        .brand{font-weight:800;font-size:21px;color:#087f8c;padding:8px 12px 28px}.brand small{display:block;font-size:9px;letter-spacing:1px;color:#6b7c80;margin-top:5px}

        .nav-label{font-size:10px;font-weight:700;color:#9aa8aa;text-transform:uppercase;letter-spacing:1px;padding:10px 12px}

        .sidebar a{display:block;text-decoration:none;color:#53676b;padding:12px;border-radius:10px;margin:4px 0;font-size:13px}

        .sidebar a.active,.sidebar a:hover{background:#e8f8f9;color:#087f8c;font-weight:700}

        .sidebar .account-link { margin-top: 2px; }

        .content {
            margin-left: 245px;
            padding: 30px;
        }

        .topbar,
        .card-box,
        .stat-card {
            background: white;
            border-radius: 15px;
            box-shadow: 0 3px 15px rgba(0,0,0,.05);
        }

        .topbar {
            padding: 20px 25px;
            margin-bottom: 25px;
        }

        .card-box {
            padding: 25px;
            margin-bottom: 25px;
        }

        .stat-card {
            padding: 22px;
            height: 100%;
        }

        .stat-number {
            font-size: 29px;
            font-weight: bold;
        }

        .table th {
            white-space: nowrap;
        }

        .section-title {
            font-weight: 700;
        }

        .card-box {
            overflow: hidden;
        }

        .table {
            margin-bottom: 0;
        }

        .table thead th {
            background: #f7fbfc;
            color: #52696e;
            font-size: 12px;
            text-transform: uppercase;
            letter-spacing: .025em;
            border-bottom: 1px solid #e4ecee;
        }

        .table tbody tr:hover {
            background: #f8fcfc;
        }

        .form-control, .form-select, .btn {
            border-radius: 9px;
        }

        .modal-content {
            border: 0;
            border-radius: 16px;
            box-shadow: 0 15px 45px rgba(0,0,0,.12);
        }

        @media(max-width: 900px) {
            .sidebar {
                position: relative;
                width: 100%;
                min-height: auto;
                padding: 18px;
            }

            .brand { padding-bottom: 15px; }
            .content { margin-left: 0; padding: 18px; }
        }

        @media(max-width: 600px) {
            .sidebar a { padding: 10px 12px; font-size: 12px; }
            .content { padding: 14px; }
            .topbar { padding: 18px; }
        }

    </style>

</head>

<body>


<!-- SIDEBAR -->

<aside class="sidebar">
    <div class="brand">RS SKM<small>SENTRA KESEHATAN MASYARAKAT</small></div>
    <div class="nav-label">Menu Admin</div>
    <a class="<?= $active_tab === 'dashboard' ? 'active' : ''; ?>" href="dashboard.php">🏠 Dashboard</a>
    <a class="<?= $active_tab === 'doctors' ? 'active' : ''; ?>" href="dashboard.php?tab=doctors">👨‍⚕️ Data Dokter</a>
    <a class="<?= $active_tab === 'patients' ? 'active' : ''; ?>" href="dashboard.php?tab=patients">👤 Data Pasien</a>
    <a class="<?= $active_tab === 'polyclinics' ? 'active' : ''; ?>" href="dashboard.php?tab=polyclinics">🏥 Poliklinik</a>
    <a class="<?= $active_tab === 'rooms' ? 'active' : ''; ?>" href="dashboard.php?tab=rooms">🛏️ Kamar</a>
    <a class="<?= $active_tab === 'inpatient' ? 'active' : ''; ?>" href="dashboard.php?tab=inpatient">📝 Permohonan Rawat Inap</a>
    <a class="<?= $active_tab === 'laboratory' ? 'active' : ''; ?>" href="dashboard.php?tab=laboratory">🧪 Laboratorium</a>
    <a class="<?= $active_tab === 'registrations' ? 'active' : ''; ?>" href="dashboard.php?tab=registrations">📋 Pendaftaran</a>
    <a class="<?= $active_tab === 'bills' ? 'active' : ''; ?>" href="dashboard.php?tab=bills">💰 Tagihan</a>
    <a class="<?= $active_tab === 'payments' ? 'active' : ''; ?>" href="dashboard.php?tab=payments">💳 Pembayaran</a>
    <a href="reports.php">📊 Laporan &amp; Statistik</a>
    <div class="nav-label mt-4">Akun</div>
    <a href="../auth/logout.php">🚪 Logout</a>
</aside>


<!-- CONTENT -->

<div class="content">


    <div class="topbar">

        <div class="d-flex justify-content-between align-items-center">

            <div>

                <h4 class="mb-1">
                    Admin RS SKM
                </h4>

                <small class="text-muted">
                    Pusat administrasi rumah sakit
                </small>

            </div>

            <span class="badge bg-primary">
                Administrator
            </span>

        </div>

    </div>


    <?php if ($message): ?>

        <div class="alert alert-<?= $message_type; ?>">

            <?= htmlspecialchars($message); ?>

        </div>

    <?php endif; ?>


<?php if ($active_tab === 'dashboard'): ?>


    <!-- DASHBOARD -->

    <div class="row g-4 mb-4">

        <div class="col-md-3">

            <div class="stat-card">

                <div class="text-muted">
                    Dokter Aktif
                </div>

                <div class="stat-number text-primary">
                    <?= $total_doctors; ?>
                </div>

            </div>

        </div>


        <div class="col-md-3">

            <div class="stat-card">

                <div class="text-muted">
                    Pasien
                </div>

                <div class="stat-number text-success">
                    <?= $total_patients; ?>
                </div>

            </div>

        </div>


        <div class="col-md-3">

            <div class="stat-card">

                <div class="text-muted">
                    Pendaftaran Hari Ini
                </div>

                <div class="stat-number text-info">
                    <?= $total_today; ?>
                </div>

            </div>

        </div>


        <div class="col-md-3">

            <div class="stat-card">

                <div class="text-muted">
                    Pembayaran Menunggu
                </div>

                <div class="stat-number text-warning">
                    <?= $total_pending_payments; ?>
                </div>

            </div>

        </div>

    </div>


    <div class="row g-4">

        <div class="col-md-4">

            <div class="card-box">

                <h5>
                    🏥 Poliklinik
                </h5>

                <h2>
                    <?= $total_polyclinics; ?>
                </h2>

                <a
                    href="?tab=polyclinics"
                    class="btn btn-sm btn-primary">

                    Kelola Poliklinik

                </a>

            </div>

        </div>


        <div class="col-md-4">

            <div class="card-box">

                <h5>
                    🛏️ Kamar
                </h5>

                <h2>
                    <?= $total_rooms; ?>
                </h2>

                <a
                    href="?tab=rooms"
                    class="btn btn-sm btn-primary">

                    Kelola Kamar

                </a>

            </div>

        </div>


        <div class="col-md-4">

            <div class="card-box">

                <h5>
                    💰 Tagihan
                </h5>

                <h2>
                    <?= $total_unpaid; ?>
                </h2>

                <a
                    href="?tab=bills"
                    class="btn btn-sm btn-primary">

                    Lihat Tagihan

                </a>

            </div>

        </div>

    </div>


    <div class="card-box">

        <h5 class="section-title mb-3">
            Pembagian Tugas Sistem
        </h5>

        <div class="row g-3">

            <div class="col-md-4">

                <div class="border rounded p-3">

                    <strong>Admin</strong>

                    <p class="text-muted mb-0 mt-2">

                        Mengelola data administrasi,
                        dokter, pasien, poli, kamar,
                        laboratorium, tagihan dan pembayaran.

                    </p>

                </div>

            </div>


            <div class="col-md-4">

                <div class="border rounded p-3">

                    <strong>Dokter</strong>

                    <p class="text-muted mb-0 mt-2">

                        Melakukan pemeriksaan,
                        membuat rekam medis,
                        resep dan permintaan laboratorium.

                    </p>

                </div>

            </div>


            <div class="col-md-4">

                <div class="border rounded p-3">

                    <strong>Apotek</strong>

                    <p class="text-muted mb-0 mt-2">

                        Mengelola obat, stok
                        dan memproses resep dokter.

                    </p>

                </div>

            </div>

        </div>

    </div>


<?php elseif ($active_tab === 'doctors'): ?>


    <!-- DOKTER -->

    <div class="card-box">

        <div class="d-flex justify-content-between align-items-center mb-4">

            <div>

                <h5>
                    👨‍⚕️ Data Dokter
                </h5>

                <small class="text-muted">
                    Admin membuat akun dokter dari halaman ini.
                </small>

            </div>

            <button
                class="btn btn-primary"
                data-bs-toggle="modal"
                data-bs-target="#doctorModal">

                + Tambah Dokter

            </button>

        </div>


        <div class="table-responsive">

            <table class="table align-middle">

                <thead>

                    <tr>

                        <th>No</th>
                        <th>Dokter</th>
                        <th>Spesialisasi</th>
                        <th>SIP</th>
                        <th>Telepon</th>
                        <th>Akun</th>
                        <th>Status</th>
                        <th>Aksi</th>

                    </tr>

                </thead>

                <tbody>

                <?php if (empty($doctors)): ?>

                    <tr>

                        <td colspan="9"
                            class="text-center py-4">

                            Belum ada data dokter.

                        </td>

                    </tr>

                <?php else: ?>

                    <?php foreach ($doctors as $index => $doctor): ?>

                        <tr class="doctor-row"
                            data-search="<?= htmlspecialchars(strtolower(implode(' ', [
                                $doctor['name'] ?? '',
                                $doctor['specialization'] ?? '',
                                $doctor['sip_number'] ?? '',
                                $doctor['username'] ?? '',
                                $doctor['email'] ?? ''
                            ])), ENT_QUOTES, 'UTF-8'); ?>">

                            <td>
                                <?= $index + 1; ?>
                            </td>

                            <td>

                                <strong>
                                    <?= htmlspecialchars(
                                        $doctor['name']
                                    ); ?>
                                </strong>

                                <br>

                                <small class="text-muted">
                                    <?= htmlspecialchars(
                                        $doctor['username']
                                    ); ?>
                                </small>

                            </td>

                            <td>
                                <?= htmlspecialchars(
                                    $doctor['specialization'] ?? '-'
                                ); ?>
                            </td>

                            <td>
                                <?= htmlspecialchars(
                                    $doctor['sip_number'] ?? '-'
                                ); ?>
                            </td>

                            <td>
                                <?= htmlspecialchars(
                                    $doctor['phone'] ?? '-'
                                ); ?>
                            </td>

                            <td>
                                <?= htmlspecialchars(
                                    $doctor['email']
                                ); ?>
                            </td>

                            <td>

                                <span class="badge bg-<?= $doctor['status'] === 'active'
                                    ? 'success'
                                    : 'secondary'; ?>">

                                    <?= $doctor['status'] === 'active'
                                        ? 'Aktif'
                                        : 'Tidak Aktif'; ?>

                                </span>

                            </td>

                            <td class="d-flex flex-wrap gap-1">
                                <button type="button" class="btn btn-sm btn-outline-info"
                                    data-bs-toggle="modal" data-bs-target="#doctorDetailModal"
                                    data-name="<?= htmlspecialchars($doctor['name'] ?? '', ENT_QUOTES); ?>"
                                    data-specialization="<?= htmlspecialchars($doctor['specialization'] ?? '-', ENT_QUOTES); ?>"
                                    data-sip="<?= htmlspecialchars($doctor['sip_number'] ?? '-', ENT_QUOTES); ?>"
                                    data-phone="<?= htmlspecialchars($doctor['phone'] ?? '-', ENT_QUOTES); ?>"
                                    data-email="<?= htmlspecialchars($doctor['email'] ?? '-', ENT_QUOTES); ?>"
                                    data-username="<?= htmlspecialchars($doctor['username'] ?? '-', ENT_QUOTES); ?>"
                                    data-experience="<?= htmlspecialchars($doctor['experience'] ?? '-', ENT_QUOTES); ?>"
                                    data-description="<?= htmlspecialchars($doctor['description'] ?? '-', ENT_QUOTES); ?>">Detail</button>
                                <button type="button" class="btn btn-sm btn-outline-primary"
                                    data-bs-toggle="modal" data-bs-target="#doctorEditModal"
                                    data-id="<?= (int) $doctor['id']; ?>"
                                    data-name="<?= htmlspecialchars($doctor['name'] ?? '', ENT_QUOTES); ?>"
                                    data-specialization-id="<?= (int) ($doctor['specialization_id'] ?? 0); ?>"
                                    data-sip="<?= htmlspecialchars($doctor['sip_number'] ?? '', ENT_QUOTES); ?>"
                                    data-phone="<?= htmlspecialchars($doctor['phone'] ?? '', ENT_QUOTES); ?>"
                                    data-experience="<?= htmlspecialchars($doctor['experience'] ?? '', ENT_QUOTES); ?>"
                                    data-description="<?= htmlspecialchars($doctor['description'] ?? '', ENT_QUOTES); ?>">Edit</button>
                                <form method="POST" onsubmit="return confirm('<?= $doctor['status'] === 'active' ? 'Nonaktifkan' : 'Aktifkan kembali'; ?> dokter ini?');">
                                    <input type="hidden" name="doctor_id" value="<?= (int) $doctor['id']; ?>">
                                    <?php if ($doctor['status'] === 'active'): ?>
                                        <button type="submit" name="deactivate_doctor" class="btn btn-sm btn-outline-danger">Nonaktifkan</button>
                                    <?php else: ?>
                                        <button type="submit" name="activate_doctor" class="btn btn-sm btn-outline-success">Aktifkan</button>
                                    <?php endif; ?>
                                </form>
                            </td>

                        </tr>

                    <?php endforeach; ?>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

    </div>


<?php elseif ($active_tab === 'patients'): ?>


    <!-- PASIEN -->

    <div class="card-box">

        <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4">

            <div>
                <h5 class="mb-1">👤 Data Pasien</h5>
                <small class="text-muted">Kelola data pasien umum dan pasien BPJS.</small>
            </div>

            <button
                type="button"
                class="btn btn-primary"
                data-bs-toggle="modal"
                data-bs-target="#bpjsPatientModal">
                <i class="bi bi-person-plus me-1"></i> Tambah Pasien BPJS
            </button>

        </div>

        <div class="row g-2 align-items-center mb-3">
            <div class="col-md-7 col-lg-5">
                <label for="patientSearch" class="visually-hidden">Cari pasien</label>
                <input
                    type="search"
                    id="patientSearch"
                    class="form-control"
                    placeholder="Cari nama, NIK, nomor RM, atau akun..."
                    autocomplete="off">
            </div>
            <div class="col-auto">
                <span class="small text-muted" id="patientSearchCount"></span>
            </div>
        </div>

        <div class="alert alert-info py-2 small">
            <i class="bi bi-info-circle me-1"></i>
            Tombol <strong>Hapus Akun</strong> menonaktifkan akses login. Data pasien dan riwayat medis tidak dihapus.
        </div>

        <div class="table-responsive">

            <table class="table align-middle">

                <thead>

                    <tr>

                        <th>No</th>
                        <th>Pasien</th>
                        <th>No. RM</th>
                        <th>NIK</th>
                        <th>BPJS</th>
                        <th>Jenis Pasien</th>
                        <th>Jenis Kelamin</th>
                        <th>Telepon</th>
                        <th>Akun</th>
                        <th class="text-end">Aksi</th>

                    </tr>

                </thead>

                <tbody>

                <?php if (empty($patients)): ?>

                    <tr>

                        <td colspan="10"
                            class="text-center py-4">

                            Belum ada pasien.

                        </td>

                    </tr>

                <?php else: ?>

                    <?php foreach ($patients as $index => $patient): ?>

                        <tr>

                            <td>
                                <?= $index + 1; ?>
                            </td>

                            <td>
                                <strong>
                                    <?= htmlspecialchars(
                                        $patient['name']
                                    ); ?>
                                </strong>
                            </td>

                            <td>
                                <?= htmlspecialchars(
                                    $patient['medical_record_number']
                                ); ?>
                            </td>

                            <td>
                                <?= htmlspecialchars(
                                    $patient['nik']
                                ); ?>
                            </td>

                            <td>
                                <?= htmlspecialchars(
                                    $patient['bpjs_number'] ?: '-'
                                ); ?>
                            </td>

                            <td>
                                <?php if (($patient['patient_type'] ?? 'umum') === 'bpjs'): ?>
                                    <span class="badge bg-primary">BPJS</span>
                                <?php else: ?>
                                    <span class="badge bg-success">Umum</span>
                                <?php endif; ?>
                            </td>

                            <td>
                                <?= htmlspecialchars(
                                    $patient['gender']
                                ); ?>
                            </td>

                            <td>
                                <?= htmlspecialchars(
                                    $patient['phone']
                                ); ?>
                            </td>

                            <td>

                                <small>
                                    <?= htmlspecialchars(
                                        $patient['username']
                                    ); ?>
                                </small>

                                <br>

                                <span class="badge bg-<?= ($patient['account_status'] ?? 'active') === 'active' ? 'success' : 'secondary'; ?>">
                                    <?= ($patient['account_status'] ?? 'active') === 'active' ? 'Aktif' : 'Tidak Aktif'; ?>
                                </span>

                            </td>

                            <td class="text-end">
                                <?php if (($patient['account_status'] ?? 'active') === 'active'): ?>
                                    <form method="POST" class="d-inline"
                                          onsubmit="return confirm('Nonaktifkan akses login akun pasien ini? Data pasien, rekam medis, resep, tagihan, dan pembayaran tetap disimpan.');">
                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                                        <input type="hidden" name="user_id" value="<?= (int) $patient['user_id']; ?>">
                                        <button type="submit" name="delete_patient_account" value="1" class="btn btn-sm btn-outline-danger text-nowrap">
                                            <i class="bi bi-trash3 me-1"></i>Hapus Akun
                                        </button>
                                    </form>
                                <?php else: ?>
                                    <span class="badge bg-secondary">Sudah nonaktif</span>
                                <?php endif; ?>
                            </td>

                        </tr>

                    <?php endforeach; ?>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

    </div>


<?php elseif ($active_tab === 'polyclinics'): ?>


    <!-- POLIKLINIK -->

    <div class="card-box">

        <div class="d-flex justify-content-between align-items-center mb-4">

            <h5>
                🏥 Data Poliklinik
            </h5>

            <button
                class="btn btn-primary"
                data-bs-toggle="modal"
                data-bs-target="#polyclinicModal">

                + Tambah Poliklinik

            </button>

        </div>


        <div class="row g-4">

        <?php foreach ($polyclinics as $poly): ?>

            <div class="col-md-4">

                <div class="border rounded p-4 h-100">

                    <h5>
                        <?= htmlspecialchars(
                            $poly['name']
                        ); ?>
                    </h5>

                    <p class="text-muted">

                        <?= htmlspecialchars(
                            $poly['description'] ?? '-'
                        ); ?>

                    </p>

                    <small>
                        📍
                        <?= htmlspecialchars(
                            $poly['location'] ?? '-'
                        ); ?>
                    </small>

                    <br><br>

                    <span class="badge bg-success">
                        Aktif
                    </span>

                </div>

            </div>

        <?php endforeach; ?>

        </div>

    </div>


<?php elseif ($active_tab === 'inpatient'): ?>

    <div class="card-box">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <div>
                <h5 class="mb-1">🏥 Permohonan Rawat Inap</h5>
                <p class="text-muted mb-0">Periksa pengajuan pasien, pilih kamar sesuai kelas, lalu setujui atau tolak.</p>
            </div>
            <span class="badge bg-warning text-dark">Menunggu: <?= count(array_filter($inpatient_requests, fn($x) => $x['status'] === 'pending')); ?></span>
        </div>
        <?php if (!$inpatient_requests): ?>
            <div class="alert alert-light border mb-0">Belum ada permohonan rawat inap.</div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-hover align-middle">
                    <thead><tr><th>Pasien</th><th>Rencana Masuk</th><th>Durasi</th><th>Kelas</th><th>Dokter</th><th>Keluhan</th><th>Status / Kamar</th><th style="min-width:270px">Tindakan Admin</th></tr></thead>
                    <tbody>
                    <?php foreach ($inpatient_requests as $req): ?>
                        <tr>
                            <td><strong><?= htmlspecialchars($req['patient_name']) ?></strong><br><small class="text-muted"><?= htmlspecialchars($req['patient_phone'] ?? '-') ?></small></td>
                            <td><?= date('d-m-Y', strtotime($req['admission_date'])) ?></td>
                            <td><?= (int)$req['planned_days'] ?> hari</td>
                            <td><?= htmlspecialchars($req['preferred_class']) ?></td>
                            <td><?= htmlspecialchars($req['doctor_name'] ?? 'Tidak memilih') ?></td>
                            <td style="min-width:180px;max-width:260px;white-space:normal"><?= nl2br(htmlspecialchars($req['complaint'])) ?></td>
                            <td>
                                <?php $st = $req['status']; $badge = $st === 'pending' ? 'warning text-dark' : ($st === 'approved' ? 'success' : ($st === 'rejected' ? 'danger' : 'secondary')); ?>
                                <span class="badge bg-<?= $badge ?>"><?= $st === 'pending' ? 'Menunggu' : ($st === 'approved' ? 'Disetujui / Dirawat' : ($st === 'rejected' ? 'Ditolak' : 'Selesai')) ?></span>
                                <?php if (!empty($req['room_number'])): ?><br><small>Kamar <?= htmlspecialchars($req['room_number']) ?>, Lt. <?= (int)$req['room_floor'] ?></small><?php endif; ?>
                                <?php if (!empty($req['admin_note'])): ?><br><small class="text-muted">Catatan: <?= htmlspecialchars($req['admin_note']) ?></small><?php endif; ?>
                            </td>
                            <td>
                            <?php if ($st === 'pending'): ?>
                                <form method="post" class="mb-2">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                                    <input type="hidden" name="request_id" value="<?= (int)$req['id'] ?>">
                                    <label class="form-label small mb-1">Pilih kamar (<?= htmlspecialchars($req['preferred_class']) ?>)</label>
                                    <select name="room_id" class="form-select form-select-sm mb-2" required>
                                        <option value="">-- Pilih kamar tersedia --</option>
                                        <?php foreach ($available_inpatient_rooms as $room): if ($room['class'] !== $req['preferred_class']) continue; ?>
                                            <option value="<?= (int)$room['id'] ?>"><?= htmlspecialchars($room['room_number']) ?> · Lt. <?= (int)$room['floor'] ?> · Rp<?= number_format((float)$room['price_per_day'],0,',','.') ?>/hari</option>
                                        <?php endforeach; ?>
                                    </select>
                                    <input type="text" name="admin_note" class="form-control form-control-sm mb-2" placeholder="Catatan admin (opsional)">
                                    <button class="btn btn-sm btn-success" name="approve_inpatient" value="1" type="submit">Setujui & Tetapkan Kamar</button>
                                </form>
                                <form method="post" onsubmit="return confirm('Tolak permohonan rawat inap ini?')">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                                    <input type="hidden" name="request_id" value="<?= (int)$req['id'] ?>">
                                    <input type="text" name="admin_note" class="form-control form-control-sm mb-2" placeholder="Alasan penolakan (opsional)">
                                    <button class="btn btn-sm btn-outline-danger" name="reject_inpatient" value="1" type="submit">Tolak Permohonan</button>
                                </form>
                            <?php elseif ($st === 'approved'): ?>
                                <form method="post" onsubmit="return confirm('Tandai pasien sudah selesai rawat inap dan kosongkan kamar?')">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                                    <input type="hidden" name="request_id" value="<?= (int)$req['id'] ?>">
                                    <button class="btn btn-sm btn-primary" name="complete_inpatient" value="1" type="submit">Selesaikan / Pasien Keluar</button>
                                </form>
                            <?php else: ?><span class="text-muted small">Tidak ada tindakan</span><?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>


<?php elseif ($active_tab === 'rooms'): ?>


    <!-- KAMAR -->

    <div class="card-box">

        <div class="d-flex justify-content-between align-items-center mb-4">

            <h5>
                🛏️ Kelola Kamar
            </h5>

            <button
                class="btn btn-primary"
                data-bs-toggle="modal"
                data-bs-target="#roomModal">

                + Tambah Kamar

            </button>

        </div>


        <div class="table-responsive">

            <table class="table align-middle">

                <thead>

                    <tr>

                        <th>No</th>
                        <th>Kamar</th>
                        <th>Kelas</th>
                        <th>Lantai</th>
                        <th>Harga / Hari</th>
                        <th>Status</th>
                        <th>Ubah Status</th>

                    </tr>

                </thead>

                <tbody>

                <?php foreach ($rooms as $index => $room): ?>

                    <tr>

                        <td>
                            <?= $index + 1; ?>
                        </td>

                        <td>
                            <?= htmlspecialchars(
                                $room['room_number']
                            ); ?>
                        </td>

                        <td>
                            <?= htmlspecialchars(
                                $room['class']
                            ); ?>
                        </td>

                        <td>
                            <?= htmlspecialchars(
                                $room['floor']
                            ); ?>
                        </td>

                        <td>

                            Rp
                            <?= number_format(
                                $room['price_per_day'],
                                0,
                                ',',
                                '.'
                            ); ?>

                        </td>

                        <td>

                            <span class="badge bg-<?= roomStatusClass(
                                $room['status']
                            ); ?>">

                                <?= roomStatusLabel(
                                    $room['status']
                                ); ?>

                            </span>

                        </td>

                        <td>

                            <form method="POST">

                                <input
                                    type="hidden"
                                    name="room_id"
                                    value="<?= $room['id']; ?>">

                                <div class="input-group">

                                    <select
                                        name="room_status"
                                        class="form-select form-select-sm">

                                        <option
                                            value="available"
                                            <?= $room['status'] === 'available'
                                                ? 'selected'
                                                : ''; ?>>

                                            Tersedia

                                        </option>

                                        <option
                                            value="occupied"
                                            <?= $room['status'] === 'occupied'
                                                ? 'selected'
                                                : ''; ?>>

                                            Terisi

                                        </option>

                                        <option
                                            value="maintenance"
                                            <?= $room['status'] === 'maintenance'
                                                ? 'selected'
                                                : ''; ?>>

                                            Perbaikan

                                        </option>

                                    </select>

                                    <button
                                        type="submit"
                                        name="update_room_status"
                                        class="btn btn-sm btn-primary">

                                        Simpan

                                    </button>

                                </div>

                            </form>

                        </td>

                    </tr>

                <?php endforeach; ?>

                </tbody>

            </table>

        </div>

    </div>


<?php elseif ($active_tab === 'laboratory'): ?>


    <!-- LAB -->

    <div class="card-box">

        <div class="d-flex justify-content-between align-items-center mb-4">

            <div>

                <h5>
                    🧪 Laboratorium
                </h5>

                <small class="text-muted">
                    Admin mengelola daftar jenis pemeriksaan.
                </small>

            </div>

            <button
                class="btn btn-primary"
                data-bs-toggle="modal"
                data-bs-target="#labModal">

                + Tambah Pemeriksaan

            </button>

        </div>


        <div class="table-responsive">

            <table class="table align-middle">

                <thead>

                    <tr>

                        <th>No</th>
                        <th>Pemeriksaan</th>
                        <th>Deskripsi</th>
                        <th>Nilai Normal</th>
                        <th>Harga</th>
                        <th>Status</th>

                    </tr>

                </thead>

                <tbody>

                <?php foreach (
                    $laboratory_tests
                    as $index => $test
                ): ?>

                    <tr>

                        <td>
                            <?= $index + 1; ?>
                        </td>

                        <td>
                            <strong>
                                <?= htmlspecialchars(
                                    $test['name']
                                ); ?>
                            </strong>
                        </td>

                        <td>
                            <?= htmlspecialchars(
                                $test['description'] ?? '-'
                            ); ?>
                        </td>

                        <td>
                            <?= htmlspecialchars(
                                $test['normal_range'] ?? '-'
                            ); ?>
                        </td>

                        <td>

                            Rp
                            <?= number_format(
                                $test['price'],
                                0,
                                ',',
                                '.'
                            ); ?>

                        </td>

                        <td>

                            <span class="badge bg-success">
                                Aktif
                            </span>

                        </td>

                    </tr>

                <?php endforeach; ?>

                </tbody>

            </table>

        </div>

    </div>


<?php elseif ($active_tab === 'registrations'): ?>


    <!-- PENDAFTARAN -->

    <div class="card-box">

        <h5>
            📋 Pendaftaran Pemeriksaan
        </h5>

        <p class="text-muted">
            Daftar pendaftaran pasien dari sistem.
        </p>


        <div class="table-responsive">

            <table class="table align-middle">

                <thead>

                    <tr>

                        <th>No</th>
                        <th>No. Pendaftaran</th>
                        <th>Antrean</th>
                        <th>Pasien</th>
                        <th>Dokter</th>
                        <th>Poliklinik</th>
                        <th>Tanggal</th>
                        <th>Status</th>

                    </tr>

                </thead>

                <tbody>

                <?php foreach (
                    $registrations
                    as $index => $registration
                ): ?>

                    <tr>

                        <td>
                            <?= $index + 1; ?>
                        </td>

                        <td>
                            <?= htmlspecialchars(
                                $registration['registration_number']
                            ); ?>
                        </td>

                        <td>

                            <strong>
                                <?= htmlspecialchars(
                                    $registration['queue_number'] ?? '-'
                                ); ?>
                            </strong>

                        </td>

                        <td>

                            <strong>
                                <?= htmlspecialchars(
                                    $registration['patient_name']
                                ); ?>
                            </strong>

                            <br>

                            <small class="text-muted">

                                <?= htmlspecialchars(
                                    $registration['medical_record_number']
                                ); ?>

                            </small>

                        </td>

                        <td>
                            <?= htmlspecialchars(
                                $registration['doctor_name']
                            ); ?>
                        </td>

                        <td>
                            <?= htmlspecialchars(
                                $registration['polyclinic_name']
                            ); ?>
                        </td>

                        <td>
                            <?= htmlspecialchars(
                                $registration['registration_date']
                            ); ?>
                        </td>

                        <td>

                            <span class="badge bg-<?= registrationStatusClass(
                                $registration['status']
                            ); ?>">

                                <?= registrationStatusLabel(
                                    $registration['status']
                                ); ?>

                            </span>

                        </td>

                    </tr>

                <?php endforeach; ?>

                </tbody>

            </table>

        </div>

    </div>


<?php elseif ($active_tab === 'bills'): ?>


    <!-- TAGIHAN -->

    <div class="card-box">

        <h5>
            💰 Tagihan Pasien
        </h5>

        <p class="text-muted">
            Admin mengelola dan memantau tagihan pasien.
        </p>


        <div class="table-responsive">

            <table class="table align-middle">

                <thead>

                    <tr>

                        <th>No</th>
                        <th>No. Tagihan</th>
                        <th>Pasien</th>
                        <th>No. RM</th>
                        <th>Konsultasi</th>
                        <th>Obat</th>
                        <th>Lab</th>
                        <th>Kamar</th>
                        <th>Total</th>
                        <th>Status</th>

                    </tr>

                </thead>

                <tbody>

                <?php foreach ($bills as $index => $bill): ?>

                    <tr>

                        <td>
                            <?= $index + 1; ?>
                        </td>

                        <td>
                            <?= htmlspecialchars(
                                $bill['bill_number']
                            ); ?>
                        </td>

                        <td>
                            <?= htmlspecialchars(
                                $bill['patient_name']
                            ); ?>
                        </td>

                        <td>
                            <?= htmlspecialchars(
                                $bill['medical_record_number']
                            ); ?>
                        </td>

                        <td>

                            Rp
                            <?= number_format(
                                $bill['consultation_fee'],
                                0,
                                ',',
                                '.'
                            ); ?>

                        </td>

                        <td>

                            Rp
                            <?= number_format(
                                $bill['medicine_fee'],
                                0,
                                ',',
                                '.'
                            ); ?>

                        </td>

                        <td>

                            Rp
                            <?= number_format(
                                $bill['laboratory_fee'],
                                0,
                                ',',
                                '.'
                            ); ?>

                        </td>

                        <td>

                            Rp
                            <?= number_format(
                                $bill['room_fee'],
                                0,
                                ',',
                                '.'
                            ); ?>

                        </td>

                        <td>

                            <strong>

                                Rp
                                <?= number_format(
                                    $bill['total'],
                                    0,
                                    ',',
                                    '.'
                                ); ?>

                            </strong>

                        </td>

                        <td>

                            <span class="badge bg-<?=
                                $bill['status'] === 'paid'
                                    ? 'success'
                                    : (
                                        $bill['status'] === 'pending'
                                            ? 'warning'
                                            : 'danger'
                                    );
                            ?>">

                                <?= billStatusLabel(
                                    $bill['status']
                                ); ?>

                            </span>

                        </td>

                    </tr>

                <?php endforeach; ?>

                </tbody>

            </table>

        </div>

    </div>


<?php elseif ($active_tab === 'payments'): ?>


    <!-- PEMBAYARAN -->

    <div class="card-box">

        <h5>
            💳 Verifikasi Pembayaran
        </h5>

        <p class="text-muted">
            Admin memeriksa pembayaran yang dikirim pasien.
        </p>


        <div class="table-responsive">

            <table class="table align-middle">

                <thead>

                    <tr>

                        <th>No</th>
                        <th>Pasien</th>
                        <th>No. RM</th>
                        <th>No. Tagihan</th>
                        <th>Metode</th>
                        <th>Jumlah</th>
                        <th>Bukti</th>
                        <th>Status</th>
                        <th>Aksi</th>

                    </tr>

                </thead>

                <tbody>

                <?php if (empty($payments)): ?>

                    <tr>

                        <td
                            colspan="9"
                            class="text-center py-4">

                            Belum ada pembayaran.

                        </td>

                    </tr>

                <?php else: ?>

                    <?php foreach (
                        $payments
                        as $index => $payment
                    ): ?>

                        <tr>

                            <td>
                                <?= $index + 1; ?>
                            </td>

                            <td>
                                <?= htmlspecialchars(
                                    $payment['patient_name']
                                ); ?>
                            </td>

                            <td>
                                <?= htmlspecialchars(
                                    $payment['medical_record_number']
                                ); ?>
                            </td>

                            <td>
                                <?= htmlspecialchars(
                                    $payment['bill_number']
                                ); ?>
                            </td>

                            <td>
                                <?= htmlspecialchars(
                                    $payment['payment_method']
                                ); ?>
                            </td>

                            <td>

                                Rp
                                <?= number_format(
                                    $payment['amount'],
                                    0,
                                    ',',
                                    '.'
                                ); ?>

                            </td>

                            <td>

                                <?php if (
                                    !empty($payment['proof'])
                                ): ?>

                                    <a
                                        href="../<?= htmlspecialchars(
                                            $payment['proof']
                                        ); ?>"
                                        target="_blank"
                                        class="btn btn-sm btn-outline-primary">

                                        Lihat Bukti

                                    </a>

                                <?php else: ?>

                                    <span class="text-muted">
                                        Tidak ada
                                    </span>

                                <?php endif; ?>

                            </td>

                            <td>

                                <span class="badge bg-<?= paymentStatusClass(
                                    $payment['status']
                                ); ?>">

                                    <?= paymentStatusLabel(
                                        $payment['status']
                                    ); ?>

                                </span>

                            </td>

                            <td>

                                <?php if (
                                    $payment['status'] === 'pending'
                                ): ?>

                                    <form method="POST">

                                        <input
                                            type="hidden"
                                            name="payment_id"
                                            value="<?= $payment['id']; ?>">

                                        <div class="d-flex gap-1">

                                            <button
                                                type="submit"
                                                name="verify_payment"
                                                value="1"
                                                class="btn btn-sm btn-success"
                                                onclick="this.form.payment_status.value='verified';">

                                                Verifikasi

                                            </button>

                                            <button
                                                type="submit"
                                                name="verify_payment"
                                                value="1"
                                                class="btn btn-sm btn-danger"
                                                onclick="this.form.payment_status.value='rejected';">

                                                Tolak

                                            </button>

                                        </div>

                                        <input
                                            type="hidden"
                                            name="payment_status"
                                            value="">

                                    </form>

                                <?php else: ?>

                                    <span class="text-muted">
                                        Selesai
                                    </span>

                                <?php endif; ?>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

    </div>

<?php endif; ?>

</div>


<!-- MODAL DETAIL DOKTER -->
<div class="modal fade" id="doctorDetailModal" tabindex="-1" aria-hidden="true">
 <div class="modal-dialog"><div class="modal-content">
  <div class="modal-header"><h5 class="modal-title">Detail Dokter</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
  <div class="modal-body">
   <p><strong>Nama:</strong> <span id="detailDoctorName"></span></p>
   <p><strong>Spesialisasi:</strong> <span id="detailDoctorSpecialization"></span></p>
   <p><strong>Username:</strong> <span id="detailDoctorUsername"></span></p>
   <p><strong>Email:</strong> <span id="detailDoctorEmail"></span></p>
   <p><strong>No. SIP:</strong> <span id="detailDoctorSip"></span></p>
   <p><strong>Telepon:</strong> <span id="detailDoctorPhone"></span></p>
   <p><strong>Pengalaman:</strong> <span id="detailDoctorExperience"></span></p>
   <p><strong>Deskripsi:</strong> <span id="detailDoctorDescription"></span></p>
  </div>
 </div></div>
</div>

<!-- MODAL EDIT DOKTER -->
<div class="modal fade" id="doctorEditModal" tabindex="-1" aria-hidden="true">
 <div class="modal-dialog modal-lg"><div class="modal-content">
  <form method="POST">
   <div class="modal-header"><h5 class="modal-title">Edit Data Dokter</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
   <div class="modal-body"><input type="hidden" name="doctor_id" id="editDoctorId">
    <div class="row g-3">
     <div class="col-md-6"><label class="form-label">Nama Dokter</label><input class="form-control" name="name" id="editDoctorName" required></div>
     <div class="col-md-6"><label class="form-label">Spesialisasi</label><select class="form-select" name="specialization_id" id="editDoctorSpecialization" required>
      <option value="">-- Pilih Spesialisasi --</option>
      <?php foreach ($specializations as $specialization): ?><option value="<?= (int) $specialization['id']; ?>"><?= htmlspecialchars($specialization['name']); ?></option><?php endforeach; ?>
     </select></div>
     <div class="col-md-6"><label class="form-label">No. SIP</label><input class="form-control" name="sip_number" id="editDoctorSip"></div>
     <div class="col-md-6"><label class="form-label">Nomor Telepon</label><input class="form-control" name="phone" id="editDoctorPhone"></div>
     <div class="col-md-6"><label class="form-label">Pengalaman</label><input class="form-control" name="experience" id="editDoctorExperience"></div>
     <div class="col-12"><label class="form-label">Deskripsi</label><textarea class="form-control" rows="3" name="description" id="editDoctorDescription"></textarea></div>
    </div>
   </div>
   <div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button><button type="submit" name="update_doctor" class="btn btn-primary">Simpan Perubahan</button></div>
  </form>
 </div></div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
 const detailModal = document.getElementById('doctorDetailModal');
 if (detailModal) detailModal.addEventListener('show.bs.modal', function (event) {
  const b = event.relatedTarget;
  const fields = {name:'detailDoctorName', specialization:'detailDoctorSpecialization', username:'detailDoctorUsername', email:'detailDoctorEmail', sip:'detailDoctorSip', phone:'detailDoctorPhone', experience:'detailDoctorExperience', description:'detailDoctorDescription'};
  Object.keys(fields).forEach(key => { document.getElementById(fields[key]).textContent = b.getAttribute('data-' + key) || '-'; });
 });
 const editModal = document.getElementById('doctorEditModal');
 if (editModal) editModal.addEventListener('show.bs.modal', function (event) {
  const b = event.relatedTarget;
  const fields = {id:'editDoctorId', name:'editDoctorName', 'specialization-id':'editDoctorSpecialization', sip:'editDoctorSip', phone:'editDoctorPhone', experience:'editDoctorExperience', description:'editDoctorDescription'};
  Object.keys(fields).forEach(key => { document.getElementById(fields[key]).value = b.getAttribute('data-' + key) || ''; });
 });
});
</script>


<!-- ========================================================= -->
<!-- MODAL DOKTER -->
<!-- ========================================================= -->

<div
    class="modal fade"
    id="doctorModal"
    tabindex="-1">

    <div class="modal-dialog modal-lg">

        <div class="modal-content">

            <form method="POST">

                <div class="modal-header">

                    <h5 class="modal-title">
                        Tambah Dokter
                    </h5>

                    <button
                        type="button"
                        class="btn-close"
                        data-bs-dismiss="modal">
                    </button>

                </div>


                <div class="modal-body">

                    <div class="alert alert-info">

                        Admin membuat akun login dokter
                        sekaligus data dokter.

                    </div>


                    <div class="row g-3">

                        <div class="col-md-6">

                            <label class="form-label">
                                Nama Dokter
                            </label>

                            <input
                                type="text"
                                name="name"
                                class="form-control"
                                required>

                        </div>


                        <div class="col-md-6">

                            <label class="form-label">
                                Spesialisasi
                            </label>

                            <select
                                name="specialization_id"
                                class="form-select"
                                required>

                                <option value="">
                                    -- Pilih Spesialisasi --
                                </option>

                                <?php foreach (
                                    $specializations
                                    as $specialization
                                ): ?>

                                    <option
                                        value="<?= $specialization['id']; ?>">

                                        <?= htmlspecialchars(
                                            $specialization['name']
                                        ); ?>

                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>


                        <div class="col-md-6">

                            <label class="form-label">
                                Username Login
                            </label>

                            <input
                                type="text"
                                name="username"
                                class="form-control"
                                required>

                        </div>


                        <div class="col-md-6">

                            <label class="form-label">
                                Email
                            </label>

                            <input
                                type="email"
                                name="email"
                                class="form-control"
                                required>

                        </div>


                        <div class="col-md-6">

                            <label class="form-label">
                                Password
                            </label>

                            <input
                                type="password"
                                name="password"
                                class="form-control"
                                minlength="6"
                                required>

                        </div>


                        <div class="col-md-6">

                            <label class="form-label">
                                No. SIP
                            </label>

                            <input
                                type="text"
                                name="sip_number"
                                class="form-control">

                        </div>


                        <div class="col-md-6">

                            <label class="form-label">
                                Nomor Telepon
                            </label>

                            <input
                                type="text"
                                name="phone"
                                class="form-control">

                        </div>


                        <div class="col-md-6">

                            <label class="form-label">
                                Pengalaman
                            </label>

                            <input
                                type="text"
                                name="experience"
                                class="form-control"
                                placeholder="Contoh: 8 tahun">

                        </div>


                        <div class="col-12">

                            <label class="form-label">
                                Deskripsi
                            </label>

                            <textarea
                                name="description"
                                class="form-control"
                                rows="3"></textarea>

                        </div>

                    </div>

                </div>


                <div class="modal-footer">

                    <button
                        type="button"
                        class="btn btn-secondary"
                        data-bs-dismiss="modal">

                        Batal

                    </button>

                    <button
                        type="submit"
                        name="add_doctor"
                        class="btn btn-primary">

                        Simpan Dokter

                    </button>

                </div>

            </form>

        </div>

    </div>

</div>


<!-- ========================================================= -->
<!-- MODAL PASIEN BPJS -->
<!-- ========================================================= -->

<div class="modal fade" id="bpjsPatientModal" tabindex="-1">

    <div class="modal-dialog modal-lg">

        <div class="modal-content">

            <form method="POST">

                <div class="modal-header">
                    <h5 class="modal-title">Tambah Pasien BPJS</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>

                <div class="modal-body">

                    <div class="alert alert-info">
                        Data ini digunakan agar pasien dapat login menggunakan nomor BPJS.
                    </div>

                    <div class="row g-3">

                        <div class="col-md-6">
                            <label class="form-label">Nama Lengkap</label>
                            <input type="text" name="name" class="form-control" required>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">NIK</label>
                            <input type="text" name="nik" class="form-control" maxlength="20" required>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Nomor BPJS</label>
                            <input type="text" name="bpjs_number" class="form-control" maxlength="20" required>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Jenis Kelamin</label>
                            <select name="gender" class="form-select" required>
                                <option value="">-- Pilih --</option>
                                <option value="L">Laki-laki</option>
                                <option value="P">Perempuan</option>
                            </select>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Tanggal Lahir</label>
                            <input type="date" name="birth_date" class="form-control" required>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Nomor Telepon</label>
                            <input type="text" name="phone" class="form-control">
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Golongan Darah</label>
                            <select name="blood_type" class="form-select">
                                <option value="">-- Tidak diketahui --</option>
                                <option value="A">A</option>
                                <option value="B">B</option>
                                <option value="AB">AB</option>
                                <option value="O">O</option>
                            </select>
                        </div>

                        <div class="col-12">
                            <label class="form-label">Alamat</label>
                            <textarea name="address" class="form-control" rows="3"></textarea>
                        </div>

                    </div>

                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" name="add_bpjs_patient" class="btn btn-primary">Simpan Pasien BPJS</button>
                </div>

            </form>

        </div>

    </div>

</div>


<!-- ========================================================= -->
<!-- MODAL POLIKLINIK -->
<!-- ========================================================= -->

<div
    class="modal fade"
    id="polyclinicModal"
    tabindex="-1">

    <div class="modal-dialog">

        <div class="modal-content">

            <form method="POST">

                <div class="modal-header">

                    <h5 class="modal-title">
                        Tambah Poliklinik
                    </h5>

                    <button
                        type="button"
                        class="btn-close"
                        data-bs-dismiss="modal">
                    </button>

                </div>


                <div class="modal-body">

                    <div class="mb-3">

                        <label class="form-label">
                            Nama Poliklinik
                        </label>

                        <input
                            type="text"
                            name="name"
                            class="form-control"
                            required>

                    </div>


                    <div class="mb-3">

                        <label class="form-label">
                            Lokasi
                        </label>

                        <input
                            type="text"
                            name="location"
                            class="form-control">

                    </div>


                    <div class="mb-3">

                        <label class="form-label">
                            Deskripsi
                        </label>

                        <textarea
                            name="description"
                            class="form-control"
                            rows="3"></textarea>

                    </div>

                </div>


                <div class="modal-footer">

                    <button
                        type="submit"
                        name="add_polyclinic"
                        class="btn btn-primary">

                        Simpan

                    </button>

                </div>

            </form>

        </div>

    </div>

</div>


<!-- ========================================================= -->
<!-- MODAL KAMAR -->
<!-- ========================================================= -->

<div
    class="modal fade"
    id="roomModal"
    tabindex="-1">

    <div class="modal-dialog">

        <div class="modal-content">

            <form method="POST">

                <div class="modal-header">

                    <h5 class="modal-title">
                        Tambah Kamar
                    </h5>

                    <button
                        type="button"
                        class="btn-close"
                        data-bs-dismiss="modal">
                    </button>

                </div>


                <div class="modal-body">

                    <div class="mb-3">

                        <label class="form-label">
                            Nomor Kamar
                        </label>

                        <input
                            type="text"
                            name="room_number"
                            class="form-control"
                            placeholder="Contoh: 101"
                            required>

                    </div>


                    <div class="mb-3">

                        <label class="form-label">
                            Kelas
                        </label>

                        <select
                            name="class"
                            class="form-select"
                            required>

                            <option value="">
                                -- Pilih Kelas --
                            </option>

                            <option value="VIP">
                                VIP
                            </option>

                            <option value="Kelas 1">
                                Kelas 1
                            </option>

                            <option value="Kelas 2">
                                Kelas 2
                            </option>

                            <option value="Kelas 3">
                                Kelas 3
                            </option>

                        </select>

                    </div>


                    <div class="mb-3">

                        <label class="form-label">
                            Lantai
                        </label>

                        <input
                            type="text"
                            name="floor"
                            class="form-control">

                    </div>


                    <div class="mb-3">

                        <label class="form-label">
                            Harga per Hari
                        </label>

                        <input
                            type="number"
                            name="price_per_day"
                            class="form-control"
                            min="0"
                            value="0">

                    </div>

                </div>


                <div class="modal-footer">

                    <button
                        type="submit"
                        name="add_room"
                        class="btn btn-primary">

                        Simpan Kamar

                    </button>

                </div>

            </form>

        </div>

    </div>

</div>


<!-- ========================================================= -->
<!-- MODAL LAB -->
<!-- ========================================================= -->

<div
    class="modal fade"
    id="labModal"
    tabindex="-1">

    <div class="modal-dialog">

        <div class="modal-content">

            <form method="POST">

                <div class="modal-header">

                    <h5 class="modal-title">
                        Tambah Pemeriksaan Laboratorium
                    </h5>

                    <button
                        type="button"
                        class="btn-close"
                        data-bs-dismiss="modal">
                    </button>

                </div>


                <div class="modal-body">

                    <div class="mb-3">

                        <label class="form-label">
                            Nama Pemeriksaan
                        </label>

                        <input
                            type="text"
                            name="name"
                            class="form-control"
                            required>

                    </div>


                    <div class="mb-3">

                        <label class="form-label">
                            Deskripsi
                        </label>

                        <textarea
                            name="description"
                            class="form-control"
                            rows="3"></textarea>

                    </div>


                    <div class="mb-3">

                        <label class="form-label">
                            Nilai Normal
                        </label>

                        <input
                            type="text"
                            name="normal_range"
                            class="form-control">

                    </div>


                    <div class="mb-3">

                        <label class="form-label">
                            Harga
                        </label>

                        <input
                            type="number"
                            name="price"
                            class="form-control"
                            min="0"
                            value="0">

                    </div>

                </div>


                <div class="modal-footer">

                    <button
                        type="submit"
                        name="add_lab_test"
                        class="btn btn-primary">

                        Simpan Pemeriksaan

                    </button>

                </div>

            </form>

        </div>

    </div>

</div>


<script>
/* Pencarian langsung pada tabel pasien tanpa reload halaman. */
(() => {
    const input = document.getElementById('patientSearch');
    if (!input) return;

    const rows = Array.from(document.querySelectorAll('.patient-row'));
    const count = document.getElementById('patientSearchCount');

    const filterRows = () => {
        const keyword = input.value.trim().toLocaleLowerCase('id');
        let visible = 0;

        rows.forEach((row) => {
            const matches = (row.dataset.search || '').includes(keyword);
            row.hidden = !matches;
            if (matches) visible++;
        });

        if (count) count.textContent = `${visible} dari ${rows.length} pasien`;
    };

    input.addEventListener('input', filterRows);
    filterRows();
})();
</script>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

</body>

</html>