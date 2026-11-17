<?php
// Daftar pengeluaran dengan filter, total, ekspor Excel, dan hapus.
require_once __DIR__ . '/inc/auth.php';
$me = require_login();
$bulan = bulan_aktif();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && boleh_ubah()) {
    csrf_check();
    $ids = array_map('intval', (array)($_POST['hapus'] ?? []));
    try {
        // periksa semua dulu, baru hapus (tidak ada yang terhapus sebagian bila salah satu ditolak)
        $hapus = [];
        foreach ($ids as $hid) {
            $t = row('SELECT * FROM transaksi WHERE id = ?', [$hid]);
            if (!$t) continue;
            wajib_buka($t['bulan']);
            if ($t['sumber'] === 'tagihan') throw new RuntimeException($t['no_bukti'] . ' adalah bagian tagihan bersama; hapus lewat menu Tagihan Bersama.');
            if (str_starts_with($t['sumber'], 'sk_')) throw new RuntimeException($t['no_bukti'] . ' berasal dari SIKENDALI; batalkan di SIKENDALI lalu hapus lewat menu Tarik SIKENDALI.');
            if ($t['sumber'] === 'sp_dana') throw new RuntimeException($t['no_bukti'] . ' berasal dari SIPROYEK; batalkan di SIPROYEK lalu hapus lewat menu Tarik SIPROYEK.');
            if ($t['sumber'] === 'gaji') throw new RuntimeException($t['no_bukti'] . ' berasal dari SIGAJI; atur lewat menu Tarik Gaji.');
            $hapus[] = $t;
        }
        db()->beginTransaction();
        foreach ($hapus as $t) {
            riwayat((int)$t['id'], 'hapus', $t, []);
            q('DELETE FROM transaksi WHERE id = ?', [$t['id']]);
            log_act('Hapus pengeluaran ' . $t['no_bukti'] . ' (' . $t['uraian'] . ', ' . rupiah($t['biaya']) . ')', 'transaksi', (int)$t['id']);
        }
        db()->commit();
        foreach ($hapus as $t) hapus_lampiran_ref('transaksi', (int)$t['id']);
        if ($hapus) flash(count($hapus) . ' pengeluaran dihapus.');
    } catch (RuntimeException $e) { if (db()->inTransaction()) db()->rollBack(); flash($e->getMessage(), 'danger'); }
    redirect(url_ganti([]));
}

$f = [
    'pos' => (int)($_GET['pos'] ?? 0), 'akun' => (int)($_GET['akun'] ?? 0), 'sumber' => $_GET['sumber'] ?? '',
    'cari' => trim($_GET['cari'] ?? ''), 'semua' => !empty($_GET['semua']),
];
$where = []; $par = [];
if (!$f['semua']) { $where[] = 't.bulan = ?'; $par[] = $bulan; }
if ($f['pos']) { $where[] = 't.pos_id = ?'; $par[] = $f['pos']; }
if ($f['akun']) { $where[] = 't.akun_id = ?'; $par[] = $f['akun']; }
if ($f['sumber'] === 'sikendali') $where[] = "t.sumber IN ('sk_pengajuan','sk_kas')";
elseif ($f['sumber'] === 'siproyek') $where[] = "t.sumber = 'sp_dana'";
elseif ($f['sumber'] === 'belum') $where[] = "t.status_bayar = 'belum'";
elseif (isset(SUMBER[$f['sumber']])) { $where[] = 't.sumber = ?'; $par[] = $f['sumber']; }
if ($f['cari'] !== '') { $where[] = '(t.uraian LIKE ? OR t.vendor LIKE ? OR t.no_bukti LIKE ? OR t.keterangan LIKE ? OR t.pic LIKE ?)'; array_push($par, ...array_fill(0, 5, '%' . $f['cari'] . '%')); }
$sql = 'SELECT t.*, a.nama AS akun_nama, a.grup, p.nama AS pos_nama, (SELECT COUNT(*) FROM lampiran l WHERE l.ref_tipe = \'transaksi\' AND l.ref_id = t.id) AS n_lamp
        FROM transaksi t JOIN akun a ON a.id = t.akun_id JOIN pos p ON p.id = t.pos_id'
     . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY t.bulan DESC, p.urutan, a.urutan, t.tanggal, t.id LIMIT 2000';
$list = rows($sql, $par);
$total = array_sum(array_map(fn($t) => (float)$t['biaya'], $list));

if (($_GET['export'] ?? '') === 'xlsx') {
    require_once __DIR__ . '/inc/xlsx.php';
    $x = new Xlsx(); $s = $x->sheet('Pengeluaran');
    $s->cols([16, 11, 12, 24, 30, 18, 48, 8, 9, 14, 7, 16, 16, 24, 26, 18]);
    $s->row(['Daftar Pengeluaran – ' . APP_UNIT], 1);
    $s->row([$f['semua'] ? 'Semua bulan' : bulan_label($bulan)], 11);
    $s->row([]);
    $s->row(['No. Bukti', 'Bulan', 'Tanggal', 'Pos', 'Akun', 'Sub-kelompok', 'Uraian', 'Qty', 'Satuan', 'Harga', '%', 'Biaya', 'Oleh', 'Vendor/Toko', 'Keterangan', 'Sumber', 'Status bayar', 'Tgl bayar'], 2);
    $r0 = 5;
    foreach ($list as $t) $s->row([$t['no_bukti'], $t['bulan'], $t['tanggal'] ? tgl_pendek($t['tanggal']) : '', $t['pos_nama'], label_akun(['grup' => $t['grup'], 'nama' => $t['akun_nama']]), (string)$t['subkelompok'], $t['uraian'],
        $t['qty'] !== null ? ['v' => (float)$t['qty'], 's' => 5] : '', (string)$t['satuan'], $t['harga'] !== null ? ['v' => (float)$t['harga'], 's' => 4] : '', ['v' => (float)$t['persen'], 's' => 5],
        ['v' => (float)$t['biaya'], 's' => 4], (string)$t['pic'], (string)$t['vendor'], (string)$t['keterangan'], SUMBER[$t['sumber']][0] ?? $t['sumber'], $t['status_bayar'] === 'belum' ? 'Belum dibayar' : 'Lunas', $t['tgl_bayar'] ? tgl_pendek($t['tgl_bayar']) : ''], 3);
    $rn = $r0 + count($list) - 1;
    $s->row(['', '', '', '', '', '', 'TOTAL', '', '', '', '', ['v' => $total, 's' => 7, 'f' => $list ? "SUM(L$r0:L$rn)" : null], '', '', '', ''], 8);
    $x->download('Pengeluaran-' . ($f['semua'] ? 'semua' : $bulan) . '.xlsx');
}

$tutup = bulan_tutup($bulan);
$title = 'Pengeluaran';
require __DIR__ . '/inc/header.php';
?>
<div class="page-head d-flex flex-wrap justify-content-between align-items-end gap-3">
  <div><h1>Pengeluaran</h1><p><?= $f['semua'] ? 'Semua bulan' : bulan_label($bulan) ?> · <?= count($list) ?> transaksi · <b class="text-body"><?= rupiah($total) ?></b></p></div>
  <div class="d-flex gap-2 flex-wrap">
    <a href="<?= e(url_ganti(['export' => 'xlsx'])) ?>" class="btn btn-light"><i class="bi bi-file-earmark-excel me-1"></i>Excel</a>
    <?php if (can('impor')): ?><a href="impor.php" class="btn btn-light"><i class="bi bi-file-earmark-arrow-up me-1"></i>Impor Excel</a><?php endif; ?>
    <?php if (boleh_ubah() && !$tutup): ?><a href="transaksi_form.php?bulan=<?= $bulan ?><?= $f['pos'] ? '&pos=' . $f['pos'] : '' ?>" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i>Catat pengeluaran</a><?php endif; ?>
  </div>
</div>

<form class="filter-bar row g-2 mb-3" method="get">
  <input type="hidden" name="bulan" value="<?= e($bulan) ?>">
  <div class="col-sm-6 col-lg-3"><select name="pos" class="form-select" onchange="this.form.akun.value='';this.form.submit()"><option value="">Semua pos</option><?php foreach (daftar_pos() as $p): ?><option value="<?= $p['id'] ?>"<?= $f['pos'] === (int)$p['id'] ? ' selected' : '' ?>><?= e($p['nama']) ?></option><?php endforeach; ?></select></div>
  <div class="col-sm-6 col-lg-3"><select name="akun" class="form-select" onchange="this.form.submit()"><option value="">Semua akun</option><?= opsi_akun($f['akun'] ?: null, false, $f['pos'] ?: null) ?></select></div>
  <div class="col-sm-6 col-lg-2"><select name="sumber" class="form-select" onchange="this.form.submit()"><option value="">Semua sumber</option><option value="manual"<?= $f['sumber'] === 'manual' ? ' selected' : '' ?>>Input manual</option><option value="tagihan"<?= $f['sumber'] === 'tagihan' ? ' selected' : '' ?>>Tagihan bersama</option><option value="sikendali"<?= $f['sumber'] === 'sikendali' ? ' selected' : '' ?>>Dari SIKENDALI</option><option value="siproyek"<?= $f['sumber'] === 'siproyek' ? ' selected' : '' ?>>Dari SIPROYEK</option><option value="belum"<?= $f['sumber'] === 'belum' ? ' selected' : '' ?>>Belum dibayar</option></select></div>
  <div class="col-sm-6 col-lg-3"><div class="search-pill"><i class="bi bi-search"></i><input name="cari" class="form-control" value="<?= e($f['cari']) ?>" placeholder="Cari uraian, vendor, no. bukti…"></div></div>
  <div class="col-lg-1 d-flex align-items-center"><div class="form-check m-0"><input class="form-check-input" type="checkbox" name="semua" value="1" id="semua"<?= $f['semua'] ? ' checked' : '' ?> onchange="this.form.submit()"><label class="form-check-label small" for="semua">Semua bulan</label></div></div>
</form>

<form method="post" data-confirm="Hapus pengeluaran yang dicentang?">
<?= csrf_field() ?>
<div class="card"><div class="card-body">
  <?php if (!$list): ?>
    <div class="text-center text-body-secondary py-5"><i class="bi bi-receipt" style="font-size:2rem"></i><p class="mt-2 mb-0">Belum ada pengeluaran<?= $f['cari'] ? ' yang cocok' : ' di ' . bulan_label($bulan) ?>.</p></div>
  <?php else: ?>
  <div class="table-responsive">
  <table class="table table-hover align-middle">
    <thead><tr><?php if (boleh_ubah() && !$tutup): ?><th style="width:28px"></th><?php endif; ?><th>Tanggal</th><th>Pos · Akun</th><th>Uraian</th><th class="num-col">Qty × Harga</th><th class="num-col">Biaya</th><th>Oleh / Vendor</th><th>Sumber</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($list as $t): $sk = (bool)sistem_asal($t['sumber']); ?>
      <tr class="<?= $sk ? 'baris-sk' : ($t['sumber'] === 'tagihan' ? 'baris-tagihan' : '') ?>">
        <?php if (boleh_ubah() && !$tutup): ?><td><?php if ($t['sumber'] === 'manual'): ?><input type="checkbox" class="form-check-input" name="hapus[]" value="<?= $t['id'] ?>" aria-label="Pilih"><?php endif; ?></td><?php endif; ?>
        <td class="text-nowrap"><?= $t['tanggal'] ? tgl_pendek($t['tanggal']) : '<span class="text-body-secondary">–</span>' ?><div class="sub"><?= e($t['no_bukti']) ?></div></td>
        <td><div class="fw-medium"><?= e($t['akun_nama']) ?></div><div class="sub"><?= e($t['pos_nama']) ?><?= $t['grup'] ? ' · ' . e($t['grup']) : '' ?></div></td>
        <td style="min-width:240px"><?= e($t['uraian']) ?><?php if ($t['subkelompok']): ?> <span class="chip"><?= e($t['subkelompok']) ?></span><?php endif; ?><?php if ($t['keterangan']): ?><div class="sub"><?= e($t['keterangan']) ?></div><?php endif; ?><?php if ($t['n_lamp']): ?> <i class="bi bi-paperclip text-body-secondary" title="<?= $t['n_lamp'] ?> lampiran"></i><?php endif; ?></td>
        <td class="num-col small text-body-secondary"><?php if ($t['qty'] !== null): ?><?= angka($t['qty']) ?> <?= e($t['satuan']) ?> × <?= rupiah($t['harga'], false) ?><?= (float)$t['persen'] != 100 ? ' × ' . angka($t['persen']) . '%' : '' ?><?php endif; ?></td>
        <td class="num-col fw-semibold"><?= rupiah($t['biaya']) ?></td>
        <td class="small"><?= e($t['pic']) ?><div class="sub"><?= e($t['vendor']) ?></div></td>
        <td><?= chip_sumber($t['sumber']) ?><?php if (in_array($t['sumber'], SUMBER_BAYAR, true)): ?><div class="mt-1"><a href="bayar.php?id=<?= $t['id'] ?>"><?= chip_bayar($t) ?></a></div><?php endif; ?></td>
        <td class="text-end text-nowrap">
          <?php if ($sk && ($u = url_asal($t))): ?><a class="link-ext me-2" href="<?= e($u) ?>" target="_blank" rel="noopener" title="Buka di <?= e(sistem_asal($t['sumber'])) ?>"><i class="bi bi-box-arrow-up-right"></i></a><?php endif; ?>
          <?php if (boleh_ubah()): ?><a class="btn btn-sm btn-light" href="<?= $t['sumber'] === 'tagihan' ? 'tagihan_form.php?id=' . (int)$t['tagihan_id'] : 'transaksi_form.php?id=' . $t['id'] . '&kembali=' . urlencode(url_ganti([])) ?>"><?= bulan_tutup($t['bulan']) ? 'Lihat' : 'Ubah' ?></a><?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
    <tfoot><tr><?php if (boleh_ubah() && !$tutup): ?><td></td><?php endif; ?><th colspan="4" class="text-end">Total</th><th class="num-col"><?= rupiah($total) ?></th><td colspan="3"></td></tr></tfoot>
  </table>
  </div>
  <?php if (boleh_ubah() && !$tutup): ?><button class="btn btn-outline-danger btn-sm mt-2"><i class="bi bi-trash me-1"></i>Hapus yang dicentang</button><?php endif; ?>
  <?php endif; ?>
</div></div>
</form>
<?php require __DIR__ . '/inc/footer.php';
