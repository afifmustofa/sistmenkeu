<?php
/**
 * Sambungan ke Sistem Slip Gaji (baca-saja).
 * Total gaji per perusahaan (Take Home Pay, sama dengan Pengajuan Dana SIGAJI) ditarik menjadi pengeluaran di akun
 * SISMENKEU sesuai pemetaan (menu Tarik Gaji). Satu pengeluaran per periode/perusahaan; ditarik ulang bila angka berubah.
 * Perusahaan yang dirinci per departemen (mis. Pegawai Lapangan) dipecah menjadi satu pengeluaran per akun sesuai
 * departemen karyawan di SIGAJI; jumlah semua pecahannya tetap sama dengan total Pengajuan Dana perusahaan itu.
 */
const GJ_VERSI = 9;   // penanda versi file ini (dicek di halaman Tarik Gaji)
// Rumus Take Home Pay disamakan PERSIS dengan SIGAJI (includes/functions.php → hitungTotalSlip) dan halaman Pengajuan Dana SIGAJI.
const GJ_TERIMA = ['gaji_pokok', 'tunj_jabatan', 'tunj_kehadiran', 'prorata', 'klaim_kesehatan', 'lembur', 'thr'];
const GJ_POTONG = ['pinjaman', 'ipl_rumah_dinas', 'keterlambatan'];

function gj_kolom(): array {
    static $c = null;
    if ($c === null) { $c = []; try { foreach (gj_rows('SHOW COLUMNS FROM slip_gaji') as $r) $c[] = $r['Field']; } catch (Throwable $e) {} }
    return $c;
}
/**
 * Total gaji per perusahaan untuk satu bulan, sama seperti Pengajuan Dana SIGAJI:
 * satu baris per periode (perusahaan), total = jumlah Take Home Pay semua slip di periode itu.
 * Hasil: [ ['periode_id','perusahaan_id','perusahaan','status','n','total'] ]
 */
/**
 * Potongan SQL rumus Take Home Pay satu slip (alias tabel slip_gaji = s): [penerimaan, potongan].
 * null bila tabel slip_gaji tidak terbaca.
 */
function gj_rumus(): ?array {
    $kol = gj_kolom();
    $plus = array_values(array_intersect(GJ_TERIMA, $kol)); $minus = array_values(array_intersect(GJ_POTONG, $kol));
    if (!$plus) return null;
    // Karyawan yang gajinya diprorata (masuk/keluar di tengah bulan) dibayar sebesar prorata menggantikan gaji tetap
    // (gaji pokok + tunjangan jabatan + tunjangan kehadiran), sama dengan Form Pengajuan Dana SIGAJI.
    $prorata = in_array('prorata', $plus, true);
    $tetap = ['gaji_pokok', 'tunj_jabatan', 'tunj_kehadiran'];
    $terima = '(' . implode(' + ', array_map(fn($k) => ($prorata && in_array($k, $tetap, true)) ? "(CASE WHEN COALESCE(s.`prorata`,0) > 0 THEN 0 ELSE COALESCE(s.`$k`,0) END)" : "COALESCE(s.`$k`,0)", $plus)) . ')';
    $potong = $minus ? '(' . implode(' + ', array_map(fn($k) => "COALESCE(s.`$k`,0)", $minus)) . ')' : '0';
    return [$terima, $potong];
}
function gj_ringkas(string $bulan, bool $termasukDraft = false): array {
    if (!gj_db()) return [];
    $r = gj_rumus();
    if (!$r) return [];
    [$terima, $potong] = $r;
    $exp = "($terima - $potong)";
    [$y, $m] = explode('-', $bulan);
    return gj_rows("SELECT pg.id AS periode_id, pg.perusahaan_id, p.nama AS perusahaan, pg.status,
                           COUNT(s.id) AS n, COALESCE(SUM($terima), 0) AS penerimaan, COALESCE(SUM($potong), 0) AS potongan, COALESCE(SUM($exp), 0) AS total
                    FROM periode_gaji pg JOIN perusahaan p ON p.id = pg.perusahaan_id
                    LEFT JOIN slip_gaji s ON s.periode_id = pg.id
                    WHERE pg.tahun = ? AND pg.bulan = ?" . ($termasukDraft ? '' : " AND pg.status = 'final'") . "
                    GROUP BY pg.id, pg.perusahaan_id, p.nama, pg.status
                    ORDER BY p.nama", [(int)$y, (int)$m]);
}
/** Pemetaan perusahaan SIGAJI → akun SISMENKEU (akun utama perusahaan). */
function gj_map(bool $segarkan = false): array {
    static $o = null;
    if ($o !== null && !$segarkan) return $o;
    $o = []; foreach (rows("SELECT * FROM gaji_map WHERE departemen = ''") as $r) $o[(int)$r['perusahaan_id']] = $r['akun_id'] ? (int)$r['akun_id'] : null;
    return $o;
}

/* ---------------------------------------------------------------------------------------------------------------
 * Rincian per departemen
 * Departemen diambil dari data karyawan di SIGAJI: kolom `departemen` (bawaan) atau kolom `jabatan`, dipilih per
 * perusahaan di menu Tarik Gaji (mis. Pegawai Lapangan memakai jabatan: Satpam, House Keeping, ...).
 * Nama dicocokkan tanpa membedakan huruf besar/kecil dan spasi berlebih ("Satpam", "satpam ", "SATPAM" = satu).
 * Pemetaan untuk sumber jabatan disimpan di gaji_map.departemen dengan awalan "jabatan:", supaya pemetaan
 * departemen dan jabatan tidak tercampur saat sumbernya diganti.
 * ------------------------------------------------------------------------------------------------------------- */

/** Rapikan nama departemen (spasi berlebih dibuang). */
function gj_dept_nama(?string $d): string { return trim(preg_replace('/\s+/u', ' ', (string)$d)); }
/** Pilih tulisan departemen yang paling sering dipakai; bila sama banyak, utamakan yang berhuruf kapital. */
function gj_pilih_nama(array $varian): string {
    uksort($varian, fn($a, $b) => ($varian[$b] <=> $varian[$a]) ?: (preg_match('/^\p{Lu}/u', $b) <=> preg_match('/^\p{Lu}/u', $a)) ?: strcmp($a, $b));
    return (string)array_key_first($varian);
}
/** Kunci pencocokan departemen (huruf kecil). '' = karyawan tanpa departemen. */
function gj_dept_kunci(?string $d): string { return mb_strtolower(gj_dept_nama($d)); }

const GJ_PREFIX_JABATAN = 'jabatan:';
/** Sumber rincian perusahaan: 'departemen' (bawaan) atau 'jabatan'. */
function gj_sumber(int $perusahaanId): string {
    return pengaturan('gaji_rinci_sumber_' . $perusahaanId, 'departemen') === 'jabatan' ? 'jabatan' : 'departemen';
}
/** Nilai rincian satu karyawan sesuai sumber perusahaannya. */
function gj_nilai_rinci(array $karyawan, int $perusahaanId): string {
    return gj_dept_nama(gj_sumber($perusahaanId) === 'jabatan' ? ($karyawan['jabatan'] ?? '') : ($karyawan['departemen'] ?? ''));
}
/** Label untuk karyawan yang kolom rinciannya kosong. */
function gj_label_kosong(int $perusahaanId): string { return gj_sumber($perusahaanId) === 'jabatan' ? 'Tanpa jabatan' : 'Tanpa departemen'; }
/** Nilai yang disimpan di gaji_map.departemen untuk satu nama departemen/jabatan (sumber bawaan: sumber perusahaan saat ini). */
function gj_simpan_peta(int $perusahaanId, string $nama, ?string $sumber = null): string {
    $sumber ??= gj_sumber($perusahaanId);
    return mb_substr(($sumber === 'jabatan' ? GJ_PREFIX_JABATAN : '') . gj_dept_nama($nama), 0, 100);
}
/** Semua pemetaan departemen & jabatan (untuk form): [perusahaan_id => ['departemen'|'jabatan' => [kunci => ['nama', 'akun']]]]. */
function gj_peta_semua(): array {
    $o = [];
    foreach (rows("SELECT * FROM gaji_map WHERE departemen <> '' AND akun_id IS NOT NULL") as $r) {
        $nama = (string)$r['departemen']; $sb = 'departemen';
        if (str_starts_with($nama, GJ_PREFIX_JABATAN)) { $sb = 'jabatan'; $nama = substr($nama, strlen(GJ_PREFIX_JABATAN)); }
        $o[(int)$r['perusahaan_id']][$sb][gj_dept_kunci($nama)] = ['nama' => gj_dept_nama($nama), 'akun' => (int)$r['akun_id']];
    }
    return $o;
}

/** Pemetaan departemen → akun (sesuai sumber rincian tiap perusahaan): [perusahaan_id => [kunci => ['nama', 'akun']]]. */
function gj_map_dept(bool $segarkan = false): array {
    static $o = null;
    if ($o !== null && !$segarkan) return $o;
    $o = [];
    foreach (rows("SELECT * FROM gaji_map WHERE departemen <> '' AND akun_id IS NOT NULL") as $r) {
        $pid = (int)$r['perusahaan_id']; $nama = (string)$r['departemen'];
        $jabatan = str_starts_with($nama, GJ_PREFIX_JABATAN);
        if ($jabatan !== (gj_sumber($pid) === 'jabatan')) continue;   // pemetaan milik sumber lain, abaikan
        if ($jabatan) $nama = substr($nama, strlen(GJ_PREFIX_JABATAN));
        $o[$pid][gj_dept_kunci($nama)] = ['nama' => gj_dept_nama($nama), 'akun' => (int)$r['akun_id']];
    }
    return $o;
}

/**
 * THP per departemen untuk semua periode di satu bulan.
 * Hasil: [periode_id => [kunci_departemen => ['nama', 'n', 'total']]], diurutkan per nama departemen.
 * Untuk periode final yang sudah pernah ditarik, departemen tiap karyawan memakai catatan saat ditarik
 * (tabel gaji_dept_kunci), supaya pindah departemen sesudahnya tidak mengubah pembukuan bulan yang sudah lewat.
 */
function gj_rincian(string $bulan, bool $segarkan = false): array {
    static $cache = [];
    if (!$segarkan && isset($cache[$bulan])) return $cache[$bulan];
    $o = [];
    $r = gj_db() ? gj_rumus() : null;
    if ($r) {
        [$terima, $potong] = $r;
        [$y, $m] = explode('-', $bulan);
        try {
            $slip = gj_rows("SELECT s.periode_id, s.karyawan_id, pg.perusahaan_id, k.departemen, k.jabatan, ($terima - $potong) AS thp
                             FROM periode_gaji pg JOIN slip_gaji s ON s.periode_id = pg.id
                             LEFT JOIN karyawan k ON k.id = s.karyawan_id
                             WHERE pg.tahun = ? AND pg.bulan = ?", [(int)$y, (int)$m]);
        } catch (Throwable $e) { error_log('[SISMENKEU] Rincian departemen SIGAJI: ' . $e->getMessage()); $slip = []; }
        $kunci = [];
        if ($slip) {
            $ids = array_values(array_unique(array_map(fn($x) => (int)$x['periode_id'], $slip)));
            foreach (rows('SELECT * FROM gaji_dept_kunci WHERE periode_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')', $ids) as $k)
                $kunci[(int)$k['periode_id'] . ':' . (int)$k['karyawan_id']] = $k['departemen'];
        }
        // Nama tampilan tiap departemen: nama yang dipetakan Finance, atau tulisan yang paling sering dipakai di SIGAJI.
        $varian = [];
        foreach ($slip as $x) {
            $dNama = gj_dept_nama($kunci[(int)$x['periode_id'] . ':' . (int)$x['karyawan_id']] ?? gj_nilai_rinci($x, (int)$x['perusahaan_id']));
            $dKey = mb_strtolower($dNama);
            $varian[$dKey][$dNama] = ($varian[$dKey][$dNama] ?? 0) + 1;
            $g = &$o[(int)$x['periode_id']][$dKey];
            if ($g === null) $g = ['nama' => $dNama, 'n' => 0, 'total' => 0.0];
            $g['n']++; $g['total'] += (float)$x['thp'];
            unset($g);
        }
        $namaPeta = []; foreach (gj_map_dept() as $ds) foreach ($ds as $k => $d) $namaPeta[$k] = $d['nama'];
        foreach ($o as &$per) foreach ($per as $k => &$d) { $d['nama'] = $namaPeta[$k] ?? gj_pilih_nama($varian[$k]); } unset($per, $d);
        foreach ($o as &$per) uksort($per, fn($a, $b) => ($a === '') <=> ($b === '') ?: strnatcasecmp($a, $b)); unset($per);
    }
    return $cache[$bulan] = $o;
}

/**
 * Daftar departemen (atau jabatan) karyawan aktif per perusahaan di SIGAJI: [perusahaan_id => [kunci => nama]].
 * $sumber null = sesuai sumber tiap perusahaan; 'departemen' / 'jabatan' = paksa kolom itu.
 */
function gj_daftar_departemen(?string $sumber = null): array {
    $o = [];
    try {
        $varian = [];
        foreach (gj_rows("SELECT perusahaan_id, departemen, jabatan FROM karyawan WHERE status = 'aktif'") as $r) {
            $pid = (int)$r['perusahaan_id'];
            $nama = $sumber === null ? gj_nilai_rinci($r, $pid) : gj_dept_nama($sumber === 'jabatan' ? $r['jabatan'] : $r['departemen']);
            $k = mb_strtolower($nama);
            if ($nama === '') continue;
            $varian[$pid][$k][$nama] = ($varian[$pid][$k][$nama] ?? 0) + 1;
        }
        $peta = gj_map_dept();
        $semua = $sumber === null ? null : gj_peta_semua();
        foreach ($varian as $pid => $ds) foreach ($ds as $k => $v) {
            $o[$pid][$k] = ($sumber === null ? ($peta[$pid][$k]['nama'] ?? null) : ($semua[$pid][$sumber][$k]['nama'] ?? null)) ?? gj_pilih_nama($v);
        }
    } catch (Throwable $e) { error_log('[SISMENKEU] Daftar departemen SIGAJI: ' . $e->getMessage()); }
    foreach ($o as &$d) uksort($d, 'strnatcasecmp'); unset($d);
    return $o;
}

/** Perusahaan yang dirinci per departemen = punya minimal satu departemen yang dipetakan ke akun. */
function gj_dirinci(int $perusahaanId): bool { return !empty(gj_map_dept()[$perusahaanId]); }

/**
 * Akun tujuan tiap departemen di satu periode, beserta yang belum punya akun.
 * Hasil: [['kunci', 'nama', 'n', 'total', 'akun_id' (null = tidak dicatat), 'asal' => 'departemen'|'perusahaan'|null]]
 */
function gj_rincian_periode(array $g, string $bulan): array {
    $pid = (int)$g['perusahaan_id'];
    $mapD = gj_map_dept()[$pid] ?? []; $utama = gj_map()[$pid] ?? null;
    $o = [];
    foreach (gj_rincian($bulan)[(int)$g['periode_id']] ?? [] as $k => $d) {
        $aid = $mapD[$k]['akun'] ?? null; $asal = $aid ? 'departemen' : null;
        if (!$aid && $utama) { $aid = $utama; $asal = 'perusahaan'; }
        $o[] = ['kunci' => $k, 'nama' => $d['nama'], 'n' => $d['n'], 'total' => $d['total'], 'akun_id' => $aid, 'asal' => $asal];
    }
    return $o;
}

/** Usulan pengeluaran gaji untuk satu bulan, dikelompokkan per periode + akun. */
function gj_usulan(string $bulan, bool $draft = false): array {
    $map = gj_map(); $akun = []; foreach (daftar_akun() as $a) $akun[(int)$a['id']] = $a;
    // periode draft yang sudah pernah dicatat tetap diikutkan (diperbarui), supaya tidak terhapus oleh tarik otomatis
    $sudah = []; foreach (rows("SELECT sumber_ref FROM transaksi WHERE sumber = 'gaji' AND bulan = ?", [$bulan]) as $r) $sudah[$r['sumber_ref']] = true;
    $u = [];
    foreach (gj_ringkas($bulan, true) as $g) {
        if (!(int)$g['n']) continue;
        $pid = (int)$g['perusahaan_id'];
        // Bagian-bagian yang akan dicatat: satu bagian (seluruh perusahaan) atau satu per departemen.
        $bagian = [];
        if (gj_dirinci($pid)) {
            foreach (gj_rincian_periode($g, $bulan) as $d) if ($d['akun_id']) $bagian[] = ['akun_id' => $d['akun_id'], 'n' => $d['n'], 'total' => $d['total'], 'dept' => $d['nama'] !== '' ? $d['nama'] : gj_label_kosong($pid)];
        } elseif ($aid = $map[$pid] ?? null) {
            $bagian[] = ['akun_id' => $aid, 'n' => (int)$g['n'], 'total' => (float)$g['total'], 'dept' => null];
        }
        foreach ($bagian as $b) {
            $aid = $b['akun_id'];
            if (!isset($akun[$aid])) continue;
            $ref = 'gaji:' . $g['periode_id'] . ':' . $aid;
            if (!$draft && $g['status'] !== 'final' && !isset($sudah[$ref])) continue;
            if (!isset($u[$ref])) {
                $u[$ref] = ['ref' => $ref, 'akun_id' => $aid, 'pos_id' => (int)$akun[$aid]['pos_id'], 'akun' => label_akun($akun[$aid]),
                            'pos' => $akun[$aid]['pos_nama'], 'perusahaan' => $g['perusahaan'], 'status' => $g['status'],
                            'n' => 0, 'thp' => 0.0, 'total' => 0.0, 'dept' => []];
            }
            $u[$ref]['n'] += $b['n']; $u[$ref]['thp'] += $b['total']; $u[$ref]['total'] += $b['total'];
            if ($b['dept'] !== null) $u[$ref]['dept'][] = $b['dept'];
        }
    }
    return $u;
}

/**
 * Catat departemen tiap karyawan untuk periode final yang dirinci (sekali saja, saat pertama ditarik), dan hapus
 * catatan untuk periode yang dibuka kembali (draft) supaya mengikuti data SIGAJI terbaru saat difinalisasi lagi.
 */
function gj_kunci_departemen(string $bulan): void {
    $grup = gj_ringkas($bulan, true);
    if (!$grup || !gj_map_dept()) return;
    $final = []; $draft = [];
    foreach ($grup as $g) {
        if (!gj_dirinci((int)$g['perusahaan_id'])) continue;
        if ($g['status'] === 'final') $final[] = (int)$g['periode_id']; else $draft[] = (int)$g['periode_id'];
    }
    if ($draft) q('DELETE FROM gaji_dept_kunci WHERE periode_id IN (' . implode(',', array_fill(0, count($draft), '?')) . ')', $draft);
    if ($final) {
        $slip = gj_rows('SELECT s.periode_id, s.karyawan_id, pg.perusahaan_id, k.departemen, k.jabatan FROM slip_gaji s
                         JOIN periode_gaji pg ON pg.id = s.periode_id LEFT JOIN karyawan k ON k.id = s.karyawan_id
                         WHERE s.periode_id IN (' . implode(',', array_fill(0, count($final), '?')) . ')', $final);
        $ins = db()->prepare('INSERT IGNORE INTO gaji_dept_kunci (periode_id, karyawan_id, departemen, created_at) VALUES (?, ?, ?, ?)');
        foreach ($slip as $x) $ins->execute([(int)$x['periode_id'], (int)$x['karyawan_id'], mb_substr(gj_nilai_rinci($x, (int)$x['perusahaan_id']), 0, 100), now()]);
    }
    gj_rincian($bulan, true);
}

/** Tarik gaji bulan ini ke transaksi: tambah baru, perbarui yang berubah, hapus yang tidak lagi dipetakan. */
function gj_terapkan(string $bulan, bool $draft = false): array {
    wajib_buka($bulan);
    gj_kunci_departemen($bulan);
    $u = gj_usulan($bulan, $draft); $n = ['baru' => 0, 'ubah' => 0, 'hapus' => 0];
    $ada = []; foreach (rows("SELECT * FROM transaksi WHERE sumber = 'gaji' AND bulan = ?", [$bulan]) as $t) $ada[$t['sumber_ref']] = $t;
    db()->beginTransaction();
    try {
        foreach ($u as $ref => $g) {
            // sama dengan Pengajuan Dana SIGAJI; bila dirinci, nama departemen ditambahkan
            $ur = mb_substr('Gaji Karyawan ' . $g['perusahaan'] . ($g['dept'] ? ' (' . implode(', ', $g['dept']) . ')' : '') . ' bulan ' . bulan_label($bulan), 0, 255);
            $ket = mb_substr($g['n'] . ' karyawan · ' . ($g['dept'] ? 'Rincian per departemen dari SIGAJI' : 'Total sesuai Pengajuan Dana SIGAJI') . ($g['status'] !== 'final' ? ' · periode belum final' : ''), 0, 255);
            $tot = round($g['total'], 2);
            if (isset($ada[$ref])) {
                $t = $ada[$ref]; unset($ada[$ref]);
                if (abs((float)$t['biaya'] - $tot) < 0.005 && $t['keterangan'] === $ket && $t['uraian'] === $ur) continue;
                q('UPDATE transaksi SET biaya = ?, nominal_bayar = ?, keterangan = ?, uraian = ?, updated_at = ? WHERE id = ?', [$tot, $tot, $ket, $ur, now(), $t['id']]);
                riwayat((int)$t['id'], 'sinkron', $t); $n['ubah']++;
            } else {
                q("INSERT INTO transaksi (no_bukti, bulan, pos_id, akun_id, uraian, biaya, pic, vendor, keterangan, sumber, sumber_ref, sumber_info, status_bayar, metode_bayar, nominal_bayar, status_verif, dibuat_oleh, created_at)
                   VALUES (?,?,?,?,?,?,?,?,?,'gaji',?,?,'dibayar','Transfer',?,'ok',?,?)",
                  ['GJ-' . str_replace('-', '', substr($bulan, 2)) . '-' . explode(':', $ref)[1] . '-' . $g['akun_id'], $bulan, $g['pos_id'], $g['akun_id'], $ur, $tot, 'Sistem Slip Gaji', $g['perusahaan'], $ket, $ref, 'Periode ' . $g['status'], $tot, $_SESSION['uid'] ?? null, now()]);
                $n['baru']++;
            }
        }
        foreach ($ada as $t) { riwayat((int)$t['id'], 'hapus', $t, []); q('DELETE FROM transaksi WHERE id = ?', [$t['id']]); $n['hapus']++; }
        db()->commit();
    } catch (Throwable $e) { db()->rollBack(); throw $e; }
    if (array_sum($n)) log_act('Tarik gaji ' . bulan_label($bulan) . ": {$n['baru']} baru, {$n['ubah']} diperbarui, {$n['hapus']} dihapus", 'gaji');
    return $n;
}

/**
 * Pemeriksaan database SIGAJI untuk mencari asal selisih dengan Form Pengajuan Dana:
 * - jumlah SETIAP kolom angka slip_gaji per perusahaan (bulan ini),
 * - tabel lain yang terkait potongan (kasbon, cicilan, dll.) beserta jumlah nominalnya per perusahaan bila bisa dihubungkan.
 */
function gj_diagnosa(string $bulan): array {
    $hasil = ['kolom' => [], 'kolom_lain' => [], 'per_perusahaan' => [], 'tabel' => [], 'tabel_terkait' => []];
    if (!gj_db()) return $hasil;
    $kenal = array_merge(GJ_TERIMA, GJ_POTONG);
    [$y, $m] = explode('-', $bulan); $y = (int)$y; $m = (int)$m;
    try {
        foreach (gj_rows('SHOW COLUMNS FROM slip_gaji') as $c) {
            if (preg_match('/(^|_)id$/', $c['Field']) || !preg_match('/int|decimal|float|double|numeric/i', $c['Type'])) continue;
            $hasil['kolom'][] = $c['Field'];
            if (!in_array($c['Field'], $kenal, true)) $hasil['kolom_lain'][] = $c['Field'];
        }
        if ($hasil['kolom']) {
            $sel = implode(', ', array_map(fn($k) => "COALESCE(SUM(s.`$k`),0) AS `$k`", $hasil['kolom']));
            if (in_array('prorata', $hasil['kolom'], true)) $sel .= ", COALESCE(SUM(CASE WHEN s.prorata > 0 THEN s.gaji_pokok ELSE 0 END),0) AS gp_prorata, COALESCE(SUM(CASE WHEN s.prorata > 0 THEN s.tunj_jabatan ELSE 0 END),0) AS tj_prorata, COALESCE(SUM(CASE WHEN s.prorata > 0 THEN s.tunj_kehadiran ELSE 0 END),0) AS tk_prorata";
            $hasil['per_perusahaan'] = gj_rows("SELECT p.nama AS perusahaan, $sel FROM periode_gaji pg JOIN perusahaan p ON p.id = pg.perusahaan_id
                                                LEFT JOIN slip_gaji s ON s.periode_id = pg.id WHERE pg.tahun = ? AND pg.bulan = ? GROUP BY p.nama ORDER BY p.nama", [$y, $m]);
        }
        foreach (gj_rows('SHOW TABLES') as $t) {
            $nama = (string)reset($t); $hasil['tabel'][] = $nama;
            if (in_array($nama, ['slip_gaji', 'periode_gaji', 'perusahaan', 'karyawan', 'users', 'pengaturan'], true)) continue;
            $kolInfo = gj_rows("SHOW COLUMNS FROM `$nama`"); $kol = array_column($kolInfo, 'Field');
            $angka = array_values(array_filter(array_map(fn($c) => (!preg_match('/(^|_)id$|bulan|tahun/i', $c['Field']) && preg_match('/int|decimal|float|double|numeric/i', $c['Type'])) ? $c['Field'] : null, $kolInfo)));
            $n = (int)(gj_rows("SELECT COUNT(*) n FROM `$nama`")[0]['n'] ?? 0);
            $info = ['nama' => $nama, 'kolom' => $kol, 'baris' => $n, 'jumlah' => []];
            if ($angka && $n) {
                $sel = implode(', ', array_map(fn($k) => "COALESCE(SUM(x.`$k`),0) AS `$k`", $angka));
                $q = null;
                if (in_array('periode_id', $kol, true)) $q = "SELECT p.nama AS perusahaan, $sel FROM `$nama` x JOIN periode_gaji pg ON pg.id = x.periode_id JOIN perusahaan p ON p.id = pg.perusahaan_id WHERE pg.tahun = $y AND pg.bulan = $m GROUP BY p.nama";
                elseif (in_array('karyawan_id', $kol, true)) $q = "SELECT p.nama AS perusahaan, $sel FROM `$nama` x JOIN karyawan k ON k.id = x.karyawan_id JOIN perusahaan p ON p.id = k.perusahaan_id GROUP BY p.nama";
                elseif (in_array('slip_id', $kol, true)) $q = "SELECT p.nama AS perusahaan, $sel FROM `$nama` x JOIN slip_gaji s ON s.id = x.slip_id JOIN periode_gaji pg ON pg.id = s.periode_id JOIN perusahaan p ON p.id = pg.perusahaan_id WHERE pg.tahun = $y AND pg.bulan = $m GROUP BY p.nama";
                if ($q) { try { $info['jumlah'] = gj_rows($q); $info['angka'] = $angka; } catch (Throwable $e) { $info['galat'] = $e->getMessage(); } }
            }
            $hasil['tabel_terkait'][] = $info;
        }
    } catch (Throwable $e) { $hasil['galat'] = $e->getMessage(); }
    return $hasil;
}

/**
 * Ganti sumber rincian (departemen/jabatan) satu perusahaan. Catatan kunci departemen untuk periode perusahaan itu
 * dihapus supaya bulan yang belum tutup buku dihitung ulang dengan sumber baru saat ditarik.
 */
function gj_set_sumber(int $perusahaanId, string $sumber): bool {
    $sumber = $sumber === 'jabatan' ? 'jabatan' : 'departemen';
    if (gj_sumber($perusahaanId) === $sumber) return false;
    set_pengaturan('gaji_rinci_sumber_' . $perusahaanId, $sumber);
    $ids = array_map(fn($r) => (int)$r['id'], gj_rows('SELECT id FROM periode_gaji WHERE perusahaan_id = ?', [$perusahaanId]));
    if ($ids) q('DELETE FROM gaji_dept_kunci WHERE periode_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')', $ids);
    gj_map_dept(true);
    return true;
}
