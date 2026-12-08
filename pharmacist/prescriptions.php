<?php
session_start();
require_once __DIR__ . "/../config/database.php";

if (!isset($_SESSION['user_id'], $_SESSION['role']) || $_SESSION['role'] !== 'pharmacist') {
    header("Location: ../auth/login.php");
    exit;
}
if (!isset($conn) || !($conn instanceof mysqli)) {
    exit("Koneksi database tidak tersedia. Periksa config/database.php.");
}
if (empty($_SESSION['csrf_pharmacist'])) {
    $_SESSION['csrf_pharmacist'] = bin2hex(random_bytes(32));
}
function h($v): string { return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8'); }
function tableExists(mysqli $conn, string $table): bool {
    $t = $conn->real_escape_string($table);
    $r = $conn->query("SHOW TABLES LIKE '{$t}'");
    return $r instanceof mysqli_result && $r->num_rows > 0;
}
function columnExists(mysqli $conn, string $table, string $column): bool {
    $t = str_replace('`', '', $table);
    $c = $conn->real_escape_string($column);
    $r = $conn->query("SHOW COLUMNS FROM `{$t}` LIKE '{$c}'");
    return $r instanceof mysqli_result && $r->num_rows > 0;
}
function rxStatus($status): array {
    $s = strtolower(trim((string)$status));
    if (in_array($s, ['completed','selesai','diserahkan'], true)) return ['Selesai','success'];
    if (in_array($s, ['processing','diproses','diproses apoteker'], true)) return ['Diproses','info'];
    if (in_array($s, ['pending','menunggu','baru','baru dibuat','menunggu apoteker','waiting','new',''], true)) return ['Menunggu','warning'];
    if (in_array($s, ['cancel','cancelled','canceled','batal','dibatalkan'], true)) return ['Dibatalkan','secondary'];
    return [ucfirst((string)$status),'secondary'];
}

$flash = '';
$flashType = 'success';
$hasRx = tableExists($conn, 'prescriptions');
$hasStatus = $hasRx && columnExists($conn, 'prescriptions', 'status');
$hasDetails = tableExists($conn, 'prescription_details');
$hasMedicines = tableExists($conn, 'medicines');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_status') {
    $token = (string)($_POST['csrf_token'] ?? '');
    $id = filter_input(INPUT_POST, 'prescription_id', FILTER_VALIDATE_INT);
    $status = (string)($_POST['status'] ?? '');

    if (!hash_equals($_SESSION['csrf_pharmacist'], $token)) {
        $flash = 'Sesi keamanan tidak valid. Muat ulang halaman lalu coba lagi.';
        $flashType = 'danger';
    } elseif (!$hasStatus) {
        $flash = 'Kolom status pada tabel prescriptions tidak tersedia.';
        $flashType = 'danger';
    } elseif (!$id || !in_array($status, ['processing', 'completed'], true)) {
        $flash = 'Data perubahan status tidak valid.';
        $flashType = 'danger';
    } else {
        $transactionStarted = false;

        try {
            if (!$conn->begin_transaction()) {
                throw new RuntimeException('Transaksi database tidak dapat dimulai.');
            }
            $transactionStarted = true;

            // Kunci resep agar dua klik bersamaan tidak mengurangi stok dua kali.
            $lockRx = $conn->prepare("SELECT status FROM prescriptions WHERE id = ? FOR UPDATE");
            if (!$lockRx) throw new RuntimeException('Data resep gagal diperiksa.');
            $lockRx->bind_param("i", $id);
            if (!$lockRx->execute()) throw new RuntimeException('Data resep gagal diperiksa.');
            $currentRx = $lockRx->get_result()->fetch_assoc();
            $lockRx->close();

            if (!$currentRx) {
                throw new RuntimeException('Resep tidak ditemukan.');
            }

            $currentStatus = strtolower(trim((string)($currentRx['status'] ?? '')));
            // Samakan variasi status lama dengan status internal yang digunakan apoteker.
            if (in_array($currentStatus, ['', 'menunggu', 'baru', 'baru dibuat', 'menunggu apoteker', 'waiting', 'new'], true)) {
                $currentStatus = 'pending';
            } elseif (in_array($currentStatus, ['diproses', 'diproses apoteker'], true)) {
                $currentStatus = 'processing';
            } elseif (in_array($currentStatus, ['selesai', 'diserahkan'], true)) {
                $currentStatus = 'completed';
            }
            $isCompleted = ($currentStatus === 'completed');

            if ($isCompleted) {
                throw new RuntimeException('Resep ini sudah selesai diproses. Stok tidak dikurangi lagi.');
            }

            if ($status === 'processing') {
                if ($currentStatus !== 'pending') {
                    throw new RuntimeException('Hanya resep berstatus Menunggu yang dapat mulai diproses.');
                }
                $update = $conn->prepare("UPDATE prescriptions SET status = 'processing' WHERE id = ?");
                if (!$update) throw new RuntimeException('Perintah pembaruan status gagal disiapkan.');
                $update->bind_param("i", $id);
                if (!$update->execute()) throw new RuntimeException('Status resep gagal diperbarui.');
                $update->close();
                $flash = 'Resep berhasil ditandai sedang diproses.';
            } else {
                if ($currentStatus !== 'processing') {
                    throw new RuntimeException('Resep harus berstatus Diproses sebelum dapat diselesaikan.');
                }
                if (!$hasDetails || !$hasMedicines) {
                    throw new RuntimeException('Tabel detail resep atau data obat tidak tersedia.');
                }

                // Ambil jumlah dan harga obat. Nilai ini dipakai untuk stok sekaligus tagihan.
                $detailStmt = $conn->prepare(
                    "SELECT pd.medicine_id, SUM(pd.quantity) AS total_quantity,
                            MAX(m.price) AS medicine_price
                     FROM prescription_details pd
                     INNER JOIN medicines m ON m.id = pd.medicine_id
                     WHERE pd.prescription_id = ?
                     GROUP BY pd.medicine_id
                     FOR UPDATE"
                );
                if (!$detailStmt) throw new RuntimeException('Detail obat pada resep gagal diperiksa.');
                $detailStmt->bind_param("i", $id);
                if (!$detailStmt->execute()) throw new RuntimeException('Detail obat pada resep gagal diperiksa.');
                $detailResult = $detailStmt->get_result();
                $medicineNeeds = [];
                while ($detail = $detailResult->fetch_assoc()) {
                    $medicineId = (int)$detail['medicine_id'];
                    $quantity = (int)$detail['total_quantity'];
                    if ($medicineId > 0 && $quantity > 0) {
                        $medicineNeeds[$medicineId] = [
                            'quantity' => $quantity,
                            'price' => (float)($detail['medicine_price'] ?? 0)
                        ];
                    }
                }
                $detailStmt->close();

                if (!$medicineNeeds) {
                    throw new RuntimeException('Resep belum memiliki detail obat dengan jumlah yang valid.');
                }

                $medicineTotal = 0.0;
                foreach ($medicineNeeds as $need) {
                    if ($need['price'] < 0) {
                        throw new RuntimeException('Harga obat tidak valid. Periksa data harga pada menu Data Obat.');
                    }
                    $medicineTotal += $need['quantity'] * $need['price'];
                }

                // Cari tagihan kunjungan yang sama dengan rekam medis resep.
                $billStmt = $conn->prepare(
                    "SELECT b.id, b.status
                     FROM prescriptions pr
                     INNER JOIN medical_records mr ON mr.id = pr.medical_record_id
                     INNER JOIN bills b ON b.registration_id = mr.registration_id
                                      AND b.patient_id = pr.patient_id
                     WHERE pr.id = ?
                     LIMIT 1 FOR UPDATE"
                );
                if (!$billStmt) throw new RuntimeException('Query tagihan resep gagal disiapkan.');
                $billStmt->bind_param('i', $id);
                if (!$billStmt->execute()) throw new RuntimeException('Tagihan untuk resep gagal diperiksa.');
                $bill = $billStmt->get_result()->fetch_assoc();
                $billStmt->close();

                // Kompatibilitas untuk pendaftaran lama yang dibuat sebelum
                // tagihan otomatis diterapkan. Buat satu tagihan awal bila belum ada.
                if (!$bill) {
                    $registrationStmt = $conn->prepare(
                        "SELECT r.id AS registration_id, r.patient_id, r.registration_number,
                                COALESCE(s.name, '') AS specialization_name
                         FROM prescriptions pr
                         INNER JOIN medical_records mr ON mr.id = pr.medical_record_id
                         INNER JOIN registrations r ON r.id = mr.registration_id
                         LEFT JOIN doctors d ON d.id = r.doctor_id
                         LEFT JOIN specializations s ON s.id = d.specialization_id
                         WHERE pr.id = ?
                         LIMIT 1 FOR UPDATE"
                    );
                    if (!$registrationStmt) throw new RuntimeException('Data pendaftaran untuk tagihan tidak dapat diperiksa.');
                    $registrationStmt->bind_param('i', $id);
                    if (!$registrationStmt->execute()) throw new RuntimeException('Data pendaftaran untuk tagihan gagal dibaca.');
                    $registrationBillData = $registrationStmt->get_result()->fetch_assoc();
                    $registrationStmt->close();
                    if (!$registrationBillData) throw new RuntimeException('Pendaftaran asal resep tidak ditemukan.');

                    $specialization = strtolower(trim((string)$registrationBillData['specialization_name']));
                    if (str_contains($specialization, 'umum')) {
                        $consultationFee = 100000.0;
                    } elseif (str_contains($specialization, 'gigi') || str_contains($specialization, 'dent')) {
                        $consultationFee = 150000.0;
                    } elseif ($specialization !== '') {
                        $consultationFee = 175000.0;
                    } else {
                        $consultationFee = 125000.0;
                    }

                    $legacyBillNumber = 'BILL-' . date('Ymd') . '-' . str_pad((string)$registrationBillData['registration_id'], 6, '0', STR_PAD_LEFT);
                    $zero = 0.0;
                    $unpaid = 'unpaid';
                    $createBill = $conn->prepare(
                        "INSERT INTO bills
                         (patient_id, registration_id, bill_number, consultation_fee, medicine_fee, laboratory_fee, room_fee, total, status, created_at, updated_at)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())"
                    );
                    if (!$createBill) throw new RuntimeException('Tagihan kunjungan lama gagal disiapkan.');
                    $patientForBill = (int)$registrationBillData['patient_id'];
                    $registrationForBill = (int)$registrationBillData['registration_id'];
                    $createBill->bind_param('iisddddds', $patientForBill, $registrationForBill, $legacyBillNumber, $consultationFee, $zero, $zero, $zero, $consultationFee, $unpaid);
                    if (!$createBill->execute()) {
                        // Bila nomor tagihan sudah ada, ambil tagihan yang baru saja dibuat.
                        if ($createBill->errno) {
                            $createBill->close();
                            throw new RuntimeException('Tagihan kunjungan lama gagal dibuat: ' . $conn->error);
                        }
                    }
                    $createBill->close();

                    $reloadBill = $conn->prepare("SELECT id, status FROM bills WHERE registration_id = ? AND patient_id = ? LIMIT 1 FOR UPDATE");
                    if (!$reloadBill) throw new RuntimeException('Tagihan kunjungan gagal dimuat ulang.');
                    $reloadBill->bind_param('ii', $registrationForBill, $patientForBill);
                    if (!$reloadBill->execute()) throw new RuntimeException('Tagihan kunjungan gagal dimuat ulang.');
                    $bill = $reloadBill->get_result()->fetch_assoc();
                    $reloadBill->close();
                    if (!$bill) throw new RuntimeException('Tagihan kunjungan tidak berhasil dibuat.');
                }
                if (($bill['status'] ?? '') !== 'unpaid') {
                    throw new RuntimeException('Tagihan sudah diajukan atau dibayar. Apoteker tidak dapat mengubah biaya obat pada tagihan ini. Hubungi admin.');
                }

                $lockMedicine = $conn->prepare(
                    "SELECT id, name, stock, status FROM medicines WHERE id = ? FOR UPDATE"
                );
                if (!$lockMedicine) throw new RuntimeException('Data stok obat gagal diperiksa.');

                $stockProblems = [];
                foreach ($medicineNeeds as $medicineId => $need) {
                    $quantity = $need['quantity'];
                    $lockMedicine->bind_param("i", $medicineId);
                    if (!$lockMedicine->execute()) {
                        throw new RuntimeException('Data stok obat gagal diperiksa.');
                    }
                    $medicine = $lockMedicine->get_result()->fetch_assoc();

                    if (!$medicine) {
                        $stockProblems[] = "Obat dengan ID {$medicineId} tidak ditemukan";
                    } elseif ((int)$medicine['stock'] < $quantity) {
                        $stockProblems[] = $medicine['name'] . ' (stok ' . (int)$medicine['stock'] . ', dibutuhkan ' . $quantity . ')';
                    } elseif (strtolower((string)$medicine['status']) === 'inactive') {
                        $stockProblems[] = $medicine['name'] . ' sedang nonaktif';
                    }
                }
                $lockMedicine->close();

                if ($stockProblems) {
                    throw new RuntimeException('Resep belum dapat diselesaikan: ' . implode('; ', $stockProblems) . '. Periksa stok atau status obat.');
                }

                $decrement = $conn->prepare(
                    "UPDATE medicines
                     SET stock = stock - ?,
                         status = CASE
                             WHEN status = 'inactive' THEN 'inactive'
                             WHEN stock - ? <= 0 THEN 'empty'
                             ELSE 'available'
                         END
                     WHERE id = ? AND stock >= ?"
                );
                if (!$decrement) throw new RuntimeException('Perintah pengurangan stok gagal disiapkan.');

                foreach ($medicineNeeds as $medicineId => $need) {
                    $quantity = $need['quantity'];
                    $decrement->bind_param("iiii", $quantity, $quantity, $medicineId, $quantity);
                    if (!$decrement->execute() || $decrement->affected_rows !== 1) {
                        throw new RuntimeException('Stok obat gagal diperbarui. Tidak ada perubahan yang disimpan.');
                    }
                }
                $decrement->close();

                // Tambahkan biaya obat ke tagihan. Transaksi mencegah stok, resep,
                // dan tagihan berubah hanya sebagian jika salah satu query gagal.
                $updateBill = $conn->prepare(
                    "UPDATE bills
                     SET medicine_fee = medicine_fee + ?,
                         total = total + ?,
                         updated_at = NOW()
                     WHERE id = ? AND status = 'unpaid'"
                );
                if (!$updateBill) throw new RuntimeException('Perintah pembaruan biaya obat gagal disiapkan.');
                $billId = (int)$bill['id'];
                $updateBill->bind_param('ddi', $medicineTotal, $medicineTotal, $billId);
                if (!$updateBill->execute() || $updateBill->affected_rows !== 1) {
                    throw new RuntimeException('Biaya obat gagal ditambahkan ke tagihan. Tidak ada perubahan yang disimpan.');
                }
                $updateBill->close();

                $update = $conn->prepare("UPDATE prescriptions SET status = 'completed' WHERE id = ? AND status = 'processing'");
                if (!$update) throw new RuntimeException('Perintah penyelesaian resep gagal disiapkan.');
                $update->bind_param("i", $id);
                if (!$update->execute() || $update->affected_rows !== 1) throw new RuntimeException('Status resep gagal diselesaikan.');
                $update->close();

                $flash = 'Resep selesai diserahkan. Stok diperbarui dan biaya obat sebesar Rp ' . number_format($medicineTotal, 0, ',', '.') . ' telah ditambahkan ke tagihan pasien.';
            }

            $conn->commit();
            $transactionStarted = false;
        } catch (Throwable $e) {
            if ($transactionStarted) $conn->rollback();
            $flash = $e->getMessage();
            $flashType = 'danger';
        }
    }
}

$filter = (string)($_GET['status'] ?? 'semua');
$allowedFilters = ['semua','menunggu','diproses','selesai'];
if (!in_array($filter, $allowedFilters, true)) $filter = 'semua';

$rows = [];
$details = [];
if ($hasRx) {
    $select = "SELECT pr.id, pr.patient_id, pr.doctor_id";
    $select .= columnExists($conn, 'prescriptions', 'medical_record_id') ? ", pr.medical_record_id" : ", NULL AS medical_record_id";
    $select .= columnExists($conn, 'prescriptions', 'status') ? ", pr.status" : ", 'pending' AS status";
    $select .= columnExists($conn, 'prescriptions', 'created_at') ? ", pr.created_at" : ", NULL AS created_at";
    $select .= columnExists($conn, 'prescriptions', 'notes') ? ", pr.notes" : ", '' AS notes";

    $joins = "";
    $patientExpr = "'Pasien'";
    if (tableExists($conn, 'patients') && columnExists($conn, 'patients', 'id') && columnExists($conn, 'patients', 'name')) {
        if (columnExists($conn, 'prescriptions', 'patient_id')) {
            $joins .= " LEFT JOIN patients p ON p.id = pr.patient_id";
            $patientExpr = "COALESCE(p.name,'Pasien')";
        }
    } elseif (tableExists($conn, 'medical_records') && tableExists($conn, 'registrations') && tableExists($conn, 'patients')) {
        $joins .= " LEFT JOIN medical_records mr ON mr.id = pr.medical_record_id LEFT JOIN registrations rg ON rg.id = mr.registration_id LEFT JOIN patients p ON p.id = rg.patient_id";
        $patientExpr = "COALESCE(p.name,'Pasien')";
    }
    $doctorExpr = "'Dokter'";
    if (tableExists($conn, 'doctors') && columnExists($conn, 'doctors', 'id') && columnExists($conn, 'doctors', 'name')) {
        $joins .= " LEFT JOIN doctors d ON d.id = pr.doctor_id";
        $doctorExpr = "COALESCE(d.name,'Dokter')";
    }

    $sql = $select . ", {$patientExpr} AS patient_name, {$doctorExpr} AS doctor_name FROM prescriptions pr {$joins}";
    if ($hasStatus && $filter !== 'semua') {
        $statuses = [
            'menunggu' => ['pending','menunggu','baru','baru dibuat','menunggu apoteker','waiting','new',''],
            'diproses' => ['processing','diproses','diproses apoteker'],
            'selesai' => ['completed','selesai','diserahkan']
        ];
        $values = $statuses[$filter];
        $placeholders = implode(',', array_fill(0, count($values), '?'));
        $sql .= " WHERE LOWER(TRIM(COALESCE(pr.status, ''))) IN ({$placeholders})";
        $stmt = $conn->prepare($sql . " ORDER BY pr.id DESC");
        if ($stmt) {
            $types = str_repeat('s', count($values));
            $stmt->bind_param($types, ...$values);
            if ($stmt->execute()) {
                $res = $stmt->get_result();
                while ($row = $res->fetch_assoc()) $rows[] = $row;
            }
            $stmt->close();
        }
    } else {
        $res = $conn->query($sql . " ORDER BY pr.id DESC");
        if ($res) while ($row = $res->fetch_assoc()) $rows[] = $row;
    }

    if ($hasDetails && $hasMedicines && $rows) {
        $ids = array_map(fn($r) => (int)$r['id'], $rows);
        $ids = array_values(array_filter($ids, fn($id) => $id > 0));
        if ($ids) {
            $in = implode(',', $ids);
            $detailSql = "SELECT pd.prescription_id, pd.quantity, pd.dosage, pd.instruction, m.name AS medicine_name";
            $detailSql .= columnExists($conn, 'medicines', 'unit') ? ", m.unit" : ", '' AS unit";
            $detailSql .= " FROM prescription_details pd LEFT JOIN medicines m ON m.id = pd.medicine_id WHERE pd.prescription_id IN ({$in}) ORDER BY pd.prescription_id DESC, pd.id ASC";
            $dr = $conn->query($detailSql);
            if ($dr) while ($d = $dr->fetch_assoc()) $details[(int)$d['prescription_id']][] = $d;
        }
    }
}
$name = $_SESSION['name'] ?? $_SESSION['username'] ?? 'Apoteker';
?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Resep Masuk | RS SKM</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
<style>
:root{--teal:#087f8c;--dark:#05616b;--mint:#e8f8f9;--ink:#17383e;--muted:#71858a;--bg:#f4f8fa;--line:#e8eef0}
*{box-sizing:border-box}body{margin:0;background:var(--bg);color:var(--ink);font-family:Inter,system-ui,-apple-system,"Segoe UI",sans-serif}.layout{min-height:100vh;display:flex}.sidebar{width:255px;background:#fff;border-right:1px solid var(--line);padding:25px 17px;display:flex;flex-direction:column;flex-shrink:0}.brand{display:flex;gap:12px;align-items:center;padding:0 8px 28px}.brand-icon{width:44px;height:44px;border-radius:14px;background:var(--teal);color:#fff;display:grid;place-items:center;font-size:22px}.brand strong{display:block;font-size:16px}.brand small{color:var(--muted);font-size:10px;letter-spacing:2px}.nav-caption{font-size:10px;color:#98a7ab;font-weight:800;letter-spacing:1.5px;padding:12px 12px 8px}.nav-link-custom{display:flex;align-items:center;gap:12px;padding:12px;border-radius:12px;text-decoration:none;color:#657a80;font-size:13px;font-weight:600;margin:2px 0}.nav-link-custom i{font-size:17px;width:22px;text-align:center}.nav-link-custom.active,.nav-link-custom:hover{background:var(--mint);color:var(--dark)}.sidebar-bottom{margin-top:auto;padding:15px 8px 0}.profile-mini{display:flex;align-items:center;gap:10px;padding:14px 5px;border-top:1px solid var(--line)}.avatar{width:38px;height:38px;border-radius:12px;background:var(--mint);color:var(--teal);display:grid;place-items:center;font-size:18px;flex-shrink:0}.profile-mini strong{font-size:12px;display:block;max-width:145px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}.profile-mini small{font-size:11px;color:var(--muted)}.main{flex:1;min-width:0;padding:28px 32px}.topbar{display:flex;justify-content:space-between;align-items:center;gap:15px;margin-bottom:25px}.eyebrow{color:var(--teal);font-size:11px;letter-spacing:1.4px;text-transform:uppercase;font-weight:800}.topbar h1{font-size:25px;font-weight:800;margin:5px 0 0}.date{border:1px solid var(--line);background:#fff;border-radius:12px;padding:10px 14px;color:var(--muted);font-size:12px}.intro{background:linear-gradient(110deg,#087f8c,#0e9b9d);border-radius:18px;padding:22px 25px;color:#fff;margin-bottom:20px}.intro h2{font-size:20px;font-weight:800;margin:5px 0}.intro p{font-size:13px;margin:0;opacity:.9}.panel{background:#fff;border:1px solid var(--line);border-radius:16px;overflow:hidden}.panel-head{padding:20px 22px;border-bottom:1px solid var(--line);display:flex;justify-content:space-between;align-items:center;gap:12px}.panel-head h3{font-size:15px;font-weight:800;margin:0}.panel-head p{font-size:11px;color:var(--muted);margin:5px 0 0}.filters{display:flex;gap:8px;flex-wrap:wrap;padding:16px 22px;border-bottom:1px solid var(--line)}.filter{font-size:11px;text-decoration:none;padding:8px 12px;border-radius:9px;border:1px solid var(--line);color:#63777d;font-weight:700}.filter.active,.filter:hover{background:var(--mint);border-color:#cdecee;color:var(--dark)}.rx{padding:20px 22px;border-bottom:1px solid #eef2f3}.rx:last-child{border-bottom:0}.rx-top{display:flex;justify-content:space-between;align-items:flex-start;gap:15px}.patient{display:flex;gap:11px;align-items:center}.patient-icon{width:42px;height:42px;border-radius:13px;background:var(--mint);color:var(--teal);display:grid;place-items:center;font-size:19px}.patient strong{display:block;font-size:13px}.patient small{display:block;color:var(--muted);font-size:11px;margin-top:3px}.status{font-size:10px;font-weight:800;border-radius:30px;padding:6px 10px;white-space:nowrap}.success{background:#e7f8ef;color:#198754}.info{background:#e7f5fb;color:#147a9a}.warning{background:#fff4d9;color:#a66b00}.secondary{background:#edf0f2;color:#66757a}.rx-meta{display:flex;gap:16px;flex-wrap:wrap;margin:15px 0;color:var(--muted);font-size:11px}.rx-meta i{color:var(--teal);margin-right:5px}.medicine-list{background:#f8fbfc;border:1px solid #edf2f3;border-radius:12px;padding:13px 15px;margin:10px 0}.medicine-list h4{font-size:11px;font-weight:800;margin:0 0 9px}.medicine-item{font-size:11px;display:flex;justify-content:space-between;gap:12px;padding:6px 0;border-bottom:1px dashed #e4ebed}.medicine-item:last-child{border-bottom:0}.note{font-size:12px;color:#60777c;line-height:1.6;margin:10px 0}.actions{display:flex;gap:8px;flex-wrap:wrap;margin-top:13px}.btn-main{background:var(--teal);color:#fff;border:0;border-radius:9px;padding:9px 13px;font-size:11px;font-weight:800}.btn-main:hover{background:var(--dark);color:#fff}.btn-soft{background:var(--mint);color:var(--dark);border:0;border-radius:9px;padding:9px 13px;font-size:11px;font-weight:800}.empty{text-align:center;padding:45px 20px;color:var(--muted);font-size:12px}.empty i{font-size:32px;color:#b7c8cc;display:block;margin-bottom:10px}.alert{font-size:12px;border-radius:12px}.rx{transition:box-shadow .18s ease,border-color .18s ease}.rx:hover{background:#fcfefe}.rx-actions-hint{font-size:10px;color:var(--muted);align-self:center}.panel-head .count-pill{background:var(--mint);color:var(--dark);border-radius:30px;padding:7px 11px;font-size:11px;font-weight:800}.modal-content{border:0;border-radius:16px;box-shadow:0 18px 50px rgba(15,45,52,.18)}.modal-header{border-bottom:1px solid var(--line)}.modal-footer{border-top:1px solid var(--line)}.btn-confirm{background:var(--teal);color:#fff;border:0;border-radius:9px;padding:9px 15px;font-size:12px;font-weight:800}.btn-confirm:hover{background:var(--dark);color:#fff}
@media(max-width:1100px){.sidebar{width:220px}.main{padding:22px 18px}}@media(max-width:650px){.layout{display:block}.sidebar{width:100%;display:block;padding:14px;border-right:0;border-bottom:1px solid var(--line)}.brand{padding-bottom:12px}.sidebar nav,.nav-caption,.sidebar-bottom{display:none}.main{padding:18px 12px}.topbar h1{font-size:21px}.date{font-size:10px}.rx{padding:16px}.panel-head,.filters{padding:15px}.rx-top{align-items:flex-start}}
</style>
</head>
<body>
<div class="layout">
<aside class="sidebar">
  <div class="brand"><div class="brand-icon"><i class="bi bi-heart-pulse-fill"></i></div><div><strong>RS SKM</strong><small>SENTRA KESEHATAN MASYARAKAT</small></div></div>
  <nav>
    <div class="nav-caption">MENU APOTEK</div>
    <a class="nav-link-custom" href="dashboard.php"><i class="bi bi-grid-1x2-fill"></i> Dashboard</a>
    <a class="nav-link-custom active" href="./prescriptions.php"><i class="bi bi-prescription2"></i> Resep Masuk</a>
    <a class="nav-link-custom" href="medicines.php"><i class="bi bi-capsule"></i> Data Obat</a>
    <a class="nav-link-custom" href="stock.php"><i class="bi bi-box-seam"></i> Stok Obat</a>
  </nav>
  <div class="sidebar-bottom"><a class="nav-link-custom" href="../auth/logout.php"><i class="bi bi-box-arrow-left"></i> Keluar</a><div class="profile-mini"><div class="avatar"><i class="bi bi-person-fill"></i></div><div><strong><?= h($name) ?></strong><small>Petugas Apotek</small></div></div></div>
</aside>
<main class="main">
  <header class="topbar"><div><div class="eyebrow">Pelayanan farmasi</div><h1>Resep Masuk</h1></div><div class="date"><i class="bi bi-calendar3 me-2"></i><?= h(date('d/m/Y')) ?></div></header>
  <section class="intro"><div class="eyebrow" style="color:#d5ffff">Halo, <?= h($name) ?></div><h2>Kelola resep dari dokter</h2><p>Periksa detail resep dan perbarui progres penyiapan obat pasien.</p></section>
  <?php if ($flash !== ''): ?><div class="alert alert-<?= h($flashType) ?> alert-dismissible fade show" role="alert"><?= h($flash) ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div><?php endif; ?>
  <section class="panel">
    <div class="panel-head"><div><h3>Daftar Resep</h3><p>Resep terbaru tampil lebih dahulu</p></div><span class="count-pill"><?= count($rows) ?> resep</span></div>
    <div class="filters">
      <a class="filter <?= $filter==='semua'?'active':'' ?>" href="?status=semua">Semua resep</a>
      <a class="filter <?= $filter==='menunggu'?'active':'' ?>" href="?status=menunggu">Menunggu</a>
      <a class="filter <?= $filter==='diproses'?'active':'' ?>" href="?status=diproses">Diproses</a>
      <a class="filter <?= $filter==='selesai'?'active':'' ?>" href="?status=selesai">Selesai</a>
    </div>
    <?php if (!$hasRx): ?>
      <div class="empty"><i class="bi bi-database-exclamation"></i>Tabel <strong>prescriptions</strong> tidak ditemukan pada database.</div>
    <?php elseif (!$rows): ?>
      <div class="empty"><i class="bi bi-clipboard2-check"></i><strong>Belum ada resep pada kategori ini.</strong><div class="mt-2">Resep akan muncul di sini setelah dokter membuat resep pasien.</div></div>
    <?php else: foreach ($rows as $rx): [$label,$color] = rxStatus($rx['status'] ?? 'pending'); $rid = (int)$rx['id']; ?>
      <article class="rx">
        <div class="rx-top">
          <div class="patient"><div class="patient-icon"><i class="bi bi-person-heart"></i></div><div><strong><?= h($rx['patient_name'] ?? 'Pasien') ?></strong><small>Resep #<?= $rid ?> · Dokter: <?= h($rx['doctor_name'] ?? 'Dokter') ?></small></div></div>
          <span class="status <?= h($color) ?>"><?= h($label) ?></span>
        </div>
        <div class="rx-meta"><span><i class="bi bi-calendar3"></i><?= !empty($rx['created_at']) ? h(date('d M Y, H:i', strtotime($rx['created_at']))) : 'Tanggal belum tersedia' ?></span><span><i class="bi bi-file-medical"></i> ID rekam medis: <?= h($rx['medical_record_id'] ?? '—') ?></span></div>
        <?php if (!empty($details[$rid])): ?>
          <div class="medicine-list"><h4><i class="bi bi-capsule me-1"></i> Detail obat</h4>
            <?php foreach ($details[$rid] as $med): ?>
              <div class="medicine-item"><span><strong><?= h($med['medicine_name'] ?? 'Obat') ?></strong><br><span class="text-secondary"><?= h($med['dosage'] ?? 'Dosis belum dicantumkan') ?><?= !empty($med['instruction']) ? ' · '.h($med['instruction']) : '' ?></span></span><span class="text-end"><?= h($med['quantity'] ?? '—') ?> <?= h($med['unit'] ?? '') ?></span></div>
            <?php endforeach; ?>
          </div>
        <?php else: ?>
          <div class="medicine-list"><h4><i class="bi bi-capsule me-1"></i> Detail obat</h4><div class="text-secondary small">Detail obat belum tersedia atau tabel detail resep belum terhubung.</div></div>
        <?php endif; ?>
        <?php if (!empty($rx['notes'])): ?><p class="note"><strong>Catatan dokter:</strong> <?= nl2br(h($rx['notes'])) ?></p><?php endif; ?>
        <?php if ($hasStatus && !in_array(strtolower((string)($rx['status'] ?? '')), ['completed','selesai','diserahkan','cancel','cancelled','canceled','batal','dibatalkan'], true)): ?>
          <?php $normalizedStatus = strtolower(trim((string)($rx['status'] ?? ''))); $isProcessing = in_array($normalizedStatus, ['processing','diproses','diproses apoteker'], true); ?>
          <div class="actions">
            <button
              class="<?= $isProcessing ? 'btn-soft' : 'btn-main' ?>"
              type="button"
              data-bs-toggle="modal"
              data-bs-target="#confirmStatusModal"
              data-form-id="status-form-<?= $rid ?>"
              data-action-label="<?= $isProcessing ? 'menyelesaikan resep dan mengurangi stok sesuai jumlah obat yang diserahkan' : 'memulai proses penyiapan obat' ?>"
              data-button-label="<?= $isProcessing ? 'Serahkan & Selesaikan' : 'Mulai Proses' ?>"
            >
              <i class="bi <?= $isProcessing ? 'bi-box-seam' : 'bi-play-circle' ?> me-1"></i>
              <?= $isProcessing ? 'Serahkan & Selesaikan' : 'Mulai Proses' ?>
            </button>
            <span class="rx-actions-hint"><?= $isProcessing ? 'Stok akan dikurangi setelah konfirmasi penyerahan.' : 'Periksa ketersediaan obat sebelum diproses.' ?></span>
            <form method="post" id="status-form-<?= $rid ?>" class="d-none">
              <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_pharmacist']) ?>">
              <input type="hidden" name="action" value="update_status">
              <input type="hidden" name="prescription_id" value="<?= $rid ?>">
              <input type="hidden" name="status" value="<?= $isProcessing ? 'completed' : 'processing' ?>">
            </form>
          </div>
        <?php elseif (in_array(strtolower((string)($rx['status'] ?? '')), ['completed','selesai','diserahkan'], true)): ?>
          <div class="actions"><span class="text-success small fw-semibold"><i class="bi bi-check-circle-fill me-1"></i>Obat telah diserahkan dan resep selesai.</span></div>
        <?php endif; ?>
      </article>
    <?php endforeach; endif; ?>
  </section>
  <div class="text-center small text-secondary mt-4">© <?= date('Y') ?> RS SKM — Sentra Kesehatan Masyarakat</div>
</main>
</div>

<div class="modal fade" id="confirmStatusModal" tabindex="-1" aria-labelledby="confirmStatusTitle" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header px-4 py-3">
        <h5 class="modal-title fw-bold fs-6" id="confirmStatusTitle">Konfirmasi tindakan</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
      </div>
      <div class="modal-body px-4 py-3">
        <p class="mb-2 small" id="confirmStatusMessage">Apakah kamu yakin ingin melanjutkan?</p>
        <div class="alert alert-info mb-0" id="stockNotice">
          <i class="bi bi-info-circle me-1"></i>
          Stok obat akan dikurangi sesuai jumlah pada resep setelah penyerahan dikonfirmasi.
        </div>
      </div>
      <div class="modal-footer px-4 py-3">
        <button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Batal</button>
        <button type="button" class="btn-confirm" id="confirmStatusSubmit">Ya, lanjutkan</button>
      </div>
    </div>
  </div>
</div>

<script>
(() => {
  const modal = document.getElementById('confirmStatusModal');
  const message = document.getElementById('confirmStatusMessage');
  const stockNotice = document.getElementById('stockNotice');
  const submitButton = document.getElementById('confirmStatusSubmit');
  let selectedForm = null;

  modal.addEventListener('show.bs.modal', event => {
    const trigger = event.relatedTarget;
    selectedForm = document.getElementById(trigger?.dataset.formId || '');
    const actionLabel = trigger?.dataset.actionLabel || 'melanjutkan tindakan ini';
    const buttonLabel = trigger?.dataset.buttonLabel || 'Ya, lanjutkan';
    message.textContent = 'Apakah kamu yakin ingin ' + actionLabel + '?';
    submitButton.textContent = buttonLabel;
    stockNotice.classList.toggle('d-none', !actionLabel.includes('mengurangi stok'));
  });

  submitButton.addEventListener('click', () => {
    if (selectedForm) selectedForm.submit();
  });
})();
</script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>