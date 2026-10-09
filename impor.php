<?php
// Impor data pengeluaran lama dari Excel: file MASTER <BULAN>.xlsx apa adanya, atau template impor standar.
require_once __DIR__ . '/inc/auth.php';
require_once __DIR__ . '/inc/impor.php';
$me = require_login();

if (isset($_GET['template'])) {
    log_act('Unduh template impor', 'impor');
    imp_template_xlsx()->download('Template-Impor-' . APP_NAME . '.xlsx');
    exit;
}

$token = (string)($_GET['t'] ?? $_POST['t'] ?? '');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $aksi = $_POST['aksi'] ?? '';
    try {
        if ($aksi === 'baca') {
            $f = $_FILES['file'] ?? null;
            if (!$f || $f['error'] === UPLOAD_ERR_NO_FILE) throw new RuntimeException('Pilih file Excel terlebih dahulu.');
            if ($f['error'] !== UPLOAD_ERR_OK) throw new RuntimeException('Gagal mengunggah file (kode ' . (int)$f['error'] . '). Periksa ukuran file.');
            $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
            if ($ext === 'xls') throw new RuntimeException('Format .xls (Excel lama) belum didukung. Buka filenya di Excel lalu Simpan Sebagai → Excel Workbook (.xlsx).');
            if ($ext !== 'xlsx' || file_get_contents($f['tmp_name'], false, null, 0, 2) !== 'PK') throw new RuntimeException('File harus berformat Excel .xlsx.');
            if ($f['size'] > 20 * 1024 * 1024) throw new RuntimeException('Ukuran file melebihi 20 MB.');
            $paksa = bulan_valid($_POST['bulan_file'] ?? '') ? $_POST['bulan_file'] : null;
            $d = imp_baca_file($f['tmp_name'], basename($f['name']), $paksa);
            $t = imp_simpan_sementara($d);
            redirect('impor.php?t=' . $t);
        }
        if ($aksi === 'simpan') {
            $d = imp_ambil_sementara($token);
            if (!$d) throw new RuntimeException('Data pratinjau sudah kedaluwarsa. Unggah ulang filenya.');
            $akunBagian = [];
            foreach ($_POST['bagian'] ?? [] as $hex => $aid) $akunBagian[(string)hex2bin(preg_replace('/[^0-9a-f]/', '', (string)$hex))] = (int)$aid;
            $akunBaris = array_map('intval', $_POST['akun'] ?? []);
            $ikut = array_map(fn($v) => (bool)$v, $_POST['ikut'] ?? []);
            foreach ($_POST['siswa'] ?? [] as $bl => $n) if (bulan_valid($bl) && (int)$n > 0) $d['periode'][$bl]['siswa'] = (int)$n;
            // simpan pilihan di pratinjau agar tidak hilang bila ada yang perlu diperbaiki
            foreach ($d['baris'] as $i => &$b) {
                $b['akun_bagian'] = ($akunBagian[$b['kunci']] ?? 0) ?: null;
                $b['akun_baris'] = ($akunBaris[$i] ?? 0) ?: null;
                $b['ikut'] = !empty($ikut[$i]);
            }
            unset($b);
            imp_perbarui_sementara($token, $d);
            $h = imp_simpan($d, $akunBagian, $akunBaris, $ikut, !empty($_POST['ganti']), $me);
            imp_hapus_sementara($token);
            flash($h['n'] . ' pengeluaran ' . implode(', ', array_map('bulan_label', $h['bulan'])) . ' berhasil diimpor, total ' . rupiah($h['total']) . '.'
                . ($h['dihapus'] ? ' ' . $h['dihapus'] . ' baris hasil impor sebelumnya diganti.' : '')
                . ($h['verif'] === 'menunggu' ? ' Menunggu verifikasi Manager Keuangan.' : ''));
            redirect('impor.php');
        }
        if ($aksi === 'buang') { imp_hapus_sementara($token); redirect('impor.php'); }
        if ($aksi === 'batalkan') {
            $n = imp_batalkan((int)($_POST['batch'] ?? 0), $me);
            flash("Impor dibatalkan: $n pengeluaran dihapus.", 'warning');
            redirect('impor.php');
        }
    } catch (RuntimeException $e) {
        flash($e->getMessage(), 'danger');
        redirect('impor.php' . ($aksi === 'simpan' && $token ? '?t=' . $token : ''));
    }
}

$d = $token ? imp_ambil_sementara($token) : null;
if ($token && !$d) { flash('Data pratinjau sudah kedaluwarsa. Unggah ulang filenya.', 'warning'); redirect('impor.php'); }
$title = 'Impor Excel';
require __DIR__ . '/inc/header.php';

if (!$d):
    // ---------------- Halaman awal ----------------
    $batch = rows('SELECT b.*, u.nama oleh FROM impor_batch b LEFT JOIN users u ON u.id = b.dibuat_oleh ORDER BY b.id DESC LIMIT 50');
    $tahun = (int)date('Y');
    $keleng = [];
    foreach (rows("SELECT bulan, COUNT(*) n, SUM(biaya) t, SUM(sumber_ref LIKE 'imp:%') ni FROM transaksi WHERE bulan LIKE ? GROUP BY bulan", [$tahun . '-%']) as $r) $keleng[$r['bulan']] = $r;
?>
<div class="page-head"><h1>Impor Excel</h1><p>Masukkan data pengeluaran bulan-bulan sebelumnya dari Excel. Unggah file <b>MASTER &lt;BULAN&gt;.xlsx</b> apa adanya, atau isi <b>template impor</b>. Data dipratinjau dulu dan baru tersimpan setelah Anda menekan Simpan.</p></div>
<div class="row g-3">
  <div class="col-xl-7">
    <div class="card"><div class="card-body">
      <div class="card-title-row"><h2><i class="bi bi-file-earmark-arrow-up me-1"></i>Unggah file</h2></div>
      <form method="post" enctype="multipart/form-data" class="row g-3">
        <?= csrf_field() ?><input type="hidden" name="aksi" value="baca">
        <div class="col-md-7"><label class="form-label" for="f">File Excel (.xlsx)</label><input id="f" type="file" name="file" accept=".xlsx" class="form-control" required></div>
        <div class="col-md-5"><label class="form-label" for="bf">Bulan laporan</label>
          <select id="bf" name="bulan_file" class="form-select"><option value="">Otomatis dari isi file</option>
            <?php for ($m = 1; $m <= 12; $m++): $b = sprintf('%04d-%02d', $tahun, $m); ?><option value="<?= $b ?>"><?= bulan_label($b) ?></option><?php endfor; ?></select>
          <div class="form-text">Hanya untuk file MASTER. Template memakai kolom Bulan.</div></div>
        <div class="col-12"><button class="btn btn-primary"><i class="bi bi-search me-1"></i>Baca & pratinjau</button></div>
      </form>
      <hr>
      <div class="row g-3 small">
        <div class="col-md-6"><b><i class="bi bi-file-earmark-spreadsheet me-1"></i>File MASTER</b><p class="mb-0 text-body-secondary">Satu file per bulan. Sheet LM_DAPUR, LM_LAUNDRY, LM_OPERASIONAL, ATRIBUT, RAKER, MILAD dan sheet kegiatan lain dibaca per baris. Sheet MASTER dipakai untuk mencocokkan total. Sheet ASET dilewati.</p></div>
        <div class="col-md-6"><b><i class="bi bi-table me-1"></i>Template impor</b><p class="mb-1 text-body-secondary">Satu baris = satu pengeluaran, boleh banyak bulan dalam satu file. Cocok bila susunan file MASTER bulan tertentu berbeda.</p>
          <a class="btn btn-sm btn-light" href="impor.php?template=1"><i class="bi bi-download me-1"></i>Unduh template</a></div>
      </div>
    </div></div>
  </div>
  <div class="col-xl-5">
    <div class="card"><div class="card-body">
      <div class="card-title-row"><h2>Kelengkapan data <?= $tahun ?></h2></div>
      <table class="table table-sm align-middle mb-0"><tbody>
      <?php for ($m = 1; $m <= (int)date('n'); $m++): $b = sprintf('%04d-%02d', $tahun, $m); $k = $keleng[$b] ?? null; ?>
        <tr><td class="text-nowrap"><?= bulan_label($b) ?><?= bulan_tutup($b) ? ' <i class="bi bi-lock-fill text-body-secondary" title="Tutup buku"></i>' : '' ?></td>
          <td class="num-col"><?= $k ? (int)$k['n'] . ' baris' : '' ?></td>
          <td class="num-col fw-semibold"><?= $k ? rupiah($k['t']) : '' ?></td>
          <td class="text-end"><?= !$k ? '<span class="status warn">belum ada data</span>' : ((int)$k['ni'] ? '<span class="status ok">diimpor</span>' : '<span class="status muted">input sistem</span>') ?></td></tr>
      <?php endfor; ?>
      </tbody></table>
    </div></div>
  </div>
</div>

<div class="card mt-3"><div class="card-body">
  <div class="card-title-row"><h2>Riwayat impor</h2></div>
  <?php if (!$batch): ?><p class="text-body-secondary mb-0">Belum ada impor.</p><?php else: ?>
  <div class="table-responsive"><table class="table align-middle">
    <thead><tr><th>Waktu</th><th>File</th><th>Bulan</th><th class="num-col">Baris</th><th class="num-col">Total</th><th>Status</th><th></th></tr></thead>
    <tbody><?php foreach ($batch as $b): ?>
      <tr><td class="text-nowrap small"><?= tgl($b['created_at'], true) ?><div class="sub"><?= e($b['oleh']) ?></div></td>
        <td><?= e($b['nama_file']) ?><div class="sub"><?= $b['jenis'] === 'master' ? 'File MASTER' : 'Template impor' ?></div></td>
        <td class="small"><?= e(implode(', ', array_map('bulan_label', array_filter(explode(',', $b['bulan']))))) ?></td>
        <td class="num-col"><?= (int)$b['n'] ?></td><td class="num-col fw-semibold"><?= rupiah($b['total']) ?></td>
        <td><?= ['aktif' => '<span class="status ok">tersimpan</span>', 'batal' => '<span class="status muted">dibatalkan</span>', 'diganti' => '<span class="status muted">diganti impor baru</span>'][$b['status']] ?? e($b['status']) ?></td>
        <td class="text-end"><?php if ($b['status'] === 'aktif'): ?>
          <a class="btn btn-sm btn-light" href="transaksi.php?bulan=<?= e(explode(',', $b['bulan'])[0]) ?>">Lihat</a>
          <form method="post" class="d-inline" onsubmit="return confirm('Hapus <?= (int)$b['n'] ?> pengeluaran hasil impor ini?')"><?= csrf_field() ?><input type="hidden" name="aksi" value="batalkan"><input type="hidden" name="batch" value="<?= $b['id'] ?>"><button class="btn btn-sm btn-outline-danger">Batalkan</button></form>
        <?php endif; ?></td></tr>
    <?php endforeach; ?></tbody>
  </table></div>
  <?php endif; ?>
</div></div>
<?php
else:
    // ---------------- Pratinjau ----------------
    $akunAll = []; foreach (daftar_akun() as $a) $akunAll[(int)$a['id']] = $a;
    $opsi = opsi_akun(null, true);
    $sel = fn(?int $id, string $kosong) => '<option value="0">' . e($kosong) . '</option>' . ($id ? str_replace('value="' . $id . '" ', 'value="' . $id . '" selected ', $opsi) : $opsi);
    $bagian = [];
    foreach ($d['baris'] as $i => $b) {
        $k = $b['kunci'];
        $bagian[$k] ??= ['label' => $b['bagian'], 'sheet' => $b['sheet'], 'n' => 0, 't' => 0, 'akun' => $b['akun_bagian'], 'asal' => $b['asal_bagian']];
        $bagian[$k]['n']++; $bagian[$k]['t'] += $b['biaya'];
    }
    $perBulan = [];
    foreach ($d['baris'] as $b) if ($b['bulan']) { $perBulan[$b['bulan']]['n'] = ($perBulan[$b['bulan']]['n'] ?? 0) + 1; $perBulan[$b['bulan']]['t'] = ($perBulan[$b['bulan']]['t'] ?? 0) + $b['biaya']; }
    ksort($perBulan);
    $ada = []; $adaImpor = false; $adaTutup = false;
    foreach (array_keys($perBulan) as $bl) { $ada[$bl] = imp_data_bulan($bl); $adaImpor = $adaImpor || $ada[$bl]['ni']; $adaTutup = $adaTutup || $ada[$bl]['tutup']; }
    $nGalat = count(array_filter($d['baris'], fn($b) => !empty($b['galat'])));
    $nBelum = count(array_filter($d['baris'], fn($b) => !$b['akun_baris'] && !$b['akun_bagian']));
    // total per pos menurut akun hasil tebakan (untuk dicocokkan dengan sheet MASTER)
    $perPos = [];
    foreach ($d['baris'] as $b) { $aid = $b['akun_baris'] ?: $b['akun_bagian']; if ($aid && isset($akunAll[$aid])) $perPos[(int)$akunAll[$aid]['pos_id']] = ($perPos[(int)$akunAll[$aid]['pos_id']] ?? 0) + $b['biaya']; }
    $posNama = array_column(daftar_pos(), 'nama', 'id');
    $sheetPendek = fn($s) => trim(preg_replace('/\s+(ARROYYAN|HYR).*$/i', '', $s)) ?: $s;
?>
<div class="page-head d-flex flex-wrap justify-content-between gap-2 align-items-end">
  <div><h1>Pratinjau impor</h1><p><b><?= e($d['file']) ?></b> · <?= $d['jenis'] === 'master' ? 'file MASTER' : 'template impor' ?> · <?= count($d['baris']) ?> baris · <?= e(implode(', ', array_map('bulan_label', array_keys($perBulan)))) ?>. Belum ada yang tersimpan.</p></div>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="aksi" value="buang"><input type="hidden" name="t" value="<?= e($token) ?>"><button class="btn btn-light"><i class="bi bi-x-lg me-1"></i>Batal, unggah file lain</button></form>
</div>
<?php foreach ($d['info'] as $i): ?><div class="alert alert-info py-2 small"><i class="bi bi-info-circle me-1"></i><?= e($i) ?></div><?php endforeach; ?>

<div class="row g-3 mb-3">
<?php foreach ($perBulan as $bl => $x): $a = $ada[$bl]; ?>
  <div class="col-md-6 col-xl-4"><div class="card h-100"><div class="card-body">
    <div class="d-flex justify-content-between"><b><?= bulan_label($bl) ?></b><span class="fw-semibold tnum"><?= rupiah($x['t']) ?></span></div>
    <div class="sub mb-2"><?= $x['n'] ?> baris dari file<?= !empty($d['periode'][$bl]['siswa']) ? ' · ' . (int)$d['periode'][$bl]['siswa'] . ' siswa' : '' ?></div>
    <?php if ($a['tutup']): ?><div class="text-danger small"><i class="bi bi-lock-fill me-1"></i>Bulan ini sudah tutup buku. Minta Superadmin membuka kembali bila memang perlu diimpor.</div>
    <?php else: ?>
      <?php if ($a['n']): ?><div class="small text-warning-emphasis"><i class="bi bi-exclamation-triangle me-1"></i>Sudah ada <?= $a['n'] ?> pengeluaran (<?= rupiah($a['t']) ?>) yang dicatat di sistem<?= $a['nsk'] ? ', ' . $a['nsk'] . ' di antaranya dari SIKENDALI' : '' ?>. Impor akan <b>menambah</b>; pastikan tidak tercatat dua kali.</div><?php endif; ?>
      <?php if ($a['ni']): ?><div class="small mt-1"><i class="bi bi-arrow-repeat me-1"></i><?= $a['ni'] ?> baris hasil impor sebelumnya (<?= rupiah($a['ti']) ?>).</div><?php endif; ?>
      <?php if (!$a['n'] && !$a['ni']): ?><div class="small text-success"><i class="bi bi-check2 me-1"></i>Belum ada data bulan ini.</div><?php endif; ?>
    <?php endif; ?>
  </div></div></div>
<?php endforeach; ?>
</div>

<?php if ($d['cek'] || $d['ringkasan']): ?>
<div class="card mb-3"><div class="card-body">
  <div class="card-title-row"><h2>Cek total</h2><span class="sub">Jumlah baris yang terbaca dibandingkan dengan angka total di file</span></div>
  <div class="table-responsive"><table class="table table-sm align-middle">
    <thead><tr><th>Sheet / blok</th><th class="num-col">Baris</th><th class="num-col">Jumlah baris terbaca</th><th class="num-col">Total tertulis di file</th><th class="num-col">Selisih</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($d['cek'] as $c): $sl = $c['grand'] === null ? null : $c['total'] - $c['grand']; ?>
      <tr><td><?= e($c['sheet']) ?></td><td class="num-col"><?= $c['n'] ?></td><td class="num-col"><?= rupiah($c['total']) ?></td>
        <td class="num-col"><?= $c['grand'] === null ? '<span class="sub">tidak ada GRANDTOTAL</span>' : rupiah($c['grand']) ?></td>
        <td class="num-col"><?= $sl === null ? '' : rupiah($sl) ?></td>
        <td><?= $sl === null ? '' : (abs($sl) < 1 ? '<span class="status ok">cocok</span>' : '<span class="status warn">periksa</span>') ?></td></tr>
    <?php endforeach; ?>
    <?php foreach ($d['ringkasan'] as $r): $hit = $r['pos_id'] ? ($perPos[$r['pos_id']] ?? 0) : array_sum($perPos); $sl = $hit - $r['total']; ?>
      <tr class="<?= $r['pos_id'] ? '' : 'fw-semibold' ?>"><td>Sheet MASTER · <?= e($r['judul']) ?><?= $r['pos_id'] ? '<div class="sub">dibandingkan dengan pos ' . e($posNama[$r['pos_id']] ?? '?') . '</div>' : '' ?></td><td></td>
        <td class="num-col"><?= rupiah($hit) ?></td><td class="num-col"><?= rupiah($r['total']) ?></td><td class="num-col"><?= rupiah($sl) ?></td>
        <td><?= abs($sl) < 1 ? '<span class="status ok">cocok</span>' : '<span class="status warn">periksa</span>' ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <p class="sub mb-0">Selisih biasanya karena rumus subtotal/GRANDTOTAL di Excel tidak mencakup semua baris, atau ada baris yang tercatat di dua tempat. Periksa baris di bawah, lalu hilangkan centang "ikut" untuk baris yang tidak perlu diimpor.</p>
</div></div>
<?php endif; ?>

<form method="post">
<?= csrf_field() ?><input type="hidden" name="aksi" value="simpan"><input type="hidden" name="t" value="<?= e($token) ?>">
<div class="card mb-3"><div class="card-body">
  <div class="card-title-row"><h2>Bagian di Excel → akun <?= e(APP_NAME) ?></h2><span class="sub">Pilihan ini diingat untuk impor bulan berikutnya</span></div>
  <div class="table-responsive"><table class="table table-sm align-middle">
    <thead><tr><th>Bagian di file</th><th class="num-col">Baris</th><th class="num-col">Total</th><th style="min-width:300px">Masuk ke akun</th></tr></thead>
    <tbody><?php foreach ($bagian as $k => $g): ?>
      <tr class="<?= $g['akun'] ? '' : 'table-warning' ?>"><td><span class="sub"><?= e($sheetPendek($g['sheet'])) ?></span><div><?= e($g['label']) ?></div></td><td class="num-col"><?= $g['n'] ?></td><td class="num-col"><?= rupiah($g['t']) ?></td>
        <td><select name="bagian[<?= bin2hex($k) ?>]" class="form-select form-select-sm" aria-label="Akun untuk <?= e($g['label']) ?>"><?= $sel($g['akun'], '— pilih akun —') ?></select>
          <?php if ($g['asal'] === 'tebakan'): ?><div class="sub">ditebak dari judul; periksa</div><?php elseif ($g['asal'] === 'tersimpan'): ?><div class="sub">sesuai impor sebelumnya</div><?php endif; ?></td></tr>
    <?php endforeach; ?></tbody>
  </table></div>
</div></div>

<div class="card mb-3"><div class="card-body">
  <div class="card-title-row"><h2>Rincian baris</h2><span class="sub">Akun per baris hanya diisi bila berbeda dari bagiannya</span></div>
  <?php if ($nGalat): ?><div class="alert alert-danger py-2 small"><?= $nGalat ?> baris tidak lengkap (lihat tanda merah). Perbaiki di file lalu unggah ulang, atau hilangkan centangnya.</div><?php endif; ?>
  <?php $cur = null; foreach ($d['baris'] as $i => $b):
      if ($cur !== $b['sheet']): if ($cur !== null) echo '</tbody></table></div></details>'; $cur = $b['sheet']; $ns = count(array_filter($d['baris'], fn($x) => $x['sheet'] === $cur)); ?>
      <details class="mb-2" <?= count($d['baris']) <= 60 ? 'open' : '' ?>><summary class="fw-semibold py-1"><?= e($cur) ?> <span class="sub">· <?= $ns ?> baris</span></summary>
      <div class="table-responsive"><table class="table table-sm align-middle mb-2">
        <thead><tr><th style="width:44px">Ikut</th><th>Baris</th><th>Tanggal</th><th>Uraian</th><th class="num-col">Biaya</th><th style="min-width:260px">Akun</th></tr></thead><tbody>
  <?php endif; ?>
      <tr class="<?= !empty($b['galat']) ? 'table-danger' : '' ?>">
        <td><input type="checkbox" class="form-check-input" name="ikut[<?= $i ?>]" value="1" <?= ($b['ikut'] ?? empty($b['galat'])) ? 'checked' : '' ?> aria-label="Ikut impor"></td>
        <td class="sub"><?= (int)$b['row'] ?></td>
        <td class="text-nowrap small"><?= $b['tanggal'] ? tgl_pendek($b['tanggal']) : '<span class="sub">–</span>' ?><?= $d['jenis'] === 'template' && $b['bulan'] ? '<div class="sub">' . bulan_label($b['bulan']) . '</div>' : '' ?></td>
        <td style="min-width:240px"><?= e($b['uraian']) ?>
          <div class="sub"><?= e(implode(' · ', array_filter([$b['sub'], $b['qty'] ? angka($b['qty']) . ' ' . $b['satuan'] . ($b['harga'] ? ' × ' . angka($b['harga']) : '') . ((float)$b['persen'] != 100 ? ' × ' . persen($b['persen'], 0) : '') : null, $b['vendor'], $b['pic'] ? 'oleh ' . $b['pic'] : null, $b['ket']]))) ?></div>
          <?php if (!empty($b['galat'])): ?><div class="small text-danger"><?= e($b['galat']) ?></div><?php endif; ?></td>
        <td class="num-col fw-semibold"><?= rupiah($b['biaya']) ?></td>
        <td><select name="akun[<?= $i ?>]" class="form-select form-select-sm" aria-label="Akun baris <?= (int)$b['row'] ?>"><?= $sel($b['akun_baris'], '↑ ikut bagian') ?></select></td>
      </tr>
  <?php endforeach; if ($cur !== null) echo '</tbody></table></div></details>'; ?>
</div></div>

<div class="card"><div class="card-body">
  <div class="row g-3 align-items-end">
    <?php foreach ($perBulan as $bl => $x): ?>
      <div class="col-sm-6 col-lg-3"><label class="form-label" for="s<?= $bl ?>">Jumlah siswa <?= bulan_label($bl) ?></label><input id="s<?= $bl ?>" name="siswa[<?= $bl ?>]" type="number" min="0" class="form-control" value="<?= (int)($d['periode'][$bl]['siswa'] ?? 0) ?: '' ?>" placeholder="opsional"></div>
    <?php endforeach; ?>
    <div class="col-12">
      <?php if ($adaImpor): ?><div class="form-check mb-2"><input class="form-check-input" type="checkbox" name="ganti" value="1" id="gt" checked><label class="form-check-label" for="gt">Ganti hasil impor sebelumnya untuk bulan yang sama (data yang dicatat langsung di sistem tidak ikut terhapus)</label></div><?php endif; ?>
      <?php if ($nBelum): ?><p class="small text-warning-emphasis mb-2"><i class="bi bi-exclamation-triangle me-1"></i><?= $nBelum ?> baris belum punya akun. Pilih akunnya pada tabel bagian di atas.</p><?php endif; ?>
      <?php if ($adaTutup): ?><div class="lock-note"><i class="bi bi-lock-fill"></i>Ada bulan yang sudah tutup buku; impor tidak bisa disimpan.</div>
      <?php else: ?><button class="btn btn-primary"><i class="bi bi-cloud-arrow-up me-1"></i>Simpan ke <?= e(APP_NAME) ?></button>
        <span class="sub ms-2"><?= status_verif_baru() === 'menunggu' ? 'Hasil impor akan menunggu verifikasi Manager Keuangan.' : 'Hasil impor bisa dibatalkan selama bulannya belum tutup buku.' ?></span><?php endif; ?>
    </div>
  </div>
</div></div>
</form>
<?php endif; ?>
<?php require __DIR__ . '/inc/footer.php';
