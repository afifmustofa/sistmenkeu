<?php
// =====================================================================
//  KONFIGURASI SISMENKEU – Sistem Manajemen Keuangan
//  Salin file ini menjadi config.php, lalu isi dengan data database hosting (cPanel) Anda.
//  config.php tidak ikut disimpan di GitHub agar password database tidak bocor.
// =====================================================================

// ---------- Database SISMENKEU ----------
define('DB_HOST', 'localhost');
define('DB_NAME', 'nama_database');        // contoh: cpaneluser_sismenkeu
define('DB_USER', 'user_database');        // contoh: cpaneluser_sismenkeu
define('DB_PASS', 'password_database');

// ---------- Sambungan ke SIKENDALI (hanya membaca) ----------
// Isi dengan database SIKENDALI. Di cPanel, tambahkan user database SISMENKEU ke database SIKENDALI
// (MySQL Databases → Add User To Database) dengan hak SELECT, plus UPDATE pada tabel `po`
// (agar status pembayaran dari SISMENKEU tertulis ke PO di SIKENDALI). Atau pakai user SIKENDALI.
// Kosongkan SK_DB_NAME bila belum ingin disambungkan.
define('SK_DB_HOST', 'localhost');
define('SK_DB_NAME', '');                  // contoh: cpaneluser_sikendali
define('SK_DB_USER', '');
define('SK_DB_PASS', '');
define('SK_URL', 'https://kendali.kelolahyrschools.com/');   // alamat SIKENDALI untuk tautan "lihat di SIKENDALI"

// --- Sambungan ke SIPROYEK (pengajuan dana proyek yang disetujui masuk antrean Pembayaran) ---
// User database SISMENKEU perlu hak: SELECT (semua tabel SIPROYEK), UPDATE pada tabel funds, INSERT pada fund_logs.
// Kosongkan SP_DB_NAME bila belum ingin disambungkan.
define('SP_DB_HOST', 'localhost');
define('SP_DB_NAME', '');                  // contoh: cpaneluser_siproyek
define('SP_DB_USER', '');
define('SP_DB_PASS', '');
define('SP_URL', 'https://siproyek.kelolahyrschools.com/');   // alamat SIPROYEK untuk tautan "lihat di SIPROYEK"

// ---------- Identitas ----------
define('APP_NAME',    'SISMENKEU');
define('APP_TAGLINE', 'Sistem Manajemen Keuangan');
define('APP_COMPANY', 'HYR Leadership Institute');                    // kop laporan & Excel
define('APP_UNIT',    'Arroyyan-HYR Character Boarding School');      // judul laporan bulanan

// Alamat SISMENKEU (untuk tautan bukti bayar yang dikirim ke SIKENDALI & tautan di email)
define('APP_URL',    'https://keuangan.kelolahyrschools.com/');
// Kunci rahasia acak (minimal 32 karakter). Ganti sekali saat instalasi, jangan dibagikan.
define('APP_SECRET', 'GANTI-dengan-kunci-acak-panjang');

// ---------- Sambungan ke Sistem Slip Gaji (hanya membaca) ----------
define('GJ_DB_HOST', 'localhost');
define('GJ_DB_NAME', '');                  // contoh: cpaneluser_slipgaji
define('GJ_DB_USER', '');
define('GJ_DB_PASS', '');

// ---------- Email notifikasi ----------
define('MAIL_FROM',  'noreply@kelolahyrschools.com');   // alamat pengirim (buat di cPanel → Email Accounts)
// ---------- Tugas terjadwal (cron) ----------
define('CRON_KEY',   'GANTI-kunci-cron');      // dipakai di URL cron.php?key=...

define('UPLOAD_DIR',  __DIR__ . '/uploads');
define('MAX_UPLOAD_MB', 5);

date_default_timezone_set('Asia/Jakarta');
