<?php
require_once __DIR__ . '/../includes/auth.php';

$pdo = db();
$pageTitle = 'Laporan';
$overview = $pdo->query("
    SELECT COUNT(*) AS total_peminjaman,
           COALESCE(SUM(jumlah),0) AS total_unit,
           COUNT(DISTINCT id_user) AS total_peminjam,
           SUM(CASE WHEN status='menunggu' THEN 1 ELSE 0 END) AS menunggu,
           SUM(CASE WHEN status='disetujui' THEN 1 ELSE 0 END) AS disetujui,
           SUM(CASE WHEN status='dikembalikan' THEN 1 ELSE 0 END) AS dikembalikan,
           SUM(CASE WHEN status='ditolak' THEN 1 ELSE 0 END) AS ditolak
    FROM v_laporan_peminjaman
")->fetch();
$fineSummary = $pdo->query("
    SELECT COUNT(tgl_kembali) AS total_pengembalian,
           COALESCE(SUM(denda),0) AS total_denda,
           COALESCE(SUM(hari_terlambat),0) AS total_hari_terlambat,
           SUM(CASE WHEN denda>0 THEN 1 ELSE 0 END) AS transaksi_kena_denda
    FROM v_laporan_peminjaman
")->fetch();
$overdueCount = (int) $pdo->query("
    SELECT COUNT(*) FROM v_laporan_peminjaman
    WHERE status='disetujui' AND tgl_kembali_rencana<CURDATE()
")->fetchColumn();
$returnConditions = $pdo->query("
    SELECT kondisi_kembali,COUNT(*) AS jumlah
    FROM v_laporan_peminjaman
    WHERE kondisi_kembali IS NOT NULL
    GROUP BY kondisi_kembali
    ORDER BY jumlah DESC
")->fetchAll();
$popular = $pdo->query('SELECT nama_barang,SUM(jumlah) jumlah FROM v_laporan_peminjaman GROUP BY id_barang,nama_barang ORDER BY jumlah DESC LIMIT 5')->fetchAll();
$loans = $pdo->query("
    SELECT id_peminjaman,jumlah,tgl_pengajuan,tgl_pinjam,tgl_kembali_rencana,status,
           nama_lengkap,nama_barang,tgl_kembali,hari_terlambat,denda
    FROM v_laporan_peminjaman
    ORDER BY id_peminjaman DESC
")->fetchAll();
require __DIR__ . '/../includes/header.php';
?>
<div class="report-toolbar no-print">
    <span class="muted">Pada dialog cetak, pilih "Simpan sebagai PDF".</span>
    <button class="btn btn-primary" type="button" onclick="window.print()">Cetak / Simpan PDF</button>
</div>

<header class="report-print-header">
    <h2>PINJAMIN — Laporan Peminjaman Barang</h2>
    <p>Rekap seluruh data transaksi hingga <?= e(date('d M Y, H:i')) ?>.</p>
</header>

<section class="panel">
    <h2>Ringkasan seluruh peminjaman</h2>
    <div class="report-summary-grid">
        <div class="report-summary-item"><span>Total transaksi</span><strong><?= (int) $overview['total_peminjaman'] ?></strong></div>
        <div class="report-summary-item"><span>Total unit diajukan</span><strong><?= (int) $overview['total_unit'] ?></strong></div>
        <div class="report-summary-item"><span>Total peminjam</span><strong><?= (int) $overview['total_peminjam'] ?></strong></div>
        <div class="report-summary-item"><span>Menunggu persetujuan</span><strong><?= (int) $overview['menunggu'] ?></strong></div>
        <div class="report-summary-item"><span>Sedang dipinjam</span><strong><?= (int) $overview['disetujui'] ?></strong></div>
        <div class="report-summary-item"><span>Sudah dikembalikan</span><strong><?= (int) $overview['dikembalikan'] ?></strong></div>
        <div class="report-summary-item"><span>Ditolak</span><strong><?= (int) $overview['ditolak'] ?></strong></div>
        <div class="report-summary-item"><span>Terlambat, belum kembali</span><strong><?= $overdueCount ?></strong></div>
    </div>
</section>

<div class="report-grid">
    <section class="panel">
        <h2>Ringkasan pengembalian dan denda</h2>
        <div class="report-list">
            <div><span>Total pengembalian tercatat</span><strong><?= (int) $fineSummary['total_pengembalian'] ?> transaksi</strong></div>
            <div><span>Total denda tercatat</span><strong><?= rupiah((float) $fineSummary['total_denda']) ?></strong></div>
            <div><span>Transaksi terkena denda</span><strong><?= (int) $fineSummary['transaksi_kena_denda'] ?> transaksi</strong></div>
            <div><span>Total hari keterlambatan</span><strong><?= (int) $fineSummary['total_hari_terlambat'] ?> hari</strong></div>
            <div><span>Tarif denda saat ini</span><strong><?= rupiah(denda_per_hari()) ?> / hari</strong></div>
        </div>
    </section>

    <section class="panel">
        <h2>Barang paling sering dipinjam</h2>
        <div class="report-list">
            <?php foreach ($popular as $item): ?>
                <div><span><?= e($item['nama_barang']) ?></span><strong><?= (int) $item['jumlah'] ?> kali</strong></div>
            <?php endforeach; ?>
            <?php if (!$popular): ?><p class="muted">Belum ada data.</p><?php endif; ?>
        </div>
    </section>

    <section class="panel">
        <h2>Kondisi barang saat dikembalikan</h2>
        <div class="report-list">
            <?php foreach ($returnConditions as $condition): ?>
                <div><span><?= e($condition['kondisi_kembali']) ?></span><strong><?= (int) $condition['jumlah'] ?> transaksi</strong></div>
            <?php endforeach; ?>
            <?php if (!$returnConditions): ?><p class="muted">Belum ada data pengembalian.</p><?php endif; ?>
        </div>
    </section>
</div>

<section class="panel report-loan-history">
    <h2>Rincian semua peminjaman</h2>
    <p class="muted">Data mencakup transaksi menunggu, disetujui, dikembalikan, dan ditolak.</p>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>No.</th>
                    <th>Peminjam</th>
                    <th>Barang</th>
                    <th>Jumlah</th>
                    <th>Tanggal</th>
                    <th>Status</th>
                    <th>Keterlambatan / denda</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($loans as $loan): ?>
                    <tr>
                        <td>#<?= (int) $loan['id_peminjaman'] ?></td>
                        <td><?= e($loan['nama_lengkap']) ?></td>
                        <td><?= e($loan['nama_barang']) ?></td>
                        <td><?= (int) $loan['jumlah'] ?> unit</td>
                        <td>
                            Pinjam: <?= e(date('d/m/Y', strtotime($loan['tgl_pinjam']))) ?><br>
                            Rencana kembali: <?= e(date('d/m/Y', strtotime($loan['tgl_kembali_rencana']))) ?>
                            <?php if ($loan['tgl_kembali']): ?><br>Kembali: <?= e(date('d/m/Y', strtotime($loan['tgl_kembali']))) ?><?php endif; ?>
                        </td>
                        <td><?= badge($loan['status']) ?></td>
                        <td>
                            <?php if ($loan['tgl_kembali']): ?>
                                <?= (int) $loan['hari_terlambat'] ?> hari<br><?= rupiah((float) $loan['denda']) ?>
                            <?php elseif ($loan['status'] === 'disetujui' && $loan['tgl_kembali_rencana'] < date('Y-m-d')): ?>
                                <?= (int) floor((strtotime(date('Y-m-d')) - strtotime($loan['tgl_kembali_rencana'])) / 86400) ?> hari (berjalan)
                            <?php else: ?>
                                <span class="muted">-</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$loans): ?><tr><td class="empty" colspan="7">Belum ada data peminjaman.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
