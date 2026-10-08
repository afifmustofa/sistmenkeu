<?php
// Master rekening bank & kas, serta rekening bawaan untuk tiap jenis pembayaran.
require_once __DIR__ . '/inc/auth.php';
$me = require_login();
const REK_DEFAULT = [
    'rek_bayar_transfer' => 'Bayar pengajuan SIKENDALI (transfer)',
    'rek_bayar_tunai'    => 'Serah uang cash PO SIKENDALI',
    'rek_kas_kecil'      => 'Belanja kas kecil Dapur/Laundry',
    'rek_gaji'           => 'Gaji dari Sistem Slip Gaji',
    'rek_manual'         => 'Pengeluaran yang dicatat manual & tagihan',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $aksi = $_POST['aksi'] ?? '';
    try {
        if ($aksi === 'simpan') {
            $rid = (int)($_POST['id'] ?? 0);
            $nama = trim($_POST['nama'] ?? '');
            $tg = $_POST['tgl_saldo_awal'] ?? '';
            if ($nama === '') throw new RuntimeException('Isi nama rekening / kas.');
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tg)) throw new RuntimeException('Isi tanggal saldo awal.');
            $par = [mb_substr($nama, 0, 100), ($_POST['jenis'] ?? '') === 'kas' ? 'kas' : 'bank', trim($_POST['bank'] ?? '') ?: null,
                    preg_replace('/[^0-9A-Za-z\- ]/', '', trim($_POST['no_rekening'] ?? '')) ?: null, trim($_POST['atas_nama'] ?? '') ?: null,
                    parse_num($_POST['saldo_awal'] ?? ''), $tg, (int)($_POST['urutan'] ?? 0), isset($_POST['aktif']) ? 1 : 0];
            if ($rid) q('UPDATE rekening SET nama=?, jenis=?, bank=?, no_rekening=?, atas_nama=?, saldo_awal=?, tgl_saldo_awal=?, urutan=?, aktif=? WHERE id=?', [...$par, $rid]);
            else q('INSERT INTO rekening (nama, jenis, bank, no_rekening, atas_nama, saldo_awal, tgl_saldo_awal, urutan, aktif) VALUES (?,?,?,?,?,?,?,?,?)', $par);
            log_act(($rid ? 'Ubah' : 'Tambah') . ' rekening ' . $nama, 'rekening', $rid ?: (int)db()->lastInsertId());
            flash('Rekening ' . $nama . ' tersimpan.');
        } elseif ($aksi === 'hapus') {
            $rid = (int)$_POST['id'];
            $pakai = (int)val('SELECT COUNT(*) FROM transaksi WHERE rekening_id = ?', [$rid]) + (int)val('SELECT COUNT(*) FROM kas_mutasi WHERE rekening_id = ? OR ke_rekening_id = ?', [$rid, $rid]);
            if ($pakai) throw new RuntimeException('Rekening sudah dipakai di ' . $pakai . ' transaksi; nonaktifkan saja.');
            q('DELETE FROM rekening WHERE id = ?', [$rid]); q('DELETE FROM saldo_bank WHERE rekening_id = ?', [$rid]);
            flash('Rekening dihapus.');
        } elseif ($aksi === 'default') {
            foreach (array_keys(REK_DEFAULT) as $k) set_pengaturan($k, (string)(int)($_POST[$k] ?? 0));
            log_act('Ubah rekening bawaan pembayaran');
            flash('Rekening bawaan tersimpan.');
        }
    } catch (RuntimeException $e) { flash($e->getMessage(), 'danger'); }
    redirect('rekening.php');
}
$list = daftar_rekening(false);
$edit = isset($_GET['id']) ? row('SELECT * FROM rekening WHERE id = ?', [(int)$_GET['id']]) : null;
$title = 'Rekening Kas & Bank';
require __DIR__ . '/inc/header.php';
?>
<div class="page-head d-flex flex-wrap justify-content-between align-items-end gap-3">
  <div><h1>Rekening Kas & Bank</h1><p>Daftar rekening bank dan kas tunai yang dipakai membayar pengeluaran. Saldo dihitung otomatis dari saldo awal, dana masuk, dan pengeluaran.</p></div>
  <a href="kas.php" class="btn btn-light"><i class="bi bi-arrow-left me-1"></i>Kas & Bank</a>
</div>
<div class="row g-3">
  <div class="col-lg-7">
    <div class="card mb-3"><div class="card-body">
      <?php if (!$list): ?><p class="text-body-secondary mb-0">Belum ada rekening. Tambahkan rekening bank operasional dan kas tunai Finance di samping.</p><?php endif; ?>
      <?php foreach ($list as $r): ?>
        <div class="d-flex justify-content-between align-items-start gap-3 py-2 border-bottom">
          <div><div class="fw-semibold"><i class="bi <?= $r['jenis'] === 'kas' ? 'bi-cash-stack' : 'bi-bank' ?> me-1"></i><?= e($r['nama']) ?><?= $r['aktif'] ? '' : ' <span class="status muted">nonaktif</span>' ?></div>
            <div class="sub"><?= e(trim(($r['bank'] ?? '') . ' ' . ($r['no_rekening'] ?? ''))) ?><?= $r['atas_nama'] ? ' · a.n. ' . e($r['atas_nama']) : '' ?> · saldo awal <?= rupiah($r['saldo_awal']) ?> per <?= tgl($r['tgl_saldo_awal']) ?></div></div>
          <div class="text-end"><div class="fw-semibold tnum"><?= rupiah(saldo_rekening($r, date('Y-m-d'))) ?></div><a href="rekening.php?id=<?= $r['id'] ?>" class="small">Ubah</a></div>
        </div>
      <?php endforeach; ?>
    </div></div>
    <?php if ($list): ?>
    <div class="card"><div class="card-body">
      <div class="card-title-row"><h2>Rekening bawaan</h2></div>
      <p class="sub">Terisi otomatis saat mencatat pembayaran, dan tetap bisa diganti per transaksi.</p>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="aksi" value="default">
        <div class="row g-2"><?php foreach (REK_DEFAULT as $k => $l): ?>
          <div class="col-md-6"><label class="form-label" for="<?= $k ?>"><?= e($l) ?></label><select id="<?= $k ?>" name="<?= $k ?>" class="form-select"><?= opsi_rekening(rek_default($k), '— tidak ada —') ?></select></div>
        <?php endforeach; ?></div>
        <button class="btn btn-primary mt-3">Simpan rekening bawaan</button>
      </form>
    </div></div>
    <?php endif; ?>
  </div>
  <div class="col-lg-5"><div class="card"><div class="card-body">
    <div class="card-title-row"><h2><?= $edit ? 'Ubah rekening' : 'Rekening baru' ?></h2><?php if ($edit): ?><a href="rekening.php" class="btn btn-sm btn-light">Batal</a><?php endif; ?></div>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="aksi" value="simpan"><input type="hidden" name="id" value="<?= (int)($edit['id'] ?? 0) ?>">
      <div class="row g-2">
        <div class="col-8"><label class="form-label" for="rn">Nama</label><input id="rn" name="nama" class="form-control" required value="<?= e($edit['nama'] ?? '') ?>" placeholder="mis. BSI Operasional / Kas Finance"></div>
        <div class="col-4"><label class="form-label" for="rj">Jenis</label><select id="rj" name="jenis" class="form-select"><option value="bank">Bank</option><option value="kas"<?= ($edit['jenis'] ?? '') === 'kas' ? ' selected' : '' ?>>Kas tunai</option></select></div>
        <div class="col-4"><label class="form-label" for="rb">Bank</label><input id="rb" name="bank" class="form-control" value="<?= e($edit['bank'] ?? '') ?>"></div>
        <div class="col-8"><label class="form-label" for="rr">No. rekening</label><input id="rr" name="no_rekening" class="form-control" inputmode="numeric" value="<?= e($edit['no_rekening'] ?? '') ?>"></div>
        <div class="col-12"><label class="form-label" for="ra">Atas nama</label><input id="ra" name="atas_nama" class="form-control" value="<?= e($edit['atas_nama'] ?? '') ?>"></div>
        <div class="col-6"><label class="form-label" for="rs">Saldo awal</label><input id="rs" name="saldo_awal" class="form-control num-in" inputmode="decimal" value="<?= e(isi_angka($edit['saldo_awal'] ?? 0)) ?>"></div>
        <div class="col-6"><label class="form-label" for="rt">Per tanggal</label><input id="rt" type="date" name="tgl_saldo_awal" class="form-control" required value="<?= e($edit['tgl_saldo_awal'] ?? date('Y-m-01')) ?>"></div>
        <div class="col-6"><label class="form-label" for="ru">Urutan</label><input id="ru" type="number" name="urutan" class="form-control" value="<?= (int)($edit['urutan'] ?? count($list) + 1) ?>"></div>
        <div class="col-6 d-flex align-items-end"><div class="form-check"><input class="form-check-input" type="checkbox" name="aktif" id="rak"<?= ($edit['aktif'] ?? 1) ? ' checked' : '' ?>><label class="form-check-label" for="rak">Aktif</label></div></div>
      </div>
      <p class="sub mt-2 mb-2">Saldo awal = saldo menurut rekening koran / hitungan kas fisik pada tanggal tersebut. Transaksi sebelum tanggal ini tidak mempengaruhi saldo.</p>
      <div class="d-flex gap-2"><button class="btn btn-primary">Simpan</button><?php if ($edit): ?><button class="btn btn-outline-danger ms-auto" name="aksi" value="hapus" data-confirm="Hapus rekening ini?">Hapus</button><?php endif; ?></div>
    </form>
  </div></div></div>
</div>
<?php require __DIR__ . '/inc/footer.php';
