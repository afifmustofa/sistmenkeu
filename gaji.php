<?php
// Tarik total gaji per perusahaan dari SIGAJI (sama dengan Pengajuan Dana SIGAJI) ke pengeluaran SISMENKEU.
// Perusahaan bisa dirinci per departemen karyawan (mis. Pegawai Lapangan → Satpam, House Keeping, ...) ke akun masing-masing.
require_once __DIR__ . '/inc/auth.php';
$me = require_login();
$bulan = bulan_aktif();
$draft = !empty($_GET['draft']) || !empty($_POST['draft']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    try {
        if (($_POST['aksi'] ?? '') === 'map') {
            foreach ($_POST['map'] ?? [] as $pid => $aid) {
                q("INSERT INTO gaji_map (perusahaan_id, departemen, akun_id) VALUES (?, '', ?) ON DUPLICATE KEY UPDATE akun_id = VALUES(akun_id)", [(int)$pid, (int)$aid ?: null]);
            }
            // Sumber rincian per perusahaan (kolom Departemen atau Jabatan di SIGAJI).
            foreach ($_POST['sumber'] ?? [] as $pid => $sb) gj_set_sumber((int)$pid, (string)$sb);
            // Departemen/jabatan → akun: map_dept[perusahaan][departemen|jabatan][d<hex nama>] = akun.
            // Nama dikirim dalam bentuk hex supaya karakter apa pun aman sebagai nama field.
            foreach ($_POST['map_dept'] ?? [] as $pid => $perSumber) foreach ((array)$perSumber as $sb => $daftar) {
                if (!in_array($sb, ['departemen', 'jabatan'], true)) continue;
                foreach ((array)$daftar as $kode => $aid) {
                    $hex = substr((string)$kode, 1);   // format "d<hex>"
                    if (((string)$kode)[0] !== 'd' || $hex === '' || !ctype_xdigit($hex) || strlen($hex) % 2) continue;
                    if (gj_dept_nama(hex2bin($hex)) === '') continue;
                    $dept = gj_simpan_peta((int)$pid, hex2bin($hex), $sb);
                    if ((int)$aid) q('INSERT INTO gaji_map (perusahaan_id, departemen, akun_id) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE akun_id = VALUES(akun_id)', [(int)$pid, $dept, (int)$aid]);
                    else q('DELETE FROM gaji_map WHERE perusahaan_id = ? AND departemen = ?', [(int)$pid, $dept]);
                }
            }
            gj_map(true); gj_map_dept(true);
            log_act('Ubah pemetaan gaji', 'gaji');
            flash('Pemetaan tersimpan.');
        }
        if (isset($_POST['tarik'])) {
            $n = gj_terapkan($bulan, $draft);
            flash("Gaji " . bulan_label($bulan) . " ditarik: {$n['baru']} baru, {$n['ubah']} diperbarui, {$n['hapus']} dihapus.");
        }
    } catch (RuntimeException $e) { flash($e->getMessage(), 'danger'); }
    catch (PDOException $e) { error_log('[SISMENKEU] Tarik gaji: ' . $e->getMessage()); flash('Gagal membaca data SIGAJI. Periksa sambungan database SIGAJI lalu coba lagi.', 'danger'); }
    redirect('gaji.php?bulan=' . $bulan . ($draft ? '&draft=1' : ''));
}

$ok = gj_aktif() && gj_db();
$grup = $ok ? gj_ringkas($bulan, true) : [];
$map = gj_map();
$usulan = $ok ? gj_usulan($bulan, $draft) : [];
$ada = []; foreach (rows("SELECT * FROM transaksi WHERE sumber = 'gaji' AND bulan = ?", [$bulan]) as $t) $ada[$t['sumber_ref']] = $t;
$perusahaan = $ok ? gj_rows('SELECT id, nama FROM perusahaan ORDER BY nama') : [];
$akunInfo = []; foreach (daftar_akun() as $a) $akunInfo[(int)$a['id']] = $a;
$totalSigaji = array_sum(array_map(fn($g) => (float)$g['total'], $grup));
$mapDept = gj_map_dept();
$petaSemua = gj_peta_semua();
// Daftar untuk form pemetaan, untuk KEDUA sumber (departemen & jabatan) supaya daftarnya langsung tampil saat
// "Rinci berdasarkan" diganti: karyawan aktif + yang sudah dipetakan + (sumber aktif) yang muncul di slip bulan ini.
$formList = [];
foreach (['departemen', 'jabatan'] as $_sb) {
    foreach ($ok ? gj_daftar_departemen($_sb) : [] as $pid => $ds) foreach ($ds as $k => $n) $formList[$pid][$_sb][$k] = $n;
    foreach ($petaSemua as $pid => $per) foreach ($per[$_sb] ?? [] as $k => $d) $formList[$pid][$_sb][$k] ??= $d['nama'];
}
foreach ($grup as $g) { $pid = (int)$g['perusahaan_id']; foreach ($ok ? gj_rincian($bulan)[(int)$g['periode_id']] ?? [] : [] as $k => $d) if ($k !== '') $formList[$pid][gj_sumber($pid)][$k] ??= $d['nama']; }
foreach ($formList as &$_p) foreach ($_p as &$_d) uksort($_d, 'strnatcasecmp'); unset($_p, $_d);
// Bagian gaji yang tidak akan dicatat karena departemennya belum punya akun dan perusahaannya juga tidak dipetakan.
$tidakDicatat = [];
foreach ($grup as $g) if (gj_dirinci((int)$g['perusahaan_id'])) foreach (gj_rincian_periode($g, $bulan) as $d) if (!$d['akun_id']) $tidakDicatat[] = ['perusahaan' => $g['perusahaan'], 'pid' => (int)$g['perusahaan_id']] + $d;
$title = 'Tarik Gaji';
require __DIR__ . '/inc/header.php';
?>
<div class="page-head"><h1>Tarik Gaji</h1><p>Total gaji per perusahaan diambil dari <b>SIGAJI</b>, sama dengan halaman <b>Pengajuan Dana</b> di SIGAJI (jumlah Take Home Pay semua slip), lalu dicatat sebagai pengeluaran di akun yang dipetakan. Perusahaan juga bisa <b>dirinci per departemen</b> supaya gaji tiap departemen masuk ke pos masing-masing.</p></div>
<?php
$_rumusFile = (new ReflectionFunction('gj_ringkas'))->getFileName();
$_rumusBaru = defined('GJ_VERSI') && GJ_VERSI >= 3;
if (!$_rumusBaru): ?>
  <div class="alert alert-danger"><b>Rumus gaji di server masih versi lama</b>, jadi total belum sama dengan Pengajuan Dana SIGAJI.<br>
  Server sedang memakai file: <code><?= e($_rumusFile) ?></code><br>
  Upload <b>sigaji.php</b> dan <b>helpers.php</b> ke folder <code><?= e(dirname($_rumusFile)) ?></code>, lalu muat ulang halaman ini.</div>
<?php endif; ?>
<?php if (!gj_aktif()): ?>
  <div class="card"><div class="card-body"><h2 class="h5"><i class="bi bi-plug me-1"></i>Belum disambungkan</h2>
    <ol class="mb-0"><li>cPanel → <b>MySQL® Databases</b> → <i>Add User To Database</i>: tambahkan user database SISMENKEU ke database SIGAJI dengan hak <b>SELECT</b>.</li><li>Isi <code>GJ_DB_NAME</code>, <code>GJ_DB_USER</code>, <code>GJ_DB_PASS</code> di <code>config.php</code>, lalu muat ulang halaman ini.</li></ol></div></div>
<?php elseif (!$ok): ?>
  <div class="alert alert-danger">Gagal tersambung ke database SIGAJI. Periksa pengaturan GJ_DB_* di config.php.</div>
<?php else: ?>
<form method="post"><?= csrf_field() ?><input type="hidden" name="aksi" value="map"><?php if ($draft): ?><input type="hidden" name="draft" value="1"><?php endif; ?>
<div class="row g-3">
  <div class="col-xl-8">
    <div class="card"><div class="card-body">
      <div class="card-title-row"><h2>Pengajuan Dana Gaji <?= bulan_label($bulan) ?></h2><a class="small" href="gaji.php?bulan=<?= $bulan ?><?= $draft ? '' : '&draft=1' ?>"><?= $draft ? 'Hanya catat periode final' : 'Ikut catat periode draft' ?></a></div>
      <?php if (!$grup): ?><p class="text-body-secondary mb-0">Belum ada periode gaji <?= bulan_label($bulan) ?> di SIGAJI.</p><?php else: ?>
      <div class="table-responsive"><table class="table table-sm align-middle">
        <thead><tr><th style="width:36px">No.</th><th>Keterangan</th><th>Status</th><th class="num-col">Total</th><th>Masuk ke akun</th></tr></thead>
        <tbody><?php $no = 0; foreach ($grup as $g): $aid = $map[(int)$g['perusahaan_id']] ?? null; $no++; ?>
          <tr class="<?= $g['status'] !== 'final' && !$draft ? 'text-body-secondary' : '' ?>">
            <td><?= $no ?></td>
            <td>Gaji Karyawan <?= e($g['perusahaan']) ?> bulan <?= e(bulan_label($bulan)) ?><div class="sub"><?= (int)$g['n'] ?> karyawan</div></td>
            <td><span class="status <?= $g['status'] === 'final' ? 'ok' : 'warn' ?>"><?= e($g['status']) ?></span></td>
            <td class="num-col fw-semibold"><?= rupiah($g['total']) ?></td>
            <?php $dirinci = gj_dirinci((int)$g['perusahaan_id']); ?>
            <td class="small"><?php if ($dirinci): ?><span class="text-body-secondary">dirinci per <?= gj_sumber((int)$g['perusahaan_id']) ?> ↓</span><?php else: ?><?= $aid && isset($akunInfo[$aid]) ? e($akunInfo[$aid]['pos_nama'] . ' › ' . label_akun($akunInfo[$aid])) : '<span class="text-warning">belum dipetakan</span>' ?><?php endif; ?></td></tr>
          <?php if ($dirinci): foreach (gj_rincian_periode($g, $bulan) as $d): $da = $d['akun_id']; ?>
          <tr class="small <?= $g['status'] !== 'final' && !$draft ? 'text-body-secondary' : '' ?>">
            <td></td>
            <td class="ps-4">↳ <?= $d['nama'] !== '' ? e($d['nama']) : '<i>' . gj_label_kosong((int)$g['perusahaan_id']) . '</i>' ?><div class="sub"><?= (int)$d['n'] ?> karyawan</div></td>
            <td></td>
            <td class="num-col"><?= rupiah($d['total']) ?></td>
            <td><?php if ($da && isset($akunInfo[$da])): ?><?= e($akunInfo[$da]['pos_nama'] . ' › ' . label_akun($akunInfo[$da])) ?><?= $d['asal'] === 'perusahaan' ? ' <span class="text-body-secondary">(akun utama)</span>' : '' ?><?php else: ?><span class="text-danger">belum dipetakan — tidak dicatat</span><?php endif; ?></td></tr>
          <?php endforeach; endif; ?>
        <?php endforeach; ?></tbody>
        <tfoot><tr class="fw-semibold"><td></td><td>Total</td><td></td><td class="num-col"><?= rupiah($totalSigaji) ?></td><td></td></tr></tfoot>
      </table></div>
      <p class="small text-body-secondary mb-2"><i class="bi bi-database me-1"></i>Dibaca dari database SIGAJI <code><?= e(GJ_DB_NAME) ?></code>, sama dengan Form Pengajuan Dana SIGAJI.<br><i class="bi bi-file-earmark-code me-1"></i>Rumus: <code><?= e(basename(dirname($_rumusFile)) . '/' . basename($_rumusFile)) ?></code> <?= $_rumusBaru ? '<span class="status ok">versi terbaru</span>' : '<span class="status bad">versi lama</span>' ?></p>
      <?php $dx = gj_diagnosa($bulan); ?>
      <details class="mb-3"><summary class="small fw-semibold">Periksa isi database SIGAJI (untuk mencari selisih dengan Form Pengajuan Dana)</summary>
        <div class="small mt-2">
          <?php if (!empty($dx['galat'])): ?><div class="text-danger">Gagal membaca: <?= e($dx['galat']) ?></div><?php endif; ?>
          <div><b>Jumlah tiap kolom slip gaji per perusahaan</b><?= $dx['kolom_lain'] ? ' · kolom yang belum dihitung SISMENKEU: <code>' . e(implode(', ', $dx['kolom_lain'])) . '</code>' : '' ?></div>
          <?php if ($dx['per_perusahaan']): ?>
          <div class="table-responsive mt-1"><table class="table table-sm mb-2"><thead><tr><th>Perusahaan</th><?php foreach ($dx['kolom'] as $k): ?><th class="num-col <?= in_array($k, $dx['kolom_lain'], true) ? 'text-danger' : '' ?>"><?= e($k) ?></th><?php endforeach; ?><?php if (isset($dx['per_perusahaan'][0]['gp_prorata'])): ?><th class="num-col">karyawan prorata: gaji pokok</th><th class="num-col">tunj. jabatan</th><th class="num-col">tunj. kehadiran</th><?php endif; ?></tr></thead>
            <tbody><?php foreach ($dx['per_perusahaan'] as $r): ?><tr><td><?= e($r['perusahaan']) ?></td><?php foreach ($dx['kolom'] as $k): ?><td class="num-col"><?= (float)$r[$k] ? number_format((float)$r[$k], 0, ',', '.') : '–' ?></td><?php endforeach; ?><?php if (isset($r['gp_prorata'])): foreach (['gp_prorata', 'tj_prorata', 'tk_prorata'] as $k): ?><td class="num-col"><?= (float)$r[$k] ? number_format((float)$r[$k], 0, ',', '.') : '–' ?></td><?php endforeach; endif; ?></tr><?php endforeach; ?></tbody></table></div>
          <?php endif; ?>
          <div class="mt-2"><b>Tabel lain di SIGAJI</b></div>
          <?php if (!$dx['tabel_terkait']): ?><div class="text-body-secondary">tidak ada</div><?php endif; foreach ($dx['tabel_terkait'] as $t): ?>
            <div class="mt-1"><code><?= e($t['nama']) ?></code> (<?= (int)$t['baris'] ?> baris) · kolom: <?= e(implode(', ', $t['kolom'])) ?><?= !empty($t['galat']) ? ' · <span class="text-danger">' . e($t['galat']) . '</span>' : '' ?></div>
            <?php if (!empty($t['jumlah'])): ?><table class="table table-sm mb-1"><thead><tr><th>Perusahaan</th><?php foreach ($t['angka'] as $k): ?><th class="num-col"><?= e($k) ?></th><?php endforeach; ?></tr></thead>
              <tbody><?php foreach ($t['jumlah'] as $r): ?><tr><td><?= e($r['perusahaan']) ?></td><?php foreach ($t['angka'] as $k): ?><td class="num-col"><?= number_format((float)$r[$k], 0, ',', '.') ?></td><?php endforeach; ?></tr><?php endforeach; ?></tbody></table><?php endif; ?>
          <?php endforeach; ?>
        </div>
      </details>
      <?php if (array_filter($grup, fn($g) => $g['status'] !== 'final')): ?><p class="small text-warning-emphasis mb-2"><i class="bi bi-hourglass-split me-1"></i>Periode berstatus <b>draft</b> masih bisa berubah di SIGAJI<?= $draft ? '' : ' dan belum dicatat. Klik "Ikut catat periode draft" bila perlu dicatat sekarang' ?>.</p><?php endif; ?>

      <?php if ($tidakDicatat): ?><div class="alert alert-danger small py-2"><i class="bi bi-exclamation-triangle me-1"></i><b>Ada gaji yang tidak akan dicatat</b> karena departemennya belum dipetakan dan perusahaannya tidak punya akun utama:
        <ul class="mb-0"><?php foreach ($tidakDicatat as $x): ?><li><?= e($x['perusahaan']) ?> › <?= $x['nama'] !== '' ? e($x['nama']) : gj_label_kosong((int)$x['pid']) ?>: <?= rupiah($x['total']) ?> (<?= (int)$x['n'] ?> karyawan)</li><?php endforeach; ?></ul>
        Pilihkan posnya, atau isi akun utama perusahaan sebagai penampung, di panel samping.</div><?php endif; ?>
      <h3 class="h6 mt-3">Akan dicatat di <?= e(APP_NAME) ?></h3>
      <?php foreach ($usulan as $ref => $u2): $t = $ada[$ref] ?? null; ?>
        <div class="d-flex justify-content-between py-1 border-bottom small"><span><?= e($u2['perusahaan']) ?><?= $u2['dept'] ? ' <span class="text-body-secondary">(' . e(implode(', ', $u2['dept'])) . ')</span>' : '' ?> → <b><?= e($u2['pos'] . ' › ' . $u2['akun']) ?></b></span>
          <span class="tnum"><?= rupiah($u2['total']) ?> <?= !$t ? '<span class="status ok">baru</span>' : (abs((float)$t['biaya'] - $u2['total']) > 0.5 ? '<span class="status warn">berubah dari ' . rupiah($t['biaya']) . '</span>' : '<span class="status muted">sudah</span>') ?></span></div>
      <?php endforeach; if (!$usulan): ?><p class="sub">Belum ada yang bisa dicatat: petakan dulu tiap perusahaan ke akun <?= e(APP_NAME) ?> di samping<?= $draft ? '' : ', dan pastikan periodenya sudah final di SIGAJI' ?>.</p><?php endif; ?>
      <?php foreach ($ada as $ref => $t) if (!isset($usulan[$ref])): ?><div class="d-flex justify-content-between py-1 border-bottom small text-danger"><span><?= e($t['uraian']) ?></span><span>akan dihapus (tidak lagi dipetakan / periode sudah tidak ada di SIGAJI)</span></div><?php endif; ?>
      <?php if (!bulan_tutup($bulan)): ?><button class="btn btn-primary mt-3" name="tarik" value="1"><i class="bi bi-cloud-arrow-down me-1"></i>Simpan pemetaan & tarik gaji <?= bulan_label($bulan) ?></button><?php else: ?><div class="lock-note mt-3"><i class="bi bi-lock-fill"></i>Bulan sudah tutup buku</div><?php endif; ?>
      <?php endif; ?>
    </div></div>
  </div>
  <div class="col-xl-4"><div class="card"><div class="card-body">
    <div class="card-title-row"><h2>Perusahaan → akun</h2></div>
    <p class="sub">Gaji tiap perusahaan di SIGAJI dicatat ke akun mana di <?= e(APP_NAME) ?>. Cukup diatur sekali.</p>
    <p class="sub"><b>Beda departemen, beda pos</b>: pilih "Rinci berdasarkan" <i>Departemen</i> atau <i>Jabatan</i> (sesuai kolom yang terisi di data karyawan SIGAJI), lalu pilih akun/pos untuk tiap departemen atau jabatan di daftar yang muncul. Yang dibiarkan "ikut akun utama" dan karyawan yang kolomnya kosong masuk ke akun utama perusahaan.</p>
    <?php foreach ($perusahaan as $p): $pid = (int)$p['id']; $sumber = gj_sumber($pid); $nPeta = count($mapDept[$pid] ?? []); ?>
      <div class="mb-3 pb-2 border-bottom gj-perusahaan">
        <label class="form-label small fw-semibold mb-1" for="mp<?= $pid ?>"><?= e($p['nama']) ?></label>
        <div class="d-flex align-items-center gap-2 mb-1"><label class="small text-body-secondary text-nowrap" for="sb<?= $pid ?>">Rinci berdasarkan</label>
          <select id="sb<?= $pid ?>" name="sumber[<?= $pid ?>]" class="form-select form-select-sm gj-sumber" style="max-width:160px"><option value="departemen">Departemen</option><option value="jabatan" <?= $sumber === 'jabatan' ? 'selected' : '' ?>>Jabatan</option></select></div>
        <?php foreach (['departemen' => 'Departemen', 'jabatan' => 'Jabatan'] as $sb => $labelS): $daftarD = $formList[$pid][$sb] ?? []; $nP = count($petaSemua[$pid][$sb] ?? []); ?>
        <div class="gj-daftar ms-2 <?= $sb === $sumber ? '' : 'd-none' ?>" data-sumber="<?= $sb ?>">
          <?php if (!$daftarD): ?>
            <div class="small text-body-secondary">Belum ada karyawan aktif dengan kolom <?= strtolower($labelS) ?> terisi di SIGAJI.</div>
          <?php else: ?>
          <details <?= ($nP || $sb === 'jabatan') && $sb === $sumber ? 'open' : '' ?>><summary class="small">Pos per <?= strtolower($labelS) ?> (<?= count($daftarD) ?>)<?= $nP ? ' · ' . $nP . ' sudah dipilih' : '' ?></summary>
            <?php foreach ($daftarD as $k => $nama): $hex = 'd' . bin2hex($nama); $fid = 'md' . $pid . $sb[0] . '_' . $hex; ?>
              <div class="d-flex align-items-center gap-2 mt-1"><label class="small text-truncate" style="width:42%" for="<?= $fid ?>" title="<?= e($nama) ?>"><?= e($nama) ?></label>
                <select id="<?= $fid ?>" name="map_dept[<?= $pid ?>][<?= $sb ?>][<?= $hex ?>]" class="form-select form-select-sm"><option value="0">— ikut akun utama —</option><?= opsi_akun($petaSemua[$pid][$sb][$k]['akun'] ?? null) ?></select></div>
            <?php endforeach; ?>
          </details>
          <?php endif; ?>
        </div>
        <?php endforeach; ?>
        <div class="d-flex align-items-center gap-2 mt-2 ms-2"><label class="small text-body-secondary text-nowrap" for="mp<?= $pid ?>">Akun utama</label>
          <select id="mp<?= $pid ?>" name="map[<?= $pid ?>]" class="form-select form-select-sm"><option value="0">— tidak dicatat —</option><?= opsi_akun($map[$pid] ?? null) ?></select></div>
        <div class="small text-body-secondary ms-2 gj-ket-utama <?= $nPeta ? '' : 'd-none' ?>">Akun utama menampung yang tidak dipilihkan pos di atas.</div>
      </div>
    <?php endforeach; ?>
    <script>
    document.querySelectorAll('.gj-sumber').forEach(function (sel) {
      sel.addEventListener('change', function () {
        var box = sel.closest('.gj-perusahaan');
        box.querySelectorAll('.gj-daftar').forEach(function (d) {
          var aktif = d.dataset.sumber === sel.value;
          d.classList.toggle('d-none', !aktif);
          var det = d.querySelector('details'); if (aktif && det) det.open = true;
        });
      });
    });
    </script>
    <button class="btn btn-light mt-2">Simpan pemetaan</button>
  </div></div></div>
</div>
</form>
<?php endif; ?>
<?php require __DIR__ . '/inc/footer.php';
