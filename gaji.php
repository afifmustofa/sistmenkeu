<?php
// Tarik total gaji per tim dari Sistem Slip Gaji ke pengeluaran SISMENKEU.
require_once __DIR__ . '/inc/auth.php';
$me = require_login();
$bulan = bulan_aktif();
$draft = !empty($_GET['draft']) || !empty($_POST['draft']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    try {
        if (($_POST['aksi'] ?? '') === 'map') {
            foreach ($_POST['map'] ?? [] as $key => $aid) {
                [$pid, $dep] = explode('|', (string)hex2bin(preg_replace('/[^0-9a-f]/', '', (string)$key)), 2) + [1 => ''];
                q('INSERT INTO gaji_map (perusahaan_id, departemen, akun_id) VALUES (?,?,?) ON DUPLICATE KEY UPDATE akun_id = VALUES(akun_id)', [(int)$pid, $dep, (int)$aid ?: null]);
            }
            set_pengaturan('gaji_dasar', ($_POST['dasar'] ?? 'thp') === 'bruto' ? 'bruto' : 'thp');
            log_act('Ubah pemetaan gaji', 'gaji');
            flash('Pemetaan tersimpan.');
        }
        if (in_array($_POST['aksi'] ?? '', ['map', 'tarik'], true) && isset($_POST['tarik'])) {
            $n = gj_terapkan($bulan, $draft);
            flash("Gaji " . bulan_label($bulan) . " ditarik: {$n['baru']} baru, {$n['ubah']} diperbarui, {$n['hapus']} dihapus.");
        }
    } catch (RuntimeException $e) { flash($e->getMessage(), 'danger'); }
    redirect('gaji.php?bulan=' . $bulan . ($draft ? '&draft=1' : ''));
}

$ok = gj_aktif() && gj_db();
$grup = $ok ? gj_ringkas($bulan, true) : [];
$map = gj_map();
$usulan = $ok ? gj_usulan($bulan, $draft) : [];
$ada = []; foreach (rows("SELECT * FROM transaksi WHERE sumber = 'gaji' AND bulan = ?", [$bulan]) as $t) $ada[$t['sumber_ref']] = $t;
// semua kombinasi perusahaan+departemen yang pernah ada (untuk pemetaan)
$semua = $ok ? gj_rows("SELECT DISTINCT k.perusahaan_id, p.nama AS perusahaan, COALESCE(k.departemen, '') AS departemen, COUNT(*) n FROM karyawan k JOIN perusahaan p ON p.id = k.perusahaan_id WHERE k.status = 'aktif' GROUP BY k.perusahaan_id, p.nama, COALESCE(k.departemen, '') ORDER BY p.nama, departemen") : [];
$title = 'Tarik Gaji';
require __DIR__ . '/inc/header.php';
?>
<div class="page-head"><h1>Tarik Gaji</h1><p>Total gaji per tim diambil dari <b>Sistem Slip Gaji</b> (periode yang sudah difinalisasi), lalu dicatat sebagai pengeluaran di akun yang sesuai, misalnya Dapur › Biaya Gaji.</p></div>
<?php if (!gj_aktif()): ?>
  <div class="card"><div class="card-body"><h2 class="h5"><i class="bi bi-plug me-1"></i>Belum disambungkan</h2>
    <ol class="mb-0"><li>cPanel → <b>MySQL® Databases</b> → <i>Add User To Database</i>: tambahkan user database SISMENKEU ke database Sistem Slip Gaji dengan hak <b>SELECT</b>.</li><li>Isi <code>GJ_DB_NAME</code>, <code>GJ_DB_USER</code>, <code>GJ_DB_PASS</code> di <code>config.php</code>, lalu muat ulang halaman ini.</li></ol></div></div>
<?php elseif (!$ok): ?>
  <div class="alert alert-danger">Gagal tersambung ke database Sistem Slip Gaji. Periksa pengaturan GJ_DB_* di config.php.</div>
<?php else: ?>
<form method="post"><?= csrf_field() ?><input type="hidden" name="aksi" value="map"><?php if ($draft): ?><input type="hidden" name="draft" value="1"><?php endif; ?>
<div class="row g-3">
  <div class="col-xl-7">
    <div class="card"><div class="card-body">
      <div class="card-title-row"><h2>Gaji <?= bulan_label($bulan) ?></h2><a class="small" href="gaji.php?bulan=<?= $bulan ?><?= $draft ? '' : '&draft=1' ?>"><?= $draft ? 'Hanya periode final' : 'Sertakan periode draft' ?></a></div>
      <?php if (!$grup): ?><p class="text-body-secondary mb-0">Belum ada periode gaji <?= bulan_label($bulan) ?> di Sistem Slip Gaji.</p><?php else: ?>
      <div class="table-responsive"><table class="table table-sm align-middle">
        <thead><tr><th>Perusahaan · departemen</th><th>Periode</th><th class="num-col">Karyawan</th><th class="num-col">Total</th><th>Masuk ke akun</th></tr></thead>
        <tbody><?php foreach ($grup as $g): $aid = $map[$g['perusahaan_id'] . '|' . $g['departemen']] ?? null; ?>
          <tr class="<?= $g['status'] !== 'final' && !$draft ? 'text-body-secondary' : '' ?>"><td><?= e($g['perusahaan']) ?><div class="sub"><?= e($g['departemen'] ?: '(tanpa departemen)') ?></div></td>
            <td><span class="status <?= $g['status'] === 'final' ? 'ok' : 'warn' ?>"><?= e($g['status']) ?></span></td>
            <td class="num-col"><?= (int)$g['n'] ?></td><td class="num-col fw-semibold"><?= rupiah($g['total']) ?></td>
            <td class="small"><?= $aid ? e(label_akun(row('SELECT grup, nama FROM akun WHERE id = ?', [$aid]) ?? ['grup' => '', 'nama' => '?'])) : '<span class="text-warning">belum dipetakan</span>' ?></td></tr>
        <?php endforeach; ?></tbody>
      </table></div>
      <h3 class="h6 mt-3">Akan dicatat di SISMENKEU</h3>
      <?php foreach ($usulan as $ref => $u2): $t = $ada[$ref] ?? null; ?>
        <div class="d-flex justify-content-between py-1 border-bottom small"><span><?= e($u2['perusahaan']) ?> → <b><?= e($u2['akun']) ?></b> · <?= $u2['n'] ?> orang</span>
          <span class="tnum"><?= rupiah($u2['total']) ?> <?= !$t ? '<span class="status ok">baru</span>' : (abs((float)$t['biaya'] - $u2['total']) > 0.5 ? '<span class="status warn">berubah dari ' . rupiah($t['biaya']) . '</span>' : '<span class="status muted">sudah</span>') ?></span></div>
      <?php endforeach; if (!$usulan): ?><p class="sub">Belum ada yang bisa ditarik: petakan dulu tiap departemen ke akun SISMENKEU di samping<?= $draft ? '' : ', dan pastikan periodenya sudah difinalisasi di Sistem Slip Gaji' ?>.</p><?php endif; ?>
      <?php foreach ($ada as $ref => $t) if (!isset($usulan[$ref])): ?><div class="d-flex justify-content-between py-1 border-bottom small text-danger"><span><?= e($t['uraian']) ?></span><span>akan dihapus (tidak lagi dipetakan / bukan periode final)</span></div><?php endif; ?>
      <?php if (!bulan_tutup($bulan)): ?><button class="btn btn-primary mt-3" name="tarik" value="1"><i class="bi bi-cloud-arrow-down me-1"></i>Simpan pemetaan & tarik gaji <?= bulan_label($bulan) ?></button><?php else: ?><div class="lock-note mt-3"><i class="bi bi-lock-fill"></i>Bulan sudah tutup buku</div><?php endif; ?>
      <?php endif; ?>
    </div></div>
  </div>
  <div class="col-xl-5"><div class="card"><div class="card-body">
    <div class="card-title-row"><h2>Pemetaan departemen → akun</h2></div>
    <div class="mb-3"><label class="form-label" for="dasar">Nominal yang dicatat</label><select id="dasar" name="dasar" class="form-select"><?php foreach (GJ_DASAR as $k => $l): ?><option value="<?= $k ?>"<?= pengaturan('gaji_dasar', 'thp') === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
    <?php $cur = null; foreach ($semua as $s): $key = $s['perusahaan_id'] . '|' . $s['departemen']; if ($cur !== $s['perusahaan']): $cur = $s['perusahaan']; ?><div class="side-sec ms-0 mt-3"><?= e($cur) ?></div><?php endif; ?>
      <div class="row g-2 align-items-center mb-2"><div class="col-5 small"><?= e($s['departemen'] ?: '(tanpa departemen)') ?> <span class="text-body-secondary">· <?= (int)$s['n'] ?> org</span></div>
        <div class="col-7"><select name="map[<?= bin2hex($key) ?>]" class="form-select form-select-sm" aria-label="Akun untuk <?= e($s['departemen']) ?>"><option value="0">— tidak dicatat —</option><?= opsi_akun($map[$key] ?? null) ?></select></div></div>
    <?php endforeach; ?>
    <button class="btn btn-light mt-2">Simpan pemetaan</button>
  </div></div></div>
</div>
</form>
<?php endif; ?>
<?php require __DIR__ . '/inc/footer.php';
