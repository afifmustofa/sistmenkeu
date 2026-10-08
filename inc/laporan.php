<?php
// Perhitungan laporan: semua total dihitung dari tabel transaksi (tidak ada subtotal yang diketik manual).

function total_per_akun(string $bulan): array {
    $o = []; foreach (rows('SELECT akun_id, SUM(biaya) t FROM transaksi WHERE bulan = ? GROUP BY akun_id', [$bulan]) as $r) $o[(int)$r['akun_id']] = (float)$r['t'];
    return $o;
}
function total_per_pos(string $bulan): array {
    $o = []; foreach (rows('SELECT pos_id, SUM(biaya) t FROM transaksi WHERE bulan = ? GROUP BY pos_id', [$bulan]) as $r) $o[(int)$r['pos_id']] = (float)$r['t'];
    return $o;
}
function anggaran_per_akun(string $bulan): array {
    $o = []; foreach (rows('SELECT akun_id, nominal FROM anggaran WHERE bulan = ?', [$bulan]) as $r) $o[(int)$r['akun_id']] = (float)$r['nominal'];
    return $o;
}
function total_bulan(string $bulan): float { return (float)val('SELECT COALESCE(SUM(biaya),0) FROM transaksi WHERE bulan = ?', [$bulan]); }

/** Deret total n bulan sampai $sampai: ['Y-m' => total] */
function tren_total(string $sampai, int $n, ?int $posId = null): array {
    $o = []; for ($i = $n - 1; $i >= 0; $i--) $o[bulan_geser($sampai, -$i)] = 0.0;
    $sql = 'SELECT bulan, SUM(biaya) t FROM transaksi WHERE bulan BETWEEN ? AND ?' . ($posId ? ' AND pos_id = ' . (int)$posId : '') . ' GROUP BY bulan';
    foreach (rows($sql, [array_key_first($o), $sampai]) as $r) $o[$r['bulan']] = (float)$r['t'];
    return $o;
}

/** Biaya per siswa: mode 'hari' = total / hari / siswa; 'bulan' = total / siswa. */
function per_siswa(float $total, array $periode, ?string $mode): ?float {
    if (!$mode || $periode['jumlah_siswa'] <= 0) return null;
    return $mode === 'hari' ? $total / max(1, $periode['jumlah_hari']) / $periode['jumlah_siswa'] : $total / $periode['jumlah_siswa'];
}

/**
 * Struktur sheet MASTER: daftar pos → kelompok (grup) → akun, berisi nilai bulan ini, bulan lalu, anggaran.
 * Pos rutin aktif selalu tampil; pos kegiatan hanya tampil bila ada pengeluaran di bulan tsb.
 */
function struktur_rekap(string $bulan, ?int $hanyaPos = null): array {
    $cur = total_per_akun($bulan); $prev = total_per_akun(bulan_geser($bulan, -1)); $ang = anggaran_per_akun($bulan);
    $akunByPos = [];
    foreach (rows('SELECT * FROM akun ORDER BY urutan, id') as $a) $akunByPos[(int)$a['pos_id']][] = $a;
    $out = [];
    foreach (daftar_pos() as $p) {
        $pid = (int)$p['id'];
        if ($hanyaPos && $pid !== $hanyaPos) continue;
        $blok = ['pos' => $p, 'grup' => [], 'total' => 0.0, 'prev' => 0.0, 'ang' => 0.0, 'ada_ang' => false];
        $last = false;
        foreach ($akunByPos[$pid] ?? [] as $a) {
            $id = (int)$a['id'];
            $c = $cur[$id] ?? 0.0; $pv = $prev[$id] ?? 0.0; $an = $ang[$id] ?? null;
            if (!$a['aktif'] && !$c && !$pv) continue;
            $r = $a + ['cur' => $c, 'prev' => $pv, 'ang' => $an];
            $g = $a['grup'] ?: null;
            if ($last === false || $g === null || $g !== $last) { $blok['grup'][] = ['nama' => $g, 'akun' => []]; }
            $blok['grup'][count($blok['grup']) - 1]['akun'][] = $r;
            $last = $g ?? false;
            $blok['total'] += $c; $blok['prev'] += $pv;
            if ($an !== null) { $blok['ang'] += $an; $blok['ada_ang'] = true; }
        }
        $tampil = $hanyaPos || ($p['aktif'] && $p['jenis'] === 'rutin') || abs($blok['total']) > 0.004;
        if ($tampil) $out[] = $blok;
    }
    return $out;
}

/** Rincian transaksi satu pos, dikelompokkan per akun → subkelompok. */
function rincian_pos(string $bulan, int $posId): array {
    $akun = rows('SELECT * FROM akun WHERE pos_id = ? ORDER BY urutan, id', [$posId]);
    $trx = rows('SELECT * FROM transaksi WHERE bulan = ? AND pos_id = ? ORDER BY (subkelompok IS NULL), subkelompok, tanggal, id', [$bulan, $posId]);
    $by = []; foreach ($trx as $t) $by[(int)$t['akun_id']][] = $t;
    $out = [];
    foreach ($akun as $a) {
        $list = $by[(int)$a['id']] ?? [];
        if (!$list && !$a['aktif']) continue;
        $sub = [];
        foreach ($list as $t) $sub[$t['subkelompok'] ?? ''][] = $t;
        $out[] = ['akun' => $a, 'sub' => $sub, 'total' => array_sum(array_map(fn($t) => (float)$t['biaya'], $list)), 'n' => count($list)];
        unset($by[(int)$a['id']]);
    }
    return $out;
}
