<?php
session_name('RSKM_PATIENT_SESSION');
session_start();
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
requireLogin();
requireRole('patient');
$user_id = (int)($_SESSION['user_id'] ?? 0);
$stmt = $conn->prepare('SELECT id FROM patients WHERE user_id = ? LIMIT 1');
$stmt->bind_param('i', $user_id);
$stmt->execute();
$patient = $stmt->get_result()->fetch_assoc();
if (!$patient) { http_response_code(403); exit('Data pasien tidak ditemukan.'); }
$patient_id = (int)$patient['id'];
$certificate_id = (int)($_GET['id'] ?? 0);
$stmt = $conn->prepare("SELECT mr.*, p.name AS patient_name, p.medical_record_number, p.nik, p.gender, p.birth_date, d.name AS doctor_name, d.sip_number, s.name AS specialization, r.registration_number FROM medical_records mr INNER JOIN patients p ON p.id=mr.patient_id INNER JOIN doctors d ON d.id=mr.doctor_id LEFT JOIN specializations s ON s.id=d.specialization_id INNER JOIN registrations r ON r.id=mr.registration_id WHERE mr.id=? AND mr.patient_id=? AND mr.certificate_approved_at IS NOT NULL AND mr.rest_days > 0 LIMIT 1");
$stmt->bind_param('ii', $certificate_id, $patient_id);
$stmt->execute();
$cert = $stmt->get_result()->fetch_assoc();
if (!$cert) { http_response_code(404); exit('Surat tidak ditemukan atau belum disahkan dokter.'); }
function e($v) { return htmlspecialchars((string)($v ?? '-'), ENT_QUOTES, 'UTF-8'); }
function tgl($v) { if (!$v) return '-'; $m=[1=>'Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember']; $ts=strtotime($v); return date('d',$ts).' '.$m[(int)date('n',$ts)].' '.date('Y',$ts); }
?>
<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Surat Keterangan Dokter - RS SKM</title>
<style>
*{box-sizing:border-box}body{margin:0;background:#eef2f4;color:#172f35;font-family:Arial,Helvetica,sans-serif}.toolbar{max-width:850px;margin:20px auto 10px;display:flex;justify-content:flex-end;gap:8px}.toolbar button{border:0;border-radius:7px;padding:10px 16px;background:#087f8c;color:#fff;font-weight:700;cursor:pointer}.paper{width:min(850px,calc(100% - 32px));min-height:1050px;margin:0 auto 30px;padding:58px 66px;background:#fff;box-shadow:0 8px 35px #0001}.letterhead{display:flex;align-items:center;gap:18px;border-bottom:3px double #18343a;padding-bottom:18px}.logo{width:64px;height:64px;border:2px solid #087f8c;border-radius:50%;display:grid;place-items:center;color:#087f8c;font-size:34px;font-weight:bold}.letterhead h1{font-size:23px;margin:0 0 5px;letter-spacing:1px}.letterhead p{margin:2px 0;font-size:12px;color:#4f656b}.title{text-align:center;margin:35px 0 24px}.title h2{font-size:18px;text-decoration:underline;margin:0 0 6px}.title p{margin:0;font-size:13px}.bodycopy{font-size:14px;line-height:1.8}.identity{margin:18px 0 20px 28px}.identity div{display:grid;grid-template-columns:165px 12px 1fr;margin:7px 0}.sign{width:260px;margin:55px 0 0 auto;text-align:center;font-size:14px}.sign .space{height:78px}.sign strong{text-decoration:underline}.foot{margin-top:65px;padding-top:10px;border-top:1px solid #ccd5d8;color:#718187;font-size:10px;text-align:center}@media print{body{background:#fff}.toolbar{display:none}.paper{width:100%;min-height:0;margin:0;padding:35px 48px;box-shadow:none}@page{size:A4;margin:15mm}}
</style></head><body>
<div class="toolbar"><button onclick="window.print()">Cetak Surat</button></div>
<main class="paper">
<header class="letterhead"><div class="logo">+</div><div><h1>RS SKM</h1><p><strong>SENTRA KESEHATAN MASYARAKAT</strong></p><p>Pelayanan Kesehatan dan Pemeriksaan Medis</p><p>Surat Keterangan Dokter • Dokumen elektronik internal</p></div></header>
<div class="title"><h2>SURAT KETERANGAN DOKTER</h2><p>Nomor: <?=e($cert['certificate_number'])?></p></div>
<div class="bodycopy"><p>Yang bertanda tangan di bawah ini, dokter RS SKM, menerangkan bahwa:</p>
<div class="identity"><div><span>Nama</span><span>:</span><strong><?=e($cert['patient_name'])?></strong></div><div><span>Nomor Rekam Medis</span><span>:</span><?=e($cert['medical_record_number'])?></div><div><span>NIK</span><span>:</span><?=e($cert['nik'])?></div><div><span>Tanggal Pemeriksaan</span><span>:</span><?=e(tgl($cert['created_at']))?></div></div>
<p>Berdasarkan hasil pemeriksaan dan pertimbangan medis, pasien tersebut memerlukan istirahat selama <strong><?= (int)$cert['rest_days']?> (<?= (int)$cert['rest_days']?>) hari</strong>, terhitung sejak <strong><?=e(tgl($cert['rest_start_date']))?></strong> sampai dengan <strong><?=e(tgl($cert['rest_end_date']))?></strong>.</p>
<p>Diagnosis/keterangan medis: <strong><?=nl2br(e($cert['diagnosis']))?></strong>.</p>
<p>Demikian surat keterangan ini dibuat berdasarkan pemeriksaan yang telah dilakukan agar dapat dipergunakan sebagaimana mestinya.</p></div>
<div class="sign"><p>Jakarta, <?=e(tgl($cert['certificate_approved_at']))?><br>Dokter Pemeriksa,</p><div class="space"></div><strong><?=e($cert['doctor_name'])?></strong><br><span>Dokter <?=e($cert['specialization'] ?? 'Umum')?></span><br><span>SIP: <?=e($cert['sip_number'] ?: 'Belum dicantumkan')?></span></div>
<div class="foot">RS SKM — Sentra Kesehatan Masyarakat · Nomor pendaftaran: <?=e($cert['registration_number'])?> · Disahkan secara elektronik oleh dokter pemeriksa.</div>
</main></body></html>
