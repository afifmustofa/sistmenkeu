<?php
// Biaya kendaraan operasional: bensin, e-toll, servis, steam, pajak, parkir per mobil.
// Setiap input menjadi pengeluaran biasa di akun Biaya Transportasi (Operasional ACBS), dengan penanda mobil & km.
require_once __DIR__ . '/inc/auth.php';
$me = require_login();
$bulan = bulan_aktif();
const JENIS_KEND = ['bensin' => 'Bensin / BBM', 'etoll' => 'E-Toll', 'servis' => 'Service & suku cadang', 'steam' => 'Steam / cuci', 'pajak' => 'Pajak & STNK', 'parkir' => 'Parkir', 'lain' => 'Lain-lain'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && boleh_ubah()) {
    csrf_check();
    $aksi = $_POST['aksi'] ?? '';
    try {
        if ($aksi === 'mobil') {
            $kid = (int)($_POST['id'] ?? 0); $nama = trim($_POST['nama'] ?? '');
            if ($nama === '') throw new RuntimeException('Isi nama kendaraan.');
            $par = [mb_substr($nama, 0, 100), strtoupper(trim($_POST['nopol'] ?? '')) ?: null, trim($_POST['catatan'] ?? '') ?: null, isset($_POST['aktif']) || !$kid ? 1 : 0];
            if ($kid) q('UPDATE kendaraan SET nama=?, nopol=?, catatan=?, aktif=? WHERE id=?', [...$par, $kid]); else q('INSERT INTO kendaraan (nama, nopol, catatan, aktif) VALUES (?,?,?,?)', $par);
            flash('Kendaraan ' . $nama . ' tersimpan.');
        } elseif ($aksi === 'biaya') {
            $kid = (int)($_POST['kendaraan_id'] ?? 0); $jenis = $_POST['jenis'] ?? '';
            $tg = $_POST['tanggal'] ?? ''; $nom = parse_num($_POST['nominal'] ?? '');
            $k = row('SELECT * FROM kendaraan WHERE id = ?', [$kid]);
            if (!$k) throw new RuntimeException('Pilih kendaraan.');
            if (!isset(JENIS_KEND[$jenis])) throw new RuntimeException('Pilih jenis biaya.');
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tg)) throw new RuntimeException('Tanggal tidak valid.');
            if ($nom <= 0) throw new RuntimeException('Isi nominal.');
            $bl = substr($tg, 0, 7); wajib_buka($bl);
            $aid = (int)pengaturan('map_kend_' . $jenis, '0');
            $akun = row('SELECT * FROM akun WHERE id = ?', [$aid]);
            if (!$akun) throw new RuntimeException('Akun untuk jenis biaya ini belum diatur (lihat bagian Pemetaan di bawah).');
            $km = (int)parse_num($_POST['km'] ?? '') ?: null;
            $ur = JENIS_KEND[$jenis] . ' ' . $k['nama'] . ($k['nopol'] ? ' (' . $k['nopol'] . ')' : '') . (trim($_POST['uraian'] ?? '') !== '' ? ' – ' . trim($_POST['uraian']) : '');
            $no = nomor_baru('transaksi', 'no_bukti', 'TRX-' . str_replace('-', '', substr($bl, 2)) . '-');
            q('INSERT INTO transaksi (no_bukti, bulan, tanggal, pos_id, akun_id, subkelompok, uraian, qty, satuan, harga, biaya, pic, vendor, keterangan, sumber, kendaraan_id, km, rekening_id, status_verif, dibuat_oleh, created_at)
               VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
              [$no, $bl, $tg, $akun['pos_id'], $aid, $k['nama'], mb_substr($ur, 0, 255), num_or_null($_POST['liter'] ?? ''), num_or_null($_POST['liter'] ?? '') ? 'liter' : null, null, $nom,
               mb_substr(trim($_POST['pic'] ?? ''), 0, 100) ?: null, mb_substr(trim($_POST['vendor'] ?? ''), 0, 150) ?: null, $km ? 'KM ' . number_format($km, 0, ',', '.') : null, 'manual', $kid, $km,
               (int)($_POST['rekening_id'] ?? 0) ?: null, status_verif_baru(), $me['id'], now()]);
            $nid = (int)db()->lastInsertId();
            simpan_lampiran_field('lampiran', 'transaksi', $nid);
            riwayat($nid, 'buat', null);
            log_act('Biaya kendaraan ' . $ur . ' ' . rupiah($nom), 'transaksi', $nid);
            flash(JENIS_KEND[$jenis] . ' ' . $k['nama'] . ' ' . rupiah($nom) . ' tercatat.');
            if (status_verif_baru() === 'menunggu') notif_verifikasi_baru(1, $nom);
        } elseif ($aksi === 'map') {
            foreach (array_keys(JENIS_KEND) as $j) set_pengaturan('map_kend_' . $j, (string)(int)($_POST['map'][$j] ?? 0));
            flash('Pemetaan akun kendaraan tersimpan.');
        }
    } catch (RuntimeException $e) { flash($e->getMessage(), 'danger'); }
    redirect('kendaraan.php?bulan=' . $bulan);
}

$mobil = rows('SELECT * FROM kendaraan ORDER BY aktif DESC, nama');
$data = rows("SELECT t.*, k.nama AS mobil FROM transaksi t JOIN kendaraan k ON k.id = t.kendaraan_id WHERE t.bulan = ? ORDER BY t.tanggal, t.id", [$bulan]);
$matrix = []; $jenisDari = fn($t) => array_key_first(array_filter(JENIS_KEND, fn($l) => str_starts_with($t['uraian'], $l))) ?? 'lain';
foreach ($data as $t) { $m = $t['mobil']; $j = $jenisDari($t); $matrix[$m][$j] = ($matrix[$m][$j] ?? 0) + (float)$t['biaya']; $matrix[$m]['_tot'] = ($matrix[$m]['_tot'] ?? 0) + (float)$t['biaya']; if ($t['km']) { $matrix[$m]['_kmmin'] = min($matrix[$m]['_kmmin'] ?? PHP_INT_MAX, (int)$t['km']); $matrix[$m]['_kmmax'] = max($matrix[$m]['_kmmax'] ?? 0, (int)$t['km']); } if ($j === 'bensin') $matrix[$m]['_liter'] = ($matrix[$m]['_liter'] ?? 0) + (float)$t['qty']; }
$title = 'Kendaraan';
require __DIR__ . '/inc/header.php';
?>
<div class="page-head"><h1>Biaya Kendaraan</h1><p>Bensin, e-toll, servis, steam, dan pajak per mobil operasional · <?= bulan_label($bulan) ?>. Setiap input otomatis masuk ke akun Biaya Transportasi di rekap bulanan.</p></div>
<div class="row g-3">
  <div class="col-xl-8">
    <div class="card mb-3"><div class="card-body">
      <div class="card-title-row"><h2>Ringkasan per mobil</h2></div>
      <?php if (!$matrix): ?><p class="text-body-secondary mb-0">Belum ada biaya kendaraan di <?= bulan_label($bulan) ?>.</p><?php else: ?>
      <div class="table-responsive"><table class="table table-sm align-middle">
        <thead><tr><th>Mobil</th><?php foreach (JENIS_KEND as $l): ?><th class="num-col"><?= e(explode(' ', $l)[0]) ?></th><?php endforeach; ?><th class="num-col">Total</th><th class="num-col">Km tempuh</th></tr></thead>
        <tbody><?php foreach ($matrix as $m => $v): $kmT = isset($v['_kmmax']) && $v['_kmmax'] > $v['_kmmin'] ? $v['_kmmax'] - $v['_kmmin'] : null; ?>
          <tr><td class="fw-medium"><?= e($m) ?></td><?php foreach (array_keys(JENIS_KEND) as $j): ?><td class="num-col"><?= isset($v[$j]) ? rupiah($v[$j], false) : '' ?></td><?php endforeach; ?>
            <td class="num-col fw-semibold"><?= rupiah($v['_tot'], false) ?></td><td class="num-col"><?= $kmT ? number_format($kmT, 0, ',', '.') . ' km' . (!empty($v['_liter']) ? '<div class="sub">' . number_format($kmT / $v['_liter'], 1, ',', '.') . ' km/l</div>' : '') : '–' ?></td></tr>
        <?php endforeach; ?></tbody>
      </table></div>
      <?php endif; ?>
    </div></div>
    <div class="card"><div class="card-body">
      <div class="card-title-row"><h2>Rincian</h2><a class="small" href="transaksi.php?bulan=<?= $bulan ?>&cari=">Semua pengeluaran</a></div>
      <div class="table-responsive"><table class="table table-sm align-middle">
        <thead><tr><th>Tanggal</th><th>Uraian</th><th class="num-col">Km</th><th class="num-col">Nominal</th><th>Oleh</th><th></th></tr></thead>
        <tbody><?php foreach ($data as $t): ?><tr><td><?= tgl_pendek($t['tanggal']) ?></td><td><?= e($t['uraian']) ?> <?= chip_verif($t['status_verif']) ?></td><td class="num-col"><?= $t['km'] ? number_format($t['km'], 0, ',', '.') : '' ?></td><td class="num-col"><?= rupiah($t['biaya'], false) ?></td><td class="small"><?= e($t['pic']) ?></td>
          <td class="text-end"><?php if (boleh_ubah()): ?><a href="transaksi_form.php?id=<?= $t['id'] ?>&kembali=kendaraan.php" class="btn btn-sm btn-light">Ubah</a><?php endif; ?></td></tr><?php endforeach; ?>
        <?php if (!$data): ?><tr><td colspan="6" class="text-body-secondary">Belum ada.</td></tr><?php endif; ?></tbody>
      </table></div>
    </div></div>
  </div>
  <?php if (boleh_ubah()): ?>
  <div class="col-xl-4">
    <div class="card mb-3"><div class="card-body">
      <div class="card-title-row"><h2>Catat biaya</h2></div>
      <?php if (!$mobil): ?><p class="sub">Tambahkan kendaraan dulu di bawah.</p><?php else: ?>
      <form method="post" enctype="multipart/form-data"><?= csrf_field() ?><input type="hidden" name="aksi" value="biaya">
        <div class="row g-2">
          <div class="col-12"><label class="form-label" for="km_m">Kendaraan</label><select id="km_m" name="kendaraan_id" class="form-select" required><?php foreach ($mobil as $m) if ($m['aktif']): ?><option value="<?= $m['id'] ?>"><?= e($m['nama'] . ($m['nopol'] ? ' · ' . $m['nopol'] : '')) ?></option><?php endif; ?></select></div>
          <div class="col-6"><label class="form-label" for="km_j">Jenis</label><select id="km_j" name="jenis" class="form-select"><?php foreach (JENIS_KEND as $k => $l): ?><option value="<?= $k ?>"><?= e($l) ?></option><?php endforeach; ?></select></div>
          <div class="col-6"><label class="form-label" for="km_t">Tanggal</label><input id="km_t" type="date" name="tanggal" class="form-control" required value="<?= date('Y-m') === $bulan ? date('Y-m-d') : $bulan . '-01' ?>"></div>
          <div class="col-6"><label class="form-label" for="km_n">Nominal</label><input id="km_n" name="nominal" class="form-control num-in" inputmode="decimal" required></div>
          <div class="col-6"><label class="form-label" for="km_k">Km odometer</label><input id="km_k" name="km" class="form-control num-in" inputmode="numeric" placeholder="opsional"></div>
          <div class="col-6"><label class="form-label" for="km_l">Liter (bensin)</label><input id="km_l" name="liter" class="form-control num-in" inputmode="decimal" placeholder="opsional"></div>
          <div class="col-6"><label class="form-label" for="km_p">Oleh</label><input id="km_p" name="pic" class="form-control" placeholder="sopir"></div>
          <div class="col-12"><input name="vendor" class="form-control" placeholder="SPBU / bengkel (opsional)" aria-label="Vendor"></div>
          <div class="col-12"><input name="uraian" class="form-control" placeholder="Keterangan, mis. ganti oli" aria-label="Keterangan"></div>
          <?php if (daftar_rekening()): ?><div class="col-12"><select name="rekening_id" class="form-select" aria-label="Dibayar dari"><?= opsi_rekening(rek_default('rek_manual'), '— dibayar dari —') ?></select></div><?php endif; ?>
          <div class="col-12"><input type="file" name="lampiran[]" class="form-control form-control-sm" multiple accept=".jpg,.jpeg,.png,.webp,.pdf" aria-label="Struk"></div>
        </div>
        <button class="btn btn-primary w-100 mt-2">Simpan</button>
      </form>
      <?php endif; ?>
    </div></div>
    <div class="card mb-3"><div class="card-body">
      <div class="card-title-row"><h2>Kendaraan</h2></div>
      <?php foreach ($mobil as $m): ?><div class="small py-1 border-bottom <?= $m['aktif'] ? '' : 'text-body-secondary' ?>"><b><?= e($m['nama']) ?></b> <?= e($m['nopol']) ?><?= $m['aktif'] ? '' : ' · nonaktif' ?></div><?php endforeach; ?>
      <form method="post" class="mt-2"><?= csrf_field() ?><input type="hidden" name="aksi" value="mobil">
        <div class="input-group input-group-sm"><input name="nama" class="form-control" placeholder="mis. Toyota Elf" required aria-label="Nama"><input name="nopol" class="form-control" placeholder="F 1234 AB" aria-label="Nopol"><button class="btn btn-light">Tambah</button></div></form>
    </div></div>
    <div class="card"><div class="card-body">
      <div class="card-title-row"><h2>Pemetaan akun</h2></div>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="aksi" value="map">
        <?php foreach (JENIS_KEND as $k => $l): ?><div class="mb-2"><label class="form-label small mb-0" for="mk_<?= $k ?>"><?= e($l) ?></label><select id="mk_<?= $k ?>" name="map[<?= $k ?>]" class="form-select form-select-sm"><?= opsi_akun((int)pengaturan('map_kend_' . $k, '0') ?: null) ?></select></div><?php endforeach; ?>
        <button class="btn btn-light btn-sm">Simpan</button></form>
    </div></div>
  </div>
  <?php endif; ?>
</div>
<?php require __DIR__ . '/inc/footer.php';
