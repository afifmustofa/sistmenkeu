<?php
// Aturan pembagian tagihan bersama (mis. Gas Dapur 60% – Laundry 40%)
require_once __DIR__ . '/inc/auth.php';
$me = require_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $tid = (int)($_POST['id'] ?? 0);
    try {
        if (($_POST['aksi'] ?? '') === 'hapus') {
            q('DELETE FROM template_alokasi_item WHERE template_id = ?', [$tid]); q('DELETE FROM template_alokasi WHERE id = ?', [$tid]);
            flash('Aturan dihapus.');
        } else {
            $nama = trim($_POST['nama'] ?? '');
            if ($nama === '') throw new RuntimeException('Isi nama aturan.');
            $it = [];
            foreach ($_POST['akun'] ?? [] as $i => $aid) { $p = parse_num($_POST['persen'][$i] ?? ''); if ((int)$aid && $p > 0) $it[] = [(int)$aid, $p]; }
            if (!$it) throw new RuntimeException('Isi minimal satu akun dan persennya.');
            if (array_sum(array_column($it, 1)) > 100.0001) throw new RuntimeException('Jumlah persen melebihi 100%.');
            if ($tid) q('UPDATE template_alokasi SET nama = ? WHERE id = ?', [mb_substr($nama, 0, 150), $tid]);
            else { q('INSERT INTO template_alokasi (nama) VALUES (?)', [mb_substr($nama, 0, 150)]); $tid = (int)db()->lastInsertId(); }
            q('DELETE FROM template_alokasi_item WHERE template_id = ?', [$tid]);
            foreach ($it as [$a, $p]) q('INSERT INTO template_alokasi_item (template_id, akun_id, persen) VALUES (?,?,?)', [$tid, $a, $p]);
            log_act('Simpan aturan pembagian ' . $nama, 'template', $tid);
            flash('Aturan ' . $nama . ' tersimpan.');
        }
    } catch (RuntimeException $e) { flash($e->getMessage(), 'danger'); }
    redirect('template.php');
}

$list = rows('SELECT * FROM template_alokasi ORDER BY nama');
$items = []; foreach (rows('SELECT i.*, a.nama akun, p.nama pos FROM template_alokasi_item i JOIN akun a ON a.id = i.akun_id JOIN pos p ON p.id = a.pos_id ORDER BY i.id') as $i) $items[(int)$i['template_id']][] = $i;
$edit = isset($_GET['id']) ? row('SELECT * FROM template_alokasi WHERE id = ?', [(int)$_GET['id']]) : null;
$eItems = $edit ? array_map(fn($i) => [(int)$i['akun_id'], (float)$i['persen']], $items[(int)$edit['id']] ?? []) : [];
while (count($eItems) < 2) $eItems[] = [0, 0];

$title = 'Aturan Pembagian';
require __DIR__ . '/inc/header.php';
?>
<div class="page-head"><h1>Aturan Pembagian Tagihan</h1><p>Dipakai saat input tagihan bersama agar persen pembagian tidak perlu diketik ulang setiap bulan.</p></div>
<div class="row g-3">
  <div class="col-lg-7"><div class="card"><div class="card-body">
    <?php if (!$list): ?><p class="text-body-secondary mb-0">Belum ada aturan.</p><?php endif; ?>
    <?php foreach ($list as $t): ?>
      <div class="d-flex justify-content-between align-items-start py-2 border-bottom">
        <div><div class="fw-semibold"><?= e($t['nama']) ?></div><?php foreach ($items[(int)$t['id']] ?? [] as $i): ?><div class="small"><span class="chip"><?= angka($i['persen']) ?>%</span> <?= e($i['pos']) ?> · <?= e($i['akun']) ?></div><?php endforeach; ?></div>
        <a href="template.php?id=<?= $t['id'] ?>" class="btn btn-sm btn-light">Ubah</a>
      </div>
    <?php endforeach; ?>
  </div></div></div>
  <div class="col-lg-5"><div class="card"><div class="card-body">
    <div class="card-title-row"><h2><?= $edit ? 'Ubah aturan' : 'Aturan baru' ?></h2><?php if ($edit): ?><a href="template.php" class="btn btn-sm btn-light">Batal</a><?php endif; ?></div>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)($edit['id'] ?? 0) ?>">
      <div class="mb-2"><label class="form-label">Nama aturan</label><input name="nama" class="form-control" required value="<?= e($edit['nama'] ?? '') ?>" placeholder="Air PAM Dapur 50% – Laundry 50%"></div>
      <table class="table table-sm form-grid-rows" id="tbl-tpl"><thead><tr><th>Akun</th><th style="width:90px">%</th><th></th></tr></thead><tbody>
        <?php foreach ($eItems as [$a, $p]): ?><tr><td><select name="akun[]" class="form-select"><option value="">— pilih —</option><?= opsi_akun($a ?: null) ?></select></td><td><input name="persen[]" class="form-control num-in" value="<?= $p ? e(angka($p)) : '' ?>"></td><td><button type="button" class="btn btn-sm btn-light del-row"><i class="bi bi-x-lg"></i></button></td></tr><?php endforeach; ?>
      </tbody></table>
      <button type="button" class="btn btn-sm btn-light mb-3" data-add-row="tbl-tpl"><i class="bi bi-plus-lg me-1"></i>Tambah akun</button>
      <div class="d-flex gap-2"><button class="btn btn-primary">Simpan</button><?php if ($edit): ?><button class="btn btn-outline-danger ms-auto" name="aksi" value="hapus" data-confirm="Hapus aturan ini?">Hapus</button><?php endif; ?></div>
    </form>
  </div></div></div>
</div>
<?php require __DIR__ . '/inc/footer.php';
