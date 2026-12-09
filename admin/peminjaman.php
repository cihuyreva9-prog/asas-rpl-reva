<?php
require_once __DIR__ . '/../includes/auth.php';

$pdo = db();
$pageTitle = 'Peminjaman';
$role = current_user()['role'] ?? '';
$canCreate = in_array($role, ['siswa', 'peminjam'], true);
$canProcess = $role === 'petugas';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        if (!$canCreate) {
            http_response_code(403);
            exit('Role ini tidak dapat membuat peminjaman.');
        }

        $idBarang = (int) ($_POST['id_barang'] ?? 0);
        $jumlah = filter_var($_POST['jumlah'] ?? null, FILTER_VALIDATE_INT);
        $idUser = is_siswa() ? (int) current_user()['id_user'] : (int) ($_POST['id_user'] ?? 0);

        if ($idBarang <= 0 || $jumlah === false || $jumlah === null || $jumlah < 1 || $idUser <= 0) {
            flash('error', 'Data peminjaman tidak valid.');
            redirect('peminjaman.php');
        }

        try {
            $pdo->beginTransaction();

            $userQuery = $pdo->prepare("SELECT id_user FROM users WHERE id_user=? AND role IN ('siswa','peminjam') AND status='aktif' FOR UPDATE");
            $userQuery->execute([$idUser]);
            if (!$userQuery->fetch()) {
                throw new RuntimeException('Akun peminjam tidak ditemukan atau tidak aktif.');
            }

            $activeLoansQuery = $pdo->prepare("SELECT COUNT(*) FROM peminjaman WHERE id_user=? AND status IN ('menunggu','disetujui')");
            $activeLoansQuery->execute([$idUser]);
            $activeApplications = (int) $activeLoansQuery->fetchColumn();
            if ($activeApplications >= 3) {
                throw new RuntimeException('Setiap peminjam hanya dapat memiliki maksimal 3 pengajuan aktif. Pengajuan yang sudah dikembalikan atau ditolak tidak dihitung.');
            }

            $itemQuery = $pdo->prepare('SELECT stok FROM barang WHERE id_barang=? FOR UPDATE');
            $itemQuery->execute([$idBarang]);
            $item = $itemQuery->fetch();
            if (!$item || (int) $item['stok'] < $jumlah) {
                throw new RuntimeException('Stok barang tidak mencukupi.');
            }

            $unitQuery = $pdo->query("SELECT id_unit,kode_barcode FROM barang_unit WHERE id_barang={$idBarang} AND status='tersedia' ORDER BY nomor_unit LIMIT {$jumlah} FOR UPDATE");
            $units = $unitQuery->fetchAll();
            if (count($units) !== $jumlah) {
                throw new RuntimeException('Barcode unit tersedia tidak mencukupi. Silakan perbarui halaman dan coba lagi.');
            }

            $loanInsert = $pdo->prepare("INSERT INTO peminjaman (id_user,id_barang,jumlah,tgl_pengajuan,tgl_pinjam,tgl_kembali_rencana,status,catatan) VALUES (?,?,?,NOW(),?,?, 'menunggu', ?)");
            $loanInsert->execute([
                $idUser,
                $idBarang,
                $jumlah,
                $_POST['tgl_pinjam'] ?? '',
                $_POST['tgl_kembali_rencana'] ?? '',
                trim($_POST['catatan'] ?? ''),
            ]);
            $idPeminjaman = (int) $pdo->lastInsertId();

            $reserveUnit = $pdo->prepare("UPDATE barang_unit SET status='dipesan' WHERE id_unit=? AND status='tersedia'");
            $saveUnit = $pdo->prepare('INSERT INTO peminjaman_unit (id_peminjaman,id_unit,kode_barcode) VALUES (?,?,?)');
            foreach ($units as $unit) {
                $reserveUnit->execute([(int) $unit['id_unit']]);
                if ($reserveUnit->rowCount() !== 1) {
                    throw new RuntimeException('Barcode unit baru saja dipesan. Silakan coba lagi.');
                }
                $saveUnit->execute([$idPeminjaman, (int) $unit['id_unit'], $unit['kode_barcode']]);
            }

            $pdo->commit();
            flash('success', 'Pengajuan berhasil dibuat. Barcode unit yang dicadangkan tampil pada daftar peminjaman.');
        } catch (RuntimeException $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            flash('error', $e->getMessage());
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
        redirect('peminjaman.php');
    }

    if ($action === 'status' && in_array($_POST['status'] ?? '', ['disetujui', 'ditolak'], true)) {
        if (!$canProcess) {
            http_response_code(403);
            exit('Hanya petugas yang dapat memproses peminjaman.');
        }

        $id = (int) ($_POST['id'] ?? 0);
        $status = $_POST['status'];
        $unitStatusAfter = $status === 'disetujui' ? 'dipinjam' : 'tersedia';

        try {
            $pdo->beginTransaction();

            $loanQuery = $pdo->prepare('SELECT id_barang,jumlah,status FROM peminjaman WHERE id_peminjaman=? FOR UPDATE');
            $loanQuery->execute([$id]);
            $loan = $loanQuery->fetch();
            if (!$loan || $loan['status'] !== 'menunggu') {
                throw new RuntimeException('Pengajuan tidak ditemukan atau sudah diproses.');
            }

            $itemLock = $pdo->prepare('SELECT id_barang FROM barang WHERE id_barang=? FOR UPDATE');
            $itemLock->execute([(int) $loan['id_barang']]);

            $assignedQuery = $pdo->prepare('SELECT bu.id_unit,bu.kode_barcode FROM barang_unit bu JOIN peminjaman_unit pu ON pu.id_unit=bu.id_unit WHERE pu.id_peminjaman=? ORDER BY bu.nomor_unit FOR UPDATE');
            $assignedQuery->execute([$id]);
            $units = $assignedQuery->fetchAll();
            $unitsWereReserved = (bool) $units;

            if ($status === 'disetujui' && !$units) {
                // Pengajuan yang dibuat sebelum reservasi barcode diaktifkan.
                $quantity = (int) $loan['jumlah'];
                $availableQuery = $pdo->query("SELECT id_unit,kode_barcode FROM barang_unit WHERE id_barang=" . (int) $loan['id_barang'] . " AND status='tersedia' ORDER BY nomor_unit LIMIT {$quantity} FOR UPDATE");
                $units = $availableQuery->fetchAll();
                if (count($units) !== $quantity) {
                    throw new RuntimeException('Barcode unit tersedia tidak mencukupi untuk pengajuan ini.');
                }
                $saveUnit = $pdo->prepare('INSERT INTO peminjaman_unit (id_peminjaman,id_unit,kode_barcode) VALUES (?,?,?)');
                foreach ($units as $unit) {
                    $saveUnit->execute([$id, (int) $unit['id_unit'], $unit['kode_barcode']]);
                }
            }

            if ($units && count($units) !== (int) $loan['jumlah']) {
                throw new RuntimeException('Jumlah barcode unit pada pengajuan tidak sesuai. Periksa data peminjaman.');
            }

            if ($status === 'disetujui') {
                $stock = $pdo->prepare('UPDATE barang SET stok=stok-? WHERE id_barang=? AND stok>=?');
                $stock->execute([(int) $loan['jumlah'], (int) $loan['id_barang'], (int) $loan['jumlah']]);
                if ($stock->rowCount() !== 1) {
                    throw new RuntimeException('Stok barang tidak mencukupi untuk menyetujui pengajuan.');
                }

                $unitStatusBefore = $unitsWereReserved ? 'dipesan' : 'tersedia';
                $updateUnits = $pdo->prepare("UPDATE barang_unit bu JOIN peminjaman_unit pu ON pu.id_unit=bu.id_unit SET bu.status=? WHERE pu.id_peminjaman=? AND bu.status=?");
                $updateUnits->execute([$unitStatusAfter, $id, $unitStatusBefore]);
                if ($updateUnits->rowCount() !== (int) $loan['jumlah']) {
                    throw new RuntimeException('Status barcode unit berubah. Pengajuan tidak dapat disetujui.');
                }
            } elseif ($units) {
                $releaseUnits = $pdo->prepare("UPDATE barang_unit bu JOIN peminjaman_unit pu ON pu.id_unit=bu.id_unit SET bu.status='tersedia' WHERE pu.id_peminjaman=? AND bu.status='dipesan'");
                $releaseUnits->execute([$id]);
                if ($releaseUnits->rowCount() !== (int) $loan['jumlah']) {
                    throw new RuntimeException('Status barcode unit berubah. Pengajuan tidak dapat ditolak.');
                }
            }

            $updateLoan = $pdo->prepare('UPDATE peminjaman SET status=?,id_petugas=? WHERE id_peminjaman=? AND status=?');
            $updateLoan->execute([$status, current_user()['id_user'], $id, 'menunggu']);
            if ($updateLoan->rowCount() !== 1) {
                throw new RuntimeException('Status pengajuan berubah. Silakan muat ulang halaman.');
            }

            $pdo->commit();
            flash('success', $status === 'disetujui'
                ? 'Peminjaman disetujui; barcode unit kini berstatus dipinjam.'
                : 'Peminjaman ditolak; barcode unit kembali tersedia.');
        } catch (RuntimeException $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            flash('error', $e->getMessage());
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
        redirect('peminjaman.php');
    }
}

$users = $pdo->query("
    SELECT u.id_user,u.nama_lengkap,
           COALESCE((SELECT COUNT(*) FROM peminjaman p
                     WHERE p.id_user=u.id_user AND p.status IN ('menunggu','disetujui')),0) AS active_applications
    FROM users u
    WHERE u.role IN ('siswa','peminjam') AND u.status='aktif'
    ORDER BY u.nama_lengkap
")->fetchAll();
$eligibleUsers = array_filter($users, static fn(array $user): bool => (int) $user['active_applications'] < 3);
$currentUserLoans = $pdo->prepare("SELECT COUNT(*) FROM peminjaman WHERE id_user=? AND status IN ('menunggu','disetujui')");
$currentUserLoans->execute([(int) current_user()['id_user']]);
$currentUserActiveApplications = (int) $currentUserLoans->fetchColumn();
$itemsToSync = $pdo->query('SELECT id_barang,kode_barang,stok FROM barang WHERE stok>0')->fetchAll();
foreach ($itemsToSync as $item) {
    ensure_barang_units($pdo, (int) $item['id_barang'], $item['kode_barang'], (int) $item['stok']);
}
$items = $pdo->query("
    SELECT b.id_barang,b.nama_barang,b.kode_barang,COUNT(bu.id_unit) AS available_units,
           GROUP_CONCAT(bu.kode_barcode ORDER BY bu.nomor_unit SEPARATOR ',') AS barcode_codes
    FROM barang b
    JOIN barang_unit bu ON bu.id_barang=b.id_barang AND bu.status='tersedia'
    WHERE b.stok>0
    GROUP BY b.id_barang,b.nama_barang,b.kode_barang
    ORDER BY b.nama_barang
")->fetchAll();

$rowsQuery = "SELECT p.*,u.nama_lengkap,b.nama_barang,
    (SELECT GROUP_CONCAT(pu.kode_barcode ORDER BY pu.id_unit SEPARATOR ',')
     FROM peminjaman_unit pu WHERE pu.id_peminjaman=p.id_peminjaman) AS barcode_codes
    FROM peminjaman p JOIN users u ON u.id_user=p.id_user JOIN barang b ON b.id_barang=p.id_barang";
if (is_siswa()) $rowsQuery .= ' WHERE p.id_user=' . (int) current_user()['id_user'];
$rows = $pdo->query($rowsQuery . ' ORDER BY p.id_peminjaman DESC')->fetchAll();
require __DIR__ . '/../includes/header.php';
?>
<section class="panel">
    <div class="panel-heading">
        <div>
            <h2>Daftar peminjaman</h2>
            <p class="muted"><?= is_siswa() ? 'Ajukan dan pantau peminjaman Anda.' : 'Kelola pengajuan dan status peminjaman barang.' ?></p>
        </div>
        <?php if ($canCreate): ?><button class="btn btn-primary" data-modal="loan-form">+ Buat peminjaman</button><?php endif; ?>
    </div>
    <div class="table-wrap">
        <table>
            <thead><tr><th>Peminjam</th><th>Barang</th><th>Barcode unit</th><th>Periode</th><th>Jumlah</th><th>Status</th><th>Struk</th><th>Aksi</th></tr></thead>
            <tbody>
            <?php foreach ($rows as $r): ?>
                <tr>
                    <td><strong><?= e($r['nama_lengkap']) ?></strong></td>
                    <td><?= e($r['nama_barang']) ?></td>
                    <td>
                        <?php if (!empty($r['barcode_codes'])): ?>
                            <div class="unit-barcode-list unit-barcode-graphics">
                                <?php foreach (explode(',', $r['barcode_codes']) as $barcodeCode): ?>
                                    <span class="unit-barcode-item">
                                        <svg class="unit-barcode" data-value="<?= e($barcodeCode) ?>" role="img" aria-label="Barcode unit"></svg>
                                        <small class="unit-barcode-number"><?= e($barcodeCode) ?></small>
                                    </span>
                                <?php endforeach; ?>
                            </div>
                        <?php else: ?>
                            <span class="muted">—</span>
                        <?php endif; ?>
                    </td>
                    <td><?= e(date('d/m/Y', strtotime($r['tgl_pinjam']))) ?> – <?= e(date('d/m/Y', strtotime($r['tgl_kembali_rencana']))) ?></td>
                    <td><?= (int) $r['jumlah'] ?></td>
                    <td><?= badge($r['status']) ?></td>
                    <td><a class="btn btn-small btn-soft" href="struk.php?id=<?= (int) $r['id_peminjaman'] ?>" target="_blank">Struk</a></td>
                    <td>
                        <?php if ($canProcess && $r['status'] === 'menunggu'): ?>
                            <form class="inline-form" method="post">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="status">
                                <input type="hidden" name="id" value="<?= (int) $r['id_peminjaman'] ?>">
                                <button name="status" value="disetujui" class="btn btn-small btn-success">Setujui</button>
                                <button name="status" value="ditolak" class="btn btn-small btn-danger">Tolak</button>
                            </form>
                        <?php else: ?>
                            <span class="muted">—</span>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$rows): ?><tr><td colspan="8" class="empty">Belum ada pengajuan.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<?php if ($canCreate): ?>
    <div class="modal" id="loan-form">
        <form method="post" class="modal-card">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="create">
            <button type="button" class="modal-close" data-close>×</button>
            <h2>Buat peminjaman</h2>
            <?php if (!is_siswa()): ?>
                <label>Peminjam
                    <select name="id_user" id="loanUser" required>
                        <?php foreach ($users as $u): ?>
                            <option value="<?= (int) $u['id_user'] ?>" data-active="<?= (int) $u['active_applications'] ?>" <?= (int) $u['active_applications'] >= 3 ? 'disabled' : '' ?>>
                                <?= e($u['nama_lengkap']) ?> — <?= (int) $u['active_applications'] ?>/3 pengajuan aktif
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>
            <?php endif; ?>
            <label>Barang
                <select name="id_barang" id="loanItem" required>
                    <?php foreach ($items as $i): ?>
                        <option value="<?= (int) $i['id_barang'] ?>"
                            data-max="<?= (int) $i['available_units'] ?>"
                            data-barcodes="<?= e(json_encode(explode(',', $i['barcode_codes']), JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP)) ?>">
                            <?= e($i['nama_barang']) ?> — <?= (int) $i['available_units'] ?> unit tersedia
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
            <div class="unit-barcode-preview" id="loanBarcodePreview" hidden>
                <strong>Barcode yang akan dicadangkan</strong>
                <div class="unit-barcode-list" id="loanBarcodeCodes"></div>
                <small class="muted" id="loanBarcodeNote"></small>
            </div>
            <p class="loan-limit-notice" id="loanLimitNotice" aria-live="polite"></p>
            <div class="form-row">
                <label>Tanggal pinjam<input type="date" name="tgl_pinjam" value="<?= date('Y-m-d') ?>" required></label>
                <label>Rencana kembali<input type="date" name="tgl_kembali_rencana" required></label>
            </div>
            <label>Jumlah<input type="number" name="jumlah" id="loanQuantity" min="1" value="1" required></label>
            <label>Catatan<textarea name="catatan" placeholder="Keperluan peminjaman"></textarea></label>
            <button class="btn btn-primary btn-block" id="loanSubmit" <?= !$items || !is_siswa() && !$eligibleUsers || is_siswa() && $currentUserActiveApplications >= 3 ? 'disabled' : '' ?>>Simpan pengajuan</button>
            <?php if (!$items): ?><p class="muted">Belum ada barcode unit yang tersedia untuk dipinjam.</p><?php endif; ?>
            <?php if (!is_siswa() && !$eligibleUsers): ?><p class="muted">Semua peminjam sudah mencapai batas 3 unit aktif.</p><?php endif; ?>
        </form>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/jsbarcode@3.11.6/dist/JsBarcode.all.min.js"></script>
    <script>
        (function () {
            var item = document.getElementById('loanItem');
            var quantity = document.getElementById('loanQuantity');
            var preview = document.getElementById('loanBarcodePreview');
            var codes = document.getElementById('loanBarcodeCodes');
            var note = document.getElementById('loanBarcodeNote');
            var user = document.getElementById('loanUser');
            var submit = document.getElementById('loanSubmit');
            var limitNotice = document.getElementById('loanLimitNotice');
            if (!item || !quantity || !preview || !codes || !note) return;

            function drawBarcode(element, value) {
                if (typeof JsBarcode !== 'function') {
                    element.setAttribute('aria-label', 'Barcode gagal dimuat');
                    return;
                }
                JsBarcode(element, value, {
                    format: 'CODE128',
                    displayValue: false,
                    height: 42,
                    margin: 4,
                    width: 1.5,
                });
            }

            document.querySelectorAll('.unit-barcode[data-value]').forEach(function (element) {
                drawBarcode(element, element.dataset.value);
            });

            function updateBarcodePreview() {
                var option = item.options[item.selectedIndex];
                if (!option) {
                    preview.hidden = true;
                    return;
                }
                var available = Number(option.dataset.max || 0);
                var requested = Math.max(1, Number(quantity.value || 1));
                var barcodes = JSON.parse(option.dataset.barcodes || '[]');
                var active = user
                    ? Number(user.options[user.selectedIndex] && user.options[user.selectedIndex].dataset.active || 0)
                    : <?= $currentUserActiveApplications ?>;
                var remainingApplications = Math.max(0, 3 - active);
                quantity.max = available;
                if (requested > available && available > 0) {
                    quantity.value = available;
                }
                if (submit) submit.disabled = remainingApplications < 1 || available < 1;
                limitNotice.textContent = remainingApplications < 1
                    ? 'Peminjam sudah mencapai batas maksimal 3 pengajuan aktif.'
                    : 'Peminjam memiliki ' + active + '/3 pengajuan aktif; barang yang dikembalikan atau pengajuan yang ditolak membuka jatah kembali.';
                var displayedQuantity = Math.max(1, Number(quantity.value || 1));
                codes.replaceChildren();
                barcodes.slice(0, displayedQuantity).forEach(function (barcode) {
                    var wrapper = document.createElement('span');
                    wrapper.className = 'unit-barcode-item';
                    var graphic = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
                    graphic.classList.add('unit-barcode');
                    graphic.setAttribute('role', 'img');
                    graphic.setAttribute('aria-label', 'Barcode unit');
                    var number = document.createElement('small');
                    number.className = 'unit-barcode-number';
                    number.textContent = barcode;
                    wrapper.appendChild(graphic);
                    wrapper.appendChild(number);
                    codes.appendChild(wrapper);
                    drawBarcode(graphic, barcode);
                });
                note.textContent = displayedQuantity > available
                    ? 'Jumlah melebihi unit yang tersedia (' + available + ').'
                    : 'Barcode dan nomor unit ini akan dicadangkan setelah pengajuan dikirim.';
                preview.hidden = barcodes.length === 0;
            }

            item.addEventListener('change', updateBarcodePreview);
            quantity.addEventListener('input', updateBarcodePreview);
            if (user) user.addEventListener('change', updateBarcodePreview);
            updateBarcodePreview();
        }());
    </script>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
