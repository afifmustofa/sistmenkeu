<?php
/**
 * Sambungan ke Sistem Slip Gaji (baca-saja).
 * Total gaji per perusahaan + departemen pada periode bulan yang sama ditarik menjadi pengeluaran di akun SISMENKEU
 * sesuai pemetaan (menu Tarik Gaji). Satu pengeluaran per periode per akun; ditarik ulang bila angka berubah.
 */
const GJ_TERIMA = ['gaji_pokok', 'tunj_jabatan', 'tunj_kehadiran', 'prorata', 'klaim_kesehatan', 'lembur', 'thr'];
const GJ_POTONG = ['pinjaman', 'keterlambatan', 'ipl_rumah_dinas'];
const GJ_DASAR = ['thp' => 'Take home pay (yang ditransfer ke karyawan)', 'bruto' => 'Total penerimaan (sebelum potongan pinjaman/IPL)'];

function gj_kolom(): array {
    static $c = null;
    if ($c === null) { $c = []; try { foreach (gj_rows('SHOW COLUMNS FROM slip_gaji') as $r) $c[] = $r['Field']; } catch (Throwable $e) {} }
    return $c;
}
/** Ringkasan gaji per perusahaan + departemen untuk satu bulan: [ ['periode_id','perusahaan_id','perusahaan','departemen','status','n','total'] ] */
function gj_ringkas(string $bulan, bool $termasukDraft = false): array {
    if (!gj_db()) return [];
    $kol = gj_kolom();
    $plus = array_values(array_intersect(GJ_TERIMA, $kol)); $minus = array_values(array_intersect(GJ_POTONG, $kol));
    if (!$plus) return [];
    $exp = '(' . implode(' + ', array_map(fn($k) => "COALESCE(s.`$k`,0)", $plus)) . ')';
    if (pengaturan('gaji_dasar', 'thp') === 'thp' && $minus) $exp .= ' - (' . implode(' + ', array_map(fn($k) => "COALESCE(s.`$k`,0)", $minus)) . ')';
    [$y, $m] = explode('-', $bulan);
    return gj_rows("SELECT pg.id AS periode_id, pg.perusahaan_id, p.nama AS perusahaan, COALESCE(k.departemen, '') AS departemen, pg.status,
                           COUNT(*) AS n, SUM($exp) AS total
                    FROM periode_gaji pg JOIN perusahaan p ON p.id = pg.perusahaan_id
                    JOIN slip_gaji s ON s.periode_id = pg.id JOIN karyawan k ON k.id = s.karyawan_id
                    WHERE pg.tahun = ? AND pg.bulan = ?" . ($termasukDraft ? '' : " AND pg.status = 'final'") . "
                    GROUP BY pg.id, pg.perusahaan_id, p.nama, COALESCE(k.departemen, ''), pg.status
                    ORDER BY p.nama, departemen", [(int)$y, (int)$m]);
}
function gj_map(): array {
    $o = []; foreach (rows('SELECT * FROM gaji_map') as $r) $o[$r['perusahaan_id'] . '|' . $r['departemen']] = $r['akun_id'] ? (int)$r['akun_id'] : null;
    return $o;
}
/** Usulan pengeluaran gaji untuk satu bulan, dikelompokkan per periode + akun. */
function gj_usulan(string $bulan, bool $draft = false): array {
    $map = gj_map(); $akun = []; foreach (daftar_akun() as $a) $akun[(int)$a['id']] = $a;
    $u = [];
    foreach (gj_ringkas($bulan, $draft) as $g) {
        $aid = $map[$g['perusahaan_id'] . '|' . $g['departemen']] ?? null;
        if (!$aid || !isset($akun[$aid])) continue;
        $ref = 'gaji:' . $g['periode_id'] . ':' . $aid;
        $nm = preg_match('/^(biaya\s+)?gaji$/i', trim($akun[$aid]['nama'])) ? 'Tim ' . $akun[$aid]['pos_nama'] : $akun[$aid]['nama'];   // "Biaya Gaji" di pos Dapur → "Tim Dapur"
        $u[$ref] ??= ['ref' => $ref, 'akun_id' => $aid, 'pos_id' => (int)$akun[$aid]['pos_id'], 'akun' => $nm, 'perusahaan' => $g['perusahaan'], 'status' => $g['status'], 'n' => 0, 'total' => 0.0, 'dept' => []];
        $u[$ref]['n'] += (int)$g['n']; $u[$ref]['total'] += (float)$g['total']; $u[$ref]['dept'][] = $g['departemen'] ?: '(tanpa departemen)';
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
            $ur = 'Pembayaran Gaji ' . $g['akun'] . ' – Periode ' . bulan_label($bulan);
            $ket = mb_substr($g['n'] . ' karyawan · ' . implode(', ', array_unique($g['dept'])) . ($g['status'] !== 'final' ? ' · periode belum final' : ''), 0, 255);
            $tot = round($g['total'], 2);
            if (isset($ada[$ref])) {
                $t = $ada[$ref]; unset($ada[$ref]);
                if (abs((float)$t['biaya'] - $tot) < 0.005 && $t['keterangan'] === $ket && $t['uraian'] === $ur) continue;
                q('UPDATE transaksi SET biaya = ?, nominal_bayar = ?, keterangan = ?, uraian = ?, updated_at = ? WHERE id = ?', [$tot, $tot, $ket, $ur, now(), $t['id']]);
                riwayat((int)$t['id'], 'sinkron', $t); $n['ubah']++;
            } else {
                q("INSERT INTO transaksi (no_bukti, bulan, pos_id, akun_id, uraian, biaya, pic, vendor, keterangan, sumber, sumber_ref, sumber_info, status_bayar, metode_bayar, nominal_bayar, rekening_id, status_verif, dibuat_oleh, created_at)
                   VALUES (?,?,?,?,?,?,?,?,?,'gaji',?,?,'dibayar','Transfer',?,?,'ok',?,?)",
                  ['GJ-' . str_replace('-', '', substr($bulan, 2)) . '-' . explode(':', $ref)[1] . '-' . $g['akun_id'], $bulan, $g['pos_id'], $g['akun_id'], $ur, $tot, 'Sistem Slip Gaji', $g['perusahaan'], $ket, $ref, 'Periode ' . $g['status'], $tot, rek_default('rek_gaji'), $_SESSION['uid'] ?? null, now()]);
                $n['baru']++;
            }
        }
        foreach ($ada as $t) { riwayat((int)$t['id'], 'hapus', $t, []); q('DELETE FROM transaksi WHERE id = ?', [$t['id']]); $n['hapus']++; }
        db()->commit();
    } catch (Throwable $e) { db()->rollBack(); throw $e; }
    if (array_sum($n)) log_act('Tarik gaji ' . bulan_label($bulan) . ": {$n['baru']} baru, {$n['ubah']} diperbarui, {$n['hapus']} dihapus", 'gaji');
    return $n;
}
