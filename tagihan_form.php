<?php
// Tagihan bersama: input sekali, terbagi otomatis ke beberapa akun (mis. Gas LPG Dapur 60% – Laundry 40%).
require_once __DIR__ . '/inc/auth.php';
require_once __DIR__ . '/inc/tagihan.php';
$me = require_login();

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$tg = $id ? row('SELECT * FROM tagihan WHERE id = ?', [$id]) : null;
if ($id && !$tg) { flash('Tagihan tidak ditemukan.', 'danger'); redirect('tagihan.php'); }

$tpl = [];
foreach (rows('SELECT t.id, t.nama, i.akun_id, i.persen FROM template_alokasi t JOIN template_alokasi_item i ON i.template_id = t.id WHERE t.aktif = 1 ORDER BY t.nama, i.id') as $r) {
    $tpl[$r['id']]['nama'] = $r['nama'];
    $tpl[$r['id']]['item'][] = ['akun_id' => (int)$r['akun_id'], 'persen' => (float)$r['persen']];
}

$form = $tg ?: ['bulan' => bulan_aktif(), 'tanggal' => '', 'nama' => '', 'qty' => null, 'satuan' => '', 'harga' => null, 'total' => null, 'vendor' => '', 'keterangan' => ''];
$alok = $tg ? array_map(fn($a) => [(int)$a['akun_id'], (float)$a['persen']], alokasi_tagihan($id)) : [[0, 0.0], [0, 0.0]];
if (!$tg && ($t = (int)($_GET['template'] ?? 0)) && isset($tpl[$t])) $alok = array_map(fn($i) => [$i['akun_id'], $i['persen']], $tpl[$t]['item']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    try {
        if (($_POST['aksi'] ?? '') === 'hapus' && $tg) {
            wajib_buka($tg['bulan']);
            db()->beginTransaction();
            q('DELETE FROM transaksi WHERE tagihan_id = ?', [$id]);
            q('DELETE FROM tagihan WHERE id = ?', [$id]);
            db()->commit();
            hapus_lampiran_ref('tagihan', $id);
            log_act('Hapus tagihan ' . $tg['no_tagihan'] . ' ' . $tg['nama'], 'tagihan', $id);
            flash('Tagihan ' . $tg['no_tagihan'] . ' dihapus.');
            redirect('tagihan.php?bulan=' . $tg['bulan']);
        }
        if (($_POST['aksi'] ?? '') === 'hapus_lampiran' && $tg) {
            $l = row("SELECT * FROM lampiran WHERE id = ? AND ref_tipe = 'tagihan' AND ref_id = ?", [(int)$_POST['lampiran_id'], $id]);
            if ($l) { @unlink(UPLOAD_DIR . '/' . $l['file_path']); q('DELETE FROM lampiran WHERE id = ?', [$l['id']]); flash('Lampiran dihapus.'); }
            redirect('tagihan_form.php?id=' . $id);
        }
        $qty = num_or_null($_POST['qty'] ?? ''); $harga = num_or_null($_POST['harga'] ?? ''); $total = num_or_null($_POST['total'] ?? '');
        if ($qty !== null && $harga !== null) $total = round($qty * $harga, 2);
        $form = [
            'bulan' => $_POST['bulan'] ?? '', 'tanggal' => ($_POST['tanggal'] ?? '') ?: null, 'nama' => mb_substr(trim($_POST['nama'] ?? ''), 0, 200),
            'qty' => $qty, 'satuan' => mb_substr(trim($_POST['satuan'] ?? ''), 0, 30) ?: null, 'harga' => $harga, 'total' => (float)$total,
            'vendor' => mb_substr(trim($_POST['vendor'] ?? ''), 0, 150) ?: null, 'keterangan' => mb_substr(trim($_POST['keterangan'] ?? ''), 0, 200) ?: null,
            'rekening_id' => (int)($_POST['rekening_id'] ?? 0) ?: null,
        ];
        if (!bulan_valid($form['bulan'])) throw new RuntimeException('Pilih bulan laporan.');
        if ($form['tanggal'] && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $form['tanggal'])) throw new RuntimeException('Tanggal tidak valid.');
        $alok = [];
        foreach ($_POST['akun'] ?? [] as $i => $aid) {
            $p = parse_num($_POST['persen'][$i] ?? '');
            if (!(int)$aid && !$p) continue;
            if (!(int)$aid) throw new RuntimeException('Pilih akun untuk setiap baris pembagian.');
            $alok[] = [(int)$aid, $p];
        }
        $baru = !$tg;
        $id = simpan_tagihan($tg ? $id : null, $form, $alok, (int)$me['id']);
        simpan_lampiran_field('lampiran', 'tagihan', $id);
        log_act(($baru ? 'Catat' : 'Ubah') . ' tagihan bersama ' . $form['nama'] . ' ' . rupiah($form['total']), 'tagihan', $id);
        flash('Tagihan ' . $form['nama'] . ' tersimpan dan sudah dibagi ke ' . count($alok) . ' akun.');
        redirect(($_POST['lanjut'] ?? '') ? 'tagihan_form.php?bulan=' . $form['bulan'] : 'tagihan.php?bulan=' . $form['bulan']);
    } catch (RuntimeException $e) {
        if (db()->inTransaction()) db()->rollBack();
        flash($e->getMessage(), 'danger');
    }
}
while (count($alok) < 2) $alok[] = [0, 0.0];
$tutup = bulan_tutup($form['bulan']);
$lampiran = $tg ? lampiran_ref('tagihan', $id) : [];
$tplJs = []; foreach ($tpl as $k => $t) $tplJs[$k] = $t['item'];

$title = $tg ? 'Ubah Tagihan' : 'Tagihan Bersama Baru';
$extra_js = '<script>window.TEMPLATES = ' . json_encode($tplJs) . ';</script>';
require __DIR__ . '/inc/header.php';
?>
<div class="page-head d-flex flex-wrap justify-content-between align-items-end gap-3">
  <div><h1><?= $tg ? 'Ubah Tagihan ' . e($tg['no_tagihan']) : 'Tagihan Bersama Baru' ?></h1><p>Input tagihan sekali (gas, listrik, internet), lalu tentukan pembagiannya. Setiap porsi otomatis menjadi pengeluaran di akun masing-masing.</p></div>
  <a href="tagihan.php?bulan=<?= e($form['bulan']) ?>" class="btn btn-light"><i class="bi bi-arrow-left me-1"></i>Kembali</a>
</div>
<?php if ($tutup): ?><div class="alert alert-warning"><i class="bi bi-lock-fill me-1"></i>Bulan ini sudah tutup buku; tagihan hanya bisa dilihat.</div><?php endif; ?>

<form method="post" enctype="multipart/form-data">
<?= csrf_field() ?><?php if ($tg): ?><input type="hidden" name="id" value="<?= $id ?>"><?php endif; ?>
<div class="row g-3">
  <div class="col-lg-6"><div class="card h-100"><div class="card-body">
    <div class="card-title-row"><h2>Tagihan</h2></div>
    <div class="row g-3">
      <div class="col-sm-6"><label class="form-label">Bulan laporan</label><?= select_bulan('bulan', $form['bulan']) ?></div>
      <div class="col-sm-6"><label class="form-label">Tanggal</label><input type="date" name="tanggal" class="form-control" value="<?= e($form['tanggal']) ?>"></div>
      <div class="col-12"><label class="form-label">Nama tagihan</label><input name="nama" class="form-control" required value="<?= e($form['nama']) ?>" placeholder="mis. Gas LPG 50 KG – PT Sumber Rezeki Gasindo" list="dl-nama"></div>
      <div class="col-4"><label class="form-label">Qty</label><input id="tg-qty" name="qty" class="form-control num-in" inputmode="decimal" value="<?= e(isi_angka($form['qty'])) ?>"></div>
      <div class="col-4"><label class="form-label">Satuan</label><input name="satuan" class="form-control" value="<?= e($form['satuan']) ?>" placeholder="tabung"></div>
      <div class="col-4"><label class="form-label">Harga satuan</label><input id="tg-harga" name="harga" class="form-control num-in" inputmode="decimal" value="<?= e(isi_angka($form['harga'])) ?>"></div>
      <div class="col-sm-6"><label class="form-label">Total tagihan</label><input id="tg-total" name="total" class="form-control num-in fw-semibold" inputmode="decimal" value="<?= e(isi_angka($form['total'])) ?>" required><div class="form-text">Otomatis dari qty × harga, atau isi langsung (mis. tagihan listrik).</div></div>
      <div class="col-sm-6"><label class="form-label">Vendor / penyedia</label><input name="vendor" class="form-control" value="<?= e($form['vendor']) ?>" placeholder="PLN, PT Sumber Rezeki Gasindo"></div>
      <div class="col-sm-6"><label class="form-label">Keterangan</label><input name="keterangan" class="form-control" value="<?= e($form['keterangan']) ?>"></div>
      <div class="col-sm-6"><label class="form-label" for="tgrek">Dibayar dari</label><select id="tgrek" name="rekening_id" class="form-select"><?= opsi_rekening(isset($form['rekening_id']) && $form['rekening_id'] ? (int)$form['rekening_id'] : rek_default('rek_manual')) ?></select></div>
      <div class="col-12"><label class="form-label">Nota / bukti bayar</label><input type="file" name="lampiran[]" class="form-control" multiple accept=".jpg,.jpeg,.png,.webp,.pdf">
        <?php if ($lampiran): ?><div class="d-flex flex-wrap gap-2 mt-2"><?php foreach ($lampiran as $l): ?><span class="chip"><a href="lampiran.php?id=<?= $l['id'] ?>" target="_blank"><i class="bi bi-paperclip"></i><?= e($l['nama_asli']) ?></a><?php if (!$tutup): ?><button class="btn btn-link btn-sm p-0 text-danger" name="aksi" value="hapus_lampiran" formnovalidate onclick="this.form.lampiran_id.value=<?= $l['id'] ?>" aria-label="Hapus"><i class="bi bi-x"></i></button><?php endif; ?></span><?php endforeach; ?></div><input type="hidden" name="lampiran_id"><?php endif; ?>
      </div>
    </div>
  </div></div></div>

  <div class="col-lg-6"><div class="card h-100"><div class="card-body" data-alokasi="#tg-total">
    <div class="card-title-row"><h2>Pembagian</h2><span>Jumlah: <span class="sum-persen">0%</span></span></div>
    <?php if ($tpl): ?><div class="mb-3"><label class="form-label">Pakai aturan pembagian</label><select id="tg-template" class="form-select"><option value="">— pilih aturan —</option><?php foreach ($tpl as $k => $t): ?><option value="<?= $k ?>"><?= e($t['nama']) ?></option><?php endforeach; ?></select><div class="form-text">Aturan bisa diatur di menu <a href="template.php">Aturan Pembagian</a>.</div></div><?php endif; ?>
    <table class="table table-sm align-middle form-grid-rows" id="tbl-alok">
      <thead><tr><th>Dibebankan ke akun</th><th style="width:90px">%</th><th class="num-col" style="width:130px">Nominal</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($alok as [$aid, $p]): ?>
        <tr><td><select name="akun[]" class="form-select"><option value="">— pilih akun —</option><?= opsi_akun($aid ?: null) ?></select></td>
            <td><input name="persen[]" class="form-control num-in f-persen" inputmode="decimal" value="<?= $p ? e(angka($p)) : '' ?>"></td>
            <td class="num-col f-nominal tnum">Rp 0</td>
            <td><button type="button" class="btn btn-sm btn-light del-row" aria-label="Hapus baris"><i class="bi bi-x-lg"></i></button></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    <button type="button" class="btn btn-light btn-sm" data-add-row="tbl-alok"><i class="bi bi-plus-lg me-1"></i>Tambah akun</button>
    <p class="sub mt-3 mb-0">Jumlah persen boleh di bawah 100% bila sebagian tagihan ditanggung pihak lain. Selisih pembulatan masuk ke baris terakhir.</p>
  </div></div></div>
</div>
<?php if (!$tutup): ?>
<div class="d-flex flex-wrap gap-2 mt-3">
  <button class="btn btn-primary"><i class="bi bi-check2 me-1"></i>Simpan tagihan</button>
  <?php if (!$tg): ?><button class="btn btn-light" name="lanjut" value="1">Simpan & input lagi</button><?php endif; ?>
  <?php if ($tg): ?><button class="btn btn-outline-danger ms-auto" name="aksi" value="hapus" formnovalidate data-confirm="Hapus tagihan ini beserta semua porsinya?"><i class="bi bi-trash me-1"></i>Hapus tagihan</button><?php endif; ?>
</div>
<?php endif; ?>
</form>
<datalist id="dl-nama"><?php foreach (rows('SELECT DISTINCT nama FROM tagihan ORDER BY nama LIMIT 100') as $r): ?><option value="<?= e($r['nama']) ?>"><?php endforeach; ?></datalist>
<?php require __DIR__ . '/inc/footer.php';
