<?php
// Pengaturan umum (hanya Superadmin)
require_once __DIR__ . '/inc/auth.php';
$me = require_login();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    set_pengaturan('siswa_default', (string)(int)parse_num($_POST['siswa_default'] ?? ''));
    set_pengaturan('sinkron_otomatis', isset($_POST['sinkron_otomatis']) ? '1' : '0');
    foreach (['wajib_verifikasi', 'notif_email', 'bayar_tulis_sikendali'] as $k) set_pengaturan($k, isset($_POST[$k]) ? '1' : '0');
    log_act('Ubah pengaturan');
    flash('Pengaturan tersimpan.');
    redirect('pengaturan.php');
}
$skStatus = !sk_aktif() ? ['Belum diatur', 'muted'] : (sk_db() ? ['Tersambung ke database ' . SK_DB_NAME, 'ok'] : ['Gagal tersambung', 'bad']);
$title = 'Pengaturan';
require __DIR__ . '/inc/header.php';
?>
<div class="page-head"><h1>Pengaturan</h1><p>Identitas laporan & koneksi database diatur di file <code>config.php</code>.</p></div>
<div class="row g-3">
  <div class="col-lg-6"><div class="card"><div class="card-body">
    <form method="post"><?= csrf_field() ?>
      <div class="mb-3"><label class="form-label">Jumlah siswa default</label><input name="siswa_default" class="form-control num-in" value="<?= e(pengaturan('siswa_default')) ?>"><div class="form-text">Dipakai untuk biaya per siswa bila jumlah siswa bulan tersebut belum diisi di Rekap.</div></div>
      <div class="form-check mb-3"><input class="form-check-input" type="checkbox" name="sinkron_otomatis" id="so"<?= pengaturan('sinkron_otomatis', '1') === '1' ? ' checked' : '' ?>><label class="form-check-label" for="so">Tarik data SIKENDALI otomatis saat laporan dibuka</label></div>
      <div class="form-check mb-3"><input class="form-check-input" type="checkbox" name="wajib_verifikasi" id="wv"<?= pengaturan('wajib_verifikasi', '1') === '1' ? ' checked' : '' ?>><label class="form-check-label" for="wv">Pengeluaran yang dicatat Finance wajib diverifikasi Manager Keuangan sebelum tutup buku</label></div>
      <div class="form-check mb-3"><input class="form-check-input" type="checkbox" name="bayar_tulis_sikendali" id="bts"<?= pengaturan('bayar_tulis_sikendali', '1') === '1' ? ' checked' : '' ?>><label class="form-check-label" for="bts">Kirim status pembayaran ke PO di SIKENDALI (butuh izin UPDATE pada tabel po)</label></div>
      <div class="form-check mb-3"><input class="form-check-input" type="checkbox" name="notif_email" id="ne"<?= pengaturan('notif_email', '1') === '1' ? ' checked' : '' ?>><label class="form-check-label" for="ne">Kirim notifikasi email (pengajuan baru, verifikasi, tutup buku, ringkasan harian)</label></div>
      <button class="btn btn-primary">Simpan</button>
    </form>
  </div></div></div>
  <div class="col-lg-6"><div class="card"><div class="card-body">
    <div class="card-title-row"><h2>Informasi</h2></div>
    <table class="table table-sm mb-0">
      <tr><td class="text-body-secondary">Aplikasi</td><td><?= e(APP_NAME . ' – ' . APP_TAGLINE) ?></td></tr>
      <tr><td class="text-body-secondary">Lembaga</td><td><?= e(APP_COMPANY) ?></td></tr>
      <tr><td class="text-body-secondary">Judul laporan</td><td><?= e(APP_UNIT) ?></td></tr>
      <tr><td class="text-body-secondary">SIKENDALI</td><td><span class="status <?= $skStatus[1] ?>"><?= e($skStatus[0]) ?></span></td></tr>
      <tr><td class="text-body-secondary">Sistem Slip Gaji</td><td><?php $gs = !gj_aktif() ? ['Belum diatur', 'muted'] : (gj_db() ? ['Tersambung', 'ok'] : ['Gagal tersambung', 'bad']); ?><span class="status <?= $gs[1] ?>"><?= e($gs[0]) ?></span></td></tr>
      <tr><td class="text-body-secondary">Email pengirim</td><td><?= e(defined('MAIL_FROM') ? MAIL_FROM : '-') ?></td></tr>
      <tr><td class="text-body-secondary">Cron harian</td><td><?= ($t = pengaturan('cron_terakhir')) ? 'terakhir ' . e(tgl($t, true)) : '<span class="text-warning">belum pernah berjalan</span>' ?></td></tr>
      <tr><td class="text-body-secondary">PHP</td><td><?= e(PHP_VERSION) ?></td></tr>
    </table>
  </div></div></div>
</div>
<?php require __DIR__ . '/inc/footer.php';
