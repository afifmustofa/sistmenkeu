<?php
/**
 * Sambungan ke SIKENDALI (baca-saja).
 * Yang ditarik ke SIKOPS:
 *  1. Pengajuan dana yang sudah DISETUJUI (sk_pengajuan). Bila realisasi belanja sudah dikonfirmasi
 *     Manager Finance, nominal memakai angka realisasi; bila belum, memakai nominal yang disetujui.
 *  2. Belanja sendiri / kas kecil Tim Dapur & Laundry (sk_kas).
 * Setiap data SIKENDALI hanya masuk sekali (kunci sumber_ref), dan diperbarui bila berubah di SIKENDALI.
 */

/** kunci pemetaan => [label, subkelompok default, unit] */
const SK_SUMBER = [
    'menu_5hari'      => ['Pengajuan bahan menu 5 harian', 'Kebutuhan Lauk Pauk', 'dapur'],
    'gudang_bulanan'  => ['Pengajuan stok gudang bulanan', 'Stok Bulanan Gudang Dapur', 'dapur'],
    'beras_bulanan'   => ['Pengajuan beras bulanan', 'Beras', 'dapur'],
    'kas_dapur'       => ['Belanja sendiri (kas kecil) Dapur', 'Belanja Kas Kecil', 'dapur'],
    'laundry_bulanan' => ['Pengajuan perlengkapan laundry', null, 'laundry'],
    'kas_laundry'     => ['Belanja sendiri (kas kecil) Laundry', 'Belanja Kas Kecil', 'laundry'],
];

function sk_aktif(): bool { return defined('SK_DB_NAME') && SK_DB_NAME !== ''; }
function sk_url(string $hal): ?string { return defined('SK_URL') && SK_URL ? rtrim(SK_URL, '/') . '/' . $hal : null; }
function sk_map(string $kunci): ?int { $v = (int)pengaturan('map_' . $kunci, '0'); return $v ?: null; }

/** Data SIKENDALI untuk satu bulan laporan, sudah dipetakan ke akun SIKOPS. */
function sk_kandidat(string $bulan): array {
    if (!sk_db()) return [];
    $akunPos = []; foreach (rows('SELECT id, pos_id FROM akun') as $a) $akunPos[(int)$a['id']] = (int)$a['pos_id'];
    $out = [];

    // 1) Pengajuan dana disetujui (bulan anggaran = bulan laporan)
    $peng = sk_rows("SELECT p.id, p.no_pengajuan, p.jenis, p.bulan, p.tanggal, p.judul, p.total, p.realisasi, p.status_realisasi,
                            u.nama AS oleh, po.no_po, po.cara_bayar, v.nama AS vendor,
                            (SELECT GROUP_CONCAT(DISTINCT i.supplier ORDER BY i.supplier SEPARATOR ', ') FROM pengajuan_item i WHERE i.pengajuan_id = p.id AND i.supplier IS NOT NULL AND i.supplier <> '') AS supplier
                     FROM pengajuan p
                     LEFT JOIN users u ON u.id = p.dibuat_oleh
                     LEFT JOIN po ON po.id = p.po_id
                     LEFT JOIN vendor v ON v.id = po.vendor_id
                     WHERE p.status = 'disetujui' AND p.bulan = ?
                     ORDER BY p.tanggal, p.id", [$bulan]);
    foreach ($peng as $p) {
        $k = $p['jenis'];
        $selesai = $p['status_realisasi'] === 'selesai' && $p['realisasi'] !== null;
        $akun = sk_map($k);
        $out[] = [
            'ref' => 'peng:' . $p['id'], 'sumber' => 'sk_pengajuan', 'kunci' => $k,
            'no_bukti' => $p['no_pengajuan'], 'bulan' => $p['bulan'], 'tanggal' => $p['tanggal'],
            'uraian' => mb_substr($p['judul'], 0, 255), 'vendor' => $p['vendor'] ?: $p['supplier'], 'pic' => $p['oleh'],
            'biaya' => round((float)($selesai ? $p['realisasi'] : $p['total']), 2),
            'akun_id' => $akun, 'pos_id' => $akun ? ($akunPos[$akun] ?? null) : null,
            'subkelompok' => SK_SUMBER[$k][1] ?? null,
            'info' => trim(($p['no_po'] ? 'PO ' . $p['no_po'] . ' · ' : '') . ($selesai ? 'realisasi dikonfirmasi' : 'nominal disetujui, realisasi belum dikonfirmasi') . ($p['cara_bayar'] === 'cash' ? ' · cash' : '')),
            'final' => $selesai,
            'url' => sk_url('pengajuan_view.php?id=' . $p['id']),
        ];
    }

    // 2) Belanja sendiri / kas kecil (tanggal belanja di bulan laporan)
    $awal = $bulan . '-01'; $akhir = date('Y-m-t', strtotime($awal));
    $kas = sk_rows("SELECT d.id, d.no_dok, d.tanggal, d.unit, d.sumber AS toko, d.no_ref, u.nama AS oleh,
                           (SELECT COALESCE(SUM(i.delta * i.harga_satuan), 0) FROM stok_item i WHERE i.dokumen_id = d.id) AS total,
                           (SELECT GROUP_CONCAT(b.nama ORDER BY i.id SEPARATOR ', ') FROM stok_item i JOIN bahan b ON b.id = i.bahan_id WHERE i.dokumen_id = d.id) AS barang
                    FROM stok_dokumen d LEFT JOIN users u ON u.id = d.dibuat_oleh
                    WHERE d.jenis = 'masuk' AND d.sumber_tipe = 'pasar' AND d.tanggal BETWEEN ? AND ?
                    ORDER BY d.tanggal, d.id", [$awal, $akhir]);
    foreach ($kas as $d) {
        $k = $d['unit'] === 'laundry' ? 'kas_laundry' : 'kas_dapur';
        $akun = sk_map($k);
        $barang = (string)$d['barang'];
        $out[] = [
            'ref' => 'kas:' . $d['id'], 'sumber' => 'sk_kas', 'kunci' => $k,
            'no_bukti' => $d['no_dok'], 'bulan' => $bulan, 'tanggal' => $d['tanggal'],
            'uraian' => mb_substr('Belanja kas kecil ' . ($d['unit'] === 'laundry' ? 'Laundry' : 'Dapur') . ($barang ? ': ' . $barang : ''), 0, 255),
            'vendor' => $d['toko'], 'pic' => $d['oleh'],
            'biaya' => round((float)$d['total'], 2),
            'akun_id' => $akun, 'pos_id' => $akun ? ($akunPos[$akun] ?? null) : null,
            'subkelompok' => SK_SUMBER[$k][1],
            'info' => 'Kas kecil' . ($d['no_ref'] ? ' · nota ' . $d['no_ref'] : ''),
            'final' => true,
            'url' => sk_url('stok_dokumen.php?id=' . $d['id']),
        ];
    }
    return $out;
}

/** Bandingkan data SIKENDALI dengan yang sudah ada di SIKOPS. */
function sk_bandingkan(string $bulan): array {
    $kand = sk_kandidat($bulan);
    $refs = array_column($kand, 'ref');
    $ada = [];
    $sqlAda = "SELECT * FROM transaksi WHERE (bulan = ? AND sumber IN ('sk_pengajuan','sk_kas'))";
    $par = [$bulan];
    if ($refs) { $sqlAda .= ' OR sumber_ref IN (' . implode(',', array_fill(0, count($refs), '?')) . ')'; $par = array_merge($par, $refs); }
    foreach (rows($sqlAda, $par) as $t) $ada[$t['sumber_ref']] = $t;

    $h = ['baru' => [], 'berubah' => [], 'sama' => [], 'hilang' => [], 'tanpa_map' => []];
    foreach ($kand as $k) {
        if (!$k['akun_id'] || !$k['pos_id']) { $h['tanpa_map'][] = $k; continue; }
        $t = $ada[$k['ref']] ?? null;
        if (!$t) { $h['baru'][] = $k; continue; }
        $beda = [];
        if (abs((float)$t['biaya'] - $k['biaya']) > 0.004) $beda[] = 'nominal ' . rupiah($t['biaya']) . ' → ' . rupiah($k['biaya']);
        if ($t['bulan'] !== $k['bulan']) $beda[] = 'bulan ' . bulan_label($t['bulan']) . ' → ' . bulan_label($k['bulan']);
        if ((string)$t['tanggal'] !== (string)$k['tanggal']) $beda[] = 'tanggal';
        if ($t['uraian'] !== $k['uraian']) $beda[] = 'uraian';
        if ((string)$t['vendor'] !== (string)$k['vendor']) $beda[] = 'vendor';
        if ($beda) $h['berubah'][] = $k + ['trx' => $t, 'beda' => $beda];
        else $h['sama'][] = $k + ['trx' => $t];
        unset($ada[$k['ref']]);
    }
    // Sudah ditarik tetapi tidak lagi memenuhi syarat (dibatalkan/ditolak/dihapus di SIKENDALI)
    foreach ($ada as $t) if ($t['bulan'] === $bulan) $h['hilang'][] = $t;
    return $h;
}

/** Tarik: tambah yang baru, perbarui yang berubah. $hapus = id transaksi "hilang" yang dihapus. */
function sk_terapkan(string $bulan, array $hapus = []): array {
    wajib_buka($bulan);
    $h = sk_bandingkan($bulan);
    $uid = $_SESSION['uid'] ?? null; $n = ['baru' => 0, 'ubah' => 0, 'hapus' => 0];
    db()->beginTransaction();
    try {
        foreach ($h['baru'] as $k) {
            if ($k['bulan'] !== $bulan && bulan_tutup($k['bulan'])) continue;
            $kas = $k['sumber'] === 'sk_kas';   // kas kecil sudah dibayar dari kas kecil; pengajuan dana menunggu dibayar Finance
            q('INSERT INTO transaksi (no_bukti, bulan, tanggal, pos_id, akun_id, subkelompok, uraian, biaya, pic, vendor, sumber, sumber_ref, sumber_info, status_bayar, tgl_bayar, metode_bayar, nominal_bayar, dibuat_oleh, created_at)
               VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
              [$k['no_bukti'], $k['bulan'], $k['tanggal'], $k['pos_id'], $k['akun_id'], $k['subkelompok'], $k['uraian'], $k['biaya'], $k['pic'], $k['vendor'] ? mb_substr($k['vendor'], 0, 150) : null, $k['sumber'], $k['ref'], mb_substr($k['info'], 0, 255),
               $kas ? 'dibayar' : 'belum', $kas ? $k['tanggal'] : null, $kas ? 'Kas kecil' : null, $kas ? $k['biaya'] : null, $uid, now()]);
            $n['baru']++;
        }
        foreach ($h['berubah'] as $k) {
            if (bulan_tutup($k['trx']['bulan']) || bulan_tutup($k['bulan'])) continue;
            q('UPDATE transaksi SET bulan = ?, tanggal = ?, uraian = ?, biaya = ?, vendor = ?, pic = ?, sumber_info = ?, diubah_oleh = ?, updated_at = ? WHERE id = ?',
              [$k['bulan'], $k['tanggal'], $k['uraian'], $k['biaya'], $k['vendor'] ? mb_substr($k['vendor'], 0, 150) : null, $k['pic'], mb_substr($k['info'], 0, 255), $uid, now(), $k['trx']['id']]);
            $n['ubah']++;
        }
        $idHilang = array_map(fn($t) => (int)$t['id'], $h['hilang']);
        foreach ($hapus as $id) {
            if (!in_array((int)$id, $idHilang, true)) continue;
            hapus_lampiran_ref('bayar', (int)$id);
            q('DELETE FROM transaksi WHERE id = ?', [(int)$id]);
            $n['hapus']++;
        }
        db()->commit();
    } catch (Throwable $e) { db()->rollBack(); throw $e; }
    if ($n['baru'] || $n['ubah'] || $n['hapus']) log_act('Tarik SIKENDALI ' . bulan_label($bulan) . ": {$n['baru']} baru, {$n['ubah']} diperbarui, {$n['hapus']} dihapus", 'sinkron');
    set_pengaturan('sinkron_terakhir', now());
    return $n;
}

/** Tarik otomatis (tanpa menghapus) saat laporan dibuka; paling sering 1x per 2 menit per bulan. */
function sk_otomatis(string $bulan): ?array {
    if (!sk_aktif() || pengaturan('sinkron_otomatis', '1') !== '1' || !boleh_ubah()) return null;
    if (($_SESSION['sk_auto'][$bulan] ?? 0) > time() - 120) return null;
    $_SESSION['sk_auto'][$bulan] = time();
    try {
        if (!sk_db() || bulan_tutup($bulan)) return null;
        return sk_terapkan($bulan);
    } catch (Throwable $e) {
        error_log('[SIKOPS] Tarik otomatis gagal: ' . $e->getMessage());
        return null;
    }
}

/** Tarik otomatis untuk beberapa bulan sekaligus (antrean pembayaran): 2 bulan lalu s.d. bulan depan. */
function sk_otomatis_rentang(): array {
    $n = ['baru' => 0, 'ubah' => 0];
    for ($i = -2; $i <= 1; $i++) {
        $r = sk_otomatis(bulan_geser(date('Y-m'), $i));
        if ($r) { $n['baru'] += $r['baru']; $n['ubah'] += $r['ubah']; }
    }
    return $n;
}

/**
 * Rekening tujuan yang diisi tim logistik di SIKENDALI (data vendor / PO).
 * Kolom dikenali dari namanya (bank, rekening, no_rek, atas_nama, ...), jadi tetap jalan
 * walau nama kolom di SIKENDALI sedikit berbeda. Hasil: ['teks' => 'BCA · 0123 · a.n. X', 'rincian' => [label => nilai]] atau null.
 */
function sk_rekening(int $pengajuanId): ?array {
    if (!sk_db()) return null;
    static $kol = null;
    if ($kol === null) {
        $kol = [];
        foreach (['vendor' => 'v', 'po' => 'po'] as $tabel => $alias) {
            try { $cols = sk_rows("SHOW COLUMNS FROM `$tabel`"); } catch (Throwable $e) { continue; }
            foreach ($cols as $c) if (preg_match('/(bank|rek|norek|atas_?nama|pemilik|a_?n_rek)/i', $c['Field']) && !preg_match('/^(bayar|kas)_/i', $c['Field'])) $kol[] = [$alias, $c['Field']];
        }
    }
    if (!$kol) return null;
    $sel = implode(', ', array_map(fn($k) => "{$k[0]}.`{$k[1]}` AS `{$k[0]}__{$k[1]}`", $kol));
    try {
        $r = sk_rows("SELECT $sel FROM pengajuan p JOIN po ON po.id = p.po_id LEFT JOIN vendor v ON v.id = po.vendor_id WHERE p.id = ?", [$pengajuanId])[0] ?? null;
    } catch (Throwable $e) { return null; }
    if (!$r) return null;
    $rinci = [];
    foreach ($kol as [$a, $f]) {
        $v = trim((string)($r["{$a}__{$f}"] ?? ''));
        if ($v === '') continue;
        $label = ucwords(str_replace('_', ' ', preg_replace('/^(no_?rek(ening)?|rekening)$/i', 'No. rekening', $f)));
        if (!isset($rinci[$label]) || $a === 'po') $rinci[$label] = $v;   // rekening khusus di PO menimpa rekening vendor
    }
    if (!$rinci) return null;
    $teks = implode(' · ', array_map(fn($l, $v) => preg_match('/atas|pemilik|a n/i', $l) ? 'a.n. ' . $v : $v, array_keys($rinci), $rinci));
    return ['teks' => mb_substr($teks, 0, 150), 'rincian' => $rinci];
}
