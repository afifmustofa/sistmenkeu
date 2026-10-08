<?php
/**
 * Notifikasi email (memakai fungsi mail() bawaan hosting cPanel).
 * Alamat penerima diambil dari kolom email di menu Pengguna. Setiap kiriman dicatat di notifikasi_log;
 * kiriman dengan $kunci yang sama tidak dikirim dua kali.
 */
function notif_aktif(): bool { return pengaturan('notif_email', '1') === '1' && defined('MAIL_FROM') && MAIL_FROM; }

/** Email pengguna aktif dengan peran tertentu. */
function email_peran(string ...$roles): array {
    $in = implode(',', array_fill(0, count($roles), '?'));
    return array_column(rows("SELECT email FROM users WHERE aktif = 1 AND email IS NOT NULL AND email <> '' AND role IN ($in)", $roles), 'email');
}

function kirim_email(array $tujuan, string $subjek, string $isiHtml, ?string $kunci = null): int {
    $tujuan = array_values(array_unique(array_filter(array_map('trim', $tujuan), fn($x) => filter_var($x, FILTER_VALIDATE_EMAIL))));
    if (!$tujuan || !notif_aktif()) return 0;
    if ($kunci && val("SELECT COUNT(*) FROM notifikasi_log WHERE kunci = ? AND status = 'terkirim'", [$kunci])) return 0;
    $url = defined('APP_URL') ? rtrim(APP_URL, '/') . '/' : '';
    $html = '<!doctype html><html><body style="margin:0;background:#eef1f5;font-family:Arial,sans-serif;color:#1b1d1c">'
          . '<div style="max-width:560px;margin:0 auto;padding:24px 16px"><div style="background:#fff;border-radius:14px;padding:22px">'
          . '<div style="font-size:12px;color:#1d6fb8;font-weight:bold;letter-spacing:.05em">' . e(APP_NAME) . ' · ' . e(APP_COMPANY) . '</div>'
          . '<h2 style="font-size:18px;margin:6px 0 14px">' . e($subjek) . '</h2>' . $isiHtml
          . ($url ? '<p style="margin-top:20px"><a href="' . e($url) . '" style="background:#1d6fb8;color:#fff;padding:10px 16px;border-radius:9px;text-decoration:none;display:inline-block">Buka ' . e(APP_NAME) . '</a></p>' : '')
          . '</div><p style="font-size:11px;color:#8a909a;text-align:center">Email otomatis dari ' . e(APP_NAME) . '. Atur penerima di menu Pengguna.</p></div></body></html>';
    $headers = "MIME-Version: 1.0\r\nContent-Type: text/html; charset=UTF-8\r\nFrom: " . APP_NAME . ' <' . MAIL_FROM . ">\r\nReply-To: " . MAIL_FROM . "\r\n";
    $ok = 0;
    foreach ($tujuan as $to) {
        $berhasil = @mail($to, '=?UTF-8?B?' . base64_encode('[' . APP_NAME . '] ' . $subjek) . '?=', $html, $headers);
        q('INSERT INTO notifikasi_log (kunci, tujuan, subjek, status, created_at) VALUES (?,?,?,?,?)', [$kunci ?? '-', $to, mb_substr($subjek, 0, 255), $berhasil ? 'terkirim' : 'gagal', now()]);
        if ($berhasil) $ok++;
    }
    return $ok;
}

function tabel_email(array $baris): string {
    $h = '<table style="width:100%;border-collapse:collapse;font-size:13px">';
    foreach ($baris as [$a, $b]) $h .= '<tr><td style="padding:6px 0;border-bottom:1px solid #eee">' . e($a) . '</td><td style="padding:6px 0;border-bottom:1px solid #eee;text-align:right;white-space:nowrap"><b>' . e($b) . '</b></td></tr>';
    return $h . '</table>';
}

/** Pengajuan baru dari SIKENDALI masuk antrean pembayaran → Finance & Manager. */
function notif_pengajuan_baru(array $kandidat): void {
    $b = array_values(array_filter($kandidat, fn($k) => $k['sumber'] === 'sk_pengajuan' && empty($k['bayar_sk'])));
    if (!$b) return;
    $tot = array_sum(array_column($b, 'biaya'));
    kirim_email(email_peran('finance', 'manager'), count($b) . ' pengajuan dana baru menunggu dibayar',
        '<p>Pengajuan dana berikut sudah disetujui di SIKENDALI dan masuk antrean pembayaran (total <b>' . e(rupiah($tot)) . '</b>):</p>'
        . tabel_email(array_map(fn($k) => [$k['no_bukti'] . ' · ' . $k['uraian'] . ($k['vendor'] ? ' · ' . $k['vendor'] : ''), rupiah($k['biaya'])], array_slice($b, 0, 15))),
        'peng-baru:' . implode(',', array_column($b, 'ref')));
}
/** Finance mencatat/mengubah pengeluaran → Manager perlu memverifikasi (maks. 1 email per jam). */
function notif_verifikasi_baru(int $n, float $total): void {
    $nTunggu = (int)val("SELECT COUNT(*) FROM transaksi WHERE status_verif = 'menunggu'");
    kirim_email(email_peran('manager'), $nTunggu . ' pengeluaran menunggu verifikasi',
        '<p>' . e(user()['nama'] ?? 'Finance') . ' baru mencatat ' . $n . ' pengeluaran (' . e(rupiah($total)) . '). Saat ini ada <b>' . $nTunggu . '</b> pengeluaran yang menunggu verifikasi Anda.</p>',
        'verif:' . date('Y-m-d-H'));
}
/** Manager mengembalikan pengeluaran → pencatatnya. */
function notif_dikembalikan(int $uid, array $list, string $catatan): void {
    $em = val('SELECT email FROM users WHERE id = ?', [$uid]);
    if (!$em) return;
    kirim_email([$em], count($list) . ' pengeluaran dikembalikan untuk diperbaiki',
        '<p>Manager Keuangan mengembalikan pengeluaran berikut dengan catatan: <i>' . e($catatan) . '</i></p>'
        . tabel_email(array_map(fn($t) => [$t['no_bukti'] . ' · ' . $t['uraian'], rupiah($t['biaya'])], $list)));
}
/** Buku bulan ditutup → Pimpinan & Manager. */
function notif_tutup_buku(string $bulan): void {
    $per = []; foreach (total_per_pos($bulan) as $pid => $v) $per[] = [val('SELECT nama FROM pos WHERE id = ?', [$pid]), rupiah($v)];
    kirim_email(email_peran('pimpinan', 'manager'), 'Laporan ' . bulan_label($bulan) . ' sudah tutup buku',
        '<p>Total pengeluaran ' . e(bulan_label($bulan)) . ': <b>' . e(rupiah(total_bulan($bulan))) . '</b>.</p>' . tabel_email($per),
        'tutup:' . $bulan . ':' . date('YmdHi'));
}
/** Ringkasan harian (dari cron): antrean bayar → Finance, verifikasi → Manager. */
function notif_harian(): int {
    $n = 0; $tgl = date('Y-m-d');
    $bel = belum_dibayar();
    if ($bel['n']) {
        $lama = (int)val("SELECT COUNT(*) FROM transaksi WHERE status_bayar = 'belum' AND tanggal < ?", [date('Y-m-d', strtotime('-7 days'))]);
        $n += kirim_email(email_peran('finance', 'manager'), $bel['n'] . ' pengajuan menunggu dibayar',
            '<p>Total <b>' . e(rupiah($bel['total'])) . '</b>' . ($lama ? ', ' . $lama . ' di antaranya sudah lebih dari 7 hari' : '') . '.</p>', 'harian-bayar:' . $tgl);
    }
    $v = (int)val("SELECT COUNT(*) FROM transaksi WHERE status_verif = 'menunggu'");
    if ($v) $n += kirim_email(email_peran('manager'), $v . ' pengeluaran menunggu verifikasi', '<p>Mohon diperiksa di menu Verifikasi.</p>', 'harian-verif:' . $tgl);
    return $n;
}
