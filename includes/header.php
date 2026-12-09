<?php
$pageTitle = $pageTitle ?? 'Dashboard';
$user = current_user();
$flash = get_flash();
$pageSlug = strtolower(str_replace(' ', '-', $pageTitle));
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle) ?> · Pinjamin</title>
    <link rel="stylesheet" href="../assets/css/style.css?v=20261209-10">
    <link rel="stylesheet" href="../assets/css/theme-reference.css?v=20261207-3">
    <link rel="stylesheet" href="../assets/css/mascot.css?v=20261207-5">
</head>
<body class="site-body page-<?= e($pageSlug) ?>">
    <div class="app-shell app-shell-topnav">
        <main class="main-content">
            <header class="topbar">
                <div class="topbar-left">
                    <button class="menu-toggle" data-menu type="button" aria-label="Buka menu">☰</button>
                    <a class="brand top-brand" href="dashboard.php">
                        <span>✦</span>
                        <span class="brand-copy">
                            <strong>PINJAMIN</strong>
                            <small>teman inventaris</small>
                        </span>
                    </a>
                    <div class="topbar-title">
                        <span class="eyebrow">Sistem Peminjaman Barang</span>
                        <h1><?= e($pageTitle) ?></h1>
                    </div>
                </div>

                <div class="top-nav">
                    <?php require __DIR__ . '/sidebar.php'; ?>
                </div>

                <div class="profile">
                    <span class="avatar"><?= e(strtoupper(substr($user['nama_lengkap'] ?? 'A', 0, 1))) ?></span>
                    <div>
                        <strong><?= e($user['nama_lengkap'] ?? '') ?></strong>
                        <small><?= e(role_label($user['role'] ?? '')) ?></small>
                    </div>
                    <a href="../auth/logout.php" title="Keluar" aria-label="Keluar">↪</a>
                </div>
            </header>

            <?php if ($flash): ?>
                <div class="alert alert-<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div>
            <?php endif; ?>
