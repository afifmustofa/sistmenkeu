<?php
/**
 * Impor data pengeluaran dari Excel:
 *  - file MASTER <BULAN>.xlsx apa adanya (sheet LM_DAPUR, LM_LAUNDRY, LM_OPERASIONAL, ATRIBUT, RAKER, MILAD, …)
 *  - template impor standar SISMENKEU (satu baris = satu pengeluaran, bisa banyak bulan)
 * Hasil baca disimpan sementara (JSON) untuk dipratinjau, dipetakan ke akun, lalu disimpan sebagai transaksi.
 */
require_once __DIR__ . '/xlsx_baca.php';
require_once __DIR__ . '/xlsx.php';

const IMP_BULAN = ['januari' => 1, 'februari' => 2, 'maret' => 3, 'april' => 4, 'mei' => 5, 'juni' => 6, 'juli' => 7,
                   'agustus' => 8, 'september' => 9, 'oktober' => 10, 'november' => 11, 'desember' => 12,
                   'jan' => 1, 'feb' => 2, 'febuari' => 2, 'mar' => 3, 'apr' => 4, 'jun' => 6, 'jul' => 7, 'agu' => 8, 'ags' => 8, 'agt' => 8, 'agus' => 8, 'agust' => 8, 'aug' => 8,
                   'sep' => 9, 'sept' => 9, 'okt' => 10, 'oct' => 10, 'nov' => 11, 'nop' => 11, 'des' => 12, 'dec' => 12];
const IMP_STOP = ['biaya', 'dan', 'untuk', 'dari', 'di', 'ke', 'yang', 'periode', 'pembayaran', 'pembelian', 'bayar', 'tim', 'acbs', 'hyr', 'school',
                  'arroyyan', 'abah', 'lm', 'pengeluaran', 'laporan', 'kebutuhan2', 'nilai', 'total', 'by', 'pengajuan', 'the', 'no', 'all'];
const IMP_SINONIM = ['security' => 'satpam', 'sekuriti' => 'satpam', 'sapras' => 'sarpras', 'sarpas' => 'sarpras', 'etoll' => 'toll', 'tol' => 'toll',
                     'housekeeping' => 'keeping', 'berobat' => 'kesehatan', 'obat' => 'kesehatan', 'klinik' => 'kesehatan', 'seragam' => 'seragam', 'buku' => 'buku',
                     'interntet' => 'internet', 'inet' => 'internet', 'wifi' => 'internet', 'lpg' => 'gas', 'pln' => 'listrik', 'b5' => 'b5'];
const IMP_USAHA = '/\b(toko|pt|cv|ud|apotek|apotik|klinik|rs|rsud|pasar|mart|market|shopee|tokopedia|lazada|penerbit|collection|dinas|bengkel|gojek|grab|florist|digital|printing|grafir|book|wedding|catering|bank|pln|indihome|telkom|pertamina|spbu|supplier|agen|depo|bangunan|gasindo|laundry|store)\b/i';

function imp_norm(?string $s): string {
    $s = mb_strtolower((string)$s);
    $s = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $s);
    return trim(preg_replace('/\s+/', ' ', $s));
}
function imp_bulan_kata(string $t): ?int {
    if (isset(IMP_BULAN[$t])) return IMP_BULAN[$t];
    if (strlen($t) >= 3) foreach (IMP_BULAN as $k => $n) if (strlen($k) > 4 && str_starts_with($k, $t)) return $n;   // "septemb"
    return null;
}
/** Token bermakna untuk pencocokan (tanpa kata umum, nama bulan, tahun, angka). */
function imp_token(?string $s): array {
    $out = [];
    foreach (explode(' ', imp_norm($s)) as $t) {
        if ($t === '' || in_array($t, IMP_STOP, true) || imp_bulan_kata($t) || (ctype_digit($t) && $t !== '5')) continue;
        if (strlen($t) < 2) continue;
        $out[IMP_SINONIM[$t] ?? $t] = true;
    }
    return array_keys($out);
}
/** "SEPTEMBER 2026", "Sept - 2026" → 2026-09 */
function imp_bulan_dari_teks(?string $s): ?string {
    if (!preg_match_all('/([a-z]{3,9})\W{0,3}(20\d\d)/', mb_strtolower((string)$s), $m, PREG_SET_ORDER)) return null;
    foreach ($m as $x) if ($n = imp_bulan_kata($x[1])) return sprintf('%04d-%02d', $x[2], $n);
    return null;
}
function imp_is_label_bulan($v): bool {
    return is_string($v) && preg_match('/^([a-z]{3,9})\s*-?\s*(20\d\d)$/i', trim($v), $m) && imp_bulan_kata(strtolower($m[1]));
}
/** Nama sheet tanpa nama bulan/tahun, agar kunci pemetaan sama dari bulan ke bulan. */
function imp_dasar_sheet(string $nama): string {
    $t = array_filter(explode(' ', imp_norm($nama)), fn($x) => $x !== '' && !imp_bulan_kata($x) && !preg_match('/^20\d\d$/', $x));
    return implode(' ', $t);
}

/** Nilai sel tanggal → Y-m-d. Tanggal yang terbalik hari/bulan (mis. 04/09 terbaca 9 April) dibetulkan bila jatuh di bulan laporan. */
function imp_tanggal($v, ?string $bulan): ?string {
    $y = $mo = $d = null;
    if ($v instanceof DateTimeInterface) { $y = (int)$v->format('Y'); $mo = (int)$v->format('n'); $d = (int)$v->format('j'); $sel = true; }
    elseif (is_float($v) && $v > 30000 && $v < 80000) { $dt = (new DateTimeImmutable('1899-12-30'))->modify('+' . (int)$v . ' day'); return imp_tanggal($dt, $bulan); }
    elseif (is_string($v) && preg_match('/^(\d{1,2})\s*[\/\-.]\s*(\d{1,2})\s*[\/\-.]\s*(\d{2,4})$/', trim($v), $m)) { $d = (int)$m[1]; $mo = (int)$m[2]; $y = (int)$m[3]; if ($y < 100) $y += 2000; $sel = false; }
    elseif (is_string($v) && preg_match('/^(\d{4})-(\d{2})-(\d{2})/', trim($v), $m)) { $y = (int)$m[1]; $mo = (int)$m[2]; $d = (int)$m[3]; $sel = false; }
    else return null;
    if ($bulan && !empty($sel) && sprintf('%04d-%02d', $y, $mo) !== $bulan && $d <= 12 && sprintf('%04d-%02d', $y, $d) === $bulan) [$mo, $d] = [$d, $mo];
    if (!checkdate($mo, $d, $y) || $y < 2000 || $y > 2100) return null;
    return sprintf('%04d-%02d-%02d', $y, $mo, $d);
}
function imp_angka($v): ?float {
    if (is_float($v) || is_int($v)) return (float)$v;
    if (is_string($v) && preg_match('/^-?\s*(rp\.?)?\s*[\d.,]+$/i', trim($v))) return parse_num(preg_replace('/rp\.?/i', '', $v));
    return null;
}

// ---------------------------------------------------------------------------
//  Konteks pencocokan: pos, akun, vendor yang dikenal
// ---------------------------------------------------------------------------
function imp_konteks(): array {
    static $k = null;
    if ($k) return $k;
    $pos = rows('SELECT id, kode, nama FROM pos WHERE aktif = 1 ORDER BY urutan, id');
    $akun = rows('SELECT a.id, a.pos_id, a.grup, a.nama FROM akun a JOIN pos p ON p.id = a.pos_id WHERE a.aktif = 1 AND p.aktif = 1 ORDER BY p.urutan, a.urutan, a.id');
    foreach ($akun as &$a) { $a['t_nama'] = imp_token($a['nama']); $a['t_grup'] = imp_token($a['grup']); }
    unset($a);
    $vendor = [];
    foreach (rows("SELECT DISTINCT vendor FROM transaksi WHERE vendor IS NOT NULL AND vendor <> ''") as $r) $vendor[imp_norm($r['vendor'])] = true;
    $peta = [];
    foreach (rows('SELECT kunci, akun_id FROM impor_peta') as $r) $peta[$r['kunci']] = (int)$r['akun_id'];
    return $k = compact('pos', 'akun', 'vendor', 'peta');
}
/** Tebak pos dari nama sheet / judul blok (kata yang jarang dipakai nama pos lain berbobot lebih). */
function imp_tebak_pos(string $teks): ?int {
    $tok = imp_token($teks); if (!$tok) return null;
    $pos = imp_konteks()['pos']; $df = []; $pt = [];
    foreach ($pos as $p) { $pt[$p['id']] = imp_token($p['nama'] . ' ' . $p['kode']); foreach ($pt[$p['id']] as $t) $df[$t] = ($df[$t] ?? 0) + 1; }
    $best = null; $bs = 0.0; $bl = 99;
    foreach ($pos as $p) {
        $s = 0.0; foreach (array_intersect($tok, $pt[$p['id']]) as $t) $s += 1 / $df[$t];
        if ($s > $bs + 1e-9 || (abs($s - $bs) < 1e-9 && $s > 0 && count($pt[$p['id']]) < $bl)) { $best = (int)$p['id']; $bs = $s; $bl = count($pt[$p['id']]); }
    }
    return $bs > 0 ? $best : null;
}
/**
 * Tebak akun dari teks bagian Excel. Bobot kata: judul sub-bagian 3, judul bagian 2, kelompok & uraian 1.
 * Skor akun = bobot kata nama akun yang cocok (−2 per kata nama yang tidak ada) + bobot kata grup yang cocok (−1 per kata grup yang tidak ada).
 */
function imp_tebak_akun(?int $posId, array $bobot): ?int {
    $best = null; $bs = null;
    foreach (imp_konteks()['akun'] as $a) {
        if ($posId && (int)$a['pos_id'] !== $posId) continue;
        $skor = 0; $cocok = 0;
        foreach ($a['t_nama'] as $t) { if (isset($bobot[$t])) { $skor += $bobot[$t]; $cocok += $bobot[$t]; } else $skor -= 2; }
        foreach (array_diff($a['t_grup'], $a['t_nama']) as $t) { if (isset($bobot[$t])) { $skor += $bobot[$t]; $cocok += $bobot[$t]; } else $skor -= 1; }
        if (!$cocok) continue;
        $s = [$skor, $cocok];
        if ($bs === null || $s > $bs) { $bs = $s; $best = (int)$a['id']; }
    }
    return $best;
}
function imp_bobot(array $bagian): array {
    $w = [];
    foreach ($bagian as [$teks, $b]) foreach (imp_token($teks) as $t) $w[$t] = max($w[$t] ?? 0, $b);
    return $w;
}
/** Kunci pemetaan per uraian (tanpa angka/bulan) dan per bagian. */
function imp_kunci_uraian(string $dasar, string $uraian): string { return mb_substr('U:' . $dasar . '|' . implode(' ', array_filter(explode(' ', imp_norm($uraian)), fn($t) => !preg_match('/\d/', $t) && !imp_bulan_kata($t))), 0, 190); }

/** Pisahkan isi kolom KETERANGAN menjadi vendor / PIC / keterangan. */
function imp_pisah_ket(?string $t, bool $gaji): array {
    $t = trim((string)$t); $v = $p = $k = null;
    if ($t === '') return [null, null, null];
    if (preg_match('/^(.*?)\s*\((.+)\)\s*$/', $t, $m) && $m[1] !== '') { $t = $m[1]; $k = $m[2]; }
    $n = imp_norm($t);
    if ($gaji) $p = $t;
    elseif (preg_match('/%|^pos\s*\d|rincian|terlampir|^lpj$|^\d+\s*(orang|org|karyawan|pcs|unit)|^mobil\b|^nilai\b/i', $t)) $k = trim($t . ($k ? ' (' . $k . ')' : ''));
    elseif (isset(imp_konteks()['vendor'][$n]) || preg_match(IMP_USAHA, $t)) $v = $t;
    elseif (preg_match('/^[A-Z][a-z]+$/', $t)) $p = $t;            // satu nama orang, mis. "Deny"
    else $k = trim($t . ($k ? ' (' . $k . ')' : ''));
    return [$v, $p, $k];
}

// ---------------------------------------------------------------------------
//  Baca file MASTER apa adanya
// ---------------------------------------------------------------------------
function imp_baca_master(array $book, string $namaFile, ?string $bulanPaksa = null): array {
    $info = []; $cek = []; $baris = []; $siswa = null; $ringkasan = [];
    // Bulan laporan
    $bulan = $bulanPaksa;
    if (!$bulan) foreach ($book as $nm => $rows) {
        if (!str_starts_with(imp_norm($nm), 'master')) continue;
        foreach (array_slice($rows, 0, 8, true) as $r) foreach ($r as $v) if (is_string($v) && ($b = imp_bulan_dari_teks($v))) { $bulan = $b; break 3; }
    }
    if (!$bulan) foreach (array_keys($book) as $nm) if ($b = imp_bulan_dari_teks($nm)) { $bulan = $b; break; }
    if (!$bulan) $bulan = imp_bulan_dari_teks(str_replace(['_', '.'], ' ', $namaFile));
    if (!$bulan) foreach ($book as $rows) { foreach (array_slice($rows, 0, 10, true) as $r) foreach ($r as $v) if (is_string($v) && ($b = imp_bulan_dari_teks($v))) { $bulan = $b; break 3; } }
    if (!$bulan) throw new RuntimeException('Bulan laporan tidak terbaca dari file. Pilih bulannya secara manual lalu unggah ulang.');

    foreach ($book as $nama => $rows) {
        $nn = imp_norm($nama);
        foreach ($rows as $r) foreach ($r as $v) if (is_string($v) && preg_match('/jumlah\s+siswa\D{0,5}(\d{2,5})/i', $v, $m)) $siswa ??= (int)$m[1];
        if (str_starts_with($nn, 'master')) { $ringkasan = imp_baca_ringkasan($rows); continue; }
        if (preg_match('/\b(aset|asset)\b/', $nn)) { $info[] = "Sheet \"$nama\" dilewati: pembelian aset dicatat lewat menu Register Aset."; continue; }
        $hasil = imp_baca_sheet_rincian($nama, $rows, $bulan);
        if (!$hasil['baris'] && $hasil['grand'] === null) { $info[] = "Sheet \"$nama\" tidak berisi tabel pengeluaran yang dikenali, dilewati."; continue; }
        if ($hasil['nol']) $info[] = "Sheet \"$nama\": {$hasil['nol']} baris bernilai Rp 0 dilewati (kemungkinan belum diisi atau rumusnya merujuk file lain yang tidak ikut).";
        $baris = array_merge($baris, $hasil['baris']);
        $cek[] = ['sheet' => $nama, 'n' => count($hasil['baris']), 'total' => array_sum(array_column($hasil['baris'], 'biaya')), 'grand' => $hasil['grand'], 'pos_id' => $hasil['pos_id']];
    }
    if (!$baris) throw new RuntimeException('Tidak ada baris pengeluaran yang terbaca. Pastikan ini file MASTER (sheet LM_DAPUR, LM_OPERASIONAL, …) atau gunakan template impor.');
    imp_terapkan_peta($baris);
    return ['jenis' => 'master', 'file' => $namaFile, 'bulan' => [$bulan], 'baris' => $baris, 'cek' => $cek, 'ringkasan' => $ringkasan,
            'periode' => [$bulan => ['siswa' => $siswa, 'hari' => null]], 'info' => $info];
}

function imp_baca_sheet_rincian(string $nama, array $rows, string $bulan): array {
    $dasar = imp_dasar_sheet($nama);
    $posId = imp_tebak_pos($dasar);
    $col = null; $section = null; $stack = []; $segar = false; $grup = null; $lastTgl = null; $lastVendor = null; $grand = null; $nol = 0;
    $out = [];
    foreach ($rows as $no => $r) {
        // buang label bulan ("SEPTEMBER - 2026") di kolom mana pun
        foreach ($r as $c => $v) if (imp_is_label_bulan($v)) unset($r[$c]);
        if (!$r) continue;
        // baris header tabel
        $h = [];
        foreach ($r as $c => $v) if (is_string($v)) $h[imp_norm($v)] = $c;
        if (isset($h['uraian']) && (isset($h['biaya']) || isset($h['jumlah']) || isset($h['total']))) {
            $col = ['uraian' => $h['uraian'], 'biaya' => $h['biaya'] ?? $h['jumlah'] ?? $h['total']];
            foreach ($h as $k => $c) {
                if ($k === 'no') $col['no'] = $c;
                elseif (str_starts_with($k, 'tanggal') || $k === 'tgl') $col['tgl'] = $c;
                elseif ($k === 'qty' || $k === 'jumlah unit' || $k === 'vol') $col['qty'] = $c;
                elseif ($k === 'satuan') $col['satuan'] = $c;
                elseif ($k === 'harga' || str_starts_with($k, 'harga satuan')) $col['harga'] = $c;
                elseif ($k === 'oleh' || $k === 'pic') $col['oleh'] = $c;
                elseif (str_starts_with($k, 'keterangan') || $k === 'ket') $col['ket'] = $c;
                elseif (str_contains($k, 'lokasi') || $k === 'vendor' || $k === 'toko') $col['lokasi'] = $c;
            }
            $col['no'] ??= max(0, $col['uraian'] - 2);
            continue;
        }
        // judul bagian: "A" + "KEBUTUHAN POKOK"
        $sec = null;
        foreach ($r as $c => $v) if (is_string($v) && preg_match('/^[A-Z]\.?$/', $v) && isset($r[$c + 1]) && is_string($r[$c + 1])) { $sec = $r[$c + 1]; break; }
        if ($sec !== null) { $section = $sec; $stack = []; $segar = false; $grup = null; $lastTgl = null; $lastVendor = null; continue; }
        if (!$col) continue;

        $ur = $r[$col['uraian']] ?? null; $ur = is_string($ur) ? $ur : (is_float($ur) ? null : $ur);
        $bRaw = $r[$col['biaya']] ?? null;
        $b = imp_angka($bRaw);
        $galat = is_string($bRaw) && str_starts_with($bRaw, '#') ? 'biaya berisi galat Excel ' . $bRaw . '; perbaiki rumusnya di file' : null;
        $tgV = isset($col['tgl']) ? ($r[$col['tgl']] ?? null) : null;
        $noV = $r[$col['no']] ?? null;
        $qty = isset($col['qty']) ? imp_angka($r[$col['qty']] ?? null) : null;

        // baris total akhir sheet
        if (is_string($ur) && preg_match('/^(grand\s*total|total\s+keseluruhan|jumlah\s+total)\b/i', $ur)) {
            $grand = $b ?? (($x = array_filter($r, 'is_float')) ? (float)reset($x) : null);
            break;
        }
        if (is_string($ur) && preg_match('/^(sub\s*total|total|jumlah)\b\s*:?\s*$/i', $ur)) continue;

        // label sub-bagian di kolom NO ("TAGIHAN GAS", "GURU ACBS", "WISMA TAMU")
        if (is_string($noV) && !is_numeric($noV) && !$b && ($ur === null || $ur === '')) {
            if ($segar && $stack) $stack[] = $noV; elseif ($stack) $stack[count($stack) - 1] = $noV; else $stack[] = $noV;
            $segar = true; $grup = null; $lastTgl = null; $lastVendor = null;
            continue;
        }
        if (is_string($noV) && !is_numeric($noV) && $ur === null) continue;
        if ($ur === null || $ur === '') continue;                   // baris subtotal (hanya angka)
        $tgl = imp_tanggal($tgV, $bulan);
        if ((is_float($bRaw) || is_int($bRaw)) && !$b) { $nol++; continue; }   // baris bernilai 0 (belum diisi)
        if (!$b && !$galat) {                                       // kelompok: "Beras", "Seragam"
            if (!$tgl && !$qty) { $grup = $ur; $segar = false; $lastTgl = null; $lastVendor = null; }
            continue;
        }
        $segar = false;
        // pengeluaran
        if ($tgl) $lastTgl = $tgl; else $tgl = $lastTgl;
        $isGaji = (bool)preg_match('/gaji/i', $section . ' ' . implode(' ', $stack));
        [$vendor, $pic, $ket] = imp_pisah_ket(isset($col['ket']) && is_string($r[$col['ket']] ?? null) ? $r[$col['ket']] : null, $isGaji);
        if (isset($col['lokasi']) && is_string($r[$col['lokasi']] ?? null)) $vendor = $vendor ?: $r[$col['lokasi']];
        if (isset($col['oleh']) && is_string($r[$col['oleh']] ?? null)) $pic = $pic ?: $r[$col['oleh']];
        if ($vendor) $lastVendor = $vendor; elseif ($tgV === null && $lastVendor) $vendor = $lastVendor;
        $harga = isset($col['harga']) ? imp_angka($r[$col['harga']] ?? null) : null;
        $sat = isset($col['satuan']) && is_string($r[$col['satuan']] ?? null) ? $r[$col['satuan']] : null;
        $persen = 100.0; $b = (float)$b;
        if ($qty && $harga && $b) {
            $p = $b / ($qty * $harga) * 100;
            if (abs($p - 100) < 0.01) $persen = 100.0;
            elseif ($p > 0 && $p < 100) $persen = round($p, 2);
            else $harga = null;
        } else { if (!$qty) $harga = null; }
        $label = trim(implode(' › ', array_filter([$section ? trim($section) : null, ...array_map('trim', $stack)])));
        $out[] = [
            'sheet' => $nama, 'row' => $no, 'bulan' => $bulan, 'tanggal' => $tgl, 'pos_id' => $posId,
            'kunci' => mb_substr('L:' . $dasar . '|' . imp_norm($label), 0, 190), 'kunci_u' => imp_kunci_uraian($dasar, $ur),
            'bagian' => $label ?: '(tanpa judul bagian)',
            'bobot' => imp_bobot([[$section, 2], ...array_map(fn($s) => [$s, 3], $stack), [$grup, 1], [$ur, 1]]),
            'sub' => $grup ? mb_substr(trim($grup), 0, 100) : null, 'uraian' => mb_substr(trim($ur), 0, 255),
            'qty' => $qty, 'satuan' => $sat ? mb_substr($sat, 0, 30) : null, 'harga' => $harga, 'persen' => $persen, 'biaya' => round($b, 2),
            'pic' => $pic ? mb_substr($pic, 0, 100) : null, 'vendor' => $vendor ? mb_substr($vendor, 0, 150) : null, 'ket' => $ket ? mb_substr($ket, 0, 255) : null,
            'galat' => $galat,
        ];
    }
    return ['baris' => $out, 'grand' => $grand, 'pos_id' => $posId, 'nol' => $nol];
}

/** Sheet MASTER: total per blok pos ("DAPUR … Total") untuk dicocokkan. */
function imp_baca_ringkasan(array $rows): array {
    $out = []; $judul = null;
    foreach ($rows as $r) {
        $teks = null; $angka = null;
        foreach ($r as $c => $v) { if (is_string($v) && $teks === null) $teks = $v; elseif (is_float($v) && $angka === null && $teks !== null) $angka = $v; }
        if ($teks === null) continue;
        $n = imp_norm($teks);
        $sebelah = array_values(array_filter($r, 'is_string'));
        if (isset($sebelah[1]) && imp_bulan_kata(imp_norm($sebelah[1]))) { $judul = $teks; continue; }   // "DAPUR | SEP"
        if ($n === 'total pengeluaran' && $angka !== null) { $out[] = ['judul' => 'Total pengeluaran', 'pos_id' => 0, 'total' => $angka]; continue; }
        if ($n === 'total' && $judul && $angka) { $out[] = ['judul' => trim($judul), 'pos_id' => imp_tebak_pos($judul), 'total' => $angka]; $judul = null; }
    }
    return $out;
}

/** Pasang akun: pemetaan uraian → pemetaan bagian → tebakan. */
function imp_terapkan_peta(array &$baris): void {
    $peta = imp_konteks()['peta'];
    $tebakBagian = [];
    foreach ($baris as &$b) {
        $b['tebak'] = imp_tebak_akun($b['pos_id'], $b['bobot'] ?? []);
        if ($b['tebak']) $tebakBagian[$b['kunci']][$b['tebak']] = ($tebakBagian[$b['kunci']][$b['tebak']] ?? 0) + 1;
    }
    unset($b);
    $bagian = [];
    foreach ($tebakBagian as $k => $cnt) { arsort($cnt); $bagian[$k] = (int)array_key_first($cnt); }
    foreach ($baris as &$b) {
        $kb = $peta[$b['kunci']] ?? null;
        $b['akun_bagian'] = $kb ?: ($bagian[$b['kunci']] ?? null);
        $b['asal_bagian'] = $kb ? 'tersimpan' : ($b['akun_bagian'] ? 'tebakan' : '');
        $ku = $peta[$b['kunci_u']] ?? null;
        $b['akun_baris'] = $ku ?: (!$kb && $b['tebak'] && $b['tebak'] !== $b['akun_bagian'] ? $b['tebak'] : null);
        unset($b['bobot']);
    }
}

// ---------------------------------------------------------------------------
//  Template impor standar
// ---------------------------------------------------------------------------
const IMP_KOLOM_TEMPLATE = ['Bulan', 'Tanggal', 'Pos', 'Akun', 'Sub-kelompok', 'Uraian', 'Qty', 'Satuan', 'Harga', 'Persen', 'Biaya', 'PIC', 'Vendor', 'Keterangan'];

function imp_cocok_akun(?string $pos, ?string $akun): ?int {
    $np = imp_norm($pos); $na = imp_norm(str_replace('›', ' ', (string)$akun));
    if ($na === '') return null;
    $kand = [];
    foreach (imp_konteks()['akun'] as $a) {
        $label = imp_norm(($a['grup'] ? $a['grup'] . ' ' : '') . $a['nama']);
        if ($na === $label || $na === imp_norm($a['nama'])) $kand[] = $a;
    }
    if (count($kand) > 1 && $np !== '') {
        $posIds = array_map(fn($p) => (int)$p['id'], array_filter(imp_konteks()['pos'], fn($p) => imp_norm($p['nama']) === $np || imp_norm($p['kode']) === $np));
        $kand = array_values(array_filter($kand, fn($a) => in_array((int)$a['pos_id'], $posIds, true))) ?: $kand;
        // label lengkap (grup + nama) lebih diutamakan
    }
    if (count($kand) > 1) { $penuh = array_values(array_filter($kand, fn($a) => imp_norm(($a['grup'] ? $a['grup'] . ' ' : '') . $a['nama']) === $na)); if (count($penuh) === 1) $kand = $penuh; }
    return count($kand) === 1 ? (int)$kand[0]['id'] : null;
}

function imp_baca_template(array $book, string $namaFile): array {
    $baris = []; $periode = []; $info = []; $col = null; $sheetNama = null;
    foreach ($book as $nama => $rows) {
        $nn = imp_norm($nama);
        if ($nn === 'periode') {
            $hc = null;
            foreach ($rows as $r) {
                if (!$hc) { foreach ($r as $c => $v) if (is_string($v)) $hc[imp_norm($v)] = $c; if (!isset($hc['bulan'])) $hc = null; continue; }
                $bl = imp_bulan_sel($r[$hc['bulan']] ?? null); if (!$bl) continue;
                $periode[$bl] = ['siswa' => ($x = imp_angka(isset($hc['jumlah siswa']) ? ($r[$hc['jumlah siswa']] ?? null) : null)) ? (int)$x : null,
                                 'hari' => ($x = imp_angka(isset($hc['jumlah hari']) ? ($r[$hc['jumlah hari']] ?? null) : null)) ? (int)$x : null];
            }
            continue;
        }
        if ($col) continue;
        foreach ($rows as $no => $r) {
            if (!$col) {
                $h = []; foreach ($r as $c => $v) if (is_string($v)) $h[imp_norm($v)] = $c;
                if (isset($h['uraian'], $h['biaya'], $h['akun'])) { $col = $h; $sheetNama = $nama; }
                continue;
            }
            $g = fn($k) => isset($col[$k]) ? ($r[$col[$k]] ?? null) : null;
            $ur = $g('uraian'); $b = imp_angka($g('biaya'));
            $qty = imp_angka($g('qty')); $harga = imp_angka($g('harga')); $persen = imp_angka($g('persen'));
            if ($persen !== null && $persen > 0 && $persen <= 1) $persen *= 100;            // 0,6 → 60%
            if ($ur === null && $b === null) continue;
            $tglRaw = $g('tanggal');
            $bulan = imp_bulan_sel($g('bulan'));
            $tgl = imp_tanggal($tglRaw, $bulan);
            if (!$bulan && $tgl) $bulan = substr($tgl, 0, 7);
            if (($b === null || $b == 0) && $qty && $harga) $b = round($qty * $harga * ($persen ?: 100) / 100, 2);
            $err = [];
            if (!$bulan) $err[] = 'bulan kosong/tidak dikenali';
            if (!is_string($ur) || trim($ur) === '') $err[] = 'uraian kosong';
            if (!$b) $err[] = 'biaya kosong';
            $akunTeks = is_string($g('akun')) ? $g('akun') : null; $posTeks = is_string($g('pos')) ? $g('pos') : null;
            $aid = imp_cocok_akun($posTeks, $akunTeks);
            $s = fn($k, $n) => is_string($x = $g($k)) || is_float($x) ? mb_substr(trim((string)$x), 0, $n) : null;
            $baris[] = [
                'sheet' => $nama, 'row' => $no, 'bulan' => $bulan, 'tanggal' => $tgl, 'pos_id' => null,
                'kunci' => mb_substr('T:' . imp_norm($posTeks) . '|' . imp_norm($akunTeks), 0, 190), 'kunci_u' => null,
                'bagian' => trim(($posTeks ? $posTeks . ' › ' : '') . ($akunTeks ?: '(akun kosong)')),
                'sub' => $s('sub kelompok', 100), 'uraian' => mb_substr(trim((string)$ur), 0, 255),
                'qty' => $qty, 'satuan' => $s('satuan', 30), 'harga' => $qty ? $harga : null, 'persen' => $persen ?: 100.0, 'biaya' => round((float)$b, 2),
                'pic' => $s('pic', 100), 'vendor' => $s('vendor', 150), 'ket' => $s('keterangan', 255),
                'akun_bagian' => $aid ?: (imp_konteks()['peta']['T:' . imp_norm($posTeks) . '|' . imp_norm($akunTeks)] ?? null), 'asal_bagian' => $aid ? 'tepat' : '', 'akun_baris' => null,
                'galat' => $err ? implode(', ', $err) : null,
            ];
        }
    }
    if (!$col) throw new RuntimeException('Kolom template tidak ditemukan. Baris judul harus memuat kolom Bulan, Tanggal, Pos, Akun, Uraian, Biaya. Unduh template dari halaman ini.');
    if (!$baris) throw new RuntimeException('Template belum berisi data pengeluaran.');
    $bulan = array_values(array_unique(array_filter(array_column($baris, 'bulan')))); sort($bulan);
    foreach ($baris as $b) if ($b['bulan'] && !isset($periode[$b['bulan']])) $periode[$b['bulan']] = ['siswa' => null, 'hari' => null];
    return ['jenis' => 'template', 'file' => $namaFile, 'bulan' => $bulan, 'baris' => $baris, 'cek' => [], 'ringkasan' => [], 'periode' => $periode, 'info' => $info];
}
function imp_bulan_sel($v): ?string {
    if ($v instanceof DateTimeInterface) return $v->format('Y-m');
    if (is_float($v) && $v > 30000) return (new DateTimeImmutable('1899-12-30'))->modify('+' . (int)$v . ' day')->format('Y-m');
    if (!is_string($v)) return null;
    $v = trim($v);
    if (preg_match('/^(20\d\d)[-\/.](\d{1,2})$/', $v, $m) && $m[2] >= 1 && $m[2] <= 12) return sprintf('%04d-%02d', $m[1], $m[2]);
    if (preg_match('/^(\d{1,2})[-\/.](20\d\d)$/', $v, $m) && $m[1] >= 1 && $m[1] <= 12) return sprintf('%04d-%02d', $m[2], $m[1]);
    return imp_bulan_dari_teks($v);
}

/** Deteksi jenis file lalu baca. */
function imp_baca_file(string $path, string $namaFile, ?string $bulanPaksa): array {
    $GLOBALS['xlsx_rumus_kosong'] = 0;
    $book = xlsx_baca($path);
    if (!$book) throw new RuntimeException('File Excel kosong.');
    if ($GLOBALS['xlsx_rumus_kosong'] > 0) throw new RuntimeException('File ini menyimpan ' . $GLOBALS['xlsx_rumus_kosong'] . ' rumus tanpa hasil hitungnya (biasanya karena dibuat oleh aplikasi lain). Buka file di Microsoft Excel atau Google Sheets, simpan ulang sebagai .xlsx, lalu unggah lagi.');
    foreach ($book as $rows) foreach (array_slice($rows, 0, 15, true) as $r) {
        $h = []; foreach ($r as $v) if (is_string($v)) $h[imp_norm($v)] = true;
        if (isset($h['uraian'], $h['biaya'], $h['akun'])) return imp_baca_template($book, $namaFile);
    }
    return imp_baca_master($book, $namaFile, $bulanPaksa);
}

// ---------------------------------------------------------------------------
//  Penyimpanan sementara (pratinjau)
// ---------------------------------------------------------------------------
function imp_dir(): string { $d = UPLOAD_DIR . '/impor'; if (!is_dir($d)) mkdir($d, 0755, true); return $d; }
function imp_simpan_sementara(array $data): string {
    foreach (glob(imp_dir() . '/*.json') ?: [] as $f) if (filemtime($f) < time() - 86400) @unlink($f);   // bersihkan yang > 1 hari
    $t = bin2hex(random_bytes(12));
    $data['token'] = $t; $data['uid'] = $_SESSION['uid'] ?? null; $data['dibuat'] = now();
    file_put_contents(imp_dir() . "/$t.json", json_encode($data, JSON_UNESCAPED_UNICODE));
    return $t;
}
function imp_ambil_sementara(string $t): ?array {
    if (!preg_match('/^[0-9a-f]{24}$/', $t) || !is_file($f = imp_dir() . "/$t.json")) return null;
    $d = json_decode((string)file_get_contents($f), true);
    return is_array($d) ? $d : null;
}
function imp_perbarui_sementara(string $t, array $d): void {
    if (preg_match('/^[0-9a-f]{24}$/', $t) && is_file($f = imp_dir() . "/$t.json")) file_put_contents($f, json_encode($d, JSON_UNESCAPED_UNICODE));
}
function imp_hapus_sementara(string $t): void { if (preg_match('/^[0-9a-f]{24}$/', $t)) @unlink(imp_dir() . "/$t.json"); }

/** Data yang sudah ada di bulan tsb (di luar hasil impor sebelumnya). */
function imp_data_bulan(string $bulan): array {
    $r = row("SELECT COUNT(*) n, COALESCE(SUM(biaya),0) t, SUM(sumber_ref LIKE 'imp:%') ni, COALESCE(SUM(CASE WHEN sumber_ref LIKE 'imp:%' THEN biaya END),0) ti,
                     SUM(sumber IN ('sk_pengajuan','sk_kas')) nsk FROM transaksi WHERE bulan = ?", [$bulan]);
    return ['n' => (int)$r['n'] - (int)$r['ni'], 't' => (float)$r['t'] - (float)$r['ti'], 'ni' => (int)$r['ni'], 'ti' => (float)$r['ti'], 'nsk' => (int)$r['nsk'], 'tutup' => bulan_tutup($bulan)];
}

/**
 * Simpan hasil impor. $akunBagian: kunci bagian → akun_id; $akunBaris: index → akun_id (0 = ikut bagian); $ikut: index → bool.
 * @throws RuntimeException
 */
function imp_simpan(array $d, array $akunBagian, array $akunBaris, array $ikut, bool $ganti, array $me): array {
    $akunValid = []; foreach (imp_konteks()['akun'] as $a) $akunValid[(int)$a['id']] = (int)$a['pos_id'];
    $siap = [];
    foreach ($d['baris'] as $i => $b) {
        if (empty($ikut[$i])) continue;
        if (!empty($b['galat'])) throw new RuntimeException('Baris ' . $b['row'] . ' (' . $b['sheet'] . '): ' . $b['galat'] . '. Perbaiki di file lalu unggah ulang, atau jangan ikutkan baris ini.');
        $aid = (int)($akunBaris[$i] ?? 0) ?: (int)($akunBagian[$b['kunci']] ?? 0);
        if (!isset($akunValid[$aid])) throw new RuntimeException('Akun belum dipilih untuk "' . $b['uraian'] . '" (' . $b['bagian'] . ').');
        $siap[] = $b + ['akun_id' => $aid, 'pos_final' => $akunValid[$aid], 'idx' => $i];
    }
    if (!$siap) throw new RuntimeException('Tidak ada baris yang diikutkan.');
    $bulanList = array_values(array_unique(array_column($siap, 'bulan')));
    foreach ($bulanList as $bl) wajib_buka($bl);

    db()->beginTransaction();
    try {
        $dihapus = 0;
        if ($ganti) foreach ($bulanList as $bl) {
            $dihapus += q("DELETE FROM transaksi WHERE bulan = ? AND sumber_ref LIKE 'imp:%' AND sumber = 'manual'", [$bl])->rowCount();
        }
        q('INSERT INTO impor_batch (nama_file, jenis, bulan, n, total, status, dibuat_oleh, created_at) VALUES (?,?,?,?,?,?,?,?)',
          [mb_substr($d['file'], 0, 200), $d['jenis'], implode(',', $bulanList), count($siap), array_sum(array_column($siap, 'biaya')), 'aktif', $me['id'], now()]);
        $bid = (int)db()->lastInsertId();
        $verif = status_verif_baru();
        $n = 0;
        foreach ($siap as $b) {
            $prefix = 'TRX-' . str_replace('-', '', substr($b['bulan'], 2)) . '-';
            $no = nomor_baru('transaksi', 'no_bukti', $prefix);
            q('INSERT INTO transaksi (no_bukti, bulan, tanggal, pos_id, akun_id, subkelompok, uraian, qty, satuan, harga, persen, biaya, pic, vendor, keterangan,
                                      sumber, sumber_ref, sumber_info, status_bayar, tgl_bayar, status_verif, dibuat_oleh, created_at)
               VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
              [$no, $b['bulan'], $b['tanggal'], $b['pos_final'], $b['akun_id'], $b['sub'], $b['uraian'], $b['qty'], $b['satuan'], $b['harga'], $b['persen'], $b['biaya'],
               $b['pic'], $b['vendor'], $b['ket'], 'manual', 'imp:' . $bid . ':' . (++$n), mb_substr('Impor ' . $d['file'] . ' · ' . $b['sheet'] . ' baris ' . $b['row'], 0, 255),
               'dibayar', $b['tanggal'], $verif, $me['id'], now()]);
            riwayat((int)db()->lastInsertId(), 'buat', null);
        }
        // simpan pemetaan agar bulan berikutnya otomatis
        $pakaiBagian = []; $perUraian = [];
        foreach ($siap as $b) {
            $ab = (int)($akunBagian[$b['kunci']] ?? 0);
            if ($ab) $pakaiBagian[$b['kunci']] = $ab;
            if (!empty($b['kunci_u'])) $perUraian[$b['kunci_u']][$b['akun_id'] === $ab ? 0 : $b['akun_id']] = true;
        }
        // uraian yang selalu masuk akun berbeda dari bagiannya diingat; selain itu ikut bagian
        foreach ($perUraian as $k => $set) {
            if (count($set) === 1 && !isset($set[0])) q('INSERT INTO impor_peta (kunci, akun_id, diubah_at) VALUES (?,?,?) ON DUPLICATE KEY UPDATE akun_id = VALUES(akun_id), diubah_at = VALUES(diubah_at)', [$k, array_key_first($set), now()]);
            else q('DELETE FROM impor_peta WHERE kunci = ?', [$k]);
        }
        foreach ($pakaiBagian as $k => $aid) q('INSERT INTO impor_peta (kunci, akun_id, diubah_at) VALUES (?,?,?) ON DUPLICATE KEY UPDATE akun_id = VALUES(akun_id), diubah_at = VALUES(diubah_at)', [$k, $aid, now()]);
        // jumlah siswa / hari
        foreach ($d['periode'] ?? [] as $bl => $p) {
            if (!in_array($bl, $bulanList, true)) continue;
            $ada = row('SELECT * FROM periode WHERE bulan = ?', [$bl]);
            if (!$ada) q('INSERT INTO periode (bulan, jumlah_siswa, jumlah_hari, status) VALUES (?,?,?,?)', [$bl, $p['siswa'] ?: null, $p['hari'] ?: null, 'buka']);
            else {
                if ($p['siswa'] && !$ada['jumlah_siswa']) q('UPDATE periode SET jumlah_siswa = ? WHERE bulan = ?', [$p['siswa'], $bl]);
                if ($p['hari'] && !$ada['jumlah_hari']) q('UPDATE periode SET jumlah_hari = ? WHERE bulan = ?', [$p['hari'], $bl]);
            }
        }
        if ($ganti) q("UPDATE impor_batch SET status = 'diganti' WHERE id <> ? AND status = 'aktif' AND NOT EXISTS (SELECT 1 FROM transaksi t WHERE t.sumber_ref LIKE CONCAT('imp:', impor_batch.id, ':%'))", [$bid]);
        db()->commit();
    } catch (Throwable $e) { db()->rollBack(); throw $e; }
    $tot = array_sum(array_column($siap, 'biaya'));
    log_act('Impor ' . count($siap) . ' pengeluaran dari ' . $d['file'] . ' (' . implode(', ', array_map('bulan_label', $bulanList)) . ', ' . rupiah($tot) . ')', 'impor', $bid);
    return ['batch' => $bid, 'n' => count($siap), 'total' => $tot, 'bulan' => $bulanList, 'dihapus' => $dihapus, 'verif' => $verif];
}

/** Batalkan satu impor: hapus transaksi hasil impor tsb (yang bulannya belum tutup buku). @throws RuntimeException */
function imp_batalkan(int $bid, array $me): int {
    $b = row('SELECT * FROM impor_batch WHERE id = ?', [$bid]);
    if (!$b || $b['status'] !== 'aktif') throw new RuntimeException('Impor tidak ditemukan atau sudah dibatalkan.');
    foreach (array_unique(array_column(rows("SELECT DISTINCT bulan FROM transaksi WHERE sumber_ref LIKE ?", ['imp:' . $bid . ':%']), 'bulan')) as $bl) wajib_buka($bl);
    db()->beginTransaction();
    try {
        $ids = array_column(rows("SELECT id FROM transaksi WHERE sumber_ref LIKE ?", ['imp:' . $bid . ':%']), 'id');
        foreach ($ids as $id) { $lama = row('SELECT * FROM transaksi WHERE id = ?', [$id]); q('DELETE FROM transaksi WHERE id = ?', [$id]); riwayat((int)$id, 'hapus', $lama); }
        q("UPDATE impor_batch SET status = 'batal', dibatalkan_oleh = ?, dibatalkan_at = ? WHERE id = ?", [$me['id'], now(), $bid]);
        db()->commit();
    } catch (Throwable $e) { db()->rollBack(); throw $e; }
    log_act('Batalkan impor ' . $b['nama_file'] . ': ' . count($ids) . ' pengeluaran dihapus', 'impor', $bid);
    return count($ids);
}

/** File template impor (.xlsx) berisi daftar akun & contoh. */
function imp_template_xlsx(): Xlsx {
    $x = new Xlsx();
    $s = $x->sheet('Pengeluaran')->cols([10, 12, 22, 40, 18, 48, 7, 9, 13, 8, 15, 14, 22, 28]);
    $s->row(array_map(fn($h) => ['v' => $h, 's' => 2], IMP_KOLOM_TEMPLATE));
    $contoh = row("SELECT a.grup, a.nama, p.nama pos FROM akun a JOIN pos p ON p.id = a.pos_id WHERE a.aktif = 1 ORDER BY p.urutan, a.urutan, a.id LIMIT 1");
    if ($contoh) {
        $s->row(['2026-01', '05/01/2026', $contoh['pos'], label_akun($contoh), 'Beras', 'Contoh: pembelian beras gudang dapur (hapus baris ini)', 10, 'karung', 750000, 100, ['v' => 7500000, 's' => 4], '', 'Toko Mulya Jaya', '']);
    }
    $a = $x->sheet('Daftar Akun')->cols([30, 48, 60]);
    $a->row([['v' => 'Pos', 's' => 2], ['v' => 'Akun (salin persis ke kolom Akun)', 's' => 2], ['v' => 'Keterangan', 's' => 2]]);
    foreach (rows("SELECT a.grup, a.nama, p.nama pos FROM akun a JOIN pos p ON p.id = a.pos_id WHERE a.aktif = 1 AND p.aktif = 1 ORDER BY p.urutan, a.urutan, a.id") as $r)
        $a->row([['v' => $r['pos'], 's' => 3], ['v' => label_akun($r), 's' => 3], ['v' => '', 's' => 3]]);
    $p = $x->sheet('Periode')->cols([12, 16, 14]);
    $p->row([['v' => 'Bulan', 's' => 2], ['v' => 'Jumlah siswa', 's' => 2], ['v' => 'Jumlah hari', 's' => 2]]);
    $th = (int)date('Y'); for ($m = 1; $m <= 12; $m++) $p->row([sprintf('%04d-%02d', $th, $m), '', '']);
    $h = $x->sheet('Petunjuk')->cols([110]);
    foreach (['PETUNJUK TEMPLATE IMPOR ' . APP_NAME, '',
              '1. Satu baris = satu pengeluaran. Satu file boleh berisi beberapa bulan sekaligus.',
              '2. Bulan: tulis 2026-01 atau "Januari 2026". Bila kosong, bulan diambil dari kolom Tanggal.',
              '3. Tanggal: format 05/01/2026 (hari/bulan/tahun). Boleh kosong, mis. untuk gaji.',
              '4. Akun: salin persis dari sheet "Daftar Akun". Bila nama akun sama di beberapa pos (mis. Biaya Gaji), isi juga kolom Pos.',
              '5. Biaya: nominal rupiah tanpa titik/Rp. Bila kosong, dihitung dari Qty × Harga × Persen.',
              '6. Persen: porsi yang dibebankan (mis. 60 untuk gas dapur 60%). Kosong = 100.',
              '7. Sheet "Periode" (opsional): jumlah siswa & jumlah hari per bulan untuk perhitungan biaya makan per siswa.',
              '8. Unggah di menu Impor Excel → periksa pratinjau → Simpan. Hasil impor bisa dibatalkan selama bulan belum tutup buku.'] as $i => $t)
        $h->row([['v' => $t, 's' => $i === 0 ? 1 : 0]]);
    return $x;
}
