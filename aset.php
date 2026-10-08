<?php
// Register aset (pengganti sheet ASET ALL)
require_once __DIR__ . '/inc/auth.php';
$me = require_login();
$tahun = preg_match('/^\d{4}$/', $_GET['tahun'] ?? '') ? $_GET['tahun'] : (val('SELECT MAX(YEAR(tanggal)) FROM aset_beli') ?: date('Y'));
$kel = trim($_GET['kelompok'] ?? '');
$par = [$tahun . '-01-01', $tahun . '-12-31']; $w = '';
if ($kel !== '') { $w = ' AND b.kelompok = ?'; $par[] = $kel; }
$list = rows('SELECT b.*, (SELECT COALESCE(SUM(i.qty * i.harga),0) FROM aset_item i WHERE i.beli_id = b.id) AS subtotal FROM aset_beli b WHERE b.tanggal BETWEEN ? AND ?' . $w . ' ORDER BY b.kelompok, b.tanggal, b.id', $par);
$items = [];
if ($list) foreach (rows('SELECT * FROM aset_item WHERE beli_id IN (' . implode(',', array_map(fn($b) => (int)$b['id'], $list)) . ') ORDER BY id') as $i) $items[(int)$i['beli_id']][] = $i;
$byKel = []; foreach ($list as $b) { $b['total'] = (float)$b['subtotal'] + (float)$b['ongkir'] + (float)$b['biaya_lain'] - (float)$b['diskon']; $byKel[$b['kelompok']][] = $b; }
$grand = array_sum(array_map(fn($g) => array_sum(array_column($g, 'total')), $byKel));

if (($_GET['export'] ?? '') === 'xlsx') {
    require_once __DIR__ . '/inc/xlsx.php';
    $x = new Xlsx(); $s = $x->sheet('ASET ' . $tahun);
    $s->cols([5, 12, 52, 8, 9, 15, 14, 16, 26]);
    $s->row(['LAPORAN ASET ' . strtoupper(APP_UNIT)], 1); $s->row(['Tahun ' . $tahun], 9); $s->row([]);
    $h = 0; $refs = [];
    foreach ($byKel as $k => $grp) {
        $s->row([['v' => chr(65 + $h++), 's' => 12], ['v' => '', 's' => 12], ['v' => 'LAPORAN ' . strtoupper($k), 's' => 12], ['v' => '', 's' => 12], ['v' => '', 's' => 12], ['v' => '', 's' => 12], ['v' => '', 's' => 12], ['v' => '', 's' => 12], ['v' => '', 's' => 12]]);
        $s->row(['NO', 'TANGGAL', 'URAIAN', 'QTY', 'SATUAN', 'HARGA', 'DISKON', 'BIAYA', 'TOKO / OLEH'], 2);
        $sub = []; $no = 0;
        foreach ($grp as $b) {
            $first = count($s->rows) + 1;
            foreach ($items[(int)$b['id']] ?? [] as $j => $i) { $rn = count($s->rows) + 1; $s->row([$j ? '' : ++$no, $j ? '' : tgl_pendek($b['tanggal']), $i['nama'], ['v' => (float)$i['qty'], 's' => 5], (string)$i['satuan'], ['v' => (float)$i['harga'], 's' => 4], '', ['v' => (float)$i['qty'] * (float)$i['harga'], 's' => 4, 'f' => "D$rn*F$rn"], $j ? '' : trim($b['toko'] . ($b['pic'] ? ' – ' . $b['pic'] : ''))], 3); }
            if ((float)$b['ongkir']) $s->row(['', '', 'Ongkos kirim', '', '', '', '', ['v' => (float)$b['ongkir'], 's' => 4], ''], 3);
            if ((float)$b['biaya_lain']) $s->row(['', '', 'Biaya layanan / admin', '', '', '', '', ['v' => (float)$b['biaya_lain'], 's' => 4], ''], 3);
            $rd = count($s->rows) + 1;
            if ((float)$b['diskon']) $s->row(['', '', 'Diskon', '', '', '', ['v' => (float)$b['diskon'], 's' => 4], '', ''], 3);
            $last = count($s->rows);
            $s->row(['', '', ['v' => 'Subtotal ' . $b['no_bukti'], 's' => 8], '', '', '', '', ['v' => $b['total'], 's' => 7, 'f' => "SUM(H$first:H$last)-SUM(G$first:G$last)"], '']);
            $sub[] = 'H' . count($s->rows);
        }
        $s->row(['', '', ['v' => 'Total Keseluruhan ' . $k, 's' => 8], '', '', '', '', ['v' => array_sum(array_column($grp, 'total')), 's' => 7, 'f' => 'SUM(' . implode(',', $sub) . ')'], '']);
        $refs[] = 'H' . count($s->rows);
        $s->row([]);
    }
    if ($refs) $s->row(['', '', ['v' => 'TOTAL SEMUA ASET ' . $tahun, 's' => 8], '', '', '', '', ['v' => $grand, 's' => 7, 'f' => 'SUM(' . implode(',', $refs) . ')'], '']);
    $x->download('Aset-' . $tahun . '.xlsx');
}

$tahunList = array_column(rows('SELECT DISTINCT YEAR(tanggal) t FROM aset_beli ORDER BY t DESC'), 't');
if (!in_array($tahun, $tahunList)) $tahunList[] = $tahun;
$kelList = array_unique(array_merge(KELOMPOK_ASET, array_column(rows('SELECT DISTINCT kelompok FROM aset_beli'), 'kelompok')));
$title = 'Register Aset';
require __DIR__ . '/inc/header.php';
?>
<div class="page-head d-flex flex-wrap justify-content-between align-items-end gap-3">
  <div><h1>Register Aset</h1><p>Pembelian peralatan & inventaris tahun <?= e($tahun) ?> · <b class="text-body"><?= rupiah($grand) ?></b></p></div>
  <div class="d-flex gap-2 flex-wrap">
    <form method="get" class="d-flex gap-2 m-0"><select name="tahun" class="form-select" onchange="this.form.submit()"><?php foreach ($tahunList as $t): ?><option<?= (string)$t === (string)$tahun ? ' selected' : '' ?>><?= e($t) ?></option><?php endforeach; ?></select>
      <select name="kelompok" class="form-select" onchange="this.form.submit()"><option value="">Semua kelompok</option><?php foreach ($kelList as $k): ?><option<?= $k === $kel ? ' selected' : '' ?>><?= e($k) ?></option><?php endforeach; ?></select></form>
    <a href="<?= e(url_ganti(['export' => 'xlsx', 'tahun' => $tahun])) ?>" class="btn btn-light"><i class="bi bi-file-earmark-excel me-1"></i>Excel</a>
    <?php if (boleh_ubah()): ?><a href="aset_form.php" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i>Catat aset</a><?php endif; ?>
  </div>
</div>
<?php if (!$byKel): ?><div class="card"><div class="card-body text-center text-body-secondary py-5"><i class="bi bi-box2" style="font-size:2rem"></i><p class="mt-2 mb-0">Belum ada aset tercatat di <?= e($tahun) ?>.</p></div></div><?php endif; ?>
<?php foreach ($byKel as $k => $grp): ?>
<div class="card mb-3"><div class="card-body">
  <div class="card-title-row"><h2><?= e($k) ?></h2><span class="pill-sum" style="background:var(--soft)"><?= rupiah(array_sum(array_column($grp, 'total'))) ?></span></div>
  <div class="table-responsive"><table class="table table-sm align-middle">
    <thead><tr><th>Tanggal</th><th>Barang</th><th>Toko / oleh</th><th class="num-col">Biaya lain</th><th class="num-col">Diskon</th><th class="num-col">Total</th><th></th></tr></thead>
    <tbody><?php foreach ($grp as $b): ?>
      <tr><td class="text-nowrap"><?= tgl_pendek($b['tanggal']) ?><div class="sub"><?= e($b['no_bukti']) ?></div></td>
        <td><?php foreach ($items[(int)$b['id']] ?? [] as $i): ?><div class="small"><?= e($i['nama']) ?> <span class="text-body-secondary">· <?= angka($i['qty']) ?> <?= e($i['satuan']) ?> × <?= rupiah($i['harga']) ?></span></div><?php endforeach; ?></td>
        <td class="small"><?= e($b['toko']) ?><div class="sub"><?= e($b['pic']) ?></div></td>
        <td class="num-col small"><?= (float)$b['ongkir'] + (float)$b['biaya_lain'] ? rupiah((float)$b['ongkir'] + (float)$b['biaya_lain']) : '' ?></td>
        <td class="num-col small text-success"><?= (float)$b['diskon'] ? '−' . rupiah($b['diskon']) : '' ?></td>
        <td class="num-col fw-semibold"><?= rupiah($b['total']) ?></td>
        <td class="text-end"><?php if (boleh_ubah()): ?><a href="aset_form.php?id=<?= $b['id'] ?>" class="btn btn-sm btn-light">Ubah</a><?php endif; ?></td></tr>
    <?php endforeach; ?></tbody>
  </table></div>
</div></div>
<?php endforeach; ?>
<?php require __DIR__ . '/inc/footer.php';
