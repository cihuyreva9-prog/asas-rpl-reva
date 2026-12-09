<?php
declare(strict_types=1);
if (session_status() !== PHP_SESSION_ACTIVE) {
    $sessionPath = __DIR__ . '/../uploads/sessions';
    if (!is_dir($sessionPath)) mkdir($sessionPath, 0775, true);
    session_save_path($sessionPath);
    session_start();
}
function e(mixed $value): string { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }
function redirect(string $url): never { header('Location: ' . $url); exit; }
function flash(string $type, string $message): void { $_SESSION['flash'] = compact('type', 'message'); }
function get_flash(): ?array { $f = $_SESSION['flash'] ?? null; unset($_SESSION['flash']); return $f; }
function csrf_token(): string { return $_SESSION['csrf'] ??= bin2hex(random_bytes(16)); }
function csrf_field(): string { return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">'; }
function check_csrf(): void { if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) { http_response_code(419); exit('Sesi formulir kedaluwarsa.'); } }
function current_user(): ?array { return $_SESSION['user'] ?? null; }
function role_label(string $role): string { return ['admin' => 'Administrator', 'petugas' => 'Petugas', 'siswa' => 'Peminjam', 'peminjam' => 'Peminjam'][$role] ?? ucfirst($role); }
function is_siswa(?array $user = null): bool { $user ??= current_user(); return in_array($user['role'] ?? '', ['siswa', 'peminjam'], true); }
function role_can(array $roles): bool { $role = current_user()['role'] ?? ''; return in_array($role, $roles, true) || (in_array('siswa', $roles, true) && $role === 'peminjam'); }
function badge(string $value): string { $class = strtolower(str_replace(' ', '-', $value)); return '<span class="badge badge-' . e($class) . '">' . e(ucfirst($value)) . '</span>'; }
function count_rows(PDO $pdo, string $table): int { return (int) $pdo->query("SELECT COUNT(*) FROM `{$table}`")->fetchColumn(); }
function nilai_pengaturan(string $key, string $default = ''): string
{
    if (!function_exists('db')) return $default;
    try { $stmt = db()->prepare('SELECT nilai FROM pengaturan WHERE nama_pengaturan=? LIMIT 1'); $stmt->execute([$key]); return (string) ($stmt->fetchColumn() ?: $default); }
    catch (Throwable) { return $default; }
}
function simpan_pengaturan(string $key, string $value): void
{
    db()->prepare('INSERT INTO pengaturan (nama_pengaturan,nilai) VALUES (?,?) ON DUPLICATE KEY UPDATE nilai=VALUES(nilai)')->execute([$key, $value]);
}
function denda_per_hari(): int { return max(0, (int) nilai_pengaturan('denda_per_hari', getenv('DENDA_PER_HARI') ?: '5000')); }
function hitung_denda(string $rencana, string $kembali): array { $hari = max(0, (int) floor((strtotime($kembali) - strtotime($rencana)) / 86400)); return ['hari' => $hari, 'total' => $hari * denda_per_hari()]; }
function rupiah(float|int $amount): string { return 'Rp ' . number_format((float) $amount, 0, ',', '.'); }
function simpan_gambar_barang(array $file): ?string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return null;
    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) throw new RuntimeException('Gambar gagal diunggah.');
    if (($file['size'] ?? 0) > 3 * 1024 * 1024) throw new RuntimeException('Ukuran gambar maksimal 3 MB.');
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    if (!isset($extensions[$mime])) throw new RuntimeException('Format gambar harus JPG, PNG, atau WEBP.');
    $directory = __DIR__ . '/../uploads/barang';
    if (!is_dir($directory)) mkdir($directory, 0775, true);
    $name = bin2hex(random_bytes(12)) . '.' . $extensions[$mime];
    if (!move_uploaded_file($file['tmp_name'], $directory . '/' . $name)) throw new RuntimeException('Gambar tidak dapat disimpan.');
    return $name;
}
function hapus_gambar_barang(?string $name): void { if ($name && is_file(__DIR__ . '/../uploads/barang/' . basename($name))) @unlink(__DIR__ . '/../uploads/barang/' . basename($name)); }
function sync_barang_units(PDO $pdo, int $idBarang, string $kodeBarang, int $stok): void
{
    if ($idBarang <= 0 || $stok < 0) throw new RuntimeException('Data unit barang tidak valid.');
    $borrowed = $pdo->prepare("SELECT COUNT(*) FROM barang_unit WHERE id_barang=? AND status='dipinjam'");
    $borrowed->execute([$idBarang]);
    $targetUnits = $stok + (int) $borrowed->fetchColumn();

    $count = $pdo->prepare("SELECT COUNT(*) FROM barang_unit WHERE id_barang=? AND status IN ('tersedia','dipesan','dipinjam')");
    $count->execute([$idBarang]);
    $existingUnits = (int) $count->fetchColumn();
    $removeCount = max(0, $existingUnits - $targetUnits);
    if ($removeCount > 0) {
        $delete = $pdo->prepare("DELETE FROM barang_unit WHERE id_barang=? AND status='tersedia' ORDER BY nomor_unit DESC LIMIT {$removeCount}");
        $delete->execute([$idBarang]);
    }

    $count->execute([$idBarang]);
    $existingUnits = (int) $count->fetchColumn();
    $nextNumber = $pdo->prepare('SELECT COALESCE(MAX(nomor_unit),0)+1 FROM barang_unit WHERE id_barang=?');
    $nextNumber->execute([$idBarang]);
    $unitNumber = (int) $nextNumber->fetchColumn();
    $insert = $pdo->prepare('INSERT INTO barang_unit (id_barang,nomor_unit,kode_barcode) VALUES (?,?,?)');
    while ($existingUnits < $targetUnits) {
        $insert->execute([$idBarang, $unitNumber, $kodeBarang . '-' . str_pad((string) $unitNumber, 4, '0', STR_PAD_LEFT)]);
        $existingUnits++;
        $unitNumber++;
    }

    $update = $pdo->prepare("UPDATE barang_unit SET kode_barcode=? WHERE id_barang=? AND nomor_unit=? AND status='tersedia'");
    $units = $pdo->prepare("SELECT nomor_unit FROM barang_unit WHERE id_barang=? AND status='tersedia'");
    $units->execute([$idBarang]);
    while ($unit = $units->fetch()) {
        $unitNumber = (int) $unit['nomor_unit'];
        $update->execute([$kodeBarang . '-' . str_pad((string) $unitNumber, 4, '0', STR_PAD_LEFT), $idBarang, $unitNumber]);
    }
}

function ensure_barang_units(PDO $pdo, int $idBarang, string $kodeBarang, int $stok): void
{
    sync_barang_units($pdo, $idBarang, $kodeBarang, $stok);
}
