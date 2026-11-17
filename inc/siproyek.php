<?php
/**
 * Sambungan ke SIPROYEK (Sistem Informasi Proyek HYR).
 * Yang ditarik ke SISMENKEU: pengajuan dana proyek (tabel `funds`) yang sudah DISETUJUI Manajer/Direktur,
 * masuk ke antrean Pembayaran. Setelah Finance membayar di SISMENKEU, status "Dibayar" (tanggal, referensi,
 * tautan bukti bayar) ditulis balik ke SIPROYEK.
 *
 * Akun tujuan dipetakan per proyek (pengaturan `sp_map_{id proyek}`, cadangan `sp_map_0`).
 * Kelompok biaya SIPROYEK (Pekerjaan Desain, Operasional, ...) menjadi sub-kelompok.
 * Kunci sumber_ref: `fund:{id}`; sumber transaksi: `sp_dana`.
 *
 * Hak database untuk user SISMENKEU pada database SIPROYEK:
 *   SELECT (semua tabel), UPDATE pada `funds`, INSERT pada `fund_logs`.
 */

const SP_PENANDA = 'SISMENKEU';   // awalan paid_ref di SIPROYEK untuk pembayaran yang dicatat dari SISMENKEU

function sp_aktif(): bool { return defined('SP_DB_NAME') && SP_DB_NAME !== ''; }
function sp_url(string $hal): ?string { return defined('SP_URL') && SP_URL ? rtrim(SP_URL, '/') . '/' . $hal : null; }
/** Akun tujuan untuk proyek; -1 = jangan ditarik. */
function sp_map(int $proyekId): ?int {
    $v = pengaturan('sp_map_' . $proyekId, '');
    if ($v === '' && $proyekId) $v = pengaturan('sp_map_0', '0');
    $v = (int)$v;
    return $v > 0 ? $v : null;
}
function sp_proyek(): array {
    if (!sp_db()) return [];
    try { return sp_rows('SELECT id, name, code, status FROM projects ORDER BY (status = \'Selesai\'), name'); } catch (Throwable $e) { return []; }
}

/** Pengajuan dana SIPROYEK untuk satu bulan laporan (bulan dari tanggal pengajuan), sudah dipetakan ke akun. */
function sp_kandidat(string $bulan): array {
    if (!sp_db()) return [];
    $akunPos = []; foreach (rows('SELECT id, pos_id FROM akun') as $a) $akunPos[(int)$a['id']] = (int)$a['pos_id'];
    $awal = $bulan . '-01'; $akhir = date('Y-m-t', strtotime($awal));
    $data = sp_rows("SELECT f.id, f.no, f.kind, f.fund_date, f.title, f.cat, f.amount, f.payee, f.status, f.paid_date, f.paid_ref, f.decided_at,
                            f.bank_name, f.bank_account, f.bank_holder, f.project_id,
                            pr.name AS proyek, pr.code AS kode, po.no AS po_no, po.vendor_name, u.name AS oleh
                     FROM funds f JOIN projects pr ON pr.id = f.project_id
                     LEFT JOIN purchase_orders po ON po.id = f.po_id
                     LEFT JOIN users u ON u.id = f.created_by
                     WHERE f.status IN ('Disetujui', 'Dibayar') AND f.fund_date BETWEEN ? AND ?
                     ORDER BY f.fund_date, f.id", [$awal, $akhir]);
    $out = [];
    foreach ($data as $f) {
        $akun = sp_map((int)$f['project_id']);
        $dibayarSp = $f['status'] === 'Dibayar' && !str_starts_with((string)$f['paid_ref'], SP_PENANDA);
        $out[] = [
            'ref' => 'fund:' . $f['id'], 'sumber' => 'sp_dana', 'kunci' => 'proyek_' . $f['project_id'],
            'no_bukti' => mb_substr($f['no'], 0, 40), 'bulan' => $bulan, 'tanggal' => $f['fund_date'],
            'uraian' => mb_substr($f['title'], 0, 255),
            'vendor' => ($f['payee'] ?: $f['vendor_name']) ?: null, 'pic' => $f['oleh'],
            'biaya' => round((float)$f['amount'], 2),
            'akun_id' => $akun, 'pos_id' => $akun ? ($akunPos[$akun] ?? null) : null,
            'subkelompok' => mb_substr((string)$f['cat'], 0, 100) ?: null,
            'proyek' => $f['proyek'], 'proyek_id' => (int)$f['project_id'],
            'info' => trim('Proyek ' . $f['proyek'] . ($f['po_no'] ? ' · PO ' . $f['po_no'] : '') . ($f['kind'] && $f['kind'] !== 'Pengajuan dana' ? ' · ' . $f['kind'] : '')),
            'final' => true,
            'url' => sp_url('dana.php?id=' . $f['id']),
            // Sudah ditandai dibayar langsung di SIPROYEK (bukan oleh SISMENKEU)? Jangan masuk antrean bayar lagi.
            'bayar_sk' => $dibayarSp ? [$f['paid_date'] ?: $f['fund_date'], 'Transfer', (float)$f['amount'], $f['paid_ref']] : null,
        ];
    }
    return $out;
}

/** Bandingkan data SIPROYEK dengan yang sudah ada di SISMENKEU (struktur sama dengan sk_bandingkan). */
function sp_bandingkan(string $bulan): array {
    $kand = sp_kandidat($bulan);
    $refs = array_column($kand, 'ref');
    $ada = [];
    $sqlAda = "SELECT * FROM transaksi WHERE (bulan = ? AND sumber = 'sp_dana')"; $par = [$bulan];
    if ($refs) { $sqlAda .= ' OR sumber_ref IN (' . implode(',', array_fill(0, count($refs), '?')) . ')'; $par = array_merge($par, $refs); }
    foreach (rows($sqlAda, $par) as $t) if ($t['sumber'] === 'sp_dana') $ada[$t['sumber_ref']] = $t;

    $h = ['baru' => [], 'berubah' => [], 'sama' => [], 'hilang' => [], 'tanpa_map' => []];
    foreach ($kand as $k) {
        $t = $ada[$k['ref']] ?? null;
        if (!$t && (!$k['akun_id'] || !$k['pos_id'])) { $h['tanpa_map'][] = $k; continue; }
        if (!$t) { $h['baru'][] = $k; continue; }
        $beda = [];
        if (abs((float)$t['biaya'] - $k['biaya']) > 0.004) $beda[] = 'nominal ' . rupiah($t['biaya']) . ' → ' . rupiah($k['biaya']);
        if ((string)$t['tanggal'] !== (string)$k['tanggal']) $beda[] = 'tanggal';
        if ($t['uraian'] !== $k['uraian']) $beda[] = 'uraian';
        if ((string)$t['vendor'] !== (string)$k['vendor']) $beda[] = 'penerima';
        if ($t['status_bayar'] === 'belum' && $k['bayar_sk']) $beda[] = 'sudah dibayar di SIPROYEK';
        if ($beda) $h['berubah'][] = $k + ['trx' => $t, 'beda' => $beda];
        else $h['sama'][] = $k + ['trx' => $t];
        unset($ada[$k['ref']]);
    }
    // Sudah ditarik tetapi tidak lagi disetujui / dihapus / tanggalnya pindah bulan di SIPROYEK
    foreach ($ada as $t) if ($t['bulan'] === $bulan) $h['hilang'][] = $t;
    return $h;
}

/** Tarik: tambah yang baru, perbarui yang berubah. $hapus = id transaksi "hilang" yang dihapus. */
function sp_terapkan(string $bulan, array $hapus = []): array {
    wajib_buka($bulan);
    $h = sp_bandingkan($bulan);
    $uid = $_SESSION['uid'] ?? null; $n = ['baru' => 0, 'ubah' => 0, 'hapus' => 0];
    db()->beginTransaction();
    try {
        foreach ($h['baru'] as $k) {
            $sdh = $k['bayar_sk'];
            q('INSERT INTO transaksi (no_bukti, bulan, tanggal, pos_id, akun_id, subkelompok, uraian, biaya, pic, vendor, sumber, sumber_ref, sumber_info, status_bayar, tgl_bayar, metode_bayar, nominal_bayar, catatan_bayar, sk_tulis, dibuat_oleh, created_at)
               VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
              [$k['no_bukti'], $k['bulan'], $k['tanggal'], $k['pos_id'], $k['akun_id'], $k['subkelompok'], $k['uraian'], $k['biaya'], $k['pic'], $k['vendor'] ? mb_substr($k['vendor'], 0, 150) : null,
               'sp_dana', $k['ref'], mb_substr($k['info'], 0, 255),
               $sdh ? 'dibayar' : 'belum', $sdh[0] ?? null, $sdh[1] ?? null, $sdh[2] ?? null,
               $sdh ? mb_substr('Sudah dibayar di SIPROYEK' . ($sdh[3] ? ' · ref ' . $sdh[3] : ''), 0, 255) : null, $sdh ? 'ok' : null, $uid, now()]);
            $n['baru']++;
        }
        foreach ($h['berubah'] as $k) {
            $t = $k['trx'];
            if (bulan_tutup($t['bulan'])) continue;
            q('UPDATE transaksi SET tanggal = ?, uraian = ?, biaya = ?, vendor = ?, pic = ?, sumber_info = ?, diubah_oleh = ?, updated_at = ? WHERE id = ?',
              [$k['tanggal'], $k['uraian'], $k['biaya'], $k['vendor'] ? mb_substr($k['vendor'], 0, 150) : null, $k['pic'], mb_substr($k['info'], 0, 255), $uid, now(), $t['id']]);
            if ($t['status_bayar'] === 'belum' && ($s = $k['bayar_sk'])) {
                q("UPDATE transaksi SET status_bayar = 'dibayar', tgl_bayar = ?, metode_bayar = ?, nominal_bayar = ?, catatan_bayar = ?, sk_tulis = 'ok', dibayar_at = ? WHERE id = ?",
                  [$s[0], $s[1], $s[2], mb_substr('Dibayar langsung di SIPROYEK' . ($s[3] ? ' · ref ' . $s[3] : ''), 0, 255), now(), $t['id']]);
            }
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
    if ($n['baru'] || $n['ubah'] || $n['hapus']) log_act('Tarik SIPROYEK ' . bulan_label($bulan) . ": {$n['baru']} baru, {$n['ubah']} diperbarui, {$n['hapus']} dihapus", 'sinkron');
    set_pengaturan('sp_sinkron_terakhir', now());
    return $n;
}

/** Tarik otomatis (tanpa menghapus); paling sering 1x per 2 menit per bulan. */
function sp_otomatis(string $bulan): ?array {
    if (!sp_aktif() || pengaturan('sp_otomatis', '1') !== '1' || !boleh_ubah()) return null;
    if (($_SESSION['sp_auto'][$bulan] ?? 0) > time() - 120) return null;
    $_SESSION['sp_auto'][$bulan] = time();
    try {
        if (!sp_db() || bulan_tutup($bulan)) return null;
        sp_tulis_ulang();
        return sp_terapkan($bulan);
    } catch (Throwable $e) { error_log('[SISMENKEU] Tarik SIPROYEK otomatis gagal: ' . $e->getMessage()); return null; }
}
/** Antrean pembayaran: 2 bulan lalu s.d. bulan depan. */
function sp_otomatis_rentang(): array {
    $n = ['baru' => 0, 'ubah' => 0];
    for ($i = -2; $i <= 1; $i++) { $r = sp_otomatis(bulan_geser(date('Y-m'), $i)); if ($r) { $n['baru'] += $r['baru']; $n['ubah'] += $r['ubah']; } }
    return $n;
}

/** Data pengajuan di SIPROYEK untuk satu transaksi (rekening, rincian, PO). */
function sp_dana(array $t): ?array {
    if (!str_starts_with((string)$t['sumber_ref'], 'fund:') || !sp_db()) return null;
    $id = (int)substr($t['sumber_ref'], 5);
    try {
        $f = sp_rows('SELECT f.*, pr.name AS proyek, po.no AS po_no, po.vendor_name, po.vendor_phone, po.vendor_address, po.total AS po_total
                      FROM funds f JOIN projects pr ON pr.id = f.project_id LEFT JOIN purchase_orders po ON po.id = f.po_id WHERE f.id = ?', [$id])[0] ?? null;
        if (!$f) return null;
        $f['items'] = sp_rows('SELECT description, amount FROM fund_items WHERE fund_id = ? ORDER BY sort, id', [$id]);
    } catch (Throwable $e) { return null; }
    $rinci = array_filter(['Bank' => trim((string)$f['bank_name']), 'No. rekening' => trim((string)$f['bank_account']), 'Atas nama' => trim((string)$f['bank_holder'])], fn($v) => $v !== '');
    $f['rekening'] = $rinci ? ['teks' => mb_substr(implode(' · ', array_map(fn($l, $v) => $l === 'Atas nama' ? 'a.n. ' . $v : $v, array_keys($rinci), $rinci)), 0, 150), 'rincian' => $rinci] : null;
    return $f;
}

// =====================================================================
//  TULIS BALIK KE SIPROYEK
// =====================================================================
function sp_tulis_aktif(): bool { return sp_aktif() && pengaturan('bayar_tulis_siproyek', '1') === '1'; }

/**
 * Kirim status pembayaran transaksi ke pengajuan dana SIPROYEK.
 * Dibayar: status Dibayar + tanggal, referensi (diawali "SISMENKEU"), tautan bukti bayar.
 * Dibatalkan: kembali ke Disetujui, hanya bila sebelumnya dibayar lewat SISMENKEU.
 * Hasil dicatat di transaksi.sk_tulis (ok/gagal) supaya yang gagal dicoba lagi otomatis.
 */
function sp_tulis_bayar(int $trxId): bool {
    $t = row('SELECT * FROM transaksi WHERE id = ?', [$trxId]);
    if (!$t || $t['sumber'] !== 'sp_dana' || !sp_tulis_aktif() || !str_starts_with((string)$t['sumber_ref'], 'fund:')) return false;
    $fid = (int)substr($t['sumber_ref'], 5);
    $pdo = sp_db();
    if (!$pdo) { q("UPDATE transaksi SET sk_tulis = 'gagal', sk_tulis_pesan = ? WHERE id = ?", ['Tidak tersambung ke database SIPROYEK.', $trxId]); return false; }
    try {
        $f = sp_rows('SELECT id, status, paid_ref FROM funds WHERE id = ?', [$fid])[0] ?? null;
        if (!$f) throw new RuntimeException('Pengajuan dana tidak ditemukan lagi di SIPROYEK.');
        $dariKita = str_starts_with((string)$f['paid_ref'], SP_PENANDA);
        if ($t['status_bayar'] === 'dibayar') {
            if ($f['status'] === 'Dibayar' && !$dariKita) { q("UPDATE transaksi SET sk_tulis = 'ok', sk_tulis_pesan = NULL WHERE id = ?", [$trxId]); return true; }   // sudah ditandai di SIPROYEK sendiri
            $ref = mb_substr(SP_PENANDA . ' · ' . $t['metode_bayar'] . ($t['catatan_bayar'] ? ' · ' . $t['catatan_bayar'] : ''), 0, 100);
            $url = bukti_url($trxId);
            $pdo->prepare("UPDATE funds SET status = 'Dibayar', paid_by = NULL, paid_at = ?, paid_date = ?, paid_ref = ?, paid_proof = ?, updated_at = ? WHERE id = ? AND status IN ('Disetujui', 'Dibayar')")
                ->execute([$t['dibayar_at'] ?: now(), $t['tgl_bayar'], $ref, ($url && strlen($url) <= 100) ? $url : null, now(), $fid]);
            if (!$dariKita || $f['status'] !== 'Dibayar')
                sp_log($fid, 'Dibayar Finance Operasional via SISMENKEU: ' . rupiah($t['nominal_bayar']) . ' (' . $t['metode_bayar'] . ') tanggal ' . tgl($t['tgl_bayar']) . ($t['rekening_bayar'] ? ' ke ' . $t['rekening_bayar'] : ''));
        } else {
            if ($f['status'] === 'Dibayar' && $dariKita) {
                $pdo->prepare("UPDATE funds SET status = 'Disetujui', paid_by = NULL, paid_at = NULL, paid_date = NULL, paid_ref = NULL, paid_proof = NULL, updated_at = ? WHERE id = ?")->execute([now(), $fid]);
                sp_log($fid, 'Pembayaran dibatalkan Finance Operasional di SISMENKEU; pengajuan kembali menunggu dibayar.');
            }
        }
        q("UPDATE transaksi SET sk_tulis = 'ok', sk_tulis_pesan = NULL WHERE id = ?", [$trxId]);
        return true;
    } catch (PDOException | RuntimeException $e) {
        $msg = str_contains($e->getMessage(), 'denied') ? 'User database SISMENKEU belum diberi izin UPDATE pada tabel funds (dan INSERT pada fund_logs) di SIPROYEK.' : $e->getMessage();
        q("UPDATE transaksi SET sk_tulis = 'gagal', sk_tulis_pesan = ? WHERE id = ?", [mb_substr($msg, 0, 255), $trxId]);
        error_log('[SISMENKEU] Tulis ke SIPROYEK gagal: ' . $e->getMessage());
        return false;
    }
}
function sp_log(int $fid, string $teks): void {
    try { sp_db()->prepare('INSERT INTO fund_logs (fund_id, user_id, text, created_at) VALUES (?, NULL, ?, ?)')->execute([$fid, mb_substr($teks, 0, 500), now()]); }
    catch (PDOException $e) { error_log('[SISMENKEU] fund_logs SIPROYEK: ' . $e->getMessage()); }
}
function sp_tulis_ulang(): int {
    if (!sp_tulis_aktif() || !sp_db()) return 0;
    $n = 0;
    foreach (rows("SELECT id FROM transaksi WHERE sumber = 'sp_dana' AND sk_tulis = 'gagal' LIMIT 20") as $r) { try { if (sp_tulis_bayar((int)$r['id'])) $n++; } catch (Throwable $e) {} }
    return $n;
}
/** Tulis balik ke sistem asal transaksi (SIKENDALI atau SIPROYEK). */
function tulis_bayar_asal(int $trxId): bool {
    $s = (string)val('SELECT sumber FROM transaksi WHERE id = ?', [$trxId]);
    return $s === 'sp_dana' ? sp_tulis_bayar($trxId) : sk_tulis_bayar($trxId);
}
