-- =====================================================================
--  DATABASE: SISMENKEU – Sistem Manajemen Keuangan
--  Import file ini lewat phpMyAdmin (cPanel) ke database yang sudah dibuat.
--  Login awal: admin / admin123  (SEGERA ganti password setelah login)
--  Sesudah ini (opsional) import data_awal_september_2026.sql untuk data September dari Excel.
--  Tabel tambahan (kas & bank, verifikasi, kendaraan, gaji, notifikasi) dibuat otomatis saat aplikasi pertama dibuka.
-- =====================================================================

SET NAMES utf8mb4;

CREATE TABLE users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(50) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  nama VARCHAR(100) NOT NULL,
  role VARCHAR(20) NOT NULL,                  -- admin | manager | finance | pimpinan
  aktif TINYINT NOT NULL DEFAULT 1,
  created_at DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Pos laporan (blok di sheet MASTER): Dapur, Laundry, Operasional ACBS, kegiatan, dll.
CREATE TABLE pos (
  id INT AUTO_INCREMENT PRIMARY KEY,
  kode VARCHAR(20) NOT NULL UNIQUE,
  nama VARCHAR(150) NOT NULL,
  jenis VARCHAR(20) NOT NULL DEFAULT 'rutin',   -- rutin | kegiatan
  per_siswa VARCHAR(10) NULL,                   -- NULL | hari (biaya/siswa/hari, mis. dapur) | bulan (biaya/siswa/bulan)
  urutan INT NOT NULL DEFAULT 0,
  aktif TINYINT NOT NULL DEFAULT 1,
  catatan TEXT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Akun biaya per pos. grup = judul kelompok (mis. "Biaya Tagihan", "Biaya Transportasi").
CREATE TABLE akun (
  id INT AUTO_INCREMENT PRIMARY KEY,
  pos_id INT NOT NULL,
  grup VARCHAR(150) NULL,
  nama VARCHAR(150) NOT NULL,
  urutan INT NOT NULL DEFAULT 0,
  aktif TINYINT NOT NULL DEFAULT 1,
  INDEX idx_pos (pos_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Transaksi pengeluaran (baris rincian di sheet LM_...)
-- sumber: manual | tagihan (hasil pembagian tagihan bersama) | sk_pengajuan | sk_kas (dari SIKENDALI)
CREATE TABLE transaksi (
  id INT AUTO_INCREMENT PRIMARY KEY,
  no_bukti VARCHAR(40) NOT NULL,
  bulan CHAR(7) NOT NULL,                     -- bulan laporan YYYY-MM
  tanggal DATE NULL,
  pos_id INT NOT NULL,
  akun_id INT NOT NULL,
  subkelompok VARCHAR(100) NULL,              -- mis. Beras / Stok Gudang / Lauk Pauk
  uraian VARCHAR(255) NOT NULL,
  qty DECIMAL(12,2) NULL,
  satuan VARCHAR(30) NULL,
  harga DECIMAL(15,2) NULL,
  persen DECIMAL(6,2) NOT NULL DEFAULT 100,   -- porsi alokasi (mis. 60% dari tagihan gas)
  biaya DECIMAL(15,2) NOT NULL DEFAULT 0,
  pic VARCHAR(100) NULL,                      -- kolom OLEH
  vendor VARCHAR(150) NULL,                   -- toko / vendor / penerima
  keterangan VARCHAR(255) NULL,
  sumber VARCHAR(20) NOT NULL DEFAULT 'manual',
  sumber_ref VARCHAR(40) NULL,                -- kunci data asal SIKENDALI (peng:ID / kas:ID)
  sumber_info VARCHAR(255) NULL,
  tagihan_id INT NULL,
  -- Pembayaran oleh Finance (pengajuan dari SIKENDALI masuk sebagai 'belum', lunas setelah bukti bayar diunggah)
  status_bayar VARCHAR(10) NOT NULL DEFAULT 'dibayar',   -- belum | dibayar
  tgl_bayar DATE NULL,
  metode_bayar VARCHAR(30) NULL,              -- Transfer | Tunai | Kas kecil | Giro/Cek
  nominal_bayar DECIMAL(15,2) NULL,
  rekening_bayar VARCHAR(150) NULL,           -- rekening tujuan / penerima
  catatan_bayar VARCHAR(255) NULL,
  dibayar_oleh INT NULL,
  dibayar_at DATETIME NULL,
  dibuat_oleh INT NULL,
  created_at DATETIME NULL,
  diubah_oleh INT NULL,
  updated_at DATETIME NULL,
  UNIQUE KEY uq_sumber (sumber_ref),
  INDEX idx_bulan_pos (bulan, pos_id),
  INDEX idx_akun (akun_id),
  INDEX idx_tagihan (tagihan_id),
  INDEX idx_bayar (status_bayar)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Tagihan bersama yang dibagi ke beberapa akun (gas, listrik, internet Dapur–Laundry)
CREATE TABLE tagihan (
  id INT AUTO_INCREMENT PRIMARY KEY,
  no_tagihan VARCHAR(40) NOT NULL UNIQUE,
  bulan CHAR(7) NOT NULL,
  tanggal DATE NULL,
  nama VARCHAR(200) NOT NULL,
  qty DECIMAL(12,2) NULL,
  satuan VARCHAR(30) NULL,
  harga DECIMAL(15,2) NULL,
  total DECIMAL(15,2) NOT NULL,
  vendor VARCHAR(150) NULL,
  keterangan VARCHAR(255) NULL,
  dibuat_oleh INT NULL,
  created_at DATETIME NULL,
  INDEX idx_bulan (bulan)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE template_alokasi (
  id INT AUTO_INCREMENT PRIMARY KEY,
  nama VARCHAR(150) NOT NULL,
  aktif TINYINT NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE template_alokasi_item (
  id INT AUTO_INCREMENT PRIMARY KEY,
  template_id INT NOT NULL,
  akun_id INT NOT NULL,
  persen DECIMAL(6,2) NOT NULL,
  INDEX idx_tpl (template_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Anggaran per akun per bulan
CREATE TABLE anggaran (
  id INT AUTO_INCREMENT PRIMARY KEY,
  bulan CHAR(7) NOT NULL,
  akun_id INT NOT NULL,
  nominal DECIMAL(15,2) NOT NULL DEFAULT 0,
  UNIQUE KEY uq_bulan_akun (bulan, akun_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Data per bulan: jumlah siswa (untuk biaya per siswa) dan tutup buku
CREATE TABLE periode (
  bulan CHAR(7) NOT NULL PRIMARY KEY,
  jumlah_siswa INT NULL,
  jumlah_hari INT NULL,
  status VARCHAR(10) NOT NULL DEFAULT 'buka',  -- buka | tutup
  ditutup_oleh INT NULL,
  ditutup_at DATETIME NULL,
  catatan TEXT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Register aset (sheet ASET ALL): satu pembelian bisa berisi beberapa barang, diskon & ongkir
CREATE TABLE aset_beli (
  id INT AUTO_INCREMENT PRIMARY KEY,
  no_bukti VARCHAR(40) NOT NULL UNIQUE,
  tanggal DATE NOT NULL,
  kelompok VARCHAR(80) NOT NULL,              -- Aset Dapur | Aset Laundry | Aset Arroyyan-HYR
  toko VARCHAR(150) NULL,
  pic VARCHAR(100) NULL,
  ongkir DECIMAL(15,2) NOT NULL DEFAULT 0,
  biaya_lain DECIMAL(15,2) NOT NULL DEFAULT 0, -- biaya layanan/admin
  diskon DECIMAL(15,2) NOT NULL DEFAULT 0,
  keterangan VARCHAR(255) NULL,
  dibuat_oleh INT NULL,
  created_at DATETIME NULL,
  INDEX idx_tgl (tanggal)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE aset_item (
  id INT AUTO_INCREMENT PRIMARY KEY,
  beli_id INT NOT NULL,
  nama VARCHAR(200) NOT NULL,
  qty DECIMAL(12,2) NOT NULL DEFAULT 1,
  satuan VARCHAR(30) NULL,
  harga DECIMAL(15,2) NOT NULL DEFAULT 0,
  INDEX idx_beli (beli_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Lampiran nota / bukti (ref_tipe: transaksi | bayar (bukti pembayaran) | tagihan | aset)
CREATE TABLE lampiran (
  id INT AUTO_INCREMENT PRIMARY KEY,
  ref_tipe VARCHAR(20) NOT NULL,
  ref_id INT NOT NULL,
  file_path VARCHAR(255) NOT NULL,
  nama_asli VARCHAR(255) NULL,
  dibuat_oleh INT NULL,
  created_at DATETIME NULL,
  INDEX idx_ref (ref_tipe, ref_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE pengaturan (
  kunci VARCHAR(50) NOT NULL PRIMARY KEY,
  nilai TEXT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE log_aktivitas (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NULL,
  aksi VARCHAR(255) NOT NULL,
  ref_tipe VARCHAR(20) NULL,
  ref_id INT NULL,
  created_at DATETIME NULL,
  INDEX idx_ref (ref_tipe, ref_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------
-- Akun awal (password: admin123)
INSERT INTO users (username, password_hash, nama, role, aktif, created_at) VALUES
('admin', '$2y$10$rtwLc0GAhp6ws1/hAH33YOPYIkgOBcGz.tvHaJ5csbAvN0ZPMyRJq', 'Superadmin', 'admin', 1, '2026-01-01 00:00:00');

-- Struktur pos & akun sesuai sheet MASTER (bisa diubah di menu Pos & Akun)
INSERT INTO pos (id, kode, nama, jenis, per_siswa, urutan, aktif) VALUES
(1, 'DAPUR',   'Dapur',                                   'rutin',    'hari',  1, 1),
(2, 'LAUNDRY', 'Laundry',                                 'rutin',    'bulan', 2, 1),
(3, 'OPS',     'Operasional ACBS',                        'rutin',    NULL,    3, 1),
(4, 'ATRIBUT', 'Operasional Atribut ACBS',                'rutin',    NULL,    4, 1),
(5, 'RAKER',   'Kegiatan Agenda Raker Abah HYR School',   'kegiatan', NULL,    5, 1),
(6, 'MILAD',   'Kegiatan Milad Arroyyan-HYR',             'kegiatan', NULL,    6, 1);

INSERT INTO akun (id, pos_id, grup, nama, urutan) VALUES
(1, 1, NULL, 'Peralatan & Perlengkapan', 1),
(2, 1, NULL, 'Kebutuhan Pokok Dapur', 2),
(3, 1, NULL, 'Kebutuhan Operasional Dapur', 3),
(4, 1, 'Biaya Tagihan', 'Biaya Gaji', 4),
(5, 1, 'Biaya Tagihan', 'Biaya Gas', 5),
(6, 1, 'Biaya Tagihan', 'Biaya Listrik', 6),
(7, 1, 'Biaya Tagihan', 'Biaya Internet', 7),
(8, 2, NULL, 'Peralatan, Perlengkapan & Maintenance', 1),
(9, 2, NULL, 'Operasional', 2),
(10, 2, 'Biaya Tagihan', 'Biaya Gaji', 3),
(11, 2, 'Biaya Tagihan', 'Biaya Gas', 4),
(12, 2, 'Biaya Tagihan', 'Biaya Listrik', 5),
(13, 2, 'Biaya Tagihan', 'Biaya Internet', 6),
(14, 3, NULL, 'Biaya Kesehatan', 1),
(15, 3, 'Biaya Gaji Guru ACBS', 'Guru ACBS', 2),
(16, 3, 'Biaya Gaji Tim Pekerja ACBS', 'Satpam', 3),
(17, 3, 'Biaya Gaji Tim Pekerja ACBS', 'House Keeping', 4),
(18, 3, 'Biaya Gaji Tim Pekerja ACBS', 'Tukang Taman', 5),
(19, 3, 'Biaya Gaji Tim Pekerja ACBS', 'Sarpras', 6),
(20, 3, 'Biaya Gaji Tim Operasional', 'Operasional Kantor B5', 7),
(21, 3, 'Biaya Gaji Tim Operasional', 'Operasional Saghamart', 8),
(22, 3, 'Biaya Tagihan', 'Listrik', 9),
(23, 3, 'Biaya Tagihan', 'Internet', 10),
(24, 3, 'Biaya Tagihan', 'Biaya Lain-lain (Iuran Sampah)', 11),
(25, 3, 'Biaya Operasional Wisma Tamu', 'Listrik', 12),
(26, 3, 'Biaya Operasional Wisma Tamu', 'Internet', 13),
(27, 3, 'Biaya Transportasi', 'Mobil Operasional Kantor', 14),
(28, 3, 'Biaya Transportasi', 'Service Mobil Operasional Kantor', 15),
(29, 3, 'Biaya Transportasi', 'Biaya E-Toll', 16),
(30, 3, 'Biaya Transportasi', 'Steam', 17),
(31, 3, 'Biaya Transportasi', 'Pajak Kendaraan', 18),
(32, 3, NULL, 'Biaya House Keeping, Taman, Masjid, Asrama & Security', 19),
(33, 3, NULL, 'Biaya Operasional Siswa & Guru ACBS', 20),
(34, 3, NULL, 'Biaya Operasional Kantor Arroyyan', 21),
(35, 3, NULL, 'Biaya Lain-lain', 22),
(36, 4, NULL, 'Seragam & Buku Siswa', 1),
(37, 5, NULL, 'Kegiatan Raker', 1),
(38, 6, NULL, 'Biaya Kegiatan', 1);

-- Pembagian tagihan bersama seperti di Excel
INSERT INTO template_alokasi (id, nama) VALUES
(1, 'Gas LPG Dapur 60% – Laundry 40%'),
(2, 'Listrik Dapur 70% – Laundry 30%'),
(3, 'Internet Dapur 70% – Laundry 30%');
INSERT INTO template_alokasi_item (template_id, akun_id, persen) VALUES
(1, 5, 60), (1, 11, 40),
(2, 6, 70), (2, 12, 30),
(3, 7, 70), (3, 13, 30);

-- Data dari SIKENDALI masuk ke akun berikut (bisa diubah di menu Sambungan SIKENDALI)
INSERT INTO pengaturan (kunci, nilai) VALUES
('map_menu_5hari', '2'), ('map_gudang_bulanan', '2'), ('map_beras_bulanan', '2'), ('map_kas_dapur', '2'),
('map_laundry_bulanan', '9'), ('map_kas_laundry', '9'),
('sinkron_otomatis', '1'), ('siswa_default', '497'), ('skema_versi', '2');

-- Total gaji per periode SIGAJI yang disesuaikan dengan Form Pengajuan Dana (menu Tarik Gaji)
CREATE TABLE IF NOT EXISTS gaji_koreksi (
  periode_id INT NOT NULL PRIMARY KEY, total DECIMAL(15,2) NOT NULL, thp DECIMAL(15,2) NULL,
  user_id INT NULL, updated_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
