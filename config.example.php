<?php
// =====================================================================
//  KONFIGURASI SIKOPS – Sistem Keuangan Operasional
//  Salin file ini menjadi config.php, lalu isi dengan data database hosting (cPanel) Anda.
//  config.php tidak ikut disimpan di GitHub agar password database tidak bocor.
// =====================================================================

// ---------- Database SIKOPS ----------
define('DB_HOST', 'localhost');
define('DB_NAME', 'nama_database');        // contoh: cpaneluser_sikops
define('DB_USER', 'user_database');        // contoh: cpaneluser_sikops
define('DB_PASS', 'password_database');

// ---------- Sambungan ke SIKENDALI (hanya membaca) ----------
// Isi dengan database SIKENDALI. Di cPanel, tambahkan user database SIKOPS ke database SIKENDALI
// (MySQL Databases → Add User To Database) cukup dengan hak SELECT, atau pakai user SIKENDALI.
// Kosongkan SK_DB_NAME bila belum ingin disambungkan.
define('SK_DB_HOST', 'localhost');
define('SK_DB_NAME', '');                  // contoh: cpaneluser_sikendali
define('SK_DB_USER', '');
define('SK_DB_PASS', '');
define('SK_URL', 'https://kendali.kelolahyrschools.com/');   // alamat SIKENDALI untuk tautan "lihat di SIKENDALI"

// ---------- Identitas ----------
define('APP_NAME',    'SIKOPS');
define('APP_TAGLINE', 'Sistem Keuangan Operasional');
define('APP_COMPANY', 'HYR Leadership Institute');                    // kop laporan & Excel
define('APP_UNIT',    'Arroyyan-HYR Character Boarding School');      // judul laporan bulanan

define('UPLOAD_DIR',  __DIR__ . '/uploads');
define('MAX_UPLOAD_MB', 5);

date_default_timezone_set('Asia/Jakarta');
