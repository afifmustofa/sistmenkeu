<?php
// Catat Bensin: cukup pilih pos, tanggal, dan jumlah uang. Uraian & akun terisi otomatis.
require_once __DIR__ . '/inc/auth.php';
$me = require_login();
$bulan = bulan_aktif();

/** Akun tujuan bensin untuk satu pos (diatur di bawah form; default ditebak dari nama akun). */
function bensin_akun(array $pos): ?int {
    $v = (int)pengaturan('bensin_akun_' . $pos['id'], '0');
    $akun = rows('SELECT id, grup, nama FROM akun WHERE pos_id = ? AND aktif = 1 ORDER BY urutan, id', [$pos['id']]);
    $ids = array_map('intval', array_column($akun, 'id'));
    if ($v && in_array($v, $ids, true)) return $v;
    foreach (['/mobil|transport|bensin/i', '/operasional/i'] as $pola)
        foreach ($akun as $a) if (preg_match($pola, $a['nama']) && !preg_match('/gaji/i', (string)$a['grup'] . $a['nama'])) return (int)$a['id'];
    return $ids[0] ?? null;
}
$posList = array_values(array_filter(daftar_pos(true), fn($p) => bensin_akun($p)));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $aksi = $_POST['aksi'] ?? '';
    try {
        if ($aksi === 'simpan') {
            $pid = (int)($_POST['pos_id'] ?? 0);
            $pos = null; foreach ($posList as $p) if ((int)$p['id'] === $pid) $pos = $p;
            if (!$pos) throw new RuntimeException('Pilih pos.');
            $tgl = (string)($_POST['tanggal'] ?? '');
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl) || !strtotime($tgl)) throw new RuntimeException('Tanggal tidak valid.');
            $nom = parse_num($_POST['jumlah'] ?? '');
            if ($nom <= 0) throw new RuntimeException('Isi jumlah uang.');
            $bl = substr($tgl, 0, 7);
            wajib_buka($bl);
            $aid = bensin_akun($pos);
            $no = nomor_baru('transaksi', 'no_bukti', 'TRX-' . str_replace('-', '', substr($bl, 2)) . '-');
            q("INSERT INTO transaksi (no_bukti, bulan, tanggal, pos_id, akun_id, uraian, persen, biaya, sumber, sumber_info, status_bayar, tgl_bayar, dibuat_oleh, created_at)
               VALUES (?,?,?,?,?,?,100,?,'manual','Catat Bensin','dibayar',?,?,?)",
              [$no, $bl, $tgl, $pid, $aid, 'Bensin ' . $pos['nama'], $nom, $tgl, $me['id'], now()]);
            $nid = (int)db()->lastInsertId();
            riwayat($nid, 'buat', null);
            log_act('Catat bensin ' . $pos['nama'] . ' ' . rupiah($nom), 'transaksi', $nid);
            $_SESSION['bensin_pos'] = $pid;
            flash('Bensin ' . $pos['nama'] . ' ' . rupiah($nom) . ' tersimpan.');
            redirect('bensin.php?bulan=' . $bl);
        }
        if ($aksi === 'hapus') {
            $t = row("SELECT * FROM transaksi WHERE id = ? AND sumber_info = 'Catat Bensin'", [(int)($_POST['id'] ?? 0)]);
            if (!$t) throw new RuntimeException('Data tidak ditemukan.');
            wajib_buka($t['bulan']);
            q('DELETE FROM transaksi WHERE id = ?', [$t['id']]);
            riwayat((int)$t['id'], 'hapus', $t);
            log_act('Hapus bensin ' . $t['no_bukti'] . ' ' . rupiah($t['biaya']), 'transaksi', (int)$t['id']);
            flash('Catatan bensin ' . $t['no_bukti'] . ' dihapus.', 'warning');
            redirect('bensin.php?bulan=' . $t['bulan']);
        }
        if ($aksi === 'akun') {
            foreach ($_POST['akun'] ?? [] as $pid => $aid) set_pengaturan('bensin_akun_' . (int)$pid, (string)(int)$aid);
            log_act('Ubah akun tujuan bensin', 'pengaturan');
            flash('Akun tujuan bensin tersimpan.');
            redirect('bensin.php');
        }
    } catch (RuntimeException $e) { flash($e->getMessage(), 'danger'); redirect('bensin.php?bulan=' . $bulan); }
}

$tutup = bulan_tutup($bulan);
$tglDefault = substr(date('Y-m-d'), 0, 7) === $bulan ? date('Y-m-d') : ($bulan < date('Y-m') ? date('Y-m-t', strtotime($bulan . '-01')) : $bulan . '-01');
$posPilih = (int)($_SESSION['bensin_pos'] ?? 0);
$list = rows("SELECT t.*, p.nama pos_nama FROM transaksi t JOIN pos p ON p.id = t.pos_id WHERE t.bulan = ? AND t.sumber_info = 'Catat Bensin' ORDER BY t.tanggal DESC, t.id DESC", [$bulan]);
$perPos = []; foreach ($list as $t) $perPos[$t['pos_nama']] = ($perPos[$t['pos_nama']] ?? 0) + $t['biaya'];
$akunAll = []; foreach (daftar_akun(true) as $a) $akunAll[(int)$a['id']] = $a;
$title = 'Catat Bensin';
require __DIR__ . '/inc/header.php';
?>
<div class="page-head"><h1>Catat Bensin</h1><p>Cukup pilih pos, tanggal, dan jumlah uang. Uraian dan akun terisi otomatis.</p></div>
<div class="row g-3">
  <div class="col-lg-5">
    <div class="card"><div class="card-body">
      <?php if ($tutup): ?><div class="lock-note mb-3"><i class="bi bi-lock-fill"></i>Buku <?= bulan_label($bulan) ?> sudah ditutup. Pilih bulan lain di atas.</div><?php endif; ?>
      <form method="post" class="row g-3">
        <?= csrf_field() ?><input type="hidden" name="aksi" value="simpan">
        <div class="col-12"><label class="form-label" for="bp">Pos</label>
          <select id="bp" name="pos_id" class="form-select form-select-lg" required>
            <?php foreach ($posList as $p): ?><option value="<?= $p['id'] ?>"<?= (int)$p['id'] === $posPilih ? ' selected' : '' ?>><?= e($p['nama']) ?></option><?php endforeach; ?>
          </select></div>
        <div class="col-12"><label class="form-label" for="bt">Tanggal</label><input id="bt" type="date" name="tanggal" class="form-control form-control-lg" required value="<?= e($tglDefault) ?>"></div>
        <div class="col-12"><label class="form-label" for="bj">Jumlah uang</label>
          <div class="input-group input-group-lg"><span class="input-group-text">Rp</span><input id="bj" name="jumlah" class="form-control num-in fw-semibold" inputmode="decimal" required placeholder="300.000" autocomplete="off" autofocus></div></div>
        <div class="col-12"><button class="btn btn-primary btn-lg w-100"<?= $tutup ? ' disabled' : '' ?>><i class="bi bi-fuel-pump me-1"></i>Simpan</button></div>
      </form>
    </div></div>

    <details class="card mt-3"><summary class="card-body py-3 fw-semibold">Akun tujuan per pos</summary>
      <div class="card-body pt-0">
        <form method="post"><?= csrf_field() ?><input type="hidden" name="aksi" value="akun">
          <?php foreach ($posList as $p): ?>
            <div class="mb-2"><label class="form-label small mb-1" for="ak<?= $p['id'] ?>"><?= e($p['nama']) ?></label>
              <select id="ak<?= $p['id'] ?>" name="akun[<?= $p['id'] ?>]" class="form-select form-select-sm"><?= opsi_akun(bensin_akun($p), true, (int)$p['id']) ?></select></div>
          <?php endforeach; ?>
          <button class="btn btn-light btn-sm mt-1">Simpan akun</button>
        </form>
      </div>
    </details>
  </div>

  <div class="col-lg-7">
    <div class="card"><div class="card-body">
      <div class="card-title-row"><h2>Bensin <?= bulan_label($bulan) ?></h2><span class="fw-semibold tnum"><?= rupiah(array_sum($perPos)) ?></span></div>
      <?php if ($perPos): ?><div class="d-flex flex-wrap gap-2 mb-3"><?php foreach ($perPos as $n => $v): ?><span class="chip"><?= e($n) ?> · <b><?= rupiah($v) ?></b></span><?php endforeach; ?></div><?php endif; ?>
      <?php if (!$list): ?><p class="text-body-secondary mb-0">Belum ada catatan bensin bulan ini.</p><?php else: ?>
      <div class="table-responsive"><table class="table align-middle mb-0">
        <thead><tr><th>Tanggal</th><th>Pos</th><th class="num-col">Jumlah</th><th></th></tr></thead>
        <tbody><?php foreach ($list as $t): ?>
          <tr><td class="text-nowrap"><?= tgl_pendek($t['tanggal']) ?><div class="sub"><?= e($t['no_bukti']) ?></div></td>
            <td><?= e($t['pos_nama']) ?><div class="sub"><?= e(isset($akunAll[(int)$t['akun_id']]) ? label_akun($akunAll[(int)$t['akun_id']]) : '') ?></div></td>
            <td class="num-col fw-semibold"><?= rupiah($t['biaya']) ?></td>
            <td class="text-end"><?php if (!$tutup): ?><form method="post" class="d-inline" onsubmit="return confirm('Hapus catatan bensin ini?')"><?= csrf_field() ?><input type="hidden" name="aksi" value="hapus"><input type="hidden" name="id" value="<?= $t['id'] ?>"><button class="btn btn-sm btn-light text-danger" aria-label="Hapus"><i class="bi bi-trash"></i></button></form><?php endif; ?></td></tr>
        <?php endforeach; ?></tbody>
      </table></div>
      <?php endif; ?>
    </div></div>
  </div>
</div>
<?php require __DIR__ . '/inc/footer.php';
