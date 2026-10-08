<?php
require_once __DIR__ . '/db.php';

if (session_status() === PHP_SESSION_NONE) {
    session_name('SISMENKEU');
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'secure' => !empty($_SERVER['HTTPS'])]);
    session_start();
}

// ---------- Konstanta ----------
const ROLES = ['admin' => 'Superadmin', 'manager' => 'Manager Keuangan', 'finance' => 'Finance Operasional', 'pimpinan' => 'Pimpinan'];
const BULAN = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
const SUMBER = [
    'manual'       => ['Input manual', 'muted', 'bi-pencil'],
    'tagihan'      => ['Tagihan bersama', 'info', 'bi-diagram-3'],
    'sk_pengajuan' => ['SIKENDALI · Pengajuan dana', 'ok', 'bi-link-45deg'],
    'sk_kas'       => ['SIKENDALI · Kas kecil', 'ok', 'bi-link-45deg'],
    'gaji'         => ['Sistem Slip Gaji', 'ok', 'bi-people'],
];
const JENIS_POS = ['rutin' => 'Rutin bulanan', 'kegiatan' => 'Kegiatan / acara'];
const PER_SISWA = ['' => 'Tidak dihitung', 'hari' => 'Per siswa per hari', 'bulan' => 'Per siswa per bulan'];
const METODE_BAYAR = ['Transfer', 'Tunai', 'Giro/Cek', 'Kas kecil'];
const KELOMPOK_ASET = ['Aset Dapur', 'Aset Laundry', 'Aset Arroyyan-HYR'];

// ---------- Format ----------
function e($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function rupiah($n, bool $prefix = true): string {
    if ($n === null || $n === '') return '-';
    $n = round((float)$n);
    return ($n < 0 ? '-' : '') . ($prefix ? 'Rp ' : '') . number_format(abs($n), 0, ',', '.');
}
function angka($n): string {
    if ($n === null || $n === '') return '';
    $n = (float)$n;
    return (floor($n) == $n) ? number_format($n, 0, ',', '.') : rtrim(rtrim(number_format($n, 2, ',', '.'), '0'), ',');
}
function rupiah_ringkas($n): string {
    $n = (float)$n; $s = $n < 0 ? '-' : ''; $a = abs($n);
    if ($a >= 1e9) return $s . 'Rp ' . rtrim(rtrim(number_format($a / 1e9, 2, ',', '.'), '0'), ',') . ' M';
    if ($a >= 1e6) return $s . 'Rp ' . rtrim(rtrim(number_format($a / 1e6, 1, ',', '.'), '0'), ',') . ' jt';
    if ($a >= 1e3) return $s . 'Rp ' . number_format($a / 1e3, 0, ',', '.') . ' rb';
    return rupiah($n);
}
function persen($n, int $d = 1): string { return $n === null ? '-' : number_format((float)$n, $d, ',', '.') . '%'; }
function tgl($d, bool $jam = false): string {
    if (!$d) return '-';
    $t = strtotime($d);
    $s = date('j', $t) . ' ' . BULAN[(int)date('n', $t)] . ' ' . date('Y', $t);
    return $jam ? $s . ' ' . date('H:i', $t) : $s;
}
function tgl_pendek($d): string { return $d ? date('d/m/Y', strtotime($d)) : ''; }
function bulan_label(string $ym, bool $kapital = false): string {
    [$y, $m] = explode('-', $ym);
    $s = BULAN[(int)$m] . ' ' . $y;
    return $kapital ? strtoupper($s) : $s;
}
function label_bulan_pendek(string $ym): string { return substr(BULAN[(int)substr($ym, 5)], 0, 3); }
function bulan_geser(string $ym, int $n): string { return date('Y-m', strtotime($ym . '-01 ' . ($n >= 0 ? '+' : '') . $n . ' month')); }
function bulan_valid($s): bool { return is_string($s) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $s); }
function now(): string { return date('Y-m-d H:i:s'); }
/** Terima "12.500", "12500", "12,5", "1.250,75", "Rp 1.100.000" */
function parse_num($s): float {
    $s = trim(str_ireplace(['rp', ' '], '', (string)$s));
    if ($s === '') return 0;
    $neg = str_starts_with($s, '-'); $s = ltrim($s, '-');
    if (strpos($s, ',') !== false) { $s = str_replace('.', '', $s); $s = str_replace(',', '.', $s); }
    elseif (substr_count($s, '.') > 1 || preg_match('/\.\d{3}$/', $s)) { $s = str_replace('.', '', $s); }
    return ($neg ? -1 : 1) * (float)$s;
}
function num_or_null($s): ?float { return trim((string)$s) === '' ? null : parse_num($s); }
/** Nilai untuk kotak isian angka (format Indonesia). */
function isi_angka($n): string { return ($n === null || $n === '') ? '' : angka($n); }

// ---------- Keamanan & alur ----------
function csrf_token(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
    return $_SESSION['csrf'];
}
function csrf_field(): string { return '<input type="hidden" name="csrf" value="' . csrf_token() . '">'; }
function csrf_check(): void {
    if (!hash_equals($_SESSION['csrf'] ?? '', (string)($_POST['csrf'] ?? ''))) { http_response_code(419); exit('Sesi kedaluwarsa. Silakan muat ulang halaman.'); }
}
function flash(string $msg, string $type = 'success'): void { $_SESSION['flash'][] = [$msg, $type]; }
function redirect(string $url): void { header('Location: ' . $url); exit; }
function log_act(string $aksi, ?string $tipe = null, ?int $id = null): void {
    q('INSERT INTO log_aktivitas (user_id, aksi, ref_tipe, ref_id, created_at) VALUES (?,?,?,?,?)', [$_SESSION['uid'] ?? null, mb_substr($aksi, 0, 255), $tipe, $id, now()]);
}
function nomor_baru(string $tabel, string $kolom, string $prefix): string {
    $last = val("SELECT $kolom FROM $tabel WHERE $kolom LIKE ? ORDER BY LENGTH($kolom) DESC, $kolom DESC LIMIT 1", [$prefix . '%']);
    $n = $last ? ((int)substr($last, strlen($prefix))) + 1 : 1;
    return $prefix . str_pad((string)$n, 4, '0', STR_PAD_LEFT);
}
/** URL halaman ini dengan parameter diganti. */
function url_ganti(array $ubah): string {
    $q = array_merge($_GET, $ubah);
    foreach ($q as $k => $v) if ($v === null || $v === '') unset($q[$k]);
    return basename($_SERVER['SCRIPT_NAME']) . ($q ? '?' . http_build_query($q) : '');
}

// ---------- Pengaturan ----------
function pengaturan(string $k, string $default = ''): string {
    static $c = null;
    if ($c === null) { $c = []; foreach (rows('SELECT kunci, nilai FROM pengaturan') as $r) $c[$r['kunci']] = $r['nilai']; }
    if (isset($GLOBALS['__set'][$k])) return $GLOBALS['__set'][$k];
    return $c[$k] ?? $default;
}
function set_pengaturan(string $k, string $v): void {
    q('REPLACE INTO pengaturan (kunci, nilai) VALUES (?, ?)', [$k, $v]);
    $GLOBALS['__set'][$k] = $v;
}

// ---------- Bulan aktif & periode ----------
/** Bulan laporan yang sedang dilihat: ?bulan=, lalu sesi, lalu bulan terakhir yang berisi data, lalu bulan ini. */
function bulan_aktif(): string {
    $b = $_GET['bulan'] ?? $_POST['bulan'] ?? null;
    if (bulan_valid($b)) { $_SESSION['bulan'] = $b; return $b; }
    if (bulan_valid($_SESSION['bulan'] ?? null)) return $_SESSION['bulan'];
    $last = val('SELECT MAX(bulan) FROM transaksi');
    return ($last && $last <= date('Y-m')) ? $last : date('Y-m');
}
function periode(string $bulan): array {
    $p = row('SELECT * FROM periode WHERE bulan = ?', [$bulan]);
    $hari = (int)date('t', strtotime($bulan . '-01'));
    return [
        'bulan' => $bulan,
        'jumlah_siswa' => $p && $p['jumlah_siswa'] ? (int)$p['jumlah_siswa'] : (int)pengaturan('siswa_default', '0'),
        'siswa_diisi' => (bool)($p['jumlah_siswa'] ?? null),
        'jumlah_hari' => $p && $p['jumlah_hari'] ? (int)$p['jumlah_hari'] : $hari,
        'status' => $p['status'] ?? 'buka',
        'ditutup_at' => $p['ditutup_at'] ?? null,
        'ditutup_oleh' => $p['ditutup_oleh'] ?? null,
        'catatan' => $p['catatan'] ?? '',
    ];
}
function bulan_tutup(string $bulan): bool { return val("SELECT status FROM periode WHERE bulan = ?", [$bulan]) === 'tutup'; }
/** @throws RuntimeException bila bulan sudah tutup buku */
function wajib_buka(string $bulan): void {
    if (bulan_tutup($bulan)) throw new RuntimeException('Bulan ' . bulan_label($bulan) . ' sudah tutup buku. Minta Superadmin membuka kembali bila perlu koreksi.');
}
/** Pilihan bulan untuk dropdown: 18 bulan terakhir + bulan yang punya data. */
function pilihan_bulan(?string $tambah = null): array {
    $o = [];
    for ($i = -1; $i < 18; $i++) $o[] = bulan_geser(date('Y-m'), -$i);
    foreach (rows('SELECT DISTINCT bulan FROM transaksi') as $r) $o[] = $r['bulan'];
    if ($tambah) $o[] = $tambah;
    $o = array_unique($o); rsort($o);
    return $o;
}
function select_bulan(string $nama, string $pilih, string $attr = ''): string {
    $h = '<select name="' . e($nama) . '" class="form-select" ' . $attr . '>';
    foreach (pilihan_bulan($pilih) as $b) $h .= '<option value="' . $b . '"' . ($b === $pilih ? ' selected' : '') . '>' . bulan_label($b) . '</option>';
    return $h . '</select>';
}

// ---------- Master pos & akun ----------
function daftar_pos(bool $hanyaAktif = false): array {
    return rows('SELECT * FROM pos' . ($hanyaAktif ? ' WHERE aktif = 1' : '') . ' ORDER BY urutan, id');
}
function daftar_akun(bool $hanyaAktif = false): array {
    return rows('SELECT a.*, p.nama AS pos_nama, p.kode AS pos_kode FROM akun a JOIN pos p ON p.id = a.pos_id'
        . ($hanyaAktif ? ' WHERE a.aktif = 1 AND p.aktif = 1' : '') . ' ORDER BY p.urutan, p.id, a.urutan, a.id');
}
function label_akun(array $a): string { return ($a['grup'] ? $a['grup'] . ' › ' : '') . $a['nama']; }
/** <option> akun dikelompokkan per pos; data-pos untuk penyaring JS. */
function opsi_akun(?int $pilih = null, bool $hanyaAktif = true, ?int $posId = null): string {
    $h = ''; $cur = null;
    foreach (daftar_akun(false) as $a) {
        if ($posId && (int)$a['pos_id'] !== $posId) continue;
        if ($hanyaAktif && !$a['aktif'] && (int)$a['id'] !== $pilih) continue;
        if ($cur !== $a['pos_id']) { if ($cur !== null) $h .= '</optgroup>'; $h .= '<optgroup label="' . e($a['pos_nama']) . '">'; $cur = $a['pos_id']; }
        $h .= '<option value="' . $a['id'] . '" data-pos="' . $a['pos_id'] . '"' . ((int)$a['id'] === $pilih ? ' selected' : '') . '>' . e(label_akun($a)) . '</option>';
    }
    return $h . ($cur !== null ? '</optgroup>' : '');
}

// ---------- Lampiran ----------
const LAMPIRAN_EXT = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'pdf' => 'application/pdf'];
function daftar_upload(string $field): array {
    $f = $_FILES[$field] ?? null; if (!$f) return [];
    if (!is_array($f['name'])) return $f['error'] === UPLOAD_ERR_NO_FILE ? [] : [$f];
    $out = [];
    foreach ($f['name'] as $i => $n) if ($f['error'][$i] !== UPLOAD_ERR_NO_FILE) $out[] = ['name' => $n, 'tmp_name' => $f['tmp_name'][$i], 'error' => $f['error'][$i], 'size' => $f['size'][$i]];
    return $out;
}
/** @throws RuntimeException */
function cek_upload(array $f): string {
    if ($f['error'] !== UPLOAD_ERR_OK) throw new RuntimeException('Gagal mengunggah ' . $f['name'] . '.');
    if ($f['size'] > MAX_UPLOAD_MB * 1024 * 1024) throw new RuntimeException('Ukuran ' . $f['name'] . ' melebihi ' . MAX_UPLOAD_MB . ' MB.');
    $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
    if (!isset(LAMPIRAN_EXT[$ext])) throw new RuntimeException('Format ' . $f['name'] . ' harus JPG, PNG, WEBP, atau PDF.');
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    if (!in_array($mime, array_values(LAMPIRAN_EXT), true)) throw new RuntimeException('Isi file ' . $f['name'] . ' bukan gambar/PDF yang valid.');
    return $ext;
}
/** Cek lalu simpan semua file pada field; dipanggil setelah data utama tersimpan. @throws RuntimeException */
function simpan_lampiran_field(string $field, string $refTipe, int $refId): int {
    $files = daftar_upload($field); $ext = array_map('cek_upload', $files);
    foreach ($files as $k => $f) {
        $sub = date('Y/m');
        if (!is_dir(UPLOAD_DIR . "/$sub")) mkdir(UPLOAD_DIR . "/$sub", 0755, true);
        $name = $sub . '/' . $refTipe . '-' . $refId . '-' . bin2hex(random_bytes(5)) . '.' . $ext[$k];
        $ok = is_uploaded_file($f['tmp_name']) ? move_uploaded_file($f['tmp_name'], UPLOAD_DIR . '/' . $name) : rename($f['tmp_name'], UPLOAD_DIR . '/' . $name);
        if (!$ok) throw new RuntimeException('Gagal menyimpan file. Periksa izin folder uploads.');
        q('INSERT INTO lampiran (ref_tipe, ref_id, file_path, nama_asli, dibuat_oleh, created_at) VALUES (?,?,?,?,?,?)', [$refTipe, $refId, $name, mb_substr(basename($f['name']), 0, 255), $_SESSION['uid'] ?? null, now()]);
    }
    return count($files);
}
function lampiran_ref(string $tipe, int $id): array { return rows('SELECT * FROM lampiran WHERE ref_tipe = ? AND ref_id = ? ORDER BY id', [$tipe, $id]); }
function hapus_lampiran_ref(string $tipe, int $id): void {
    foreach (lampiran_ref($tipe, $id) as $l) { @unlink(UPLOAD_DIR . '/' . $l['file_path']); }
    q('DELETE FROM lampiran WHERE ref_tipe = ? AND ref_id = ?', [$tipe, $id]);
}

// ---------- Verifikasi & riwayat ----------
const VERIF = ['menunggu' => ['menunggu verifikasi', 'warn'], 'ok' => ['terverifikasi', 'ok'], 'ditolak' => ['perlu diperbaiki', 'bad']];
function wajib_verifikasi(): bool { return pengaturan('wajib_verifikasi', '1') === '1'; }
/** Status verifikasi untuk data yang baru dicatat/diubah oleh pengguna saat ini. */
function status_verif_baru(): string { return (wajib_verifikasi() && role() === 'finance') ? 'menunggu' : 'ok'; }
function chip_verif(string $s): string { if ($s === 'ok') return ''; [$l, $c] = VERIF[$s] ?? [$s, 'muted']; return '<span class="status ' . $c . '">' . e($l) . '</span>'; }
const RIWAYAT_AKSI = ['buat' => 'Dicatat', 'ubah' => 'Diubah', 'hapus' => 'Dihapus', 'bayar' => 'Dibayar', 'ubah_bayar' => 'Pembayaran diubah', 'batal_bayar' => 'Pembayaran dibatalkan',
    'selesai_cash' => 'Uang cash diselesaikan', 'verif' => 'Diverifikasi', 'tolak' => 'Dikembalikan untuk diperbaiki', 'sinkron' => 'Diperbarui dari SIKENDALI'];
const RIWAYAT_LABEL = ['bulan' => 'Bulan', 'tanggal' => 'Tanggal', 'pos_id' => 'Pos', 'akun_id' => 'Akun', 'subkelompok' => 'Sub-kelompok', 'uraian' => 'Uraian', 'qty' => 'Qty', 'satuan' => 'Satuan',
    'harga' => 'Harga', 'persen' => '%', 'biaya' => 'Biaya', 'pic' => 'Oleh', 'vendor' => 'Vendor', 'keterangan' => 'Keterangan', 'rekening_id' => 'Rekening', 'status_bayar' => 'Status bayar',
    'tgl_bayar' => 'Tgl bayar', 'metode_bayar' => 'Metode', 'nominal_bayar' => 'Nominal bayar', 'status_verif' => 'Verifikasi', 'verif_catatan' => 'Catatan verifikasi'];
const RIWAYAT_KOLOM = ['bulan', 'tanggal', 'pos_id', 'akun_id', 'subkelompok', 'uraian', 'qty', 'satuan', 'harga', 'persen', 'biaya', 'pic', 'vendor', 'keterangan', 'rekening_id', 'status_bayar', 'tgl_bayar', 'metode_bayar', 'nominal_bayar', 'status_verif', 'verif_catatan'];
/** Catat riwayat perubahan transaksi (nilai sebelum & sesudah, hanya kolom yang berubah). */
function riwayat(int $id, string $aksi, ?array $lama, ?array $baru = null): void {
    if ($baru === null && $aksi !== 'hapus') $baru = row('SELECT * FROM transaksi WHERE id = ?', [$id]);
    $a = []; $b = [];
    foreach (RIWAYAT_KOLOM as $k) {
        $x = $lama[$k] ?? null; $y = $baru[$k] ?? null;
        if ($lama && $baru && (string)$x === (string)$y) continue;
        if ($lama) $a[$k] = $x; if ($baru) $b[$k] = $y;
    }
    if ($lama && $baru && !$a && !$b) return;
    q('INSERT INTO transaksi_riwayat (transaksi_id, aksi, data_lama, data_baru, user_id, created_at) VALUES (?,?,?,?,?,?)',
      [$id, $aksi, $a ? json_encode($a, JSON_UNESCAPED_UNICODE) : null, $b ? json_encode($b, JSON_UNESCAPED_UNICODE) : null, $_SESSION['uid'] ?? null, now()]);
}

// ---------- Rekening kas & bank ----------
function daftar_rekening(bool $hanyaAktif = true): array { return rows('SELECT * FROM rekening' . ($hanyaAktif ? ' WHERE aktif = 1' : '') . ' ORDER BY urutan, id'); }
function label_rekening(array $r): string { return $r['nama'] . ($r['no_rekening'] ? ' · ' . $r['no_rekening'] : ''); }
function opsi_rekening(?int $pilih, string $kosong = '— belum ditentukan —'): string {
    $h = '<option value="">' . e($kosong) . '</option>';
    foreach (daftar_rekening(false) as $r) if ($r['aktif'] || (int)$r['id'] === $pilih) $h .= '<option value="' . $r['id'] . '"' . ((int)$r['id'] === $pilih ? ' selected' : '') . '>' . e(label_rekening($r)) . '</option>';
    return $h;
}
function rek_default(string $kunci): ?int { $v = (int)pengaturan($kunci, '0'); return $v ?: null; }
/** Tanggal efektif uang keluar dari rekening. */
const SQL_TGL_KELUAR = 'COALESCE(t.tgl_bayar, t.tanggal, CONCAT(t.bulan, \'-01\'))';
/** Saldo rekening per akhir tanggal $sampai (inklusif). */
function saldo_rekening(array $r, string $sampai): float {
    $id = (int)$r['id']; $awal = $r['tgl_saldo_awal'];
    if ($sampai < $awal) return 0.0;
    $masuk = (float)val("SELECT COALESCE(SUM(nominal),0) FROM kas_mutasi WHERE jenis = 'masuk' AND rekening_id = ? AND tanggal BETWEEN ? AND ?", [$id, $awal, $sampai]);
    $pindahKeluar = (float)val("SELECT COALESCE(SUM(nominal),0) FROM kas_mutasi WHERE jenis = 'pindah' AND rekening_id = ? AND tanggal BETWEEN ? AND ?", [$id, $awal, $sampai]);
    $pindahMasuk = (float)val("SELECT COALESCE(SUM(nominal),0) FROM kas_mutasi WHERE jenis = 'pindah' AND ke_rekening_id = ? AND tanggal BETWEEN ? AND ?", [$id, $awal, $sampai]);
    $keluarLain = (float)val("SELECT COALESCE(SUM(nominal),0) FROM kas_mutasi WHERE jenis = 'keluar' AND rekening_id = ? AND tanggal BETWEEN ? AND ?", [$id, $awal, $sampai]);
    $keluar = (float)val('SELECT COALESCE(SUM(COALESCE(t.nominal_bayar, t.biaya)),0) FROM transaksi t WHERE t.rekening_id = ? AND t.status_bayar = \'dibayar\' AND ' . SQL_TGL_KELUAR . ' BETWEEN ? AND ?', [$id, $awal, $sampai]);
    return (float)$r['saldo_awal'] + $masuk + $pindahMasuk - $pindahKeluar - $keluarLain - $keluar;
}

// ---------- Pembayaran ----------
function belum_dibayar(): array {
    return ['n' => (int)val("SELECT COUNT(*) FROM transaksi WHERE status_bayar = 'belum'"), 'total' => (float)val("SELECT COALESCE(SUM(biaya),0) FROM transaksi WHERE status_bayar = 'belum'")];
}
function chip_bayar(array $t): string {
    if (($t['status_bayar'] ?? 'dibayar') === 'belum') return '<span class="status warn">belum dibayar</span>';
    if ($t['sumber'] !== 'sk_pengajuan') return '';
    if (($t['metode_bayar'] ?? '') === 'Tunai' && !str_contains((string)($t['catatan_bayar'] ?? ''), 'Cash ')) return '<span class="status ok" title="Uang cash sudah diserahkan ke Procurement">cash diserahkan</span>';
    $sel = $t['nominal_bayar'] !== null ? (float)$t['nominal_bayar'] - (float)$t['biaya'] : 0;
    return '<span class="status ok" title="Dibayar ' . e(tgl($t['tgl_bayar'])) . '">lunas</span>' . (abs($sel) > 0.5 ? ' <span class="status bad" title="Nominal dibayar berbeda dengan nominal pengajuan">selisih ' . rupiah($sel) . '</span>' : '');
}

// ---------- Tampilan kecil ----------
function chip_sumber(string $s): string {
    [$l, $c, $i] = SUMBER[$s] ?? [$s, 'muted', 'bi-dot'];
    return '<span class="status ' . $c . '" title="' . e($l) . '">' . e(str_replace('SIKENDALI · ', '', $l)) . '</span>';
}
function trend_badge(?float $baru, ?float $lama, bool $naikBuruk = true): string {
    if (!$lama || $baru === null) return '';   // tidak ada pembanding
    $p = ($baru - $lama) / abs($lama) * 100;
    if (abs($p) < 0.05) return '<span class="trend neutral">tetap</span>';
    $up = $p > 0; $cls = ($up xor !$naikBuruk) ? 'down' : 'up';
    return '<span class="trend ' . $cls . '"><i class="bi bi-arrow-' . ($up ? 'up' : 'down') . '-right"></i>' . number_format(abs($p), 1, ',', '.') . '%</span>';
}
function angka_sumbu(float $v): string {
    if ($v >= 1e9) return rtrim(rtrim(number_format($v / 1e9, 1, ',', '.'), '0'), ',') . 'M';
    if ($v >= 1e6) return rtrim(rtrim(number_format($v / 1e6, 1, ',', '.'), '0'), ',') . 'jt';
    if ($v >= 1e3) return round($v / 1e3) . 'rb';
    return (string)round($v);
}
/** Grafik batang ringkas; satu batang disorot. $data = [label => nilai] */
function grafik_batang(array $data, ?string $sorot = null, string $judulSorot = '', int $H = 230): string {
    static $n = 0; $n++;
    $W = 640; $L = 46; $R = 8; $T = 34; $B = 26; $c = '#1d6fb8';
    $vals = array_map('floatval', array_values($data)); $labels = array_keys($data);
    $max = max(1, ...$vals);
    $mag = pow(10, floor(log10($max))); $nice = $mag * 10;
    foreach ([1, 1.5, 2, 2.5, 3, 4, 5, 6, 8, 10] as $st) if ($st * $mag >= $max) { $nice = $st * $mag; break; }
    $Y = fn($v) => $T + ($H - $T - $B) * (1 - $v / $nice);
    $sorot = $sorot ?? (string)$labels[count($labels) - 1];
    $svg = "<svg viewBox=\"0 0 $W $H\" class=\"w-100\" role=\"img\" aria-label=\"Grafik batang\"><defs>"
         . "<linearGradient id=\"gb$n\" x1=\"0\" y1=\"0\" x2=\"0\" y2=\"1\"><stop offset=\"0\" stop-color=\"$c\" stop-opacity=\".22\"/><stop offset=\"1\" stop-color=\"$c\" stop-opacity=\".05\"/></linearGradient>"
         . "<linearGradient id=\"gs$n\" x1=\"0\" y1=\"0\" x2=\"0\" y2=\"1\"><stop offset=\"0\" stop-color=\"$c\"/><stop offset=\"1\" stop-color=\"$c\" stop-opacity=\".3\"/></linearGradient></defs>";
    for ($g = 0; $g <= 4; $g++) {
        $v = $nice * $g / 4; $y = round($Y($v), 1);
        $svg .= "<line x1=\"$L\" x2=\"" . ($W - $R) . "\" y1=\"$y\" y2=\"$y\" stroke=\"#e8eaee\" stroke-dasharray=\"" . ($g ? '4 4' : '0') . "\"/>"
              . "<text x=\"" . ($L - 10) . "\" y=\"" . ($y + 4) . "\" font-size=\"11\" text-anchor=\"end\" fill=\"#8a909a\">" . ($v ? angka_sumbu($v) : '0') . '</text>';
    }
    $cnt = count($data); $slot = ($W - $L - $R) / max(1, $cnt); $bw = min(46, $slot * .72);
    foreach ($labels as $i => $lbl) {
        $v = $vals[$i]; $x = $L + $slot * $i + ($slot - $bw) / 2; $y = $Y($v); $h = max(2, $H - $B - $y);
        $on = (string)$lbl === (string)$sorot;
        $svg .= '<rect x="' . round($x, 1) . '" y="' . round($H - $B - $h, 1) . '" width="' . round($bw, 1) . '" height="' . round($h, 1) . '" rx="7" fill="url(#' . ($on ? 'gs' : 'gb') . $n . ')"><title>' . e($lbl . ': ' . rupiah($v)) . '</title></rect>';
        $svg .= '<text x="' . round($x + $bw / 2, 1) . '" y="' . ($H - 7) . '" font-size="11.5" text-anchor="middle" fill="' . ($on ? '#1b1d1c' : '#8a909a') . '" font-weight="' . ($on ? 600 : 400) . '">' . e($lbl) . '</text>';
        if ($on && $v > 0) {
            $cx = round($x + $bw / 2, 1); $cy = round($H - $B - $h, 1);
            $txt = rupiah($v); $tw = max(96, strlen($txt) * 7.2 + 26); $tx = min(max($cx + 10, $L), $W - $R - $tw); $ty = max(2, $cy - 30);
            $svg .= "<circle cx=\"$cx\" cy=\"$cy\" r=\"6\" fill=\"$c\" stroke=\"#fff\" stroke-width=\"3\"/>"
                  . "<g><rect x=\"$tx\" y=\"$ty\" width=\"$tw\" height=\"38\" rx=\"9\" fill=\"#fff\" stroke=\"#e8eaee\"/>"
                  . "<rect x=\"" . ($tx + 9) . "\" y=\"" . ($ty + 9) . "\" width=\"3\" height=\"20\" rx=\"1.5\" fill=\"$c\"/>"
                  . "<text x=\"" . ($tx + 18) . "\" y=\"" . ($ty + 16) . "\" font-size=\"9.5\" fill=\"#8a909a\">" . e($judulSorot) . "</text>"
                  . "<text x=\"" . ($tx + 18) . "\" y=\"" . ($ty + 30) . "\" font-size=\"12\" font-weight=\"600\" fill=\"#1b1d1c\">" . e($txt) . '</text></g>';
        }
    }
    return $svg . '</svg>';
}
function salam(): string {
    $h = (int)date('G');
    return $h < 11 ? 'Selamat pagi' : ($h < 15 ? 'Selamat siang' : ($h < 18 ? 'Selamat sore' : 'Selamat malam'));
}

require_once __DIR__ . '/laporan.php';
require_once __DIR__ . '/sikendali.php';
require_once __DIR__ . '/notif.php';
require_once __DIR__ . '/gaji.php';
