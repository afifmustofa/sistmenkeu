<?php
// Catat pembelian aset (satu nota bisa beberapa barang, dengan ongkir/biaya layanan/diskon)
require_once __DIR__ . '/inc/auth.php';
$me = require_login();
$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$beli = $id ? row('SELECT * FROM aset_beli WHERE id = ?', [$id]) : null;
if ($id && !$beli) { flash('Data aset tidak ditemukan.', 'danger'); redirect('aset.php'); }
$form = $beli ?: ['tanggal' => date('Y-m-d'), 'kelompok' => $_GET['kelompok'] ?? KELOMPOK_ASET[0], 'toko' => '', 'pic' => '', 'ongkir' => 0, 'biaya_lain' => 0, 'diskon' => 0, 'keterangan' => ''];
$items = $beli ? rows('SELECT * FROM aset_item WHERE beli_id = ? ORDER BY id', [$id]) : [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    try {
        if (($_POST['aksi'] ?? '') === 'hapus' && $beli) {
            q('DELETE FROM aset_item WHERE beli_id = ?', [$id]); q('DELETE FROM aset_beli WHERE id = ?', [$id]); hapus_lampiran_ref('aset', $id);
            log_act('Hapus aset ' . $beli['no_bukti'], 'aset', $id);
            flash('Data aset dihapus.'); redirect('aset.php');
        }
        $form = ['tanggal' => $_POST['tanggal'] ?? '', 'kelompok' => mb_substr(trim($_POST['kelompok'] ?? ''), 0, 80), 'toko' => mb_substr(trim($_POST['toko'] ?? ''), 0, 150), 'pic' => mb_substr(trim($_POST['pic'] ?? ''), 0, 100),
                 'ongkir' => parse_num($_POST['ongkir'] ?? ''), 'biaya_lain' => parse_num($_POST['biaya_lain'] ?? ''), 'diskon' => parse_num($_POST['diskon'] ?? ''), 'keterangan' => mb_substr(trim($_POST['keterangan'] ?? ''), 0, 255)];
        $items = [];
        foreach ($_POST['nama'] ?? [] as $i => $nm) {
            $nm = trim($nm); $qty = parse_num($_POST['qty'][$i] ?? ''); $h = parse_num($_POST['harga'][$i] ?? '');
            $items[] = ['nama' => $nm, 'qty' => $qty, 'satuan' => trim($_POST['satuan'][$i] ?? ''), 'harga' => $h];
            if ($nm === '' && !$qty && !$h) { array_pop($items); continue; }
            if ($nm === '') throw new RuntimeException('Isi nama barang pada setiap baris.');
            if ($qty <= 0) throw new RuntimeException("Jumlah $nm harus lebih dari 0.");
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $form['tanggal'])) throw new RuntimeException('Tanggal tidak valid.');
        if ($form['kelompok'] === '') throw new RuntimeException('Pilih kelompok aset.');
        if (!$items) throw new RuntimeException('Isi minimal satu barang.');
        db()->beginTransaction();
        $par = [$form['tanggal'], $form['kelompok'], $form['toko'] ?: null, $form['pic'] ?: null, $form['ongkir'], $form['biaya_lain'], $form['diskon'], $form['keterangan'] ?: null];
        if ($beli) { q('UPDATE aset_beli SET tanggal=?, kelompok=?, toko=?, pic=?, ongkir=?, biaya_lain=?, diskon=?, keterangan=? WHERE id=?', [...$par, $id]); q('DELETE FROM aset_item WHERE beli_id = ?', [$id]); }
        else { $no = nomor_baru('aset_beli', 'no_bukti', 'AST-' . date('ym', strtotime($form['tanggal'])) . '-'); q('INSERT INTO aset_beli (no_bukti, tanggal, kelompok, toko, pic, ongkir, biaya_lain, diskon, keterangan, dibuat_oleh, created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?)', [$no, ...$par, $me['id'], now()]); $id = (int)db()->lastInsertId(); }
        foreach ($items as $it) q('INSERT INTO aset_item (beli_id, nama, qty, satuan, harga) VALUES (?,?,?,?,?)', [$id, mb_substr($it['nama'], 0, 200), $it['qty'], mb_substr($it['satuan'], 0, 30) ?: null, $it['harga']]);
        db()->commit();
        simpan_lampiran_field('lampiran', 'aset', $id);
        log_act(($beli ? 'Ubah' : 'Catat') . ' pembelian aset ' . $form['kelompok'] . ' (' . count($items) . ' barang)', 'aset', $id);
        flash('Pembelian aset tersimpan.');
        redirect('aset.php?tahun=' . substr($form['tanggal'], 0, 4));
    } catch (RuntimeException $e) { if (db()->inTransaction()) db()->rollBack(); flash($e->getMessage(), 'danger'); }
}
while (count($items) < 3) $items[] = ['nama' => '', 'qty' => '', 'satuan' => '', 'harga' => ''];
$kelompok = array_unique(array_merge(KELOMPOK_ASET, array_column(rows('SELECT DISTINCT kelompok FROM aset_beli'), 'kelompok')));
$lampiran = $beli ? lampiran_ref('aset', $id) : [];
$title = $beli ? 'Ubah Aset' : 'Catat Aset';
require __DIR__ . '/inc/header.php';
?>
<div class="page-head d-flex flex-wrap justify-content-between align-items-end gap-3">
  <div><h1><?= $beli ? 'Ubah Pembelian Aset ' . e($beli['no_bukti']) : 'Catat Pembelian Aset' ?></h1><p>Satu nota bisa berisi beberapa barang. Total = Σ(qty × harga) + ongkir + biaya layanan − diskon.</p></div>
  <a href="aset.php" class="btn btn-light"><i class="bi bi-arrow-left me-1"></i>Kembali</a>
</div>
<form method="post" enctype="multipart/form-data"><?= csrf_field() ?><?php if ($beli): ?><input type="hidden" name="id" value="<?= $id ?>"><?php endif; ?>
<div class="card mb-3"><div class="card-body"><div class="row g-3">
  <div class="col-sm-4 col-lg-2"><label class="form-label">Tanggal</label><input type="date" name="tanggal" class="form-control" required value="<?= e($form['tanggal']) ?>"></div>
  <div class="col-sm-8 col-lg-3"><label class="form-label">Kelompok aset</label><input name="kelompok" class="form-control" list="dl-kel" required value="<?= e($form['kelompok']) ?>"></div>
  <div class="col-sm-6 col-lg-4"><label class="form-label">Toko / vendor</label><input name="toko" class="form-control" value="<?= e($form['toko']) ?>" placeholder="mis. Shopee, Depo Bangunan"></div>
  <div class="col-sm-6 col-lg-3"><label class="form-label">Oleh (PIC)</label><input name="pic" class="form-control" value="<?= e($form['pic']) ?>"></div>
</div></div></div>
<div class="card mb-3"><div class="card-body">
  <table class="table table-sm form-grid-rows align-middle" id="tbl-aset"><thead><tr><th>Nama barang</th><th style="width:90px">Qty</th><th style="width:100px">Satuan</th><th style="width:150px">Harga satuan</th><th></th></tr></thead><tbody>
  <?php foreach ($items as $it): ?><tr><td><input name="nama[]" class="form-control" value="<?= e($it['nama']) ?>"></td><td><input name="qty[]" class="form-control num-in" value="<?= e(isi_angka($it['qty'])) ?>"></td><td><input name="satuan[]" class="form-control" value="<?= e($it['satuan']) ?>" list="dl-sat"></td><td><input name="harga[]" class="form-control num-in" value="<?= e(isi_angka($it['harga'])) ?>"></td><td><button type="button" class="btn btn-sm btn-light del-row"><i class="bi bi-x-lg"></i></button></td></tr><?php endforeach; ?>
  </tbody></table>
  <button type="button" class="btn btn-light btn-sm" data-add-row="tbl-aset"><i class="bi bi-plus-lg me-1"></i>Tambah barang</button>
  <div class="row g-3 mt-1">
    <div class="col-sm-4"><label class="form-label">Ongkir</label><input name="ongkir" class="form-control num-in" value="<?= e(isi_angka($form['ongkir'])) ?>"></div>
    <div class="col-sm-4"><label class="form-label">Biaya layanan / admin</label><input name="biaya_lain" class="form-control num-in" value="<?= e(isi_angka($form['biaya_lain'])) ?>"></div>
    <div class="col-sm-4"><label class="form-label">Diskon</label><input name="diskon" class="form-control num-in" value="<?= e(isi_angka($form['diskon'])) ?>"></div>
    <div class="col-12"><label class="form-label">Keterangan</label><input name="keterangan" class="form-control" value="<?= e($form['keterangan']) ?>"></div>
    <div class="col-12"><label class="form-label">Nota / foto</label><input type="file" name="lampiran[]" class="form-control" multiple accept=".jpg,.jpeg,.png,.webp,.pdf">
      <?php if ($lampiran): ?><div class="d-flex flex-wrap gap-2 mt-2"><?php foreach ($lampiran as $l): ?><a class="chip" href="lampiran.php?id=<?= $l['id'] ?>" target="_blank"><i class="bi bi-paperclip"></i><?= e($l['nama_asli']) ?></a><?php endforeach; ?></div><?php endif; ?></div>
  </div>
</div></div>
<div class="d-flex gap-2"><button class="btn btn-primary"><i class="bi bi-check2 me-1"></i>Simpan</button><?php if ($beli): ?><button class="btn btn-outline-danger ms-auto" name="aksi" value="hapus" formnovalidate data-confirm="Hapus pembelian aset ini?">Hapus</button><?php endif; ?></div>
</form>
<datalist id="dl-kel"><?php foreach ($kelompok as $k): ?><option value="<?= e($k) ?>"><?php endforeach; ?></datalist>
<datalist id="dl-sat"><option value="unit"><option value="pcs"><option value="set"><option value="buah"></datalist>
<?php require __DIR__ . '/inc/footer.php';
