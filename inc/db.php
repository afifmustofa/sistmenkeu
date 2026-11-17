<?php
if (!is_file(__DIR__ . '/../config.php')) {
    http_response_code(500);
    exit('File config.php belum ada. Salin config.example.php menjadi config.php lalu isi data database.');
}
require_once __DIR__ . '/../config.php';
// Isian config.php yang terlewat diberi nilai bawaan agar sistem tidak berhenti (lihat config.example.php)
foreach (['DB_HOST' => 'localhost', 'SK_DB_HOST' => 'localhost', 'SK_DB_NAME' => '', 'SK_DB_USER' => '', 'SK_DB_PASS' => '', 'SK_URL' => '',
          'SP_DB_HOST' => 'localhost', 'SP_DB_NAME' => '', 'SP_DB_USER' => '', 'SP_DB_PASS' => '', 'SP_URL' => '',
          'GJ_DB_HOST' => 'localhost', 'GJ_DB_NAME' => '', 'GJ_DB_USER' => '', 'GJ_DB_PASS' => '',
          'APP_NAME' => 'SISMENKEU', 'APP_TAGLINE' => 'Sistem Manajemen Keuangan', 'APP_COMPANY' => 'HYR Leadership Institute',
          'APP_UNIT' => 'Arroyyan-HYR Character Boarding School', 'APP_URL' => '', 'APP_SECRET' => 'sismenkeu-' . __DIR__,
          'MAIL_FROM' => '', 'CRON_KEY' => '', 'UPLOAD_DIR' => dirname(__DIR__) . '/uploads', 'MAX_UPLOAD_MB' => 5] as $_k => $_v) {
    if (!defined($_k)) define($_k, $_v);
}
unset($_k, $_v);
require_once __DIR__ . '/skema.php';
set_exception_handler('skema_halaman_galat');

function db(): PDO {
    static $pdo = null;
    if ($pdo) return $pdo;
    $pdo = new PDO('mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4', DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    $pdo->exec("SET time_zone = '+07:00'");
    skema_pastikan($pdo);
    return $pdo;
}

function q(string $sql, array $p = []): PDOStatement { $st = db()->prepare($sql); $st->execute($p); return $st; }
function row(string $sql, array $p = []): ?array { $r = q($sql, $p)->fetch(); return $r ?: null; }
function rows(string $sql, array $p = []): array { return q($sql, $p)->fetchAll(); }
function val(string $sql, array $p = []) { $v = q($sql, $p)->fetchColumn(); return $v === false ? null : $v; }

/** Koneksi baca-saja ke database SIKENDALI. null bila belum diatur / gagal. */
function sk_db(): ?PDO {
    static $pdo = false;
    if ($pdo !== false) return $pdo;
    $pdo = null;
    if (SK_DB_NAME === '') return null;
    if (SK_DB_USER === '') { $GLOBALS['sk_galat'] = 'SK_DB_USER (user database untuk SIKENDALI) belum diisi di config.php.'; return null; }
    try {
        $pdo = new PDO('mysql:host=' . SK_DB_HOST . ';dbname=' . SK_DB_NAME . ';charset=utf8mb4', SK_DB_USER, SK_DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_TIMEOUT => 5,
        ]);
    } catch (PDOException $e) {
        $GLOBALS['sk_galat'] = $e->getMessage();
        error_log('[SISMENKEU] Gagal tersambung ke SIKENDALI: ' . $e->getMessage());
        $pdo = null;
    }
    return $pdo;
}
function sk_rows(string $sql, array $p = []): array { $st = sk_db()->prepare($sql); $st->execute($p); return $st->fetchAll(); }

/** Koneksi ke database SIPROYEK. null bila belum diatur / gagal. */
function sp_db(): ?PDO {
    static $pdo = false;
    if ($pdo !== false) return $pdo;
    $pdo = null;
    if (SP_DB_NAME === '') return null;
    if (SP_DB_USER === '') { $GLOBALS['sp_galat'] = 'SP_DB_USER (user database untuk SIPROYEK) belum diisi di config.php.'; return null; }
    try {
        $pdo = new PDO('mysql:host=' . SP_DB_HOST . ';dbname=' . SP_DB_NAME . ';charset=utf8mb4', SP_DB_USER, SP_DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false, PDO::ATTR_TIMEOUT => 5,
        ]);
        $pdo->exec("SET time_zone = '+07:00'");
    } catch (PDOException $e) {
        $GLOBALS['sp_galat'] = $e->getMessage();
        error_log('[SISMENKEU] Gagal tersambung ke SIPROYEK: ' . $e->getMessage());
        $pdo = null;
    }
    return $pdo;
}
function sp_rows(string $sql, array $p = []): array { $st = sp_db()->prepare($sql); $st->execute($p); return $st->fetchAll(); }

/** Koneksi baca-saja ke database Sistem Slip Gaji. */
function gj_aktif(): bool { return defined('GJ_DB_NAME') && GJ_DB_NAME !== ''; }
function gj_db(): ?PDO {
    static $pdo = false;
    if ($pdo !== false) return $pdo;
    $pdo = null;
    if (!gj_aktif()) return null;
    try {
        $pdo = new PDO('mysql:host=' . GJ_DB_HOST . ';dbname=' . GJ_DB_NAME . ';charset=utf8mb4', GJ_DB_USER, GJ_DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false, PDO::ATTR_TIMEOUT => 5,
        ]);
    } catch (PDOException $e) { $GLOBALS['gj_galat'] = $e->getMessage(); error_log('[SISMENKEU] Gagal tersambung ke Slip Gaji: ' . $e->getMessage()); $pdo = null; }
    return $pdo;
}
function gj_rows(string $sql, array $p = []): array { $st = gj_db()->prepare($sql); $st->execute($p); return $st->fetchAll(); }
