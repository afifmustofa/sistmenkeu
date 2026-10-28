<?php
// Tarik data dari SIKENDALI: pengajuan dana yang disetujui + belanja kas kecil Dapur/Laundry.
require_once __DIR__ . '/inc/auth.php';
$me = require_login();
$bulan = bulan_aktif();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $aksi = $_POST['aksi'] ?? '';
    try {
        if ($aksi === 'tarik') {
            $n = sk_terapkan($bulan, array_map('intval', (array)($_POST['hapus'] ?? [])));
            unset($_SESSION['sk_cnt']);
            flash("Selesai: {$n['baru']} data baru masuk, {$n['ubah']} diperbarui" . ($n['hapus'] ? ", {$n['hapus']} dihapus" : '') . '.');
        } elseif ($aksi === 'map') {
            foreach (array_keys(SK_SUMBER) as $k) set_pengaturan('map_' . $k, (string)(int)($_POST['map'][$k] ?? 0));
            set_pengaturan('sinkron_otomatis', isset($_POST['otomatis']) ? '1' : '0');
            unset($_SESSION['sk_cnt']);
            log_act('Ubah pemetaan SIKENDALI', 'sinkron');
            flash('Pengaturan sambungan tersimpan. Data yang ditarik berikutnya memakai akun baru; data lama bisa dipindah lewat Ubah pengeluaran.');
        }
    } catch (RuntimeException $e) { flash($e->getMessage(), 'danger'); }
    catch (PDOException $e) { error_log('[SISMENKEU] SIKENDALI: ' . $e->getMessage()); flash('Gagal membaca/menyimpan data SIKENDALI. Periksa sambungan database SIKENDALI lalu coba lagi.', 'danger'); }
    redirect('sikendali.php?bulan=' . $bulan);
}

$aktif = sk_aktif();
$db = $aktif ? sk_db() : null;
$h = $db ? sk_bandingkan($bulan) : null;
$tutup = bulan_tutup($bulan);
$akunAll = []; foreach (daftar_akun() as $a) $akunAll[(int)$a['id']] = $a;
$total = $h ? array_sum(array_map(fn($k) => $k['biaya'], array_merge($h['baru'], $h['berubah'], $h['sama']))) : 0;

$title = 'Tarik SIKENDALI';
require __DIR__ . '/inc/header.php';

$baris = function (array $k, string $status, string $catatan = '') use ($akunAll) {
    $a = $akunAll[$k['akun_id']] ?? null;
    echo '<tr><td class="text-nowrap">' . tgl_pendek($k['tanggal']) . '<div class="sub">' . e($k['no_bukti']) . '</div></td>'
       . '<td>' . e($k['uraian']) . '<div class="sub">' . e(SK_SUMBER[$k['kunci']][0] ?? $k['kunci']) . ' · ' . e($k['info']) . ($catatan ? ' · <b>' . e($catatan) . '</b>' : '') . '</div></td>'
       . '<td class="small">' . ($a ? e($a['pos_nama']) . ' · ' . e($a['nama']) : '<span class="text-danger">belum dipetakan</span>') . ($k['subkelompok'] ? '<div class="sub">' . e($k['subkelompok']) . '</div>' : '') . '</td>'
       . '<td class="small">' . e($k['vendor']) . '<div class="sub">' . e($k['pic']) . '</div></td>'
       . '<td class="num-col fw-semibold">' . rupiah($k['biaya']) . '</td>'
       . '<td>' . $status . ($k['final'] ? '' : ' <span class="status warn" title="Nominal akan diperbarui otomatis setelah Manager Finance mengonfirmasi realisasi">menunggu realisasi</span>') . '</td>'
       . '<td class="text-end">' . ($k['url'] ? '<a class="link-ext" href="' . e($k['url']) . '" target="_blank" rel="noopener">SIKENDALI <i class="bi bi-box-arrow-up-right"></i></a>' : '') . '</td></tr>';
};
?>
<div class="page-head d-flex flex-wrap justify-content-between align-items-end gap-3">
  <div><h1>Tarik dari SIKENDALI</h1><p>Pengajuan dana yang sudah disetujui dan belanja kas kecil Dapur/Laundry masuk otomatis ke laporan, tanpa ketik ulang dan tanpa dobel.</p></div>
  <?php if ($h && !$tutup && ($h['baru'] || $h['berubah'] || $h['hilang'])): ?>
    <button form="f-tarik" class="btn btn-primary"><i class="bi bi-cloud-arrow-down me-1"></i>Tarik <?= count($h['baru']) + count($h['berubah']) ?> data sekarang</button>
  <?php endif; ?>
</div>

<?php if (!$aktif): ?>
  <div class="card mb-3"><div class="card-body">
    <h2 class="h5"><i class="bi bi-plug me-1"></i>Belum disambungkan</h2>
    <p class="mb-2">Isi bagian <b>Sambungan ke SIKENDALI</b> di file <code>config.php</code>:</p>
    <ol class="mb-0">
      <li>cPanel → <b>MySQL® Databases</b> → bagian <i>Add User To Database</i>: pilih user database SISMENKEU dan database SIKENDALI, beri hak <b>SELECT</b> saja.</li>
      <li>Di <code>config.php</code> isi <code>SK_DB_NAME</code> (nama database SIKENDALI), <code>SK_DB_USER</code> dan <code>SK_DB_PASS</code> (user SISMENKEU), serta <code>SK_URL</code> (alamat SIKENDALI).</li>
      <li>Muat ulang halaman ini.</li>
    </ol>
  </div></div>
<?php elseif (!$db): ?>
  <div class="alert alert-danger"><b>Gagal tersambung ke database SIKENDALI.</b> Periksa SK_DB_NAME / SK_DB_USER / SK_DB_PASS di config.php dan pastikan user punya hak SELECT pada database SIKENDALI.<?php if (is_admin() && !empty($GLOBALS['sk_galat'])): ?><div class="small mt-1"><code><?= e($GLOBALS['sk_galat']) ?></code></div><?php endif; ?></div>
<?php else: ?>
  <div class="row g-3 mb-3">
    <div class="col-6 col-lg-3"><div class="kpi<?= $h['baru'] ? ' hot' : '' ?>"><div class="kpi-top">Baru <span class="kpi-ico"><i class="bi bi-plus-lg"></i></span></div><div class="kpi-val"><?= count($h['baru']) ?></div><div class="kpi-foot">belum masuk laporan</div></div></div>
    <div class="col-6 col-lg-3"><div class="kpi"><div class="kpi-top">Berubah <span class="kpi-ico"><i class="bi bi-arrow-repeat"></i></span></div><div class="kpi-val"><?= count($h['berubah']) ?></div><div class="kpi-foot">nominal/data berbeda</div></div></div>
    <div class="col-6 col-lg-3"><div class="kpi"><div class="kpi-top">Sudah sesuai <span class="kpi-ico"><i class="bi bi-check2"></i></span></div><div class="kpi-val"><?= count($h['sama']) ?></div><div class="kpi-foot">sudah di laporan</div></div></div>
    <div class="col-6 col-lg-3"><div class="kpi"><div class="kpi-top">Total SIKENDALI <span class="kpi-ico"><i class="bi bi-cash"></i></span></div><div class="kpi-val fs-4"><?= rupiah_ringkas($total) ?></div><div class="kpi-foot"><?= bulan_label($bulan) ?></div></div></div>
  </div>
  <?php if ($tutup): ?><div class="alert alert-warning"><i class="bi bi-lock-fill me-1"></i><?= bulan_label($bulan) ?> sudah tutup buku; data SIKENDALI tidak ditarik lagi untuk bulan ini.</div><?php endif; ?>
  <?php if ($h['tanpa_map']): ?><div class="alert alert-warning"><?= count($h['tanpa_map']) ?> data belum punya akun tujuan. Atur pemetaan di bawah.</div><?php endif; ?>

  <form method="post" id="f-tarik"><?= csrf_field() ?><input type="hidden" name="aksi" value="tarik"><input type="hidden" name="bulan" value="<?= e($bulan) ?>">
  <div class="card mb-3"><div class="card-body">
    <div class="card-title-row"><h2>Data SIKENDALI · <?= bulan_label($bulan) ?></h2><span class="sub">Terakhir ditarik: <?= ($t = pengaturan('sinkron_terakhir')) ? tgl($t, true) : '–' ?></span></div>
    <?php if (!$h['baru'] && !$h['berubah'] && !$h['sama'] && !$h['hilang'] && !$h['tanpa_map']): ?>
      <p class="text-body-secondary mb-0">Tidak ada pengajuan disetujui atau belanja kas kecil di SIKENDALI untuk <?= bulan_label($bulan) ?>.</p>
    <?php else: ?>
    <div class="table-responsive"><table class="table table-sm align-middle">
      <thead><tr><th>Tanggal</th><th>Uraian</th><th>Masuk ke</th><th>Vendor / oleh</th><th class="num-col">Nominal</th><th>Status</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($h['baru'] as $k) $baris($k, '<span class="status ok">baru</span>'); ?>
      <?php foreach ($h['berubah'] as $k) $baris($k, '<span class="status warn">berubah</span>', implode(', ', $k['beda'])); ?>
      <?php foreach ($h['tanpa_map'] as $k) $baris($k, '<span class="status bad">tanpa akun</span>'); ?>
      <?php foreach ($h['sama'] as $k) $baris($k, '<span class="status muted">sudah masuk</span>'); ?>
      <?php foreach ($h['hilang'] as $t): ?>
        <tr class="table-danger-subtle"><td><?= tgl_pendek($t['tanggal']) ?><div class="sub"><?= e($t['no_bukti']) ?></div></td><td><?= e($t['uraian']) ?><div class="sub">Sudah di laporan, tetapi tidak lagi berstatus disetujui / sudah dihapus di SIKENDALI<?= $t['status_bayar'] === 'dibayar' ? ' · <b class="text-danger">sudah dibayar ' . e(tgl($t['tgl_bayar'])) . ', minta pengembalian dana sebelum menghapus</b>' : '' ?></div></td><td></td><td class="small"><?= e($t['vendor']) ?></td><td class="num-col"><?= rupiah($t['biaya']) ?></td>
          <td><label class="small"><input type="checkbox" class="form-check-input me-1" name="hapus[]" value="<?= $t['id'] ?>"<?= $tutup ? ' disabled' : '' ?>>hapus dari laporan</label></td><td></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <?php endif; ?>
  </div></div>
  </form>

  <div class="card"><div class="card-body">
    <div class="card-title-row"><h2>Pemetaan ke akun SISMENKEU</h2></div>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="aksi" value="map">
      <div class="row g-3">
      <?php foreach (SK_SUMBER as $k => [$lbl, $sub, $unit]): ?>
        <div class="col-md-6"><label class="form-label"><?= e($lbl) ?></label><select name="map[<?= $k ?>]" class="form-select"><option value="0">— jangan ditarik —</option><?= opsi_akun(sk_map($k)) ?></select></div>
      <?php endforeach; ?>
      </div>
      <div class="form-check mt-3"><input class="form-check-input" type="checkbox" name="otomatis" id="oto"<?= pengaturan('sinkron_otomatis', '1') === '1' ? ' checked' : '' ?>><label class="form-check-label" for="oto">Tarik otomatis saat Finance membuka Dashboard, Rekap, atau Laporan (data yang hilang di SIKENDALI tetap harus dihapus manual di sini)</label></div>
      <button class="btn btn-primary mt-3">Simpan pemetaan</button>
    </form>
  </div></div>
<?php endif; ?>
<?php require __DIR__ . '/inc/footer.php';
