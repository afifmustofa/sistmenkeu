<?php
// Catat pengeluaran (banyak baris sekaligus) atau ubah satu transaksi.
require_once __DIR__ . '/inc/auth.php';
require_once __DIR__ . '/inc/rab.php';
$me = require_login();

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$trx = $id ? row('SELECT * FROM transaksi WHERE id = ?', [$id]) : null;
if ($id && !$trx) { flash('Transaksi tidak ditemukan.', 'danger'); redirect('transaksi.php'); }
if ($trx && $trx['sumber'] === 'tagihan') redirect('tagihan_form.php?id=' . (int)$trx['tagihan_id']);
$dariSk = $trx && sistem_asal($trx['sumber']) !== null;   // dari SIKENDALI / SIPROYEK: nominal dkk mengikuti sistem asal
$asal = $trx ? sistem_asal($trx['sumber']) : null;

$akunAll = []; foreach (daftar_akun() as $a) $akunAll[(int)$a['id']] = $a;
$posAll = daftar_pos();
// Item RAB (hanya untuk pos yang punya RAB): id item → pos
$rabPilih = rab_pilihan();
$rabItemPos = []; if (rab_aktif()) foreach (rows('SELECT i.id, r.pos_id FROM rab_item i JOIN rab r ON r.id = i.rab_id') as $r) $rabItemPos[(int)$r['id']] = (int)$r['pos_id'];
$GLOBALS['rabItemPos'] = $rabItemPos;
$adaPilih = []; foreach ($rabPilih as $its) foreach ($its as $it) $adaPilih[(int)$it['id']] = true;
$posNama = array_column($posAll, 'nama', 'id');
if ($trx && $trx['rab_item_id'] && !isset($adaPilih[(int)$trx['rab_item_id']])) {
    // item dari pos nonaktif tetap bisa ditampilkan saat mengubah
    if ($it = row('SELECT i.id, i.kelompok, i.uraian, i.jumlah, r.pos_id FROM rab_item i JOIN rab r ON r.id = i.rab_id WHERE i.id = ?', [$trx['rab_item_id']])) $rabPilih[(int)$it['pos_id']][] = $it;
}
$kembali = $_POST['kembali'] ?? $_GET['kembali'] ?? 'transaksi.php';
if (!preg_match('~^[a-z_]+\.php(\?[^"\'<>]*)?$~', $kembali)) $kembali = 'transaksi.php';

/** Baca & periksa satu baris isian. @throws RuntimeException */
function baca_baris(array $src, int $i, array $akunAll, ?int $posId, string $bulan): ?array {
    $g = fn($k) => trim((string)($src[$k][$i] ?? ''));
    $uraian = $g('uraian'); $qty = num_or_null($g('qty')); $harga = num_or_null($g('harga'));
    $persen = num_or_null($g('persen')) ?? 100.0; $biaya = num_or_null($g('biaya'));
    if ($uraian === '' && $qty === null && $harga === null && $biaya === null) return null;   // baris kosong
    $no = 'Baris ' . ($i + 1) . ': ';
    $akun = (int)$g('akun');
    if (!isset($akunAll[$akun])) throw new RuntimeException($no . 'pilih akun biaya.');
    if ($posId && (int)$akunAll[$akun]['pos_id'] !== $posId) throw new RuntimeException($no . 'akun tidak termasuk pos yang dipilih.');
    if ($uraian === '') throw new RuntimeException($no . 'isi uraian.');
    if ($persen <= 0 || $persen > 100) throw new RuntimeException($no . 'persen alokasi harus 1–100.');
    if ($qty !== null && $harga !== null) $biaya = round($qty * $harga * $persen / 100, 2);
    if ($biaya === null || abs($biaya) < 0.005) throw new RuntimeException($no . 'isi biaya (atau qty dan harga).');
    $tg = $g('tanggal');
    if ($tg !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tg)) throw new RuntimeException($no . 'tanggal tidak valid.');
    $ri = (int)$g('rab'); $ri = ($ri && ($GLOBALS['rabItemPos'][$ri] ?? null) === (int)$akunAll[$akun]['pos_id']) ? $ri : null;
    return [
        'akun_id' => $akun, 'pos_id' => (int)$akunAll[$akun]['pos_id'], 'subkelompok' => mb_substr($g('sub'), 0, 100) ?: null,
        'tanggal' => $tg ?: null, 'uraian' => mb_substr($uraian, 0, 255), 'qty' => $qty, 'satuan' => mb_substr($g('satuan'), 0, 30) ?: null,
        'harga' => $harga, 'persen' => $persen, 'biaya' => $biaya, 'pic' => mb_substr($g('pic'), 0, 100) ?: null,
        'vendor' => mb_substr($g('vendor'), 0, 150) ?: null, 'keterangan' => mb_substr($g('ket'), 0, 255) ?: null, 'rab_item_id' => $ri,
    ];
}

$bulan = $trx['bulan'] ?? bulan_aktif();
$posPilih = (int)($_POST['pos_id'] ?? $_GET['pos'] ?? ($trx['pos_id'] ?? 0));
$prefill = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $aksi = $_POST['aksi'] ?? 'simpan';
    try {
        $bulan = $_POST['bulan'] ?? '';
        if (!bulan_valid($bulan)) throw new RuntimeException('Pilih bulan laporan.');
        wajib_buka($bulan);
        if ($trx) {
            wajib_buka($trx['bulan']);
            if ($aksi === 'hapus_lampiran') {
                $l = row("SELECT * FROM lampiran WHERE id = ? AND ref_tipe = 'transaksi' AND ref_id = ?", [(int)$_POST['lampiran_id'], $id]);
                if ($l) { @unlink(UPLOAD_DIR . '/' . $l['file_path']); q('DELETE FROM lampiran WHERE id = ?', [$l['id']]); flash('Lampiran dihapus.'); }
                redirect('transaksi_form.php?id=' . $id . '&kembali=' . urlencode($kembali));
            }
            foreach (daftar_upload('lampiran') as $f) cek_upload($f);   // periksa file dulu agar data tidak tersimpan setengah
            if ($dariSk) {
                // Data SIKENDALI: nominal & tanggal mengikuti SIKENDALI; yang boleh diubah hanya penempatan akun & catatan
                $akun = (int)($_POST['akun'][0] ?? 0);
                if (!isset($akunAll[$akun])) throw new RuntimeException('Pilih akun biaya.');
                $ri = (int)($_POST['rab'][0] ?? 0); $ri = ($ri && ($rabItemPos[$ri] ?? null) === (int)$akunAll[$akun]['pos_id']) ? $ri : null;
                q('UPDATE transaksi SET akun_id = ?, pos_id = ?, subkelompok = ?, keterangan = ?, rab_item_id = ?, diubah_oleh = ?, updated_at = ? WHERE id = ?',
                  [$akun, (int)$akunAll[$akun]['pos_id'], mb_substr(trim($_POST['sub'][0] ?? ''), 0, 100) ?: null, mb_substr(trim($_POST['ket'][0] ?? ''), 0, 255) ?: null, $ri, $me['id'], now(), $id]);
            } else {
                $b = baca_baris($_POST, 0, $akunAll, null, $bulan);
                if (!$b) throw new RuntimeException('Isi uraian dan biaya.');
                q('UPDATE transaksi SET bulan = ?, tanggal = ?, pos_id = ?, akun_id = ?, subkelompok = ?, uraian = ?, qty = ?, satuan = ?, harga = ?, persen = ?, biaya = ?, pic = ?, vendor = ?, keterangan = ?, rab_item_id = ?, diubah_oleh = ?, updated_at = ? WHERE id = ?',
                  [$bulan, $b['tanggal'], $b['pos_id'], $b['akun_id'], $b['subkelompok'], $b['uraian'], $b['qty'], $b['satuan'], $b['harga'], $b['persen'], $b['biaya'], $b['pic'], $b['vendor'], $b['keterangan'], $b['rab_item_id'], $me['id'], now(), $id]);
            }
            riwayat($id, 'ubah', $trx);
            $nl = simpan_lampiran_field('lampiran', 'transaksi', $id);
            log_act('Ubah pengeluaran ' . $trx['no_bukti'] . ($nl ? " (+$nl lampiran)" : ''), 'transaksi', $id);
            flash('Perubahan ' . $trx['no_bukti'] . ' tersimpan.');
            redirect($kembali);
        }

        // Baru: banyak baris
        $baris = [];
        foreach (array_keys($_POST['uraian'] ?? []) as $i) {
            $prefill[] = $i;
            $b = baca_baris($_POST, (int)$i, $akunAll, $posPilih ?: null, $bulan);
            if ($b) $baris[] = $b;
        }
        if (!$baris) throw new RuntimeException('Isi minimal satu baris pengeluaran.');
        if (count($baris) === 1) foreach (daftar_upload('lampiran') as $f) cek_upload($f);   // periksa file sebelum menyimpan agar tidak tercatat dobel saat diulang
        db()->beginTransaction();
        $prefix = 'TRX-' . str_replace('-', '', substr($bulan, 2)) . '-';
        $idPertama = null;
        foreach ($baris as $b) {
            $no = nomor_baru('transaksi', 'no_bukti', $prefix);
            q('INSERT INTO transaksi (no_bukti, bulan, tanggal, pos_id, akun_id, subkelompok, uraian, qty, satuan, harga, persen, biaya, pic, vendor, keterangan, rab_item_id, sumber, dibuat_oleh, created_at)
               VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
              [$no, $bulan, $b['tanggal'], $b['pos_id'], $b['akun_id'], $b['subkelompok'], $b['uraian'], $b['qty'], $b['satuan'], $b['harga'], $b['persen'], $b['biaya'], $b['pic'], $b['vendor'], $b['keterangan'], $b['rab_item_id'], 'manual', $me['id'], now()]);
            $nid = (int)db()->lastInsertId(); $idPertama ??= $nid;
            riwayat($nid, 'buat', null);
        }
        db()->commit();
        if (count($baris) === 1) simpan_lampiran_field('lampiran', 'transaksi', $idPertama);
        $tot = array_sum(array_column($baris, 'biaya'));
        log_act('Catat ' . count($baris) . ' pengeluaran ' . bulan_label($bulan) . ' (' . rupiah($tot) . ')', 'transaksi', $idPertama);
        flash(count($baris) . ' pengeluaran tersimpan, total ' . rupiah($tot) . '.');
        redirect($aksi === 'lagi' ? 'transaksi_form.php?pos=' . $posPilih . '&bulan=' . $bulan : 'transaksi.php?bulan=' . $bulan . ($posPilih ? '&pos=' . $posPilih : ''));
    } catch (RuntimeException $e) {
        if (db()->inTransaction()) db()->rollBack();
        flash($e->getMessage(), 'danger');
    }
}

// Nilai awal baris
$rowsForm = [];
$src = $_SERVER['REQUEST_METHOD'] === 'POST' ? $_POST : null;
if ($src) {
    foreach (array_keys($src['uraian'] ?? [0 => '']) as $i) {
        $rowsForm[] = ['akun_id' => (int)($src['akun'][$i] ?? 0), 'subkelompok' => $src['sub'][$i] ?? '', 'tanggal' => $src['tanggal'][$i] ?? '', 'uraian' => $src['uraian'][$i] ?? '', 'qty' => $src['qty'][$i] ?? '', 'satuan' => $src['satuan'][$i] ?? '', 'harga' => $src['harga'][$i] ?? '', 'persen' => $src['persen'][$i] ?? '', 'biaya' => $src['biaya'][$i] ?? '', 'pic' => $src['pic'][$i] ?? '', 'vendor' => $src['vendor'][$i] ?? '', 'keterangan' => $src['ket'][$i] ?? '', 'rab' => (int)($src['rab'][$i] ?? 0)];
    }
} elseif ($trx) {
    $rowsForm[] = ['akun_id' => (int)$trx['akun_id'], 'subkelompok' => $trx['subkelompok'], 'tanggal' => $trx['tanggal'], 'uraian' => $trx['uraian'], 'qty' => isi_angka($trx['qty']), 'satuan' => $trx['satuan'], 'harga' => isi_angka($trx['harga']), 'persen' => (float)$trx['persen'] == 100.0 ? '' : isi_angka($trx['persen']), 'biaya' => isi_angka($trx['biaya']), 'pic' => $trx['pic'], 'vendor' => $trx['vendor'], 'keterangan' => $trx['keterangan'], 'rab' => (int)$trx['rab_item_id']];
} else {
    $akunAwal = (int)($_GET['akun'] ?? 0);
    $tglAwal = $bulan === date('Y-m') ? date('Y-m-d') : $bulan . '-01';
    for ($i = 0; $i < 3; $i++) $rowsForm[] = ['akun_id' => $akunAwal, 'subkelompok' => '', 'tanggal' => $tglAwal, 'uraian' => '', 'qty' => '', 'satuan' => '', 'harga' => '', 'persen' => '', 'biaya' => '', 'pic' => '', 'vendor' => '', 'keterangan' => '', 'rab' => 0];
}

$dlSub = array_column(rows('SELECT DISTINCT subkelompok FROM transaksi WHERE subkelompok IS NOT NULL ORDER BY subkelompok LIMIT 200'), 'subkelompok');
$dlVendor = array_column(rows('SELECT vendor, COUNT(*) n FROM transaksi WHERE vendor IS NOT NULL GROUP BY vendor ORDER BY n DESC LIMIT 300'), 'vendor');
$dlPic = array_column(rows('SELECT pic, COUNT(*) n FROM transaksi WHERE pic IS NOT NULL GROUP BY pic ORDER BY n DESC LIMIT 100'), 'pic');
$dlSatuan = array_unique(array_merge(['pcs', 'unit', 'kg', 'tabung', 'liter', 'paket', 'bulan', 'orang', 'set'], array_column(rows('SELECT DISTINCT satuan FROM transaksi WHERE satuan IS NOT NULL LIMIT 100'), 'satuan')));
$lampiran = $trx ? lampiran_ref('transaksi', $id) : [];
$tutup = bulan_tutup($bulan) || ($trx && bulan_tutup($trx['bulan']));

$title = $trx ? 'Ubah ' . $trx['no_bukti'] : 'Catat Pengeluaran';
require __DIR__ . '/inc/header.php';
?>
<div class="page-head d-flex flex-wrap justify-content-between align-items-end gap-3">
  <div>
    <h1><?= $trx ? 'Ubah Pengeluaran' : 'Catat Pengeluaran' ?></h1>
    <p><?= $trx ? e($trx['no_bukti']) . ' · ' . chip_sumber($trx['sumber']) : 'Isi beberapa baris sekaligus. Bila qty & harga diisi, biaya dihitung otomatis (qty × harga × %).' ?></p>
  </div>
  <a href="<?= e($kembali) ?>" class="btn btn-light"><i class="bi bi-arrow-left me-1"></i>Kembali</a>
</div>
<?php if ($tutup): ?><div class="alert alert-warning"><i class="bi bi-lock-fill me-1"></i>Bulan ini sudah <b>tutup buku</b>. Data tidak bisa diubah sampai Superadmin membuka kembali periode di menu Rekap Bulanan.</div><?php endif; ?>
<?php if ($dariSk): ?><div class="alert alert-info"><i class="bi bi-link-45deg me-1"></i>Data ini berasal dari <b><?= e($asal) ?></b> (<?= e($trx['sumber_info']) ?>). Nominal, tanggal, dan uraian mengikuti <?= e($asal) ?> dan diperbarui otomatis saat ditarik. Di sini Anda hanya bisa memindah akun/sub-kelompok dan menambah catatan.<?php if (in_array($trx['sumber'], SUMBER_BAYAR, true)): ?> Status pembayaran: <?= chip_bayar($trx) ?> · <a href="bayar.php?id=<?= $id ?>"><?= $trx['status_bayar'] === 'belum' ? 'Bayar & unggah bukti' : 'Lihat pembayaran' ?></a><?php endif; ?></div><?php endif; ?>

<form method="post" enctype="multipart/form-data" data-calc data-total="#grand-total">
  <?= csrf_field() ?>
  <input type="hidden" name="kembali" value="<?= e($kembali) ?>">
  <?php if ($trx): ?><input type="hidden" name="id" value="<?= $id ?>"><?php endif; ?>
  <div class="card mb-3"><div class="card-body">
    <div class="row g-3">
      <div class="col-sm-4 col-lg-3"><label class="form-label">Bulan laporan</label><?= select_bulan('bulan', $bulan, $dariSk ? 'disabled' : '') ?><?php if ($dariSk): ?><input type="hidden" name="bulan" value="<?= e($bulan) ?>"><?php endif; ?></div>
      <?php if (!$trx): ?>
      <div class="col-sm-8 col-lg-4"><label class="form-label">Pos</label>
        <select name="pos_id" class="form-select" data-pos-filter>
          <option value="">Semua pos (pilih akun per baris)</option>
          <?php foreach ($posAll as $p) if ($p['aktif'] || (int)$p['id'] === $posPilih): ?><option value="<?= $p['id'] ?>"<?= (int)$p['id'] === $posPilih ? ' selected' : '' ?>><?= e($p['nama']) ?></option><?php endif; ?>
        </select></div>
      <?php endif; ?>
      <div class="col-lg-<?= $trx ? '4' : '2' ?> d-flex align-items-end justify-content-lg-end"><span class="pill-sum">Total <span id="grand-total" class="tnum">Rp 0</span></span></div>
    </div>
  </div></div>

  <div class="card mb-3"><div class="card-body">
    <div class="table-responsive">
    <table class="table table-sm align-middle form-grid-rows form-baris" id="tbl-baris">
      <thead><tr><th style="width:230px">Akun biaya</th><th style="width:140px">Sub-kelompok</th><th style="width:130px">Tanggal</th><th style="min-width:260px">Uraian</th><th style="width:70px">Qty</th><th style="width:80px">Satuan</th><th style="width:115px">Harga</th><th style="width:58px">%</th><th style="width:125px">Biaya</th><th style="width:110px">Oleh</th><th style="width:140px">Vendor / Toko</th><th style="width:130px">Keterangan</th><?php if ($rabPilih): ?><th style="width:200px">Item RAB</th><?php endif; ?><?php if (!$trx): ?><th></th><?php endif; ?></tr></thead>
      <tbody>
      <?php foreach ($rowsForm as $r): $ro = $dariSk ? 'readonly' : ''; ?>
        <tr>
          <td data-label="Akun biaya"><select name="akun[]" class="form-select f-akun" required data-autopick="<?= $r['akun_id'] ? '0' : '1' ?>"><option value="">— pilih —</option><?= opsi_akun($r['akun_id'] ?: null) ?></select></td>
          <td data-label="Sub-kelompok"><input name="sub[]" class="form-control f-sub" list="dl-sub" value="<?= e($r['subkelompok']) ?>" placeholder="opsional"></td>
          <td data-label="Tanggal"><input name="tanggal[]" type="date" class="form-control f-tanggal" value="<?= e($r['tanggal']) ?>" <?= $ro ?>></td>
          <td data-label="Uraian"><input name="uraian[]" class="form-control f-uraian" value="<?= e($r['uraian']) ?>" placeholder="mis. Pembelian sabun cuci piring" <?= $ro ?>></td>
          <td data-label="Qty"><input name="qty[]" class="form-control num-in f-qty" inputmode="decimal" value="<?= e($r['qty']) ?>" <?= $ro ?>></td>
          <td data-label="Satuan"><input name="satuan[]" class="form-control" list="dl-satuan" value="<?= e($r['satuan']) ?>" <?= $ro ?>></td>
          <td data-label="Harga"><input name="harga[]" class="form-control num-in f-harga" inputmode="decimal" value="<?= e($r['harga']) ?>" <?= $ro ?>></td>
          <td data-label="%"><input name="persen[]" class="form-control num-in f-persen" inputmode="decimal" value="<?= e($r['persen']) ?>" placeholder="100" <?= $ro ?>></td>
          <td data-label="Biaya"><input name="biaya[]" class="form-control num-in f-biaya fw-semibold" inputmode="decimal" value="<?= e($r['biaya']) ?>" <?= $ro ?>></td>
          <td data-label="Oleh"><input name="pic[]" class="form-control f-pic" list="dl-pic" value="<?= e($r['pic']) ?>" <?= $ro ?>></td>
          <td data-label="Vendor / Toko"><input name="vendor[]" class="form-control" list="dl-vendor" value="<?= e($r['vendor']) ?>" <?= $ro ?>></td>
          <td data-label="Keterangan"><input name="ket[]" class="form-control" value="<?= e($r['keterangan']) ?>"></td>
          <?php if ($rabPilih): ?><td data-label="Item RAB"><select name="rab[]" class="form-select f-rab"><option value="0">— tidak terkait RAB —</option>
            <?php foreach ($rabPilih as $rp => $its): ?><optgroup label="RAB <?= e($posNama[$rp] ?? '') ?>" data-pos="<?= $rp ?>"><?php foreach ($its as $it): ?><option value="<?= (int)$it['id'] ?>" data-pos="<?= $rp ?>"<?= (int)$r['rab'] === (int)$it['id'] ? ' selected' : '' ?>><?= e(rab_label($it)) ?></option><?php endforeach; ?></optgroup><?php endforeach; ?>
          </select></td><?php endif; ?>
          <?php if (!$trx): ?><td class="td-aksi"><button type="button" class="btn btn-sm btn-light del-row" aria-label="Hapus baris"><i class="bi bi-x-lg"></i></button></td><?php endif; ?>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    </div>
    <?php if (!$trx): ?><button type="button" class="btn btn-light btn-sm mt-2" data-add-row="tbl-baris"><i class="bi bi-plus-lg me-1"></i>Tambah baris</button><?php endif; ?>
  </div></div>

  <?php if ($trx || count($rowsForm) <= 3): ?>
  <div class="card mb-3"><div class="card-body">
    <label class="form-label">Nota / bukti (JPG, PNG, PDF · maks <?= MAX_UPLOAD_MB ?> MB)<?= $trx ? '' : ' — untuk 1 baris pengeluaran' ?></label>
    <input type="file" name="lampiran[]" class="form-control" multiple accept=".jpg,.jpeg,.png,.webp,.pdf">
    <?php if ($lampiran): ?><div class="d-flex flex-wrap gap-2 mt-2"><?php foreach ($lampiran as $l): ?>
      <span class="chip"><a href="lampiran.php?id=<?= $l['id'] ?>" target="_blank"><i class="bi bi-paperclip"></i><?= e($l['nama_asli']) ?></a>
        <?php if (!$tutup): ?><button class="btn btn-link btn-sm p-0 text-danger" name="aksi" value="hapus_lampiran" formnovalidate onclick="this.form.lampiran_id.value=<?= $l['id'] ?>" data-confirm="Hapus lampiran ini?" aria-label="Hapus"><i class="bi bi-x"></i></button><?php endif; ?></span>
    <?php endforeach; ?></div><input type="hidden" name="lampiran_id" value=""><?php endif; ?>
  </div></div>
  <?php endif; ?>

  <?php if (!$tutup): ?>
  <div class="d-flex gap-2">
    <button class="btn btn-primary" name="aksi" value="simpan"><i class="bi bi-check2 me-1"></i>Simpan</button>
    <?php if (!$trx): ?><button class="btn btn-light" name="aksi" value="lagi">Simpan & catat lagi</button><?php endif; ?>
  </div>
  <?php endif; ?>
</form>

<?php if ($rabPilih): ?>
<script>
// Item RAB: hanya tampilkan item milik pos dari akun yang dipilih pada baris yang sama
(function () {
  function saring(tr) {
    const a = tr.querySelector('select.f-akun'), s = tr.querySelector('select.f-rab'); if (!a || !s) return;
    const pos = a.selectedOptions[0] ? a.selectedOptions[0].dataset.pos : '';
    let ada = false;
    s.querySelectorAll('optgroup').forEach(g => { const ok = g.dataset.pos === pos; g.hidden = !ok; g.querySelectorAll('option').forEach(o => { o.disabled = !ok; }); if (ok) ada = true; });
    if (s.selectedOptions[0] && s.selectedOptions[0].disabled) s.value = '0';
    s.classList.toggle('text-body-secondary', !ada); s.title = ada ? '' : 'Pos ini tidak punya RAB';
  }
  const tb = document.querySelector('#tbl-baris tbody');
  if (!tb) return;
  const semua = () => tb.querySelectorAll('tr').forEach(saring);
  tb.addEventListener('change', ev => { if (ev.target.matches('select.f-akun')) saring(ev.target.closest('tr')); });
  new MutationObserver(semua).observe(tb, { childList: true });
  document.querySelector('[data-pos-filter]')?.addEventListener('change', () => setTimeout(semua, 0));
  semua();
})();
</script>
<?php endif; ?>
<datalist id="dl-sub"><?php foreach ($dlSub as $v): ?><option value="<?= e($v) ?>"><?php endforeach; ?></datalist>
<datalist id="dl-vendor"><?php foreach ($dlVendor as $v): ?><option value="<?= e($v) ?>"><?php endforeach; ?></datalist>
<datalist id="dl-pic"><?php foreach ($dlPic as $v): ?><option value="<?= e($v) ?>"><?php endforeach; ?></datalist>
<datalist id="dl-satuan"><?php foreach ($dlSatuan as $v): ?><option value="<?= e($v) ?>"><?php endforeach; ?></datalist>
<?php if ($trx): $riw = rows('SELECT r.*, u.nama FROM transaksi_riwayat r LEFT JOIN users u ON u.id = r.user_id WHERE r.transaksi_id = ? ORDER BY r.id DESC LIMIT 30', [$id]); if ($riw): $akunNm = array_map(fn($a) => $a['nama'], $akunAll); ?>
<div class="card mt-3"><div class="card-body">
  <div class="card-title-row"><h2><i class="bi bi-clock-history me-1"></i>Riwayat perubahan</h2></div>
  <?php foreach ($riw as $r): $lama = json_decode((string)$r['data_lama'], true) ?: []; $baru = json_decode((string)$r['data_baru'], true) ?: []; ?>
    <div class="py-2 border-bottom small">
      <div><b><?= e(RIWAYAT_AKSI[$r['aksi']] ?? $r['aksi']) ?></b> · <?= e($r['nama'] ?? 'Sistem') ?> · <span class="text-body-secondary"><?= tgl($r['created_at'], true) ?></span></div>
      <?php foreach (array_unique(array_merge(array_keys($lama), array_keys($baru))) as $k): if ($r['aksi'] === 'buat' && in_array($k, ['status_bayar', 'persen'], true)) continue; $fmt = fn($v) => $v === null || $v === '' ? '–' : ($k === 'akun_id' ? ($akunNm[(int)$v] ?? $v) : (in_array($k, ['biaya', 'harga', 'nominal_bayar'], true) ? rupiah($v) : $v)); ?>
        <div class="text-body-secondary"><?= e(RIWAYAT_LABEL[$k] ?? $k) ?>: <?php if ($r['aksi'] !== 'buat'): ?><s><?= e($fmt($lama[$k] ?? null)) ?></s> → <?php endif; ?><span class="text-body"><?= e($fmt($baru[$k] ?? null)) ?></span></div>
      <?php endforeach; ?>
    </div>
  <?php endforeach; ?>
</div></div>
<?php endif; endif; ?>
<?php require __DIR__ . '/inc/footer.php';
