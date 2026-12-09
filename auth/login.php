<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
$expectedRole = $_GET['role'] ?? '';
$allowedRoles = ['admin', 'petugas', 'peminjam', 'siswa'];
if (!in_array($expectedRole, $allowedRoles, true)) $expectedRole = '';
if (current_user()) redirect('../admin/dashboard.php');
$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $username = trim($_POST['username'] ?? '');
    $password = (string) ($_POST['password'] ?? '');
    $stmt = db()->prepare("SELECT * FROM users WHERE username=? AND status='aktif' LIMIT 1");
    $stmt->execute([$username]);
    $user = $stmt->fetch();
    $validPassword = $user && (password_verify($password, $user['password']) || hash_equals($user['password'], hash('sha256', $password)));
    $roleMatches = $user && (
        $expectedRole === ''
        || $user['role'] === $expectedRole
        || (in_array($expectedRole, ['siswa', 'peminjam'], true) && in_array($user['role'], ['siswa', 'peminjam'], true))
    );
    if ($validPassword && $roleMatches) {
        session_regenerate_id(true);
        $_SESSION['user'] = $user;
        redirect('../admin/dashboard.php');
    }
    $error = $validPassword ? 'Akun ini tidak memiliki akses pada halaman login tersebut.' : 'Username atau kata sandi tidak sesuai.';
}
$titleRole = $expectedRole ? role_label($expectedRole) : 'Pengguna';
?><!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Login <?=e($titleRole)?> · Pinjamin</title><link rel="stylesheet" href="../assets/css/style.css"></head><body class="login-page"><div class="login-card"><div class="login-logo">▣ <strong>PINJAMIN</strong></div><h2>Login <?=e($titleRole)?></h2><p class="muted">Masuk sesuai akun dan hak akses Anda.</p><?php if($error): ?><div class="alert alert-error"><?=e($error)?></div><?php endif; ?><form method="post"><?=csrf_field()?><input type="hidden" name="role" value="<?=e($expectedRole)?>"><label>Username<input name="username" required autofocus placeholder="Masukkan username"></label><label>Kata sandi<input type="password" name="password" required placeholder="Masukkan kata sandi"></label><button class="btn btn-primary btn-block">Masuk</button></form><div class="login-role-links"><small>Login sebagai:</small><a href="login-admin.php">Admin</a><a href="login-petugas.php">Petugas</a><a href="login-peminjam.php">Peminjam</a></div></div></body></html>
