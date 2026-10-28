<?php
// RAB & realisasi: anggaran per item dari file Excel RAB sebuah pos dibandingkan dengan pengeluaran yang dikaitkan.
require_once __DIR__ . '/inc/auth.php';
require_once __DIR__ . '/inc/rab.php';
$me = require_login();

if (isset($_GET['template'])) { rab_template_xlsx()->download('Template-RAB-' . APP_NAME . '.xlsx'); }

$posId = (int)($_GET['pos'] ?? $_POST['pos'] ?? 0);
$pos = $posId ? row('SELECT * FROM pos WHERE id = ?', [$posId]) : null;
if ($posId && !$pos) { flash('Pos tidak ditemukan.', 'danger'); redirect('rab.php'); }
$rab = $pos ? rab_pos($posId) : null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && boleh_ubah() && $pos) {
    csrf_check();
    $aksi = $_POST['aksi'] ?? '';
    try {
        if ($aksi === 'unggah') {
            $f = $_FILES['rab'] ?? null;
            if (!$f || $f['error'] === UPLOAD_ERR_NO_FILE) throw new RuntimeException('Pilih file Excel RAB.');
            $h = rab_simpan($posId, $f, (int)$me['id']);
            flash('RAB ' . $pos['nama'] . ' ' . ($h['ganti'] ? 'diganti' : 'tersimpan') . ': ' . $h['n'] . ' item, total ' . rupiah($h['total']) . '.'
                . ($h['total_file'] && abs($h['total_file'] - $h['total']) > 1 ? ' Perhatian: angka TOTAL di file ' . rupiah($h['total_file']) . ' berbeda dengan jumlah item yang terbaca; periksa daftar item di bawah.' : '')
                . ($h['ganti'] && $h['pindah'] ? ' ' . $h['pindah'] . ' kaitan pengeluaran dipindah ke item yang sama.' : ''),
                $h['total_file'] && abs($h['total_file'] - $h['total']) > 1 ? 'warning' : 'success');
        } elseif ($aksi === 'kaitkan') {
            $valid = $rab ? array_map('intval', array_column(rab_item((int)$rab['id']), 'id')) : [];
            $n = 0;
            foreach ((array)($_POST['kait'] ?? []) as $tid => $iid) {
                $iid = (int)$iid ?: null;
                if ($iid !== null && !in_array($iid, $valid, true)) continue;
                $n += q('UPDATE transaksi SET rab_item_id = ? WHERE id = ? AND pos_id = ? AND NOT (rab_item_id <=> ?)', [$iid, (int)$tid, $posId, $iid])->rowCount();
            }
            if ($n) log_act("Kaitkan $n pengeluaran ke RAB " . $pos['nama'], 'rab', (int)($rab['id'] ?? 0));
            flash($n ? "$n kaitan pengeluaran ke item RAB tersimpan." : 'Tidak ada kaitan yang berubah.', $n ? 'success' : 'info');
        } elseif ($aksi === 'hapus') {
            rab_hapus($posId);
            flash('RAB ' . $pos['nama'] . ' dihapus. Pengeluaran tetap ada, hanya kaitannya ke item RAB yang dilepas.', 'warning');
        }
    } catch (RuntimeException $e) { flash($e->getMessage(), 'danger'); }
    redirect('rab.php?pos=' . $posId . (($_POST['semua'] ?? '') ? '&semua=1' : ''));
}

if ($rab && isset($_GET['unduh'])) {
    $path = realpath(UPLOAD_DIR . '/' . $rab['file_path']);
    if (!$path || strpos($path, realpath(UPLOAD_DIR)) !== 0 || !is_file($path)) { http_response_code(404); exit('File RAB tidak ditemukan.'); }
    $nm = $rab['nama_file'] ?: 'RAB.xlsx';
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9._ -]/', '_', $nm) . '"; filename*=UTF-8\'\'' . rawurlencode($nm));
    header('Content-Length: ' . filesize($path)); readfile($path); exit;
}
if ($rab && ($_GET['export'] ?? '') === 'xlsx') rab_export($pos, $rab)->download('Realisasi-RAB-' . $pos['kode'] . '.xlsx');

$title = $pos ? 'RAB ' . $pos['nama'] : 'RAB & Realisasi';
require __DIR__ . '/inc/header.php';

if (!$pos):
    // ---------------- Daftar semua RAB ----------------
    $ring = rab_ringkasan();
    $adaRab = array_column($ring, 'pos_id');
    $tanpa = array_filter(daftar_pos(true), fn($p) => !in_array($p['id'], $adaRab));
?>
<div class="page-head d-flex flex-wrap justify-content-between align-items-end gap-3">
  <div><h1>RAB & Realisasi</h1><p>Rencana anggaran biaya per pos (mis. kegiatan atau proyek) dibandingkan dengan pengeluaran yang benar-benar terjadi. RAB tidak wajib; unggah hanya untuk pos yang memerlukannya.</p></div>
  <a href="rab.php?template=1" class="btn btn-light"><i class="bi bi-file-earmark-excel me-1"></i>Template RAB</a>
</div>
<div class="card mb-3"><div class="card-body">
  <?php if (!$ring): ?><p class="text-body-secondary mb-0">Belum ada pos yang memiliki RAB. Pilih pos di bawah untuk mengunggah file Excel RAB-nya.</p><?php else: ?>
  <div class="table-responsive"><table class="table align-middle">
    <thead><tr><th>Pos</th><th class="num-col">RAB</th><th class="num-col">Realisasi</th><th class="num-col">Sisa</th><th style="width:180px">Terpakai</th><th class="num-col">Di luar RAB</th><th></th></tr></thead>
    <tbody><?php foreach ($ring as $r): $pct = (float)$r['total'] ? $r['realisasi'] / $r['total'] * 100 : 0; ?>
      <tr><td><a href="rab.php?pos=<?= (int)$r['pos_id'] ?>" class="fw-medium"><?= e($r['pos_nama']) ?></a><div class="sub"><?= (int)$r['n_item'] ?> item · <?= e($r['nama_file']) ?><?= $r['aktif'] ? '' : ' · pos nonaktif' ?></div></td>
        <td class="num-col"><?= rupiah($r['total']) ?></td><td class="num-col fw-semibold"><?= rupiah($r['realisasi']) ?></td>
        <td class="num-col <?= $r['realisasi'] > $r['total'] ? 'text-danger fw-semibold' : '' ?>"><?= rupiah($r['total'] - $r['realisasi']) ?></td>
        <td><div class="bar-h"><span style="width:<?= min(100, round($pct, 1)) ?>%;<?= $pct > 100 ? 'background:#c0392b' : '' ?>"></span></div><div class="sub"><?= persen($pct, 0) ?></div></td>
        <td class="num-col text-body-secondary"><?= (float)$r['di_luar'] ? rupiah($r['di_luar']) : '–' ?></td>
        <td class="text-end"><a class="btn btn-sm btn-light" href="rab.php?pos=<?= (int)$r['pos_id'] ?>">Buka</a></td></tr>
    <?php endforeach; ?></tbody>
  </table></div>
  <?php endif; ?>
</div></div>
<?php if ($tanpa && boleh_ubah()): ?>
<div class="card"><div class="card-body">
  <div class="card-title-row"><h2>Pos tanpa RAB</h2></div>
  <div class="d-flex flex-wrap gap-2"><?php foreach ($tanpa as $p): ?><a class="chip" href="rab.php?pos=<?= (int)$p['id'] ?>"><i class="bi bi-plus-lg"></i><?= e($p['nama']) ?></a><?php endforeach; ?></div>
</div></div>
<?php endif; ?>
<?php
else:
    // ---------------- RAB satu pos ----------------
    $items = $rab ? rab_realisasi((int)$rab['id']) : [];
    $semua = !empty($_GET['semua']);
    $trx = rows('SELECT t.*, a.nama AS akun_nama FROM transaksi t JOIN akun a ON a.id = t.akun_id WHERE t.pos_id = ?' . ($semua ? '' : ' AND t.rab_item_id IS NULL') . ' ORDER BY t.bulan DESC, t.tanggal DESC, t.id DESC LIMIT 500', [$posId]);
    $perItem = [];
    if ($rab) foreach (rows('SELECT t.*, a.nama AS akun_nama FROM transaksi t JOIN akun a ON a.id = t.akun_id JOIN rab_item i ON i.id = t.rab_item_id WHERE i.rab_id = ? ORDER BY t.bulan, t.tanggal, t.id', [$rab['id']]) as $t) $perItem[(int)$t['rab_item_id']][] = $t;
    $totRab = array_sum(array_column($items, 'jumlah')); $totReal = array_sum(array_column($items, 'realisasi'));
    $diLuar = (float)val('SELECT COALESCE(SUM(biaya),0) FROM transaksi WHERE pos_id = ? AND rab_item_id IS NULL', [$posId]);
    $nLuar = (int)val('SELECT COUNT(*) FROM transaksi WHERE pos_id = ? AND rab_item_id IS NULL', [$posId]);
    $pctTot = $totRab ? $totReal / $totRab * 100 : 0;
?>
<div class="page-head d-flex flex-wrap justify-content-between align-items-end gap-3">
  <div><h1>RAB <?= e($pos['nama']) ?></h1><p><?= $rab ? 'File: <a href="rab.php?pos=' . $posId . '&unduh=1">' . e($rab['nama_file']) . '</a> · diperbarui ' . e(tgl($rab['updated_at'] ?: $rab['created_at'], true)) : 'Pos ini belum memiliki RAB.' ?></p></div>
  <div class="d-flex gap-2 flex-wrap">
    <a href="rab.php" class="btn btn-light"><i class="bi bi-arrow-left me-1"></i>Semua RAB</a>
    <?php if ($rab): ?><a href="rab.php?pos=<?= $posId ?>&export=xlsx" class="btn btn-light"><i class="bi bi-file-earmark-excel me-1"></i>Excel realisasi</a><?php endif; ?>
  </div>
</div>

<?php if ($rab): ?>
<div class="row g-3 mb-3">
  <div class="col-6 col-lg-3"><div class="kpi"><div class="kpi-top">Total RAB <span class="kpi-ico"><i class="bi bi-clipboard-data"></i></span></div><div class="kpi-val fs-4"><?= rupiah_ringkas($totRab) ?></div><div class="kpi-foot"><?= count($items) ?> item</div></div></div>
  <div class="col-6 col-lg-3"><div class="kpi"><div class="kpi-top">Realisasi <span class="kpi-ico"><i class="bi bi-receipt"></i></span></div><div class="kpi-val fs-4"><?= rupiah_ringkas($totReal) ?></div><div class="kpi-foot"><?= persen($pctTot, 0) ?> dari RAB</div></div></div>
  <div class="col-6 col-lg-3"><div class="kpi"><div class="kpi-top">Sisa anggaran <span class="kpi-ico"><i class="bi bi-wallet2"></i></span></div><div class="kpi-val fs-4 <?= $totReal > $totRab ? 'text-danger' : '' ?>"><?= rupiah_ringkas($totRab - $totReal) ?></div><div class="kpi-foot"><?= $totReal > $totRab ? 'melebihi RAB' : 'belum terpakai' ?></div></div></div>
  <div class="col-6 col-lg-3"><div class="kpi"><div class="kpi-top">Di luar RAB <span class="kpi-ico"><i class="bi bi-exclamation-circle"></i></span></div><div class="kpi-val fs-4"><?= rupiah_ringkas($diLuar) ?></div><div class="kpi-foot"><?= $nLuar ?> pengeluaran belum dikaitkan</div></div></div>
</div>

<div class="card mb-3"><div class="card-body">
  <div class="card-title-row"><h2>Realisasi per item</h2></div>
  <div class="table-responsive"><table class="table table-sm align-middle">
    <thead><tr><th style="width:36px">No.</th><th>Uraian</th><th class="num-col">Qty × Harga</th><th class="num-col">RAB</th><th class="num-col">Realisasi</th><th class="num-col">Sisa</th><th style="width:150px">Terpakai</th></tr></thead>
    <tbody>
    <?php $kel = false; $no = 0; foreach ($items as $it): $pct = (float)$it['jumlah'] ? $it['realisasi'] / $it['jumlah'] * 100 : 0; $lebih = $it['realisasi'] > $it['jumlah'] + 0.5;
      if ($it['kelompok'] !== $kel): $kel = $it['kelompok']; if ($kel): $sub = array_filter($items, fn($x) => $x['kelompok'] === $kel); ?>
      <tr class="grup-head"><td colspan="3"><?= e($kel) ?></td><td class="num-col"><?= rupiah(array_sum(array_column($sub, 'jumlah')), false) ?></td><td class="num-col"><?= rupiah(array_sum(array_column($sub, 'realisasi')), false) ?></td><td colspan="2"></td></tr>
    <?php endif; endif; ?>
      <tr>
        <td><?= ++$no ?></td>
        <td><?= e($it['uraian']) ?>
          <?php if (!empty($perItem[(int)$it['id']])): ?><details class="mt-1"><summary class="sub"><?= (int)$it['n'] ?> pengeluaran</summary>
            <?php foreach ($perItem[(int)$it['id']] as $t): ?><div class="sub d-flex justify-content-between gap-3"><span><?= $t['tanggal'] ? tgl_pendek($t['tanggal']) : bulan_label($t['bulan']) ?> · <?= e($t['uraian']) ?><?= $t['vendor'] ? ' · ' . e($t['vendor']) : '' ?></span><span class="tnum"><?= rupiah($t['biaya']) ?></span></div><?php endforeach; ?>
          </details><?php endif; ?></td>
        <td class="num-col small text-body-secondary"><?php if ($it['qty'] !== null): ?><?= angka($it['qty']) ?> <?= e($it['satuan']) ?><?= $it['harga'] !== null ? ' × ' . rupiah($it['harga'], false) : '' ?><?php endif; ?></td>
        <td class="num-col"><?= rupiah($it['jumlah'], false) ?></td>
        <td class="num-col fw-semibold"><?= (float)$it['realisasi'] ? rupiah($it['realisasi'], false) : '<span class="text-body-secondary">–</span>' ?></td>
        <td class="num-col <?= $lebih ? 'text-danger fw-semibold' : '' ?>"><?= rupiah($it['jumlah'] - $it['realisasi'], false) ?></td>
        <td><div class="bar-h"><span style="width:<?= min(100, round($pct, 1)) ?>%;<?= $lebih ? 'background:#c0392b' : '' ?>"></span></div><div class="sub"><?= persen($pct, 0) ?><?= $lebih ? ' · melebihi RAB' : '' ?></div></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
    <tfoot><tr class="fw-semibold"><td></td><td>Total</td><td></td><td class="num-col"><?= rupiah($totRab, false) ?></td><td class="num-col"><?= rupiah($totReal, false) ?></td><td class="num-col <?= $totReal > $totRab ? 'text-danger' : '' ?>"><?= rupiah($totRab - $totReal, false) ?></td><td><?= persen($pctTot, 0) ?></td></tr></tfoot>
  </table></div>
</div></div>

<div class="card mb-3"><div class="card-body">
  <div class="card-title-row"><h2><?= $semua ? 'Semua pengeluaran pos ini' : 'Pengeluaran yang belum dikaitkan ke item RAB' ?></h2>
    <a class="small" href="rab.php?pos=<?= $posId ?><?= $semua ? '' : '&semua=1' ?>"><?= $semua ? 'Hanya yang belum dikaitkan' : 'Tampilkan semua (ubah kaitan)' ?></a></div>
  <?php if (!$trx): ?><p class="text-body-secondary mb-0"><?= $semua ? 'Belum ada pengeluaran di pos ini.' : 'Semua pengeluaran pos ini sudah dikaitkan ke item RAB.' ?></p><?php else: ?>
  <p class="sub">Pilih item RAB untuk tiap pengeluaran. Pilihan yang sudah terisi adalah <b>tebakan</b> dari kemiripan uraian; periksa lalu klik Simpan kaitan. Pengeluaran yang memang di luar RAB biarkan "— di luar RAB —".</p>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="pos" value="<?= $posId ?>"><input type="hidden" name="aksi" value="kaitkan"><?php if ($semua): ?><input type="hidden" name="semua" value="1"><?php endif; ?>
    <div class="table-responsive"><table class="table table-sm align-middle">
      <thead><tr><th>Tanggal</th><th>Uraian</th><th class="num-col">Biaya</th><th style="min-width:260px">Item RAB</th></tr></thead>
      <tbody><?php foreach ($trx as $t): $pilih = $t['rab_item_id'] ? (int)$t['rab_item_id'] : rab_tebak($t, $items); $tebak = !$t['rab_item_id'] && $pilih; ?>
        <tr><td class="text-nowrap"><?= $t['tanggal'] ? tgl_pendek($t['tanggal']) : bulan_label($t['bulan']) ?><div class="sub"><?= e($t['no_bukti']) ?></div></td>
          <td><?= e($t['uraian']) ?><div class="sub"><?= e($t['akun_nama']) ?><?= $t['subkelompok'] ? ' · ' . e($t['subkelompok']) : '' ?><?= $t['vendor'] ? ' · ' . e($t['vendor']) : '' ?></div></td>
          <td class="num-col"><?= rupiah($t['biaya']) ?></td>
          <td><select name="kait[<?= (int)$t['id'] ?>]" class="form-select form-select-sm<?= $tebak ? ' border-warning' : '' ?>" <?= boleh_ubah() ? '' : 'disabled' ?>><option value="0">— di luar RAB —</option>
            <?php $kg = false; foreach ($items as $it): if ($it['kelompok'] !== $kg): if ($kg !== false) echo '</optgroup>'; $kg = $it['kelompok']; echo '<optgroup label="' . e($kg ?: 'Tanpa kelompok') . '">'; endif; ?>
              <option value="<?= (int)$it['id'] ?>"<?= $pilih === (int)$it['id'] ? ' selected' : '' ?>><?= e($it['uraian']) ?> (<?= rupiah($it['jumlah']) ?>)</option>
            <?php endforeach; if ($kg !== false) echo '</optgroup>'; ?></select><?= $tebak ? '<div class="sub text-warning-emphasis">tebakan, belum disimpan</div>' : '' ?></td></tr>
      <?php endforeach; ?></tbody>
    </table></div>
    <?php if (boleh_ubah()): ?><button class="btn btn-primary"><i class="bi bi-link-45deg me-1"></i>Simpan kaitan</button><?php endif; ?>
  </form>
  <?php endif; ?>
</div></div>
<?php endif; ?>

<?php if (boleh_ubah()): ?>
<div class="card"><div class="card-body">
  <div class="card-title-row"><h2><?= $rab ? 'Ganti file RAB' : 'Unggah file RAB' ?></h2><a class="small" href="rab.php?template=1">Unduh template RAB</a></div>
  <form method="post" enctype="multipart/form-data" class="row g-2 align-items-end"><?= csrf_field() ?><input type="hidden" name="pos" value="<?= $posId ?>"><input type="hidden" name="aksi" value="unggah">
    <div class="col-md-8"><input type="file" name="rab" class="form-control" accept=".xlsx" required></div>
    <div class="col-md-4 d-flex gap-2"><button class="btn btn-primary"><i class="bi bi-upload me-1"></i><?= $rab ? 'Ganti RAB' : 'Unggah RAB' ?></button></div>
  </form>
  <p class="sub mt-2 mb-0">File Excel (.xlsx) dengan kolom <b>Uraian</b> (atau Nama Barang) dan <b>Jumlah/Total</b>; kolom Qty, Satuan, Harga opsional. Baris tanpa nominal dibaca sebagai judul kelompok, baris TOTAL dilewati.<?= $rab ? ' Saat diganti, kaitan pengeluaran ke item dengan uraian yang sama tetap dipertahankan.' : '' ?></p>
  <?php if ($rab): ?><form method="post" class="mt-3"><?= csrf_field() ?><input type="hidden" name="pos" value="<?= $posId ?>"><button class="btn btn-outline-danger btn-sm" name="aksi" value="hapus" data-confirm="Hapus RAB pos ini? Pengeluaran tidak ikut terhapus."><i class="bi bi-trash me-1"></i>Hapus RAB</button></form><?php endif; ?>
</div></div>
<?php endif; ?>
<?php endif; ?>
<?php require __DIR__ . '/inc/footer.php';
