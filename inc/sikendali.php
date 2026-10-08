<?php
/**
 * Sambungan ke SIKENDALI (baca-saja).
 * Yang ditarik ke SISMENKEU:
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

/** Data SIKENDALI untuk satu bulan laporan, sudah dipetakan ke akun SISMENKEU. */
function sk_kandidat(string $bulan): array {
    if (!sk_db()) return [];
    $akunPos = []; foreach (rows('SELECT id, pos_id FROM akun') as $a) $akunPos[(int)$a['id']] = (int)$a['pos_id'];
    $out = [];

    // 1) Pengajuan dana disetujui (bulan anggaran = bulan laporan)
    $peng = sk_rows("SELECT p.id, p.no_pengajuan, p.jenis, p.bulan, p.tanggal, p.judul, p.total, p.realisasi, p.status_realisasi,
                            u.nama AS oleh, po.no_po, po.cara_bayar, v.nama AS vendor, v.cara_bayar AS vendor_cara,
                            po.dibayar_at AS po_dibayar_at, po.bayar_tanggal, po.bayar_nominal, po.bayar_metode, po.kas_diserahkan_at, po.kas_tanggal, po.kas_nominal,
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
            // Sudah dibayar langsung di SIKENDALI (sebelum memakai SISMENKEU)? Jangan masuk antrean bayar lagi.
            'bayar_sk' => (($p['cara_bayar'] ?: ($p['vendor_cara'] === 'cash' ? 'cash' : 'transfer')) === 'cash')
                ? ($p['kas_diserahkan_at'] ? [$p['kas_tanggal'], 'Tunai', $p['kas_nominal']] : null)
                : ($p['po_dibayar_at'] ? [$p['bayar_tanggal'], 'Transfer', $p['bayar_nominal']] : null),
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

/** Bandingkan data SIKENDALI dengan yang sudah ada di SISMENKEU. */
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
            $sdh = $k['bayar_sk'] ?? null;     // sudah dibayar di SIKENDALI sebelum SISMENKEU dipakai
            q('INSERT INTO transaksi (no_bukti, bulan, tanggal, pos_id, akun_id, subkelompok, uraian, biaya, pic, vendor, sumber, sumber_ref, sumber_info, status_bayar, tgl_bayar, metode_bayar, nominal_bayar, dibuat_oleh, created_at)
               VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
              [$k['no_bukti'], $k['bulan'], $k['tanggal'], $k['pos_id'], $k['akun_id'], $k['subkelompok'], $k['uraian'], $k['biaya'], $k['pic'], $k['vendor'] ? mb_substr($k['vendor'], 0, 150) : null, $k['sumber'], $k['ref'], mb_substr($k['info'], 0, 255),
               ($kas || $sdh) ? 'dibayar' : 'belum', $kas ? $k['tanggal'] : ($sdh[0] ?? null), $kas ? 'Kas kecil' : ($sdh[1] ?? null), $kas ? $k['biaya'] : ($sdh[2] ?? null), $uid, now()]);
            $nid = (int)db()->lastInsertId();
            if ($kas) q('UPDATE transaksi SET rekening_id = ? WHERE id = ?', [rek_default('rek_kas_kecil'), $nid]);
            if ($sdh) q("UPDATE transaksi SET catatan_bayar = 'Sudah dibayar di SIKENDALI sebelum memakai SISMENKEU', sk_tulis = 'ok' WHERE id = ?", [$nid]);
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
    if ($n['baru']) { try { notif_pengajuan_baru($h['baru']); } catch (Throwable $e) { error_log('[SISMENKEU] notif: ' . $e->getMessage()); } }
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
        sk_tulis_ulang();
        return sk_terapkan($bulan);
    } catch (Throwable $e) {
        error_log('[SISMENKEU] Tarik otomatis gagal: ' . $e->getMessage());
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

// =====================================================================
//  TULIS BALIK KE SIKENDALI (pembayaran dipegang Finance Operasional di SISMENKEU)
//  Butuh hak UPDATE untuk user database SISMENKEU pada tabel `po` di database SIKENDALI.
// =====================================================================
const SK_METODE = ['Transfer' => 'Transfer bank', 'Giro/Cek' => 'Giro / cek', 'Tunai' => 'Tunai'];

function sk_tulis_aktif(): bool { return sk_aktif() && pengaturan('bayar_tulis_sikendali', '1') === '1'; }
function sk_kolom_po(string $kolom): bool {
    static $c = null;
    if ($c === null) { $c = []; try { foreach (sk_rows('SHOW COLUMNS FROM po') as $r) $c[$r['Field']] = true; } catch (Throwable $e) {} }
    return isset($c[$kolom]);
}
/** Data PO di SIKENDALI untuk satu transaksi pengajuan (null bila bukan dari PO). */
function sk_po(array $t): ?array {
    if (!str_starts_with((string)$t['sumber_ref'], 'peng:') || !sk_db()) return null;
    try {
        $po = sk_rows('SELECT po.*, v.cara_bayar AS vendor_cara FROM pengajuan p JOIN po ON po.id = p.po_id LEFT JOIN vendor v ON v.id = po.vendor_id WHERE p.id = ?', [(int)substr($t['sumber_ref'], 5)])[0] ?? null;
    } catch (Throwable $e) { return null; }
    if (!$po) return null;
    $po['cara'] = $po['cara_bayar'] ?: ($po['vendor_cara'] === 'cash' ? 'cash' : 'transfer');
    // tahap uang cash, sama dengan tahap_kas() di SIKENDALI
    $po['tahap'] = $po['cara'] !== 'cash' ? null : (!$po['kas_diserahkan_at'] ? 'serah' : (!$po['kas_diterima_at'] ? 'terima' : (!$po['dibayar_at'] ? 'pegang' : (!$po['kas_selesai_at'] ? 'lapor' : 'selesai'))));
    return $po;
}
const SK_TAHAP_KAS = [
    'serah' => ['Uang cash belum diserahkan', 'warn'], 'terima' => ['Menunggu Procurement mengonfirmasi uang diterima', 'warn'],
    'pegang' => ['Uang di Procurement, menunggu nota belanja', 'warn'], 'lapor' => ['Nota sudah diunggah, uang cash perlu diselesaikan', 'bad'],
    'selesai' => ['Uang cash selesai dipertanggungjawabkan', 'ok'],
];
/** Tautan bukti bayar yang bisa dibuka dari SIKENDALI tanpa login SISMENKEU (ditandatangani). */
function bukti_url(int $trxId): ?string {
    if (!defined('APP_URL') || !APP_URL || !defined('APP_SECRET') || !APP_SECRET) return null;
    return rtrim(APP_URL, '/') . '/bukti.php?t=' . $trxId . '&k=' . bukti_kunci($trxId);
}
function bukti_kunci(int $trxId): string { return substr(hash_hmac('sha256', 'bukti:' . $trxId, defined('APP_SECRET') ? APP_SECRET : ''), 0, 24); }

/**
 * Kirim status pembayaran transaksi ke PO SIKENDALI.
 * Transfer: mengisi "sudah dibayar" (tanggal, nominal, metode, bukti). Cash: mengisi "uang cash diserahkan ke Procurement".
 * Hasil dicatat di transaksi.sk_tulis (ok/gagal) supaya yang gagal dicoba lagi otomatis.
 * @throws RuntimeException bila perubahan tidak boleh (mis. Procurement sudah menerima uang cash)
 */
function sk_tulis_bayar(int $trxId): bool {
    $t = row('SELECT * FROM transaksi WHERE id = ?', [$trxId]);
    if (!$t || $t['sumber'] !== 'sk_pengajuan' || !sk_tulis_aktif()) return false;
    $po = sk_po($t);
    if (!$po) return false;
    $pdo = sk_db(); $lunas = $t['status_bayar'] === 'dibayar';
    $set = []; $par = [];
    $tambah = function (string $k, $v) use (&$set, &$par) { if ($k === 'bayar_sumber' || $k === 'bayar_bukti_url' || $k === 'kas_sumber') { if (!sk_kolom_po($k)) return; } $set[] = "`$k` = ?"; $par[] = $v; };
    $catat = 'Dibayar Finance Operasional via SISMENKEU' . ($t['catatan_bayar'] ? ' · ' . $t['catatan_bayar'] : '');
    try {
        if ($po['cara'] === 'cash') {
            if ($po['kas_diterima_at'] && (!$lunas || abs((float)$po['kas_nominal'] - (float)$t['nominal_bayar']) > 0.5 || $po['kas_tanggal'] !== $t['tgl_bayar']))
                throw new RuntimeException('Procurement sudah mengonfirmasi menerima uang cash di SIKENDALI, jadi penyerahan tidak bisa diubah/dibatalkan lagi.');
            if ($po['kas_diterima_at']) { q("UPDATE transaksi SET sk_tulis = 'ok', sk_tulis_pesan = NULL WHERE id = ?", [$trxId]); return true; }
            $tambah('kas_nominal', $lunas ? $t['nominal_bayar'] : null); $tambah('kas_tanggal', $lunas ? $t['tgl_bayar'] : null);
            $tambah('kas_catatan', $lunas ? mb_substr('Diserahkan Finance Operasional via SISMENKEU' . ($t['catatan_bayar'] ? ' · ' . $t['catatan_bayar'] : ''), 0, 255) : null);
            $tambah('kas_diserahkan_oleh', null); $tambah('kas_diserahkan_at', $lunas ? ($t['dibayar_at'] ?: now()) : null);
            $tambah('kas_sumber', $lunas ? 'sikops' : null);
        } else {
            if (!$lunas && $po['dibayar_at'] && sk_kolom_po('bayar_sumber') && $po['bayar_sumber'] !== 'sikops') { q("UPDATE transaksi SET sk_tulis = 'ok' WHERE id = ?", [$trxId]); return true; }
            $tambah('dibayar_at', $lunas ? ($t['dibayar_at'] ?: now()) : null); $tambah('dibayar_oleh', null);
            $tambah('bayar_tanggal', $lunas ? $t['tgl_bayar'] : null); $tambah('bayar_nominal', $lunas ? $t['nominal_bayar'] : null);
            $tambah('bayar_metode', $lunas ? (SK_METODE[$t['metode_bayar']] ?? $t['metode_bayar']) : null);
            $tambah('bayar_catatan', $lunas ? mb_substr($catat, 0, 255) : null);
            $tambah('bayar_sumber', $lunas ? 'sikops' : null); $tambah('bayar_bukti_url', $lunas ? bukti_url($trxId) : null);
        }
        $par[] = (int)$po['id'];
        $pdo->prepare('UPDATE po SET ' . implode(', ', $set) . ' WHERE id = ?')->execute($par);
        q("UPDATE transaksi SET sk_tulis = 'ok', sk_tulis_pesan = NULL WHERE id = ?", [$trxId]);
        return true;
    } catch (PDOException $e) {
        $msg = str_contains($e->getMessage(), 'denied') ? 'User database SISMENKEU belum diberi izin UPDATE pada tabel po di SIKENDALI.' : $e->getMessage();
        q("UPDATE transaksi SET sk_tulis = 'gagal', sk_tulis_pesan = ? WHERE id = ?", [mb_substr($msg, 0, 255), $trxId]);
        error_log('[SISMENKEU] Tulis ke SIKENDALI gagal: ' . $e->getMessage());
        return false;
    }
}
/** Selesaikan uang cash PO: sisa dikembalikan ke Finance / kekurangan diganti. Nominal keluar kas = belanja nyata. */
function sk_selesai_kas(int $trxId, string $catatan): void {
    $t = row('SELECT * FROM transaksi WHERE id = ?', [$trxId]);
    $po = $t ? sk_po($t) : null;
    if (!$po || $po['tahap'] !== 'lapor') throw new RuntimeException('Uang cash belum bisa diselesaikan (nota belanja belum diunggah Procurement).');
    $sel = round((float)$po['kas_nominal'] - (float)$po['bayar_nominal'], 2);
    sk_db()->prepare('UPDATE po SET kas_selisih = ?, kas_selesai_catatan = ?, kas_selesai_oleh = NULL, kas_selesai_at = ? WHERE id = ?')
        ->execute([$sel, mb_substr(trim('Diselesaikan Finance Operasional via SISMENKEU. ' . $catatan), 0, 255), now(), (int)$po['id']]);
    $lama = $t;
    q('UPDATE transaksi SET nominal_bayar = ?, catatan_bayar = ? WHERE id = ?', [(float)$po['bayar_nominal'],
      mb_substr(trim(($t['catatan_bayar'] ? $t['catatan_bayar'] . ' · ' : '') . 'Cash ' . rupiah($po['kas_nominal']) . ', belanja ' . rupiah($po['bayar_nominal']) . (abs($sel) < 0.5 ? ', pas' : ($sel > 0 ? ', sisa ' . rupiah($sel) . ' kembali' : ', kurang ' . rupiah(-$sel) . ' diganti'))), 0, 255), $trxId]);
    riwayat($trxId, 'selesai_cash', $lama);
}
/** Coba ulang penulisan yang sebelumnya gagal. */
function sk_tulis_ulang(): int {
    if (!sk_tulis_aktif() || !sk_db()) return 0;
    $n = 0;
    foreach (rows("SELECT id FROM transaksi WHERE sk_tulis = 'gagal' LIMIT 20") as $r) { try { if (sk_tulis_bayar((int)$r['id'])) $n++; } catch (Throwable $e) {} }
    return $n;
}
