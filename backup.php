<?php
// Backup data (hanya Superadmin)
require_once __DIR__ . '/inc/auth.php';
require_once __DIR__ . '/inc/backup.php';
$me = require_login();

$aksi = $_POST['aksi'] ?? ($_GET['f'] ?? null ? 'unduh' : '');
if ($_SERVER['REQUEST_METHOD'] === 'POST') csrf_check();
try {
    if ($aksi === 'db' || $aksi === 'lampiran') {
        $tmp = tempnam(sys_get_temp_dir(), 'bk');
        if ($aksi === 'db') { backup_db($tmp); $nama = 'backup-sismenkeu-' . date('Ymd-His') . '.sql.gz'; $ct = 'application/gzip'; }
        else { backup_lampiran($tmp); $nama = 'lampiran-sismenkeu-' . date('Ymd-His') . '.zip'; $ct = 'application/zip'; }
        log_act('Unduh backup ' . ($aksi === 'db' ? 'database' : 'lampiran'));
        header('Content-Type: ' . $ct); header('Content-Disposition: attachment; filename="' . $nama . '"'); header('Content-Length: ' . filesize($tmp));
        readfile($tmp); unlink($tmp); exit;
    }
    if ($aksi === 'sekarang') { $f = backup_otomatis(); flash('Backup ' . $f . ' tersimpan di server.'); redirect('backup.php'); }
    if ($aksi === 'unduh') {
        $f = basename((string)$_GET['f']); $p = BACKUP_DIR . '/' . $f;
        if (!preg_match('/^db-\d{8}-\d{6}\.sql\.gz$/', $f) || !is_file($p)) { http_response_code(404); exit('Tidak ditemukan.'); }
        header('Content-Type: application/gzip'); header('Content-Disposition: attachment; filename="' . $f . '"'); header('Content-Length: ' . filesize($p)); readfile($p); exit;
    }
} catch (RuntimeException $e) { flash($e->getMessage(), 'danger'); redirect('backup.php'); }

$files = glob(BACKUP_DIR . '/db-*.sql.gz') ?: []; rsort($files);
$title = 'Backup';
require __DIR__ . '/inc/header.php';
?>
<div class="page-head"><h1>Backup Data</h1><p>Database dicadangkan otomatis setiap hari oleh cron (14 cadangan terakhir disimpan di server). Unduh salinan secara berkala dan simpan di tempat lain (Google Drive / laptop).</p></div>
<div class="row g-3">
  <div class="col-lg-5"><div class="card"><div class="card-body">
    <div class="card-title-row"><h2>Unduh sekarang</h2></div>
    <form method="post" class="d-grid gap-2"><?= csrf_field() ?>
      <button class="btn btn-primary" name="aksi" value="db"><i class="bi bi-database-down me-1"></i>Database (.sql.gz)</button>
      <button class="btn btn-light" name="aksi" value="lampiran"><i class="bi bi-file-zip me-1"></i>Semua nota & bukti bayar (.zip)</button>
      <button class="btn btn-light" name="aksi" value="sekarang"><i class="bi bi-hdd me-1"></i>Simpan backup database di server</button>
    </form>
    <p class="sub mt-3 mb-0">Memulihkan: phpMyAdmin → database SISMENKEU → Import → pilih file .sql.gz. Lampiran: ekstrak ZIP ke folder <code>uploads/</code>.</p>
  </div></div></div>
  <div class="col-lg-7"><div class="card"><div class="card-body">
    <div class="card-title-row"><h2>Backup otomatis di server</h2><span class="sub">Terakhir: <?= ($t = pengaturan('backup_terakhir')) ? tgl($t, true) : 'belum ada' ?></span></div>
    <?php if (!$files): ?><p class="text-body-secondary mb-0">Belum ada. Pasang cron harian (lihat README) atau klik "Simpan backup database di server".</p><?php endif; ?>
    <?php foreach ($files as $f): ?><div class="d-flex justify-content-between py-2 border-bottom small"><span><i class="bi bi-file-earmark-zip me-1"></i><?= e(basename($f)) ?></span><span class="text-body-secondary"><?= number_format(filesize($f) / 1024, 0, ',', '.') ?> KB · <a href="backup.php?f=<?= e(urlencode(basename($f))) ?>">unduh</a></span></div><?php endforeach; ?>
  </div></div></div>
</div>
<?php require __DIR__ . '/inc/footer.php';
