<?php
require_once __DIR__ . '/../includes/auth.php';
require_role(['petugas']);

$pdo = db();
$pageTitle = 'Pengembalian';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();

    if (($_POST['action'] ?? '') === 'delete') {
        $idPengembalian = (int) ($_POST['id_pengembalian'] ?? 0);

        try {
            $pdo->beginTransaction();

            $returnQuery = $pdo->prepare("
                SELECT pg.id_pengembalian,p.id_peminjaman,p.id_barang,p.jumlah,p.status,b.kode_barang
                FROM pengembalian pg
                JOIN peminjaman p ON p.id_peminjaman=pg.id_peminjaman
                JOIN barang b ON b.id_barang=p.id_barang
                WHERE pg.id_pengembalian=? AND p.status='dikembalikan'
                FOR UPDATE
            ");
            $returnQuery->execute([$idPengembalian]);
            $return = $returnQuery->fetch();
            if (!$return) {
                throw new RuntimeException('Data pengembalian tidak ditemukan atau status peminjaman sudah berubah.');
            }

            $itemLock = $pdo->prepare('SELECT id_barang FROM barang WHERE id_barang=? FOR UPDATE');
            $itemLock->execute([(int) $return['id_barang']]);

            $unitQuery = $pdo->prepare("
                SELECT bu.id_unit,bu.status,
                       (SELECT COUNT(*) FROM peminjaman_unit pu2
                        JOIN peminjaman p2 ON p2.id_peminjaman=pu2.id_peminjaman
                        WHERE pu2.id_unit=bu.id_unit
                          AND pu2.id_peminjaman<>?
                          AND p2.status IN ('menunggu','disetujui')) AS active_assignments
                FROM peminjaman_unit pu
                JOIN barang_unit bu ON bu.id_unit=pu.id_unit
                WHERE pu.id_peminjaman=?
                FOR UPDATE
            ");
            $unitQuery->execute([(int) $return['id_peminjaman'], (int) $return['id_peminjaman']]);
            $units = $unitQuery->fetchAll();
            if (!$units) {
                $quantity = (int) $return['jumlah'];
                $availableUnitsQuery = $pdo->query("
                    SELECT id_unit,kode_barcode,'tersedia' AS status,0 AS active_assignments
                    FROM barang_unit
                    WHERE id_barang=" . (int) $return['id_barang'] . " AND status='tersedia'
                    ORDER BY nomor_unit
                    LIMIT {$quantity}
                    FOR UPDATE
                ");
                $units = $availableUnitsQuery->fetchAll();
                if (count($units) !== $quantity) {
                    throw new RuntimeException('Barcode unit tersedia tidak mencukupi untuk membatalkan pengembalian.');
                }

                $saveUnit = $pdo->prepare('INSERT INTO peminjaman_unit (id_peminjaman,id_unit,kode_barcode) VALUES (?,?,?)');
                foreach ($units as $unit) {
                    $saveUnit->execute([(int) $return['id_peminjaman'], (int) $unit['id_unit'], $unit['kode_barcode']]);
                }
            }
            if ($units && count($units) !== (int) $return['jumlah']) {
                throw new RuntimeException('Data barcode unit tidak lengkap; pengembalian tidak dapat dibatalkan.');
            }
            foreach ($units as $unit) {
                if ($unit['status'] !== 'tersedia' || (int) $unit['active_assignments'] > 0) {
                    throw new RuntimeException('Barang ini sudah dipesan atau dipinjam kembali. Penghapusan pengembalian dibatalkan agar data barcode tetap benar.');
                }
            }

            $stock = $pdo->prepare('UPDATE barang SET stok=stok-? WHERE id_barang=? AND stok>=?');
            $stock->execute([(int) $return['jumlah'], (int) $return['id_barang'], (int) $return['jumlah']]);
            if ($stock->rowCount() !== 1) {
                throw new RuntimeException('Stok barang tidak mencukupi untuk membatalkan pengembalian.');
            }

            $updateLoan = $pdo->prepare("UPDATE peminjaman SET status='disetujui' WHERE id_peminjaman=? AND status='dikembalikan'");
            $updateLoan->execute([(int) $return['id_peminjaman']]);
            if ($updateLoan->rowCount() !== 1) {
                throw new RuntimeException('Status peminjaman berubah. Silakan muat ulang halaman.');
            }

            if ($units) {
                $setBorrowed = $pdo->prepare("UPDATE barang_unit SET status='dipinjam' WHERE id_unit=? AND status='tersedia'");
                foreach ($units as $unit) {
                    $setBorrowed->execute([(int) $unit['id_unit']]);
                    if ($setBorrowed->rowCount() !== 1) {
                        throw new RuntimeException('Status barcode unit berubah. Pengembalian tidak dapat dibatalkan.');
                    }
                }
            }

            $deleteReturn = $pdo->prepare('DELETE FROM pengembalian WHERE id_pengembalian=?');
            $deleteReturn->execute([$idPengembalian]);
            if ($deleteReturn->rowCount() !== 1) {
                throw new RuntimeException('Data pengembalian gagal dihapus.');
            }

            $updatedStock = $pdo->prepare('SELECT stok FROM barang WHERE id_barang=?');
            $updatedStock->execute([(int) $return['id_barang']]);
            sync_barang_units($pdo, (int) $return['id_barang'], $return['kode_barang'], (int) $updatedStock->fetchColumn());

            $pdo->commit();
            flash('success', 'Pengembalian dibatalkan. Peminjaman kembali berstatus disetujui dan stok/barcode sudah diperbarui.');
        } catch (RuntimeException $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            flash('error', $e->getMessage());
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }

        redirect('pengembalian.php');
    }

    $id = (int) ($_POST['id_peminjaman'] ?? 0);

    try {
        $pdo->beginTransaction();

        $loanQuery = $pdo->prepare("SELECT p.*,b.kode_barang FROM peminjaman p JOIN barang b ON b.id_barang=p.id_barang WHERE p.id_peminjaman=? AND p.status='disetujui' FOR UPDATE");
        $loanQuery->execute([$id]);
        $loan = $loanQuery->fetch();
        if (!$loan) {
            throw new RuntimeException('Peminjaman tidak ditemukan atau sudah dikembalikan.');
        }

        $itemLock = $pdo->prepare('SELECT id_barang FROM barang WHERE id_barang=? FOR UPDATE');
        $itemLock->execute([(int) $loan['id_barang']]);

        $unitQuery = $pdo->prepare('SELECT bu.id_unit,bu.status FROM barang_unit bu JOIN peminjaman_unit pu ON pu.id_unit=bu.id_unit WHERE pu.id_peminjaman=? FOR UPDATE');
        $unitQuery->execute([$id]);
        $units = $unitQuery->fetchAll();
        if ($units && count($units) !== (int) $loan['jumlah']) {
            throw new RuntimeException('Jumlah barcode unit pada peminjaman tidak sesuai.');
        }

        if ($units) {
            $releaseUnits = $pdo->prepare("UPDATE barang_unit bu JOIN peminjaman_unit pu ON pu.id_unit=bu.id_unit SET bu.status='tersedia' WHERE pu.id_peminjaman=? AND bu.status='dipinjam'");
            $releaseUnits->execute([$id]);
            if ($releaseUnits->rowCount() !== (int) $loan['jumlah']) {
                throw new RuntimeException('Status barcode unit berubah. Pengembalian tidak dapat diproses.');
            }
        }

        $kembali = $_POST['tgl_kembali'] ?? date('Y-m-d');
        $fine = hitung_denda($loan['tgl_kembali_rencana'], $kembali);
        $pdo->prepare('INSERT INTO pengembalian(id_peminjaman,id_petugas,tgl_kembali,kondisi_kembali,hari_terlambat,denda,catatan) VALUES(?,?,?,?,?,?,?)')->execute([
            $id,
            current_user()['id_user'],
            $kembali,
            $_POST['kondisi_kembali'] ?? 'baik',
            $fine['hari'],
            $fine['total'],
            trim($_POST['catatan'] ?? ''),
        ]);

        $updateLoan = $pdo->prepare("UPDATE peminjaman SET status='dikembalikan' WHERE id_peminjaman=? AND status='disetujui'");
        $updateLoan->execute([$id]);
        if ($updateLoan->rowCount() !== 1) {
            throw new RuntimeException('Status peminjaman berubah. Silakan muat ulang halaman.');
        }

        $updateStock = $pdo->prepare('UPDATE barang SET stok=stok+? WHERE id_barang=?');
        $updateStock->execute([(int) $loan['jumlah'], (int) $loan['id_barang']]);
        sync_barang_units($pdo, (int) $loan['id_barang'], $loan['kode_barang'], (int) $pdo->query('SELECT stok FROM barang WHERE id_barang=' . (int) $loan['id_barang'])->fetchColumn());

        $pdo->commit();
        flash('success', 'Pengembalian berhasil dicatat. Denda: ' . rupiah($fine['total']) . '. Barcode unit kembali tersedia.');
    } catch (RuntimeException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        flash('error', $e->getMessage());
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }

    redirect('pengembalian.php');
}

$available = $pdo->query("SELECT p.id_peminjaman,p.jumlah,p.tgl_kembali_rencana,u.nama_lengkap,b.nama_barang FROM peminjaman p JOIN users u ON u.id_user=p.id_user JOIN barang b ON b.id_barang=p.id_barang WHERE p.status='disetujui' ORDER BY p.tgl_kembali_rencana")->fetchAll();
$rows = $pdo->query("SELECT pg.*,u.nama_lengkap,b.nama_barang FROM pengembalian pg JOIN peminjaman p ON p.id_peminjaman=pg.id_peminjaman JOIN users u ON u.id_user=p.id_user JOIN barang b ON b.id_barang=p.id_barang ORDER BY pg.id_pengembalian DESC")->fetchAll();
require __DIR__ . '/../includes/header.php';
?>
<section class="panel">
    <div class="panel-heading">
        <div>
            <h2>Riwayat pengembalian</h2>
            <p class="muted">Tarif denda: <strong><?= rupiah(denda_per_hari()) ?> / hari</strong>.</p>
        </div>
        <button class="btn btn-primary" data-modal="return-form">+ Catat pengembalian</button>
    </div>
    <div class="table-wrap">
        <table>
            <thead><tr><th>Peminjam</th><th>Barang</th><th>Tanggal kembali</th><th>Terlambat</th><th>Kondisi</th><th>Denda</th><th>Struk</th><th>Aksi</th></tr></thead>
            <tbody>
            <?php foreach ($rows as $r): ?>
                <tr>
                    <td><?= e($r['nama_lengkap']) ?></td>
                    <td><?= e($r['nama_barang']) ?></td>
                    <td><?= e(date('d M Y', strtotime($r['tgl_kembali']))) ?></td>
                    <td><?= (int) $r['hari_terlambat'] > 0 ? badge($r['hari_terlambat'] . ' hari') : '<span class="muted">Tepat waktu</span>' ?></td>
                    <td><?= badge($r['kondisi_kembali']) ?></td>
                    <td><strong><?= rupiah((float) $r['denda']) ?></strong></td>
                    <td><a class="btn btn-small btn-soft" target="_blank" href="struk.php?id=<?= (int) $r['id_peminjaman'] ?>">Struk</a></td>
                    <td>
                        <form method="post" onsubmit="return confirm('Batalkan pengembalian ini? Status pinjaman akan kembali disetujui dan stok berkurang.')">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id_pengembalian" value="<?= (int) $r['id_pengembalian'] ?>">
                            <button class="btn btn-small btn-danger">Hapus</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$rows): ?><tr><td colspan="8" class="empty">Belum ada pengembalian. Data akan muncul setelah transaksi diselesaikan.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<div class="modal" id="return-form">
    <form method="post" class="modal-card">
        <?= csrf_field() ?>
        <button type="button" class="modal-close" data-close>×</button>
        <h2>Catat pengembalian</h2>
        <p class="fine-note">Denda otomatis: <?= rupiah(denda_per_hari()) ?> untuk setiap hari keterlambatan.</p>
        <label>Peminjaman
            <select name="id_peminjaman" required>
                <?php foreach ($available as $a): ?>
                    <option value="<?= (int) $a['id_peminjaman'] ?>"><?= e($a['nama_lengkap']) ?> — <?= e($a['nama_barang']) ?> (<?= (int) $a['jumlah'] ?> unit, kembali <?= e(date('d/m/Y', strtotime($a['tgl_kembali_rencana']))) ?>)</option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>Tanggal kembali<input type="date" name="tgl_kembali" value="<?= date('Y-m-d') ?>" required></label>
        <label>Kondisi barang
            <select name="kondisi_kembali"><option>baik</option><option>rusak ringan</option><option>rusak berat</option></select>
        </label>
        <label>Catatan<textarea name="catatan"></textarea></label>
        <button class="btn btn-primary btn-block" <?= !$available ? 'disabled' : '' ?>>Simpan pengembalian</button>
        <?php if (!$available): ?><p class="muted">Belum ada peminjaman yang disetujui dan belum dikembalikan.</p><?php endif; ?>
    </form>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
