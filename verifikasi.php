<?php
// Verifikasi Manager Keuangan atas pengeluaran yang dicatat manual oleh Finance (termasuk tagihan bersama).
require_once __DIR__ . '/inc/auth.php';
$me = require_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $aksi = $_POST['aksi'] ?? '';
    $ids = array_map('intval', (array)($_POST['id'] ?? []));
    $catatan = mb_substr(trim($_POST['catatan'] ?? ''), 0, 255);
    try {
        if (!$ids) throw new RuntimeException('Centang minimal satu pengeluaran.');
        if ($aksi === 'tolak' && $catatan === '') throw new RuntimeException('Tulis apa yang perlu diperbaiki agar Finance tahu.');
        $n = 0; $pembuat = [];
        foreach ($ids as $tid) {
            $t = row("SELECT * FROM transaksi WHERE id = ? AND status_verif <> 'ok'", [$tid]);
            if (!$t || bulan_tutup($t['bulan'])) continue;
            if ($aksi === 'ok') q("UPDATE transaksi SET status_verif = 'ok', verif_oleh = ?, verif_at = ?, verif_catatan = NULL WHERE id = ?", [$me['id'], now(), $tid]);
            else q("UPDATE transaksi SET status_verif = 'ditolak', verif_oleh = ?, verif_at = ?, verif_catatan = ? WHERE id = ?", [$me['id'], now(), $catatan, $tid]);
            riwayat($tid, $aksi === 'ok' ? 'verif' : 'tolak', $t);
            if ($t['tagihan_id']) q("UPDATE transaksi SET status_verif = ?, verif_oleh = ?, verif_at = ?, verif_catatan = ? WHERE tagihan_id = ?", [$aksi === 'ok' ? 'ok' : 'ditolak', $me['id'], now(), $aksi === 'ok' ? null : $catatan, $t['tagihan_id']]);
            $pembuat[(int)($t['diubah_oleh'] ?: $t['dibuat_oleh'])][] = $t;
            $n++;
        }
        log_act(($aksi === 'ok' ? 'Verifikasi ' : 'Kembalikan ') . "$n pengeluaran" . ($catatan ? " – $catatan" : ''), 'verif');
        if ($aksi === 'tolak') foreach ($pembuat as $uid => $list) notif_dikembalikan($uid, $list, $catatan);
        flash($aksi === 'ok' ? "$n pengeluaran terverifikasi." : "$n pengeluaran dikembalikan ke Finance untuk diperbaiki.", $aksi === 'ok' ? 'success' : 'warning');
    } catch (RuntimeException $e) { flash($e->getMessage(), 'danger'); }
    redirect('verifikasi.php' . (($_GET['status'] ?? '') ? '?status=' . urlencode($_GET['status']) : ''));
}

$status = ($_GET['status'] ?? '') === 'ditolak' ? 'ditolak' : 'menunggu';
// Tagihan bersama cukup tampil satu baris per tagihan
$list = rows("SELECT t.*, a.nama akun_nama, p.nama pos_nama, u.nama pencatat, tg.total AS tg_total, tg.nama AS tg_nama,
                     (SELECT COUNT(*) FROM lampiran l WHERE l.ref_tipe = 'transaksi' AND l.ref_id = t.id) n_lamp
              FROM transaksi t JOIN akun a ON a.id = t.akun_id JOIN pos p ON p.id = t.pos_id LEFT JOIN users u ON u.id = COALESCE(t.diubah_oleh, t.dibuat_oleh)
              LEFT JOIN tagihan tg ON tg.id = t.tagihan_id
              WHERE t.status_verif = ? AND (t.tagihan_id IS NULL OR t.id = (SELECT MIN(x.id) FROM transaksi x WHERE x.tagihan_id = t.tagihan_id))
              ORDER BY t.bulan, t.tanggal, t.id", [$status]);
$nMenunggu = (int)val("SELECT COUNT(*) FROM transaksi WHERE status_verif = 'menunggu' AND (tagihan_id IS NULL OR id IN (SELECT MIN(id) FROM transaksi WHERE tagihan_id IS NOT NULL GROUP BY tagihan_id))");
$nTolak = (int)val("SELECT COUNT(*) FROM transaksi WHERE status_verif = 'ditolak' AND (tagihan_id IS NULL OR id IN (SELECT MIN(id) FROM transaksi WHERE tagihan_id IS NOT NULL GROUP BY tagihan_id))");
$title = 'Verifikasi';
require __DIR__ . '/inc/header.php';
?>
<div class="page-head"><h1>Verifikasi Pengeluaran</h1><p>Pengeluaran yang dicatat atau diubah oleh Finance perlu diperiksa Manager Keuangan sebelum buku bulan tersebut bisa ditutup. Data dari SIKENDALI dan Sistem Slip Gaji tidak perlu diverifikasi di sini.</p></div>
<?php if (!wajib_verifikasi()): ?><div class="alert alert-info">Verifikasi sedang tidak diwajibkan (menu Pengaturan). Pengeluaran baru langsung dianggap terverifikasi.</div><?php endif; ?>
<div class="seg mb-3"><a href="verifikasi.php" class="<?= $status === 'menunggu' ? 'active' : '' ?>">Menunggu (<?= $nMenunggu ?>)</a><a href="verifikasi.php?status=ditolak" class="<?= $status === 'ditolak' ? 'active' : '' ?>">Dikembalikan ke Finance (<?= $nTolak ?>)</a></div>

<form method="post">
<?= csrf_field() ?>
<div class="card"><div class="card-body">
  <?php if (!$list): ?><div class="text-center text-body-secondary py-5"><i class="bi bi-check2-all" style="font-size:2rem"></i><p class="mt-2 mb-0"><?= $status === 'menunggu' ? 'Tidak ada yang menunggu verifikasi.' : 'Tidak ada yang sedang dikembalikan.' ?></p></div><?php else: ?>
  <div class="table-responsive"><table class="table table-hover align-middle">
    <thead><tr><?php if ($status === 'menunggu'): ?><th style="width:28px"><input type="checkbox" class="form-check-input" onclick="document.querySelectorAll('.cb-v').forEach(c=>c.checked=this.checked)" aria-label="Pilih semua"></th><?php endif; ?><th>Tanggal</th><th>Pos · Akun</th><th>Uraian</th><th class="num-col">Nominal</th><th>Dicatat</th><th></th></tr></thead>
    <tbody><?php foreach ($list as $t): $tg = (bool)$t['tagihan_id']; ?>
      <tr>
        <?php if ($status === 'menunggu'): ?><td><input type="checkbox" class="form-check-input cb-v" name="id[]" value="<?= $t['id'] ?>" aria-label="Pilih"></td><?php endif; ?>
        <td class="text-nowrap"><?= tgl_pendek($t['tanggal']) ?: bulan_label($t['bulan']) ?><div class="sub"><?= e($t['no_bukti']) ?></div></td>
        <td class="small"><?= $tg ? '<span class="chip">tagihan bersama</span>' : e($t['pos_nama']) . '<div class="sub">' . e($t['akun_nama']) . '</div>' ?></td>
        <td style="min-width:220px"><?= e($tg ? $t['tg_nama'] : $t['uraian']) ?><?php if ($t['vendor']): ?><div class="sub"><?= e($t['vendor']) ?></div><?php endif; ?><?php if ($t['n_lamp']): ?> <i class="bi bi-paperclip text-body-secondary"></i><?php endif; ?>
          <?php if ($t['status_verif'] === 'ditolak'): ?><div class="small text-danger">Catatan: <?= e($t['verif_catatan']) ?></div><?php endif; ?></td>
        <td class="num-col fw-semibold"><?= rupiah($tg ? $t['tg_total'] : $t['biaya']) ?></td>
        <td class="small"><?= e($t['pencatat']) ?><div class="sub"><?= tgl($t['updated_at'] ?: $t['created_at'], true) ?></div></td>
        <td class="text-end"><a class="btn btn-sm btn-light" href="<?= $tg ? 'tagihan_form.php?id=' . $t['tagihan_id'] : 'transaksi_form.php?id=' . $t['id'] . '&kembali=verifikasi.php' ?>">Periksa</a></td>
      </tr>
    <?php endforeach; ?></tbody>
  </table></div>
  <?php if ($status === 'menunggu'): ?>
  <div class="row g-2 mt-2 align-items-center">
    <div class="col-md-auto"><button class="btn btn-primary" name="aksi" value="ok"><i class="bi bi-check2-all me-1"></i>Verifikasi yang dicentang</button></div>
    <div class="col-md"><div class="input-group"><input name="catatan" class="form-control" placeholder="Catatan bila dikembalikan, mis. nota belum dilampirkan" aria-label="Catatan pengembalian"><button class="btn btn-outline-danger" name="aksi" value="tolak">Kembalikan ke Finance</button></div></div>
  </div>
  <?php endif; ?>
  <?php endif; ?>
</div></div>
</form>
<?php require __DIR__ . '/inc/footer.php';
