
<?php

// Data barang kini memakai satu tampilan utama agar tidak ada halaman lama
// yang berbeda tema dari dashboard.
header('Location: dashboard.php?page=barang');
exit;

// =====================================================
// PINJAMIN - MANAJEMEN DATA BARANG
// =====================================================

// 1. AUTENTIKASI DAN KONEKSI DATABASE
require_once __DIR__ . '/../includes/auth.php';

$pdo = db();

if (!$pdo instanceof PDO) {
    die('Koneksi database tidak valid.');
}

$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

// Ambil pengguna melalui autentikasi bawaan proyek.
$user = current_user();

if (!$user) {
    header('Location: ../login.php');
    exit;
}

// Mendukung data pengguna berbentuk array maupun object.
$role = is_array($user)
    ? strtolower(trim((string)($user['role'] ?? '')))
    : strtolower(trim((string)($user->role ?? '')));

if ($role !== 'admin') {
    http_response_code(403);
    exit('Akses ditolak. Halaman ini hanya untuk administrator.');
}

$namaAdmin = is_array($user)
    ? (
        $user['nama_lengkap']
        ?? $user['nama']
        ?? $user['username']
        ?? 'Administrator'
    )
    : (
        $user->nama_lengkap
        ?? $user->nama
        ?? $user->username
        ?? 'Administrator'
    );

// Pastikan session aktif untuk CSRF dan notifikasi.
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

if (empty($_SESSION['csrf_barang'])) {
    $_SESSION['csrf_barang'] = bin2hex(random_bytes(32));
}

// =====================================================
// 2. HELPER
// =====================================================

function barangEscape($value): string
{
    return htmlspecialchars(
        (string)($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

function barangRedirect(): never
{
    header('Location: barang.php');
    exit;
}

function barangFlash(string $type, string $message): void
{
    $_SESSION['barang_flash'] = [
        'type' => $type,
        'message' => $message
    ];
}

// =====================================================
// 3. PROSES CRUD
// =====================================================

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $token = $_POST['csrf_token'] ?? '';

        if (
            !is_string($token) ||
            !hash_equals($_SESSION['csrf_barang'], $token)
        ) {
            throw new RuntimeException(
                'Token keamanan tidak valid. Muat ulang halaman.'
            );
        }

        $aksi = $_POST['aksi'] ?? '';

        // ---------------------------------------------
        // TAMBAH BARANG
        // ---------------------------------------------

        if ($aksi === 'tambah') {
            $kode = strtoupper(trim($_POST['kode_barang'] ?? ''));
            $nama = trim($_POST['nama_barang'] ?? '');
            $kategori = (int)($_POST['id_kategori'] ?? 0);

            $stok = filter_var(
                $_POST['stok'] ?? null,
                FILTER_VALIDATE_INT
            );

            $kondisi = strtolower(trim($_POST['kondisi'] ?? 'baik'));
            $keterangan = trim($_POST['keterangan'] ?? '');

            if ($kode === '' || $nama === '') {
                throw new RuntimeException(
                    'Kode dan nama barang wajib diisi.'
                );
            }

            if (strlen($kode) > 20 || strlen($nama) > 100) {
                throw new RuntimeException(
                    'Kode maksimal 20 karakter dan nama maksimal 100 karakter.'
                );
            }

            if ($kategori <= 0) {
                throw new RuntimeException(
                    'Silakan pilih kategori barang.'
                );
            }

            if ($stok === false || $stok < 0) {
                throw new RuntimeException(
                    'Jumlah stok tidak valid.'
                );
            }

            if (!in_array(
                $kondisi,
                ['baik', 'rusak ringan', 'rusak berat'],
                true
            )) {
                throw new RuntimeException(
                    'Kondisi barang tidak valid.'
                );
            }

            if (strlen($keterangan) > 255) {
                throw new RuntimeException(
                    'Keterangan maksimal 255 karakter.'
                );
            }

            $checkKategori = $pdo->prepare(
                "SELECT id_kategori
                 FROM kategori
                 WHERE id_kategori = ?"
            );

            $checkKategori->execute([$kategori]);

            if (!$checkKategori->fetch()) {
                throw new RuntimeException(
                    'Kategori barang tidak ditemukan.'
                );
            }

            $checkKode = $pdo->prepare(
                "SELECT id_barang
                 FROM barang
                 WHERE kode_barang = ?"
            );

            $checkKode->execute([$kode]);

            if ($checkKode->fetch()) {
                throw new RuntimeException(
                    'Kode barang sudah digunakan.'
                );
            }

            $stmt = $pdo->prepare("
                INSERT INTO barang (
                    id_kategori,
                    kode_barang,
                    nama_barang,
                    stok,
                    kondisi,
                    keterangan
                ) VALUES (?, ?, ?, ?, ?, ?)
            ");

            $stmt->execute([
                $kategori,
                $kode,
                $nama,
                $stok,
                $kondisi,
                $keterangan
            ]);

            barangFlash('success', 'Barang berhasil ditambahkan.');
            barangRedirect();
        }

        // ---------------------------------------------
        // EDIT BARANG
        // ---------------------------------------------

        elseif ($aksi === 'edit') {
            $id = (int)($_POST['id_barang'] ?? 0);
            $kode = strtoupper(trim($_POST['kode_barang'] ?? ''));
            $nama = trim($_POST['nama_barang'] ?? '');
            $kategori = (int)($_POST['id_kategori'] ?? 0);

            $stok = filter_var(
                $_POST['stok'] ?? null,
                FILTER_VALIDATE_INT
            );

            $kondisi = strtolower(trim($_POST['kondisi'] ?? ''));
            $keterangan = trim($_POST['keterangan'] ?? '');

            if ($id <= 0 || $kode === '' || $nama === '') {
                throw new RuntimeException(
                    'Data barang tidak lengkap.'
                );
            }

            if (strlen($kode) > 20 || strlen($nama) > 100) {
                throw new RuntimeException(
                    'Kode maksimal 20 karakter dan nama maksimal 100 karakter.'
                );
            }

            if ($stok === false || $stok < 0 || $kategori <= 0) {
                throw new RuntimeException(
                    'Kategori atau stok tidak valid.'
                );
            }

            if (!in_array(
                $kondisi,
                ['baik', 'rusak ringan', 'rusak berat'],
                true
            )) {
                throw new RuntimeException(
                    'Kondisi barang tidak valid.'
                );
            }

            if (strlen($keterangan) > 255) {
                throw new RuntimeException(
                    'Keterangan maksimal 255 karakter.'
                );
            }

            $check = $pdo->prepare("
                SELECT id_barang
                FROM barang
                WHERE id_barang = ?
            ");

            $check->execute([$id]);

            if (!$check->fetch()) {
                throw new RuntimeException(
                    'Barang yang akan diedit tidak ditemukan.'
                );
            }

            $check = $pdo->prepare("
                SELECT id_barang
                FROM barang
                WHERE kode_barang = ?
                AND id_barang != ?
            ");

            $check->execute([$kode, $id]);

            if ($check->fetch()) {
                throw new RuntimeException(
                    'Kode barang telah digunakan barang lain.'
                );
            }

            $check = $pdo->prepare("
                SELECT id_kategori
                FROM kategori
                WHERE id_kategori = ?
            ");

            $check->execute([$kategori]);

            if (!$check->fetch()) {
                throw new RuntimeException(
                    'Kategori tidak ditemukan.'
                );
            }

            $stmt = $pdo->prepare("
                UPDATE barang
                SET
                    id_kategori = ?,
                    kode_barang = ?,
                    nama_barang = ?,
                    stok = ?,
                    kondisi = ?,
                    keterangan = ?
                WHERE id_barang = ?
            ");

            $stmt->execute([
                $kategori,
                $kode,
                $nama,
                $stok,
                $kondisi,
                $keterangan,
                $id
            ]);

            barangFlash('success', 'Data barang berhasil diperbarui.');
            barangRedirect();
        }

        // ---------------------------------------------
        // HAPUS BARANG
        // ---------------------------------------------

        elseif ($aksi === 'hapus') {
            $id = (int)($_POST['id_barang'] ?? 0);

            if ($id <= 0) {
                throw new RuntimeException(
                    'ID barang tidak valid.'
                );
            }

            // Periksa apakah barang memiliki riwayat peminjaman.
            $check = $pdo->prepare("
                SELECT COUNT(*)
                FROM peminjaman
                WHERE id_barang = ?
            ");

            $check->execute([$id]);

            if ((int)$check->fetchColumn() > 0) {
                throw new RuntimeException(
                    'Barang tidak dapat dihapus karena memiliki riwayat peminjaman.'
                );
            }

            $stmt = $pdo->prepare("
                DELETE FROM barang
                WHERE id_barang = ?
            ");

            $stmt->execute([$id]);

            barangFlash('success', 'Barang berhasil dihapus.');
            barangRedirect();
        }

        else {
            throw new RuntimeException('Aksi tidak dikenal.');
        }

    } catch (PDOException $e) {
        if ($e->getCode() === '23000') {
            $error = 'Data tidak dapat diproses karena terkait dengan data lain atau melanggar aturan database.';
        } else {
            error_log($e->getMessage());
            $error = 'Terjadi kesalahan database. Periksa struktur tabel.';
        }

    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

// =====================================================
// 4. NOTIFIKASI
// =====================================================

$flash = $_SESSION['barang_flash'] ?? null;
unset($_SESSION['barang_flash']);

// =====================================================
// 5. PENCARIAN DAN FILTER
// =====================================================

$cari = trim($_GET['cari'] ?? '');
$kategoriFilter = (int)($_GET['kategori'] ?? 0);
$kondisiFilter = strtolower(trim($_GET['kondisi'] ?? ''));

$sql = "
    SELECT
        b.id_barang,
        b.id_kategori,
        b.kode_barang,
        b.nama_barang,
        b.stok,
        b.kondisi,
        b.keterangan,
        k.nama_kategori
    FROM barang b
    LEFT JOIN kategori k
        ON b.id_kategori = k.id_kategori
    WHERE 1=1
";

$params = [];

if ($cari !== '') {
    $sql .= "
        AND (
            b.kode_barang LIKE ?
            OR b.nama_barang LIKE ?
            OR k.nama_kategori LIKE ?
        )
    ";

    $keyword = "%{$cari}%";

    $params[] = $keyword;
    $params[] = $keyword;
    $params[] = $keyword;
}

if ($kategoriFilter > 0) {
    $sql .= " AND b.id_kategori = ?";
    $params[] = $kategoriFilter;
}

if (in_array(
    $kondisiFilter,
    ['baik', 'rusak ringan', 'rusak berat'],
    true
)) {
    $sql .= " AND b.kondisi = ?";
    $params[] = $kondisiFilter;
}

$sql .= " ORDER BY b.id_barang DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$dataBarang = $stmt->fetchAll();

// =====================================================
// 6. DATA KATEGORI
// =====================================================

$dataKategori = $pdo->query("
    SELECT id_kategori, nama_kategori
    FROM kategori
    ORDER BY nama_kategori ASC
")->fetchAll();

// =====================================================
// 7. STATISTIK INVENTARIS
// =====================================================

$statistik = $pdo->query("
    SELECT
        COUNT(*) AS total_jenis,
        COALESCE(SUM(stok), 0) AS total_stok,
        COALESCE(SUM(CASE WHEN kondisi = 'baik' THEN 1 ELSE 0 END), 0) AS total_baik,
        COALESCE(SUM(
            CASE
                WHEN kondisi IN ('rusak ringan', 'rusak berat')
                THEN 1 ELSE 0
            END
        ), 0) AS total_rusak
    FROM barang
")->fetch();

$totalJenis = (int)$statistik['total_jenis'];
$totalStok = (int)$statistik['total_stok'];
$totalBaik = (int)$statistik['total_baik'];
$totalRusak = (int)$statistik['total_rusak'];

$initial = strtoupper(substr((string)$namaAdmin, 0, 1));

?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Data Barang | PINJAMIN</title>

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

<style>
:root {
    --primary: #4169ff;
    --primary-dark: #3154df;
    --background: #f5f7fc;
    --border: #e4eaf5;
    --text: #17233c;
    --muted: #8290a8;
}

* {
    box-sizing: border-box;
}

body {
    margin: 0;
    background: var(--background);
    color: var(--text);
    font-family: "Segoe UI", Arial, sans-serif;
    font-size: 14px;
}

.main-content {
    width: 100%;
    padding: 0 20px 35px;
    margin: auto;
}

.topbar {
    min-height: 91px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    border-bottom: 1px solid var(--border);
    margin-bottom: 30px;
}

.brand-small {
    font-size: 10px;
    letter-spacing: 2px;
    color: var(--primary);
    font-weight: 800;
    margin-bottom: 7px;
}

.page-title {
    font-size: 27px;
    font-weight: 600;
    margin: 0;
}

.profile {
    display: flex;
    align-items: center;
    gap: 12px;
}

.avatar {
    width: 40px;
    height: 40px;
    border-radius: 50%;
    background: #dce6ff;
    color: var(--primary);
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: 800;
    border: 2px solid white;
}

.profile-name {
    font-weight: 700;
    font-size: 14px;
}

.profile-role {
    color: var(--muted);
    font-size: 12px;
}

.stats-grid {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 15px;
    margin-bottom: 23px;
}

.stat-card {
    background: #fff;
    border: 1px solid var(--border);
    border-radius: 14px;
    padding: 19px;
    display: flex;
    align-items: center;
    gap: 14px;
}

.stat-icon {
    width: 45px;
    height: 45px;
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 21px;
    background: #edf2ff;
    color: var(--primary);
}

.stat-label {
    color: var(--muted);
    font-size: 12px;
    margin-bottom: 4px;
}

.stat-number {
    font-size: 23px;
    font-weight: 750;
}

.panel {
    background: #fff;
    border: 1px solid var(--border);
    border-radius: 17px;
    padding: 24px;
    box-shadow: 0 12px 35px rgba(32,54,100,.06);
}

.panel-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 15px;
    margin-bottom: 22px;
}

.panel-title {
    font-size: 21px;
    font-weight: 650;
    margin: 0 0 5px;
}

.panel-description {
    color: var(--muted);
    margin: 0;
    font-size: 13px;
}

.btn-main {
    background: var(--primary);
    color: white;
    border: none;
    padding: 11px 17px;
    border-radius: 10px;
    font-weight: 650;
    transition: .2s;
    box-shadow: 0 7px 17px rgba(65,105,255,.18);
}

.btn-main:hover {
    background: var(--primary-dark);
    color: white;
    transform: translateY(-1px);
}

.search-area {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
    margin-bottom: 20px;
}

.search-box {
    position: relative;
    flex: 1;
    min-width: 200px;
}

.search-box i {
    position: absolute;
    top: 12px;
    left: 13px;
    color: var(--muted);
}

.search-box input {
    padding-left: 39px;
}

.form-control,
.form-select {
    min-height: 42px;
    border: 1px solid var(--border);
    border-radius: 9px;
    font-size: 13px;
}

.form-control:focus,
.form-select:focus {
    border-color: var(--primary);
    box-shadow: 0 0 0 3px rgba(65,105,255,.1);
}

.filter-select {
    width: 175px;
}

.table-container {
    overflow-x: auto;
    border: 1px solid var(--border);
    border-radius: 12px;
}

.table {
    min-width: 850px;
    margin: 0;
    vertical-align: middle;
}

.table thead th {
    background: #f7f9fd;
    color: #75839a;
    font-size: 11px;
    font-weight: 750;
    letter-spacing: .4px;
    text-transform: uppercase;
    padding: 15px 14px;
    border-bottom: 1px solid var(--border);
    white-space: nowrap;
}

.table tbody td {
    padding: 14px;
    border-color: #edf0f6;
    font-size: 13px;
}

.table tbody tr:hover {
    background: #fafbff;
}

.item-code {
    color: var(--primary);
    font-size: 12px;
    font-weight: 700;
}

.item-name {
    font-weight: 650;
    color: var(--text);
}

.category-badge {
    background: #edf2ff;
    color: #4169df;
    padding: 6px 10px;
    border-radius: 7px;
    font-size: 11px;
    font-weight: 650;
}

.stock-number {
    font-weight: 750;
    font-size: 14px;
}

.condition {
    padding: 6px 10px;
    border-radius: 7px;
    font-size: 11px;
    font-weight: 700;
    white-space: nowrap;
}

.condition-good {
    color: #16845b;
    background: #e7f8f0;
}

.condition-light {
    color: #a66b00;
    background: #fff4d9;
}

.condition-bad {
    color: #d04444;
    background: #ffebeb;
}

.action-btn {
    width: 32px;
    height: 32px;
    border: none;
    border-radius: 8px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    margin-right: 3px;
}

.edit-btn {
    background: #edf2ff;
    color: var(--primary);
}

.delete-btn {
    background: #fff0f0;
    color: #e05252;
}

.empty-state {
    padding: 55px 15px;
    text-align: center;
    color: var(--muted);
}

.empty-state i {
    font-size: 43px;
    color: #c8d4ef;
    display: block;
    margin-bottom: 12px;
}

.modal-content {
    border: none;
    border-radius: 15px;
    overflow: hidden;
}

.modal-header {
    padding: 19px 22px;
    border-bottom: 1px solid var(--border);
}

.modal-title {
    font-weight: 700;
    font-size: 18px;
}

.modal-body {
    padding: 22px;
}

.modal-footer {
    padding: 15px 22px;
    border-top: 1px solid var(--border);
}

.form-label {
    font-size: 12px;
    font-weight: 700;
    margin-bottom: 7px;
}

.required {
    color: #e05252;
}

@media(max-width: 950px) {
    .stats-grid {
        grid-template-columns: repeat(2, 1fr);
    }
}

@media(max-width: 600px) {
    .main-content {
        padding: 0 12px 25px;
    }

    .topbar {
        min-height: 78px;
        margin-bottom: 20px;
    }

    .page-title {
        font-size: 23px;
    }

    .panel {
        padding: 16px;
    }

    .stats-grid {
        gap: 9px;
    }

    .stat-card {
        padding: 12px;
        gap: 9px;
    }

    .stat-icon {
        width: 36px;
        height: 36px;
        font-size: 17px;
    }

    .stat-number {
        font-size: 19px;
    }

    .filter-select,
    .search-area > * {
        width: 100%;
    }
}
</style>
<link rel="stylesheet" href="../assets/css/theme-reference.css?v=20261207-3">
</head>

<body class="site-body page-data-barang">

<div class="main-content">

    <header class="topbar">
        <div>
            <div class="brand-small">SISTEM PEMINJAMAN BARANG</div>
            <h1 class="page-title">Data Barang</h1>
        </div>

        <div class="profile">
            <div class="avatar">
                <?= barangEscape($initial) ?>
            </div>

            <div>
                <div class="profile-name">
                    <?= barangEscape($namaAdmin) ?>
                </div>
                <div class="profile-role">Administrator</div>
            </div>
        </div>
    </header>

    <!-- STATISTIK -->

    <section class="stats-grid">

        <div class="stat-card">
            <div class="stat-icon">
                <i class="bi bi-box-seam"></i>
            </div>
            <div>
                <div class="stat-label">Jenis Barang</div>
                <div class="stat-number">
                    <?= number_format($totalJenis) ?>
                </div>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-icon">
                <i class="bi bi-boxes"></i>
            </div>
            <div>
                <div class="stat-label">Total Stok</div>
                <div class="stat-number">
                    <?= number_format($totalStok) ?>
                </div>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-icon">
                <i class="bi bi-check-circle"></i>
            </div>
            <div>
                <div class="stat-label">Kondisi Baik</div>
                <div class="stat-number">
                    <?= number_format($totalBaik) ?>
                </div>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-icon">
                <i class="bi bi-exclamation-circle"></i>
            </div>
            <div>
                <div class="stat-label">Barang Rusak</div>
                <div class="stat-number">
                    <?= number_format($totalRusak) ?>
                </div>
            </div>
        </div>

    </section>

    <!-- PANEL DATA BARANG -->

    <section class="panel">

        <div class="panel-heading">
            <div>
                <h2 class="panel-title">Inventaris Barang</h2>
                <p class="panel-description">
                    Kelola seluruh data barang dan inventaris peminjaman.
                </p>
            </div>

            <button
                type="button"
                class="btn-main"
                data-bs-toggle="modal"
                data-bs-target="#modalTambah">

                <i class="bi bi-plus-lg me-1"></i>
                Tambah Barang

            </button>
        </div>

        <!-- PENCARIAN -->

        <form method="GET" class="search-area">

            <div class="search-box">
                <i class="bi bi-search"></i>

                <input
                    type="text"
                    name="cari"
                    class="form-control"
                    placeholder="Scan RFID atau cari kode barang..."
                    value="<?= barangEscape($cari) ?>">
            </div>

            <select name="kategori" class="form-select filter-select">
                <option value="">Semua Kategori</option>

                <?php foreach ($dataKategori as $kategori): ?>
                    <option
                        value="<?= (int)$kategori['id_kategori'] ?>"
                        <?= $kategoriFilter === (int)$kategori['id_kategori'] ? 'selected' : '' ?>>

                        <?= barangEscape($kategori['nama_kategori']) ?>

                    </option>
                <?php endforeach; ?>
            </select>

            <select name="kondisi" class="form-select filter-select">
                <option value="">Semua Kondisi</option>

                <option value="baik"
                    <?= $kondisiFilter === 'baik' ? 'selected' : '' ?>>
                    Baik
                </option>

                <option value="rusak ringan"
                    <?= $kondisiFilter === 'rusak ringan' ? 'selected' : '' ?>>
                    Rusak Ringan
                </option>

                <option value="rusak berat"
                    <?= $kondisiFilter === 'rusak berat' ? 'selected' : '' ?>>
                    Rusak Berat
                </option>
            </select>

            <button type="submit" class="btn-main">
                <i class="bi bi-funnel me-1"></i>
                Filter
            </button>

            <a
                href="barang.php"
                class="btn btn-light border d-flex align-items-center justify-content-center">

                <i class="bi bi-arrow-counterclockwise"></i>

            </a>

        </form>

        <!-- TABEL BARANG -->

        <div class="table-container">

            <table class="table">

                <thead>
                    <tr>
                        <th>No.</th>
                        <th>UID RFID</th>
                        <th>Nama Barang</th>
                        <th>Kategori</th>
                        <th>Stok</th>
                        <th>Kondisi</th>
                        <th>Keterangan</th>
                        <th>Aksi</th>
                    </tr>
                </thead>

                <tbody>

                <?php if (!empty($dataBarang)): ?>

                    <?php foreach ($dataBarang as $i => $b): ?>

                        <?php
                        $kondisiClass = 'condition-good';

                        if ($b['kondisi'] === 'rusak ringan') {
                            $kondisiClass = 'condition-light';
                        }

                        if ($b['kondisi'] === 'rusak berat') {
                            $kondisiClass = 'condition-bad';
                        }

                        $editData = [
                            'id_barang' => (int)$b['id_barang'],
                            'kode_barang' => $b['kode_barang'],
                            'nama_barang' => $b['nama_barang'],
                            'id_kategori' => (int)$b['id_kategori'],
                            'stok' => (int)$b['stok'],
                            'kondisi' => $b['kondisi'],
                            'keterangan' => $b['keterangan']
                        ];
                        ?>

                        <tr>

                            <td><?= $i + 1 ?></td>

                            <td>
                                <span class="item-code">
                                    <?= barangEscape($b['kode_barang']) ?>
                                </span>
                            </td>

                            <td>
                                <span class="item-name">
                                    <?= barangEscape($b['nama_barang']) ?>
                                </span>
                            </td>

                            <td>
                                <span class="category-badge">
                                    <?= barangEscape($b['nama_kategori'] ?? 'Tanpa kategori') ?>
                                </span>
                            </td>

                            <td>
                                <span class="stock-number">
                                    <?= number_format((int)$b['stok']) ?>
                                </span>
                                <small class="text-muted">unit</small>
                            </td>

                            <td>
                                <span class="condition <?= $kondisiClass ?>">
                                    <?= barangEscape(ucwords($b['kondisi'])) ?>
                                </span>
                            </td>

                            <td>
                                <span class="text-muted">
                                    <?= barangEscape($b['keterangan'] ?: '-') ?>
                                </span>
                            </td>

                            <td>

                                <button
                                    type="button"
                                    class="action-btn edit-btn"
                                    title="Edit barang"
                                    onclick='editBarang(<?= htmlspecialchars(
                                        json_encode(
                                            $editData,
                                            JSON_HEX_APOS |
                                            JSON_HEX_QUOT |
                                            JSON_HEX_TAG |
                                            JSON_HEX_AMP
                                        ),
                                        ENT_QUOTES,
                                        "UTF-8"
                                    ) ?>)'>

                                    <i class="bi bi-pencil-square"></i>

                                </button>

                                <button
                                    type="button"
                                    class="action-btn delete-btn"
                                    title="Hapus barang"
                                    onclick='hapusBarang(
                                        <?= (int)$b['id_barang'] ?>,
                                        <?= json_encode(
                                            $b['nama_barang'],
                                            JSON_HEX_APOS |
                                            JSON_HEX_QUOT |
                                            JSON_HEX_TAG |
                                            JSON_HEX_AMP
                                        ) ?>
                                    )'>

                                    <i class="bi bi-trash3"></i>

                                </button>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="8">
                            <div class="empty-state">
                                <i class="bi bi-inbox"></i>

                                <h6 class="fw-bold text-dark">
                                    Data barang belum ditemukan
                                </h6>

                                <p class="mb-0">
                                    Silakan tambahkan barang atau ubah pencarian.
                                </p>
                            </div>
                        </td>
                    </tr>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

        <div class="d-flex justify-content-between align-items-center mt-3 flex-wrap gap-2">
            <small class="text-muted">
                Menampilkan <?= count($dataBarang) ?> data barang
            </small>

            <small class="text-muted">
                PINJAMIN &copy; <?= date('Y') ?>
            </small>
        </div>

    </section>

</div>

<!-- =================================================
     MODAL TAMBAH BARANG
================================================= -->

<div class="modal fade" id="modalTambah" tabindex="-1">

    <div class="modal-dialog modal-dialog-centered">

        <div class="modal-content">

            <form method="POST">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= barangEscape($_SESSION['csrf_barang']) ?>">

                <input type="hidden" name="aksi" value="tambah">

                <div class="modal-header">
                    <div>
                        <h5 class="modal-title">Tambah Barang Baru</h5>
                        <small class="text-muted">
                            Lengkapi informasi barang inventaris.
                        </small>
                    </div>

                    <button
                        type="button"
                        class="btn-close"
                        data-bs-dismiss="modal">
                    </button>
                </div>

                <div class="modal-body">

                    <div class="mb-3">
                        <label class="form-label">
                            UID RFID Barang <span class="required">*</span>
                        </label>

                        <input
                            type="text"
                            name="kode_barang"
                            class="form-control"
                            maxlength="20"
                            placeholder="Contoh: BRG-001"
                            required>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">
                            Nama Barang <span class="required">*</span>
                        </label>

                        <input
                            type="text"
                            name="nama_barang"
                            class="form-control"
                            maxlength="100"
                            placeholder="Masukkan nama barang"
                            required>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">
                            Kategori <span class="required">*</span>
                        </label>

                        <select
                            name="id_kategori"
                            class="form-select"
                            required>

                            <option value="">Pilih kategori barang</option>

                            <?php foreach ($dataKategori as $kat): ?>
                                <option value="<?= (int)$kat['id_kategori'] ?>">
                                    <?= barangEscape($kat['nama_kategori']) ?>
                                </option>
                            <?php endforeach; ?>

                        </select>
                    </div>

                    <div class="row">

                        <div class="col-6 mb-3">
                            <label class="form-label">Jumlah Stok</label>

                            <input
                                type="number"
                                name="stok"
                                class="form-control"
                                min="0"
                                value="1"
                                required>
                        </div>

                        <div class="col-6 mb-3">
                            <label class="form-label">Kondisi</label>

                            <select
                                name="kondisi"
                                class="form-select"
                                required>

                                <option value="baik">Baik</option>
                                <option value="rusak ringan">Rusak Ringan</option>
                                <option value="rusak berat">Rusak Berat</option>

                            </select>
                        </div>

                    </div>

                    <div class="mb-2">
                        <label class="form-label">Keterangan</label>

                        <textarea
                            name="keterangan"
                            class="form-control"
                            maxlength="255"
                            rows="3"
                            placeholder="Keterangan tambahan (opsional)"></textarea>
                    </div>

                </div>

                <div class="modal-footer">

                    <button
                        type="button"
                        class="btn btn-light border"
                        data-bs-dismiss="modal">
                        Batal
                    </button>

                    <button type="submit" class="btn-main">
                        <i class="bi bi-check-lg me-1"></i>
                        Simpan Barang
                    </button>

                </div>

            </form>

        </div>

    </div>

</div>

<!-- =================================================
     MODAL EDIT BARANG
================================================= -->

<div class="modal fade" id="modalEdit" tabindex="-1">

    <div class="modal-dialog modal-dialog-centered">

        <div class="modal-content">

            <form method="POST">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= barangEscape($_SESSION['csrf_barang']) ?>">

                <input type="hidden" name="aksi" value="edit">

                <input type="hidden" name="id_barang" id="edit_id">

                <div class="modal-header">
                    <div>
                        <h5 class="modal-title">Edit Data Barang</h5>
                        <small class="text-muted">
                            Perbarui informasi inventaris barang.
                        </small>
                    </div>

                    <button
                        type="button"
                        class="btn-close"
                        data-bs-dismiss="modal">
                    </button>
                </div>

                <div class="modal-body">

                    <div class="mb-3">
                        <label class="form-label">UID RFID Barang</label>

                        <input
                            type="text"
                            name="kode_barang"
                            id="edit_kode"
                            class="form-control"
                            maxlength="20"
                            required>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Nama Barang</label>

                        <input
                            type="text"
                            name="nama_barang"
                            id="edit_nama"
                            class="form-control"
                            maxlength="100"
                            required>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Kategori</label>

                        <select
                            name="id_kategori"
                            id="edit_kategori"
                            class="form-select"
                            required>

                            <option value="">Pilih kategori</option>

                            <?php foreach ($dataKategori as $kat): ?>
                                <option value="<?= (int)$kat['id_kategori'] ?>">
                                    <?= barangEscape($kat['nama_kategori']) ?>
                                </option>
                            <?php endforeach; ?>

                        </select>
                    </div>

                    <div class="row">

                        <div class="col-6 mb-3">
                            <label class="form-label">Jumlah Stok</label>

                            <input
                                type="number"
                                name="stok"
                                id="edit_stok"
                                min="0"
                                class="form-control"
                                required>
                        </div>

                        <div class="col-6 mb-3">
                            <label class="form-label">Kondisi</label>

                            <select
                                name="kondisi"
                                id="edit_kondisi"
                                class="form-select"
                                required>

                                <option value="baik">Baik</option>
                                <option value="rusak ringan">Rusak Ringan</option>
                                <option value="rusak berat">Rusak Berat</option>

                            </select>
                        </div>

                    </div>

                    <div class="mb-2">
                        <label class="form-label">Keterangan</label>

                        <textarea
                            name="keterangan"
                            id="edit_keterangan"
                            class="form-control"
                            maxlength="255"
                            rows="3"></textarea>
                    </div>

                </div>

                <div class="modal-footer">

                    <button
                        type="button"
                        class="btn btn-light border"
                        data-bs-dismiss="modal">
                        Batal
                    </button>

                    <button type="submit" class="btn-main">
                        <i class="bi bi-check-lg me-1"></i>
                        Simpan Perubahan
                    </button>

                </div>

            </form>

        </div>

    </div>

</div>

<!-- =================================================
     FORM HAPUS BARANG
================================================= -->

<form method="POST" id="formHapus" class="d-none">

    <input
        type="hidden"
        name="csrf_token"
        value="<?= barangEscape($_SESSION['csrf_barang']) ?>">

    <input type="hidden" name="aksi" value="hapus">

    <input type="hidden" name="id_barang" id="hapus_id">

</form>

<!-- JAVASCRIPT -->

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<script>

// EDIT BARANG
function editBarang(data) {

    document.getElementById('edit_id').value = data.id_barang;
    document.getElementById('edit_kode').value = data.kode_barang;
    document.getElementById('edit_nama').value = data.nama_barang;
    document.getElementById('edit_kategori').value = data.id_kategori;
    document.getElementById('edit_stok').value = data.stok;
    document.getElementById('edit_kondisi').value = data.kondisi;
    document.getElementById('edit_keterangan').value = data.keterangan || '';

    const modal = new bootstrap.Modal(
        document.getElementById('modalEdit')
    );

    modal.show();
}

// HAPUS BARANG
function hapusBarang(id, nama) {

    Swal.fire({
        title: 'Hapus barang?',
        text: 'Barang "' + nama + '" akan dihapus.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#e05252',
        cancelButtonColor: '#8290a8',
        confirmButtonText: 'Ya, hapus',
        cancelButtonText: 'Batal'
    }).then((result) => {

        if (result.isConfirmed) {
            document.getElementById('hapus_id').value = id;
            document.getElementById('formHapus').submit();
        }

    });
}

// NOTIFIKASI BERHASIL
<?php if ($flash): ?>

Swal.fire({
    icon: <?= json_encode($flash['type']) ?>,
    title: <?= json_encode(
        $flash['type'] === 'success' ? 'Berhasil!' : 'Informasi'
    ) ?>,
    text: <?= json_encode($flash['message']) ?>,
    confirmButtonColor: '#4169ff'
});

<?php endif; ?>

// NOTIFIKASI ERROR
<?php if ($error !== ''): ?>

Swal.fire({
    icon: 'error',
    title: 'Terjadi Kesalahan',
    text: <?= json_encode($error) ?>,
    confirmButtonColor: '#4169ff'
});

<?php endif; ?>

</script>

</body>
</html>
