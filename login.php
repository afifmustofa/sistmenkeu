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
require __DIR__ . '/inc/header.php';
?>
<div class="row justify-content-center" style="margin-top:10vh">
  <div class="col-sm-8 col-md-5 col-lg-4">
    <div class="text-center mb-3">
      <span class="d-inline-grid rounded-4 text-white mb-2" style="width:56px;height:56px;place-items:center;background:linear-gradient(145deg,#3089dc,#1d6fb8);font-size:1.6rem"><i class="bi bi-wallet2"></i></span>
      <h1 class="h4 mb-0" style="letter-spacing:.04em"><?= e(APP_NAME) ?></h1>
      <div class="text-body-secondary small"><?= e(APP_TAGLINE) ?> · <?= e(APP_COMPANY) ?></div>
    </div>
    <div class="card"><div class="card-body p-4">
      <?php if ($err): ?><div class="alert alert-danger py-2"><?= e($err) ?></div><?php endif; ?>
      <form method="post">
        <?= csrf_field() ?>
        <div class="mb-3"><label class="form-label" for="u">Username</label><input id="u" name="username" class="form-control" required autofocus autocomplete="username"></div>
        <div class="mb-3"><label class="form-label" for="p">Password</label><input id="p" name="password" type="password" class="form-control" required autocomplete="current-password"></div>
        <button class="btn btn-primary w-100">Masuk</button>
      </form>
    </div></div>
  </div>
</div>
<?php require __DIR__ . '/inc/footer.php';
