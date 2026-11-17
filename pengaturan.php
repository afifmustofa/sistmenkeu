<?php
// Pengaturan umum (hanya Superadmin)
require_once __DIR__ . '/inc/auth.php';
$me = require_login();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (($_POST['aksi'] ?? '') === 'buka_kunci') {
        q('DELETE FROM login_gagal');
        log_act('Buka kunci login (hapus catatan login gagal)', 'keamanan');
        flash('Semua kunci login dibuka.');
        redirect('pengaturan.php#keamanan');
    }
    set_pengaturan('siswa_default', (string)(int)parse_num($_POST['siswa_default'] ?? ''));
    set_pengaturan('sinkron_otomatis', isset($_POST['sinkron_otomatis']) ? '1' : '0');
    foreach (['notif_email', 'bayar_tulis_sikendali'] as $k) set_pengaturan($k, isset($_POST[$k]) ? '1' : '0');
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
      <div class="form-check mb-3"><input class="form-check-input" type="checkbox" name="bayar_tulis_sikendali" id="bts"<?= pengaturan('bayar_tulis_sikendali', '1') === '1' ? ' checked' : '' ?>><label class="form-check-label" for="bts">Kirim status pembayaran ke PO di SIKENDALI (butuh izin UPDATE pada tabel po)</label></div>
      <div class="form-check mb-3"><input class="form-check-input" type="checkbox" name="notif_email" id="ne"<?= pengaturan('notif_email', '1') === '1' ? ' checked' : '' ?>><label class="form-check-label" for="ne">Kirim notifikasi email (pengajuan baru, tutup buku, ringkasan harian)</label></div>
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
      <tr><td class="text-body-secondary">SIPROYEK</td><td><?php $ps = !sp_aktif() ? ['Belum diatur', 'muted'] : (sp_db() ? ['Tersambung ke database ' . SP_DB_NAME, 'ok'] : ['Gagal tersambung', 'bad']); ?><span class="status <?= $ps[1] ?>"><?= e($ps[0]) ?></span></td></tr>
      <tr><td class="text-body-secondary">Sistem Slip Gaji</td><td><?php $gs = !gj_aktif() ? ['Belum diatur', 'muted'] : (gj_db() ? ['Tersambung', 'ok'] : ['Gagal tersambung', 'bad']); ?><span class="status <?= $gs[1] ?>"><?= e($gs[0]) ?></span></td></tr>
      <tr><td class="text-body-secondary">Email pengirim</td><td><?= e(defined('MAIL_FROM') ? MAIL_FROM : '-') ?></td></tr>
      <tr><td class="text-body-secondary">Cron harian</td><td><?= ($t = pengaturan('cron_terakhir')) ? 'terakhir ' . e(tgl($t, true)) : '<span class="text-warning">belum pernah berjalan</span>' ?></td></tr>
      <tr><td class="text-body-secondary">PHP</td><td><?= e(PHP_VERSION) ?></td></tr>
    </table>
  </div></div></div>
</div>
<?php
$peringatan = keamanan_peringatan();
$gagal = rows('SELECT username, ip, created_at FROM login_gagal ORDER BY id DESC LIMIT 15');
$terkunci = rows('SELECT username, COUNT(*) n, MAX(created_at) t FROM login_gagal WHERE created_at > ? GROUP BY username HAVING n >= ?', [date('Y-m-d H:i:s', time() - LOGIN_KUNCI_MENIT * 60), LOGIN_MAKS_USER]);
$wajibGanti = rows('SELECT username FROM users WHERE aktif = 1 AND wajib_ganti_pw = 1');
?>
<div class="card mt-3" id="keamanan"><div class="card-body">
  <div class="card-title-row"><div class="title-with-ico"><span class="title-ico"><i class="bi bi-shield-lock"></i></span><h2>Keamanan</h2></div></div>
  <div class="row g-3">
    <div class="col-lg-6">
      <?php if ($peringatan): ?><?php foreach ($peringatan as $w): ?><div class="alert alert-warning py-2 small mb-2"><i class="bi bi-exclamation-triangle me-1"></i><?= e($w) ?></div><?php endforeach; ?>
      <?php else: ?><div class="alert alert-success py-2 small"><i class="bi bi-check2-circle me-1"></i>Pengaturan keamanan dasar sudah benar.</div><?php endif; ?>
      <ul class="small text-body-secondary mb-2 ps-3">
        <li>Login dikunci <?= LOGIN_KUNCI_MENIT ?> menit setelah <?= LOGIN_MAKS_USER ?>× salah password untuk satu username, atau <?= LOGIN_MAKS_IP ?>× dari satu alamat IP.</li>
        <li>Sesi berakhir otomatis setelah <?= SESI_MENIT_DIAM / 60 ?> jam tidak aktif, dan paling lama <?= SESI_JAM_MAKS ?> jam.</li>
        <li>Password minimal 8 karakter berisi huruf & angka. Password bawaan / yang direset Superadmin wajib diganti saat masuk.</li>
        <li>Mengganti password otomatis mengeluarkan akun itu dari perangkat lain.</li>
      </ul>
      <?php if ($wajibGanti): ?><p class="small mb-0">Belum mengganti password sementara: <b><?= e(implode(', ', array_column($wajibGanti, 'username'))) ?></b></p><?php endif; ?>
    </div>
    <div class="col-lg-6">
      <div class="d-flex justify-content-between align-items-center mb-1"><b class="small">Percobaan login gagal terakhir</b>
        <?php if ($gagal): ?><form method="post" onsubmit="return confirm('Buka semua kunci login?')"><?= csrf_field() ?><input type="hidden" name="aksi" value="buka_kunci"><button class="btn btn-sm btn-light">Buka kunci</button></form><?php endif; ?></div>
      <?php if ($terkunci): ?><div class="small text-danger mb-1">Sedang terkunci: <?= e(implode(', ', array_column($terkunci, 'username'))) ?></div><?php endif; ?>
      <?php if (!$gagal): ?><p class="small text-body-secondary mb-0">Tidak ada.</p><?php else: ?>
      <table class="table table-sm small mb-0"><tbody><?php foreach ($gagal as $g): ?><tr><td><?= e(tgl($g['created_at'], true)) ?></td><td><?= e($g['username']) ?></td><td class="text-body-secondary"><?= e($g['ip']) ?></td></tr><?php endforeach; ?></tbody></table>
      <?php endif; ?>
    </div>
  </div>
</div></div>
<?php require __DIR__ . '/inc/footer.php';
