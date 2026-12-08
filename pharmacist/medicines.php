<?php
session_start();
require_once __DIR__ . '/../config/database.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: ../auth/login.php');
    exit;
}
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'pharmacist') {
    header('Location: ../public/index.php');
    exit;
}

function e($value): string {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}
function redirectWithMessage(string $message, string $type = 'success'): void {
    $_SESSION['medicine_message'] = ['text' => $message, 'type' => $type];
    header('Location: medicines.php');
    exit;
}

if (empty($_SESSION['medicine_csrf'])) {
    $_SESSION['medicine_csrf'] = bin2hex(random_bytes(32));
}
$csrf = $_SESSION['medicine_csrf'];
$validStatuses = ['available', 'empty', 'inactive'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token']) || !hash_equals($csrf, (string) $_POST['csrf_token'])) {
        redirectWithMessage('Sesi formulir tidak valid. Muat ulang halaman dan coba lagi.', 'danger');
    }

    $action = $_POST['action'] ?? '';
    $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT) ?: 0;

    if ($action === 'save') {
        $name = trim((string) ($_POST['name'] ?? ''));
        $category = trim((string) ($_POST['category'] ?? ''));
        $stockInput = trim((string) ($_POST['stock'] ?? ''));
        $unit = trim((string) ($_POST['unit'] ?? ''));
        $priceInput = trim((string) ($_POST['price'] ?? ''));
        $description = trim((string) ($_POST['description'] ?? ''));
        $status = (string) ($_POST['status'] ?? 'available');

        if ($name === '' || $unit === '' || $stockInput === '' || $priceInput === '') {
            redirectWithMessage('Nama obat, stok, satuan, dan harga wajib diisi.', 'danger');
        }
        if (!ctype_digit($stockInput)) {
            redirectWithMessage('Stok harus berupa bilangan bulat nol atau lebih.', 'danger');
        }
        if (!is_numeric($priceInput) || (float) $priceInput < 0) {
            redirectWithMessage('Harga harus berupa angka nol atau lebih.', 'danger');
        }
        if (!in_array($status, $validStatuses, true)) {
            $status = 'available';
        }

        $stock = (int) $stockInput;
        $price = (float) $priceInput;
        if ($stock === 0 && $status === 'available') $status = 'empty';
        if ($stock > 0 && $status === 'empty') $status = 'available';

        if ($id > 0) {
            $stmt = $conn->prepare("UPDATE medicines SET name=?, category=NULLIF(?, ''), stock=?, unit=?, price=?, description=NULLIF(?, ''), status=? WHERE id=?");
            if (!$stmt) redirectWithMessage('Tidak dapat menyiapkan query pembaruan obat.', 'danger');
            $stmt->bind_param('ssisdssi', $name, $category, $stock, $unit, $price, $description, $status, $id);
            $successMessage = 'Data obat berhasil diperbarui.';
        } else {
            $stmt = $conn->prepare("INSERT INTO medicines (name, category, stock, unit, price, description, status) VALUES (?, NULLIF(?, ''), ?, ?, ?, NULLIF(?, ''), ?)");
            if (!$stmt) redirectWithMessage('Tidak dapat menyiapkan query penyimpanan obat.', 'danger');
            $stmt->bind_param('ssisdss', $name, $category, $stock, $unit, $price, $description, $status);
            $successMessage = 'Obat baru berhasil ditambahkan.';
        }

        if (!$stmt->execute()) {
            $stmt->close();
            redirectWithMessage('Gagal menyimpan obat. Periksa data dan koneksi database.', 'danger');
        }
        $stmt->close();
        redirectWithMessage($successMessage);
    }

    if ($action === 'deactivate') {
        if ($id < 1) redirectWithMessage('ID obat tidak valid.', 'danger');
        $stmt = $conn->prepare("UPDATE medicines SET status='inactive' WHERE id=?");
        if (!$stmt) redirectWithMessage('Tidak dapat menyiapkan query penonaktifan obat.', 'danger');
        $stmt->bind_param('i', $id);
        $ok = $stmt->execute();
        $stmt->close();
        redirectWithMessage($ok ? 'Obat dinonaktifkan. Data tidak dihapus permanen.' : 'Gagal menonaktifkan obat.', $ok ? 'success' : 'danger');
    }
}

$editMedicine = null;
$editId = filter_input(INPUT_GET, 'edit', FILTER_VALIDATE_INT) ?: 0;
if ($editId > 0) {
    $stmt = $conn->prepare('SELECT id,name,category,stock,unit,price,description,status FROM medicines WHERE id=?');
    if ($stmt) {
        $stmt->bind_param('i', $editId);
        $stmt->execute();
        $result = $stmt->get_result();
        $editMedicine = $result ? $result->fetch_assoc() : null;
        $stmt->close();
    }
}

$q = trim((string) ($_GET['q'] ?? ''));
$statusFilter = (string) ($_GET['status'] ?? '');
$sql = 'SELECT id,name,category,stock,unit,price,description,status FROM medicines';
$where = [];
$params = [];
$types = '';
if ($q !== '') {
    $where[] = '(name LIKE ? OR category LIKE ? OR description LIKE ?)';
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like);
    $types .= 'sss';
}
if (in_array($statusFilter, $validStatuses, true)) {
    $where[] = 'status=?';
    $params[] = $statusFilter;
    $types .= 's';
}
if ($where) $sql .= ' WHERE ' . implode(' AND ', $where);
$sql .= " ORDER BY FIELD(status,'available','empty','inactive'), name ASC";
$medicines = [];
$stmt = $conn->prepare($sql);
if ($stmt) {
    if ($params) $stmt->bind_param($types, ...$params);
    if ($stmt->execute()) {
        $result = $stmt->get_result();
        while ($row = $result->fetch_assoc()) $medicines[] = $row;
    }
    $stmt->close();
}

$stats = ['total'=>0, 'available'=>0, 'empty'=>0, 'low'=>0];
$result = $conn->query("SELECT COUNT(*) AS total, SUM(status='available') AS available_count, SUM(status='empty') AS empty_count, SUM(status='available' AND stock BETWEEN 1 AND 10) AS low_count FROM medicines WHERE status <> 'inactive'");
if ($result && ($row = $result->fetch_assoc())) {
    $stats = ['total'=>(int)$row['total'], 'available'=>(int)$row['available_count'], 'empty'=>(int)$row['empty_count'], 'low'=>(int)$row['low_count']];
}
$message = $_SESSION['medicine_message'] ?? null;
unset($_SESSION['medicine_message']);
$form = $editMedicine ?: ['id'=>'','name'=>'','category'=>'','stock'=>'0','unit'=>'tablet','price'=>'0','description'=>'','status'=>'available'];
$units = ['tablet','kapsul','botol','strip','tube','sachet','pcs','ml','box'];
?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Data Obat | RS SKM Hospital</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
<style>
 :root{--teal:#087f8c;--dark:#05616b;--pale:#e8f8f9;--mint:#e8f8f9;--ink:#17383e;--muted:#71858a;--bg:#f4f8fa;--line:#e8eef0}
*{box-sizing:border-box}body{margin:0;background:var(--bg);color:var(--ink);font-family:Inter,system-ui,-apple-system,"Segoe UI",sans-serif}
.layout{min-height:100vh;display:flex}.sidebar{width:255px;background:#fff;border-right:1px solid var(--line);padding:25px 17px;display:flex;flex-direction:column;flex-shrink:0}
.brand{display:flex;gap:12px;align-items:center;padding:0 8px 28px}.brand-icon{width:44px;height:44px;border-radius:14px;background:var(--teal);color:#fff;display:grid;place-items:center;font-size:22px}.brand strong{display:block;font-size:16px}.brand small{color:var(--muted);font-size:10px;letter-spacing:2px}
.nav-caption{font-size:10px;color:#98a7ab;font-weight:800;letter-spacing:1.5px;padding:12px 12px 8px}.nav-link-custom{display:flex;align-items:center;gap:12px;padding:12px;border-radius:12px;text-decoration:none;color:#657a80;font-size:13px;font-weight:600;margin:2px 0}.nav-link-custom i{font-size:17px;width:22px;text-align:center}.nav-link-custom.active,.nav-link-custom:hover{background:var(--mint);color:var(--dark)}.sidebar-bottom{margin-top:auto;padding:15px 8px 0}.profile-mini{display:flex;align-items:center;gap:10px;padding:14px 5px;border-top:1px solid var(--line)}.avatar{width:38px;height:38px;border-radius:12px;background:var(--mint);color:var(--teal);display:grid;place-items:center;font-size:18px}.profile-mini strong{font-size:12px;display:block}.profile-mini small{font-size:11px;color:var(--muted)}
.main{flex:1;min-width:0;padding:27px 32px 35px}.topbar{display:flex;align-items:center;justify-content:space-between;gap:15px;margin-bottom:24px}.eyebrow{color:var(--teal);font-size:11px;font-weight:800;letter-spacing:1.4px;text-transform:uppercase}.topbar h1{font-size:25px;font-weight:800;margin:4px 0 0;letter-spacing:-.7px}.date-pill{background:#fff;border:1px solid var(--line);border-radius:12px;padding:11px 14px;color:#61777d;font-size:12px;white-space:nowrap}
.wrap{max-width:1500px;margin:0 auto;padding:0}.subtle{color:var(--muted)}.panel,.stat{background:#fff;border:1px solid var(--line);border-radius:17px;box-shadow:0 4px 18px rgba(18,52,59,.035)}.stat{padding:19px;height:100%}.stat-value{font-size:1.8rem;font-weight:750}.stat-icon{width:40px;height:40px;display:flex;align-items:center;justify-content:center;border-radius:12px;background:var(--pale);color:var(--teal)}.btn-teal{background:var(--teal);border-color:var(--teal);color:white}.btn-teal:hover{background:var(--dark);border-color:var(--dark);color:white}.form-control,.form-select{border-color:#dbe5e7;border-radius:10px;padding:.65rem .8rem}.table thead th{background:#f5f9fa;color:#64777c;font-size:.77rem;text-transform:uppercase;letter-spacing:.04em;white-space:nowrap}.table td,.table th{padding:13px;vertical-align:middle;border-color:#edf2f3}.status{display:inline-block;border-radius:99px;padding:.4rem .65rem;font-size:.85rem;font-weight:600}.available{background:#e2f7ed;color:#14734c}.empty{background:#fff1d9;color:#895900}.inactive{background:#edf0f2;color:#5e6a70}.stock-low{color:#b45309;font-weight:700}.empty-state{text-align:center;padding:38px;color:var(--muted)}
@media(max-width:1100px){.sidebar{width:250px}.main{padding:24px}.stat-value{font-size:1.55rem}}
@media(max-width:680px){.layout{display:block}.sidebar{width:100%;padding:15px;display:block;border-right:0;border-bottom:1px solid var(--line)}.brand{padding-bottom:12px}.sidebar nav,.nav-caption,.sidebar-bottom{display:block}.sidebar-bottom{margin-top:18px;padding:15px 8px 0}.profile-mini{display:flex}.main{padding:20px 14px}.topbar{align-items:flex-start}.topbar h1{font-size:21px}.date-pill{font-size:10px;padding:9px}.wrap{padding:0}.panel{border-radius:14px}}
</style></head>
<body>
<div class="layout">
<aside class="sidebar">
  <div class="brand"><div class="brand-icon"><i class="bi bi-heart-pulse-fill"></i></div><div><strong>RS SKM</strong><small>SENTRA KESEHATAN MASYARAKAT</small></div></div>
  <nav>
    <div class="nav-caption">MENU APOTEK</div>
    <a class="nav-link-custom" href="dashboard.php"><i class="bi bi-grid-1x2"></i>Dashboard</a>
    <a class="nav-link-custom" href="prescriptions.php"><i class="bi bi-prescription2"></i>Resep Masuk</a>
    <a class="nav-link-custom active" href="medicines.php"><i class="bi bi-capsule"></i>Data Obat</a>
    <a class="nav-link-custom" href="stock.php"><i class="bi bi-box-seam"></i>Stok Obat</a>
  </nav>
  <div class="sidebar-bottom">
    <a class="nav-link-custom" href="../auth/logout.php"><i class="bi bi-box-arrow-left"></i> Keluar</a>
    <div class="profile-mini"><div class="avatar"><i class="bi bi-person-fill"></i></div><div><strong><?= e($_SESSION['name'] ?? $_SESSION['username'] ?? 'Apoteker') ?></strong><small>Petugas Apotek</small></div></div>
  </div>
</aside>
<main class="main">
  <header class="topbar"><div><div class="eyebrow">Sistem Informasi Rumah Sakit</div><h1>Data Obat</h1></div><div class="date-pill"><i class="bi bi-calendar3 me-2"></i><?= date('d/m/Y') ?></div></header>
  <div class="wrap">
<div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4"><div><div class="small text-uppercase fw-bold mb-2" style="color:var(--teal)">Farmasi & Persediaan</div><h1 class="h2 fw-bold mb-1">Data Obat</h1><p class="subtle mb-0">Kelola nama obat, kategori, harga, satuan, dan stok.</p></div><button class="btn btn-teal px-4 py-2" data-bs-toggle="collapse" data-bs-target="#medicineForm">+ <?= $editMedicine ? 'Edit Obat' : 'Tambah Obat' ?></button></div>
<?php if ($message): ?><div class="alert alert-<?= e($message['type'] ?? 'success') ?> alert-dismissible fade show"><?= e($message['text'] ?? '') ?><button class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button></div><?php endif; ?>
<div class="row g-3 mb-4"><div class="col-6 col-xl-3"><div class="stat"><div class="d-flex justify-content-between mb-3"><span class="subtle">Total obat aktif</span><span class="stat-icon">💊</span></div><div class="stat-value"><?= $stats['total'] ?></div></div></div><div class="col-6 col-xl-3"><div class="stat"><div class="d-flex justify-content-between mb-3"><span class="subtle">Tersedia</span><span class="stat-icon">✓</span></div><div class="stat-value"><?= $stats['available'] ?></div></div></div><div class="col-6 col-xl-3"><div class="stat"><div class="d-flex justify-content-between mb-3"><span class="subtle">Stok habis</span><span class="stat-icon">⚠</span></div><div class="stat-value"><?= $stats['empty'] ?></div></div></div><div class="col-6 col-xl-3"><div class="stat"><div class="d-flex justify-content-between mb-3"><span class="subtle">Stok menipis (≤10)</span><span class="stat-icon">📦</span></div><div class="stat-value"><?= $stats['low'] ?></div></div></div></div>
<div class="collapse <?= $editMedicine ? 'show' : '' ?> mb-4" id="medicineForm"><section class="panel p-4"><div class="d-flex justify-content-between align-items-center mb-3"><h2 class="h5 fw-bold mb-0"><?= $editMedicine ? 'Edit Informasi Obat' : 'Tambah Obat Baru' ?></h2><?php if ($editMedicine): ?><a class="btn btn-sm btn-outline-secondary" href="medicines.php">Batal edit</a><?php endif; ?></div>
<form method="post" action="medicines.php" class="row g-3"><input type="hidden" name="csrf_token" value="<?= e($csrf) ?>"><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= e($form['id']) ?>">
<div class="col-md-6"><label class="form-label">Nama obat *</label><input class="form-control" name="name" maxlength="150" required value="<?= e($form['name']) ?>" placeholder="Contoh: Paracetamol 500 mg"></div><div class="col-md-6"><label class="form-label">Kategori</label><input class="form-control" name="category" maxlength="100" value="<?= e($form['category']) ?>" placeholder="Contoh: Analgesik"></div>
<div class="col-md-4"><label class="form-label">Stok *</label><input class="form-control" type="number" name="stock" min="0" step="1" required value="<?= e($form['stock']) ?>"></div><div class="col-md-4"><label class="form-label">Satuan *</label><select class="form-select" name="unit" required><?php foreach ($units as $unit): ?><option value="<?= e($unit) ?>" <?= $form['unit']===$unit?'selected':'' ?>><?= e(ucfirst($unit)) ?></option><?php endforeach; ?><?php if (!in_array((string)$form['unit'],$units,true)): ?><option selected value="<?= e($form['unit']) ?>"><?= e($form['unit']) ?></option><?php endif; ?></select></div><div class="col-md-4"><label class="form-label">Harga per satuan (Rp) *</label><input class="form-control" type="number" name="price" min="0" step="0.01" required value="<?= e($form['price']) ?>"></div>
<div class="col-md-6"><label class="form-label">Status</label><select class="form-select" name="status"><option value="available" <?= $form['status']==='available'?'selected':'' ?>>Tersedia</option><option value="empty" <?= $form['status']==='empty'?'selected':'' ?>>Stok habis</option><?php if ($editMedicine): ?><option value="inactive" <?= $form['status']==='inactive'?'selected':'' ?>>Nonaktif</option><?php endif; ?></select></div><div class="col-md-6"><label class="form-label">Deskripsi</label><textarea class="form-control" name="description" rows="2" placeholder="Keterangan tambahan (opsional)"><?= e($form['description']) ?></textarea></div><div class="col-12 d-flex justify-content-end gap-2"><a class="btn btn-outline-secondary" href="medicines.php">Batal</a><button class="btn btn-teal px-4" type="submit">Simpan Obat</button></div></form></section></div>
<section class="panel overflow-hidden"><div class="p-4 border-bottom d-flex flex-wrap justify-content-between align-items-center gap-3"><div><h2 class="h5 fw-bold mb-1">Daftar Obat</h2><p class="small subtle mb-0">Data tersimpan di tabel medicines.</p></div><form method="get" action="medicines.php" class="d-flex flex-wrap gap-2"><input class="form-control" type="search" name="q" value="<?= e($q) ?>" placeholder="Cari nama/kategori..." style="min-width:190px"><select class="form-select" name="status"><option value="">Semua status</option><option value="available" <?= $statusFilter==='available'?'selected':'' ?>>Tersedia</option><option value="empty" <?= $statusFilter==='empty'?'selected':'' ?>>Stok habis</option><option value="inactive" <?= $statusFilter==='inactive'?'selected':'' ?>>Nonaktif</option></select><button class="btn btn-outline-secondary">Cari</button><?php if ($q!=='' || in_array($statusFilter,$validStatuses,true)): ?><a class="btn btn-outline-secondary" href="medicines.php">Reset</a><?php endif; ?></form></div>
<div class="table-responsive"><table class="table mb-0"><thead><tr><th>Obat</th><th>Kategori</th><th>Stok</th><th>Harga</th><th>Status</th><th>Aksi</th></tr></thead><tbody>
<?php if (!$medicines): ?><tr><td colspan="6"><div class="empty-state"><div class="fs-1 mb-2">💊</div><div class="fw-semibold mb-1">Belum ada data obat</div><div class="small mb-3">Tambahkan obat untuk mulai mengelola persediaan.</div><button class="btn btn-sm btn-teal" data-bs-toggle="collapse" data-bs-target="#medicineForm">+ Tambah Obat</button></div></td></tr><?php else: foreach ($medicines as $m): $st=$m['status']; $label=$st==='available'?'Tersedia':($st==='empty'?'Stok habis':'Nonaktif'); $badge=$st==='available'?'available':($st==='empty'?'empty':'inactive'); ?>
<tr><td><div class="fw-semibold"><?= e($m['name']) ?></div><div class="small subtle"><?= e($m['unit']) ?> · ID <?= (int)$m['id'] ?></div><?php if ($m['description']): ?><div class="small subtle mt-1"><?= e($m['description']) ?></div><?php endif; ?></td><td><?= e($m['category'] ?: '—') ?></td><td><span class="<?= (int)$m['stock']>0 && (int)$m['stock']<=10 && $st==='available'?'stock-low':'' ?>"><?= (int)$m['stock'] ?></span> <?= e($m['unit']) ?><?php if ((int)$m['stock']>0 && (int)$m['stock']<=10 && $st==='available'): ?><div class="small text-warning-emphasis">Stok menipis</div><?php endif; ?></td><td>Rp <?= number_format((float)$m['price'],0,',','.') ?></td><td><span class="status <?= e($badge) ?>"><?= e($label) ?></span></td><td><div class="d-flex gap-2"><a class="btn btn-sm btn-outline-primary" href="medicines.php?edit=<?= (int)$m['id'] ?>">Edit</a><?php if ($st!=='inactive'): ?><form method="post" action="medicines.php" onsubmit="return confirm('Nonaktifkan obat ini? Data tidak dihapus permanen.');"><input type="hidden" name="csrf_token" value="<?= e($csrf) ?>"><input type="hidden" name="action" value="deactivate"><input type="hidden" name="id" value="<?= (int)$m['id'] ?>"><button class="btn btn-sm btn-outline-danger">Nonaktifkan</button></form><?php endif; ?></div></td></tr>
<?php endforeach; endif; ?></tbody></table></div><div class="p-3 border-top small subtle">Jumlah baris ditampilkan: <?= count($medicines) ?>. Obat dinonaktifkan, bukan dihapus permanen, agar riwayat resep tetap aman.</div></section><p class="small subtle mt-3">Catatan: stok menipis ditandai saat stok 1–10 unit.</p>
</div>
  <div class="text-center small subtle mt-4">© <?= date('Y') ?> RS SKM — Sentra Kesehatan Masyarakat</div>
</main>
</div><script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script></body></html>
