<?php
// Bukti bayar yang bisa dibuka dari SIKENDALI / SIPROYEK tanpa login SISMENKEU.
// Tautan ditandatangani (APP_SECRET), jadi hanya bisa dibuka lewat link yang dikirim SISMENKEU ke PO terkait.
require_once __DIR__ . '/inc/helpers.php';
require_once __DIR__ . '/inc/sikendali.php';
$tid = (int)($_GET['t'] ?? 0);
if (!$tid || !defined('APP_SECRET') || !APP_SECRET || !hash_equals(bukti_kunci($tid), (string)($_GET['k'] ?? ''))) { http_response_code(404); exit('Tautan bukti tidak valid.'); }
$t = row("SELECT no_bukti, uraian, vendor, tgl_bayar, nominal_bayar, metode_bayar, status_bayar FROM transaksi WHERE id = ? AND sumber IN ('sk_pengajuan', 'sp_dana')", [$tid]);
if (!$t || $t['status_bayar'] !== 'dibayar') { http_response_code(404); exit('Bukti tidak ditemukan atau pembayaran sudah dibatalkan.'); }
$files = lampiran_ref('bayar', $tid);
if (isset($_GET['f'])) {
    $l = null; foreach ($files as $x) if ((int)$x['id'] === (int)$_GET['f']) $l = $x;
    $path = $l ? realpath(UPLOAD_DIR . '/' . $l['file_path']) : false;
    if (!$path || strpos($path, realpath(UPLOAD_DIR)) !== 0) { http_response_code(404); exit('File tidak ditemukan.'); }
    header('Content-Type: ' . (new finfo(FILEINFO_MIME_TYPE))->file($path));
    $nm = $l['nama_asli'] ?: basename($path); header('Content-Disposition: inline; filename="' . preg_replace('/[^A-Za-z0-9._ -]/', '_', $nm) . '"; filename*=UTF-8\'\'' . rawurlencode($nm));
    header('X-Content-Type-Options: nosniff');
    readfile($path); exit;
}
$self = 'bukti.php?t=' . $tid . '&k=' . bukti_kunci($tid);
?><!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">
<title>Bukti bayar <?= e($t['no_bukti']) ?></title><link rel="icon" href="assets/favicon.svg" type="image/svg+xml">
<style>body{font-family:system-ui,sans-serif;background:#eef1f5;color:#1b1d1c;margin:0;padding:24px 16px}main{max-width:560px;margin:4vh auto;background:#fff;border-radius:16px;padding:24px}
h1{font-size:1.2rem;margin:0 0 4px}.sub{color:#6b7280;font-size:.9rem}table{width:100%;border-collapse:collapse;margin:16px 0}td{padding:6px 0;border-bottom:1px solid #eee}td:last-child{text-align:right;font-weight:600}
a.f{display:block;padding:10px 12px;background:#eef4fb;border-radius:10px;color:#144f86;text-decoration:none;margin-top:8px}</style></head><body><main>
<h1>Bukti pembayaran <?= e($t['no_bukti']) ?></h1><div class="sub"><?= e(APP_COMPANY) ?> · dibayar oleh Finance Operasional (<?= e(APP_NAME) ?>)</div>
<table><tr><td>Uraian</td><td><?= e($t['uraian']) ?></td></tr><tr><td>Vendor</td><td><?= e($t['vendor']) ?></td></tr><tr><td>Tanggal bayar</td><td><?= e(tgl($t['tgl_bayar'])) ?></td></tr>
<tr><td>Nominal</td><td><?= e(rupiah($t['nominal_bayar'])) ?></td></tr><tr><td>Metode</td><td><?= e($t['metode_bayar']) ?></td></tr></table>
<?php foreach ($files as $l): ?><a class="f" href="<?= e($self . '&f=' . $l['id']) ?>" target="_blank">📎 <?= e($l['nama_asli']) ?></a><?php endforeach; if (!$files): ?><p class="sub">Belum ada file bukti.</p><?php endif; ?>
</main></body></html>
