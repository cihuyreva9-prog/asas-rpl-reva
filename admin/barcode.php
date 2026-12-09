<?php
require_once __DIR__ . '/../includes/auth.php';
require_role(['admin', 'petugas']);
$pdo = db();
$pageTitle = 'Cetak Barcode';
$idBarang = (int) ($_GET['id_barang'] ?? 0);
$itemsToSync = $pdo->query('SELECT id_barang,kode_barang,stok FROM barang WHERE stok>0')->fetchAll();
foreach ($itemsToSync as $item) {
    ensure_barang_units($pdo, (int) $item['id_barang'], $item['kode_barang'], (int) $item['stok']);
}
$sql = "SELECT bu.*, b.nama_barang, b.kode_barang FROM barang_unit bu JOIN barang b ON b.id_barang=bu.id_barang WHERE bu.status='tersedia'";
$params = [];
if ($idBarang > 0) { $sql .= ' AND bu.id_barang=?'; $params[] = $idBarang; }
$sql .= ' ORDER BY b.nama_barang, bu.nomor_unit';
$stmt = $pdo->prepare($sql); $stmt->execute($params); $units = $stmt->fetchAll();
require __DIR__ . '/../includes/header.php';
?>
<section class="panel print-barcode-panel">
    <div class="panel-heading no-print"><div><h2>Barcode unit tersedia</h2><p class="muted">Barcode yang sedang dipesan atau dipinjam tidak ditampilkan.</p></div><button class="btn btn-primary" onclick="window.print()">🖨 Cetak semua</button></div>
    <?php if (!$units): ?><p class="empty">Belum ada unit barang yang tersedia untuk dicetak.</p><?php else: ?><div class="barcode-grid"><?php foreach ($units as $unit): ?><article class="barcode-card"><strong><?= e($unit['nama_barang']) ?></strong><small><?= e($unit['kode_barang']) ?> · Unit <?= (int) $unit['nomor_unit'] ?></small><svg class="barcode" data-value="<?= e($unit['kode_barcode']) ?>"></svg><code><?= e($unit['kode_barcode']) ?></code></article><?php endforeach; ?></div><?php endif; ?>
</section>
<script src="https://cdn.jsdelivr.net/npm/jsbarcode@3.11.6/dist/JsBarcode.all.min.js"></script>
<script>document.querySelectorAll('.barcode').forEach(function (el) { JsBarcode(el, el.dataset.value, {format: 'CODE128', displayValue: false, height: 46, margin: 4}); });</script>
<style>
.barcode-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(210px,1fr));gap:14px}.barcode-card{border:1px dashed #cfd5e2;border-radius:10px;padding:12px;text-align:center;background:#fff}.barcode-card strong,.barcode-card small,.barcode-card code{display:block}.barcode-card small{color:#718096;margin:4px 0 6px}.barcode-card code{font-size:12px;margin-top:4px}.barcode{max-width:100%}@media print{.no-print,.topbar,.nav-menu{display:none!important}.main-content{padding:0}.site-body{background:#fff}.print-barcode-panel{border:0;box-shadow:none}.barcode-grid{grid-template-columns:repeat(3,1fr);gap:8px}.barcode-card{break-inside:avoid}}
</style>
<?php require __DIR__ . '/../includes/footer.php';
