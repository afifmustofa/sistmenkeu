<?php
require_once __DIR__ . '/inc/auth.php';
if (user()) redirect('index.php');

$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $un = mb_substr(strtolower(trim($_POST['username'] ?? '')), 0, 60);
    $pw = (string)($_POST['password'] ?? '');
    if ($kunci = login_terkunci($un)) {
        $err = "Terlalu banyak percobaan masuk yang gagal. Coba lagi dalam $kunci menit.";
    } else {
        $u = row('SELECT * FROM users WHERE username = ? AND aktif = 1', [$un]);
        $ok = $u ? password_verify($pw, $u['password_hash']) : password_verify($pw, '$2y$10$nfEW9jtPlFx00KkHd6bJBe2QtGen2Xzp8ZdNUu3OWjdDSoAI328EW');   // waktu proses sama walau username salah
        if ($u && $ok) {
            sesi_mulai($u);
            login_bersihkan($un);
            if (password_needs_rehash($u['password_hash'], PASSWORD_DEFAULT)) q('UPDATE users SET password_hash = ? WHERE id = ?', [$h = password_hash($pw, PASSWORD_DEFAULT), $u['id']]);
            if (cek_password($pw, $un) !== null) { q('UPDATE users SET wajib_ganti_pw = 1 WHERE id = ?', [$u['id']]); }
            if (isset($h)) $_SESSION['pv'] = sesi_sidik_password($h);
            log_act('Login dari IP ' . ip_klien());
            redirect('index.php');
        }
        login_catat_gagal($un);
        usleep(random_int(300000, 700000));
        $err = 'Username atau password salah.';
    }
}
$title = 'Masuk';
$pesan = $_SESSION['flash'] ?? []; unset($_SESSION['flash']);
require __DIR__ . '/inc/header.php';
?>
<div class="lg">
  <section class="lg-brand" aria-label="<?= e(APP_NAME) ?>">
    <div class="lg-id">
      <img class="lg-logo" src="assets/logo-putih.svg" alt="" width="46" height="46">
      <div><b><?= e(APP_NAME) ?></b><span><?= e(APP_TAGLINE) ?></span></div>
    </div>
    <div class="lg-pitch">
      <h2>Keuangan operasional, rapi dalam satu tempat.</h2>
      <ul>
        <li><span><i class="bi bi-credit-card-2-front"></i></span><div><b>Pembayaran pengajuan</b>Pengajuan dana dari SIKENDALI langsung masuk antrean bayar.</div></li>
        <li><span><i class="bi bi-journal-check"></i></span><div><b>Rekap & tutup buku</b>Laporan bulanan per pos tersusun otomatis dari setiap catatan.</div></li>
        <li><span><i class="bi bi-file-earmark-spreadsheet"></i></span><div><b>Siap diunduh</b>Semua laporan bisa diekspor ke Excel kapan saja.</div></li>
      </ul>
    </div>
    <small class="lg-foot">&copy; <?= date('Y') ?> <?= e(APP_COMPANY) ?></small>
  </section>

  <section class="lg-form">
    <div class="lg-box">
      <h1>Masuk</h1>
      <p class="lg-sub">Gunakan akun yang diberikan Superadmin.</p>
      <?php foreach ($pesan as [$m, $t]): ?><div class="alert alert-<?= e($t) ?> py-2 small"><?= e($m) ?></div><?php endforeach; ?>
      <?php if ($err): ?><div class="alert alert-danger py-2 small d-flex gap-2"><i class="bi bi-exclamation-circle"></i><span><?= e($err) ?></span></div><?php endif; ?>
      <form method="post" novalidate>
        <?= csrf_field() ?>
        <label class="form-label" for="u">Username</label>
        <div class="lg-field mb-3"><i class="bi bi-person"></i><input id="u" name="username" class="form-control" required autofocus autocomplete="username" autocapitalize="none" spellcheck="false" value="<?= e($_POST['username'] ?? '') ?>" placeholder="mis. finance"></div>
        <label class="form-label" for="p">Password</label>
        <div class="lg-field mb-4"><i class="bi bi-lock"></i><input id="p" name="password" type="password" class="form-control" required autocomplete="current-password" placeholder="••••••••">
          <button type="button" class="lg-eye" aria-label="Tampilkan password" onclick="var p=document.getElementById('p'),s=p.type==='password';p.type=s?'text':'password';this.firstElementChild.className=s?'bi bi-eye-slash':'bi bi-eye';this.setAttribute('aria-label',s?'Sembunyikan password':'Tampilkan password')"><i class="bi bi-eye"></i></button></div>
        <button class="btn btn-primary lg-btn w-100">Masuk <i class="bi bi-arrow-right ms-1"></i></button>
      </form>
      <div class="lg-note"><i class="bi bi-shield-lock"></i><span>Lupa password? Hubungi Superadmin. Demi keamanan, akun dikunci sementara setelah 5 kali salah memasukkan password.</span></div>
    </div>
  </section>
</div>
<?php require __DIR__ . '/inc/footer.php';
