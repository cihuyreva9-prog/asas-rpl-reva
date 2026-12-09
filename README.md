<h1 align="center">🌿 PINJAMIN</h1>
<p align="center"><strong>Sistem Peminjaman Barang</strong></p>
<p align="center">Kelola inventaris, peminjaman, barcode, pengembalian, denda, dan laporan dalam satu aplikasi.</p>

---

## ✨ Tentang PINJAMIN

PINJAMIN adalah aplikasi web peminjaman barang yang dibuat menggunakan **PHP native** dan **MySQL/MariaDB**. Aplikasi menyediakan alur dari pengelolaan barang hingga pencatatan pengembalian, dengan hak akses terpisah untuk admin, petugas, dan peminjam.

## 📚 Daftar isi

- [Fitur](#fitur)
- [Role dan hak akses](#role-dan-hak-akses)
- [Alur penggunaan](#alur-penggunaan)
- [Aturan peminjaman dan denda](#aturan-peminjaman-dan-denda)
- [Persyaratan dan instalasi](#persyaratan-dan-instalasi)
- [Login dan akun](#login-dan-akun)
- [Konfigurasi database](#konfigurasi-database)
- [Backup database](#backup-database)
- [Laporan dan PDF](#laporan-dan-pdf)
- [Cetak barcode](#cetak-barcode)
- [Struktur proyek](#struktur-proyek)
- [Pemecahan masalah](#pemecahan-masalah)

<a id="fitur"></a>
## 🚀 Fitur

- **Akses berbasis role** — halaman dan tindakan dibatasi sesuai peran pengguna.
- **Manajemen inventaris** — kelola data barang, stok, kategori, dan foto katalog.
- **Peminjaman** — peminjam dapat mengajukan dan memantau peminjamannya.
- **Batas pengajuan** — maksimal **3 pengajuan aktif** per peminjam. Pengajuan aktif adalah yang menunggu atau disetujui; status ditolak atau dikembalikan tidak dihitung.
- **Barcode per unit** — barcode dibuat otomatis oleh trigger database untuk barang baru. Barcode unit dicadangkan saat diajukan, dilepas jika ditolak, dan tersedia kembali setelah barang dikembalikan.
- **Cetak barcode** — cetak label Code128 untuk barang tertentu atau semua unit yang tersedia.
- **Pengembalian dan denda** — hitung denda berdasarkan keterlambatan dan tarif harian; pengembalian juga dicatat di log aktivitas.
- **Laporan** — ringkasan status, jumlah barang, denda, keterlambatan, kondisi pengembalian, serta rincian transaksi. Data laporan menggunakan view `v_laporan_peminjaman` dan dapat dicetak atau disimpan sebagai PDF melalui dialog cetak browser.
- **Backup database** — admin dapat mengunduh backup database `.sql` dari menu **Unduh Backup SQL**.
- **Struk transaksi** — tersedia untuk melihat dan mencetak detail peminjaman.

<a id="role-dan-hak-akses"></a>
## 👥 Role dan hak akses

| Role | Hak akses utama |
| --- | --- |
| **Admin** | Dashboard, inventaris, kategori, barcode, laporan, pengguna, pengaturan denda, dan backup database. |
| **Petugas** | Dashboard, inventaris, kategori, barcode, laporan, peminjaman, dan pengembalian. |
| **Peminjam** | Dashboard pribadi, katalog, pengajuan, status barcode, dan struk milik sendiri. |

Role lama `siswa` tetap dikenali sebagai peminjam.

<a id="alur-penggunaan"></a>
## 🔄 Alur penggunaan

### 1. Siapkan inventaris

Admin atau petugas menambahkan kategori dan barang beserta stoknya. Saat barang baru disimpan, trigger database mengisi kolom barcode barang dan membuat barcode untuk setiap unit sesuai stok. Barcode visual menggunakan format **Code128**.

### 2. Ajukan peminjaman

Peminjam masuk melalui halaman login peminjam, lalu membuat pengajuan dengan memilih barang, jumlah, dan tanggal. Barcode unit yang tersedia akan dicadangkan untuk pengajuan tersebut. Satu peminjam dapat mempunyai paling banyak tiga pengajuan berstatus **menunggu** atau **disetujui**; batas ini menghitung jumlah pengajuan, bukan jumlah unit.

### 3. Proses pengajuan

Petugas dapat menyetujui atau menolak pengajuan yang menunggu. Pengajuan yang disetujui mengurangi stok dan mengubah unit barcode menjadi dipinjam. Jika ditolak, unit barcode kembali tersedia dan pengajuan tidak lagi masuk hitungan batas aktif.

### 4. Catat pengembalian

Petugas mencatat tanggal kembali dan kondisi barang. Aplikasi menghitung hari keterlambatan dari tanggal rencana kembali, menghitung denda sesuai tarif yang berlaku, memperbarui stok, dan mengembalikan barcode unit ke status tersedia. Pengembalian juga dicatat di `log_aktivitas`.

### 5. Tinjau laporan dan cetak dokumen

Admin atau petugas dapat melihat ringkasan serta rincian seluruh transaksi. Gunakan tombol cetak pada laporan atau barcode; untuk membuat PDF, pilih **Simpan sebagai PDF** pada dialog cetak browser. Struk peminjaman juga tersedia untuk dilihat dan dicetak.

<a id="aturan-peminjaman-dan-denda"></a>
## 📏 Aturan peminjaman dan denda

- Batas tiga pengajuan berlaku untuk status `menunggu` dan `disetujui`.
- Pengajuan yang `ditolak` tidak memakai jatah aktif.
- Peminjaman berstatus `dikembalikan` tidak memakai jatah aktif lagi.
- Denda hanya dihitung ketika pengembalian dicatat. Rumusnya adalah **jumlah hari terlambat × tarif denda harian**.
- Admin dapat mengatur tarif denda per hari melalui menu **Pengaturan**. Nilai awal aplikasi adalah **Rp 5.000 per hari** jika belum ada pengaturan tersimpan.
- Penghapusan catatan pengembalian membatalkan pengembalian dan mengembalikan status pinjaman ke disetujui; tindakan ini juga memeriksa ketersediaan stok dan barcode.

<a id="persyaratan-dan-instalasi"></a>
## 🧰 Persyaratan

- PHP **8.1+** dengan ekstensi **PDO MySQL**.
- MySQL atau MariaDB.
- Apache, misalnya melalui XAMPP.
- `mysqldump` untuk fitur unduh backup.
- Koneksi internet saat halaman barcode dimuat, karena pustaka JsBarcode diambil dari CDN.

## ⚡ Instalasi lokal dengan XAMPP

1. Letakkan folder proyek di direktori web, misalnya `C:\xampp\htdocs\peminjaman-reva`.
2. Jalankan **Apache** dan **MySQL** dari XAMPP.
3. Buat database bernama `db_peminjaman_barang`.
4. Impor **schema dasar aplikasi** ke database tersebut.
5. Jalankan [database/multi_role_barcode.sql](database/multi_role_barcode.sql) melalui phpMyAdmin atau klien MySQL. Skrip ini menyiapkan tabel unit barcode, trigger barcode dan log pengembalian, serta view laporan.
6. Buka `http://localhost/peminjaman-reva/`.

> **Penting:** repositori ini belum menyertakan schema dasar atau data seed aplikasi. Skrip `database/multi_role_barcode.sql` adalah migrasi tambahan, bukan pengganti schema dasar. Pastikan schema dasar tersedia sebelum menjalankan migrasi.

### Isi migrasi database

Migrasi menyiapkan tabel `barang_unit` dan `peminjaman_unit`, memperbarui nilai role/status yang dipakai aplikasi, serta membuat:

- Trigger `trg_barang_bi_barcode` untuk mengisi barcode barang baru jika barcode belum diberikan.
- Trigger `trg_barang_ai_units` untuk membuat barcode unit sesuai stok barang baru.
- Trigger `trg_pengembalian_ai_log` untuk mencatat pengembalian pada log aktivitas.
- View `v_laporan_peminjaman` sebagai sumber data laporan.

Skrip dapat dijalankan kembali untuk memperbarui definisi trigger dan view. Jalankan menggunakan akun database yang memiliki izin mengubah tabel, membuat trigger, dan membuat view.

<a id="login-dan-akun"></a>
## 🔐 Login dan akun

- Admin: `http://localhost/peminjaman-reva/auth/login-admin.php`
- Petugas: `http://localhost/peminjaman-reva/auth/login-petugas.php`
- Peminjam: `http://localhost/peminjaman-reva/auth/login-peminjam.php`

Tidak ada akun default atau kredensial demo. Siapkan akun admin di database awal; admin dapat mengelola akun petugas dan peminjam melalui menu **Pengguna**.

### Panduan singkat per role

**Admin**

1. Masuk dari halaman login admin.
2. Buat akun petugas dan peminjam melalui menu **Pengguna**.
3. Kelola barang, kategori, dan tarif denda.
4. Gunakan **Laporan** untuk melihat ringkasan, atau **Unduh Backup SQL** untuk mengambil salinan database.

**Petugas**

1. Masuk dari halaman login petugas.
2. Periksa dan proses pengajuan peminjaman.
3. Catat pengembalian setelah barang diterima.
4. Cetak barcode barang yang tersedia dan tinjau laporan.

**Peminjam**

1. Masuk menggunakan akun peminjam yang dibuat admin untuk membuka dashboard pribadi.
2. Pilih barang yang tersedia dan kirim pengajuan.
3. Pantau status, barcode unit yang dicadangkan, dan struk peminjaman.

<a id="konfigurasi-database"></a>
## ⚙️ Konfigurasi database

Pengaturan koneksi berada di [config/database.php](config/database.php). Nilai bawaan:

| Variabel lingkungan | Nilai bawaan |
| --- | --- |
| `DB_HOST` | `127.0.0.1` |
| `DB_NAME` | `db_peminjaman_barang` |
| `DB_USER` | `root` |
| `DB_PASS` | Kosong |

Jika konfigurasi database berbeda, atur variabel lingkungan tersebut pada PHP/Apache. Koneksi menggunakan PDO dan `utf8mb4`.

<a id="backup-database"></a>
### Backup database

Menu **Unduh Backup SQL** hanya tersedia untuk admin. Fitur ini memakai `mysqldump`, termasuk struktur, data, view, dan trigger database.

- Pada XAMPP, aplikasi mencari `mysqldump.exe` di folder instalasi XAMPP.
- Jika executable berada di lokasi lain, atur variabel lingkungan `MYSQLDUMP_PATH` ke path lengkapnya.
- Pastikan akun database memiliki izin yang dibutuhkan oleh `mysqldump`.

File backup berisi data aplikasi, termasuk data akun dan transaksi. Simpan file tersebut di lokasi yang aman dan jangan letakkan di direktori publik. Untuk pemulihan, impor file `.sql` melalui phpMyAdmin atau klien MySQL ke database tujuan. **Pastikan database tujuan benar:** file dump dapat berisi perintah untuk membuat ulang tabel sehingga mengimpor ke database aktif dapat mengganti data yang sudah ada.

<a id="laporan-dan-pdf"></a>
### Laporan dan PDF

Laporan menggunakan view database `v_laporan_peminjaman`. Isinya mencakup ringkasan transaksi per status, total unit dan peminjam, pengembalian, denda, keterlambatan, kondisi barang saat kembali, barang populer, serta rincian peminjaman. Tombol **Cetak / Simpan PDF** membuka dialog cetak browser; pilih ukuran kertas dan **Simpan sebagai PDF** sesuai kebutuhan.

<a id="cetak-barcode"></a>
### Cetak barcode

Halaman **Cetak Barcode** menampilkan barcode unit yang sedang tersedia. Unit yang dipesan atau dipinjam tidak dicetak agar barcode tidak digunakan untuk barang yang sedang tidak tersedia. Daftar barcode dapat dibatasi untuk satu barang melalui parameter `id_barang`, atau menampilkan seluruh unit tersedia tanpa parameter tersebut. Pustaka JsBarcode diambil dari CDN, jadi koneksi internet diperlukan saat halaman dimuat.

<a id="struktur-proyek"></a>
## 🗂️ Struktur proyek

```text
admin/       Halaman aplikasi, laporan, barcode, dan backup
assets/      CSS, JavaScript, dan aset gambar
auth/        Login dan logout
config/      Koneksi database
database/    Migrasi database
includes/    Autentikasi, fungsi umum, header, dan navigasi
uploads/     Foto barang dan penyimpanan sesi
```

Foto barang menerima format **JPG**, **PNG**, atau **WEBP**, dengan ukuran maksimal **3 MB**.

<a id="pemecahan-masalah"></a>
## 🧩 Pemecahan masalah

| Masalah | Hal yang perlu diperiksa |
| --- | --- |
| Tidak dapat terhubung ke database | Pastikan MySQL aktif, database sudah dibuat, schema dasar sudah diimpor, dan nilai `DB_HOST`, `DB_NAME`, `DB_USER`, serta `DB_PASS` sesuai. |
| Halaman menampilkan akses ditolak | Masuk menggunakan role yang sesuai. Hak akses diperiksa di server, bukan hanya melalui menu. |
| Barcode tidak muncul atau tidak tergambar | Pastikan migrasi terbaru sudah dijalankan, stok barang lebih dari nol, dan browser memiliki koneksi internet untuk memuat JsBarcode. |
| Unduhan backup gagal | Pastikan `mysqldump.exe` tersedia, `MYSQLDUMP_PATH` benar jika lokasinya khusus, dan akun database memiliki izin yang diperlukan. Periksa log PHP/Apache untuk detail kesalahan. |
| Foto barang gagal diunggah | Gunakan JPG, PNG, atau WEBP dengan ukuran maksimal 3 MB, serta pastikan folder `uploads/barang` dapat ditulis oleh web server. |

## 🔒 Catatan keamanan

- Ganti konfigurasi default database sebelum aplikasi digunakan di lingkungan publik.
- Gunakan akun database dengan hak minimum yang diperlukan; jangan gunakan akun root untuk server produksi.
- Batasi akses menu backup kepada admin dan simpan hasil backup secara aman karena file berisi data aplikasi.
- Jangan membagikan kredensial, file backup, atau data pengguna di repositori publik.

---

<p align="center"><em>PINJAMIN — peminjaman barang lebih teratur, stok lebih mudah dipantau.</em></p>
