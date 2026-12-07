<?php
require_once __DIR__ . '/../includes/auth.php';
$pdo = db(); $pageTitle = 'Peminjaman';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf(); $action = $_POST['action'] ?? '';
    if ($action === 'create') {
        $jumlah = max(1, (int) $_POST['jumlah']);
        $stmt = $pdo->prepare('INSERT INTO peminjaman (id_user,id_barang,jumlah,tgl_pengajuan,tgl_pinjam,tgl_kembali_rencana,status,catatan) VALUES (?,?,?,NOW(),?,?,\'menunggu\',?)');
        $stmt->execute([(int) $_POST['id_user'], (int) $_POST['id_barang'], $jumlah, $_POST['tgl_pinjam'], $_POST['tgl_kembali_rencana'], trim($_POST['catatan'] ?? '')]);
        flash('success', 'Pengajuan peminjaman berhasil dibuat.'); redirect('peminjaman.php');
    }
    if ($action === 'status' && in_array($_POST['status'] ?? '', ['disetujui', 'ditolak'], true)) {
        $id = (int) $_POST['id']; $status = $_POST['status'];
        if ($status === 'disetujui') {
            $pdo->beginTransaction();
            $loan = $pdo->prepare('SELECT id_barang,jumlah,status FROM peminjaman WHERE id_peminjaman=? FOR UPDATE'); $loan->execute([$id]); $loan = $loan->fetch();
            $stock = null;
            if ($loan && $loan['status'] === 'menunggu') { $stock = $pdo->prepare('UPDATE barang SET stok=stok-? WHERE id_barang=? AND stok>=?'); $stock->execute([(int)$loan['jumlah'], $loan['id_barang'], (int)$loan['jumlah']]); }
            if (!$loan || $loan['status'] !== 'menunggu' || !$stock || $stock->rowCount() !== 1) { $pdo->rollBack(); flash('error', 'Stok tidak mencukupi atau pengajuan sudah diproses.'); }
            else { $pdo->prepare('UPDATE peminjaman SET status=?,id_petugas=? WHERE id_peminjaman=?')->execute([$status, current_user()['id_user'], $id]); $pdo->commit(); flash('success', 'Peminjaman disetujui dan stok diperbarui.'); }
        } else { $pdo->prepare('UPDATE peminjaman SET status=?,id_petugas=? WHERE id_peminjaman=? AND status=\'menunggu\'')->execute([$status, current_user()['id_user'], $id]); flash('success', 'Peminjaman ditolak.'); }
        redirect('peminjaman.php');
    }
}
$users = $pdo->query("SELECT id_user,nama_lengkap FROM users WHERE role='peminjam' AND status='aktif' ORDER BY nama_lengkap")->fetchAll();
$items = $pdo->query("SELECT id_barang,nama_barang,kode_barang,stok FROM barang WHERE stok>0 ORDER BY nama_barang")->fetchAll();
$rows = $pdo->query("SELECT p.*,u.nama_lengkap,b.nama_barang FROM peminjaman p JOIN users u ON u.id_user=p.id_user JOIN barang b ON b.id_barang=p.id_barang ORDER BY p.id_peminjaman DESC")->fetchAll();
require __DIR__ . '/../includes/header.php';
?>
<section class="panel"><div class="panel-heading"><div><h2>Daftar peminjaman</h2><p class="muted">Kelola pengajuan dan status peminjaman barang.</p></div><button class="btn btn-primary" data-modal="loan-form">+ Buat peminjaman</button></div><div class="table-wrap"><table><thead><tr><th>Peminjam</th><th>Barang</th><th>Periode</th><th>Jumlah</th><th>Status</th><th>Aksi</th></tr></thead><tbody><?php foreach ($rows as $r): ?><tr><td><strong><?=e($r['nama_lengkap'])?></strong></td><td><?=e($r['nama_barang'])?></td><td><?=e(date('d/m/Y',strtotime($r['tgl_pinjam'])))?> – <?=e(date('d/m/Y',strtotime($r['tgl_kembali_rencana'])))?></td><td><?= (int)$r['jumlah'] ?></td><td><?=badge($r['status'])?></td><td><?php if ($r['status'] === 'menunggu'): ?><form class="inline-form" method="post"><?=csrf_field()?><input type="hidden" name="action" value="status"><input type="hidden" name="id" value="<?=$r['id_peminjaman']?>"><button name="status" value="disetujui" class="btn btn-small btn-success">Setujui</button><button name="status" value="ditolak" class="btn btn-small btn-danger">Tolak</button></form><?php else: ?><span class="muted">—</span><?php endif; ?></td></tr><?php endforeach; if (!$rows): ?><tr><td colspan="6" class="empty">Belum ada pengajuan. Buat peminjaman pertama melalui tombol di atas.</td></tr><?php endif; ?></tbody></table></div></section>
<div class="modal" id="loan-form"><form method="post" class="modal-card"><?=csrf_field()?><input type="hidden" name="action" value="create"><button type="button" class="modal-close" data-close>×</button><h2>Buat peminjaman</h2><label>Peminjam<select name="id_user" required><?php foreach($users as $u): ?><option value="<?=$u['id_user']?>"><?=e($u['nama_lengkap'])?></option><?php endforeach; ?></select></label><label>Barang<select name="id_barang" required><?php foreach($items as $i): ?><option value="<?=$i['id_barang']?>"><?=e($i['nama_barang'])?> — stok <?=$i['stok']?></option><?php endforeach; ?></select></label><div class="form-row"><label>Tanggal pinjam<input type="date" name="tgl_pinjam" value="<?=date('Y-m-d')?>" required></label><label>Rencana kembali<input type="date" name="tgl_kembali_rencana" required></label></div><label>Jumlah<input type="number" name="jumlah" min="1" value="1" required></label><label>Catatan<textarea name="catatan" placeholder="Keperluan peminjaman"></textarea></label><button class="btn btn-primary btn-block" <?=(!$users || !$items) ? 'disabled' : ''?>>Simpan pengajuan</button><?php if(!$users || !$items): ?><p class="muted">Pastikan sudah ada pengguna peminjam dan barang dengan stok.</p><?php endif; ?></form></div><?php require __DIR__ . '/../includes/footer.php';
