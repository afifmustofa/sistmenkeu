<?php
/**
 * Ekspor laporan bulanan ke Excel dengan susunan seperti file MASTER lama:
 * sheet MASTER (rekap per pos & akun) + satu sheet rincian per pos (LM_...).
 * Subtotal memakai rumus SUM, dan sheet MASTER merujuk ke subtotal di sheet rincian,
 * sehingga file tetap "hidup" bila dibuka/diubah di Excel.
 */
require_once __DIR__ . '/xlsx.php';

function nama_sheet_pos(array $p): string { return mb_substr('LM_' . strtoupper($p['kode']), 0, 31); }

function export_bulanan(string $bulan, ?int $hanyaPos = null): Xlsx {
    $x = new Xlsx();
    $per = periode($bulan);
    $rekap = struktur_rekap($bulan, $hanyaPos);
    $L = bulan_label($bulan, true);

    // ---------- Sheet rincian per pos (dibuat dulu agar alamat subtotal diketahui) ----------
    $ref = [];           // akun_id => "'LM_X'!H12"
    $refPos = [];        // pos_id => "'LM_X'!H40"
    $detailSheets = [];
    foreach ($rekap as $b) {
        $p = $b['pos']; $nm = nama_sheet_pos($p);
        $s = new XlsxSheet($nm);
        $s->cols([5, 12, 52, 8, 9, 14, 7, 16, 16, 24, 30]);
        $s->row(['LAPORAN PENGELUARAN ' . strtoupper($p['nama']) . ' ' . strtoupper(APP_UNIT)], 1);
        $s->row([$L], 9);
        $s->row([]);
        $huruf = 0; $subRefs = [];
        foreach (rincian_pos($bulan, (int)$p['id']) as $blk) {
            $a = $blk['akun'];
            $s->row([['v' => chr(65 + $huruf % 26), 's' => 12], ['v' => strtoupper(label_akun($a)), 's' => 12], ['v' => '', 's' => 12], ['v' => '', 's' => 12], ['v' => '', 's' => 12], ['v' => '', 's' => 12], ['v' => '', 's' => 12], ['v' => '', 's' => 12], ['v' => '', 's' => 12], ['v' => '', 's' => 12], ['v' => '', 's' => 12]]);
            $huruf++;
            $s->row(['NO', 'TANGGAL', 'URAIAN', 'QTY', 'SATUAN', 'HARGA', '%', 'BIAYA', 'OLEH', 'VENDOR / TOKO', 'KETERANGAN'], 2);
            $first = count($s->rows) + 1; $no = 0;
            foreach ($blk['sub'] as $subNama => $list) {
                if ($subNama !== '') $s->row(['', '', ['v' => $subNama, 's' => 14], '', '', '', '', '', '', '', ''], 3);
                foreach ($list as $t) {
                    $no++;
                    $s->row([$no, $t['tanggal'] ? tgl_pendek($t['tanggal']) : '', $t['uraian'],
                        $t['qty'] !== null ? ['v' => (float)$t['qty'], 's' => 5] : '', (string)$t['satuan'],
                        $t['harga'] !== null ? ['v' => (float)$t['harga'], 's' => 4] : '',
                        (float)$t['persen'] != 100 ? ['v' => (float)$t['persen'], 's' => 5] : '',
                        ['v' => (float)$t['biaya'], 's' => 4], (string)$t['pic'], (string)$t['vendor'], (string)$t['keterangan']], 3);
                }
            }
            if (!$no) $s->row(['', '', ['v' => '(tidak ada pengeluaran)', 's' => 11], '', '', '', '', ['v' => 0, 's' => 4], '', '', ''], 3);
            $last = count($s->rows);
            $s->row(['', '', ['v' => 'Subtotal ' . $a['nama'], 's' => 8], ['v' => '', 's' => 8], ['v' => '', 's' => 8], ['v' => '', 's' => 8], ['v' => '', 's' => 8], ['v' => $blk['total'], 's' => 7, 'f' => "SUM(H$first:H$last)"], '', '', '']);
            $r = count($s->rows);
            $ref[(int)$a['id']] = ["'" . $nm . "'!H$r", $blk['total']];
            $subRefs[] = "H$r";
            $s->row([]);
        }
        $s->row(['', '', ['v' => 'GRANDTOTAL ' . strtoupper($p['nama']), 's' => 8], ['v' => '', 's' => 8], ['v' => '', 's' => 8], ['v' => '', 's' => 8], ['v' => '', 's' => 8], ['v' => $b['total'], 's' => 7, 'f' => $subRefs ? 'SUM(' . implode(',', $subRefs) . ')' : null], '', '', '']);
        $refPos[(int)$p['id']] = ["'" . $nm . "'!H" . count($s->rows), $b['total']];
        if ($p['per_siswa'] && $per['jumlah_siswa']) {
            $s->row([]);
            $s->row(['', 'Catatan:', 'Jumlah siswa ' . $per['jumlah_siswa'] . ' · ' . $per['jumlah_hari'] . ' hari'], 11);
            $ps = per_siswa($b['total'], $per, $p['per_siswa']);
            $s->row(['', '', $p['per_siswa'] === 'hari' ? 'Biaya per siswa per hari' : 'Biaya per siswa per bulan', '', '', '', '', ['v' => round($ps), 's' => 4]]);
            if ($p['per_siswa'] === 'hari') $s->row(['', '', 'Biaya per siswa per bulan', '', '', '', '', ['v' => round($b['total'] / $per['jumlah_siswa']), 's' => 4]]);
        }
        $detailSheets[] = $s;
    }

    // ---------- Sheet MASTER ----------
    $m = $x->sheet('MASTER ' . $L);
    $m->cols([4, 52, 18, 18, 18, 18]);
    $m->row(['', 'LAPORAN ' . strtoupper(APP_UNIT)], 1);
    $m->row(['', $L], 9);
    $m->row(['', APP_COMPANY], 11);
    $m->row([]);
    $m->row(['', 'PENGELUARAN', strtoupper(label_bulan_pendek($bulan)) . ' ' . substr($bulan, 0, 4), 'BULAN LALU', 'ANGGARAN', 'SISA ANGGARAN'], 2);
    $totRefs = []; $grand = 0;
    foreach ($rekap as $b) {
        $p = $b['pos'];
        $m->row(['', ['v' => strtoupper($p['nama']), 's' => 12], ['v' => '', 's' => 12], ['v' => '', 's' => 12], ['v' => '', 's' => 12], ['v' => '', 's' => 12]]);
        $first = count($m->rows) + 1;
        foreach ($b['grup'] as $g) {
            if ($g['nama']) $m->row(['', ['v' => $g['nama'] . ' :', 's' => 14], ['v' => '', 's' => 3], ['v' => '', 's' => 3], ['v' => '', 's' => 3], ['v' => '', 's' => 3]]);
            foreach ($g['akun'] as $a) {
                [$f, $v] = $ref[(int)$a['id']] ?? [null, $a['cur']];
                $rn = count($m->rows) + 1;
                $m->row(['', ($g['nama'] ? '   - ' : '') . $a['nama'], ['v' => $v, 's' => 4, 'f' => $f], ['v' => $a['prev'], 's' => 4], $a['ang'] !== null ? ['v' => $a['ang'], 's' => 4] : ['v' => '', 's' => 3], $a['ang'] !== null ? ['v' => $a['ang'] - $v, 's' => 10, 'f' => "E$rn-C$rn"] : ['v' => '', 's' => 3]], 3);
            }
        }
        $last = count($m->rows); $rn = $last + 1;
        $m->row(['', ['v' => 'Total ' . $p['nama'], 's' => 8], ['v' => $b['total'], 's' => 7, 'f' => "SUM(C$first:C$last)"], ['v' => $b['prev'], 's' => 7, 'f' => "SUM(D$first:D$last)"], ['v' => $b['ada_ang'] ? $b['ang'] : 0, 's' => 7, 'f' => "SUM(E$first:E$last)"], ['v' => $b['ada_ang'] ? $b['ang'] - $b['total'] : 0, 's' => 7, 'f' => "E$rn-C$rn"]]);
        $totRefs[] = $rn; $grand += $b['total'];
        $m->row([]);
    }
    $sum = fn($c) => $totRefs ? 'SUM(' . implode(',', array_map(fn($r) => "$c$r", $totRefs)) . ')' : null;
    $rn = count($m->rows) + 1;
    $m->row(['', ['v' => 'GRANDTOTAL PENGELUARAN', 's' => 8], ['v' => $grand, 's' => 7, 'f' => $sum('C')], ['v' => array_sum(array_column($rekap, 'prev')), 's' => 7, 'f' => $sum('D')], ['v' => array_sum(array_column($rekap, 'ang')), 's' => 7, 'f' => $sum('E')], ['v' => 0, 's' => 7, 'f' => "E$rn-C$rn"]]);
    $m->row([]);
    $m->row(['', 'Jumlah siswa: ' . ($per['jumlah_siswa'] ?: '-') . ' · Status: ' . ($per['status'] === 'tutup' ? 'TUTUP BUKU ' . tgl($per['ditutup_at']) : 'belum tutup buku') . ' · Dicetak ' . tgl(now(), true) . ' dari ' . APP_NAME], 11);
    foreach ($detailSheets as $s) $x->tambah($s);
    return $x;
}
