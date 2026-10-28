<?php
// Anggaran per akun per bulan, dibandingkan langsung dengan realisasi.
require_once __DIR__ . '/inc/auth.php';
$me = require_login();
$bulan = bulan_aktif();
$lalu = bulan_geser($bulan, -1);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $aksi = $_POST['aksi'] ?? 'simpan';
    db()->beginTransaction();
    try {
    if ($aksi === 'salin' || $aksi === 'dari_realisasi') {
        $src = $aksi === 'salin' ? anggaran_per_akun($lalu) : total_per_akun($lalu);
        foreach ($src as $aid => $v) q('INSERT INTO anggaran (bulan, akun_id, nominal) VALUES (?,?,?) ON DUPLICATE KEY UPDATE nominal = VALUES(nominal)', [$bulan, $aid, round($v)]);
        $msg = count($src) . ' anggaran diisi dari ' . ($aksi === 'salin' ? 'anggaran' : 'realisasi') . ' ' . bulan_label($lalu) . '.';
    } else {
        $n = 0;
        foreach ($_POST['ang'] ?? [] as $aid => $v) {
            $v = trim((string)$v);
            if ($v === '') { q('DELETE FROM anggaran WHERE bulan = ? AND akun_id = ?', [$bulan, (int)$aid]); continue; }
            q('INSERT INTO anggaran (bulan, akun_id, nominal) VALUES (?,?,?) ON DUPLICATE KEY UPDATE nominal = VALUES(nominal)', [$bulan, (int)$aid, parse_num($v)]); $n++;
        }
        $msg = 'Anggaran ' . bulan_label($bulan) . " tersimpan ($n akun).";
    }
    db()->commit();
    } catch (Throwable $e) { db()->rollBack(); throw $e; }
    log_act($msg, 'anggaran');
    flash($msg);
    redirect('anggaran.php?bulan=' . $bulan);
}

$rekap = struktur_rekap($bulan);
$totAng = 0; $totReal = 0; foreach ($rekap as $b) { $totAng += $b['ang']; $totReal += $b['total']; }
$adaLalu = (int)val('SELECT COUNT(*) FROM anggaran WHERE bulan = ?', [$lalu]);
$title = 'Anggaran';
require __DIR__ . '/inc/header.php';
?>
<div class="page-head d-flex flex-wrap justify-content-between align-items-end gap-3">
  <div><h1>Anggaran vs Realisasi</h1><p><?= bulan_label($bulan) ?> · Anggaran <b class="text-body"><?= rupiah($totAng) ?></b> · Realisasi <b class="text-body"><?= rupiah($totReal) ?></b></p></div>
  <form method="post" class="d-flex gap-2 flex-wrap m-0"><?= csrf_field() ?><input type="hidden" name="bulan" value="<?= e($bulan) ?>">
    <?php if ($adaLalu): ?><button class="btn btn-light" name="aksi" value="salin" data-confirm="Timpa anggaran bulan ini dengan anggaran <?= bulan_label($lalu) ?>?"><i class="bi bi-copy me-1"></i>Salin anggaran <?= label_bulan_pendek($lalu) ?></button><?php endif; ?>
    <button class="btn btn-light" name="aksi" value="dari_realisasi" data-confirm="Isi anggaran bulan ini sama dengan realisasi <?= bulan_label($lalu) ?>?"><i class="bi bi-magic me-1"></i>Isi dari realisasi <?= label_bulan_pendek($lalu) ?></button>
  </form>
</div>

<form method="post"><?= csrf_field() ?><input type="hidden" name="bulan" value="<?= e($bulan) ?>">
<div class="card"><div class="card-body">
  <div class="table-responsive"><table class="table table-sm align-middle lap-table">
    <thead><tr><th>Pos / akun</th><th class="num-col" style="width:170px">Anggaran</th><th class="num-col">Realisasi</th><th class="num-col">Sisa</th><th style="width:170px">Terpakai</th></tr></thead>
    <tbody>
    <?php foreach ($rekap as $b): ?>
      <tr class="pos-head"><td colspan="5"><?= e(strtoupper($b['pos']['nama'])) ?></td></tr>
      <?php foreach ($b['grup'] as $g): if ($g['nama']): ?><tr class="grup-head"><td colspan="5"><?= e($g['nama']) ?></td></tr><?php endif; foreach ($g['akun'] as $a): $pct = $a['ang'] ? $a['cur'] / $a['ang'] * 100 : null; ?>
        <tr class="<?= $g['nama'] ? 'akun-ind' : '' ?>">
          <td><?= e($a['nama']) ?></td>
          <td><input name="ang[<?= $a['id'] ?>]" class="form-control form-control-sm num-in" inputmode="decimal" value="<?= $a['ang'] !== null ? e(angka($a['ang'])) : '' ?>" placeholder="–"></td>
          <td class="num-col"><?= rupiah($a['cur']) ?></td>
          <td class="num-col <?= $a['ang'] !== null && $a['cur'] > $a['ang'] ? 'text-danger fw-semibold' : '' ?>"><?= $a['ang'] !== null ? rupiah($a['ang'] - $a['cur']) : '' ?></td>
          <td><?php if ($pct !== null): ?><div class="d-flex align-items-center gap-2"><div class="meter sm flex-grow-1 <?= $pct > 100 ? 'bad' : ($pct > 90 ? 'warn' : 'ok') ?>"><span style="width:<?= min(100, $pct) ?>%"></span></div><span class="small tnum"><?= persen($pct, 0) ?></span></div><?php endif; ?></td>
        </tr>
      <?php endforeach; endforeach; ?>
      <tr class="tot"><td>Total <?= e($b['pos']['nama']) ?></td><td class="num-col"><?= $b['ada_ang'] ? rupiah($b['ang']) : '' ?></td><td class="num-col"><?= rupiah($b['total']) ?></td><td class="num-col"><?= $b['ada_ang'] ? rupiah($b['ang'] - $b['total']) : '' ?></td><td></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <button class="btn btn-primary mt-3"><i class="bi bi-check2 me-1"></i>Simpan anggaran</button>
</div></div>
</form>
<?php require __DIR__ . '/inc/footer.php';
