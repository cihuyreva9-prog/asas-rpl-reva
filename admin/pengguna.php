<?php
require_once __DIR__ . '/../includes/auth.php';
require_role(['admin']);
$pdo = db();
$pageTitle = 'Pengguna';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $id = (int) ($_POST['id_user'] ?? 0);
    // Nilai siswa lama tetap diterima untuk kompatibilitas data.
    $role = in_array($_POST['role'] ?? '', ['admin', 'petugas', 'siswa', 'peminjam'], true) ? $_POST['role'] : 'peminjam';
    $args = [trim($_POST['nama_lengkap']), trim($_POST['username']), $role, trim($_POST['no_telp'] ?? ''), $_POST['status'] ?? 'aktif'];
    if ($id) {
        $sql = 'UPDATE users SET nama_lengkap=?,username=?,role=?,no_telp=?,status=?';
        if (!empty($_POST['password'])) { $sql .= ',password=?'; $args[] = hash('sha256', $_POST['password']); }
        $sql .= ' WHERE id_user=?'; $args[] = $id;
    } else {
        $sql = "INSERT INTO users(nama_lengkap,username,password,role,no_telp,status) VALUES(?,?,?,?,?,'aktif')";
        $args = [trim($_POST['nama_lengkap']), trim($_POST['username']), hash('sha256', $_POST['password']), $role, trim($_POST['no_telp'] ?? '')];
    }
    try { $pdo->prepare($sql)->execute($args); flash('success', $id ? 'Pengguna berhasil diperbarui.' : 'Pengguna berhasil ditambahkan.'); }
    catch (PDOException) { flash('error', 'Username sudah digunakan atau data tidak valid.'); }
    redirect('pengguna.php');
}
$rows = $pdo->query('SELECT * FROM users ORDER BY id_user DESC')->fetchAll();
require __DIR__ . '/../includes/header.php';
?>
<section class="panel"><div class="panel-heading"><div><h2>Pengguna sistem</h2><p class="muted">Atur akses admin, petugas, dan peminjam.</p></div><button class="btn btn-primary" data-modal="user-form">+ Tambah pengguna</button></div><div class="table-wrap"><table><thead><tr><th>Nama</th><th>Username</th><th>Peran</th><th>No. telepon</th><th>Status</th><th>Aksi</th></tr></thead><tbody><?php foreach ($rows as $r): ?><tr><td><strong><?= e($r['nama_lengkap']) ?></strong></td><td><?= e($r['username']) ?></td><td><?= badge(role_label($r['role'])) ?></td><td><?= e($r['no_telp']) ?></td><td><?= badge($r['status']) ?></td><td><button class="btn btn-small btn-edit" data-modal="edit-user-<?= $r['id_user'] ?>">Edit</button></td></tr><?php endforeach; ?></tbody></table></div></section>
<div class="modal" id="user-form"><form method="post" class="modal-card"><?= csrf_field() ?><button type="button" class="modal-close" data-close>×</button><h2>Tambah pengguna</h2><label>Nama lengkap<input name="nama_lengkap" required></label><div class="form-row"><label>Username<input name="username" required></label><label>Peran<select name="role"><option value="peminjam">Peminjam</option><option value="petugas">Petugas</option><option value="admin">Admin</option></select></label></div><label>Kata sandi<input type="password" name="password" required minlength="4"></label><label>No. telepon<input name="no_telp"></label><input type="hidden" name="status" value="aktif"><button class="btn btn-primary btn-block">Simpan pengguna</button></form></div>
<?php foreach ($rows as $r): ?><div class="modal" id="edit-user-<?= $r['id_user'] ?>"><form method="post" class="modal-card"><?= csrf_field() ?><input type="hidden" name="id_user" value="<?= $r['id_user'] ?>"><button type="button" class="modal-close" data-close>×</button><h2>Edit pengguna</h2><label>Nama lengkap<input name="nama_lengkap" value="<?= e($r['nama_lengkap']) ?>" required></label><div class="form-row"><label>Username<input name="username" value="<?= e($r['username']) ?>" required></label><label>Peran<select name="role"><option value="peminjam" <?= in_array($r['role'], ['siswa', 'peminjam'], true) ? 'selected' : '' ?>>Peminjam</option><option value="petugas" <?= $r['role'] === 'petugas' ? 'selected' : '' ?>>Petugas</option><option value="admin" <?= $r['role'] === 'admin' ? 'selected' : '' ?>>Admin</option></select></label></div><label>Password baru<input type="password" name="password" minlength="4"></label><small class="muted">Kosongkan jika tidak ingin mengubah password.</small><label>No. telepon<input name="no_telp" value="<?= e($r['no_telp']) ?>"></label><label>Status<select name="status"><option value="aktif" <?= $r['status'] === 'aktif' ? 'selected' : '' ?>>Aktif</option><option value="nonaktif" <?= $r['status'] === 'nonaktif' ? 'selected' : '' ?>>Nonaktif</option></select></label><button class="btn btn-primary btn-block">Simpan perubahan</button></form></div><?php endforeach; ?>
<?php require __DIR__ . '/../includes/footer.php';
