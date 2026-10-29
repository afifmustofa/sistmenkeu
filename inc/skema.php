<?php
// Pembaruan struktur database otomatis (pola sama dengan SIKENDALI).
// Setiap update yang menambah kolom/tabel dicatat di SKEMA_LANGKAH; saat aplikasi dibuka, langkah yang
// belum dijalankan diterapkan sendiri. Versi tersimpan di pengaturan (kunci 'skema_versi').

const SKEMA_VERSI = 9;
const SKEMA_LANGKAH = [
    2 => [   // Antrean pembayaran: pengajuan SIKENDALI dibayar Finance + bukti bayar
        'kolom' => [
            ['transaksi', 'status_bayar', "VARCHAR(10) NOT NULL DEFAULT 'dibayar'"],
            ['transaksi', 'tgl_bayar', 'DATE NULL'],
            ['transaksi', 'metode_bayar', 'VARCHAR(30) NULL'],
            ['transaksi', 'nominal_bayar', 'DECIMAL(15,2) NULL'],
            ['transaksi', 'rekening_bayar', 'VARCHAR(150) NULL'],
            ['transaksi', 'catatan_bayar', 'VARCHAR(255) NULL'],
            ['transaksi', 'dibayar_oleh', 'INT NULL'],
            ['transaksi', 'dibayar_at', 'DATETIME NULL'],
        ],
        'data' => [
            "UPDATE transaksi SET status_bayar = 'belum' WHERE sumber = 'sk_pengajuan' AND dibayar_at IS NULL",
            "UPDATE transaksi SET metode_bayar = 'Kas kecil', tgl_bayar = tanggal, nominal_bayar = biaya WHERE sumber = 'sk_kas' AND tgl_bayar IS NULL",
        ],
    ],
    3 => [   // Kas & bank, verifikasi Manager, riwayat perubahan, gaji, notifikasi, tulis balik SIKENDALI
        'tabel' => [
            "CREATE TABLE IF NOT EXISTS rekening (
               id INT AUTO_INCREMENT PRIMARY KEY, nama VARCHAR(100) NOT NULL, jenis VARCHAR(10) NOT NULL DEFAULT 'bank',
               bank VARCHAR(60) NULL, no_rekening VARCHAR(40) NULL, atas_nama VARCHAR(120) NULL,
               saldo_awal DECIMAL(15,2) NOT NULL DEFAULT 0, tgl_saldo_awal DATE NOT NULL, urutan INT NOT NULL DEFAULT 0, aktif TINYINT NOT NULL DEFAULT 1
             ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
            "CREATE TABLE IF NOT EXISTS kas_mutasi (
               id INT AUTO_INCREMENT PRIMARY KEY, no_bukti VARCHAR(40) NOT NULL, jenis VARCHAR(10) NOT NULL,
               tanggal DATE NOT NULL, rekening_id INT NOT NULL, ke_rekening_id INT NULL,
               sumber VARCHAR(150) NULL, uraian VARCHAR(255) NOT NULL, nominal DECIMAL(15,2) NOT NULL,
               dibuat_oleh INT NULL, created_at DATETIME NULL,
               INDEX idx_rek (rekening_id, tanggal), INDEX idx_ke (ke_rekening_id, tanggal)
             ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
            "CREATE TABLE IF NOT EXISTS saldo_bank (
               rekening_id INT NOT NULL, bulan CHAR(7) NOT NULL, saldo DECIMAL(15,2) NOT NULL, catatan VARCHAR(255) NULL,
               dicatat_oleh INT NULL, dicatat_at DATETIME NULL, PRIMARY KEY (rekening_id, bulan)
             ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
            "CREATE TABLE IF NOT EXISTS transaksi_riwayat (
               id INT AUTO_INCREMENT PRIMARY KEY, transaksi_id INT NOT NULL, aksi VARCHAR(30) NOT NULL,
               data_lama TEXT NULL, data_baru TEXT NULL, user_id INT NULL, created_at DATETIME NULL, INDEX idx_trx (transaksi_id)
             ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
            "CREATE TABLE IF NOT EXISTS gaji_map (
               id INT AUTO_INCREMENT PRIMARY KEY, perusahaan_id INT NOT NULL, departemen VARCHAR(100) NOT NULL DEFAULT '', akun_id INT NULL,
               UNIQUE KEY uq_map (perusahaan_id, departemen)
             ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
            "CREATE TABLE IF NOT EXISTS notifikasi_log (
               id INT AUTO_INCREMENT PRIMARY KEY, kunci VARCHAR(120) NOT NULL, tujuan VARCHAR(255) NOT NULL, subjek VARCHAR(255) NOT NULL,
               status VARCHAR(10) NOT NULL, created_at DATETIME NULL, INDEX idx_kunci (kunci)
             ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        ],
        'kolom' => [
            ['users', 'email', 'VARCHAR(150) NULL'],
            ['transaksi', 'rekening_id', 'INT NULL'],
            ['transaksi', 'status_verif', "VARCHAR(10) NOT NULL DEFAULT 'ok'"],
            ['transaksi', 'verif_oleh', 'INT NULL'],
            ['transaksi', 'verif_at', 'DATETIME NULL'],
            ['transaksi', 'verif_catatan', 'VARCHAR(255) NULL'],
            ['transaksi', 'sk_tulis', 'VARCHAR(10) NULL'],
            ['transaksi', 'sk_tulis_pesan', 'VARCHAR(255) NULL'],
            ['tagihan', 'rekening_id', 'INT NULL'],
        ],
        'data' => [
            "INSERT IGNORE INTO pengaturan (kunci, nilai) VALUES ('wajib_verifikasi', '1'), ('bayar_tulis_sikendali', '1'), ('notif_email', '1')",
        ],
    ],
    4 => [   // Impor data lama dari Excel (file MASTER atau template)
        'tabel' => [
            "CREATE TABLE IF NOT EXISTS impor_batch (
               id INT AUTO_INCREMENT PRIMARY KEY, nama_file VARCHAR(200) NOT NULL, jenis VARCHAR(10) NOT NULL, bulan VARCHAR(120) NOT NULL,
               n INT NOT NULL DEFAULT 0, total DECIMAL(15,2) NOT NULL DEFAULT 0, status VARCHAR(10) NOT NULL DEFAULT 'aktif',
               dibuat_oleh INT NULL, created_at DATETIME NULL, dibatalkan_oleh INT NULL, dibatalkan_at DATETIME NULL
             ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
            "CREATE TABLE IF NOT EXISTS impor_peta (
               kunci VARCHAR(191) NOT NULL PRIMARY KEY, akun_id INT NOT NULL, diubah_at DATETIME NULL
             ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        ],
        'data' => [   // pemetaan awal untuk susunan file MASTER (bagian transportasi berisi beberapa akun)
            "INSERT IGNORE INTO impor_peta (kunci, akun_id, diubah_at) SELECT 'L:lm operasional arroyyan hyr|biaya maintenance etoll transportasi', id, NOW() FROM akun WHERE grup = 'Biaya Transportasi' AND nama = 'Mobil Operasional Kantor' LIMIT 1",
            "INSERT IGNORE INTO impor_peta (kunci, akun_id, diubah_at) SELECT 'U:lm operasional arroyyan hyr|biaya transportasi periode', id, NOW() FROM akun WHERE grup = 'Biaya Transportasi' AND nama = 'Mobil Operasional Kantor' LIMIT 1",
            "INSERT IGNORE INTO impor_peta (kunci, akun_id, diubah_at) SELECT 'U:lm operasional arroyyan hyr|biaya etoll periode', id, NOW() FROM akun WHERE grup = 'Biaya Transportasi' AND nama = 'Biaya E-Toll' LIMIT 1",
            "INSERT IGNORE INTO impor_peta (kunci, akun_id, diubah_at) SELECT 'U:lm operasional arroyyan hyr|biaya steam periode', id, NOW() FROM akun WHERE grup = 'Biaya Transportasi' AND nama = 'Steam' LIMIT 1",
            "INSERT IGNORE INTO impor_peta (kunci, akun_id, diubah_at) SELECT 'U:lm operasional arroyyan hyr|biaya service mobil periode', id, NOW() FROM akun WHERE grup = 'Biaya Transportasi' AND nama = 'Service Mobil Operasional Kantor' LIMIT 1",
            "INSERT IGNORE INTO impor_peta (kunci, akun_id, diubah_at) SELECT 'U:lm operasional arroyyan hyr|biaya pembayaran pajak kendaraan', id, NOW() FROM akun WHERE grup = 'Biaya Transportasi' AND nama = 'Pajak Kendaraan' LIMIT 1",
        ],
    ],
    5 => [   // Menu Verifikasi serta Kas & Bank dihapus: semua pengeluaran dianggap final
        'data' => [
            "UPDATE transaksi SET status_verif = 'ok', verif_catatan = NULL WHERE status_verif <> 'ok'",
            "REPLACE INTO pengaturan (kunci, nilai) VALUES ('wajib_verifikasi', '0')",
        ],
    ],
    6 => [   // Pengamanan: catatan login gagal (pembatasan percobaan) & wajib ganti password
        'tabel' => [
            "CREATE TABLE IF NOT EXISTS login_gagal (
               id INT AUTO_INCREMENT PRIMARY KEY, username VARCHAR(60) NOT NULL, ip VARCHAR(45) NOT NULL, user_agent VARCHAR(200) NULL,
               created_at DATETIME NOT NULL, INDEX idx_user (username, created_at), INDEX idx_ip (ip, created_at)
             ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        ],
        'kolom' => [
            ['users', 'wajib_ganti_pw', 'TINYINT NOT NULL DEFAULT 0'],
        ],
    ],
    7 => [   // Tarik Gaji: total per perusahaan disesuaikan dengan Form Pengajuan Dana SIGAJI (diisi Finance)
        'tabel' => [
            "CREATE TABLE IF NOT EXISTS gaji_koreksi (
               periode_id INT NOT NULL PRIMARY KEY, total DECIMAL(15,2) NOT NULL, thp DECIMAL(15,2) NULL,
               user_id INT NULL, updated_at DATETIME NOT NULL
             ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        ],
    ],
    8 => [   // RAB (rencana anggaran biaya) per pos dari file Excel + realisasi per item
        'tabel' => [
            "CREATE TABLE IF NOT EXISTS rab (
               id INT AUTO_INCREMENT PRIMARY KEY, pos_id INT NOT NULL UNIQUE, nama_file VARCHAR(200) NULL, file_path VARCHAR(255) NULL,
               total DECIMAL(15,2) NOT NULL DEFAULT 0, catatan VARCHAR(255) NULL, dibuat_oleh INT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NULL
             ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
            "CREATE TABLE IF NOT EXISTS rab_item (
               id INT AUTO_INCREMENT PRIMARY KEY, rab_id INT NOT NULL, urutan INT NOT NULL DEFAULT 0, kelompok VARCHAR(150) NULL,
               uraian VARCHAR(255) NOT NULL, qty DECIMAL(15,2) NULL, satuan VARCHAR(30) NULL, harga DECIMAL(15,2) NULL, jumlah DECIMAL(15,2) NOT NULL DEFAULT 0,
               INDEX idx_rab (rab_id)
             ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        ],
        'kolom' => [
            ['transaksi', 'rab_item_id', 'INT NULL'],
        ],
    ],
    9 => [   // Tarik Gaji dirinci per departemen: catatan departemen tiap karyawan saat periode final ditarik
        'tabel' => [
            "CREATE TABLE IF NOT EXISTS gaji_dept_kunci (
               periode_id INT NOT NULL, karyawan_id INT NOT NULL, departemen VARCHAR(100) NOT NULL DEFAULT '',
               created_at DATETIME NULL, PRIMARY KEY (periode_id, karyawan_id)
             ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        ],
    ],
];

function skema_ada_kolom(PDO $pdo, string $tabel, string $kolom): bool {
    return (bool)$pdo->query("SHOW COLUMNS FROM `$tabel` LIKE " . $pdo->quote($kolom))->fetch();
}

function skema_pastikan(PDO $pdo): void {
    try {
        $v = (int)$pdo->query("SELECT nilai FROM pengaturan WHERE kunci = 'skema_versi'")->fetchColumn();
    } catch (PDOException $e) { return; }
    if ($v >= SKEMA_VERSI) return;
    foreach (SKEMA_LANGKAH as $n => $l) {
        if ($n <= $v) continue;
        foreach ($l['tabel'] ?? [] as $sql) $pdo->exec($sql);
        foreach ($l['kolom'] ?? [] as [$t, $k, $def]) if (!skema_ada_kolom($pdo, $t, $k)) $pdo->exec("ALTER TABLE $t ADD COLUMN $k $def");
        foreach ($l['data'] ?? [] as $sql) $pdo->exec($sql);
        $pdo->prepare("REPLACE INTO pengaturan (kunci, nilai) VALUES ('skema_versi', ?)")->execute([(string)$n]);
    }
}

/** Halaman galat yang jelas (bukan layar kosong). */
function skema_halaman_galat(Throwable $e): void {
    error_log('[SISMENKEU] ' . $e);
    while (ob_get_level()) ob_end_clean();
    if (!headers_sent()) { http_response_code(500); header('Content-Type: text/html; charset=utf-8'); }
    $asli = preg_replace('/ in \/.*$/s', '', $e->getMessage());
    $kode = strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));
    error_log('[SISMENKEU] kode ' . $kode . ': ' . $asli);
    // Detail teknis (nama user database, struktur tabel, dll.) hanya untuk Superadmin / mode debug
    $boleh = getenv('SISMENKEU_DEBUG') || (session_status() === PHP_SESSION_ACTIVE && !empty($_SESSION['adm']));
    if ($boleh) $pesan = $asli . (getenv('SISMENKEU_DEBUG') ? ' @ ' . $e->getFile() . ':' . $e->getLine() : '');
    elseif (preg_match('/\[1045\]|Access denied for user/i', $asli)) $pesan = 'Tidak bisa masuk ke database: username/password database di config.php tidak cocok.';
    elseif (preg_match('/\[1044\]/', $asli)) $pesan = 'User database belum diberi izin ke database ini (cPanel → MySQL Databases → Add User To Database).';
    elseif (preg_match('/\[1049\]|Unknown database/i', $asli)) $pesan = 'Nama database di config.php tidak ditemukan.';
    elseif (preg_match('/\[2002\]|\[2006\]|Connection refused|gone away/i', $asli)) $pesan = 'Server database tidak dapat dihubungi. Coba lagi beberapa saat.';
    else $pesan = 'Kode kendala ' . $kode . '. Detail tercatat di log server (cPanel → Errors).';
    $struktur = preg_match('/Unknown column|doesn\'t exist|Base table or view not found/i', $asli);
    echo '<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Terjadi kendala</title>'
       . '<style>body{font-family:system-ui,sans-serif;background:#eef1f5;color:#1b1d1c;margin:0;padding:24px}main{max-width:620px;margin:8vh auto;background:#fff;border-radius:16px;padding:28px}'
       . 'h1{font-size:1.3rem;margin:0 0 8px}p{line-height:1.5}code{display:block;background:#f4f5f7;border-radius:8px;padding:10px;font-size:.85rem;white-space:pre-wrap;word-break:break-word}a{color:#1d5fae}</style></head><body><main>'
       . '<h1>Sistem sedang mengalami kendala</h1>'
       . ($struktur
           ? '<p>Struktur database belum sesuai dengan versi aplikasi. Pastikan <b>database.sql</b> sudah diimpor dan user database punya izin <b>ALTER</b>.</p>'
           : '<p>Terjadi kesalahan saat membuka halaman ini. Coba muat ulang. Bila masih terjadi, sampaikan pesan di bawah ke Superadmin.</p>')
       . '<p><b>Pesan teknis:</b></p><code>' . htmlspecialchars($pesan) . '</code>'
       . '<p><a href="index.php">Kembali ke dashboard</a></p></main></body></html>';
    exit;
}
