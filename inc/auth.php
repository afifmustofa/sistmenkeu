<?php
require_once __DIR__ . '/helpers.php';

/**
 * Peta akses halaman. Superadmin (admin) bisa membuka semua.
 * Pimpinan hanya melihat (dashboard, rekap, laporan, tren, aset) tanpa mengubah data.
 */
const AKSES = [
    'index'          => ['finance', 'pimpinan'],
    'password'       => ['finance', 'pimpinan'],
    'logout'         => ['finance', 'pimpinan'],
    'login'          => ['finance', 'pimpinan'],
    'transaksi'      => ['finance', 'pimpinan'],
    'transaksi_form' => ['finance'],
    'pembayaran'     => ['finance', 'pimpinan'],
    'bayar'          => ['finance', 'pimpinan'],
    'tagihan'        => ['finance'],
    'tagihan_form'   => ['finance'],
    'sikendali'      => ['finance'],
    'siproyek'       => ['finance'],
    'rekap'          => ['finance', 'pimpinan'],
    'laporan_pos'    => ['finance', 'pimpinan'],
    'tren'           => ['finance', 'pimpinan'],
    'anggaran'       => ['finance'],
    'aset'           => ['finance', 'pimpinan'],
    'aset_form'      => ['finance'],
    'pos'            => ['finance'],
    'template'       => ['finance'],
    'lampiran'       => ['finance', 'pimpinan'],
    'gaji'           => ['finance'],
    'impor'          => ['finance'],
    'rab'            => ['finance', 'pimpinan'],
    // Hanya Superadmin: users, pengaturan, log, backup
];

function user(): ?array {
    static $u = false;
    if ($u !== false) return $u;
    $u = empty($_SESSION['uid']) ? null : row('SELECT id, username, nama, role, password_hash, wajib_ganti_pw FROM users WHERE id = ? AND aktif = 1', [$_SESSION['uid']]);
    // password diganti di tempat lain → sesi ini tidak berlaku lagi
    if ($u && isset($_SESSION['pv']) && !hash_equals($_SESSION['pv'], sesi_sidik_password($u['password_hash']))) {
        $_SESSION = []; session_regenerate_id(true);
        $_SESSION['flash'][] = ['Password akun Anda telah diganti. Silakan masuk kembali.', 'warning'];
        $u = null;
    }
    if ($u) { $u['wajib_ganti_pw'] = (int)$u['wajib_ganti_pw'] === 1; unset($u['password_hash']); }
    return $u;
}
function role(): string { return user()['role'] ?? ''; }
function is_role(string ...$roles): bool { return in_array(role(), $roles, true); }
function is_admin(): bool { return role() === 'admin'; }
/** Boleh menambah/mengubah data keuangan? */
function boleh_ubah(): bool { return is_role('admin', 'manager', 'finance'); }
/** Boleh memverifikasi input Finance? */
function is_verifikator(): bool { return is_role('admin', 'manager'); }

function can(string $page): bool {
    $page = basename(explode('?', $page)[0], '.php');
    $r = role();
    if ($r === 'admin') return true;
    $boleh = AKSES[$page] ?? [];
    return in_array($r, $boleh, true) || ($r === 'manager' && in_array('finance', $boleh, true));   // Manager = Finance
}

function require_login(): array {
    $u = user();
    if (!$u) redirect('login.php');
    // password bawaan / direset Superadmin → wajib diganti dulu sebelum memakai sistem
    $hal = basename($_SERVER['SCRIPT_NAME'], '.php');
    if ($u['wajib_ganti_pw'] && !in_array($hal, ['password', 'logout'], true)) {
        flash('Demi keamanan, ganti password Anda terlebih dahulu.', 'warning');
        redirect('password.php');
    }
    if (!can(basename($_SERVER['SCRIPT_NAME'], '.php'))) {
        http_response_code(403);
        $title = 'Tidak ada akses';
        require __DIR__ . '/header.php';
        echo '<div class="card"><div class="card-body text-center py-5"><i class="bi bi-shield-lock" style="font-size:2.2rem;color:var(--muted)"></i>'
           . '<h1 class="h5 mt-2">Halaman ini bukan untuk peran Anda</h1><p class="text-body-secondary mb-3">Anda masuk sebagai <b>' . e(ROLES[$u['role']] ?? $u['role']) . '</b>. Hubungi Superadmin bila perlu akses.</p>'
           . '<a href="index.php" class="btn btn-dark">Kembali ke dashboard</a></div></div>';
        require __DIR__ . '/footer.php';
        exit;
    }
    return $u;
}

/** Tautan ke halaman yang tidak boleh dibuka peran ini dihilangkan (tombol) atau dijadikan teks. */
function saring_tautan(string $html): string {
    if (is_admin() || !user()) return $html;
    return preg_replace_callback('~<a\b([^>]*?)\bhref="([a-z_]+\.php)(?:[?#][^"]*)?"([^>]*)>(.*?)</a>~s', function ($m) {
        if (can($m[2])) return $m[0];
        $attrs = $m[1] . ' ' . $m[3];
        preg_match('~class="([^"]*)"~', $attrs, $c);
        $cls = $c[1] ?? '';
        if (preg_match('~\b(btn|dropdown-item|kpi|side-link)\b~', $cls)) return '';
        return '<span class="' . e($cls) . '">' . $m[4] . '</span>';
    }, $html);
}
