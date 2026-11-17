<?php
// Antrean pembayaran: pengajuan dana yang disetujui di SIKENDALI / SIPROYEK menunggu dibayar Finance.
require_once __DIR__ . '/inc/auth.php';
$me = require_login();
$bulan = bulan_aktif();
$tab = ($_GET['tab'] ?? '') === 'lunas' ? 'lunas' : 'antre';
$auto = boleh_ubah() ? sk_otomatis_rentang() : null;
$autoSp = boleh_ubah() ? sp_otomatis_rentang() : null;

$sel = 'SELECT t.*, a.nama AS akun_nama, p.nama AS pos_nama, (SELECT COUNT(*) FROM lampiran l WHERE l.ref_tipe = \'bayar\' AND l.ref_id = t.id) AS n_bukti, u.nama AS pembayar
        FROM transaksi t JOIN akun a ON a.id = t.akun_id JOIN pos p ON p.id = t.pos_id LEFT JOIN users u ON u.id = t.dibayar_oleh';
$antre = rows($sel . " WHERE t.status_bayar = 'belum' ORDER BY t.tanggal, t.id");
$lunas = rows($sel . " WHERE t.sumber IN ('sk_pengajuan', 'sp_dana') AND t.status_bayar = 'dibayar' AND t.tgl_bayar BETWEEN ? AND ? ORDER BY t.tgl_bayar DESC, t.dibayar_at DESC", [$bulan . '-01', date('Y-m-t', strtotime($bulan . '-01'))]);
$totAntre = array_sum(array_map(fn($t) => (float)$t['biaya'], $antre));
$totLunas = array_sum(array_map(fn($t) => (float)($t['nominal_bayar'] ?? $t['biaya']), $lunas));
$lama = array_filter($antre, fn($t) => $t['tanggal'] && strtotime($t['tanggal']) < strtotime('-7 days'));

if (($_GET['export'] ?? '') === 'xlsx') {
    require_once __DIR__ . '/inc/xlsx.php';
    $x = new Xlsx();
    $s = $x->sheet('Menunggu pembayaran'); $s->cols([20, 12, 46, 24, 26, 16, 34]);
    $s->row(['Pengajuan dana menunggu pembayaran'], 1); $s->row(['Per ' . tgl(date('Y-m-d'))], 11); $s->row([]);
    $s->row(['No. Pengajuan', 'Tanggal', 'Uraian', 'Pos', 'Vendor', 'Nominal', 'Keterangan'], 2);
    foreach ($antre as $t) $s->row([$t['no_bukti'], tgl_pendek($t['tanggal']), $t['uraian'], $t['pos_nama'] . ' · ' . $t['akun_nama'], (string)$t['vendor'], ['v' => (float)$t['biaya'], 's' => 4], (string)$t['sumber_info']], 3);
    $s->row(['', '', '', '', ['v' => 'TOTAL', 's' => 8], ['v' => $totAntre, 's' => 7], '']);
    $s = $x->sheet('Dibayar ' . bulan_label($bulan)); $s->cols([20, 12, 46, 26, 16, 14, 26, 20]);
    $s->row(['Pembayaran ' . bulan_label($bulan)], 1); $s->row([]);
    $s->row(['No. Pengajuan', 'Tgl bayar', 'Uraian', 'Vendor', 'Dibayar', 'Metode', 'Rekening tujuan', 'Oleh'], 2);
    foreach ($lunas as $t) $s->row([$t['no_bukti'], tgl_pendek($t['tgl_bayar']), $t['uraian'], (string)$t['vendor'], ['v' => (float)($t['nominal_bayar'] ?? $t['biaya']), 's' => 4], (string)$t['metode_bayar'], (string)$t['rekening_bayar'], (string)$t['pembayar']], 3);
    $s->row(['', '', '', ['v' => 'TOTAL', 's' => 8], ['v' => $totLunas, 's' => 7], '', '', '']);
    $x->download('Pembayaran-' . $bulan . '.xlsx');
}

$title = 'Pembayaran';
require __DIR__ . '/inc/header.php';
?>
<div class="page-head d-flex flex-wrap justify-content-between align-items-end gap-3">
  <div><h1>Pembayaran</h1><p>Pengajuan dana yang sudah disetujui di SIKENDALI dan SIPROYEK masuk ke sini secara otomatis. Bayar, lalu unggah bukti bayarnya.</p></div>
  <a href="<?= e(url_ganti(['export' => 'xlsx'])) ?>" class="btn btn-light"><i class="bi bi-file-earmark-excel me-1"></i>Excel</a>
</div>
<?php if ($auto && $auto['baru']): ?><div class="alert alert-success"><i class="bi bi-link-45deg me-1"></i><?= $auto['baru'] ?> pengajuan baru dari SIKENDALI masuk antrean.</div><?php endif; ?>
<?php if ($autoSp && $autoSp['baru']): ?><div class="alert alert-success"><i class="bi bi-building-gear me-1"></i><?= $autoSp['baru'] ?> pengajuan baru dari SIPROYEK masuk antrean.</div><?php endif; ?>
<?php if (!sk_aktif() && !sp_aktif()): ?><div class="alert alert-warning">SIKENDALI dan SIPROYEK belum disambungkan, jadi antrean belum terisi otomatis. Lihat menu <a href="sikendali.php">Tarik SIKENDALI</a> dan <a href="siproyek.php">Tarik SIPROYEK</a>.</div><?php endif; ?>

<div class="row g-3 mb-3">
  <div class="col-sm-6 col-xl-3"><a href="pembayaran.php" class="kpi<?= $antre ? ' hot' : '' ?>"><div class="kpi-top">Menunggu dibayar <span class="kpi-ico"><i class="bi bi-hourglass-split"></i></span></div><div class="kpi-val"><?= rupiah_ringkas($totAntre) ?></div><div class="kpi-foot"><?= count($antre) ?> pengajuan</div></a></div>
  <div class="col-sm-6 col-xl-3"><div class="kpi"><div class="kpi-top">Lebih dari 7 hari <span class="kpi-ico"><i class="bi bi-alarm"></i></span></div><div class="kpi-val"><?= count($lama) ?></div><div class="kpi-foot"><?= $lama ? rupiah(array_sum(array_map(fn($t) => (float)$t['biaya'], $lama))) : 'tidak ada yang tertunda lama' ?></div></div></div>
  <div class="col-sm-6 col-xl-3"><a href="pembayaran.php?tab=lunas&bulan=<?= $bulan ?>" class="kpi"><div class="kpi-top">Dibayar <?= label_bulan_pendek($bulan) ?> <span class="kpi-ico"><i class="bi bi-check2-circle"></i></span></div><div class="kpi-val"><?= rupiah_ringkas($totLunas) ?></div><div class="kpi-foot"><?= count($lunas) ?> pembayaran</div></a></div>
  <div class="col-sm-6 col-xl-3"><div class="kpi"><div class="kpi-top">Tanpa bukti <span class="kpi-ico"><i class="bi bi-paperclip"></i></span></div><div class="kpi-val"><?= count(array_filter($lunas, fn($t) => !$t['n_bukti'])) ?></div><div class="kpi-foot">pembayaran bulan ini</div></div></div>
</div>

<div class="seg mb-3"><a href="pembayaran.php" class="<?= $tab === 'antre' ? 'active' : '' ?>">Menunggu dibayar (<?= count($antre) ?>)</a><a href="pembayaran.php?tab=lunas&bulan=<?= $bulan ?>" class="<?= $tab === 'lunas' ? 'active' : '' ?>">Sudah dibayar · <?= bulan_label($bulan) ?></a></div>

<div class="card"><div class="card-body">
<?php if ($tab === 'antre'): ?>
  <?php if (!$antre): ?><div class="text-center text-body-secondary py-5"><i class="bi bi-check2-all" style="font-size:2rem"></i><p class="mt-2 mb-0">Semua pengajuan sudah dibayar.</p></div><?php else: ?>
  <div class="table-responsive"><table class="table table-hover align-middle">
    <thead><tr><th>Disetujui</th><th>Pengajuan</th><th>Pos · Akun</th><th>Vendor</th><th class="num-col">Nominal</th><th>Menunggu</th><th></th></tr></thead>
    <tbody><?php foreach ($antre as $t): $hari = $t['tanggal'] ? (int)floor((time() - strtotime($t['tanggal'])) / 86400) : 0; ?>
      <tr>
        <td class="text-nowrap"><?= tgl_pendek($t['tanggal']) ?><div class="sub"><?= e($t['no_bukti']) ?></div></td>
        <td style="min-width:220px"><span class="fw-medium"><?= e($t['uraian']) ?></span><div class="sub"><?= ($s = sistem_asal($t['sumber'])) ? '<span class="chip">' . e($s) . '</span> ' : '' ?><?= e($t['sumber_info']) ?></div></td>
        <td class="small"><?= e($t['pos_nama']) ?><div class="sub"><?= e($t['akun_nama']) ?> · <?= bulan_label($t['bulan']) ?></div></td>
        <td class="small"><?= e($t['vendor']) ?><div class="sub"><?= e($t['pic']) ?></div></td>
        <td class="num-col fw-semibold"><?= rupiah($t['biaya']) ?></td>
        <td><span class="status <?= $hari > 7 ? 'bad' : ($hari > 3 ? 'warn' : 'muted') ?>"><?= $hari ?> hari</span></td>
        <td class="text-end"><a href="bayar.php?id=<?= $t['id'] ?>" class="btn btn-sm btn-primary"><?= boleh_ubah() ? 'Bayar' : 'Lihat' ?></a></td>
      </tr>
    <?php endforeach; ?></tbody>
    <tfoot><tr><th colspan="4" class="text-end">Total menunggu</th><th class="num-col"><?= rupiah($totAntre) ?></th><td colspan="2"></td></tr></tfoot>
  </table></div>
  <?php endif; ?>
<?php else: ?>
  <?php if (!$lunas): ?><p class="text-body-secondary mb-0">Belum ada pembayaran di <?= bulan_label($bulan) ?>.</p><?php else: ?>
  <div class="table-responsive"><table class="table table-hover align-middle">
    <thead><tr><th>Tgl bayar</th><th>Pengajuan</th><th>Vendor / rekening</th><th class="num-col">Dibayar</th><th>Metode</th><th>Bukti</th><th></th></tr></thead>
    <tbody><?php foreach ($lunas as $t): ?>
      <tr>
        <td class="text-nowrap"><?= tgl_pendek($t['tgl_bayar']) ?><div class="sub"><?= e($t['pembayar']) ?></div></td>
        <td><span class="fw-medium"><?= e($t['uraian']) ?></span><div class="sub"><?= e($t['no_bukti']) ?> · <?= e($t['pos_nama']) ?></div></td>
        <td class="small"><?= e($t['vendor']) ?><div class="sub"><?= e($t['rekening_bayar']) ?></div></td>
        <td class="num-col fw-semibold"><?= rupiah($t['nominal_bayar'] ?? $t['biaya']) ?><div><?= chip_bayar($t) ?><?= $t['sk_tulis'] === 'gagal' ? ' <span class="status bad" title="' . e($t['sk_tulis_pesan']) . '">belum terkirim ke ' . e(sistem_asal($t['sumber']) ?? 'sistem asal') . '</span>' : '' ?></div></td>
        <td class="small"><?= e($t['metode_bayar']) ?></td>
        <td><?= $t['n_bukti'] ? '<span class="chip"><i class="bi bi-paperclip"></i>' . $t['n_bukti'] . ' file</span>' : '<span class="status bad">belum ada</span>' ?></td>
        <td class="text-end"><a href="bayar.php?id=<?= $t['id'] ?>" class="btn btn-sm btn-light">Lihat</a></td>
      </tr>
    <?php endforeach; ?></tbody>
    <tfoot><tr><th colspan="3" class="text-end">Total dibayar</th><th class="num-col"><?= rupiah($totLunas) ?></th><td colspan="3"></td></tr></tfoot>
  </table></div>
  <?php endif; ?>
<?php endif; ?>
</div></div>
<?php require __DIR__ . '/inc/footer.php';
