<?php
// Tren & perbandingan antarbulan per pos / per akun
require_once __DIR__ . '/inc/auth.php';
$me = require_login();
$bulan = bulan_aktif();
$n = in_array((int)($_GET['n'] ?? 6), [3, 6, 12], true) ? (int)($_GET['n'] ?? 6) : 6;
$posId = (int)($_GET['pos'] ?? 0);
$bulanList = []; for ($i = $n - 1; $i >= 0; $i--) $bulanList[] = bulan_geser($bulan, -$i);
$awal = $bulanList[0];

if ($posId) {
    $label = []; foreach (rows('SELECT id, grup, nama FROM akun WHERE pos_id = ? ORDER BY urutan, id', [$posId]) as $a) $label[(int)$a['id']] = label_akun($a);
    $data = rows('SELECT akun_id k, bulan, SUM(biaya) t FROM transaksi WHERE pos_id = ? AND bulan BETWEEN ? AND ? GROUP BY akun_id, bulan', [$posId, $awal, $bulan]);
    $judul = val('SELECT nama FROM pos WHERE id = ?', [$posId]);
} else {
    $label = []; foreach (daftar_pos() as $p) $label[(int)$p['id']] = $p['nama'];
    $data = rows('SELECT pos_id k, bulan, SUM(biaya) t FROM transaksi WHERE bulan BETWEEN ? AND ? GROUP BY pos_id, bulan', [$awal, $bulan]);
    $judul = 'Semua pos';
}
$m = []; foreach ($data as $r) $m[(int)$r['k']][$r['bulan']] = (float)$r['t'];
$tot = array_fill_keys($bulanList, 0.0);
foreach ($m as $k => $vals) foreach ($vals as $b => $v) $tot[$b] += $v;
$barisTampil = array_filter(array_keys($label), fn($k) => !empty($m[$k]));

if (($_GET['export'] ?? '') === 'xlsx') {
    require_once __DIR__ . '/inc/xlsx.php';
    $x = new Xlsx(); $s = $x->sheet('Tren');
    $s->cols(array_merge([46], array_fill(0, $n + 2, 15)));
    $s->row(['Tren pengeluaran – ' . $judul], 1); $s->row([bulan_label($awal) . ' s.d. ' . bulan_label($bulan)], 11); $s->row([]);
    $s->row(array_merge([$posId ? 'Akun' : 'Pos'], array_map('bulan_label', $bulanList), ['Total', 'Rata-rata']), 2);
    foreach ($barisTampil as $k) { $v = array_map(fn($b) => $m[$k][$b] ?? 0, $bulanList); $s->row(array_merge([$label[$k]], array_map(fn($x) => ['v' => $x, 's' => 4], $v), [['v' => array_sum($v), 's' => 7], ['v' => array_sum($v) / $n, 's' => 4]]), 3); }
    $s->row(array_merge([['v' => 'TOTAL', 's' => 8]], array_map(fn($x) => ['v' => $x, 's' => 7], array_values($tot)), [['v' => array_sum($tot), 's' => 7], ['v' => array_sum($tot) / $n, 's' => 7]]));
    $x->download('Tren-' . $bulan . '.xlsx');
}

$grafik = []; foreach ($tot as $b => $v) $grafik[label_bulan_pendek($b)] = $v;
$title = 'Tren & Perbandingan';
require __DIR__ . '/inc/header.php';
?>
<div class="page-head d-flex flex-wrap justify-content-between align-items-end gap-3">
  <div><h1>Tren & Perbandingan</h1><p><?= e($judul) ?> · <?= bulan_label($awal) ?> s.d. <?= bulan_label($bulan) ?></p></div>
  <div class="d-flex gap-2 flex-wrap align-items-center">
    <div class="seg"><?php foreach ([3, 6, 12] as $o): ?><a href="<?= e(url_ganti(['n' => $o])) ?>" class="<?= $n === $o ? 'active' : '' ?>"><?= $o ?> bln</a><?php endforeach; ?></div>
    <form method="get" class="m-0"><input type="hidden" name="n" value="<?= $n ?>"><input type="hidden" name="bulan" value="<?= e($bulan) ?>"><select name="pos" class="form-select" onchange="this.form.submit()"><option value="">Semua pos</option><?php foreach (daftar_pos() as $p): ?><option value="<?= $p['id'] ?>"<?= $posId === (int)$p['id'] ? ' selected' : '' ?>><?= e($p['nama']) ?> (per akun)</option><?php endforeach; ?></select></form>
    <a href="<?= e(url_ganti(['export' => 'xlsx'])) ?>" class="btn btn-light"><i class="bi bi-file-earmark-excel me-1"></i>Excel</a>
  </div>
</div>
<div class="card mb-3"><div class="card-body"><?= grafik_batang($grafik, label_bulan_pendek($bulan), bulan_label($bulan)) ?></div></div>
<div class="card"><div class="card-body">
  <div class="table-responsive"><table class="table table-sm align-middle">
    <thead><tr><th><?= $posId ? 'Akun' : 'Pos' ?></th><?php foreach ($bulanList as $b): ?><th class="num-col"><?= label_bulan_pendek($b) ?> <?= substr($b, 2, 2) ?></th><?php endforeach; ?><th class="num-col">Rata-rata</th><th class="num-col">vs bln lalu</th></tr></thead>
    <tbody>
    <?php foreach ($barisTampil as $k): $v = array_map(fn($b) => $m[$k][$b] ?? 0, $bulanList); ?>
      <tr><td><?= $posId ? e($label[$k]) : '<a href="tren.php?pos=' . $k . '&n=' . $n . '&bulan=' . $bulan . '">' . e($label[$k]) . '</a>' ?></td>
        <?php foreach ($v as $x): ?><td class="num-col<?= $x ? '' : ' text-body-secondary' ?>"><?= rupiah($x, false) ?></td><?php endforeach; ?>
        <td class="num-col text-body-secondary"><?= rupiah(array_sum($v) / $n, false) ?></td>
        <td class="num-col"><?= trend_badge($v[$n - 1], $v[$n - 2] ?? null) ?></td></tr>
    <?php endforeach; if (!$barisTampil): ?><tr><td colspan="<?= $n + 3 ?>" class="text-body-secondary">Belum ada data pada rentang ini.</td></tr><?php endif; ?>
    </tbody>
    <tfoot><tr class="fw-semibold"><td>Total</td><?php foreach ($tot as $x): ?><td class="num-col"><?= rupiah($x, false) ?></td><?php endforeach; ?><td class="num-col"><?= rupiah(array_sum($tot) / $n, false) ?></td><td class="num-col"><?= trend_badge(end($tot), $tot[$bulanList[$n - 2]] ?? null) ?></td></tr></tfoot>
  </table></div>
</div></div>
<?php require __DIR__ . '/inc/footer.php';
