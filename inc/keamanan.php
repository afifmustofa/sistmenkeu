<?php
/**
 * Pengamanan dasar SISMENKEU:
 *  - header keamanan browser (anti-clickjacking, anti-MIME sniffing, CSP, HSTS)
 *  - paksa HTTPS bila APP_URL memakai https://
 *  - sesi: cookie aman, timeout bila tidak aktif, batas umur sesi, terikat ke browser
 *  - pembatasan percobaan login (per IP & per username, disimpan di database)
 *  - aturan password kuat & wajib ganti password bawaan
 */
const SESI_MENIT_DIAM   = 120;   // keluar otomatis bila tidak ada aktivitas selama 2 jam
const SESI_JAM_MAKS     = 12;    // sesi paling lama 12 jam, setelah itu login ulang
const LOGIN_MAKS_USER   = 5;     // gagal 5x untuk satu username → dikunci
const LOGIN_MAKS_IP     = 15;    // gagal 15x dari satu IP (username apa saja) → dikunci
const LOGIN_KUNCI_MENIT = 15;
const PASSWORD_LEMAH = ['admin123', 'password', 'password1', 'password123', '12345678', '123456789', '1234567890', 'qwerty123', 'qwertyuiop',
                        '11111111', '00000000', 'abcd1234', 'admin1234', 'administrator', 'sismenkeu', 'keuangan', 'finance123', 'bismillah'];

function https_aktif(): bool {
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
        || (($_SERVER['SERVER_PORT'] ?? '') === '443');
}

function keamanan_awal(): void {
    if (PHP_SAPI === 'cli') return;
    // Paksa HTTPS bila alamat resmi memakai https (kecuali sedang dibuka dari localhost)
    $host = $_SERVER['HTTP_HOST'] ?? '';
    if (defined('APP_URL') && str_starts_with((string)APP_URL, 'https://') && !https_aktif() && !preg_match('/^(localhost|127\.0\.0\.1)(:\d+)?$/', $host)) {
        header('Location: https://' . $host . ($_SERVER['REQUEST_URI'] ?? '/'), true, 301);
        exit;
    }
    if (!headers_sent()) {
        header('X-Frame-Options: SAMEORIGIN');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=()');
        header('Cross-Origin-Opener-Policy: same-origin');
        header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; font-src 'self' data:; connect-src 'self'; frame-ancestors 'self'; form-action 'self'; base-uri 'self'; object-src 'none'");
        if (https_aktif()) header('Strict-Transport-Security: max-age=31536000');
        header_remove('X-Powered-By');
    }
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.cookie_httponly', '1');
    ini_set('session.gc_maxlifetime', (string)(SESI_JAM_MAKS * 3600));
}

/** Dipanggil setelah session_start(): akhiri sesi yang terlalu lama diam / terlalu tua / pindah browser. */
function sesi_periksa(): void {
    if (empty($_SESSION['uid'])) return;
    $now = time();
    $ua = hash('sha256', $_SERVER['HTTP_USER_AGENT'] ?? '');
    $habis = ($now - ($_SESSION['t_aktif'] ?? $now)) > SESI_MENIT_DIAM * 60
          || ($now - ($_SESSION['t_login'] ?? $now)) > SESI_JAM_MAKS * 3600
          || (isset($_SESSION['ua']) && !hash_equals($_SESSION['ua'], $ua));
    if ($habis) {
        $_SESSION = [];
        session_regenerate_id(true);
        $_SESSION['flash'][] = ['Sesi Anda berakhir karena terlalu lama tidak aktif. Silakan masuk kembali.', 'warning'];
        return;
    }
    $_SESSION['t_aktif'] = $now;
}
/** Tandai sesi baru setelah login berhasil. */
function sesi_mulai(array $u): void {
    session_regenerate_id(true);
    $_SESSION['uid'] = (int)$u['id'];
    $_SESSION['t_login'] = $_SESSION['t_aktif'] = time();
    $_SESSION['ua'] = hash('sha256', $_SERVER['HTTP_USER_AGENT'] ?? '');
    $_SESSION['pv'] = sesi_sidik_password($u['password_hash']);
    $_SESSION['adm'] = $u['role'] === 'admin';
}
/** Sidik password: bila password diganti (di perangkat lain / oleh Superadmin), sesi lama otomatis berakhir. */
function sesi_sidik_password(string $hash): string { return substr(hash('sha256', $hash), 0, 16); }

function ip_klien(): string { return substr((string)($_SERVER['REMOTE_ADDR'] ?? '-'), 0, 45); }

/** Sisa menit kunci login (0 = boleh mencoba). */
function login_terkunci(string $username): int {
    $batas = date('Y-m-d H:i:s', time() - LOGIN_KUNCI_MENIT * 60);
    $nUser = (int)val('SELECT COUNT(*) FROM login_gagal WHERE username = ? AND created_at > ?', [mb_strtolower($username), $batas]);
    $nIp = (int)val('SELECT COUNT(*) FROM login_gagal WHERE ip = ? AND created_at > ?', [ip_klien(), $batas]);
    if ($nUser < LOGIN_MAKS_USER && $nIp < LOGIN_MAKS_IP) return 0;
    $akhir = val('SELECT MAX(created_at) FROM login_gagal WHERE (username = ? OR ip = ?) AND created_at > ?', [mb_strtolower($username), ip_klien(), $batas]);
    return max(1, (int)ceil((strtotime((string)$akhir) + LOGIN_KUNCI_MENIT * 60 - time()) / 60));
}
function login_catat_gagal(string $username): void {
    q('INSERT INTO login_gagal (username, ip, user_agent, created_at) VALUES (?,?,?,?)', [mb_substr(mb_strtolower($username), 0, 60), ip_klien(), mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 200), now()]);
    q('DELETE FROM login_gagal WHERE created_at < ?', [date('Y-m-d H:i:s', time() - 30 * 86400)]);
    q('INSERT INTO log_aktivitas (user_id, aksi, ref_tipe, ref_id, created_at) VALUES (NULL,?,?,NULL,?)', [mb_substr('Login gagal: "' . $username . '" dari IP ' . ip_klien(), 0, 255), 'keamanan', now()]);
}
function login_bersihkan(string $username): void { q('DELETE FROM login_gagal WHERE username = ?', [mb_strtolower($username)]); }

/** Pesan kesalahan bila password tidak memenuhi aturan, atau null bila aman. */
function cek_password(string $pw, string $username = ''): ?string {
    if (strlen($pw) < 8) return 'Password minimal 8 karakter.';
    if (!preg_match('/[A-Za-z]/', $pw) || !preg_match('/\d/', $pw)) return 'Password harus berisi gabungan huruf dan angka.';
    if ($username !== '' && stripos($pw, $username) !== false) return 'Password tidak boleh memuat username.';
    if (in_array(mb_strtolower($pw), PASSWORD_LEMAH, true)) return 'Password terlalu mudah ditebak. Pilih yang lain.';
    return null;
}

/** Daftar pengaturan keamanan yang belum benar (ditampilkan ke Superadmin). */
function keamanan_peringatan(): array {
    $w = [];
    if (!defined('APP_SECRET') || strlen((string)APP_SECRET) < 32 || str_contains((string)APP_SECRET, 'GANTI'))
        $w[] = 'APP_SECRET di config.php masih bawaan / terlalu pendek (minimal 32 karakter acak).';
    if (defined('CRON_KEY') && CRON_KEY !== '' && (strlen((string)CRON_KEY) < 16 || str_contains((string)CRON_KEY, 'GANTI')))
        $w[] = 'CRON_KEY di config.php masih bawaan / terlalu pendek (minimal 16 karakter acak).';
    $host = $_SERVER['HTTP_HOST'] ?? '';
    if (PHP_SAPI !== 'cli' && !https_aktif() && !preg_match('/^(localhost|127\.0\.0\.1)(:\d+)?$/', $host))
        $w[] = 'Sistem dibuka tanpa HTTPS. Aktifkan SSL (cPanel → SSL/TLS Status → Run AutoSSL) dan isi APP_URL dengan https://.';
    if (is_file(dirname(__DIR__) . '/database.sql') || is_file(dirname(__DIR__) . '/data_awal_september_2026.sql'))
        $w[] = 'File instalasi database.sql / data_awal_*.sql masih ada di server. Hapus setelah instalasi selesai.';
    return $w;
}
