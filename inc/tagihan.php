<?php
/**
 * Simpan tagihan bersama + pecah menjadi transaksi per akun sesuai persen.
 * $d: bulan, tanggal, nama, qty, satuan, harga, total, vendor, keterangan; $alok: [[akun_id, persen], ...]
 * @throws RuntimeException
 */
function simpan_tagihan(?int $id, array $d, array $alok, int $uid): int {
    wajib_buka($d['bulan']);
    if (trim($d['nama']) === '') throw new RuntimeException('Isi nama tagihan.');
    if ($d['total'] <= 0) throw new RuntimeException('Isi total tagihan (atau qty × harga).');
    if (!$alok) throw new RuntimeException('Tentukan minimal satu akun pembebanan.');
    $sp = array_sum(array_column($alok, 1));
    if ($sp > 100.0001) throw new RuntimeException('Jumlah persen pembagian ' . angka($sp) . '% melebihi 100%.');
    $akun = []; foreach (rows('SELECT id, pos_id FROM akun') as $a) $akun[(int)$a['id']] = (int)$a['pos_id'];
    foreach ($alok as [$aid, $p]) {
        if (!isset($akun[$aid])) throw new RuntimeException('Akun pembebanan tidak valid.');
        if ($p <= 0) throw new RuntimeException('Persen pembagian harus lebih dari 0.');
    }
    $own = db()->inTransaction() ? false : db()->beginTransaction();
    try {
        if ($id) {
            $lama = row('SELECT * FROM tagihan WHERE id = ?', [$id]);
            if (!$lama) throw new RuntimeException('Tagihan tidak ditemukan.');
            wajib_buka($lama['bulan']);
            q('UPDATE tagihan SET bulan=?, tanggal=?, nama=?, qty=?, satuan=?, harga=?, total=?, vendor=?, keterangan=?, rekening_id=? WHERE id=?',
              [$d['bulan'], $d['tanggal'], $d['nama'], $d['qty'], $d['satuan'], $d['harga'], $d['total'], $d['vendor'], $d['keterangan'], $d['rekening_id'] ?? null, $id]);
            q('DELETE FROM transaksi WHERE tagihan_id = ?', [$id]);
            $no = $lama['no_tagihan'];
        } else {
            $no = nomor_baru('tagihan', 'no_tagihan', 'TGH-' . str_replace('-', '', substr($d['bulan'], 2)) . '-');
            q('INSERT INTO tagihan (no_tagihan, bulan, tanggal, nama, qty, satuan, harga, total, vendor, keterangan, rekening_id, dibuat_oleh, created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)',
              [$no, $d['bulan'], $d['tanggal'], $d['nama'], $d['qty'], $d['satuan'], $d['harga'], $d['total'], $d['vendor'], $d['keterangan'], $d['rekening_id'] ?? null, $uid, now()]);
            $id = (int)db()->lastInsertId();
        }
        $sisa = round($d['total'] * $sp / 100, 2); $n = count($alok);
        foreach (array_values($alok) as $i => [$aid, $p]) {
            $b = $i === $n - 1 ? $sisa : round($d['total'] * $p / 100, 2);   // baris terakhir menyerap selisih pembulatan
            $sisa = round($sisa - $b, 2);
            q('INSERT INTO transaksi (no_bukti, bulan, tanggal, pos_id, akun_id, uraian, qty, satuan, harga, persen, biaya, vendor, keterangan, sumber, tagihan_id, rekening_id, status_verif, dibuat_oleh, created_at)
               VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
              [$no, $d['bulan'], $d['tanggal'], $akun[$aid], $aid, mb_substr($d['nama'], 0, 255), $d['qty'], $d['satuan'], $d['harga'], $p, $b, $d['vendor'],
               mb_substr('Porsi ' . angka($p) . '% dari ' . rupiah($d['total']) . ($d['keterangan'] ? ' · ' . $d['keterangan'] : ''), 0, 255), 'tagihan', $id, $d['rekening_id'] ?? null, $d['status_verif'] ?? status_verif_baru(), $uid, now()]);
        }
        if ($own) db()->commit();
    } catch (Throwable $e) { if ($own) db()->rollBack(); throw $e; }
    return $id;
}
function alokasi_tagihan(int $id): array {
    return rows('SELECT t.akun_id, t.persen, t.biaya, a.nama AS akun_nama, p.nama AS pos_nama FROM transaksi t JOIN akun a ON a.id = t.akun_id JOIN pos p ON p.id = t.pos_id WHERE t.tagihan_id = ? ORDER BY t.id', [$id]);
}
