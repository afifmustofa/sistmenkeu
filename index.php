<?php
require_once __DIR__ . '/inc/auth.php';
$me = require_login();
$bulan = bulan_aktif();
$lalu = bulan_geser($bulan, -1);
$auto = sk_otomatis($bulan);

$per = periode($bulan);
$total = total_bulan($bulan); $totalLalu = total_bulan($lalu);
$posTot = total_per_pos($bulan); $posLalu = total_per_pos($lalu);
$ang = anggaran_per_akun($bulan); $angTot = array_sum($ang);
$tren = tren_total($bulan, 6);
$skTot = (float)val("SELECT COALESCE(SUM(biaya),0) FROM transaksi WHERE bulan = ? AND sumber IN ('sk_pengajuan','sk_kas')", [$bulan]);
$skPending = 0; $skOk = false;
if (sk_aktif() && boleh_ubah() && sk_db()) { $skOk = true; $h = sk_bandingkan($bulan); $skPending = count($h['baru']) + count($h['berubah']); }
$belum = belum_dibayar();
$posAll = daftar_pos();
$dapur = null; foreach ($posAll as $p) if ($p['per_siswa'] === 'hari') { $dapur = $p; break; }
$psDapur = $dapur ? per_siswa($posTot[(int)$dapur['id']] ?? 0, $per, 'hari') : null;
$psDapurLalu = $dapur ? per_siswa($posLalu[(int)$dapur['id']] ?? 0, periode($lalu), 'hari') : null;

// akun dengan kenaikan terbesar vs bulan lalu
$cur = total_per_akun($bulan); $prev = total_per_akun($lalu);
$naik = [];
foreach ($cur + $prev as $aid => $_) { $d = ($cur[$aid] ?? 0) - ($prev[$aid] ?? 0); if ($d > 0 && ($prev[$aid] ?? 0) > 0) $naik[$aid] = $d; }
arsort($naik); $naik = array_slice($naik, 0, 5, true);
$akunInfo = []; foreach (daftar_akun() as $a) $akunInfo[(int)$a['id']] = $a;
$lewat = []; foreach ($ang as $aid => $v) if ($v > 0 && ($cur[$aid] ?? 0) > $v) $lewat[$aid] = ($cur[$aid] ?? 0) - $v;

$perhatian = [];
$nvf = (int)val("SELECT COUNT(*) FROM transaksi WHERE status_verif = 'menunggu'"); $ntl = (int)val("SELECT COUNT(*) FROM transaksi WHERE status_verif = 'ditolak'");
if ($nvf && is_verifikator()) $perhatian[] = ['verifikasi.php', 'bi-patch-check', $nvf . ' pengeluaran menunggu verifikasi Anda', 'Verifikasi', true];
if ($ntl && boleh_ubah()) $perhatian[] = ['transaksi.php?sumber=verif&semua=1', 'bi-arrow-return-left', $ntl . ' pengeluaran dikembalikan Manager untuk diperbaiki', 'Perbaiki', true];
$ngs = (int)val("SELECT COUNT(*) FROM transaksi WHERE sk_tulis = 'gagal'");
if ($ngs && boleh_ubah()) $perhatian[] = ['pembayaran.php?tab=lunas', 'bi-exclamation-octagon', $ngs . ' status pembayaran belum terkirim ke SIKENDALI', 'Periksa', true];
if ($belum['n']) $perhatian[] = ['pembayaran.php', 'bi-credit-card-2-front', $belum['n'] . ' pengajuan SIKENDALI menunggu dibayar (' . rupiah($belum['total']) . ')', 'Bayar', true];
if ($skPending) $perhatian[] = ['sikendali.php', 'bi-link-45deg', $skPending . ' data SIKENDALI belum masuk laporan', 'Tarik sekarang', true];
if (!bulan_tutup($lalu) && total_bulan($lalu) > 0 && boleh_ubah()) $perhatian[] = ['rekap.php?bulan=' . $lalu, 'bi-lock', 'Buku ' . bulan_label($lalu) . ' belum ditutup', 'Periksa & tutup', false];
$tgLalu = (int)val('SELECT COUNT(*) FROM tagihan WHERE bulan = ?', [$lalu]); $tgIni = (int)val('SELECT COUNT(*) FROM tagihan WHERE bulan = ?', [$bulan]);
if ($tgLalu > $tgIni && boleh_ubah()) $perhatian[] = ['tagihan.php?bulan=' . $bulan, 'bi-diagram-3', ($tgLalu - $tgIni) . ' tagihan rutin bulan lalu belum dicatat bulan ini', 'Tagihan', false];
foreach (array_slice($lewat, 0, 3, true) as $aid => $v) $perhatian[] = ['anggaran.php?bulan=' . $bulan, 'bi-exclamation-triangle', e($akunInfo[$aid]['nama'] ?? '') . ' melebihi anggaran ' . rupiah($v), 'Anggaran', true];
if (!$per['siswa_diisi'] && $dapur && boleh_ubah()) $perhatian[] = ['rekap.php?bulan=' . $bulan, 'bi-people', 'Jumlah siswa ' . bulan_label($bulan) . ' belum ditetapkan', 'Isi', false];

$terbaru = rows('SELECT t.*, a.nama akun_nama, p.nama pos_nama FROM transaksi t JOIN akun a ON a.id = t.akun_id JOIN pos p ON p.id = t.pos_id WHERE t.bulan = ? ORDER BY t.id DESC LIMIT 6', [$bulan]);
$grafik = []; foreach ($tren as $b => $v) $grafik[label_bulan_pendek($b)] = $v;

$title = 'Dashboard';
require __DIR__ . '/inc/header.php';
?>
<div class="page-head d-flex flex-wrap justify-content-between align-items-end gap-3">
  <div><h1><?= salam() ?>, <?= e(strtok($me['nama'], ' ')) ?></h1><p>Ringkasan keuangan operasional <?= e(APP_UNIT) ?> · <?= bulan_label($bulan) ?></p></div>
  <div class="d-flex gap-2">
    <a href="rekap.php?bulan=<?= $bulan ?>" class="btn btn-light"><i class="bi bi-journal-check me-1"></i>Rekap bulanan</a>
    <?php if (boleh_ubah() && !bulan_tutup($bulan)): ?><a href="transaksi_form.php?bulan=<?= $bulan ?>" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i>Catat pengeluaran</a><?php endif; ?>
  </div>
</div>
<?php if ($auto && ($auto['baru'] || $auto['ubah'])): ?><div class="alert alert-success"><i class="bi bi-link-45deg me-1"></i>Otomatis ditarik dari SIKENDALI: <?= $auto['baru'] ?> data baru, <?= $auto['ubah'] ?> diperbarui.</div><?php endif; ?>

<div class="row g-3 mb-3">
  <div class="col-sm-6 col-xl-3"><a href="rekap.php?bulan=<?= $bulan ?>" class="kpi hot"><div class="kpi-top">Total pengeluaran <span class="kpi-ico"><i class="bi bi-cash-stack"></i></span></div><div class="kpi-val"><?= rupiah_ringkas($total) ?></div><div class="kpi-foot"><?= trend_badge($total, $totalLalu) ?> dari <?= rupiah_ringkas($totalLalu) ?> bulan lalu</div></a></div>
  <?php $_rek = daftar_rekening(); if ($_rek): $_sal = array_sum(array_map(fn($r) => saldo_rekening($r, min(date('Y-m-d'), date('Y-m-t', strtotime($bulan . '-01')))), $_rek)); ?>
  <div class="col-sm-6 col-xl-3"><a href="kas.php?bulan=<?= $bulan ?>" class="kpi"><div class="kpi-top">Saldo kas & bank <span class="kpi-ico"><i class="bi bi-wallet2"></i></span></div><div class="kpi-val"><?= rupiah_ringkas($_sal) ?></div><div class="kpi-foot"><?= count($_rek) ?> rekening · <?= $angTot ? 'anggaran terpakai ' . persen(array_sum(array_intersect_key($cur, $ang)) / $angTot * 100, 0) : 'per ' . tgl(min(date('Y-m-d'), date('Y-m-t', strtotime($bulan . '-01')))) ?></div></a></div>
  <?php else: ?>
  <div class="col-sm-6 col-xl-3"><a href="<?= boleh_ubah() ? 'anggaran.php?bulan=' . $bulan : 'rekap.php?bulan=' . $bulan ?>" class="kpi"><div class="kpi-top">Anggaran terpakai <span class="kpi-ico"><i class="bi bi-bullseye"></i></span></div><div class="kpi-val"><?= $angTot ? persen(array_sum(array_intersect_key($cur, $ang)) / $angTot * 100, 0) : '–' ?></div><div class="kpi-foot"><?= $angTot ? 'dari ' . rupiah_ringkas($angTot) : 'anggaran belum diisi' ?></div></a></div>
  <?php endif; ?>
  <div class="col-sm-6 col-xl-3"><a href="laporan_pos.php?pos=<?= (int)($dapur['id'] ?? 0) ?>&bulan=<?= $bulan ?>" class="kpi"><div class="kpi-top">Makan / siswa / hari <span class="kpi-ico"><i class="bi bi-egg-fried"></i></span></div><div class="kpi-val"><?= $psDapur !== null ? rupiah($psDapur) : '–' ?></div><div class="kpi-foot"><?= $psDapur !== null ? trend_badge($psDapur, $psDapurLalu) . ' ' . $per['jumlah_siswa'] . ' siswa' : 'isi jumlah siswa di Rekap' ?></div></a></div>
  <div class="col-sm-6 col-xl-3"><a href="pembayaran.php" class="kpi"><div class="kpi-top">Menunggu dibayar <span class="kpi-ico"><i class="bi bi-credit-card-2-front"></i></span></div><div class="kpi-val"><?= rupiah_ringkas($belum['total']) ?></div><div class="kpi-foot"><?= $belum['n'] ? '<span class="trend down">' . $belum['n'] . ' pengajuan</span> dari SIKENDALI' : 'semua pengajuan sudah dibayar' ?></div></a></div>
</div>

<div class="row g-3 mb-3">
  <div class="col-xl-7"><div class="card h-100"><div class="card-body">
    <div class="card-title-row"><div class="title-with-ico"><span class="title-ico"><i class="bi bi-bar-chart"></i></span><h2>Pengeluaran 6 bulan</h2></div><a href="tren.php?bulan=<?= $bulan ?>" class="small">Lihat tren</a></div>
    <?= grafik_batang($grafik, label_bulan_pendek($bulan), 'Pengeluaran ' . bulan_label($bulan)) ?>
  </div></div></div>
  <div class="col-xl-5"><div class="card h-100"><div class="card-body">
    <div class="card-title-row"><div class="title-with-ico"><span class="title-ico"><i class="bi bi-pie-chart"></i></span><h2>Per pos</h2></div><span class="sub"><?= bulan_label($bulan) ?></span></div>
    <?php $maxPos = max(1, ...array_values($posTot ?: [0])); foreach ($posAll as $p): $v = $posTot[(int)$p['id']] ?? 0; if (!$v && $p['jenis'] === 'kegiatan') continue; ?>
      <a href="laporan_pos.php?pos=<?= $p['id'] ?>&bulan=<?= $bulan ?>" class="d-block mb-3 text-reset">
        <div class="d-flex justify-content-between small mb-1"><span class="fw-medium"><?= e($p['nama']) ?></span><span class="tnum"><?= rupiah($v) ?> <?= $v || ($posLalu[(int)$p['id']] ?? 0) ? trend_badge($v, $posLalu[(int)$p['id']] ?? 0) : '' ?></span></div>
        <div class="bar-h"><span style="width:<?= round($v / $maxPos * 100, 1) ?>%"></span></div>
      </a>
    <?php endforeach; ?>
    <?php if (!$total): ?><p class="text-body-secondary small mb-0">Belum ada pengeluaran bulan ini.</p><?php endif; ?>
  </div></div></div>
</div>

<div class="row g-3">
  <div class="col-xl-4"><div class="card h-100"><div class="card-body">
    <div class="card-title-row"><div class="title-with-ico"><span class="title-ico"><i class="bi bi-bell"></i></span><h2>Perlu perhatian</h2></div></div>
    <?php foreach ($perhatian as [$href, $ico, $txt, $btn, $merah]): ?>
      <a href="<?= e($href) ?>" class="tile d-flex align-items-center gap-2 mb-2"><i class="bi <?= $ico ?> <?= $merah ? 'text-danger' : '' ?>"></i><span class="flex-grow-1 small"><?= $txt ?></span><span class="small fw-semibold text-nowrap"><?= e($btn) ?> ›</span></a>
    <?php endforeach; if (!$perhatian): ?><p class="text-body-secondary small mb-0"><i class="bi bi-check2-circle text-success me-1"></i>Tidak ada yang perlu ditindaklanjuti.</p><?php endif; ?>
  </div></div></div>
  <div class="col-xl-4"><div class="card h-100"><div class="card-body">
    <div class="card-title-row"><div class="title-with-ico"><span class="title-ico"><i class="bi bi-arrow-up-right"></i></span><h2>Kenaikan terbesar</h2></div><span class="sub">vs <?= bulan_label($lalu) ?></span></div>
    <?php foreach ($naik as $aid => $d): $a = $akunInfo[$aid] ?? null; if (!$a) continue; ?>
      <div class="d-flex justify-content-between align-items-start py-2 border-bottom"><div><div class="fw-medium small"><?= e($a['nama']) ?></div><div class="sub"><?= e($a['pos_nama']) ?></div></div><div class="text-end small tnum"><b>+<?= rupiah($d) ?></b><div><?= trend_badge($cur[$aid] ?? 0, $prev[$aid] ?? 0) ?></div></div></div>
    <?php endforeach; if (!$naik): ?><p class="text-body-secondary small mb-0">Tidak ada akun yang naik dibanding bulan lalu.</p><?php endif; ?>
  </div></div></div>
  <div class="col-xl-4"><div class="card h-100"><div class="card-body">
    <div class="card-title-row"><div class="title-with-ico"><span class="title-ico"><i class="bi bi-clock-history"></i></span><h2>Terakhir dicatat</h2></div><a href="transaksi.php?bulan=<?= $bulan ?>" class="small">Semua</a></div>
    <?php foreach ($terbaru as $t): ?>
      <div class="d-flex justify-content-between gap-2 py-2 border-bottom"><div class="small" style="min-width:0"><div class="text-truncate fw-medium"><?= e($t['uraian']) ?></div><div class="sub"><?= e($t['pos_nama']) ?> · <?= e($t['akun_nama']) ?></div></div><div class="small tnum text-nowrap fw-semibold"><?= rupiah($t['biaya']) ?></div></div>
    <?php endforeach; if (!$terbaru): ?><p class="text-body-secondary small mb-0">Belum ada.</p><?php endif; ?>
  </div></div></div>
</div>
<?php require __DIR__ . '/inc/footer.php';
