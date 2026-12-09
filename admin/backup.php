<?php
require_once __DIR__ . '/../includes/auth.php';
require_role(['admin']);

$database = getenv('DB_NAME') ?: 'db_peminjaman_barang';
$host = getenv('DB_HOST') ?: '127.0.0.1';
$username = getenv('DB_USER') ?: 'root';
$password = getenv('DB_PASS') ?: '';
$dumpBinary = getenv('MYSQLDUMP_PATH');

if ($dumpBinary === false || $dumpBinary === '') {
    $dumpBinary = dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . 'mysql' . DIRECTORY_SEPARATOR . 'bin' . DIRECTORY_SEPARATOR . 'mysqldump.exe';
}

$temporaryFile = null;
try {
    if (!preg_match('/^[A-Za-z0-9_]+$/', $database)) {
        throw new RuntimeException('Nama database tidak valid.');
    }
    if (!is_file($dumpBinary)) {
        throw new RuntimeException('mysqldump tidak ditemukan. Atur variabel lingkungan MYSQLDUMP_PATH.');
    }
    if (!function_exists('proc_open')) {
        throw new RuntimeException('Fitur proses PHP proc_open tidak tersedia.');
    }

    $temporaryFile = tempnam(sys_get_temp_dir(), 'pinjamin-backup-');
    if ($temporaryFile === false) {
        throw new RuntimeException('File sementara untuk backup tidak dapat dibuat.');
    }

    $command = [
        $dumpBinary,
        '--host=' . $host,
        '--user=' . $username,
        '--default-character-set=utf8mb4',
        '--single-transaction',
        '--routines',
        '--triggers',
        '--events',
        '--hex-blob',
        '--databases',
        $database,
    ];
    $environment = getenv();
    if (!is_array($environment)) {
        $environment = [];
    }
    $environment['MYSQL_PWD'] = $password;

    $process = proc_open($command, [
        0 => ['pipe', 'r'],
        1 => ['file', $temporaryFile, 'w'],
        2 => ['pipe', 'w'],
    ], $pipes, null, $environment);

    if (!is_resource($process)) {
        throw new RuntimeException('Proses mysqldump gagal dijalankan.');
    }

    fclose($pipes[0]);
    $errorOutput = stream_get_contents($pipes[2]);
    fclose($pipes[2]);
    $exitCode = proc_close($process);

    if ($exitCode !== 0) {
        throw new RuntimeException('mysqldump gagal dengan kode ' . $exitCode . ': ' . trim((string) $errorOutput));
    }

    $fileSize = filesize($temporaryFile);
    if ($fileSize === false || $fileSize === 0) {
        throw new RuntimeException('mysqldump menghasilkan file kosong.');
    }

    header('Content-Type: application/sql; charset=utf-8');
    header('Content-Disposition: attachment; filename="pinjamin-backup-' . date('Ymd-His') . '.sql"');
    header('Content-Length: ' . $fileSize);
    readfile($temporaryFile);
} catch (Throwable $error) {
    error_log('PINJAMIN database backup failed: ' . $error->getMessage());
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Backup database gagal. Periksa konfigurasi mysqldump dan log server.';
} finally {
    if (is_string($temporaryFile) && is_file($temporaryFile)) {
        unlink($temporaryFile);
    }
}
