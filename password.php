<?php
require_once __DIR__ . '/inc/auth.php';
$me = require_login();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $u = row('SELECT password_hash FROM users WHERE id = ?', [$me['id']]);
    $baru = $_POST['baru'] ?? '';
    if (!password_verify($_POST['lama'] ?? '', $u['password_hash'])) flash('Password lama salah.', 'danger');
    elseif ($galat = cek_password($baru, $me['username'])) flash($galat, 'danger');
    elseif (password_verify($baru, $u['password_hash'])) flash('Password baru harus berbeda dengan password lama.', 'danger');
    elseif ($baru !== ($_POST['ulang'] ?? '')) flash('Ulangi password baru dengan sama persis.', 'danger');
    else {
        $h = password_hash($baru, PASSWORD_DEFAULT);
        q('UPDATE users SET password_hash = ?, wajib_ganti_pw = 0 WHERE id = ?', [$h, $me['id']]);
        $_SESSION['pv'] = sesi_sidik_password($h);
        log_act('Ganti password');
        flash('Password berhasil diganti.');
        redirect('index.php');
    }
    redirect('password.php');
}
$title = 'Ganti Password';
require __DIR__ . '/inc/header.php';
?>
<div class="page-head"><h1>Ganti Password</h1><p>Minimal 8 karakter, gabungan huruf dan angka, dan tidak memuat username. Hindari password umum seperti admin123 atau tanggal lahir.</p></div>
<div class="card" style="max-width:460px"><div class="card-body">
  <form method="post"><?= csrf_field() ?>
    <div class="mb-3"><label class="form-label">Password lama</label><input type="password" name="lama" class="form-control" required autocomplete="current-password"></div>
    <div class="mb-3"><label class="form-label">Password baru</label><input type="password" name="baru" class="form-control" required minlength="8" autocomplete="new-password"></div>
    <div class="mb-3"><label class="form-label">Ulangi password baru</label><input type="password" name="ulang" class="form-control" required minlength="8" autocomplete="new-password"></div>
    <button class="btn btn-primary">Simpan</button>
  </form>
</div></div>
<?php require __DIR__ . '/inc/footer.php';
