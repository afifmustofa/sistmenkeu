<?php
/**
 * Sambungan ke Sistem Slip Gaji (baca-saja).
 * Total gaji per perusahaan (Take Home Pay, sama dengan Pengajuan Dana SIGAJI) ditarik menjadi pengeluaran di akun
 * SISMENKEU sesuai pemetaan (menu Tarik Gaji). Satu pengeluaran per periode/perusahaan; ditarik ulang bila angka berubah.
 */
const GJ_VERSI = 6;   // penanda versi file ini (dicek di halaman Tarik Gaji)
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
function gj_ringkas(string $bulan, bool $termasukDraft = false): array {
    if (!gj_db()) return [];
    $kol = gj_kolom();
    $plus = array_values(array_intersect(GJ_TERIMA, $kol)); $minus = array_values(array_intersect(GJ_POTONG, $kol));
    if (!$plus) return [];
    // Karyawan yang gajinya diprorata (masuk/keluar di tengah bulan) dibayar sebesar prorata menggantikan gaji tetap
    // (gaji pokok + tunjangan jabatan + tunjangan kehadiran), sama dengan Form Pengajuan Dana SIGAJI.
    $prorata = in_array('prorata', $plus, true);
    $tetap = ['gaji_pokok', 'tunj_jabatan', 'tunj_kehadiran'];
    $terima = '(' . implode(' + ', array_map(fn($k) => ($prorata && in_array($k, $tetap, true)) ? "(CASE WHEN COALESCE(s.`prorata`,0) > 0 THEN 0 ELSE COALESCE(s.`$k`,0) END)" : "COALESCE(s.`$k`,0)", $plus)) . ')';
    $potong = $minus ? '(' . implode(' + ', array_map(fn($k) => "COALESCE(s.`$k`,0)", $minus)) . ')' : '0';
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
/** Pemetaan perusahaan SIGAJI → akun SISMENKEU. */
function gj_map(): array {
    $o = []; foreach (rows("SELECT * FROM gaji_map WHERE departemen = ''") as $r) $o[(int)$r['perusahaan_id']] = $r['akun_id'] ? (int)$r['akun_id'] : null;
    return $o;
}
/** Total yang disesuaikan Finance dengan Form Pengajuan Dana SIGAJI: periode_id → total. */
function gj_koreksi(): array {
    static $o = null;
    if ($o === null) { $o = []; try { foreach (rows('SELECT periode_id, total FROM gaji_koreksi') as $r) $o[(int)$r['periode_id']] = (float)$r['total']; } catch (Throwable $e) {} }
    return $o;
}
/** Simpan total Pengajuan Dana per periode; sama dengan THP atau kosong = hapus penyesuaian. */
function gj_simpan_koreksi(array $isian, array $grup): int {
    $thp = []; foreach ($grup as $g) $thp[(int)$g['periode_id']] = (float)$g['total'];
    $n = 0;
    foreach ($isian as $pid => $v) {
        $pid = (int)$pid; if (!isset($thp[$pid])) continue;
        $v = trim((string)$v);
        $angka = $v === '' ? null : (float)str_replace(',', '.', preg_replace('/[^0-9,]/', '', preg_replace('/,(?=\d{3}\b)/', '', $v)));
        if ($angka === null || abs($angka - $thp[$pid]) < 0.5) { $n += q('DELETE FROM gaji_koreksi WHERE periode_id = ?', [$pid])->rowCount(); continue; }
        q('INSERT INTO gaji_koreksi (periode_id, total, thp, user_id, updated_at) VALUES (?,?,?,?,?)
           ON DUPLICATE KEY UPDATE total = VALUES(total), thp = VALUES(thp), user_id = VALUES(user_id), updated_at = VALUES(updated_at)',
          [$pid, round($angka, 2), $thp[$pid], $_SESSION['uid'] ?? null, now()]);
        $n++;
    }
    return $n;
}
/** Usulan pengeluaran gaji untuk satu bulan, dikelompokkan per periode + akun. */
function gj_usulan(string $bulan, bool $draft = false): array {
    $map = gj_map(); $akun = []; foreach (daftar_akun() as $a) $akun[(int)$a['id']] = $a;
    $u = [];
    foreach (gj_ringkas($bulan, $draft) as $g) {
        $aid = $map[(int)$g['perusahaan_id']] ?? null;
        if (!$aid || !isset($akun[$aid]) || !(int)$g['n']) continue;
        $ref = 'gaji:' . $g['periode_id'] . ':' . $aid;
        $u[$ref] = ['ref' => $ref, 'akun_id' => $aid, 'pos_id' => (int)$akun[$aid]['pos_id'], 'akun' => label_akun($akun[$aid]),
                    'perusahaan' => $g['perusahaan'], 'status' => $g['status'], 'n' => (int)$g['n'], 'thp' => (float)$g['total'],
                    'total' => (float)$g['total'], 'koreksi' => false];
    }
    return $u;
}
/** Tarik gaji bulan ini ke transaksi: tambah baru, perbarui yang berubah, hapus yang tidak lagi dipetakan. */
function gj_terapkan(string $bulan, bool $draft = false): array {
    wajib_buka($bulan);
    $u = gj_usulan($bulan, $draft); $n = ['baru' => 0, 'ubah' => 0, 'hapus' => 0];
    $ada = []; foreach (rows("SELECT * FROM transaksi WHERE sumber = 'gaji' AND bulan = ?", [$bulan]) as $t) $ada[$t['sumber_ref']] = $t;
    db()->beginTransaction();
    try {
        foreach ($u as $ref => $g) {
            $ur = mb_substr('Gaji Karyawan ' . $g['perusahaan'] . ' bulan ' . bulan_label($bulan), 0, 255);   // sama dengan Pengajuan Dana SIGAJI
            $ket = mb_substr($g['n'] . ' karyawan · ' . ($g['koreksi'] ? 'Total sesuai Form Pengajuan Dana SIGAJI (THP slip ' . rupiah($g['thp']) . ')' : 'Take Home Pay sesuai Pengajuan Dana SIGAJI') . ($g['status'] !== 'final' ? ' · periode belum final' : ''), 0, 255);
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
