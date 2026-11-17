<?php
// Tarik pengajuan dana proyek dari SIPROYEK yang sudah disetujui Manajer/Direktur → antrean Pembayaran.
require_once __DIR__ . '/inc/auth.php';
$me = require_login();
$bulan = bulan_aktif();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $aksi = $_POST['aksi'] ?? '';
    try {
        if ($aksi === 'tarik') {
            $n = sp_terapkan($bulan, array_map('intval', (array)($_POST['hapus'] ?? [])));
            unset($_SESSION['sp_cnt']);
            flash("Selesai: {$n['baru']} pengajuan baru masuk, {$n['ubah']} diperbarui" . ($n['hapus'] ? ", {$n['hapus']} dihapus" : '') . '.');
        } elseif ($aksi === 'map') {
            set_pengaturan('sp_map_0', (string)(int)($_POST['map'][0] ?? 0));
            foreach ((array)($_POST['map'] ?? []) as $pid => $aid) {
                $pid = (int)$pid; if (!$pid) continue;
                $aid = (string)($aid ?? '');
                set_pengaturan('sp_map_' . $pid, $aid === '' ? '' : (string)(int)$aid);   // kosong = ikut akun cadangan, -1 = jangan ditarik
            }
            set_pengaturan('sp_otomatis', isset($_POST['otomatis']) ? '1' : '0');
            set_pengaturan('bayar_tulis_siproyek', isset($_POST['tulis']) ? '1' : '0');
            unset($_SESSION['sp_cnt']);
            log_act('Ubah pemetaan SIPROYEK', 'sinkron');
            flash('Pengaturan sambungan SIPROYEK tersimpan. Pengajuan berikutnya memakai akun baru; data lama bisa dipindah lewat Ubah pengeluaran.');
        }
    } catch (RuntimeException $e) { flash($e->getMessage(), 'danger'); }
    catch (PDOException $e) { error_log('[SISMENKEU] SIPROYEK: ' . $e->getMessage()); flash('Gagal membaca/menyimpan data SIPROYEK. Periksa sambungan database SIPROYEK lalu coba lagi.', 'danger'); }
    redirect('siproyek.php?bulan=' . $bulan);
}

$aktif = sp_aktif();
$db = $aktif ? sp_db() : null;
$h = null; $galat = null;
if ($db) { try { $h = sp_bandingkan($bulan); } catch (PDOException $e) { $galat = $e->getMessage(); error_log('[SISMENKEU] SIPROYEK: ' . $galat); } }
$tutup = bulan_tutup($bulan);
$akunAll = []; foreach (daftar_akun() as $a) $akunAll[(int)$a['id']] = $a;
$total = $h ? array_sum(array_map(fn($k) => $k['biaya'], array_merge($h['baru'], $h['berubah'], $h['sama']))) : 0;
$proyek = $db ? sp_proyek() : [];

$title = 'Tarik SIPROYEK';
require __DIR__ . '/inc/header.php';

$baris = function (array $k, string $status, string $catatan = '') use ($akunAll) {
    $aid = $k['trx']['akun_id'] ?? $k['akun_id'];
    $a = $akunAll[(int)$aid] ?? null;
    echo '<tr><td class="text-nowrap">' . tgl_pendek($k['tanggal']) . '<div class="sub">' . e($k['no_bukti']) . '</div></td>'
       . '<td>' . e($k['uraian']) . '<div class="sub">' . e($k['info']) . ($catatan ? ' · <b>' . e($catatan) . '</b>' : '') . '</div></td>'
       . '<td class="small">' . ($a ? e($a['pos_nama']) . ' · ' . e($a['nama']) : '<span class="text-danger">belum dipetakan</span>') . ($k['subkelompok'] ? '<div class="sub">' . e($k['subkelompok']) . '</div>' : '') . '</td>'
       . '<td class="small">' . e($k['vendor']) . '<div class="sub">' . e($k['pic']) . '</div></td>'
       . '<td class="num-col fw-semibold">' . rupiah($k['biaya']) . '</td>'
       . '<td>' . $status . ($k['bayar_sk'] ? ' <span class="status muted" title="Sudah ditandai dibayar langsung di SIPROYEK">dibayar di SIPROYEK</span>' : '') . '</td>'
       . '<td class="text-end">' . ($k['url'] ? '<a class="link-ext" href="' . e($k['url']) . '" target="_blank" rel="noopener">SIPROYEK <i class="bi bi-box-arrow-up-right"></i></a>' : '') . '</td></tr>';
};
?>
<div class="page-head d-flex flex-wrap justify-content-between align-items-end gap-3">
  <div><h1>Tarik dari SIPROYEK</h1><p>Pengajuan dana proyek yang sudah disetujui Manajer/Direktur di SIPROYEK masuk otomatis ke antrean Pembayaran. Setelah dibayar di sini, status "Dibayar" dan bukti bayarnya terkirim balik ke SIPROYEK.</p></div>
  <?php if ($h && !$tutup && ($h['baru'] || $h['berubah'] || $h['hilang'])): ?>
    <button form="f-tarik" class="btn btn-primary"><i class="bi bi-cloud-arrow-down me-1"></i>Tarik <?= count($h['baru']) + count($h['berubah']) ?> data sekarang</button>
  <?php endif; ?>
</div>

<?php if (!$aktif): ?>
  <div class="card mb-3"><div class="card-body">
    <h2 class="h5"><i class="bi bi-plug me-1"></i>Belum disambungkan</h2>
    <p class="mb-2">Isi bagian <b>Sambungan ke SIPROYEK</b> di file <code>config.php</code>:</p>
    <ol class="mb-0">
      <li>cPanel → <b>MySQL® Databases</b> → <i>Add User To Database</i>: pilih user database SISMENKEU dan database SIPROYEK. Beri hak <b>SELECT</b>, <b>UPDATE</b>, dan <b>INSERT</b> (UPDATE dipakai untuk menandai pengajuan "Dibayar", INSERT untuk catatan riwayatnya).</li>
      <li>Di <code>config.php</code> isi <code>SP_DB_NAME</code> (nama database SIPROYEK), <code>SP_DB_USER</code> dan <code>SP_DB_PASS</code> (user SISMENKEU), serta <code>SP_URL</code> (alamat SIPROYEK). Contohnya ada di <code>config.example.php</code>.</li>
      <li>Muat ulang halaman ini, lalu atur akun tujuan untuk tiap proyek.</li>
    </ol>
    <?php
      // Pemeriksaan: apakah baris SP_DB_NAME benar-benar ada di config.php yang dibaca sistem ini
      $cfgPath = realpath(__DIR__ . '/config.php'); $cfgIsi = $cfgPath ? (string)@file_get_contents($cfgPath) : '';
      $adaBaris = (bool)preg_match("/^\s*define\(\s*['\"]SP_DB_NAME['\"]\s*,\s*['\"]([^'\"]*)['\"]/m", $cfgIsi, $mm);
      $nilaiFile = $adaBaris ? $mm[1] : null;
      if ($adaBaris && $nilaiFile !== '' && function_exists('opcache_invalidate')) @opcache_invalidate($cfgPath, true);
    ?>
    <div class="panel-soft small mt-3">
      <b>Hasil pemeriksaan config.php</b>
      <ul class="mb-0 mt-1">
        <li>File yang dibaca sistem: <code><?= e(is_admin() ? ($cfgPath ?: 'config.php tidak ditemukan') : 'config.php di folder utama SISMENKEU') ?></code></li>
        <?php if (!$adaBaris): ?>
          <li class="text-danger">Baris <code>define('SP_DB_NAME', ...)</code> <b>tidak ada</b> di file itu. Kemungkinan baris SP_DB_... ditambahkan ke <code>config.example.php</code>, atau ke config.php di folder lain. Tambahkan 5 baris SP_DB_HOST, SP_DB_NAME, SP_DB_USER, SP_DB_PASS, SP_URL ke file di atas.</li>
        <?php elseif ($nilaiFile === ''): ?>
          <li class="text-danger">Baris SP_DB_NAME ada, tetapi isinya masih kosong (<code>''</code>). Isi dengan nama database SIPROYEK, mis. <code>kelr6491_siproyek</code>.</li>
        <?php else: ?>
          <li>Baris SP_DB_NAME ada dan berisi <code><?= e($nilaiFile) ?></code>, tetapi belum terbaca oleh PHP. Biasanya karena cache server (OPcache). Tunggu 1–2 menit lalu muat ulang; bila tetap, pastikan baris itu tidak berada setelah baris lain yang sudah mendefinisikan SP_DB_NAME kosong, dan tidak di dalam komentar.</li>
        <?php endif; ?>
      </ul>
    </div>
  </div></div>
<?php elseif (!$db || $galat): ?>
  <div class="alert alert-danger"><b><?= $galat ? 'Struktur database SIPROYEK tidak dikenali.' : 'Gagal tersambung ke database SIPROYEK.' ?></b> Periksa SP_DB_NAME / SP_DB_USER / SP_DB_PASS di config.php dan pastikan user punya hak SELECT pada database SIPROYEK.<?php if (is_admin() && ($g = $galat ?: ($GLOBALS['sp_galat'] ?? ''))): ?><div class="small mt-1"><code><?= e($g) ?></code></div><?php endif; ?></div>
<?php else: ?>
  <div class="row g-3 mb-3">
    <div class="col-6 col-lg-3"><div class="kpi<?= $h['baru'] ? ' hot' : '' ?>"><div class="kpi-top">Baru <span class="kpi-ico"><i class="bi bi-plus-lg"></i></span></div><div class="kpi-val"><?= count($h['baru']) ?></div><div class="kpi-foot">belum masuk antrean</div></div></div>
    <div class="col-6 col-lg-3"><div class="kpi"><div class="kpi-top">Berubah <span class="kpi-ico"><i class="bi bi-arrow-repeat"></i></span></div><div class="kpi-val"><?= count($h['berubah']) ?></div><div class="kpi-foot">nominal/data berbeda</div></div></div>
    <div class="col-6 col-lg-3"><div class="kpi"><div class="kpi-top">Sudah sesuai <span class="kpi-ico"><i class="bi bi-check2"></i></span></div><div class="kpi-val"><?= count($h['sama']) ?></div><div class="kpi-foot">sudah di laporan</div></div></div>
    <div class="col-6 col-lg-3"><div class="kpi"><div class="kpi-top">Total SIPROYEK <span class="kpi-ico"><i class="bi bi-cash"></i></span></div><div class="kpi-val fs-4"><?= rupiah_ringkas($total) ?></div><div class="kpi-foot"><?= bulan_label($bulan) ?></div></div></div>
  </div>
  <?php if ($tutup): ?><div class="alert alert-warning"><i class="bi bi-lock-fill me-1"></i><?= bulan_label($bulan) ?> sudah tutup buku; data SIPROYEK tidak ditarik lagi untuk bulan ini.</div><?php endif; ?>
  <?php if ($h['tanpa_map']): ?><div class="alert alert-warning"><?= count($h['tanpa_map']) ?> pengajuan belum punya akun tujuan. Atur akun untuk proyeknya di bawah.</div><?php endif; ?>

  <form method="post" id="f-tarik"><?= csrf_field() ?><input type="hidden" name="aksi" value="tarik"><input type="hidden" name="bulan" value="<?= e($bulan) ?>">
  <div class="card mb-3"><div class="card-body">
    <div class="card-title-row"><h2>Pengajuan dana SIPROYEK · <?= bulan_label($bulan) ?></h2><span class="sub">Terakhir ditarik: <?= ($t = pengaturan('sp_sinkron_terakhir')) ? tgl($t, true) : '–' ?></span></div>
    <?php if (!$h['baru'] && !$h['berubah'] && !$h['sama'] && !$h['hilang'] && !$h['tanpa_map']): ?>
      <p class="text-body-secondary mb-0">Tidak ada pengajuan dana yang disetujui di SIPROYEK dengan tanggal pengajuan di <?= bulan_label($bulan) ?>.</p>
    <?php else: ?>
    <div class="table-responsive"><table class="table table-sm align-middle">
      <thead><tr><th>Tanggal</th><th>Uraian</th><th>Masuk ke</th><th>Penerima / oleh</th><th class="num-col">Nominal</th><th>Status</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($h['baru'] as $k) $baris($k, '<span class="status ok">baru</span>'); ?>
      <?php foreach ($h['berubah'] as $k) $baris($k, '<span class="status warn">berubah</span>', implode(', ', $k['beda'])); ?>
      <?php foreach ($h['tanpa_map'] as $k) $baris($k, '<span class="status bad">tanpa akun</span>'); ?>
      <?php foreach ($h['sama'] as $k) $baris($k, '<span class="status muted">sudah masuk</span>'); ?>
      <?php foreach ($h['hilang'] as $t): ?>
        <tr class="table-danger-subtle"><td><?= tgl_pendek($t['tanggal']) ?><div class="sub"><?= e($t['no_bukti']) ?></div></td><td><?= e($t['uraian']) ?><div class="sub">Sudah di laporan, tetapi di SIPROYEK tidak lagi disetujui, sudah dihapus, atau tanggalnya pindah bulan<?= $t['status_bayar'] === 'dibayar' ? ' · <b class="text-danger">sudah dibayar ' . e(tgl($t['tgl_bayar'])) . ', minta pengembalian dana sebelum menghapus</b>' : '' ?></div></td><td></td><td class="small"><?= e($t['vendor']) ?></td><td class="num-col"><?= rupiah($t['biaya']) ?></td>
          <td><label class="small"><input type="checkbox" class="form-check-input me-1" name="hapus[]" value="<?= $t['id'] ?>"<?= $tutup ? ' disabled' : '' ?>>hapus dari laporan</label></td><td></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <?php endif; ?>
  </div></div>
  </form>

  <div class="card"><div class="card-body">
    <div class="card-title-row"><h2>Akun tujuan per proyek</h2></div>
    <p class="sub">Pengajuan dana setiap proyek dicatat ke akun yang dipilih. Kelompok biaya di SIPROYEK (Pekerjaan Desain, Operasional, Pembelian Material, ...) otomatis menjadi sub-kelompok. Bila proyek punya pos sendiri dengan RAB, pilih akun di pos itu agar realisasinya bisa dipantau di menu RAB & Realisasi.</p>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="aksi" value="map">
      <div class="row g-3">
        <div class="col-md-6"><label class="form-label">Akun cadangan <span class="sub">(untuk proyek yang belum diatur)</span></label><select name="map[0]" class="form-select"><option value="0">— jangan ditarik —</option><?= opsi_akun(sp_map(0)) ?></select></div>
      <?php foreach ($proyek as $p): $v = pengaturan('sp_map_' . $p['id'], ''); ?>
        <div class="col-md-6"><label class="form-label"><?= e($p['name']) ?><?= $p['code'] ? ' <span class="sub">' . e($p['code']) . '</span>' : '' ?><?= $p['status'] === 'Selesai' ? ' <span class="status muted">selesai</span>' : '' ?></label>
          <select name="map[<?= (int)$p['id'] ?>]" class="form-select"><option value=""<?= $v === '' ? ' selected' : '' ?>>— ikut akun cadangan —</option><option value="-1"<?= $v === '-1' ? ' selected' : '' ?>>— jangan ditarik —</option><?= opsi_akun($v !== '' && (int)$v > 0 ? (int)$v : null) ?></select></div>
      <?php endforeach; ?>
      </div>
      <div class="form-check mt-3"><input class="form-check-input" type="checkbox" name="otomatis" id="oto"<?= pengaturan('sp_otomatis', '1') === '1' ? ' checked' : '' ?>><label class="form-check-label" for="oto">Tarik otomatis saat Finance membuka Dashboard, Pembayaran, Rekap, atau Laporan (data yang hilang di SIPROYEK tetap harus dihapus manual di sini)</label></div>
      <div class="form-check mt-2"><input class="form-check-input" type="checkbox" name="tulis" id="tls"<?= pengaturan('bayar_tulis_siproyek', '1') === '1' ? ' checked' : '' ?>><label class="form-check-label" for="tls">Kirim status "Dibayar" dan tautan bukti bayar ke SIPROYEK setelah dibayar di SISMENKEU</label></div>
      <button class="btn btn-primary mt-3">Simpan pengaturan</button>
    </form>
  </div></div>
<?php endif; ?>
<?php require __DIR__ . '/inc/footer.php';
