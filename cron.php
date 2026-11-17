<?php
/**
 * Tugas terjadwal harian. Pasang di cPanel → Cron Jobs (sekali sehari, mis. jam 06:00):
 *   php /home/USERCPANEL/keuangan.kelolahyrschools.com/cron.php
 * atau, bila PHP CLI tidak tersedia:
 *   wget -q -O /dev/null "https://keuangan.kelolahyrschools.com/cron.php?key=CRON_KEY"
 * Isi: tarik SIKENDALI (2 bulan lalu s.d. bulan depan), kirim ulang status bayar yang gagal,
 * tarik gaji periode final bulan ini & lalu, backup database, email ringkasan harian.
 */
require_once __DIR__ . '/inc/helpers.php';
require_once __DIR__ . '/inc/backup.php';
$cli = PHP_SAPI === 'cli';
if (!$cli && (!defined('CRON_KEY') || !CRON_KEY || !hash_equals(CRON_KEY, (string)($_GET['key'] ?? '')))) { http_response_code(403); exit('Kunci cron salah.'); }
header('Content-Type: text/plain; charset=utf-8');
$log = [];
$jalan = function (string $nama, callable $f) use (&$log) {
    try { $log[] = "$nama: " . $f(); } catch (Throwable $e) { $log[] = "$nama: GAGAL – " . $e->getMessage(); error_log('[SISMENKEU cron] ' . $nama . ': ' . $e->getMessage()); }
};
$jalan('SIKENDALI', function () {
    if (!sk_aktif() || !sk_db()) return 'tidak disambungkan';
    $u = sk_tulis_ulang(); $t = [];
    for ($i = -2; $i <= 1; $i++) { $b = bulan_geser(date('Y-m'), $i); if (bulan_tutup($b)) continue; $n = sk_terapkan($b); $t[] = "$b +{$n['baru']}/~{$n['ubah']}"; }
    return implode(', ', $t) . " · kirim ulang status $u";
});
$jalan('SIPROYEK', function () {
    if (!sp_aktif() || !sp_db()) return 'tidak disambungkan';
    $u = sp_tulis_ulang(); $t = [];
    for ($i = -2; $i <= 1; $i++) { $b = bulan_geser(date('Y-m'), $i); if (bulan_tutup($b)) continue; $n = sp_terapkan($b); $t[] = "$b +{$n['baru']}/~{$n['ubah']}"; }
    return implode(', ', $t) . " · kirim ulang status $u";
});
$jalan('Gaji', function () {
    if (!gj_aktif() || !gj_db()) return 'tidak disambungkan';
    $t = [];
    foreach ([bulan_geser(date('Y-m'), -1), date('Y-m')] as $b) { if (bulan_tutup($b)) continue; $n = gj_terapkan($b); $t[] = "$b +{$n['baru']}/~{$n['ubah']}/-{$n['hapus']}"; }
    return implode(', ', $t);
});
$jalan('Backup', fn() => backup_otomatis());
$jalan('Email', fn() => notif_harian() . ' terkirim');
set_pengaturan('cron_terakhir', now());
echo implode("\n", $log), "\n";
