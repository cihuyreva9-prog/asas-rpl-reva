<?php
require_once __DIR__ . '/../config/database.php'; require_once __DIR__ . '/functions.php';
if (!current_user()) redirect('../auth/login.php');
// Batasi akses halaman di server, bukan hanya dengan menyembunyikan menu.
$pageRoles = [
    'dashboard.php' => ['admin', 'petugas', 'siswa'],
    'barang.php' => ['admin', 'petugas'],
    'barcode.php' => ['admin', 'petugas'],
    'pengembalian.php' => ['petugas'],
    'kategori.php' => ['admin', 'petugas'],
    'pengguna.php' => ['admin'],
    'pengaturan.php' => ['admin'],
    'laporan.php' => ['admin', 'petugas'],
    'backup.php' => ['admin'],
];
$requestedPage = basename($_SERVER['SCRIPT_NAME'] ?? '');
if (isset($pageRoles[$requestedPage]) && !role_can($pageRoles[$requestedPage])) {
    http_response_code(403);
    exit('Anda tidak memiliki akses ke halaman ini.');
}
function require_role(array $roles): void { if (!role_can($roles)) { http_response_code(403); exit('Anda tidak memiliki akses ke halaman ini.'); } }
