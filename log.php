<?php
// Log aktivitas (hanya Superadmin)
require_once __DIR__ . '/inc/auth.php';
$me = require_login();
$uid = (int)($_GET['user'] ?? 0); $cari = trim($_GET['cari'] ?? '');
$w = []; $p = [];
if ($uid) { $w[] = 'l.user_id = ?'; $p[] = $uid; }
if ($cari !== '') { $w[] = 'l.aksi LIKE ?'; $p[] = '%' . $cari . '%'; }
$list = rows('SELECT l.*, u.nama FROM log_aktivitas l LEFT JOIN users u ON u.id = l.user_id' . ($w ? ' WHERE ' . implode(' AND ', $w) : '') . ' ORDER BY l.id DESC LIMIT 500', $p);
$title = 'Log Aktivitas';
require __DIR__ . '/inc/header.php';
?>
<div class="page-head"><h1>Log Aktivitas</h1><p>500 aktivitas terakhir.</p></div>
<form class="filter-bar row g-2 mb-3"><div class="col-sm-4"><select name="user" class="form-select" onchange="this.form.submit()"><option value="">Semua pengguna</option><?php foreach (rows('SELECT id, nama FROM users ORDER BY nama') as $u): ?><option value="<?= $u['id'] ?>"<?= $uid === (int)$u['id'] ? ' selected' : '' ?>><?= e($u['nama']) ?></option><?php endforeach; ?></select></div>
  <div class="col-sm-5"><div class="search-pill"><i class="bi bi-search"></i><input name="cari" class="form-control" value="<?= e($cari) ?>" placeholder="Cari aktivitas…"></div></div></form>
<div class="card"><div class="card-body"><div class="table-responsive"><table class="table table-sm">
  <thead><tr><th>Waktu</th><th>Pengguna</th><th>Aktivitas</th></tr></thead><tbody>
  <?php foreach ($list as $l): ?><tr><td class="text-nowrap small"><?= tgl($l['created_at'], true) ?></td><td class="small"><?= e($l['nama'] ?? '-') ?></td><td><?= e($l['aksi']) ?></td></tr><?php endforeach; ?>
  </tbody></table></div></div></div>
<?php require __DIR__ . '/inc/footer.php';
