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
            // Sumber rincian per perusahaan (kolom Departemen atau Jabatan di SIGAJI). Bila diganti, daftar di bawah
            // masih memakai sumber lama, jadi pemetaannya belum diproses pada simpanan ini.
            $gantiSumber = [];
            foreach ($_POST['sumber'] ?? [] as $pid => $sb) if (gj_set_sumber((int)$pid, (string)$sb)) $gantiSumber[(int)$pid] = true;
            // Departemen → akun. Nama departemen dikirim dalam bentuk hex supaya karakter apa pun aman sebagai nama field.
            foreach ($_POST['map_dept'] ?? [] as $pid => $daftar) {
                if (isset($gantiSumber[(int)$pid])) continue;
                foreach ((array)$daftar as $kode => $aid) {
                    $hex = substr((string)$kode, 1);   // format "d<hex>"
                    if (($kode[0] ?? '') !== 'd' || $hex === '' || !ctype_xdigit($hex) || strlen($hex) % 2) continue;
                    if (gj_dept_nama(hex2bin($hex)) === '') continue;
                    $dept = gj_simpan_peta((int)$pid, hex2bin($hex));
                    if ((int)$aid) q('INSERT INTO gaji_map (perusahaan_id, departemen, akun_id) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE akun_id = VALUES(akun_id)', [(int)$pid, $dept, (int)$aid]);
                    else q('DELETE FROM gaji_map WHERE perusahaan_id = ? AND departemen = ?', [(int)$pid, $dept]);
                }
            }
            gj_map(true); gj_map_dept(true);
            log_act('Ubah pemetaan gaji', 'gaji');
            flash('Pemetaan tersimpan.' . ($gantiSumber ? ' Sumber rincian diganti — silakan pilih akun untuk daftar yang baru.' : ''));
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
$deptSigaji = $ok ? gj_daftar_departemen() : [];
$mapDept = gj_map_dept();
// Departemen per perusahaan untuk form pemetaan: karyawan aktif + yang muncul di slip bulan ini.
$deptForm = $deptSigaji;
foreach ($grup as $g) foreach ($ok ? gj_rincian($bulan)[(int)$g['periode_id']] ?? [] : [] as $k => $d) if ($k !== '') $deptForm[(int)$g['perusahaan_id']][$k] ??= $d['nama'];
foreach ($mapDept as $pid => $ds) foreach ($ds as $k => $d) $deptForm[$pid][$k] ??= $d['nama'];
foreach ($deptForm as &$_d) uksort($_d, 'strnatcasecmp'); unset($_d);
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
            <td class="small"><?php if ($dirinci): ?><span class="text-body-secondary">dirinci per departemen ↓</span><?php else: ?><?= $aid && isset($akunInfo[$aid]) ? e($akunInfo[$aid]['pos_nama'] . ' › ' . label_akun($akunInfo[$aid])) : '<span class="text-warning">belum dipetakan</span>' ?><?php endif; ?></td></tr>
          <?php if ($dirinci): foreach (gj_rincian_periode($g, $bulan) as $d): $da = $d['akun_id']; ?>
          <tr class="small <?= $g['status'] !== 'final' && !$draft ? 'text-body-secondary' : '' ?>">
            <td></td>
            <td class="ps-4">↳ <?= $d['nama'] !== '' ? e($d['nama']) : '<i>' . gj_label_kosong((int)$g['perusahaan_id']) . '</i>' ?><div class="sub"><?= (int)$d['n'] ?> karyawan</div></td>
            <td></td>
            <td class="num-col"><?= rupiah($d['total']) ?></td>
            <td><?php if ($da && isset($akunInfo[$da])): ?><?= e($akunInfo[$da]['pos_nama'] . ' › ' . label_akun($akunInfo[$da])) ?><?= $d['asal'] === 'perusahaan' ? ' <span class="text-body-secondary">(akun perusahaan)</span>' : '' ?><?php else: ?><span class="text-danger">belum dipetakan — tidak dicatat</span><?php endif; ?></td></tr>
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
        Petakan departemen tersebut, atau pilih akun utama perusahaan sebagai penampung, di panel samping.</div><?php endif; ?>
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
    <p class="sub"><b>Rinci per departemen</b>: buka "Departemen" di bawah nama perusahaan lalu pilih akun tiap departemen. Departemen yang dibiarkan "ikut akun perusahaan" (dan karyawan yang kosong) masuk ke akun utama perusahaan. Departemen bisa diambil dari kolom <i>Departemen</i> atau <i>Jabatan</i> data karyawan di SIGAJI — pilih di "Rinci berdasarkan", lalu klik Simpan pemetaan.</p>
    <?php foreach ($perusahaan as $p): $pid = (int)$p['id']; $daftarD = $deptForm[$pid] ?? []; $nPeta = count($mapDept[$pid] ?? []); $sumber = gj_sumber($pid); $labelS = $sumber === 'jabatan' ? 'Jabatan' : 'Departemen'; ?>
      <div class="mb-2"><label class="form-label small mb-1" for="mp<?= $pid ?>"><?= e($p['nama']) ?></label>
        <select id="mp<?= $pid ?>" name="map[<?= $pid ?>]" class="form-select form-select-sm"><option value="0"><?= $nPeta ? '— tidak ada akun utama —' : '— tidak dicatat —' ?></option><?= opsi_akun($map[$pid] ?? null) ?></select>
        <div class="d-flex align-items-center gap-2 mt-1 ms-2"><label class="small text-body-secondary text-nowrap" for="sb<?= $pid ?>">Rinci berdasarkan</label>
          <select id="sb<?= $pid ?>" name="sumber[<?= $pid ?>]" class="form-select form-select-sm" style="max-width:150px"><option value="departemen">Departemen</option><option value="jabatan" <?= $sumber === 'jabatan' ? 'selected' : '' ?>>Jabatan</option></select></div>
        <?php if ($daftarD): ?>
        <details class="mt-1 ms-2" <?= $nPeta ? 'open' : '' ?>><summary class="small"><?= $labelS ?> (<?= count($daftarD) ?>)<?= $nPeta ? ' · ' . $nPeta . ' dirinci' : '' ?></summary>
          <?php foreach ($daftarD as $k => $nama): $hex = 'd' . bin2hex($nama); ?>
            <div class="d-flex align-items-center gap-2 mt-1"><label class="small text-truncate" style="width:42%" for="md<?= $pid ?>_<?= $hex ?>" title="<?= e($nama) ?>"><?= e($nama) ?></label>
              <select id="md<?= $pid ?>_<?= $hex ?>" name="map_dept[<?= $pid ?>][<?= $hex ?>]" class="form-select form-select-sm"><option value="0">— ikut akun perusahaan —</option><?= opsi_akun($mapDept[$pid][$k]['akun'] ?? null) ?></select></div>
          <?php endforeach; ?>
        </details>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
    <button class="btn btn-light mt-2">Simpan pemetaan</button>
  </div></div></div>
</div>
</form>
<?php endif; ?>
<?php require __DIR__ . '/inc/footer.php';
