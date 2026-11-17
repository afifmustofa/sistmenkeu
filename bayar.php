<?php
// Bayar satu pengajuan dana dari SIKENDALI / SIPROYEK dan unggah bukti bayarnya.
require_once __DIR__ . '/inc/auth.php';
$me = require_login();
$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$t = row('SELECT t.*, a.nama AS akun_nama, p.nama AS pos_nama, u.nama AS pembayar FROM transaksi t JOIN akun a ON a.id = t.akun_id JOIN pos p ON p.id = t.pos_id LEFT JOIN users u ON u.id = t.dibayar_oleh WHERE t.id = ?', [$id]);
if (!$t || (!in_array($t['sumber'], SUMBER_BAYAR, true) && $t['status_bayar'] !== 'belum')) { flash('Data pembayaran tidak ditemukan.', 'danger'); redirect('pembayaran.php'); }

$poSk = $t['sumber'] === 'sk_pengajuan' ? sk_po($t) : null;   // PO di SIKENDALI: cara bayar (transfer/cash) dan tahap uang cash
$isCash = $poSk && $poSk['cara'] === 'cash';
$spF = $t['sumber'] === 'sp_dana' ? sp_dana($t) : null;        // pengajuan dana di SIPROYEK
$asal = sistem_asal($t['sumber']);                               // SIKENDALI / SIPROYEK / null
$tersambung = (bool)($poSk || $spF);                             // status bayar ditulis balik ke sistem asal

if ($_SERVER['REQUEST_METHOD'] === 'POST' && boleh_ubah()) {
    csrf_check();
    $aksi = $_POST['aksi'] ?? 'bayar';
    try {
        if ($aksi === 'bayar' || $aksi === 'ubah') {
            $tg = $_POST['tgl_bayar'] ?? '';
            $metode = $isCash ? 'Tunai' : (in_array($_POST['metode_bayar'] ?? '', METODE_BAYAR, true) ? $_POST['metode_bayar'] : '');
            $nom = parse_num($_POST['nominal_bayar'] ?? '');
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tg) || $tg > date('Y-m-d')) throw new RuntimeException('Tanggal bayar tidak valid.');
            if ($metode === '') throw new RuntimeException('Pilih metode pembayaran.');
            if ($nom <= 0) throw new RuntimeException('Isi nominal yang dibayar.');
            $adaBukti = (int)val("SELECT COUNT(*) FROM lampiran WHERE ref_tipe = 'bayar' AND ref_id = ?", [$id]);
            if (!$adaBukti && !daftar_upload('bukti')) throw new RuntimeException('Unggah bukti bayar (foto/PDF transfer, kwitansi, atau tanda terima).');
            foreach (daftar_upload('bukti') as $f) cek_upload($f);
            if ($isCash && $poSk['kas_diterima_at'] && (abs((float)$poSk['kas_nominal'] - $nom) > 0.5 || $poSk['kas_tanggal'] !== $tg))
                throw new RuntimeException('Procurement sudah mengonfirmasi menerima uang cash di SIKENDALI, jadi tanggal/nominal penyerahan tidak bisa diubah lagi.');
            $rek = $spF ? $spF['rekening'] : (str_starts_with((string)$t['sumber_ref'], 'peng:') ? sk_rekening((int)substr($t['sumber_ref'], 5)) : null);
            $rekTeks = $poSk && $poSk['cara'] === 'cash' ? 'Tunai ke Procurement' : ($rek['teks'] ?? $t['rekening_bayar']);   // salinan rekening saat dibayar
            q("UPDATE transaksi SET status_bayar = 'dibayar', tgl_bayar = ?, metode_bayar = ?, nominal_bayar = ?, rekening_bayar = ?, catatan_bayar = ?, dibayar_oleh = ?, dibayar_at = ? WHERE id = ?",
              [$tg, $metode, $nom, $rekTeks ?: null, mb_substr(trim($_POST['catatan_bayar'] ?? ''), 0, 255) ?: null, $me['id'], now(), $id]);
            $nb = simpan_lampiran_field('bukti', 'bayar', $id);
            riwayat($id, $aksi === 'bayar' ? 'bayar' : 'ubah_bayar', $t);
            $okSk = tulis_bayar_asal($id);
            log_act(($aksi === 'bayar' ? 'Bayar ' : 'Ubah pembayaran ') . $t['no_bukti'] . ' ' . rupiah($nom) . " ($metode" . ($nb ? ", $nb bukti" : '') . ')', 'bayar', $id);
            unset($_SESSION['sk_cnt'], $_SESSION['sp_cnt']);
            flash(($aksi === 'bayar' ? ($poSk && $poSk['cara'] === 'cash' ? 'Penyerahan uang cash ' : 'Pembayaran ') . $t['no_bukti'] . ' ' . rupiah($nom) . ' tercatat.' : 'Data pembayaran diperbarui.')
                . ($tersambung ? ($okSk ? " Status di $asal ikut diperbarui." : " Status di $asal BELUM terkirim, akan dicoba lagi otomatis.") : ''), $tersambung && !$okSk ? 'warning' : 'success');
            redirect($aksi === 'bayar' ? 'pembayaran.php' : 'bayar.php?id=' . $id);
        } elseif ($aksi === 'selesai_cash') {
            sk_selesai_kas($id, trim($_POST['catatan'] ?? ''));
            log_act('Selesaikan uang cash ' . $t['no_bukti'], 'bayar', $id);
            flash('Uang cash PO selesai dipertanggungjawabkan. Pengeluaran kas disesuaikan dengan nominal belanja sebenarnya.');
            redirect('bayar.php?id=' . $id);
        } elseif ($aksi === 'kirim_ulang') {
            $ok = tulis_bayar_asal($id);
            flash($ok ? "Status pembayaran terkirim ke $asal." : "Masih gagal mengirim ke $asal: " . val('SELECT sk_tulis_pesan FROM transaksi WHERE id = ?', [$id]), $ok ? 'success' : 'danger');
            redirect('bayar.php?id=' . $id);
        } elseif ($aksi === 'batal') {
            if ($poSk && $poSk['cara'] === 'cash' && $poSk['kas_diterima_at']) throw new RuntimeException('Procurement sudah mengonfirmasi menerima uang cash di SIKENDALI; pembayaran tidak bisa dibatalkan dari SISMENKEU.');
            hapus_lampiran_ref('bayar', $id);
            q("UPDATE transaksi SET status_bayar = 'belum', tgl_bayar = NULL, metode_bayar = NULL, nominal_bayar = NULL, rekening_bayar = NULL, catatan_bayar = NULL, rekening_id = NULL, dibayar_oleh = NULL, dibayar_at = NULL WHERE id = ?", [$id]);
            riwayat($id, 'batal_bayar', $t);
            tulis_bayar_asal($id);
            log_act('Batalkan pembayaran ' . $t['no_bukti'], 'bayar', $id);
            flash('Pembayaran dibatalkan; pengajuan kembali ke antrean.', 'warning');
            redirect('bayar.php?id=' . $id);
        } elseif ($aksi === 'hapus_bukti') {
            $l = row("SELECT * FROM lampiran WHERE id = ? AND ref_tipe = 'bayar' AND ref_id = ?", [(int)$_POST['lampiran_id'], $id]);
            if ($l) { @unlink(UPLOAD_DIR . '/' . $l['file_path']); q('DELETE FROM lampiran WHERE id = ?', [$l['id']]); flash('Bukti dihapus.'); }
            redirect('bayar.php?id=' . $id);
        }
    } catch (RuntimeException $e) { flash($e->getMessage(), 'danger'); redirect('bayar.php?id=' . $id . (($_POST['aksi'] ?? '') === 'ubah' ? '&ubah=1' : '')); }
}

// Rincian barang & info vendor langsung dari SIKENDALI
$items = []; $vendor = null; $skUrl = null; $rek = null; $spItems = [];
if ($spF) {
    $spItems = $spF['items'];
    $rek = $spF['rekening'];
    $skUrl = sp_url('dana.php?id=' . $spF['id']);
    $vendor = ['nama' => $spF['payee'] ?: $spF['vendor_name'], 'kontak' => null, 'telepon' => $spF['vendor_phone'], 'alamat' => $spF['vendor_address'], 'cara_bayar' => null, 'no_po' => $spF['po_no']];
}
if (str_starts_with((string)$t['sumber_ref'], 'peng:') && sk_db()) {
    $pid = (int)substr($t['sumber_ref'], 5);
    try {
        $items = sk_rows('SELECT nama_bahan, satuan, qty, harga_satuan, subtotal, supplier, qty_realisasi, harga_realisasi FROM pengajuan_item WHERE pengajuan_id = ? ORDER BY id', [$pid]);
        $vendor = sk_rows('SELECT v.nama, v.kontak, v.telepon, v.alamat, v.cara_bayar, po.no_po FROM pengajuan p JOIN po ON po.id = p.po_id LEFT JOIN vendor v ON v.id = po.vendor_id WHERE p.id = ?', [$pid])[0] ?? null;
    } catch (Throwable $e) { $items = []; }
    $skUrl = sk_url('pengajuan_view.php?id=' . $pid);
    $rek = sk_rekening($pid);
}
$bukti = lampiran_ref('bayar', $id);
$nota = lampiran_ref('transaksi', $id);
$lunas = $t['status_bayar'] === 'dibayar';
$ubah = $lunas && !empty($_GET['ubah']) && boleh_ubah();
$selisih = $lunas && $t['nominal_bayar'] !== null && (!$isCash || ($poSk['tahap'] ?? '') === 'selesai') ? (float)$t['nominal_bayar'] - (float)$t['biaya'] : 0;

$title = 'Bayar ' . $t['no_bukti'];
require __DIR__ . '/inc/header.php';
?>
<div class="page-head d-flex flex-wrap justify-content-between align-items-end gap-3">
  <div><h1><?= $lunas ? 'Pembayaran' : 'Bayar Pengajuan' ?> <?= e($t['no_bukti']) ?></h1><p><?= e($t['uraian']) ?> · <?= $lunas ? '<span class="status ok">lunas ' . e(tgl($t['tgl_bayar'])) . '</span>' : '<span class="status warn">belum dibayar</span>' ?></p></div>
  <a href="pembayaran.php<?= $lunas ? '?tab=lunas' : '' ?>" class="btn btn-light"><i class="bi bi-arrow-left me-1"></i>Kembali</a>
</div>

<div class="row g-3">
  <div class="col-lg-7">
    <div class="card mb-3"><div class="card-body">
      <div class="card-title-row"><h2>Rincian pengajuan</h2><?php if ($skUrl): ?><a class="link-ext" href="<?= e($skUrl) ?>" target="_blank" rel="noopener">Buka di <?= e($asal) ?> <i class="bi bi-box-arrow-up-right"></i></a><?php endif; ?></div>
      <div class="row g-3 mb-3">
        <div class="col-6 col-md-3"><div class="sub">Nominal</div><div class="fs-5 fw-semibold tnum"><?= rupiah($t['biaya']) ?></div></div>
        <div class="col-6 col-md-3"><div class="sub"><?= $spF ? 'Tanggal pengajuan' : 'Disetujui' ?></div><div class="fw-medium"><?= tgl($t['tanggal']) ?></div></div>
        <div class="col-6 col-md-3"><div class="sub">Pos · akun</div><div class="fw-medium small"><?= e($t['pos_nama']) ?><br><?= e($t['akun_nama']) ?></div></div>
        <div class="col-6 col-md-3"><div class="sub">Bulan anggaran</div><div class="fw-medium"><?= bulan_label($t['bulan']) ?></div></div>
      </div>
      <p class="small text-body-secondary mb-3"><i class="bi bi-info-circle me-1"></i><?= e($t['sumber_info']) ?>. Diajukan oleh <?= e($t['pic'] ?: '-') ?>.</p>
      <?php if ($items): ?>
      <div class="table-responsive"><table class="table table-sm">
        <thead><tr><th>Barang</th><th class="num-col">Qty</th><th class="num-col">Harga</th><th class="num-col">Subtotal</th><th>Supplier</th></tr></thead>
        <tbody><?php foreach ($items as $i): $q = $i['qty_realisasi'] ?? $i['qty']; $h = $i['harga_realisasi'] ?? $i['harga_satuan']; ?>
          <tr><td><?= e($i['nama_bahan']) ?></td><td class="num-col"><?= angka($q) ?> <?= e($i['satuan']) ?></td><td class="num-col"><?= rupiah($h) ?></td><td class="num-col"><?= rupiah($q * $h) ?></td><td class="small"><?= e($i['supplier']) ?></td></tr>
        <?php endforeach; ?></tbody>
      </table></div>
      <?php elseif ($spItems): ?>
      <div class="table-responsive"><table class="table table-sm">
        <thead><tr><th>Keterangan</th><th class="num-col">Nilai</th></tr></thead>
        <tbody><?php foreach ($spItems as $i): ?><tr><td><?= nl2br(e($i['description'])) ?></td><td class="num-col"><?= rupiah($i['amount']) ?></td></tr><?php endforeach; ?></tbody>
      </table></div>
      <?php elseif ($spF): ?><p class="sub mb-0">Pengajuan proyek <?= e($spF['proyek']) ?> · kelompok biaya <?= e($spF['cat']) ?>.</p>
      <?php elseif ($t['sumber'] === 'sk_pengajuan' && sk_aktif()): ?><p class="sub mb-0">Rincian barang ada di SIKENDALI.</p><?php endif; ?>
    </div></div>

    <div class="card"><div class="card-body">
      <div class="card-title-row"><h2>Dibayar ke</h2></div>
      <?php if ($vendor && $vendor['nama']): ?>
        <div class="fw-semibold"><?= e($vendor['nama']) ?></div>
        <div class="small text-body-secondary"><?= e(implode(' · ', array_filter([$vendor['kontak'], $vendor['telepon']]))) ?></div>
        <?php if ($vendor['alamat']): ?><div class="small text-body-secondary"><?= e($vendor['alamat']) ?></div><?php endif; ?>
        <div class="mt-2"><?= $vendor['no_po'] ? '<span class="chip">PO ' . e($vendor['no_po']) . '</span> ' : '' ?><?= $vendor['cara_bayar'] ? '<span class="chip">biasa dibayar ' . e($vendor['cara_bayar']) . '</span>' : '' ?></div>
      <?php else: ?><div class="fw-semibold"><?= e($t['vendor'] ?: 'Vendor belum tercatat') ?></div><?php endif; ?>
      <div class="panel-soft mt-3">
        <div class="sub mb-1"><i class="bi bi-bank me-1"></i>Rekening tujuan <span class="text-body-secondary">· <?= $spF ? 'diisi di pengajuan dana SIPROYEK' : 'diisi tim logistik di SIKENDALI' ?></span></div>
        <?php if ($rek): ?>
          <?php foreach ($rek['rincian'] as $l => $v): ?><div class="d-flex justify-content-between gap-3"><span class="text-body-secondary small"><?= e($l) ?></span><span class="fw-semibold tnum text-end" style="user-select:all"><?= e($v) ?></span></div><?php endforeach; ?>
        <?php elseif ($lunas && $t['rekening_bayar']): ?><div class="fw-semibold"><?= e($t['rekening_bayar']) ?></div>
        <?php else: ?><div class="small text-danger"><?= $spF ? 'Rekening tujuan belum diisi di pengajuan dana SIPROYEK. Minta Admin Proyek melengkapinya sebelum transfer.' : 'Rekening belum diisi di SIKENDALI. Minta tim logistik melengkapi data rekening vendor sebelum transfer.' ?></div><?php endif; ?>
      </div>
    </div></div>
  </div>

  <div class="col-lg-5">
    <div class="card"><div class="card-body">
    <?php if (!$lunas || $ubah): ?>
      <?php if (!boleh_ubah()): ?><p class="text-body-secondary mb-0">Menunggu dibayar oleh Finance.</p><?php else: ?>
      <div class="card-title-row"><h2><?= $ubah ? 'Ubah pembayaran' : 'Catat pembayaran' ?></h2></div>
      <form method="post" enctype="multipart/form-data"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="aksi" value="<?= $ubah ? 'ubah' : 'bayar' ?>">
        <div class="row g-3">
          <div class="col-6"><label class="form-label" for="tb">Tanggal bayar</label><input id="tb" type="date" name="tgl_bayar" class="form-control" required max="<?= date('Y-m-d') ?>" value="<?= e($t['tgl_bayar'] ?: date('Y-m-d')) ?>"></div>
          <?php if ($isCash): ?><div class="col-6"><label class="form-label">Metode</label><input class="form-control" value="Tunai ke Procurement" disabled></div>
          <?php else: ?><div class="col-6"><label class="form-label" for="mb">Metode</label><select id="mb" name="metode_bayar" class="form-select" required><?php foreach (METODE_BAYAR as $m): if ($m === 'Kas kecil') continue; ?><option<?= ($t['metode_bayar'] ?: 'Transfer') === $m ? ' selected' : '' ?>><?= e($m) ?></option><?php endforeach; ?></select></div><?php endif; ?>
          <div class="col-12"><label class="form-label" for="nb">Nominal dibayar</label><input id="nb" name="nominal_bayar" class="form-control num-in fw-semibold" required inputmode="decimal" value="<?= e(angka($t['nominal_bayar'] ?? $t['biaya'])) ?>"><div class="form-text">Sesuai pengajuan: <?= rupiah($t['biaya']) ?>. Ubah bila nominal transfer berbeda (mis. biaya admin bank).</div></div>
          <div class="col-12"><div class="panel-soft small"><?php if ($isCash): ?><i class="bi bi-cash-stack me-1"></i>PO ini <b>dibayar cash</b>: serahkan uang tunai ke Procurement (Saghamart). Procurement mengonfirmasi penerimaan dan mengunggah nota belanja di SIKENDALI, lalu sisa/kekurangan diselesaikan di sini.<?php else: ?><i class="bi bi-bank me-1"></i>Transfer ke: <b><?= e($rek['teks'] ?? ($t['rekening_bayar'] ?: 'rekening belum diisi di ' . ($asal ?? 'sistem asal'))) ?></b><?php endif; ?></div></div>
          <div class="col-12"><label class="form-label" for="cb">Catatan</label><input id="cb" name="catatan_bayar" class="form-control" value="<?= e($t['catatan_bayar']) ?>" placeholder="mis. no. referensi transfer"></div>
          <div class="col-12"><label class="form-label" for="bk"><?= $isCash ? 'Tanda terima penyerahan uang' : 'Bukti bayar' ?> <?= $bukti ? '(tambahan)' : '' ?></label><input id="bk" type="file" name="bukti[]" class="form-control" multiple accept=".jpg,.jpeg,.png,.webp,.pdf" <?= $bukti ? '' : 'required' ?>><div class="form-text">Foto/PDF bukti transfer, kwitansi, atau tanda terima. Maks <?= MAX_UPLOAD_MB ?> MB per file.</div></div>
        </div>
        <div class="d-flex gap-2 mt-3"><button class="btn btn-primary"><i class="bi bi-check2-circle me-1"></i><?= $ubah ? 'Simpan perubahan' : ($isCash ? 'Catat uang diserahkan' : 'Tandai lunas') ?></button><?php if ($ubah): ?><a href="bayar.php?id=<?= $id ?>" class="btn btn-light">Batal</a><?php endif; ?></div>
      </form>
      <?php endif; ?>
    <?php else: ?>
      <div class="card-title-row"><h2>Sudah dibayar</h2><span class="status ok">lunas</span></div>
      <table class="table table-sm mb-3">
        <tr><td class="text-body-secondary">Tanggal</td><td><?= tgl($t['tgl_bayar']) ?></td></tr>
        <tr><td class="text-body-secondary">Nominal</td><td class="fw-semibold"><?= rupiah($t['nominal_bayar']) ?><?= abs($selisih) > 0.5 ? ' <span class="status bad">selisih ' . rupiah($selisih) . '</span>' : '' ?></td></tr>
        <tr><td class="text-body-secondary">Metode</td><td><?= e($t['metode_bayar']) ?></td></tr>
        <tr><td class="text-body-secondary">Ke rekening</td><td><?= e($t['rekening_bayar'] ?: $t['vendor']) ?></td></tr>
        <?php if ($t['catatan_bayar']): ?><tr><td class="text-body-secondary">Catatan</td><td><?= e($t['catatan_bayar']) ?></td></tr><?php endif; ?>
        <tr><td class="text-body-secondary">Dicatat</td><td><?= e($t['pembayar']) ?> · <?= tgl($t['dibayar_at'], true) ?></td></tr>
        <?php if ($tersambung): ?><tr><td class="text-body-secondary"><?= e($asal) ?></td><td><?= $t['sk_tulis'] === 'gagal' ? '<span class="status bad">belum terkirim</span> <span class="sub">' . e($t['sk_tulis_pesan']) . '</span>' : '<span class="status ok">status terkirim</span>' ?></td></tr><?php endif; ?>
      </table>
      <?php if ($tersambung && $t['sk_tulis'] === 'gagal' && boleh_ubah()): ?><form method="post" class="mb-3"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><button class="btn btn-outline-warning btn-sm" name="aksi" value="kirim_ulang"><i class="bi bi-arrow-repeat me-1"></i>Kirim ulang ke <?= e($asal) ?></button></form><?php endif; ?>
      <?php if ($isCash): [$tl, $tc] = SK_TAHAP_KAS[$poSk['tahap']] ?? ['-', 'muted']; ?>
        <div class="panel-soft mb-3 small">
          <div class="d-flex justify-content-between align-items-center gap-2"><b>Uang cash</b><span class="status <?= $tc ?>"><?= e($tl) ?></span></div>
          <div class="d-flex justify-content-between mt-2"><span>Diserahkan</span><span class="tnum"><?= rupiah($poSk['kas_nominal']) ?></span></div>
          <?php if ($poSk['dibayar_at']): ?><div class="d-flex justify-content-between"><span>Belanja ke vendor (nota)</span><span class="tnum"><?= rupiah($poSk['bayar_nominal']) ?></span></div>
            <?php $sc = (float)$poSk['kas_nominal'] - (float)$poSk['bayar_nominal']; ?><div class="d-flex justify-content-between fw-semibold"><span><?= $sc >= 0 ? 'Sisa dikembalikan ke Finance' : 'Kekurangan diganti Finance' ?></span><span class="tnum"><?= rupiah(abs($sc)) ?></span></div><?php endif; ?>
          <?php if ($poSk['tahap'] === 'lapor' && boleh_ubah()): ?>
            <form method="post" class="mt-2"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>">
              <input name="catatan" class="form-control form-control-sm mb-2" placeholder="Catatan, mis. sisa uang sudah diterima">
              <button class="btn btn-primary btn-sm" name="aksi" value="selesai_cash" data-confirm="Tandai uang cash PO ini selesai?">Selesaikan uang cash</button></form>
          <?php endif; ?>
        </div>
      <?php endif; ?>
      <?php if (abs($selisih) > 0.5): ?><div class="alert alert-warning small">Nominal pengajuan berubah menjadi <?= rupiah($t['biaya']) ?> (diperbarui dari <?= e($asal ?? "sistem asal") ?>), sedangkan yang dibayar <?= rupiah($t['nominal_bayar']) ?>. <?= $selisih > 0 ? 'Ada kelebihan bayar ' . rupiah($selisih) . ' yang perlu dikembalikan vendor/Procurement.' : 'Ada kekurangan bayar ' . rupiah(-$selisih) . '.' ?></div><?php endif; ?>
    <?php endif; ?>

      <?php if ($bukti): ?>
      <div class="sub mb-1 mt-2">Bukti bayar</div>
      <div class="d-flex flex-wrap gap-2"><?php foreach ($bukti as $l): ?>
        <span class="chip"><a href="lampiran.php?id=<?= $l['id'] ?>" target="_blank"><i class="bi bi-paperclip"></i><?= e($l['nama_asli']) ?></a>
          <?php if (boleh_ubah()): ?><form method="post" class="d-inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="lampiran_id" value="<?= $l['id'] ?>"><button class="btn btn-link btn-sm p-0 text-danger" name="aksi" value="hapus_bukti" data-confirm="Hapus bukti ini?" aria-label="Hapus bukti"><i class="bi bi-x"></i></button></form><?php endif; ?></span>
      <?php endforeach; ?></div>
      <?php endif; ?>

      <?php if ($lunas && !$ubah && boleh_ubah() && !($isCash && $poSk['kas_diterima_at'])): ?>
      <div class="d-flex flex-wrap gap-2 mt-3">
        <a href="bayar.php?id=<?= $id ?>&ubah=1" class="btn btn-light btn-sm"><i class="bi bi-pencil me-1"></i>Ubah / tambah bukti</a>
        <form method="post" class="m-0"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><button class="btn btn-outline-danger btn-sm" name="aksi" value="batal" data-confirm="Batalkan pembayaran ini? Bukti bayar ikut terhapus dan pengajuan kembali ke antrean."><i class="bi bi-arrow-counterclockwise me-1"></i>Batalkan pembayaran</button></form>
      </div>
      <?php endif; ?>
    </div></div>
  </div>
</div>
<?php require __DIR__ . '/inc/footer.php';
