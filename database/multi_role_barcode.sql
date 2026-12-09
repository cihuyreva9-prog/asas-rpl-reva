-- Struktur role dan barcode unit stok untuk db_peminjaman_barang.
ALTER TABLE users MODIFY role ENUM('admin','petugas','siswa','peminjam') NOT NULL DEFAULT 'peminjam';

CREATE TABLE IF NOT EXISTS barang_unit (
    id_unit INT AUTO_INCREMENT PRIMARY KEY,
    id_barang INT NOT NULL,
    nomor_unit INT NOT NULL,
    kode_barcode VARCHAR(120) NOT NULL UNIQUE,
    status ENUM('tersedia','dipesan','dipinjam','rusak') NOT NULL DEFAULT 'tersedia',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_barang_unit (id_barang, nomor_unit),
    CONSTRAINT fk_barang_unit_barang FOREIGN KEY (id_barang) REFERENCES barang(id_barang)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE barang_unit
    MODIFY status ENUM('tersedia','dipesan','dipinjam','rusak') NOT NULL DEFAULT 'tersedia';

-- Keep barcode snapshots on loan records even if a unit is later removed from stock.
CREATE TABLE IF NOT EXISTS peminjaman_unit (
    id_peminjaman INT NOT NULL,
    id_unit INT NOT NULL,
    kode_barcode VARCHAR(120) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id_peminjaman, id_unit),
    KEY idx_peminjaman_unit_unit (id_unit),
    CONSTRAINT fk_peminjaman_unit_peminjaman FOREIGN KEY (id_peminjaman)
        REFERENCES peminjaman(id_peminjaman) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Unit lama disinkronkan oleh aplikasi saat inventaris atau peminjaman dibuka.

DROP TRIGGER IF EXISTS trg_barang_bi_barcode;
DROP TRIGGER IF EXISTS trg_barang_ai_units;
DROP TRIGGER IF EXISTS trg_pengembalian_ai_log;

DELIMITER //
CREATE TRIGGER trg_barang_bi_barcode
BEFORE INSERT ON barang
FOR EACH ROW
BEGIN
    IF NEW.barcode IS NULL OR TRIM(NEW.barcode) = '' THEN
        SET NEW.barcode = CONCAT(LEFT(NEW.kode_barang, 60), '-', REPLACE(UUID(), '-', ''));
    END IF;
END//

CREATE TRIGGER trg_barang_ai_units
AFTER INSERT ON barang
FOR EACH ROW
BEGIN
    DECLARE unit_number INT DEFAULT 1;

    WHILE unit_number <= NEW.stok DO
        INSERT INTO barang_unit (id_barang,nomor_unit,kode_barcode)
        VALUES (
            NEW.id_barang,
            unit_number,
            CONCAT(NEW.kode_barang, '-', LPAD(unit_number, 4, '0'))
        );
        SET unit_number = unit_number + 1;
    END WHILE;
END//

CREATE TRIGGER trg_pengembalian_ai_log
AFTER INSERT ON pengembalian
FOR EACH ROW
BEGIN
    INSERT INTO log_aktivitas (id_user,aktivitas,keterangan)
    VALUES (
        NEW.id_petugas,
        'Pengembalian',
        CONCAT(
            'Pengembalian peminjaman ID ',
            NEW.id_peminjaman,
            ', terlambat ',
            NEW.hari_terlambat,
            ' hari, denda Rp ',
            NEW.denda
        )
    );
END//
DELIMITER ;

CREATE OR REPLACE VIEW v_laporan_peminjaman AS
SELECT
    p.id_peminjaman,
    p.id_user,
    u.nama_lengkap,
    p.id_barang,
    b.nama_barang,
    b.kode_barang,
    p.jumlah,
    p.tgl_pengajuan,
    p.tgl_pinjam,
    p.tgl_kembali_rencana,
    p.status,
    pg.tgl_kembali,
    pg.kondisi_kembali,
    COALESCE(pg.hari_terlambat, 0) AS hari_terlambat,
    COALESCE(pg.denda, 0) AS denda
FROM peminjaman p
JOIN users u ON u.id_user = p.id_user
JOIN barang b ON b.id_barang = p.id_barang
LEFT JOIN pengembalian pg ON pg.id_peminjaman = p.id_peminjaman;
