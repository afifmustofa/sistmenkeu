<?php
// Master pos laporan & akun biaya (struktur sheet MASTER). Kegiatan baru (mis. Milad, Raker) ditambah di sini.
require_once __DIR__ . '/inc/auth.php';
require_once __DIR__ . '/inc/rab.php';
$me = require_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $aksi = $_POST['aksi'] ?? '';
    try {
        if ($aksi === 'pos') {
            $pid = (int)($_POST['id'] ?? 0);
            $kode = strtoupper(preg_replace('/[^A-Za-z0-9_-]/', '', $_POST['kode'] ?? ''));
            $nama = trim($_POST['nama'] ?? '');
            $jenis = isset(JENIS_POS[$_POST['jenis'] ?? '']) ? $_POST['jenis'] : 'rutin';
            $ps = in_array($_POST['per_siswa'] ?? '', ['hari', 'bulan'], true) ? $_POST['per_siswa'] : null;
            if ($kode === '' || $nama === '') throw new RuntimeException('Isi kode dan nama pos.');
            if (val('SELECT id FROM pos WHERE kode = ? AND id <> ?', [$kode, $pid])) throw new RuntimeException("Kode $kode sudah dipakai.");
            $par = [$kode, mb_substr($nama, 0, 150), $jenis, $ps, (int)($_POST['urutan'] ?? 0), isset($_POST['aktif']) ? 1 : 0, trim($_POST['catatan'] ?? '') ?: null];
            if ($pid) { q('UPDATE pos SET kode=?, nama=?, jenis=?, per_siswa=?, urutan=?, aktif=?, catatan=? WHERE id=?', [...$par, $pid]); }
            else {
                q('INSERT INTO pos (kode, nama, jenis, per_siswa, urutan, aktif, catatan) VALUES (?,?,?,?,?,?,?)', $par);
                $pid = (int)db()->lastInsertId();
                // akun pertama otomatis agar pos baru langsung bisa dipakai
                $akunAwal = trim($_POST['akun_awal'] ?? '');
                if ($akunAwal !== '') q('INSERT INTO akun (pos_id, nama, urutan) VALUES (?,?,1)', [$pid, mb_substr($akunAwal, 0, 150)]);
            }
            log_act('Simpan pos ' . $nama, 'pos', $pid);
            flash('Pos ' . $nama . ' tersimpan.');
            // RAB (opsional): file Excel rencana anggaran untuk pos ini
            $fr = $_FILES['rab'] ?? null;
            if ($fr && $fr['error'] !== UPLOAD_ERR_NO_FILE) {
                try {
                    $h = rab_simpan($pid, $fr, (int)$me['id']);
                    flash('RAB ' . $nama . ': ' . $h['n'] . ' item, total ' . rupiah($h['total']) . '. Periksa daftar itemnya di halaman ini.');
                    redirect('rab.php?pos=' . $pid);
                } catch (RuntimeException $e) { flash('Pos tersimpan, tetapi file RAB belum bisa dibaca: ' . $e->getMessage() . ' Unggah ulang lewat menu RAB & Realisasi.', 'warning'); }
            }
        } elseif ($aksi === 'akun') {
            $aid = (int)($_POST['id'] ?? 0); $pid = (int)($_POST['pos_id'] ?? 0); $nama = trim($_POST['nama'] ?? '');
            if (!val('SELECT id FROM pos WHERE id = ?', [$pid])) throw new RuntimeException('Pilih pos.');
            if ($nama === '') throw new RuntimeException('Isi nama akun.');
            $par = [$pid, trim($_POST['grup'] ?? '') ?: null, mb_substr($nama, 0, 150), (int)($_POST['urutan'] ?? 0), isset($_POST['aktif']) ? 1 : 0];
            if ($aid) {
                q('UPDATE akun SET pos_id=?, grup=?, nama=?, urutan=?, aktif=? WHERE id=?', [...$par, $aid]);
                // akun pindah pos: transaksinya ikut, kecuali bulan yang sudah tutup buku (angkanya terkunci)
                q("UPDATE transaksi SET pos_id = ? WHERE akun_id = ? AND bulan NOT IN (SELECT bulan FROM periode WHERE status = 'tutup')", [$pid, $aid]);
            } else { q('INSERT INTO akun (pos_id, grup, nama, urutan, aktif) VALUES (?,?,?,?,?)', $par); $aid = (int)db()->lastInsertId(); }
            log_act('Simpan akun ' . $nama, 'akun', $aid);
            flash('Akun ' . $nama . ' tersimpan.');
        } elseif ($aksi === 'hapus_akun') {
            $aid = (int)$_POST['id'];
            if (val('SELECT COUNT(*) FROM transaksi WHERE akun_id = ?', [$aid])) throw new RuntimeException('Akun sudah punya transaksi, tidak bisa dihapus. Nonaktifkan saja agar tidak muncul di pilihan.');
            q('DELETE FROM anggaran WHERE akun_id = ?', [$aid]); q('DELETE FROM template_alokasi_item WHERE akun_id = ?', [$aid]); q('DELETE FROM akun WHERE id = ?', [$aid]);
            flash('Akun dihapus.');
        } elseif ($aksi === 'hapus_pos') {
            $pid = (int)$_POST['id'];
            if (val('SELECT COUNT(*) FROM transaksi WHERE pos_id = ?', [$pid])) throw new RuntimeException('Pos sudah punya transaksi, tidak bisa dihapus. Nonaktifkan saja.');
            q('DELETE FROM anggaran WHERE akun_id IN (SELECT id FROM akun WHERE pos_id = ?)', [$pid]);
            q('DELETE FROM akun WHERE pos_id = ?', [$pid]); q('DELETE FROM pos WHERE id = ?', [$pid]);
            flash('Pos dihapus.');
        }
    } catch (RuntimeException $e) { flash($e->getMessage(), 'danger'); }
    redirect('pos.php');
}

$posList = daftar_pos();
$rabBy = []; foreach (rab_ringkasan() as $r) $rabBy[(int)$r['pos_id']] = $r;
$akunBy = []; foreach (rows('SELECT a.*, (SELECT COUNT(*) FROM transaksi t WHERE t.akun_id = a.id) n FROM akun a ORDER BY urutan, id') as $a) $akunBy[(int)$a['pos_id']][] = $a;
$ePos = isset($_GET['pos']) ? (row('SELECT * FROM pos WHERE id = ?', [(int)$_GET['pos']]) ?: null) : null;
$eAkun = isset($_GET['akun']) ? (row('SELECT * FROM akun WHERE id = ?', [(int)$_GET['akun']]) ?: null) : null;
$grupList = array_column(rows('SELECT DISTINCT grup FROM akun WHERE grup IS NOT NULL ORDER BY grup'), 'grup');

$title = 'Pos & Akun Biaya';
require __DIR__ . '/inc/header.php';
?>
<div class="page-head"><h1>Pos & Akun Biaya</h1><p>Struktur laporan bulanan: setiap pos (blok di rekap) berisi akun biaya. Tambahkan pos <b>kegiatan</b> untuk acara seperti Milad atau Raker.</p></div>
<div class="row g-3">
  <div class="col-lg-7">
    <?php foreach ($posList as $p): ?>
    <div class="card mb-3"><div class="card-body">
      <div class="card-title-row">
        <div><h2 class="d-inline"><?= e($p['nama']) ?></h2> <span class="chip"><?= e($p['kode']) ?></span> <span class="chip"><?= e(JENIS_POS[$p['jenis']] ?? $p['jenis']) ?></span><?= $p['per_siswa'] ? ' <span class="chip">' . e(PER_SISWA[$p['per_siswa']]) . '</span>' : '' ?><?= $p['aktif'] ? '' : ' <span class="status muted">nonaktif</span>' ?><?php if ($rb = $rabBy[(int)$p['id']] ?? null): ?> <a class="chip" href="rab.php?pos=<?= $p['id'] ?>" title="RAB & realisasi"><i class="bi bi-clipboard-data"></i>RAB <?= rupiah_ringkas($rb['total']) ?> · terpakai <?= persen((float)$rb['total'] ? $rb['realisasi'] / $rb['total'] * 100 : 0, 0) ?></a><?php endif; ?></div>
        <div class="d-flex gap-1 flex-shrink-0 text-nowrap"><a class="btn btn-sm btn-light" href="pos.php?pos=<?= $p['id'] ?>#form-pos">Ubah</a><a class="btn btn-sm btn-light text-nowrap" href="pos.php?akun=0&pos_id=<?= $p['id'] ?>#form-akun"><i class="bi bi-plus-lg"></i> Akun</a></div>
      </div>
      <table class="table table-sm align-middle mb-0">
        <tbody>
        <?php $g = false; foreach ($akunBy[(int)$p['id']] ?? [] as $a): if ($a['grup'] && $a['grup'] !== $g): ?><tr><td colspan="3" class="fw-semibold small text-body-secondary pt-2"><?= e($a['grup']) ?></td></tr><?php endif; $g = $a['grup']; ?>
          <tr class="<?= $a['aktif'] ? '' : 'text-body-secondary' ?>"><td class="<?= $a['grup'] ? 'ps-4' : '' ?>"><?= e($a['nama']) ?><?= $a['aktif'] ? '' : ' <span class="status muted">nonaktif</span>' ?></td><td class="sub text-end"><?= $a['n'] ? $a['n'] . ' transaksi' : '' ?></td><td class="text-end" style="width:60px"><a class="btn btn-sm btn-light" href="pos.php?akun=<?= $a['id'] ?>#form-akun">Ubah</a></td></tr>
        <?php endforeach; if (empty($akunBy[(int)$p['id']])): ?><tr><td class="text-body-secondary small">Belum ada akun.</td></tr><?php endif; ?>
        </tbody>
      </table>
    </div></div>
    <?php endforeach; ?>
  </div>
  <div class="col-lg-5">
    <div class="card mb-3" id="form-pos" style="position:sticky;top:12px"><div class="card-body">
      <div class="card-title-row"><h2><?= $ePos ? 'Ubah pos' : 'Pos baru' ?></h2><?php if ($ePos): ?><a href="pos.php" class="btn btn-sm btn-light">Batal</a><?php endif; ?></div>
      <form method="post" enctype="multipart/form-data"><?= csrf_field() ?><input type="hidden" name="aksi" value="pos"><input type="hidden" name="id" value="<?= (int)($ePos['id'] ?? 0) ?>">
        <div class="row g-2">
          <div class="col-4"><label class="form-label">Kode</label><input name="kode" class="form-control" required maxlength="20" value="<?= e($ePos['kode'] ?? '') ?>" placeholder="MILAD26"></div>
          <div class="col-8"><label class="form-label">Nama pos</label><input name="nama" class="form-control" required value="<?= e($ePos['nama'] ?? '') ?>" placeholder="Kegiatan Milad 2026"></div>
          <div class="col-6"><label class="form-label">Jenis</label><select name="jenis" class="form-select"><?php foreach (JENIS_POS as $k => $l): ?><option value="<?= $k ?>"<?= ($ePos['jenis'] ?? 'kegiatan') === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
          <div class="col-6"><label class="form-label">Biaya per siswa</label><select name="per_siswa" class="form-select"><?php foreach (PER_SISWA as $k => $l): ?><option value="<?= $k ?>"<?= ($ePos['per_siswa'] ?? '') === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
          <div class="col-6"><label class="form-label">Urutan di rekap</label><input type="number" name="urutan" class="form-control" value="<?= (int)($ePos['urutan'] ?? (count($posList) + 1)) ?>"></div>
          <div class="col-6 d-flex align-items-end"><div class="form-check"><input class="form-check-input" type="checkbox" name="aktif" id="pa"<?= ($ePos['aktif'] ?? 1) ? ' checked' : '' ?>><label class="form-check-label" for="pa">Aktif</label></div></div>
          <?php if (!$ePos): ?><div class="col-12"><label class="form-label">Akun pertama (opsional)</label><input name="akun_awal" class="form-control" placeholder="mis. Biaya Kegiatan"></div><?php endif; ?>
          <div class="col-12"><label class="form-label">Catatan</label><input name="catatan" class="form-control" value="<?= e($ePos['catatan'] ?? '') ?>"></div>
          <div class="col-12"><label class="form-label">File RAB (Excel, opsional)<?= $ePos && isset($rabBy[(int)$ePos['id']]) ? ' — ganti RAB' : '' ?></label><input type="file" name="rab" class="form-control" accept=".xlsx">
            <div class="form-text">Hanya untuk pos yang punya rencana anggaran, mis. kegiatan atau proyek. Realisasinya dipantau di menu <a href="rab.php">RAB & Realisasi</a>. <a href="rab.php?template=1">Template RAB</a></div></div>
        </div>
        <p class="sub mt-2 mb-2">Pos <b>rutin</b> selalu tampil di rekap. Pos <b>kegiatan</b> hanya tampil di bulan yang ada pengeluarannya.</p>
        <div class="d-flex gap-2"><button class="btn btn-primary">Simpan pos</button>
          <?php if ($ePos): ?><button class="btn btn-outline-danger ms-auto" name="aksi" value="hapus_pos" data-confirm="Hapus pos ini beserta akunnya? (hanya bisa bila belum ada transaksi)">Hapus</button><?php endif; ?></div>
      </form>
    </div></div>

    <div class="card" id="form-akun"><div class="card-body">
      <div class="card-title-row"><h2><?= $eAkun ? 'Ubah akun' : 'Akun baru' ?></h2><?php if ($eAkun): ?><a href="pos.php" class="btn btn-sm btn-light">Batal</a><?php endif; ?></div>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="aksi" value="akun"><input type="hidden" name="id" value="<?= (int)($eAkun['id'] ?? 0) ?>">
        <div class="row g-2">
          <div class="col-12"><label class="form-label">Pos</label><select name="pos_id" class="form-select" required><?php $pp = (int)($eAkun['pos_id'] ?? ($_GET['pos_id'] ?? 0)); foreach ($posList as $p): ?><option value="<?= $p['id'] ?>"<?= $pp === (int)$p['id'] ? ' selected' : '' ?>><?= e($p['nama']) ?></option><?php endforeach; ?></select></div>
          <div class="col-12"><label class="form-label">Kelompok (opsional)</label><input name="grup" class="form-control" list="dl-grup" value="<?= e($eAkun['grup'] ?? '') ?>" placeholder="mis. Biaya Tagihan"></div>
          <div class="col-8"><label class="form-label">Nama akun</label><input name="nama" class="form-control" required value="<?= e($eAkun['nama'] ?? '') ?>"></div>
          <div class="col-4"><label class="form-label">Urutan</label><input type="number" name="urutan" class="form-control" value="<?= (int)($eAkun['urutan'] ?? 99) ?>"></div>
          <div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" name="aktif" id="aa"<?= ($eAkun['aktif'] ?? 1) ? ' checked' : '' ?>><label class="form-check-label" for="aa">Aktif (muncul di pilihan input)</label></div></div>
        </div>
        <div class="d-flex gap-2 mt-2"><button class="btn btn-primary">Simpan akun</button>
          <?php if ($eAkun): ?><button class="btn btn-outline-danger ms-auto" name="aksi" value="hapus_akun" data-confirm="Hapus akun ini?">Hapus</button><?php endif; ?></div>
      </form>
    </div></div>
  </div>
</div>
<datalist id="dl-grup"><?php foreach ($grupList as $g): ?><option value="<?= e($g) ?>"><?php endforeach; ?></datalist>
<?php require __DIR__ . '/inc/footer.php';
