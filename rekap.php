<?php
// Rekap bulanan (pengganti sheet MASTER): semua pos & akun, dibanding bulan lalu dan anggaran; tutup buku.
require_once __DIR__ . '/inc/auth.php';
$me = require_login();
$bulan = bulan_aktif();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && boleh_ubah()) {
    csrf_check();
    $aksi = $_POST['aksi'] ?? '';
    $ada = val('SELECT bulan FROM periode WHERE bulan = ?', [$bulan]);
    if (!$ada) q("INSERT INTO periode (bulan, status) VALUES (?, 'buka')", [$bulan]);
    try {
        if ($aksi === 'periode') {
            wajib_buka($bulan);
            $s = (int)parse_num($_POST['jumlah_siswa'] ?? ''); $h = (int)parse_num($_POST['jumlah_hari'] ?? '');
            q('UPDATE periode SET jumlah_siswa = ?, jumlah_hari = ?, catatan = ? WHERE bulan = ?', [$s ?: null, $h ?: null, trim($_POST['catatan'] ?? '') ?: null, $bulan]);
            if ($s) set_pengaturan('siswa_default', (string)$s);
            log_act('Ubah data periode ' . bulan_label($bulan) . " (siswa $s, hari $h)", 'periode');
            flash('Data periode tersimpan.');
        } elseif ($aksi === 'tutup') {
            wajib_buka($bulan);
            if (sk_aktif() && sk_db()) sk_terapkan($bulan);   // pastikan data SIKENDALI terbaru ikut sebelum dikunci
            $nv = (int)val("SELECT COUNT(*) FROM transaksi WHERE bulan = ? AND status_verif <> 'ok'", [$bulan]);
            if ($nv) throw new RuntimeException("Masih ada $nv pengeluaran yang belum diverifikasi Manager Keuangan / perlu diperbaiki. Selesaikan dulu sebelum tutup buku.");
            q("UPDATE periode SET status = 'tutup', ditutup_oleh = ?, ditutup_at = ? WHERE bulan = ?", [$me['id'], now(), $bulan]);
            log_act('Tutup buku ' . bulan_label($bulan) . ' (total ' . rupiah(total_bulan($bulan)) . ')', 'periode');
            notif_tutup_buku($bulan);
            flash('Buku ' . bulan_label($bulan) . ' ditutup. Angka bulan ini terkunci.');
        } elseif ($aksi === 'buka' && is_admin()) {
            q("UPDATE periode SET status = 'buka', ditutup_oleh = NULL, ditutup_at = NULL WHERE bulan = ?", [$bulan]);
            log_act('Buka kembali buku ' . bulan_label($bulan), 'periode');
            flash('Buku ' . bulan_label($bulan) . ' dibuka kembali untuk koreksi.', 'warning');
        }
    } catch (RuntimeException $e) { flash($e->getMessage(), 'danger'); }
    redirect('rekap.php?bulan=' . $bulan);
}

$auto = sk_otomatis($bulan);
if (($_GET['export'] ?? '') === 'xlsx') {
    require_once __DIR__ . '/inc/export.php';
    log_act('Unduh Excel rekap ' . bulan_label($bulan), 'periode');
    export_bulanan($bulan)->download('Laporan-Pengeluaran-' . $bulan . '.xlsx');
}

$per = periode($bulan);
$rekap = struktur_rekap($bulan);
$grand = array_sum(array_column($rekap, 'total')); $grandPrev = array_sum(array_column($rekap, 'prev'));
$grandAng = array_sum(array_column($rekap, 'ang')); $adaAng = (bool)array_filter(array_column($rekap, 'ada_ang'));
$tutup = $per['status'] === 'tutup';
$skBelum = 0;
if (!$tutup && sk_aktif() && sk_db()) { $h = sk_bandingkan($bulan); $skBelum = count($h['baru']) + count($h['berubah']); }
$belumBln = row("SELECT COUNT(*) n, COALESCE(SUM(biaya),0) t FROM transaksi WHERE bulan = ? AND status_bayar = 'belum'", [$bulan]);
$oleh = $per['ditutup_oleh'] ? val('SELECT nama FROM users WHERE id = ?', [$per['ditutup_oleh']]) : null;

$title = 'Rekap ' . bulan_label($bulan);
require __DIR__ . '/inc/header.php';
?>
<div class="kop"><h2>LAPORAN <?= e(strtoupper(APP_UNIT)) ?></h2><div><?= e(bulan_label($bulan, true)) ?> · <?= e(APP_COMPANY) ?></div></div>
<div class="page-head d-flex flex-wrap justify-content-between align-items-end gap-3 no-print">
  <div>
    <h1>Rekap Bulanan</h1>
    <p><?= bulan_label($bulan) ?> · <?= $tutup ? '<span class="lock-note"><i class="bi bi-lock-fill"></i>Tutup buku ' . e(tgl($per['ditutup_at'], true)) . ($oleh ? ' oleh ' . e($oleh) : '') . '</span>' : 'Belum tutup buku' ?></p>
  </div>
  <div class="d-flex gap-2 flex-wrap">
    <a href="<?= e(url_ganti(['export' => 'xlsx'])) ?>" class="btn btn-light"><i class="bi bi-file-earmark-excel me-1"></i>Excel (Master + rincian)</a>
    <button type="button" class="btn btn-light" onclick="window.print()"><i class="bi bi-printer me-1"></i>Cetak</button>
  </div>
</div>
<?php if ($auto && ($auto['baru'] || $auto['ubah'])): ?><div class="alert alert-success no-print"><i class="bi bi-link-45deg me-1"></i>Otomatis ditarik dari SIKENDALI: <?= $auto['baru'] ?> data baru, <?= $auto['ubah'] ?> diperbarui.</div><?php endif; ?>

<div class="row g-3 mb-3 no-print">
  <div class="col-6 col-lg-3"><div class="kpi hot"><div class="kpi-top">Total pengeluaran <span class="kpi-ico"><i class="bi bi-cash-stack"></i></span></div><div class="kpi-val fs-4"><?= rupiah_ringkas($grand) ?></div><div class="kpi-foot"><?= trend_badge($grand, $grandPrev) ?> vs <?= label_bulan_pendek(bulan_geser($bulan, -1)) ?><?= $belumBln['n'] ? ' · ' . rupiah_ringkas($belumBln['t']) . ' belum dibayar' : '' ?></div></div></div>
  <div class="col-6 col-lg-3"><div class="kpi"><div class="kpi-top">Anggaran <span class="kpi-ico"><i class="bi bi-bullseye"></i></span></div><div class="kpi-val fs-4"><?= $adaAng ? rupiah_ringkas($grandAng) : '–' ?></div><div class="kpi-foot"><?= $adaAng ? 'terpakai ' . persen($grandAng ? $grand / $grandAng * 100 : 0, 0) : 'belum diisi' ?></div></div></div>
  <?php foreach ($rekap as $b) if ($b['pos']['per_siswa'] === 'hari'): $ps = per_siswa($b['total'], $per, 'hari'); ?>
  <div class="col-6 col-lg-3"><div class="kpi"><div class="kpi-top"><?= e($b['pos']['nama']) ?>/siswa/hari <span class="kpi-ico"><i class="bi bi-egg-fried"></i></span></div><div class="kpi-val fs-4"><?= $ps !== null ? rupiah($ps) : '–' ?></div><div class="kpi-foot"><?= $per['jumlah_siswa'] ?> siswa · <?= $per['jumlah_hari'] ?> hari<?= $ps ? ' · ' . rupiah($ps / 3) . '/porsi (3x makan)' : '' ?></div></div></div>
  <?php break; endif; ?>
  <div class="col-6 col-lg-3"><div class="kpi"><div class="kpi-top">Transaksi <span class="kpi-ico"><i class="bi bi-receipt"></i></span></div><div class="kpi-val fs-4"><?= (int)val('SELECT COUNT(*) FROM transaksi WHERE bulan = ?', [$bulan]) ?></div><div class="kpi-foot"><?= (int)val("SELECT COUNT(*) FROM transaksi WHERE bulan = ? AND sumber IN ('sk_pengajuan','sk_kas')", [$bulan]) ?> dari SIKENDALI</div></div></div>
</div>

<div class="row g-3">
  <div class="col-xl-9">
    <div class="card"><div class="card-body">
      <div class="table-wrap"><table class="table table-sm lap-table">
        <thead><tr><th>Pengeluaran</th><th class="num-col"><?= e(label_bulan_pendek($bulan) . ' ' . substr($bulan, 0, 4)) ?></th><th class="num-col"><?= e(label_bulan_pendek(bulan_geser($bulan, -1))) ?></th><th class="num-col">Perubahan</th><?php if ($adaAng): ?><th class="num-col">Anggaran</th><th class="num-col">Sisa</th><?php endif; ?></tr></thead>
        <tbody>
        <?php foreach ($rekap as $b): $p = $b['pos']; ?>
          <tr class="pos-head"><td colspan="<?= $adaAng ? 6 : 4 ?>"><a href="laporan_pos.php?pos=<?= $p['id'] ?>&bulan=<?= $bulan ?>" class="text-reset"><?= e(strtoupper($p['nama'])) ?></a><?= $p['jenis'] === 'kegiatan' ? ' <span class="chip">kegiatan</span>' : '' ?></td></tr>
          <?php foreach ($b['grup'] as $g): if ($g['nama']): ?><tr class="grup-head"><td colspan="<?= $adaAng ? 6 : 4 ?>"><?= e($g['nama']) ?> :</td></tr><?php endif; foreach ($g['akun'] as $a): ?>
            <tr class="<?= $g['nama'] ? 'akun-ind' : '' ?>">
              <td><a href="transaksi.php?bulan=<?= $bulan ?>&pos=<?= $p['id'] ?>&akun=<?= $a['id'] ?>" class="text-reset"><?= e($a['nama']) ?></a></td>
              <td class="num-col<?= $a['cur'] ? '' : ' text-body-secondary' ?>"><?= rupiah($a['cur'], false) ?></td>
              <td class="num-col text-body-secondary"><?= rupiah($a['prev'], false) ?></td>
              <td class="num-col"><?= ($a['cur'] || $a['prev']) ? trend_badge($a['cur'], $a['prev']) : '' ?></td>
              <?php if ($adaAng): ?><td class="num-col"><?= $a['ang'] !== null ? rupiah($a['ang'], false) : '' ?></td><td class="num-col <?= $a['ang'] !== null && $a['cur'] > $a['ang'] ? 'text-danger fw-semibold' : '' ?>"><?= $a['ang'] !== null ? rupiah($a['ang'] - $a['cur'], false) : '' ?></td><?php endif; ?>
            </tr>
          <?php endforeach; endforeach; ?>
          <tr class="tot"><td>Total <?= e($p['nama']) ?></td><td class="num-col"><?= rupiah($b['total'], false) ?></td><td class="num-col"><?= rupiah($b['prev'], false) ?></td><td class="num-col"><?= trend_badge($b['total'], $b['prev']) ?></td><?php if ($adaAng): ?><td class="num-col"><?= $b['ada_ang'] ? rupiah($b['ang'], false) : '' ?></td><td class="num-col"><?= $b['ada_ang'] ? rupiah($b['ang'] - $b['total'], false) : '' ?></td><?php endif; ?></tr>
          <?php if ($p['per_siswa'] && ($ps = per_siswa($b['total'], $per, $p['per_siswa'])) !== null): ?>
            <tr><td class="sub" colspan="<?= $adaAng ? 6 : 4 ?>">Biaya per siswa <?= $p['per_siswa'] === 'hari' ? 'per hari: <b>' . rupiah($ps) . '</b> · per bulan: <b>' . rupiah($b['total'] / $per['jumlah_siswa']) . '</b>' : 'per bulan: <b>' . rupiah($ps) . '</b>' ?> (<?= $per['jumlah_siswa'] ?> siswa)</td></tr>
          <?php endif; ?>
          <tr><td colspan="<?= $adaAng ? 6 : 4 ?>" style="border:0;padding:4px"></td></tr>
        <?php endforeach; ?>
          <tr class="grand"><td>GRANDTOTAL PENGELUARAN</td><td class="num-col"><?= rupiah($grand, false) ?></td><td class="num-col"><?= rupiah($grandPrev, false) ?></td><td class="num-col"><?= trend_badge($grand, $grandPrev) ?></td><?php if ($adaAng): ?><td class="num-col"><?= rupiah($grandAng, false) ?></td><td class="num-col"><?= rupiah($grandAng - $grand, false) ?></td><?php endif; ?></tr>
        </tbody>
      </table></div>
    </div></div>
  </div>

  <div class="col-xl-3 no-print">
    <div class="card mb-3"><div class="card-body">
      <div class="card-title-row"><h2>Data bulan ini</h2></div>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="aksi" value="periode"><input type="hidden" name="bulan" value="<?= e($bulan) ?>">
        <div class="mb-2"><label class="form-label">Jumlah siswa</label><input name="jumlah_siswa" class="form-control num-in" value="<?= $per['jumlah_siswa'] ?: '' ?>" <?= $tutup || !boleh_ubah() ? 'disabled' : '' ?>><?php if (!$per['siswa_diisi']): ?><div class="form-text">Memakai angka bulan sebelumnya. Simpan untuk menetapkan.</div><?php endif; ?></div>
        <div class="mb-2"><label class="form-label">Jumlah hari</label><input name="jumlah_hari" class="form-control num-in" value="<?= $per['jumlah_hari'] ?>" <?= $tutup || !boleh_ubah() ? 'disabled' : '' ?>></div>
        <div class="mb-2"><label class="form-label">Catatan</label><textarea name="catatan" class="form-control" rows="2" <?= $tutup || !boleh_ubah() ? 'disabled' : '' ?>><?= e($per['catatan']) ?></textarea></div>
        <?php if (!$tutup && boleh_ubah()): ?><button class="btn btn-light btn-sm">Simpan</button><?php endif; ?>
      </form>
    </div></div>

    <?php if (boleh_ubah()): ?>
    <div class="card"><div class="card-body">
      <div class="card-title-row"><h2>Tutup buku</h2></div>
      <?php if ($tutup): ?>
        <p class="small mb-2">Angka <?= bulan_label($bulan) ?> terkunci: tidak bisa ditambah, diubah, atau dihapus.</p>
        <?php if (is_admin()): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="bulan" value="<?= e($bulan) ?>"><button class="btn btn-outline-warning btn-sm" name="aksi" value="buka" data-confirm="Buka kembali buku <?= bulan_label($bulan) ?> untuk koreksi?"><i class="bi bi-unlock me-1"></i>Buka kembali</button></form><?php else: ?><p class="sub mb-0">Hanya Superadmin yang bisa membuka kembali.</p><?php endif; ?>
      <?php else: ?>
        <ul class="small ps-3 mb-3">
          <li><?= $skBelum ? '<span class="text-danger">' . $skBelum . ' data SIKENDALI belum ditarik</span> (akan ditarik otomatis saat tutup buku)' : 'Data SIKENDALI sudah lengkap' ?></li>
          <?php $nvB = (int)val("SELECT COUNT(*) FROM transaksi WHERE bulan = ? AND status_verif <> 'ok'", [$bulan]); ?>
          <li><?= $nvB ? '<a class="text-danger" href="' . (is_verifikator() ? 'verifikasi.php' : 'transaksi.php?sumber=verif&bulan=' . $bulan) . '">' . $nvB . ' pengeluaran belum terverifikasi</a> (wajib sebelum tutup buku)' : 'Semua pengeluaran terverifikasi' ?></li>
          <li><?= $belumBln['n'] ? '<a class="text-danger" href="pembayaran.php">' . $belumBln['n'] . ' pengajuan belum dibayar (' . rupiah($belumBln['t']) . ')</a>' : 'Semua pengajuan sudah dibayar' ?></li>
          <li><?= (int)val('SELECT COUNT(*) FROM tagihan WHERE bulan = ?', [$bulan]) ?> tagihan bersama tercatat</li>
          <li>Jumlah siswa: <?= $per['siswa_diisi'] ? $per['jumlah_siswa'] : '<span class="text-danger">belum ditetapkan</span>' ?></li>
        </ul>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="bulan" value="<?= e($bulan) ?>"><button class="btn btn-primary btn-sm" name="aksi" value="tutup" data-confirm="Tutup buku <?= bulan_label($bulan) ?>? Setelah ditutup, data bulan ini tidak bisa diubah."><i class="bi bi-lock me-1"></i>Tutup buku <?= bulan_label($bulan) ?></button></form>
      <?php endif; ?>
    </div></div>
    <?php endif; ?>
  </div>
</div>
<?php require __DIR__ . '/inc/footer.php';
