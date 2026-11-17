<?php
ob_start();
/** Logo SISMENKEU tertanam langsung (tidak bergantung pada file gambar / pengaturan MIME server). */
if (!function_exists('logo_svg')) {
    function logo_svg(int $px, bool $putih = true, string $class = 'logo'): string {
        [$bg, $fg] = $putih ? ['#ffffff', '#1d6fb8'] : ['#1d6fb8', '#ffffff'];
        return '<svg class="' . $class . '" width="' . $px . '" height="' . $px . '" viewBox="0 0 64 64" aria-hidden="true" focusable="false">'
             . '<rect width="64" height="64" rx="16" fill="' . $bg . '"/><g fill="' . $fg . '">'
             . '<rect x="16" y="15" width="25" height="8" rx="4"/><polygon points="40,10.5 52.5,10.5 52.5,23"/><rect x="16" y="15" width="8" height="21" rx="4"/>'
             . '<rect x="16" y="28" width="32" height="8" rx="4"/><rect x="40" y="28" width="8" height="21" rx="4"/><rect x="16" y="41" width="32" height="8" rx="4"/></g></svg>';
    }
}
$u = user();
$page = basename($_SERVER['SCRIPT_NAME'], '.php');
?><!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e((($title ?? '') ? $title . ' · ' : '') . APP_NAME . (($title ?? '') === 'Masuk' ? ' – ' . APP_TAGLINE : '')) ?></title>
<link href="assets/vendor/bootstrap/bootstrap.min.css" rel="stylesheet">
<link href="assets/vendor/bootstrap-icons/bootstrap-icons.min.css" rel="stylesheet">
<link href="assets/theme.css?v=4" rel="stylesheet">
<link rel="icon" href="favicon.ico" sizes="any">
<link rel="icon" href="assets/favicon.svg" type="image/svg+xml">
<link rel="icon" href="assets/favicon-32.png" type="image/png" sizes="32x32">
<link rel="apple-touch-icon" href="assets/apple-touch-icon.png">
<meta name="theme-color" content="#1d6fb8">
</head>
<body>
<?php if (!$u): ?>
<main class="login-wrap"><div style="width:100%">
<?php else:
  $role = $u['role'];
  $_bulan = bulan_aktif();
  // Angka penanda: data SIKENDALI yang belum ditarik (disimpan 5 menit di sesi agar ringan)
  $_skBaru = 0;
  if (sk_aktif() && boleh_ubah()) {
      $_c = $_SESSION['sk_cnt'][$_bulan] ?? null;
      if (!$_c || $_c[1] < time() - 300) {
          try { $_h = sk_bandingkan($_bulan); $_c = [count($_h['baru']) + count($_h['berubah']), time()]; } catch (Throwable $_e) { $_c = [0, time()]; }
          $_SESSION['sk_cnt'][$_bulan] = $_c;
      }
      $_skBaru = $_c[0];
  }
  $_spBaru = 0;
  if (sp_aktif() && boleh_ubah()) {
      $_c = $_SESSION['sp_cnt'][$_bulan] ?? null;
      if (!$_c || $_c[1] < time() - 300) {
          try { $_h = sp_db() ? sp_bandingkan($_bulan) : ['baru' => [], 'berubah' => []]; $_c = [count($_h['baru']) + count($_h['berubah']), time()]; } catch (Throwable $_e) { $_c = [0, time()]; }
          $_SESSION['sp_cnt'][$_bulan] = $_c;
      }
      $_spBaru = $_c[0];
  }
  $_belum = belum_dibayar();
  $_is = fn(string ...$_p) => fn() => in_array($page, $_p, true);
  $_M = [
    'dash'      => ['index.php', 'bi-grid', 'Dashboard', $_is('index')],
    'trx'       => ['transaksi.php', 'bi-receipt', 'Pengeluaran', $_is('transaksi')],
    'input'     => ['transaksi_form.php', 'bi-plus-circle', 'Catat Pengeluaran', $_is('transaksi_form')],
    'bayar'     => ['pembayaran.php', 'bi-credit-card-2-front', 'Pembayaran', $_is('pembayaran', 'bayar'), $_belum['n'], true],
    'tagihan'   => ['tagihan.php', 'bi-diagram-3', 'Tagihan Bersama', $_is('tagihan', 'tagihan_form')],
    'sk'        => ['sikendali.php', 'bi-link-45deg', 'Tarik SIKENDALI', $_is('sikendali'), $_skBaru, true],
    'sp'        => ['siproyek.php', 'bi-building-gear', 'Tarik SIPROYEK', $_is('siproyek'), $_spBaru, true],
    'rekap'     => ['rekap.php', 'bi-journal-check', 'Rekap Bulanan', $_is('rekap')],
    'lappos'    => ['laporan_pos.php', 'bi-file-earmark-text', 'Laporan per Pos', $_is('laporan_pos')],
    'tren'      => ['tren.php', 'bi-graph-up', 'Tren & Perbandingan', $_is('tren')],
    'anggaran'  => ['anggaran.php', 'bi-bullseye', 'Anggaran', $_is('anggaran')],
    'rab'       => ['rab.php', 'bi-clipboard-data', 'RAB & Realisasi', $_is('rab')],
    'aset'      => ['aset.php', 'bi-box2', 'Register Aset', $_is('aset', 'aset_form')],
    'pos'       => ['pos.php', 'bi-diagram-2', 'Pos & Akun Biaya', $_is('pos')],
    'gaji'      => ['gaji.php', 'bi-people', 'Tarik Gaji', $_is('gaji')],
    'impor'     => ['impor.php', 'bi-file-earmark-arrow-up', 'Impor Excel', $_is('impor')],
    'backup'    => ['backup.php', 'bi-cloud-arrow-down', 'Backup', $_is('backup')],
    'template'  => ['template.php', 'bi-percent', 'Aturan Pembagian', $_is('template')],
    'users'     => ['users.php', 'bi-people', 'Pengguna', $_is('users')],
    'pengaturan'=> ['pengaturan.php', 'bi-sliders', 'Pengaturan', $_is('pengaturan')],
    'log'       => ['log.php', 'bi-clock-history', 'Log Aktivitas', $_is('log')],
    'password'  => ['password.php', 'bi-key', 'Ganti Password', $_is('password')],
    'logout'    => ['logout.php', 'bi-box-arrow-right', 'Keluar', fn() => false],
  ];
  $_menus = [
    'finance'  => ['Menu Utama' => ['dash', 'bayar', 'trx', 'input', 'tagihan'], 'Sumber Data' => ['sk', 'sp', 'gaji', 'impor'], 'Laporan' => ['rekap', 'lappos', 'tren', 'anggaran', 'rab'], 'Aset' => ['aset'], 'Master' => ['pos', 'template'], 'Akun' => ['password', 'logout']],
    'manager'  => ['Menu Utama' => ['dash', 'bayar', 'trx', 'input', 'tagihan'], 'Sumber Data' => ['sk', 'sp', 'gaji', 'impor'], 'Laporan' => ['rekap', 'lappos', 'tren', 'anggaran', 'rab'], 'Aset' => ['aset'], 'Master' => ['pos', 'template'], 'Akun' => ['password', 'logout']],
    'pimpinan' => ['Menu Utama' => ['dash', 'rekap', 'lappos', 'tren', 'rab', 'trx', 'bayar'], 'Aset' => ['aset'], 'Akun' => ['password', 'logout']],
    'admin'    => ['Menu Utama' => ['dash', 'bayar', 'trx', 'input', 'tagihan'], 'Sumber Data' => ['sk', 'sp', 'gaji', 'impor'], 'Laporan' => ['rekap', 'lappos', 'tren', 'anggaran', 'rab'], 'Aset' => ['aset'], 'Master' => ['pos', 'template'], 'Superadmin' => ['users', 'pengaturan', 'backup', 'log', 'password', 'logout']],
  ][$role] ?? ['Akun' => ['dash', 'logout']];

  $_tutup = bulan_tutup($_bulan);
  $_cta = ((($_belum['n'] && boleh_ubah()) ? [$_belum['n'] . ' pengajuan menunggu dibayar', 'Total ' . rupiah($_belum['total']) . '. Bayar lalu unggah bukti bayarnya.', 'pembayaran.php', 'Bayar sekarang']
        : ($_skBaru ? [$_skBaru . ' data SIKENDALI baru', 'Pengajuan dana / kas kecil ' . bulan_label($_bulan) . ' belum masuk laporan.', 'sikendali.php', 'Tarik sekarang']
        : ($_spBaru ? [$_spBaru . ' pengajuan SIPROYEK baru', 'Pengajuan dana proyek ' . bulan_label($_bulan) . ' belum masuk antrean.', 'siproyek.php', 'Tarik sekarang']
        : ($_tutup ? ['Buku ' . bulan_label($_bulan) . ' ditutup', 'Angka bulan ini sudah final dan terkunci.', 'rekap.php', 'Lihat rekap']
        : (boleh_ubah() ? ['Laporan ' . bulan_label($_bulan), 'Periksa rekap lalu tutup buku bila semua sudah lengkap.', 'rekap.php', 'Rekap bulanan'] : ['Laporan ' . bulan_label($_bulan), 'Ringkasan pengeluaran semua pos.', 'rekap.php', 'Rekap bulanan']))))));
  $_inisial = strtoupper(mb_substr($u['nama'], 0, 1) . (mb_substr(strstr($u['nama'], ' ') ?: '', 1, 1)));
  $_pakaiBulan = !in_array($page, ['users', 'pengaturan', 'log', 'password', 'pos', 'template', 'aset', 'aset_form', 'transaksi_form', 'tagihan_form', 'backup', 'bayar', 'impor', 'rab'], true);
?>
<div class="app" id="app">
  <aside class="side" id="side" aria-label="Menu">
    <div class="side-brand">
      <a href="index.php"><?= logo_svg(36) ?><span><?= e(APP_NAME) ?><small><?= e(ROLES[$role] ?? $role) ?></small></span></a>
      <button type="button" class="side-toggle d-lg-none" onclick="document.getElementById('side').classList.remove('open');document.getElementById('bd').hidden=true" aria-label="Tutup menu"><i class="bi bi-chevron-double-left"></i></button>
    </div>
    <nav class="side-nav">
      <?php foreach ($_menus as $_sec => $_keys): ?>
        <div class="side-sec"><?= e($_sec) ?></div>
        <?php foreach ($_keys as $_k): [$_href, $_ico, $_lbl, $_match] = $_M[$_k]; $_n = $_M[$_k][4] ?? 0; $_hot = $_M[$_k][5] ?? false; ?>
          <a href="<?= e($_href) ?>" class="side-link<?= $_match() ? ' active' : '' ?>"><i class="bi <?= $_ico ?>"></i><span><?= e($_lbl) ?></span><?php if ($_n): ?><span class="cnt<?= $_hot ? ' hot' : '' ?>"><?= $_n > 99 ? '99+' : $_n ?></span><?php endif; ?></a>
        <?php endforeach; ?>
      <?php endforeach; ?>
    </nav>
    <div class="side-card"><b><?= e($_cta[0]) ?></b><p><?= e($_cta[1]) ?></p><a href="<?= e($_cta[2]) ?>"><?= e($_cta[3]) ?></a></div>
  </aside>
  <div class="side-backdrop" id="bd" hidden onclick="document.getElementById('side').classList.remove('open');this.hidden=true"></div>

  <div class="main">
    <header class="topbar">
      <button type="button" class="icon-btn menu-btn" onclick="document.getElementById('side').classList.add('open');document.getElementById('bd').hidden=false" aria-label="Buka menu"><i class="bi bi-list"></i></button>
      <form class="search" action="transaksi.php" role="search"><i class="bi bi-search"></i><input name="cari" placeholder="Cari uraian, vendor, no. bukti…" aria-label="Cari pengeluaran"></form>
      <div class="top-actions">
        <?php if ($_pakaiBulan): ?>
        <div class="date-chip" style="padding:4px 6px">
          <a class="icon-btn" style="width:30px;height:30px;border:0" href="<?= e(url_ganti(['bulan' => bulan_geser($_bulan, -1)])) ?>" aria-label="Bulan sebelumnya"><i class="bi bi-chevron-left"></i></a>
          <form method="get" class="m-0"><?php foreach ($_GET as $_gk => $_gv) if ($_gk !== 'bulan' && is_string($_gv)) echo '<input type="hidden" name="' . e($_gk) . '" value="' . e($_gv) . '">'; ?>
            <select name="bulan" class="form-select form-select-sm border-0 bg-transparent fw-semibold" style="width:auto" onchange="this.form.submit()" aria-label="Bulan laporan">
              <?php foreach (pilihan_bulan($_bulan) as $_b): ?><option value="<?= $_b ?>"<?= $_b === $_bulan ? ' selected' : '' ?>><?= bulan_label($_b) ?></option><?php endforeach; ?>
            </select></form>
          <a class="icon-btn" style="width:30px;height:30px;border:0" href="<?= e(url_ganti(['bulan' => bulan_geser($_bulan, 1)])) ?>" aria-label="Bulan berikutnya"><i class="bi bi-chevron-right"></i></a>
          <?php if ($_tutup): ?><i class="bi bi-lock-fill text-warning me-1" title="Tutup buku"></i><?php endif; ?>
        </div>
        <?php endif; ?>
        <div class="dropdown">
          <a href="#" class="user-btn" data-bs-toggle="dropdown" aria-label="Menu akun">
            <span class="avatar"><?= e($_inisial) ?></span>
            <span class="who"><b><?= e($u['nama']) ?></b><span><?= e(ROLES[$role] ?? $role) ?></span></span>
            <i class="bi bi-chevron-expand small text-body-secondary"></i>
          </a>
          <ul class="dropdown-menu dropdown-menu-end">
            <?php if ($role === 'admin'): ?><li><a class="dropdown-item" href="users.php"><i class="bi bi-people me-2"></i>Pengguna</a></li><?php endif; ?>
            <li><a class="dropdown-item" href="password.php"><i class="bi bi-key me-2"></i>Ganti password</a></li>
            <li><a class="dropdown-item" href="logout.php"><i class="bi bi-box-arrow-right me-2"></i>Keluar</a></li>
          </ul>
        </div>
      </div>
    </header>
    <main class="content">
<?php endif; ?>
<?php foreach ($_SESSION['flash'] ?? [] as [$_fm, $_ft]): ?>
  <div class="alert alert-<?= e($_ft) ?> alert-dismissible fade show no-print"><?= e($_fm) ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
<?php endforeach; unset($_SESSION['flash']); ?>
