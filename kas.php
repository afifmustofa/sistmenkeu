<?php
// Kas & Bank: saldo tiap rekening, dana masuk, pindah dana, buku kas, dan pencocokan dengan rekening koran.
require_once __DIR__ . '/inc/auth.php';
$me = require_login();
$bulan = bulan_aktif();
$awalBln = $bulan . '-01'; $akhirBln = date('Y-m-t', strtotime($awalBln));
$rekAll = daftar_rekening(false);
$rekById = []; foreach ($rekAll as $r) $rekById[(int)$r['id']] = $r;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && boleh_ubah()) {
    csrf_check();
    $aksi = $_POST['aksi'] ?? '';
    try {
        if ($aksi === 'masuk' || $aksi === 'pindah') {
            $tg = $_POST['tanggal'] ?? ''; $rid = (int)($_POST['rekening_id'] ?? 0); $ke = (int)($_POST['ke_rekening_id'] ?? 0);
            $nom = parse_num($_POST['nominal'] ?? ''); $ur = trim($_POST['uraian'] ?? '');
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tg)) throw new RuntimeException('Tanggal tidak valid.');
            wajib_buka(substr($tg, 0, 7));
            if (!isset($rekById[$rid])) throw new RuntimeException('Pilih rekening.');
            if ($nom <= 0) throw new RuntimeException('Isi nominal.');
            if ($aksi === 'pindah' && (!isset($rekById[$ke]) || $ke === $rid)) throw new RuntimeException('Pilih rekening tujuan yang berbeda.');
            if ($ur === '') $ur = $aksi === 'masuk' ? 'Dana masuk' : 'Pindah dana ke ' . $rekById[$ke]['nama'];
            $no = nomor_baru('kas_mutasi', 'no_bukti', ($aksi === 'masuk' ? 'KM-' : 'PD-') . date('ym', strtotime($tg)) . '-');
            q('INSERT INTO kas_mutasi (no_bukti, jenis, tanggal, rekening_id, ke_rekening_id, sumber, uraian, nominal, dibuat_oleh, created_at) VALUES (?,?,?,?,?,?,?,?,?,?)',
              [$no, $aksi, $tg, $rid, $aksi === 'pindah' ? $ke : null, mb_substr(trim($_POST['sumber'] ?? ''), 0, 150) ?: null, mb_substr($ur, 0, 255), $nom, $me['id'], now()]);
            $mid = (int)db()->lastInsertId();
            simpan_lampiran_field('lampiran', 'kas', $mid);
            log_act(($aksi === 'masuk' ? 'Dana masuk ' : 'Pindah dana ') . rupiah($nom) . ' · ' . $ur, 'kas', $mid);
            flash(($aksi === 'masuk' ? 'Dana masuk ' : 'Pindah dana ') . rupiah($nom) . ' tercatat.');
        } elseif ($aksi === 'hapus') {
            $m = row('SELECT * FROM kas_mutasi WHERE id = ?', [(int)$_POST['id']]);
            if ($m) { wajib_buka(substr($m['tanggal'], 0, 7)); hapus_lampiran_ref('kas', (int)$m['id']); q('DELETE FROM kas_mutasi WHERE id = ?', [$m['id']]); log_act('Hapus mutasi kas ' . $m['no_bukti'] . ' ' . rupiah($m['nominal']), 'kas', (int)$m['id']); flash('Mutasi ' . $m['no_bukti'] . ' dihapus.'); }
        } elseif ($aksi === 'rekon') {
            foreach ($_POST['saldo'] ?? [] as $rid => $v) {
                $v = trim((string)$v);
                if ($v === '') { q('DELETE FROM saldo_bank WHERE rekening_id = ? AND bulan = ?', [(int)$rid, $bulan]); continue; }
                q('REPLACE INTO saldo_bank (rekening_id, bulan, saldo, catatan, dicatat_oleh, dicatat_at) VALUES (?,?,?,?,?,?)', [(int)$rid, $bulan, parse_num($v), mb_substr(trim($_POST['catatan'][$rid] ?? ''), 0, 255) ?: null, $me['id'], now()]);
            }
            log_act('Cocokkan saldo rekening koran ' . bulan_label($bulan), 'kas');
            flash('Saldo rekening koran ' . bulan_label($bulan) . ' tersimpan.');
        }
    } catch (RuntimeException $e) { flash($e->getMessage(), 'danger'); }
    redirect('kas.php?bulan=' . $bulan . (isset($_GET['rek']) ? '&rek=' . (int)$_GET['rek'] : ''));
}

/** Semua gerakan uang satu rekening dalam rentang tanggal, berurutan. */
function gerak_kas(int $rid, string $dari, string $sampai): array {
    $g = [];
    foreach (rows("SELECT * FROM kas_mutasi WHERE (rekening_id = ? OR ke_rekening_id = ?) AND tanggal BETWEEN ? AND ?", [$rid, $rid, $dari, $sampai]) as $m) {
        $masuk = $m['jenis'] === 'masuk' || ($m['jenis'] === 'pindah' && (int)$m['ke_rekening_id'] === $rid);
        $g[] = ['tgl' => $m['tanggal'], 'no' => $m['no_bukti'], 'uraian' => $m['uraian'] . ($m['sumber'] ? ' · ' . $m['sumber'] : ''), 'masuk' => $masuk ? (float)$m['nominal'] : 0, 'keluar' => $masuk ? 0 : (float)$m['nominal'], 'jenis' => $m['jenis'], 'mid' => (int)$m['id'], 'href' => null];
    }
    foreach (rows("SELECT t.id, t.no_bukti, t.uraian, t.vendor, t.sumber, t.tagihan_id, COALESCE(t.nominal_bayar, t.biaya) n, " . SQL_TGL_KELUAR . " tgl FROM transaksi t WHERE t.rekening_id = ? AND t.status_bayar = 'dibayar' AND " . SQL_TGL_KELUAR . " BETWEEN ? AND ?", [$rid, $dari, $sampai]) as $t) {
        $g[] = ['tgl' => $t['tgl'], 'no' => $t['no_bukti'], 'uraian' => $t['uraian'] . ($t['vendor'] ? ' · ' . $t['vendor'] : ''), 'masuk' => 0, 'keluar' => (float)$t['n'], 'jenis' => 'biaya', 'mid' => null,
                'href' => $t['sumber'] === 'sk_pengajuan' ? 'bayar.php?id=' . $t['id'] : ($t['sumber'] === 'tagihan' ? 'tagihan_form.php?id=' . $t['tagihan_id'] : 'transaksi_form.php?id=' . $t['id'])];
    }
    usort($g, fn($a, $b) => strcmp($a['tgl'], $b['tgl']) ?: (($b['masuk'] > 0) <=> ($a['masuk'] > 0)));
    return $g;
}

$ringkas = []; $tot = ['awal' => 0, 'masuk' => 0, 'keluar' => 0, 'akhir' => 0];
foreach ($rekAll as $r) {
    if (!$r['aktif'] && !saldo_rekening($r, $akhirBln)) continue;
    $awal = saldo_rekening($r, date('Y-m-d', strtotime($awalBln . ' -1 day')));
    if ($r['tgl_saldo_awal'] >= $awalBln && $r['tgl_saldo_awal'] <= $akhirBln) $awal = (float)$r['saldo_awal'];
    $g = gerak_kas((int)$r['id'], max($awalBln, $r['tgl_saldo_awal']), $akhirBln);
    $m = array_sum(array_column($g, 'masuk')); $k = array_sum(array_column($g, 'keluar'));
    $sb = row('SELECT * FROM saldo_bank WHERE rekening_id = ? AND bulan = ?', [$r['id'], $bulan]);
    $ringkas[] = ['r' => $r, 'awal' => $awal, 'masuk' => $m, 'keluar' => $k, 'akhir' => $awal + $m - $k, 'bank' => $sb];
    $tot['awal'] += $awal; $tot['masuk'] += $m; $tot['keluar'] += $k;
}
$tot['akhir'] = $tot['awal'] + $tot['masuk'] - $tot['keluar'];
$tanpaRek = row("SELECT COUNT(*) n, COALESCE(SUM(COALESCE(nominal_bayar, biaya)),0) t FROM transaksi t WHERE t.status_bayar = 'dibayar' AND t.rekening_id IS NULL AND t.bulan = ?", [$bulan]);
$rekPilih = (int)($_GET['rek'] ?? 0);
$buku = $rekPilih && isset($rekById[$rekPilih]) ? gerak_kas($rekPilih, max($awalBln, $rekById[$rekPilih]['tgl_saldo_awal']), $akhirBln) : null;
$tutup = bulan_tutup($bulan);

if (($_GET['export'] ?? '') === 'xlsx') {
    require_once __DIR__ . '/inc/xlsx.php';
    $x = new Xlsx(); $s = $x->sheet('Arus Kas ' . bulan_label($bulan));
    $s->cols([34, 18, 18, 18, 18, 18, 18]);
    $s->row(['ARUS KAS & BANK – ' . strtoupper(APP_UNIT)], 1); $s->row([bulan_label($bulan, true)], 9); $s->row([]);
    $s->row(['Rekening', 'Saldo awal', 'Masuk', 'Keluar', 'Saldo akhir', 'Rekening koran', 'Selisih'], 2);
    foreach ($ringkas as $k) $s->row([label_rekening($k['r']), ['v' => $k['awal'], 's' => 4], ['v' => $k['masuk'], 's' => 4], ['v' => $k['keluar'], 's' => 4], ['v' => $k['akhir'], 's' => 4], $k['bank'] ? ['v' => (float)$k['bank']['saldo'], 's' => 4] : '', $k['bank'] ? ['v' => (float)$k['bank']['saldo'] - $k['akhir'], 's' => 10] : ''], 3);
    $s->row([['v' => 'TOTAL', 's' => 8], ['v' => $tot['awal'], 's' => 7], ['v' => $tot['masuk'], 's' => 7], ['v' => $tot['keluar'], 's' => 7], ['v' => $tot['akhir'], 's' => 7], '', '']);
    foreach ($ringkas as $k) {
        $b = $x->sheet(mb_substr($k['r']['nama'], 0, 28)); $b->cols([12, 18, 56, 18, 18, 18]);
        $b->row(['Buku ' . label_rekening($k['r'])], 1); $b->row([bulan_label($bulan)], 11); $b->row([]);
        $b->row(['Tanggal', 'No. bukti', 'Uraian', 'Masuk', 'Keluar', 'Saldo'], 2);
        $sal = $k['awal']; $b->row(['', '', 'Saldo awal', '', '', ['v' => $sal, 's' => 4]], 3);
        foreach (gerak_kas((int)$k['r']['id'], max($awalBln, $k['r']['tgl_saldo_awal']), $akhirBln) as $gg) { $sal += $gg['masuk'] - $gg['keluar']; $b->row([tgl_pendek($gg['tgl']), $gg['no'], $gg['uraian'], $gg['masuk'] ? ['v' => $gg['masuk'], 's' => 4] : '', $gg['keluar'] ? ['v' => $gg['keluar'], 's' => 4] : '', ['v' => $sal, 's' => 4]], 3); }
    }
    $x->download('Arus-Kas-' . $bulan . '.xlsx');
}

$title = 'Kas & Bank';
require __DIR__ . '/inc/header.php';
?>
<div class="page-head d-flex flex-wrap justify-content-between align-items-end gap-3">
  <div><h1>Kas & Bank</h1><p>Saldo dan arus dana <?= bulan_label($bulan) ?> · saldo akhir <b class="text-body"><?= rupiah($tot['akhir']) ?></b></p></div>
  <div class="d-flex gap-2 flex-wrap">
    <a href="<?= e(url_ganti(['export' => 'xlsx'])) ?>" class="btn btn-light"><i class="bi bi-file-earmark-excel me-1"></i>Excel</a>
    <?php if (boleh_ubah()): ?><a href="rekening.php" class="btn btn-light"><i class="bi bi-bank me-1"></i>Kelola rekening</a><?php endif; ?>
  </div>
</div>
<?php if (!$rekAll): ?>
  <div class="card"><div class="card-body text-center py-5"><i class="bi bi-bank" style="font-size:2rem;color:var(--muted)"></i><h2 class="h5 mt-2">Belum ada rekening</h2><p class="text-body-secondary">Tambahkan rekening bank dan kas tunai beserta saldo awalnya, supaya saldo dan arus kas bisa dihitung.</p><?php if (boleh_ubah()): ?><a href="rekening.php" class="btn btn-primary">Tambah rekening</a><?php endif; ?></div></div>
<?php else: ?>
<?php if ($tanpaRek['n']): ?><div class="alert alert-warning"><?= (int)$tanpaRek['n'] ?> pengeluaran <?= bulan_label($bulan) ?> (<?= rupiah($tanpaRek['t']) ?>) belum ditentukan dibayar dari rekening mana, sehingga belum mengurangi saldo. <a href="transaksi.php?bulan=<?= $bulan ?>&sumber=tanpa_rekening">Lihat daftarnya</a>.</div><?php endif; ?>

<div class="row g-3 mb-3">
  <div class="col-sm-6 col-xl-3"><div class="kpi hot"><div class="kpi-top">Saldo akhir <span class="kpi-ico"><i class="bi bi-wallet2"></i></span></div><div class="kpi-val"><?= rupiah_ringkas($tot['akhir']) ?></div><div class="kpi-foot">semua rekening · <?= tgl($akhirBln) ?></div></div></div>
  <div class="col-sm-6 col-xl-3"><div class="kpi"><div class="kpi-top">Saldo awal bulan <span class="kpi-ico"><i class="bi bi-flag"></i></span></div><div class="kpi-val"><?= rupiah_ringkas($tot['awal']) ?></div><div class="kpi-foot">per <?= tgl($awalBln) ?></div></div></div>
  <div class="col-sm-6 col-xl-3"><div class="kpi"><div class="kpi-top">Dana masuk <span class="kpi-ico"><i class="bi bi-box-arrow-in-down"></i></span></div><div class="kpi-val"><?= rupiah_ringkas($tot['masuk']) ?></div><div class="kpi-foot">termasuk pindah dana antar-rekening</div></div></div>
  <div class="col-sm-6 col-xl-3"><div class="kpi"><div class="kpi-top">Dana keluar <span class="kpi-ico"><i class="bi bi-box-arrow-up"></i></span></div><div class="kpi-val"><?= rupiah_ringkas($tot['keluar']) ?></div><div class="kpi-foot">pembayaran & pindah dana</div></div></div>
</div>

<div class="row g-3">
  <div class="col-xl-8">
    <div class="card mb-3"><div class="card-body">
      <div class="card-title-row"><h2>Saldo per rekening</h2></div>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="aksi" value="rekon"><input type="hidden" name="bulan" value="<?= e($bulan) ?>">
      <div class="table-responsive"><table class="table align-middle">
        <thead><tr><th>Rekening</th><th class="num-col">Awal</th><th class="num-col">Masuk</th><th class="num-col">Keluar</th><th class="num-col">Akhir (sistem)</th><th style="width:170px">Menurut rekening koran</th><th class="num-col">Selisih</th></tr></thead>
        <tbody><?php foreach ($ringkas as $k): $r = $k['r']; $sel = $k['bank'] ? (float)$k['bank']['saldo'] - $k['akhir'] : null; ?>
          <tr class="<?= $rekPilih === (int)$r['id'] ? 'table-active' : '' ?>">
            <td><a href="kas.php?bulan=<?= $bulan ?>&rek=<?= $r['id'] ?>#buku" class="fw-medium"><i class="bi <?= $r['jenis'] === 'kas' ? 'bi-cash-stack' : 'bi-bank' ?> me-1"></i><?= e($r['nama']) ?></a><div class="sub"><?= e($r['no_rekening'] ?? 'kas tunai') ?></div></td>
            <td class="num-col"><?= rupiah($k['awal'], false) ?></td><td class="num-col text-success"><?= $k['masuk'] ? rupiah($k['masuk'], false) : '–' ?></td><td class="num-col"><?= $k['keluar'] ? rupiah($k['keluar'], false) : '–' ?></td>
            <td class="num-col fw-semibold"><?= rupiah($k['akhir'], false) ?></td>
            <td><input name="saldo[<?= $r['id'] ?>]" class="form-control form-control-sm num-in" inputmode="decimal" value="<?= $k['bank'] ? e(angka($k['bank']['saldo'])) : '' ?>" placeholder="<?= $r['jenis'] === 'kas' ? 'hitung fisik' : 'saldo akhir bulan' ?>" <?= boleh_ubah() ? '' : 'disabled' ?>><input type="hidden" name="catatan[<?= $r['id'] ?>]" value="<?= e($k['bank']['catatan'] ?? '') ?>"></td>
            <td class="num-col"><?= $sel === null ? '' : (abs($sel) < 0.5 ? '<span class="status ok">cocok</span>' : '<span class="status bad">' . rupiah($sel) . '</span>') ?></td>
          </tr>
        <?php endforeach; ?></tbody>
        <tfoot><tr class="fw-semibold"><td>Total</td><td class="num-col"><?= rupiah($tot['awal'], false) ?></td><td class="num-col"><?= rupiah($tot['masuk'], false) ?></td><td class="num-col"><?= rupiah($tot['keluar'], false) ?></td><td class="num-col"><?= rupiah($tot['akhir'], false) ?></td><td colspan="2"></td></tr></tfoot>
      </table></div>
      <?php if (boleh_ubah()): ?><button class="btn btn-light btn-sm"><i class="bi bi-check2-square me-1"></i>Simpan saldo rekening koran</button> <span class="sub ms-2">Selisih ≠ 0 berarti ada transaksi yang belum dicatat atau salah rekening.</span><?php endif; ?>
      </form>
    </div></div>

    <?php if ($buku !== null): $sal = 0; foreach ($ringkas as $k) if ((int)$k['r']['id'] === $rekPilih) $sal = $k['awal']; ?>
    <div class="card" id="buku"><div class="card-body">
      <div class="card-title-row"><h2>Buku <?= e($rekById[$rekPilih]['nama']) ?> · <?= bulan_label($bulan) ?></h2><a href="kas.php?bulan=<?= $bulan ?>" class="btn btn-sm btn-light">Tutup</a></div>
      <div class="table-responsive"><table class="table table-sm align-middle">
        <thead><tr><th>Tanggal</th><th>Uraian</th><th class="num-col">Masuk</th><th class="num-col">Keluar</th><th class="num-col">Saldo</th><th></th></tr></thead>
        <tbody><tr><td></td><td class="text-body-secondary">Saldo awal</td><td></td><td></td><td class="num-col"><?= rupiah($sal, false) ?></td><td></td></tr>
        <?php foreach ($buku as $g): $sal += $g['masuk'] - $g['keluar']; ?>
          <tr><td class="text-nowrap"><?= tgl_pendek($g['tgl']) ?><div class="sub"><?= e($g['no']) ?></div></td>
            <td><?= $g['href'] && boleh_ubah() ? '<a class="text-reset" href="' . e($g['href']) . '">' . e($g['uraian']) . '</a>' : e($g['uraian']) ?><?= $g['jenis'] === 'pindah' ? ' <span class="chip">pindah dana</span>' : ($g['jenis'] === 'masuk' ? ' <span class="chip">dana masuk</span>' : '') ?></td>
            <td class="num-col text-success"><?= $g['masuk'] ? rupiah($g['masuk'], false) : '' ?></td><td class="num-col"><?= $g['keluar'] ? rupiah($g['keluar'], false) : '' ?></td><td class="num-col fw-medium"><?= rupiah($sal, false) ?></td>
            <td class="text-end"><?php if ($g['mid'] && boleh_ubah() && !$tutup): ?><form method="post" class="m-0"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $g['mid'] ?>"><button class="btn btn-link btn-sm text-danger p-0" name="aksi" value="hapus" data-confirm="Hapus mutasi <?= e($g['no']) ?>?" aria-label="Hapus"><i class="bi bi-trash"></i></button></form><?php endif; ?></td></tr>
        <?php endforeach; if (!$buku): ?><tr><td colspan="6" class="text-body-secondary">Tidak ada gerakan dana bulan ini.</td></tr><?php endif; ?>
        </tbody>
      </table></div>
    </div></div>
    <?php endif; ?>
  </div>

  <?php if (boleh_ubah() && !$tutup): ?>
  <div class="col-xl-4">
    <div class="card mb-3"><div class="card-body">
      <div class="card-title-row"><h2><i class="bi bi-box-arrow-in-down me-1"></i>Dana masuk</h2></div>
      <form method="post" enctype="multipart/form-data"><?= csrf_field() ?><input type="hidden" name="aksi" value="masuk">
        <div class="row g-2">
          <div class="col-6"><label class="form-label" for="mt">Tanggal</label><input id="mt" type="date" name="tanggal" class="form-control" required value="<?= date('Y-m') === $bulan ? date('Y-m-d') : $awalBln ?>"></div>
          <div class="col-6"><label class="form-label" for="mn">Nominal</label><input id="mn" name="nominal" class="form-control num-in" required inputmode="decimal"></div>
          <div class="col-12"><label class="form-label" for="mr">Masuk ke</label><select id="mr" name="rekening_id" class="form-select" required><?= opsi_rekening(null, '— pilih rekening —') ?></select></div>
          <div class="col-12"><label class="form-label" for="ms">Sumber dana</label><input id="ms" name="sumber" class="form-control" list="dl-sumber" placeholder="mis. Dropping Yayasan HYR"></div>
          <div class="col-12"><label class="form-label" for="mu">Uraian</label><input id="mu" name="uraian" class="form-control" placeholder="mis. Dropping dana operasional Oktober"></div>
          <div class="col-12"><input type="file" name="lampiran[]" class="form-control form-control-sm" multiple accept=".jpg,.jpeg,.png,.webp,.pdf" aria-label="Bukti dana masuk"></div>
        </div>
        <button class="btn btn-primary mt-2 w-100">Catat dana masuk</button>
      </form>
    </div></div>
    <div class="card"><div class="card-body">
      <div class="card-title-row"><h2><i class="bi bi-arrow-left-right me-1"></i>Pindah dana</h2></div>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="aksi" value="pindah">
        <div class="row g-2">
          <div class="col-6"><label class="form-label" for="pt">Tanggal</label><input id="pt" type="date" name="tanggal" class="form-control" required value="<?= date('Y-m') === $bulan ? date('Y-m-d') : $awalBln ?>"></div>
          <div class="col-6"><label class="form-label" for="pn">Nominal</label><input id="pn" name="nominal" class="form-control num-in" required inputmode="decimal"></div>
          <div class="col-6"><label class="form-label" for="pd">Dari</label><select id="pd" name="rekening_id" class="form-select" required><?= opsi_rekening(null, '— pilih —') ?></select></div>
          <div class="col-6"><label class="form-label" for="pk">Ke</label><select id="pk" name="ke_rekening_id" class="form-select" required><?= opsi_rekening(null, '— pilih —') ?></select></div>
          <div class="col-12"><input name="uraian" class="form-control" placeholder="mis. Tarik tunai untuk kas Finance" aria-label="Uraian"></div>
        </div>
        <button class="btn btn-light mt-2 w-100">Catat pindah dana</button>
      </form>
    </div></div>
  </div>
  <?php endif; ?>
</div>
<?php endif; ?>
<datalist id="dl-sumber"><?php foreach (rows('SELECT DISTINCT sumber FROM kas_mutasi WHERE sumber IS NOT NULL LIMIT 50') as $r): ?><option value="<?= e($r['sumber']) ?>"><?php endforeach; ?><option value="Dropping Yayasan HYR"></datalist>
<?php require __DIR__ . '/inc/footer.php';
