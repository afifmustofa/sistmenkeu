<?php
require_once __DIR__ . '/inc/auth.php';
require_once __DIR__ . '/inc/tagihan.php';
$me = require_login();
$bulan = bulan_aktif();
$lalu = bulan_geser($bulan, -1);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'salin') {
    csrf_check();
    try {
        wajib_buka($bulan);
        $src = rows('SELECT * FROM tagihan WHERE bulan = ? ORDER BY id', [$lalu]);
        if (!$src) throw new RuntimeException('Tidak ada tagihan di ' . bulan_label($lalu) . ' untuk disalin.');
        $ada = array_column(rows('SELECT nama FROM tagihan WHERE bulan = ?', [$bulan]), 'nama');
        db()->beginTransaction(); $n = 0;
        foreach ($src as $t) {
            if (in_array($t['nama'], $ada, true)) continue;
            $alok = array_map(fn($a) => [(int)$a['akun_id'], (float)$a['persen']], alokasi_tagihan((int)$t['id']));
            $tgl = $t['tanggal'] ? date('Y-m-d', strtotime($t['tanggal'] . ' +1 month')) : null;
            if ($tgl && substr($tgl, 0, 7) !== $bulan) $tgl = date('Y-m-t', strtotime($bulan . '-01'));
            simpan_tagihan(null, ['bulan' => $bulan, 'tanggal' => $tgl, 'nama' => $t['nama'], 'qty' => $t['qty'], 'satuan' => $t['satuan'], 'harga' => $t['harga'], 'total' => (float)$t['total'], 'vendor' => $t['vendor'], 'keterangan' => $t['keterangan'], 'rekening_id' => $t['rekening_id']], $alok, (int)$me['id']);
            $n++;
        }
        db()->commit();
        log_act("Salin $n tagihan dari " . bulan_label($lalu) . ' ke ' . bulan_label($bulan), 'tagihan');
        flash($n ? "$n tagihan disalin dari " . bulan_label($lalu) . '. Periksa dan sesuaikan nominal tiap tagihan dengan tagihan bulan ini.' : 'Semua tagihan bulan lalu sudah ada di bulan ini.', $n ? 'success' : 'info');
    } catch (RuntimeException $e) { if (db()->inTransaction()) db()->rollBack(); flash($e->getMessage(), 'danger'); }
    redirect('tagihan.php?bulan=' . $bulan);
}

$list = rows('SELECT t.*, (SELECT COUNT(*) FROM lampiran l WHERE l.ref_tipe = \'tagihan\' AND l.ref_id = t.id) n_lamp FROM tagihan t WHERE bulan = ? ORDER BY tanggal, id', [$bulan]);
$nLalu = (int)val('SELECT COUNT(*) FROM tagihan WHERE bulan = ?', [$lalu]);
$tutup = bulan_tutup($bulan);
$title = 'Tagihan Bersama';
require __DIR__ . '/inc/header.php';
?>
<div class="page-head d-flex flex-wrap justify-content-between align-items-end gap-3">
  <div><h1>Tagihan Bersama</h1><p>Tagihan yang dibagi ke beberapa pos (gas, listrik, internet Dapur–Laundry) · <?= bulan_label($bulan) ?></p></div>
  <?php if (!$tutup): ?><div class="d-flex gap-2 flex-wrap">
    <?php if ($nLalu): ?><form method="post" class="m-0"><?= csrf_field() ?><input type="hidden" name="bulan" value="<?= e($bulan) ?>"><button class="btn btn-light" name="aksi" value="salin" data-confirm="Salin <?= $nLalu ?> tagihan dari <?= bulan_label($lalu) ?>? Nominal ikut tersalin dan bisa diubah sesudahnya."><i class="bi bi-copy me-1"></i>Salin dari <?= bulan_label($lalu) ?></button></form><?php endif; ?>
    <a href="tagihan_form.php?bulan=<?= e($bulan) ?>" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i>Tagihan baru</a>
  </div><?php endif; ?>
</div>

<div class="card"><div class="card-body">
<?php if (!$list): ?>
  <div class="text-center text-body-secondary py-5"><i class="bi bi-diagram-3" style="font-size:2rem"></i><p class="mt-2 mb-0">Belum ada tagihan bersama di <?= bulan_label($bulan) ?>.</p></div>
<?php else: $tot = 0; ?>
  <div class="table-responsive"><table class="table align-middle">
    <thead><tr><th>Tanggal</th><th>Tagihan</th><th class="num-col">Total</th><th>Dibagi ke</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($list as $t): $tot += (float)$t['total']; ?>
      <tr>
        <td class="text-nowrap"><?= $t['tanggal'] ? tgl_pendek($t['tanggal']) : '–' ?><div class="sub"><?= e($t['no_tagihan']) ?></div></td>
        <td><div class="fw-medium"><?= e($t['nama']) ?><?= $t['n_lamp'] ? ' <i class="bi bi-paperclip text-body-secondary"></i>' : '' ?></div><div class="sub"><?= $t['qty'] !== null ? angka($t['qty']) . ' ' . e($t['satuan']) . ' × ' . rupiah($t['harga']) . ' · ' : '' ?><?= e($t['vendor']) ?></div></td>
        <td class="num-col fw-semibold"><?= rupiah($t['total']) ?></td>
        <td><?php foreach (alokasi_tagihan((int)$t['id']) as $a): ?><div class="small"><span class="chip"><?= angka($a['persen']) ?>%</span> <?= e($a['pos_nama']) ?> · <?= e($a['akun_nama']) ?> <span class="text-body-secondary tnum"><?= rupiah($a['biaya']) ?></span></div><?php endforeach; ?></td>
        <td class="text-end"><a class="btn btn-sm btn-light" href="tagihan_form.php?id=<?= $t['id'] ?>"><?= $tutup ? 'Lihat' : 'Ubah' ?></a></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
    <tfoot><tr><th colspan="2" class="text-end">Total</th><th class="num-col"><?= rupiah($tot) ?></th><td colspan="2"></td></tr></tfoot>
  </table></div>
<?php endif; ?>
</div></div>
<?php require __DIR__ . '/inc/footer.php';
