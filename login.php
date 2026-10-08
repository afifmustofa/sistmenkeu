<?php
require_once __DIR__ . '/inc/auth.php';
if (user()) redirect('index.php');

$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    // Jeda kecil setelah beberapa kali gagal agar tidak mudah ditebak
    $gagal = $_SESSION['gagal_login'] ?? 0;
    if ($gagal >= 5) sleep(min(5, $gagal - 4));
    $u = row('SELECT * FROM users WHERE username = ? AND aktif = 1', [trim($_POST['username'] ?? '')]);
    if ($u && password_verify($_POST['password'] ?? '', $u['password_hash'])) {
        session_regenerate_id(true);
        $_SESSION['uid'] = (int)$u['id'];
        unset($_SESSION['gagal_login']);
        log_act('Login');
        redirect('index.php');
    }
    $_SESSION['gagal_login'] = $gagal + 1;
    $err = 'Username atau password salah.';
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
