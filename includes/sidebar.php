<?php
$active = basename($_SERVER['PHP_SELF']);
$currentPage = $_GET['page'] ?? 'dashboard';

$isDashboard = ($active === 'dashboard.php' && $currentPage === 'dashboard');
$isBarang = ($active === 'dashboard.php' && $currentPage === 'barang');
?>

<nav class="nav-menu">
    <span class="nav-label">🌿 Menu utama</span>

    <a class="<?= $isDashboard ? 'active' : '' ?>" href="dashboard.php">
        ⌂ <span>Dashboard</span>
    </a>

    <a class="<?= $active === 'peminjaman.php' ? 'active' : '' ?>" href="peminjaman.php">
        ⇄ <span>Peminjaman</span>
    </a>

    <a class="<?= $active === 'pengembalian.php' ? 'active' : '' ?>" href="pengembalian.php">
        ↩ <span>Pengembalian</span>
    </a>

    <span class="nav-label">🌼 Data master</span>

    <a class="<?= $isBarang ? 'active' : '' ?>" href="dashboard.php?page=barang">
        ▤ <span>Data Barang</span>
    </a>

    <a class="<?= $active === 'galeri-barang.php' ? 'active' : '' ?>" href="galeri-barang.php">
        ▧ <span>Katalog Visual</span>
    </a>

    <a class="<?= $active === 'kategori.php' ? 'active' : '' ?>" href="kategori.php">
        ▦ <span>Kategori</span>
    </a>

    <a class="<?= $active === 'pengguna.php' ? 'active' : '' ?>" href="pengguna.php">
        ♙ <span>Pengguna</span>
    </a>

    <span class="nav-label">☀️ Lainnya</span>

    <a class="<?= $active === 'laporan.php' ? 'active' : '' ?>" href="laporan.php">
        ▥ <span>Laporan</span>
    </a>

    <a class="<?= $active === 'pengaturan.php' ? 'active' : '' ?>" href="pengaturan.php">
        ⚙ <span>Pengaturan</span>
    </a>
</nav>
