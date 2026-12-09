<?php
$active = basename($_SERVER['PHP_SELF']);
$currentPage = $_GET['page'] ?? 'dashboard';

$isDashboard = ($active === 'dashboard.php' && $currentPage === 'dashboard');
$isBarang = ($active === 'dashboard.php' && $currentPage === 'barang');
$role = current_user()['role'] ?? '';
$canManage = in_array($role, ['admin', 'petugas'], true);
?>

<nav class="nav-menu">
    <span class="nav-label">🌿 Menu utama</span>

    <a class="<?= $isDashboard ? 'active' : '' ?>" href="dashboard.php">
        ⌂ <span>Dashboard</span>
    </a>

    <a class="<?= $active === 'peminjaman.php' ? 'active' : '' ?>" href="peminjaman.php">
        ⇄ <span>Peminjaman</span>
    </a>

    <?php if ($role === 'petugas'): ?><a class="<?= $active === 'pengembalian.php' ? 'active' : '' ?>" href="pengembalian.php">
        ↩ <span>Pengembalian</span>
    </a><?php endif; ?>

    <span class="nav-label">🌼 Data master</span>

    <?php if ($canManage): ?><a class="<?= $isBarang ? 'active' : '' ?>" href="dashboard.php?page=barang">
        ▤ <span>Data Barang</span>
    </a><?php endif; ?>

    <a class="<?= $active === 'galeri-barang.php' ? 'active' : '' ?>" href="galeri-barang.php">
        ▧ <span>Katalog Visual</span>
    </a>
    <?php if ($canManage): ?><a class="<?= $active === 'barcode.php' ? 'active' : '' ?>" href="barcode.php">▥ <span>Cetak Barcode</span></a><?php endif; ?>

    <?php if ($canManage): ?><a class="<?= $active === 'kategori.php' ? 'active' : '' ?>" href="kategori.php">
        ▦ <span>Kategori</span>
    </a><?php endif; ?>

    <?php if ($role === 'admin'): ?><a class="<?= $active === 'pengguna.php' ? 'active' : '' ?>" href="pengguna.php">
        ♙ <span>Pengguna</span>
    </a><?php endif; ?>

    <span class="nav-label">☀️ Lainnya</span>

    <?php if ($canManage): ?><a class="<?= $active === 'laporan.php' ? 'active' : '' ?>" href="laporan.php">
        ▥ <span>Laporan</span>
    </a><?php endif; ?>

    <?php if ($role === 'admin'): ?><a class="<?= $active === 'pengaturan.php' ? 'active' : '' ?>" href="pengaturan.php">
        ⚙ <span>Pengaturan</span>
    </a><?php endif; ?>
    <?php if ($role === 'admin'): ?><a class="<?= $active === 'backup.php' ? 'active' : '' ?>" href="backup.php">
        ⇩ <span>Unduh Backup SQL</span>
    </a><?php endif; ?>
</nav>
