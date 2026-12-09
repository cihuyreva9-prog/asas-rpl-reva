
<?php
require_once __DIR__ . '/../includes/auth.php';

$pdo = db();
$page = $_GET['page'] ?? 'dashboard';

if ($page === 'barang') {
    require_role(['admin', 'petugas']);
}

if (!in_array($page, ['dashboard', 'barang'], true)) {
    $page = 'dashboard';
}

$pageTitle = $page === 'barang' ? 'Data Barang' : 'Dashboard';

$user = current_user();
$namaAdmin = $user['nama_lengkap'] ?? 'Administrator';

/*
|--------------------------------------------------------------------------
| KEAMANAN CSRF
|--------------------------------------------------------------------------
*/

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

if (empty($_SESSION['csrf_barang'])) {
    $_SESSION['csrf_barang'] = bin2hex(random_bytes(32));
}

function inv_escape($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function inv_redirect(): never
{
    header('Location: dashboard.php?page=barang');
    exit;
}

function inv_flash(string $type, string $message): void
{
    $_SESSION['inv_flash'] = [
        'type' => $type,
        'message' => $message
    ];
}

/*
|--------------------------------------------------------------------------
| PROSES TAMBAH, EDIT, HAPUS BARANG
|--------------------------------------------------------------------------
*/

$errorBarang = '';

if ($page === 'barang' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $token = $_POST['csrf_token'] ?? '';

        if (
            !is_string($token) ||
            !hash_equals($_SESSION['csrf_barang'], $token)
        ) {
            throw new RuntimeException('Token keamanan tidak valid. Silakan muat ulang halaman.');
        }

        $aksi = $_POST['aksi'] ?? '';

        /*
        | TAMBAH BARANG
        */

        if ($aksi === 'tambah') {
            $kode = strtoupper(trim($_POST['kode_barang'] ?? ''));
            $nama = trim($_POST['nama_barang'] ?? '');
            $kategori = (int)($_POST['id_kategori'] ?? 0);
            $stok = filter_var($_POST['stok'] ?? null, FILTER_VALIDATE_INT);
            $kondisi = strtolower(trim($_POST['kondisi'] ?? 'baik'));
            $keterangan = trim($_POST['keterangan'] ?? '');

            if ($kode === '' || $nama === '') {
                throw new RuntimeException('Kode dan nama barang wajib diisi.');
            }

            if (strlen($kode) > 100 || strlen($nama) > 100) {
                throw new RuntimeException('UID RFID maksimal 100 karakter dan nama maksimal 100 karakter.');
            }

            if ($kategori <= 0) {
                throw new RuntimeException('Silakan pilih kategori barang.');
            }

            if ($stok === false || $stok < 0) {
                throw new RuntimeException('Jumlah stok tidak valid.');
            }

            if (!in_array($kondisi, ['baik', 'rusak ringan', 'rusak berat'], true)) {
                throw new RuntimeException('Kondisi barang tidak valid.');
            }

            if (strlen($keterangan) > 255) {
                throw new RuntimeException('Keterangan maksimal 255 karakter.');
            }

            $cekKategori = $pdo->prepare(
                "SELECT id_kategori FROM kategori WHERE id_kategori = ?"
            );
            $cekKategori->execute([$kategori]);

            if (!$cekKategori->fetch()) {
                throw new RuntimeException('Kategori tidak ditemukan.');
            }

            $cekKode = $pdo->prepare(
                "SELECT id_barang FROM barang WHERE kode_barang = ?"
            );
            $cekKode->execute([$kode]);

            if ($cekKode->fetch()) {
                throw new RuntimeException('Kode barang sudah digunakan.');
            }

            $gambar = simpan_gambar_barang($_FILES['gambar'] ?? []);

            $stmt = $pdo->prepare("
                INSERT INTO barang
                    (id_kategori, kode_barang, nama_barang, stok, kondisi, keterangan, gambar)
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ");

            $stmt->execute([
                $kategori,
                $kode,
                $nama,
                $stok,
                $kondisi,
                $keterangan,
                $gambar
            ]);
            sync_barang_units($pdo, (int) $pdo->lastInsertId(), $kode, $stok);

            inv_flash('success', 'Barang berhasil ditambahkan.');
            inv_redirect();
        }

        /*
        | EDIT BARANG
        */

        elseif ($aksi === 'edit') {
            $id = (int)($_POST['id_barang'] ?? 0);
            $kode = strtoupper(trim($_POST['kode_barang'] ?? ''));
            $nama = trim($_POST['nama_barang'] ?? '');
            $kategori = (int)($_POST['id_kategori'] ?? 0);
            $stok = filter_var($_POST['stok'] ?? null, FILTER_VALIDATE_INT);
            $kondisi = strtolower(trim($_POST['kondisi'] ?? ''));
            $keterangan = trim($_POST['keterangan'] ?? '');

            if ($id <= 0 || $kode === '' || $nama === '') {
                throw new RuntimeException('Data barang tidak lengkap.');
            }

            if (strlen($kode) > 100 || strlen($nama) > 100) {
                throw new RuntimeException('UID RFID maksimal 100 karakter dan nama maksimal 100 karakter.');
            }

            if ($kategori <= 0 || $stok === false || $stok < 0) {
                throw new RuntimeException('Kategori atau stok tidak valid.');
            }

            if (!in_array($kondisi, ['baik', 'rusak ringan', 'rusak berat'], true)) {
                throw new RuntimeException('Kondisi barang tidak valid.');
            }

            if (strlen($keterangan) > 255) {
                throw new RuntimeException('Keterangan maksimal 255 karakter.');
            }

            $cek = $pdo->prepare(
                "SELECT id_barang FROM barang WHERE id_barang = ?"
            );
            $cek->execute([$id]);

            if (!$cek->fetch()) {
                throw new RuntimeException('Barang tidak ditemukan.');
            }

            $cek = $pdo->prepare("
                SELECT id_barang
                FROM barang
                WHERE kode_barang = ? AND id_barang != ?
            ");
            $cek->execute([$kode, $id]);

            if ($cek->fetch()) {
                throw new RuntimeException('Kode barang sudah digunakan barang lain.');
            }

            $cek = $pdo->prepare(
                "SELECT id_kategori FROM kategori WHERE id_kategori = ?"
            );
            $cek->execute([$kategori]);

            if (!$cek->fetch()) {
                throw new RuntimeException('Kategori tidak ditemukan.');
            }

            $cekGambar = $pdo->prepare(
                "SELECT gambar FROM barang WHERE id_barang = ?"
            );
            $cekGambar->execute([$id]);
            $gambarLama = $cekGambar->fetchColumn() ?: null;
            $gambarBaru = simpan_gambar_barang($_FILES['gambar'] ?? []);

            if ($gambarBaru) {
                hapus_gambar_barang($gambarLama);
            }

            $stmt = $pdo->prepare($gambarBaru
                ? "UPDATE barang
                   SET id_kategori = ?, kode_barang = ?, nama_barang = ?, stok = ?,
                       kondisi = ?, keterangan = ?, gambar = ?
                   WHERE id_barang = ?"
                : "UPDATE barang
                   SET id_kategori = ?, kode_barang = ?, nama_barang = ?, stok = ?,
                       kondisi = ?, keterangan = ?
                   WHERE id_barang = ?"
            );

            $paramsEdit = [
                $kategori,
                $kode,
                $nama,
                $stok,
                $kondisi,
                $keterangan
            ];

            if ($gambarBaru) {
                $paramsEdit[] = $gambarBaru;
            }

            $paramsEdit[] = $id;
            $stmt->execute($paramsEdit);
            sync_barang_units($pdo, $id, $kode, $stok);

            inv_flash('success', 'Data barang berhasil diperbarui.');
            inv_redirect();
        }

        /*
        | HAPUS BARANG
        */

        elseif ($aksi === 'hapus') {
            $id = (int)($_POST['id_barang'] ?? 0);

            if ($id <= 0) {
                throw new RuntimeException('ID barang tidak valid.');
            }

            $cek = $pdo->prepare("
                SELECT COUNT(*)
                FROM peminjaman
                WHERE id_barang = ?
            ");
            $cek->execute([$id]);

            if ((int)$cek->fetchColumn() > 0) {
                throw new RuntimeException(
                    'Barang tidak dapat dihapus karena memiliki riwayat peminjaman.'
                );
            }

            $stmt = $pdo->prepare(
                "DELETE FROM barang WHERE id_barang = ?"
            );
            $stmt->execute([$id]);

            inv_flash('success', 'Barang berhasil dihapus.');
            inv_redirect();
        }

        else {
            throw new RuntimeException('Aksi tidak dikenal.');
        }

    } catch (PDOException $e) {
        error_log($e->getMessage());

        if ($e->getCode() === '23000') {
            $errorBarang = 'Data tidak dapat diproses karena masih terkait dengan data lain.';
        } else {
            $errorBarang = 'Terjadi kesalahan database. Periksa struktur tabel barang dan kategori.';
        }

    } catch (Throwable $e) {
        $errorBarang = $e->getMessage();
    }
}

/*
|--------------------------------------------------------------------------
| HALAMAN DASHBOARD
|--------------------------------------------------------------------------
*/

if ($page === 'dashboard' && is_siswa($user)) {
    $studentId = (int) $user['id_user'];

    $studentStatsQuery = $pdo->prepare("
        SELECT
            COUNT(CASE WHEN status IN ('menunggu','disetujui') THEN 1 END) AS active_applications,
            COUNT(CASE WHEN status='disetujui' THEN 1 END) AS approved_loans,
            COUNT(CASE WHEN status='dikembalikan' THEN 1 END) AS returned_loans,
            COUNT(CASE WHEN status='disetujui' AND tgl_kembali_rencana<CURDATE() THEN 1 END) AS overdue_loans
        FROM peminjaman
        WHERE id_user=?
    ");
    $studentStatsQuery->execute([$studentId]);
    $studentStats = $studentStatsQuery->fetch();
    $availableUnits = (int) $pdo->query('SELECT COALESCE(SUM(stok),0) FROM barang WHERE stok>0')->fetchColumn();

    $studentLoansQuery = $pdo->prepare("
        SELECT p.id_peminjaman,p.jumlah,p.tgl_pengajuan,p.tgl_kembali_rencana,p.status,
               b.nama_barang,pg.tgl_kembali
        FROM peminjaman p
        JOIN barang b ON b.id_barang=p.id_barang
        LEFT JOIN pengembalian pg ON pg.id_peminjaman=p.id_peminjaman
        WHERE p.id_user=?
        ORDER BY p.id_peminjaman DESC
        LIMIT 5
    ");
    $studentLoansQuery->execute([$studentId]);
    $studentLoans = $studentLoansQuery->fetchAll();
} elseif ($page === 'dashboard') {

    $stats = [
        ['Total Barang', count_rows($pdo, 'barang'), '📦', 'peach'],
        ['Pengguna', count_rows($pdo, 'users'), '👥', 'mint'],
        [
            'Menunggu Persetujuan',
            (int)$pdo->query("SELECT COUNT(*) FROM peminjaman WHERE status='menunggu'")->fetchColumn(),
            '⏳',
            'yellow'
        ],
        [
            'Sedang Dipinjam',
            (int)$pdo->query("SELECT COUNT(*) FROM peminjaman WHERE status='disetujui'")->fetchColumn(),
            '🧸',
            'lavender'
        ],
        [
            'Total Denda',
            rupiah((float)$pdo->query('SELECT COALESCE(SUM(denda),0) FROM pengembalian')->fetchColumn()),
            '💰',
            'pink'
        ]
    ];

    $recent = $pdo->query("
        SELECT p.*, u.nama_lengkap, b.nama_barang
        FROM peminjaman p
        JOIN users u ON u.id_user = p.id_user
        JOIN barang b ON b.id_barang = p.id_barang
        ORDER BY p.id_peminjaman DESC
        LIMIT 6
    ")->fetchAll();

    $inventory = $pdo->query("
        SELECT b.*, k.nama_kategori
        FROM barang b
        JOIN kategori k ON k.id_kategori = b.id_kategori
        ORDER BY b.id_barang ASC
        LIMIT 7
    ")->fetchAll();
}

/*
|--------------------------------------------------------------------------
| DATA BARANG
|--------------------------------------------------------------------------
*/

if ($page === 'barang') {

    $flash = $_SESSION['inv_flash'] ?? null;
    unset($_SESSION['inv_flash']);

    $cari = trim($_GET['cari'] ?? '');
    $kategoriFilter = (int)($_GET['kategori'] ?? 0);
    $kondisiFilter = strtolower(trim($_GET['kondisi'] ?? ''));

    $sql = "
        SELECT
            b.id_barang,
            b.id_kategori,
            b.kode_barang,
            b.nama_barang,
            b.stok,
            b.kondisi,
            b.keterangan,
            b.gambar,
            k.nama_kategori
        FROM barang b
        LEFT JOIN kategori k ON k.id_kategori = b.id_kategori
        WHERE 1=1
    ";

    $params = [];

    if ($cari !== '') {
        $sql .= "
            AND (
                b.kode_barang LIKE ?
                OR b.nama_barang LIKE ?
                OR k.nama_kategori LIKE ?
            )
        ";

        $keyword = '%' . $cari . '%';
        array_push($params, $keyword, $keyword, $keyword);
    }

    if ($kategoriFilter > 0) {
        $sql .= " AND b.id_kategori = ?";
        $params[] = $kategoriFilter;
    }

    if (in_array($kondisiFilter, ['baik', 'rusak ringan', 'rusak berat'], true)) {
        $sql .= " AND b.kondisi = ?";
        $params[] = $kondisiFilter;
    }

    $sql .= " ORDER BY b.id_barang DESC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $dataBarang = $stmt->fetchAll();
    $barcodeQuery = $pdo->prepare("SELECT GROUP_CONCAT(kode_barcode ORDER BY nomor_unit SEPARATOR ',') FROM barang_unit WHERE id_barang=? AND status='tersedia'");
    foreach ($dataBarang as &$barang) {
        ensure_barang_units($pdo, (int) $barang['id_barang'], $barang['kode_barang'], (int) $barang['stok']);
        $barcodeQuery->execute([(int) $barang['id_barang']]);
        $barang['barcode_codes'] = $barcodeQuery->fetchColumn() ?: '';
    }
    unset($barang);

    $dataKategori = $pdo->query("
        SELECT id_kategori, nama_kategori
        FROM kategori
        ORDER BY nama_kategori ASC
    ")->fetchAll();

    $statistik = $pdo->query("
        SELECT
            COUNT(*) AS total_jenis,
            COALESCE(SUM(stok), 0) AS total_stok,
            COALESCE(SUM(CASE WHEN kondisi = 'baik' THEN 1 ELSE 0 END), 0) AS total_baik,
            COALESCE(SUM(CASE WHEN kondisi IN ('rusak ringan', 'rusak berat') THEN 1 ELSE 0 END), 0) AS total_rusak
        FROM barang
    ")->fetch();

    $totalJenis = (int)$statistik['total_jenis'];
    $totalStok = (int)$statistik['total_stok'];
    $totalBaik = (int)$statistik['total_baik'];
    $totalRusak = (int)$statistik['total_rusak'];
}

/*
|--------------------------------------------------------------------------
| HEADER UTAMA
|--------------------------------------------------------------------------
*/

require __DIR__ . '/../includes/header.php';
?>

<?php if ($page === 'dashboard' && is_siswa($user)): ?>

<div class="student-dashboard">
    <section class="student-welcome">
        <div>
            <span class="student-eyebrow">Area peminjam</span>
            <h2>Halo, <?= e($namaAdmin) ?>!</h2>
            <p>Pantau pengajuan dan temukan barang yang bisa kamu pinjam.</p>
        </div>
        <div class="student-welcome-actions">
            <a class="btn btn-primary" href="peminjaman.php">+ Ajukan peminjaman</a>
            <a class="btn btn-soft" href="galeri-barang.php">Jelajahi katalog</a>
        </div>
    </section>

    <div class="student-stat-grid">
        <article class="student-stat-card student-stat-lilac">
            <span class="student-stat-icon">📝</span>
            <div><small>Pengajuan aktif</small><strong><?= (int) $studentStats['active_applications'] ?> / 3</strong></div>
        </article>
        <article class="student-stat-card student-stat-mint">
            <span class="student-stat-icon">📦</span>
            <div><small>Sedang dipinjam</small><strong><?= (int) $studentStats['approved_loans'] ?></strong></div>
        </article>
        <article class="student-stat-card student-stat-peach">
            <span class="student-stat-icon">✅</span>
            <div><small>Selesai dikembalikan</small><strong><?= (int) $studentStats['returned_loans'] ?></strong></div>
        </article>
        <article class="student-stat-card student-stat-blue">
            <span class="student-stat-icon">🏷️</span>
            <div><small>Unit tersedia</small><strong><?= $availableUnits ?></strong></div>
        </article>
    </div>

    <?php if ((int) $studentStats['overdue_loans'] > 0): ?>
        <div class="alert alert-error">
            Kamu memiliki <?= (int) $studentStats['overdue_loans'] ?> peminjaman yang melewati tanggal kembali. Silakan hubungi petugas untuk mencatat pengembalian.
        </div>
    <?php endif; ?>

    <div class="student-dashboard-columns">
        <section class="panel student-loan-panel">
            <div class="panel-heading">
                <div>
                    <h2>Aktivitas peminjaman</h2>
                    <p class="muted">Lima pengajuan terbaru milikmu.</p>
                </div>
                <a class="btn btn-small btn-soft" href="peminjaman.php">Lihat semua</a>
            </div>

            <?php if ($studentLoans): ?>
                <div class="student-loan-list">
                    <?php foreach ($studentLoans as $loan): ?>
                        <article class="student-loan-row">
                            <div class="student-loan-item">
                                <strong><?= e($loan['nama_barang']) ?></strong>
                                <small><?= (int) $loan['jumlah'] ?> unit · diajukan <?= e(date('d M Y', strtotime($loan['tgl_pengajuan']))) ?></small>
                            </div>
                            <div class="student-loan-date">
                                <small><?= $loan['tgl_kembali'] ? 'Dikembalikan' : 'Rencana kembali' ?></small>
                                <strong><?= e(date('d M Y', strtotime($loan['tgl_kembali'] ?: $loan['tgl_kembali_rencana']))) ?></strong>
                            </div>
                            <div class="student-loan-actions">
                                <?= badge($loan['status']) ?>
                                <a class="btn btn-small btn-soft" href="struk.php?id=<?= (int) $loan['id_peminjaman'] ?>" target="_blank">Struk</a>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="student-empty">
                    <span>📚</span>
                    <strong>Belum ada pengajuan</strong>
                    <p class="muted">Pilih barang dari katalog untuk memulai peminjaman.</p>
                    <a class="btn btn-primary" href="galeri-barang.php">Lihat katalog</a>
                </div>
            <?php endif; ?>
        </section>

        <aside class="panel student-guide-panel">
            <span class="student-guide-icon">💡</span>
            <h2>Tips peminjaman</h2>
            <p class="muted">Kamu dapat memiliki maksimal tiga pengajuan aktif. Pengajuan yang menunggu persetujuan maupun sedang dipinjam sama-sama menggunakan jatah.</p>
            <div class="student-limit">
                <span>Jatah pengajuan aktif</span>
                <strong><?= max(0, 3 - (int) $studentStats['active_applications']) ?> dari 3 tersisa</strong>
            </div>
            <p class="muted">Setelah pengajuan ditolak atau barang dikembalikan, jatah akan tersedia kembali.</p>
            <a class="btn btn-primary btn-block" href="peminjaman.php">Kelola peminjaman saya</a>
        </aside>
    </div>
</div>

<?php elseif ($page === 'dashboard'): ?>

<!-- ======================================================
     KONTEN DASHBOARD
====================================================== -->

<section class="dashboard-hero whiteboard-hero">
    <div class="hero-sparkle">✦</div>

    <div>
        <span class="eyebrow">Ruang kendali kamu ✨</span>
        <h2>Hai, <?= e($namaAdmin) ?>! 👋</h2>
        <p>Yuk, pastikan semua barang tetap rapi dan siap dipinjam.</p>
    </div>

    <div class="hero-doodle">📋<span>✨</span></div>

    <div class="hero-mascot bunny-mascot mascot-live" aria-label="Maskot kelinci Pinjamin">
        <span class="bunny-ear bunny-ear-left"></span>
        <span class="bunny-ear bunny-ear-right"></span>
        <span class="bunny-arm bunny-arm-left"></span>
        <span class="bunny-arm bunny-arm-right"></span>
        <div class="bunny-face">
            <span class="bunny-eye bunny-eye-left"></span>
            <span class="bunny-eye bunny-eye-right"></span>
            <span class="bunny-cheek bunny-cheek-left"></span>
            <span class="bunny-cheek bunny-cheek-right"></span>
            <span class="bunny-mouth"></span>
        </div>
        <span class="bunny-foot bunny-foot-left"></span>
        <span class="bunny-foot bunny-foot-right"></span>
        <span class="bunny-shadow"></span>
    </div>

    <a class="btn btn-primary" href="peminjaman.php">
        Kelola peminjaman
    </a>
</section>

<div class="stat-grid playful-stats">
    <?php foreach ($stats as $stat): ?>
        <div class="stat-card stat-<?= inv_escape($stat[3]) ?>">
            <span class="stat-icon"><?= inv_escape($stat[2]) ?></span>
            <div>
                <small><?= e($stat[0]) ?></small>
                <strong><?= e((string)$stat[1]) ?></strong>
            </div>
            <i>✦</i>
        </div>
    <?php endforeach; ?>
</div>

<div class="dashboard-columns">

    <section class="panel cute-panel" id="inventaris">
        <div class="panel-heading">
            <div>
                <h2>Barang inventaris 📦</h2>
                <p class="muted">Semua barang sekarang terlihat dari dashboard.</p>
            </div>

            <a href="dashboard.php?page=barang">Kelola →</a>
        </div>

        <div class="inventory-list">
            <?php foreach ($inventory as $item): ?>
                <div class="inventory-row">

                    <div class="inventory-picture">
                        <?php if (!empty($item['gambar'])): ?>
                            <img
                                src="../uploads/barang/<?= e($item['gambar']) ?>"
                                alt="<?= e($item['nama_barang']) ?>"
                            >
                        <?php else: ?>
                            📦
                        <?php endif; ?>
                    </div>

                    <div class="inventory-info">
                        <strong><?= e($item['nama_barang']) ?></strong>
                        <small>
                            <?= e($item['kode_barang']) ?>
                            ·
                            <?= e($item['nama_kategori']) ?>
                        </small>
                    </div>

                    <div class="inventory-stock">
                        <b><?= (int)$item['stok'] ?></b>
                        <small>stok</small>
                    </div>

                    <div><?= badge($item['kondisi']) ?></div>

                </div>
            <?php endforeach; ?>

            <?php if (!$inventory): ?>
                <p class="empty">Belum ada barang.</p>
            <?php endif; ?>
        </div>
    </section>

    <section class="panel quick-panel">
        <h2>Akses cepat ✨</h2>
        <p class="muted">Kelola kebutuhan utama dari sini.</p>

        <a class="quick-action" href="dashboard.php?page=barang">
            <span>📦</span>
            <div>
                <strong>Data Barang</strong>
                <small>Tambah atau edit inventaris</small>
            </div>
            <b>→</b>
        </a>

        <a class="quick-action" href="galeri-barang.php">
            <span>🖼️</span>
            <div>
                <strong>Katalog Visual</strong>
                <small>Lihat barang berdasarkan foto</small>
            </div>
            <b>→</b>
        </a>

        <a class="quick-action" href="peminjaman.php">
            <span>📝</span>
            <div>
                <strong>Peminjaman</strong>
                <small>Kelola pengajuan barang</small>
            </div>
            <b>→</b>
        </a>
    </section>

</div>

<section class="panel cute-panel">
    <div class="panel-heading">
        <div>
            <h2>Aktivitas terbaru 🐣</h2>
            <p class="muted">Lihat apa yang baru saja terjadi.</p>
        </div>
        <a href="peminjaman.php">Lihat semua →</a>
    </div>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Peminjam</th>
                    <th>Barang</th>
                    <th>Jumlah</th>
                    <th>Status</th>
                    <th>Tanggal</th>
                </tr>
            </thead>

            <tbody>
                <?php foreach ($recent as $row): ?>
                    <tr>
                        <td><strong><?= e($row['nama_lengkap']) ?></strong></td>
                        <td><?= e($row['nama_barang']) ?></td>
                        <td><?= (int)$row['jumlah'] ?></td>
                        <td><?= badge($row['status']) ?></td>
                        <td><?= e(date('d M Y', strtotime($row['tgl_pengajuan']))) ?></td>
                    </tr>
                <?php endforeach; ?>

                <?php if (!$recent): ?>
                    <tr>
                        <td colspan="5" class="empty">
                            Belum ada aktivitas. Saatnya menambahkan peminjaman pertama! 🌈
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>


<?php else: ?>

<!-- ======================================================
     KONTEN DATA BARANG DI DALAM DASHBOARD
====================================================== -->

<style>
.inv-page {
    width: 100%;
    padding-bottom: 30px;
    color: #17233c;
}

.inv-page .inv-stats {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 14px;
    margin-bottom: 22px;
}

.inv-page .inv-stat {
    background: #fff;
    border: 1px solid #e5eaf5;
    border-radius: 14px;
    padding: 18px;
    display: flex;
    align-items: center;
    gap: 13px;
}

.inv-page .inv-stat-icon {
    width: 43px;
    height: 43px;
    flex-shrink: 0;
    border-radius: 12px;
    background: #edf2ff;
    color: #4169ff;
    display: grid;
    place-items: center;
    font-size: 20px;
}

.inv-page .inv-stat small {
    display: block;
    color: #8290a8;
    font-size: 12px;
    margin-bottom: 4px;
}

.inv-page .inv-stat strong {
    font-size: 22px;
    font-weight: 750;
}

.inv-page .inv-panel {
    background: #fff;
    border: 1px solid #e5eaf5;
    border-radius: 16px;
    padding: 22px;
    box-shadow: 0 8px 25px rgba(32,54,100,.04);
}

.inv-page .inv-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 12px;
    margin-bottom: 20px;
}

.inv-page .inv-heading h2 {
    font-size: 21px;
    font-weight: 750;
    margin: 0 0 5px;
}

.inv-page .inv-heading p {
    font-size: 13px;
    color: #8290a8;
    margin: 0;
}

.inv-page .inv-btn {
    border: 0;
    background: #4169ff;
    color: white;
    padding: 11px 16px;
    border-radius: 9px;
    font-size: 13px;
    font-weight: 700;
    cursor: pointer;
    text-decoration: none;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
}

.inv-page .inv-btn:hover {
    background: #3154df;
    color: white;
}

.inv-page .inv-btn-light {
    background: #f5f7fc;
    color: #52617a;
    border: 1px solid #e4eaf5;
}

.inv-page .inv-search {
    display: flex;
    flex-wrap: wrap;
    gap: 9px;
    margin-bottom: 18px;
}

.inv-page .inv-search input,
.inv-page .inv-search select,
.inv-page .inv-form input,
.inv-page .inv-form select,
.inv-page .inv-form textarea {
    min-height: 41px;
    border: 1px solid #e1e7f1;
    border-radius: 8px;
    padding: 9px 12px;
    font-size: 13px;
    width: 100%;
    background: #fff;
    color: #26344d;
}

.inv-page .inv-search input:focus,
.inv-page .inv-search select:focus,
.inv-page .inv-form input:focus,
.inv-page .inv-form select:focus,
.inv-page .inv-form textarea:focus {
    outline: none;
    border-color: #4169ff;
    box-shadow: 0 0 0 3px rgba(65,105,255,.1);
}

.inv-page .inv-search .inv-search-input {
    flex: 1;
    min-width: 190px;
}

.inv-page .inv-search select {
    width: 165px;
}

.inv-page .inv-table-wrap {
    overflow-x: auto;
    border: 1px solid #e5eaf5;
    border-radius: 11px;
}

.inv-page table {
    width: 100%;
    min-width: 850px;
    border-collapse: collapse;
    font-size: 13px;
}

.inv-page table th {
    background: #f7f9fd;
    color: #78869e;
    font-size: 11px;
    text-transform: uppercase;
    letter-spacing: .4px;
    text-align: left;
    padding: 14px 12px;
    white-space: nowrap;
}

.inv-page table td {
    padding: 13px 12px;
    border-top: 1px solid #edf0f6;
    vertical-align: middle;
}

.inv-page table tbody tr:hover {
    background: #fafbff;
}

.inv-page .inv-code {
    color: #4169ff;
    font-weight: 750;
}

.inv-page .inv-name {
    font-weight: 700;
}

.inv-page .inv-category {
    display: inline-block;
    background: #edf2ff;
    color: #4169df;
    border-radius: 7px;
    padding: 6px 9px;
    font-size: 11px;
    font-weight: 700;
}

.inv-page .inv-condition {
    display: inline-block;
    border-radius: 7px;
    padding: 6px 9px;
    font-size: 11px;
    font-weight: 700;
    white-space: nowrap;
}

.inv-page .inv-good {
    background: #e7f8f0;
    color: #16845b;
}

.inv-page .inv-light {
    background: #fff4d9;
    color: #a66b00;
}

.inv-page .inv-bad {
    background: #ffebeb;
    color: #d04444;
}

.inv-page .inv-action {
    width: 32px;
    height: 32px;
    display: inline-grid;
    place-items: center;
    border: 0;
    border-radius: 8px;
    cursor: pointer;
    margin-right: 3px;
}

.inv-page .inv-edit {
    color: #4169ff;
    background: #edf2ff;
}

.inv-page .inv-delete {
    color: #e05252;
    background: #fff0f0;
}

.inv-page .inv-empty {
    text-align: center;
    color: #8290a8;
    padding: 40px 15px;
}

.inv-page .inv-modal {
    display: none;
    position: fixed;
    inset: 0;
    z-index: 9999;
    background: rgba(22, 33, 56, .48);
    padding: 20px;
    align-items: center;
    justify-content: center;
    overflow-y: auto;
}

.inv-page .inv-modal.show {
    display: flex;
}

.inv-page .inv-modal-card {
    width: 100%;
    max-width: 520px;
    background: #fff;
    border-radius: 15px;
    box-shadow: 0 20px 70px rgba(0,0,0,.2);
    overflow: hidden;
    margin: auto;
}

.inv-page .inv-modal-head {
    padding: 18px 22px;
    border-bottom: 1px solid #e8edf5;
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.inv-page .inv-modal-head h3 {
    font-size: 18px;
    font-weight: 750;
    margin: 0;
}

.inv-page .inv-modal-body {
    padding: 22px;
}

.inv-page .inv-modal-foot {
    padding: 15px 22px;
    border-top: 1px solid #e8edf5;
    display: flex;
    justify-content: flex-end;
    gap: 8px;
}

.inv-page .inv-form label {
    display: block;
    font-size: 12px;
    font-weight: 700;
    margin-bottom: 7px;
}

.inv-page .inv-form .inv-field {
    margin-bottom: 15px;
}

.inv-page .inv-form textarea {
    min-height: 85px;
    resize: vertical;
}

.inv-page .inv-form .inv-help {
    display: block;
    margin-top: 6px;
    color: #8290a8;
    font-size: 11px;
}

.inv-page .inv-image-preview {
    width: 100%;
    min-height: 120px;
    margin-bottom: 9px;
    border: 1px dashed #d5dced;
    border-radius: 12px;
    background: #f8f9ff;
    display: flex;
    align-items: center;
    justify-content: center;
    overflow: hidden;
    color: #9aa6bb;
    font-size: 12px;
}

.inv-page .inv-image-preview img {
    display: block;
    width: 100%;
    height: 150px;
    object-fit: cover;
}

.inv-page .inv-form .inv-row {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 12px;
}

.inv-page .inv-close {
    border: 0;
    background: transparent;
    font-size: 24px;
    color: #8290a8;
    cursor: pointer;
}

.inv-page .inv-alert {
    padding: 12px 15px;
    border-radius: 9px;
    margin-bottom: 16px;
    font-size: 13px;
}

.inv-page .inv-alert-success {
    background: #e7f8f0;
    color: #16845b;
}

.inv-page .inv-alert-error {
    background: #ffebeb;
    color: #c43d3d;
}

@media(max-width: 950px) {
    .inv-page .inv-stats {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media(max-width: 600px) {
    .inv-page .inv-stats {
        grid-template-columns: 1fr 1fr;
        gap: 8px;
    }

    .inv-page .inv-stat {
        padding: 12px;
        gap: 8px;
    }

    .inv-page .inv-stat strong {
        font-size: 18px;
    }

    .inv-page .inv-panel {
        padding: 14px;
    }

    .inv-page .inv-search > * {
        width: 100% !important;
    }

    .inv-page .inv-form .inv-row {
        grid-template-columns: 1fr;
        gap: 0;
    }
}
</style>

<div class="inv-page">

    <div class="inv-stats">

        <div class="inv-stat">
            <div class="inv-stat-icon">📦</div>
            <div class="inv-stat">
                <small>Jenis Barang</small>
                <strong><?= number_format($totalJenis) ?></strong>
            </div>
        </div>

        <div class="inv-stat">
            <div class="inv-stat-icon">📚</div>
            <div class="inv-stat">
                <small>Total Stok</small>
                <strong><?= number_format($totalStok) ?></strong>
            </div>
        </div>

        <div class="inv-stat">
            <div class="inv-stat-icon">✅</div>
            <div class="inv-stat">
                <small>Kondisi Baik</small>
                <strong><?= number_format($totalBaik) ?></strong>
            </div>
        </div>

        <div class="inv-stat">
            <div class="inv-stat-icon">⚠️</div>
            <div class="inv-stat">
                <small>Barang Rusak</small>
                <strong><?= number_format($totalRusak) ?></strong>
            </div>
        </div>

    </div>

    <section class="inv-panel">

        <div class="inv-heading">
            <div>
                <h2>Inventaris Barang 📦</h2>
                <p>Kelola seluruh data barang dan inventaris peminjaman.</p>
            </div>

            <button type="button" class="inv-btn" onclick="invOpenAdd()">
                ＋ Tambah Barang
            </button>
        </div>

        <?php if ($flash): ?>
            <div class="inv-alert inv-alert-<?= inv_escape($flash['type']) ?>">
                <?= inv_escape($flash['message']) ?>
            </div>
        <?php endif; ?>

        <?php if ($errorBarang !== ''): ?>
            <div class="inv-alert inv-alert-error">
                <?= inv_escape($errorBarang) ?>
            </div>
        <?php endif; ?>

        <form method="GET" action="dashboard.php" class="inv-search">

            <input type="hidden" name="page" value="barang">

            <input
                class="inv-search-input"
                type="text"
                name="cari"
                id="rfidSearchInput"
                placeholder="Scan RFID atau cari kode barang..."
                value="<?= inv_escape($cari) ?>"
            >

            <select name="kategori">
                <option value="">Semua Kategori</option>
                <?php foreach ($dataKategori as $kat): ?>
                    <option
                        value="<?= (int)$kat['id_kategori'] ?>"
                        <?= $kategoriFilter === (int)$kat['id_kategori'] ? 'selected' : '' ?>
                    >
                        <?= inv_escape($kat['nama_kategori']) ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <select name="kondisi">
                <option value="">Semua Kondisi</option>
                <option value="baik" <?= $kondisiFilter === 'baik' ? 'selected' : '' ?>>Baik</option>
                <option value="rusak ringan" <?= $kondisiFilter === 'rusak ringan' ? 'selected' : '' ?>>Rusak Ringan</option>
                <option value="rusak berat" <?= $kondisiFilter === 'rusak berat' ? 'selected' : '' ?>>Rusak Berat</option>
            </select>

            <button class="inv-btn" type="submit">⌕ Filter</button>

            <a class="inv-btn inv-btn-light" href="dashboard.php?page=barang">↻</a>

        </form>

        <button class="inv-btn inv-btn-scan" type="button" id="focusRfid">🏷️ Search In Here </button>
        <button class="inv-btn inv-btn-scan" type="button" id="openScanner">📷 Scan In Here</button>

        <div class="scan-box" id="scannerBox" hidden>
            <div class="scan-head"><strong>Scan kode barang 📷</strong><button type="button" id="closeScanner">×</button></div>
            <video id="scannerVideo" autoplay playsinline></video>
            <p id="scannerMessage">Arahkan kamera ke barcode atau QR kode barang.</p>
        </div>

        <div class="inv-table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>No.</th>
                        <th>UID RFID</th>
                        <th>Nama Barang</th>
                        <th>Kategori</th>
                        <th>Stok</th>
                        <th>Daftar Kode Barcode Unit Per Unit</th>
                        <th>Kondisi</th>
                        <th>Keterangan</th>
                        <th>Aksi</th>
                    </tr>
                </thead>

                <tbody>

                <?php if ($dataBarang): ?>

                    <?php foreach ($dataBarang as $i => $b): ?>

                        <?php
                        $classKondisi = 'inv-good';

                        if ($b['kondisi'] === 'rusak ringan') {
                            $classKondisi = 'inv-light';
                        } elseif ($b['kondisi'] === 'rusak berat') {
                            $classKondisi = 'inv-bad';
                        }

                        $editData = [
                            'id_barang' => (int)$b['id_barang'],
                            'kode_barang' => $b['kode_barang'],
                            'nama_barang' => $b['nama_barang'],
                            'id_kategori' => (int)$b['id_kategori'],
                            'stok' => (int)$b['stok'],
                            'kondisi' => $b['kondisi'],
                            'keterangan' => $b['keterangan'],
                            'gambar' => $b['gambar'] ?? null
                        ];
                        ?>

                        <tr>
                            <td><?= $i + 1 ?></td>

                            <td>
                                <span class="inv-code">
                                    <?= inv_escape($b['kode_barang']) ?>
                                </span>
                            </td>

                            <td>
                                <span class="inv-name">
                                    <?= inv_escape($b['nama_barang']) ?>
                                </span>
                            </td>

                            <td>
                                <span class="inv-category">
                                    <?= inv_escape($b['nama_kategori'] ?? 'Tanpa kategori') ?>
                                </span>
                            </td>

                            <td>
                                <strong><?= number_format((int)$b['stok']) ?></strong>
                                <small> unit</small>
                            </td>

                            <td>
                                <?php if ($b['barcode_codes'] !== ''): ?>
                                    <div class="unit-barcode-list">
                                        <?php foreach (explode(',', $b['barcode_codes']) as $barcodeCode): ?>
                                            <span class="unit-barcode-tag"><?= inv_escape($barcodeCode) ?></span>
                                        <?php endforeach; ?>
                                    </div>
                                <?php else: ?>
                                    <span class="muted">Tidak ada unit tersedia</span>
                                <?php endif; ?>
                            </td>

                            <td>
                                <span class="inv-condition <?= $classKondisi ?>">
                                    <?= inv_escape(ucwords($b['kondisi'])) ?>
                                </span>
                            </td>

                            <td><?= inv_escape($b['keterangan'] ?: '-') ?></td>

                            <td>
                                <button
                                    type="button"
                                    class="inv-action inv-edit"
                                    title="Edit barang"
                                    onclick='invEdit(<?= inv_escape(json_encode(
                                        $editData,
                                        JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP
                                    )) ?>)'
                                >✎</button>

                                <button
                                    type="button"
                                    class="inv-action inv-delete"
                                    title="Hapus barang"
                                    onclick='invDelete(
                                        <?= (int)$b['id_barang'] ?>,
                                        <?= inv_escape(json_encode(
                                            $b['nama_barang'],
                                            JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP
                                        )) ?>
                                    )'
                                >⌫</button>
                            </td>
                        </tr>

                    <?php endforeach; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="9">
                            <div class="inv-empty">
                                <div style="font-size:38px;margin-bottom:8px">📦</div>
                                <strong>Data barang belum ditemukan</strong>
                                <p>Silakan tambahkan barang atau ubah pencarian.</p>
                            </div>
                        </td>
                    </tr>

                <?php endif; ?>

                </tbody>
            </table>
        </div>

        <div style="display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap;margin-top:15px;color:#8290a8;font-size:12px">
            <span>Menampilkan <?= count($dataBarang) ?> data barang</span>
            <span>PINJAMIN © <?= date('Y') ?></span>
        </div>

    </section>

    <!-- MODAL TAMBAH -->

    <div class="inv-modal" id="invModalAdd">
        <div class="inv-modal-card">

            <div class="inv-modal-head">
                <div>
                    <h3>Tambah Barang Baru</h3>
                    <small style="color:#8290a8">Lengkapi informasi barang inventaris.</small>
                </div>
                <button type="button" class="inv-close" onclick="invClose('invModalAdd')">×</button>
            </div>

            <form method="POST" class="inv-form" enctype="multipart/form-data">

                <input type="hidden" name="csrf_token" value="<?= inv_escape($_SESSION['csrf_barang']) ?>">
                <input type="hidden" name="aksi" value="tambah">

                <div class="inv-modal-body">

                    <div class="inv-field">
                        <label>UID RFID Barang *</label>
                        <input type="text" name="kode_barang" maxlength="50" placeholder="Scan RFID atau ketik UID" required>
                    </div>

                    <div class="inv-field">
                        <label>Nama Barang *</label>
                        <input type="text" name="nama_barang" maxlength="100" placeholder="Masukkan nama barang" required>
                    </div>

                    <div class="inv-field">
                        <label>Kategori *</label>
                        <select name="id_kategori" required>
                            <option value="">Pilih kategori</option>
                            <?php foreach ($dataKategori as $kat): ?>
                                <option value="<?= (int)$kat['id_kategori'] ?>">
                                    <?= inv_escape($kat['nama_kategori']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="inv-row">
                        <div class="inv-field">
                            <label>Jumlah Stok *</label>
                            <input type="number" name="stok" min="0" value="1" required>
                        </div>

                        <div class="inv-field">
                            <label>Kondisi *</label>
                            <select name="kondisi" required>
                                <option value="baik">Baik</option>
                                <option value="rusak ringan">Rusak Ringan</option>
                                <option value="rusak berat">Rusak Berat</option>
                            </select>
                        </div>
                    </div>

                    <div class="inv-field">
                        <label>Gambar Barang</label>
                        <input type="file" name="gambar" accept="image/jpeg,image/png,image/webp">
                        <small class="inv-help">JPG, PNG, atau WEBP. Maksimal 3 MB.</small>
                    </div>

                    <div class="inv-field">
                        <label>Keterangan</label>
                        <textarea name="keterangan" maxlength="255" placeholder="Keterangan tambahan (opsional)"></textarea>
                    </div>

                </div>

                <div class="inv-modal-foot">
                    <button type="button" class="inv-btn inv-btn-light" onclick="invClose('invModalAdd')">Batal</button>
                    <button type="submit" class="inv-btn">Simpan Barang</button>
                </div>

            </form>
        </div>
    </div>

    <!-- MODAL EDIT -->

    <div class="inv-modal" id="invModalEdit">
        <div class="inv-modal-card">

            <div class="inv-modal-head">
                <div>
                    <h3>Edit Data Barang</h3>
                    <small style="color:#8290a8">Perbarui informasi inventaris barang.</small>
                </div>
                <button type="button" class="inv-close" onclick="invClose('invModalEdit')">×</button>
            </div>

            <form method="POST" class="inv-form" enctype="multipart/form-data">

                <input type="hidden" name="csrf_token" value="<?= inv_escape($_SESSION['csrf_barang']) ?>">
                <input type="hidden" name="aksi" value="edit">
                <input type="hidden" name="id_barang" id="inv_edit_id">

                <div class="inv-modal-body">

                    <div class="inv-field">
                        <label>UID RFID Barang *</label>
                        <input type="text" name="kode_barang" id="inv_edit_kode" maxlength="50" required>
                    </div>

                    <div class="inv-field">
                        <label>Nama Barang *</label>
                        <input type="text" name="nama_barang" id="inv_edit_nama" maxlength="100" required>
                    </div>

                    <div class="inv-field">
                        <label>Kategori *</label>
                        <select name="id_kategori" id="inv_edit_kategori" required>
                            <option value="">Pilih kategori</option>
                            <?php foreach ($dataKategori as $kat): ?>
                                <option value="<?= (int)$kat['id_kategori'] ?>">
                                    <?= inv_escape($kat['nama_kategori']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="inv-row">
                        <div class="inv-field">
                            <label>Jumlah Stok *</label>
                            <input type="number" name="stok" id="inv_edit_stok" min="0" required>
                        </div>

                        <div class="inv-field">
                            <label>Kondisi *</label>
                            <select name="kondisi" id="inv_edit_kondisi" required>
                                <option value="baik">Baik</option>
                                <option value="rusak ringan">Rusak Ringan</option>
                                <option value="rusak berat">Rusak Berat</option>
                            </select>
                        </div>
                    </div>

                    <div class="inv-field">
                        <label>Gambar Barang</label>
                        <div class="inv-image-preview" id="inv_edit_image_preview">
                            <span>Belum ada gambar</span>
                        </div>
                        <input type="file" name="gambar" id="inv_edit_gambar" accept="image/jpeg,image/png,image/webp">
                        <small class="inv-help">Pilih gambar baru jika ingin mengganti gambar lama. Maksimal 3 MB.</small>
                    </div>

                    <div class="inv-field">
                        <label>Keterangan</label>
                        <textarea name="keterangan" id="inv_edit_keterangan" maxlength="255"></textarea>
                    </div>

                </div>

                <div class="inv-modal-foot">
                    <button type="button" class="inv-btn inv-btn-light" onclick="invClose('invModalEdit')">Batal</button>
                    <button type="submit" class="inv-btn">Simpan Perubahan</button>
                </div>

            </form>
        </div>
    </div>

    <!-- FORM HAPUS -->

    <form method="POST" id="invFormDelete" style="display:none">
        <input type="hidden" name="csrf_token" value="<?= inv_escape($_SESSION['csrf_barang']) ?>">
        <input type="hidden" name="aksi" value="hapus">
        <input type="hidden" name="id_barang" id="inv_delete_id">
    </form>

</div>

<script>
function invOpenAdd() {
    document.getElementById('invModalAdd').classList.add('show');
}

function invClose(id) {
    document.getElementById(id).classList.remove('show');
}

function invEdit(data) {
    document.getElementById('inv_edit_id').value = data.id_barang;
    document.getElementById('inv_edit_kode').value = data.kode_barang;
    document.getElementById('inv_edit_nama').value = data.nama_barang;
    document.getElementById('inv_edit_kategori').value = data.id_kategori;
    document.getElementById('inv_edit_stok').value = data.stok;
    document.getElementById('inv_edit_kondisi').value = data.kondisi;
    document.getElementById('inv_edit_keterangan').value = data.keterangan || '';
    document.getElementById('inv_edit_gambar').value = '';

    const preview = document.getElementById('inv_edit_image_preview');
    if (data.gambar) {
        preview.innerHTML = '<img src="../uploads/barang/' + encodeURIComponent(data.gambar) + '" alt="Gambar ' + data.nama_barang + '">';
    } else {
        preview.innerHTML = '<span>Belum ada gambar</span>';
    }

    document.getElementById('invModalEdit').classList.add('show');
}

const editImageInput = document.getElementById('inv_edit_gambar');
if (editImageInput) {
    editImageInput.addEventListener('change', function () {
        const file = this.files && this.files[0];
        const preview = document.getElementById('inv_edit_image_preview');

        if (!file || !preview) {
            return;
        }

        const reader = new FileReader();
        reader.onload = function (event) {
            preview.innerHTML = '<img src="' + event.target.result + '" alt="Preview gambar baru">';
        };
        reader.readAsDataURL(file);
    });
}

function invDelete(id, nama) {
    if (confirm('Apakah kamu yakin ingin menghapus barang "' + nama + '"?')) {
        document.getElementById('inv_delete_id').value = id;
        document.getElementById('invFormDelete').submit();
    }
}

document.querySelectorAll('.inv-modal').forEach(function(modal) {
    modal.addEventListener('click', function(event) {
        if (event.target === modal) {
            modal.classList.remove('show');
        }
    });
});

document.addEventListener('keydown', function(event) {
    if (event.key === 'Escape') {
        document.querySelectorAll('.inv-modal.show').forEach(function(modal) {
            modal.classList.remove('show');
        });
    }
});
</script>

<?php endif; ?>

<?php
require __DIR__ . '/../includes/footer.php';
?>
