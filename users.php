<?php
// Pengguna & akses (hanya Superadmin)
require_once __DIR__ . '/inc/auth.php';
$me = require_login();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $aksi = $_POST['aksi'] ?? '';
    try {
        if ($aksi === 'tambah') {
            $un = strtolower(trim($_POST['username'] ?? '')); $nama = trim($_POST['nama'] ?? ''); $role = $_POST['role'] ?? ''; $pw = $_POST['password'] ?? '';
            if (!preg_match('/^[a-z0-9._-]{3,50}$/', $un)) throw new RuntimeException('Username 3–50 karakter: huruf kecil, angka, titik, minus, garis bawah.');
            if ($nama === '' || !isset(ROLES[$role])) throw new RuntimeException('Isi nama dan pilih peran.');
            if ($g = cek_password($pw, $un)) throw new RuntimeException($g);
            if (val('SELECT id FROM users WHERE username = ?', [$un])) throw new RuntimeException("Username $un sudah dipakai.");
            $em = trim($_POST['email'] ?? '');
            if ($em !== '' && !filter_var($em, FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Format email tidak valid.');
            q('INSERT INTO users (username, password_hash, nama, role, email, aktif, wajib_ganti_pw, created_at) VALUES (?,?,?,?,?,1,1,?)', [$un, password_hash($pw, PASSWORD_DEFAULT), mb_substr($nama, 0, 100), $role, $em ?: null, now()]);
            log_act("Tambah pengguna $un ($role)", 'user', (int)db()->lastInsertId());
            flash("Pengguna $un ditambahkan.");
        } elseif ($aksi === 'ubah') {
            $uid = (int)$_POST['id']; $role = $_POST['role'] ?? '';
            if (!isset(ROLES[$role])) throw new RuntimeException('Peran tidak valid.');
            if ($uid === (int)$me['id'] && ($role !== 'admin' || !isset($_POST['aktif']))) throw new RuntimeException('Anda tidak bisa menurunkan peran atau menonaktifkan akun sendiri.');
            $em = trim($_POST['email'] ?? '');
            if ($em !== '' && !filter_var($em, FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Format email tidak valid.');
            q('UPDATE users SET nama = ?, role = ?, email = ?, aktif = ? WHERE id = ?', [mb_substr(trim($_POST['nama'] ?? ''), 0, 100), $role, $em ?: null, isset($_POST['aktif']) ? 1 : 0, $uid]);
            if (($pw = $_POST['password'] ?? '') !== '') {
                if ($g = cek_password($pw, (string)val('SELECT username FROM users WHERE id = ?', [$uid]))) throw new RuntimeException($g);
                // password dari Superadmin hanya sementara: pemilik akun wajib menggantinya saat masuk
                q('UPDATE users SET password_hash = ?, wajib_ganti_pw = ? WHERE id = ?', [password_hash($pw, PASSWORD_DEFAULT), $uid === (int)$me['id'] ? 0 : 1, $uid]);
                if ($uid === (int)$me['id']) $_SESSION['pv'] = sesi_sidik_password((string)val('SELECT password_hash FROM users WHERE id = ?', [$uid]));
            }
            log_act('Ubah pengguna #' . $uid, 'user', $uid);
            flash('Pengguna diperbarui.');
        }
    } catch (RuntimeException $e) { flash($e->getMessage(), 'danger'); }
    redirect('users.php');
}
$list = rows('SELECT * FROM users ORDER BY aktif DESC, role, nama');
$title = 'Pengguna';
require __DIR__ . '/inc/header.php';
?>
<div class="page-head"><h1>Pengguna</h1><p><b>Manager Keuangan</b>: sama seperti Finance. <b>Finance Operasional</b>: input, pembayaran & laporan. <b>Pimpinan</b>: hanya melihat dashboard & laporan. <b>Superadmin</b>: semua + pengguna, pengaturan, log, buka kembali tutup buku.</p></div>
<div class="row g-3">
  <div class="col-lg-8"><div class="card"><div class="card-body"><div class="table-responsive"><table class="table align-middle">
    <thead><tr><th>Nama</th><th>Peran</th><th>Status</th><th></th></tr></thead><tbody>
    <?php foreach ($list as $u): ?><tr>
      <td><b><?= e($u['nama']) ?></b><div class="sub"><?= e($u['username']) ?><?= $u['email'] ? ' · ' . e($u['email']) : ' · <span class="text-warning">tanpa email</span>' ?></div></td><td><?= e(ROLES[$u['role']] ?? $u['role']) ?></td>
      <td><?= $u['aktif'] ? '<span class="status ok">aktif</span>' : '<span class="status muted">nonaktif</span>' ?></td>
      <td class="text-end"><button class="btn btn-sm btn-light" type="button" data-bs-toggle="collapse" data-bs-target="#u<?= $u['id'] ?>">Ubah</button></td></tr>
      <tr class="collapse" id="u<?= $u['id'] ?>"><td colspan="4"><form method="post" class="row g-2 align-items-end"><?= csrf_field() ?><input type="hidden" name="aksi" value="ubah"><input type="hidden" name="id" value="<?= $u['id'] ?>">
        <div class="col-md-4"><label class="form-label">Nama</label><input name="nama" class="form-control" value="<?= e($u['nama']) ?>"></div>
        <div class="col-md-4"><label class="form-label">Email (notifikasi)</label><input name="email" type="email" class="form-control" value="<?= e($u['email']) ?>"></div>
        <div class="col-md-3"><label class="form-label">Peran</label><select name="role" class="form-select"><?php foreach (ROLES as $k => $l): ?><option value="<?= $k ?>"<?= $u['role'] === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
        <div class="col-md-3"><label class="form-label">Reset password</label><input name="password" type="password" class="form-control" placeholder="kosongkan bila tetap" autocomplete="new-password"></div>
        <div class="col-md-2"><div class="form-check mb-2"><input class="form-check-input" type="checkbox" name="aktif" id="ak<?= $u['id'] ?>"<?= $u['aktif'] ? ' checked' : '' ?>><label class="form-check-label" for="ak<?= $u['id'] ?>">Aktif</label></div><button class="btn btn-primary btn-sm">Simpan</button></div>
      </form></td></tr>
    <?php endforeach; ?></tbody></table></div></div></div></div>
  <div class="col-lg-4"><div class="card"><div class="card-body">
    <div class="card-title-row"><h2>Pengguna baru</h2></div>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="aksi" value="tambah">
      <div class="mb-2"><label class="form-label">Nama</label><input name="nama" class="form-control" required></div>
      <div class="mb-2"><label class="form-label">Email (untuk notifikasi)</label><input name="email" type="email" class="form-control"></div>
      <div class="mb-2"><label class="form-label">Username</label><input name="username" class="form-control" required autocomplete="off"></div>
      <div class="mb-2"><label class="form-label">Peran</label><select name="role" class="form-select"><?php foreach (ROLES as $k => $l): ?><option value="<?= $k ?>"<?= $k === 'finance' ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
      <div class="mb-3"><label class="form-label">Password</label><input name="password" type="password" class="form-control" required minlength="8" autocomplete="new-password"></div>
      <button class="btn btn-primary">Tambah</button>
    </form>
  </div></div></div>
</div>
<?php require __DIR__ . '/inc/footer.php';
