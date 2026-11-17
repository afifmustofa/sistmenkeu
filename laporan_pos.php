<?php
// Laporan rincian per pos (pengganti sheet LM_DAPUR, LM_LAUNDRY, LM_OPERASIONAL, dll.)
require_once __DIR__ . '/inc/auth.php';
$me = require_login();
$bulan = bulan_aktif();
$posList = daftar_pos();
$posId = (int)($_GET['pos'] ?? ($posList[0]['id'] ?? 0));
$pos = row('SELECT * FROM pos WHERE id = ?', [$posId]);
if (!$pos) { flash('Pos tidak ditemukan.', 'danger'); redirect('rekap.php'); }

$auto = sk_otomatis($bulan); sp_otomatis($bulan);
if (($_GET['export'] ?? '') === 'xlsx') {
    require_once __DIR__ . '/inc/export.php';
    export_bulanan($bulan, $posId)->download('Laporan-' . $pos['kode'] . '-' . $bulan . '.xlsx');
}
$blok = rincian_pos($bulan, $posId);
$total = array_sum(array_column($blok, 'total'));
$prev = (float)val('SELECT COALESCE(SUM(biaya),0) FROM transaksi WHERE bulan = ? AND pos_id = ?', [bulan_geser($bulan, -1), $posId]);
$per = periode($bulan);
$tutup = bulan_tutup($bulan);
$isiPos = []; foreach (rows('SELECT pos_id, SUM(biaya) t FROM transaksi WHERE bulan = ? GROUP BY pos_id', [$bulan]) as $r) $isiPos[(int)$r['pos_id']] = (float)$r['t'];

$title = 'Laporan ' . $pos['nama'];
require __DIR__ . '/inc/header.php';
?>
<div class="kop"><h2>LAPORAN PENGELUARAN <?= e(strtoupper($pos['nama'] . ' ' . APP_UNIT)) ?></h2><div><?= e(bulan_label($bulan, true)) ?></div></div>
<div class="page-head d-flex flex-wrap justify-content-between align-items-end gap-3 no-print">
  <div><h1><?= e($pos['nama']) ?></h1><p>Laporan pengeluaran <?= bulan_label($bulan) ?> · <b class="text-body"><?= rupiah($total) ?></b> <?= trend_badge($total, $prev) ?></p></div>
  <div class="d-flex gap-2 flex-wrap">
    <?php if (val("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'rab'") && val('SELECT id FROM rab WHERE pos_id = ?', [$posId])): ?><a href="rab.php?pos=<?= $posId ?>" class="btn btn-light"><i class="bi bi-clipboard-data me-1"></i>RAB & realisasi</a><?php endif; ?>
    <a href="<?= e(url_ganti(['export' => 'xlsx'])) ?>" class="btn btn-light"><i class="bi bi-file-earmark-excel me-1"></i>Excel</a>
    <button type="button" class="btn btn-light" onclick="window.print()"><i class="bi bi-printer me-1"></i>Cetak</button>
    <?php if (boleh_ubah() && !$tutup): ?><a href="transaksi_form.php?pos=<?= $posId ?>&bulan=<?= $bulan ?>&kembali=<?= urlencode('laporan_pos.php?pos=' . $posId) ?>" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i>Catat</a><?php endif; ?>
  </div>
</div>
<div class="seg mb-3 no-print">
  <?php foreach ($posList as $p) if ($p['aktif'] || isset($isiPos[(int)$p['id']])): ?><a href="laporan_pos.php?pos=<?= $p['id'] ?>&bulan=<?= $bulan ?>" class="<?= (int)$p['id'] === $posId ? 'active' : '' ?>"><?= e($p['nama']) ?></a><?php endif; ?>
</div>
<?php if ($auto && ($auto['baru'] || $auto['ubah'])): ?><div class="alert alert-success no-print"><i class="bi bi-link-45deg me-1"></i>Otomatis ditarik dari SIKENDALI: <?= $auto['baru'] ?> data baru, <?= $auto['ubah'] ?> diperbarui.</div><?php endif; ?>

<div class="card"><div class="card-body">
  <div class="table-wrap"><table class="table table-sm lap-table">
    <thead><tr><th style="width:36px">No</th><th style="width:92px">Tanggal</th><th>Uraian</th><th class="num-col">Qty</th><th>Satuan</th><th class="num-col">Harga</th><th class="num-col">Biaya</th><th>Oleh</th><th>Vendor / Keterangan</th></tr></thead>
    <tbody>
    <?php $huruf = 0; foreach ($blok as $b): $a = $b['akun']; ?>
      <tr class="pos-head"><td><?= chr(65 + $huruf++ % 26) ?></td><td colspan="8"><?= e(strtoupper(label_akun($a))) ?>
        <?php if (boleh_ubah() && !$tutup): ?><a class="float-end small fw-normal no-print" href="transaksi_form.php?pos=<?= $posId ?>&akun=<?= $a['id'] ?>&bulan=<?= $bulan ?>&kembali=<?= urlencode('laporan_pos.php?pos=' . $posId) ?>"><i class="bi bi-plus"></i>catat</a><?php endif; ?></td></tr>
      <?php $no = 0; foreach ($b['sub'] as $sub => $list): if ($sub !== ''): ?><tr class="sub-head"><td></td><td colspan="8"><?= e($sub) ?></td></tr><?php endif; foreach ($list as $t): $no++; ?>
        <tr class="<?= str_starts_with($t['sumber'], 'sk_') ? 'baris-sk' : ($t['sumber'] === 'tagihan' ? 'baris-tagihan' : '') ?>">
          <td><?= $no ?></td><td class="text-nowrap"><?= tgl_pendek($t['tanggal']) ?></td>
          <td><?php if (boleh_ubah()): ?><a class="text-reset" href="<?= $t['sumber'] === 'tagihan' ? 'tagihan_form.php?id=' . (int)$t['tagihan_id'] : 'transaksi_form.php?id=' . $t['id'] . '&kembali=' . urlencode('laporan_pos.php?pos=' . $posId) ?>"><?= e($t['uraian']) ?></a><?php else: ?><?= e($t['uraian']) ?><?php endif; ?><?= str_starts_with($t['sumber'], 'sk_') ? ' <i class="bi bi-link-45deg text-success no-print" title="dari SIKENDALI"></i>' : '' ?></td>
          <td class="num-col"><?= $t['qty'] !== null ? angka($t['qty']) : '' ?></td><td><?= e($t['satuan']) ?></td>
          <td class="num-col"><?= $t['harga'] !== null ? rupiah($t['harga'], false) : '' ?><?= (float)$t['persen'] != 100 ? '<div class="sub">× ' . angka($t['persen']) . '%</div>' : '' ?></td>
          <td class="num-col"><?= rupiah($t['biaya'], false) ?></td>
          <td class="small"><?= e($t['pic']) ?></td>
          <td class="small"><?= e($t['vendor']) ?><?php if ($t['keterangan']): ?><div class="sub"><?= e($t['keterangan']) ?></div><?php endif; ?></td>
        </tr>
      <?php endforeach; endforeach; if (!$b['n']): ?><tr><td></td><td colspan="8" class="text-body-secondary small">Tidak ada pengeluaran.</td></tr><?php endif; ?>
      <tr class="subtot"><td></td><td colspan="5" class="text-end">Subtotal <?= e($a['nama']) ?></td><td class="num-col"><?= rupiah($b['total'], false) ?></td><td colspan="2"></td></tr>
    <?php endforeach; ?>
      <tr class="grand"><td></td><td colspan="5">GRANDTOTAL <?= e(strtoupper($pos['nama'])) ?></td><td class="num-col"><?= rupiah($total, false) ?></td><td colspan="2"></td></tr>
    </tbody>
  </table></div>
  <?php if ($pos['per_siswa'] && ($ps = per_siswa($total, $per, $pos['per_siswa'])) !== null): ?>
    <div class="panel-soft mt-3 small"><b>Catatan:</b> Jumlah siswa <?= $per['jumlah_siswa'] ?> · <?= $per['jumlah_hari'] ?> hari.
      <?= $pos['per_siswa'] === 'hari' ? 'Biaya per siswa per hari <b>' . rupiah($ps) . '</b> (≈ ' . rupiah($ps / 3) . ' per porsi, 3x makan) · per siswa per bulan <b>' . rupiah($total / $per['jumlah_siswa']) . '</b>.' : 'Biaya per siswa per bulan <b>' . rupiah($ps) . '</b>.' ?></div>
  <?php endif; ?>
</div></div>
<?php require __DIR__ . '/inc/footer.php';
