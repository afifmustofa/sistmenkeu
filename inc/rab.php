<?php
/**
 * RAB (Rencana Anggaran Biaya) per pos — opsional, mis. untuk pos kegiatan/proyek.
 * File Excel RAB diunggah, dibaca menjadi item (kelompok, uraian, qty, satuan, harga, jumlah),
 * lalu setiap pengeluaran pos tsb bisa dikaitkan ke satu item RAB untuk melihat realisasinya.
 */
require_once __DIR__ . '/xlsx_baca.php';
require_once __DIR__ . '/xlsx.php';
require_once __DIR__ . '/impor.php';   // imp_norm(), imp_token(), imp_angka()

const RAB_KOL_URAIAN = ['uraian', 'uraian kegiatan', 'uraian kebutuhan', 'uraian pekerjaan', 'nama barang', 'nama item', 'barang', 'item', 'kebutuhan', 'rincian', 'rincian kebutuhan', 'keterangan', 'komponen', 'nama'];
const RAB_KOL_JUMLAH = ['total', 'jumlah harga', 'total harga', 'jumlah biaya', 'total biaya', 'subtotal', 'sub total', 'anggaran', 'biaya', 'nilai', 'jumlah rp', 'total rp', 'jumlah'];
const RAB_KOL_QTY = ['qty', 'vol', 'volume', 'jml', 'kuantitas', 'banyak', 'jumlah unit', 'jumlah barang', 'kebutuhan qty'];
const RAB_KOL_SATUAN = ['satuan', 'sat', 'unit'];
const RAB_KOL_HARGA = ['harga satuan', 'harga sat', 'harga', 'harga unit', 'harga per unit'];
const RAB_KOL_NO = ['no', 'no.', 'nomor'];

function rab_aktif(): bool { static $a = null; return $a ??= (bool)val("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'rab'"); }
function rab_pos(int $posId): ?array { return row('SELECT * FROM rab WHERE pos_id = ?', [$posId]); }
function rab_item(int $rabId): array { return rows('SELECT * FROM rab_item WHERE rab_id = ? ORDER BY urutan, id', [$rabId]); }

/** Cari kolom dari daftar nama (cocok persis dulu, lalu awalan). */
function rab_cari_kolom(array $h, array $nama, array $kecuali = []): ?int {
    foreach ($nama as $n) if (isset($h[$n]) && !in_array($h[$n], $kecuali, true)) return $h[$n];
    foreach ($nama as $n) foreach ($h as $k => $c) if (!in_array($c, $kecuali, true) && str_starts_with($k, $n . ' ')) return $c;
    return null;
}

/**
 * Baca file Excel RAB. Susunan yang dikenali: baris judul berisi kolom Uraian (atau Nama Barang/Item/Kebutuhan)
 * dan Jumlah/Total; kolom Qty/Volume, Satuan, Harga opsional. Baris tanpa nominal dianggap judul kelompok.
 * Hasil: ['sheet', 'item' => [...], 'total', 'total_file' (angka TOTAL di file bila ada)]
 * @throws RuntimeException
 */
function rab_baca_file(string $path): array {
    $book = xlsx_baca($path);
    if (!$book) throw new RuntimeException('File Excel kosong.');
    // sheet bernama RAB didahulukan
    uksort($book, fn($a, $b) => (int)!preg_match('/\brab\b|anggaran/i', $a) <=> (int)!preg_match('/\brab\b|anggaran/i', $b));
    $galat = 'Tabel RAB tidak ditemukan. Baris judul tabel harus memuat kolom Uraian (atau Nama Barang) dan Jumlah/Total. Unduh template RAB bila perlu.';
    foreach ($book as $sheet => $rows) {
        $hasil = rab_baca_sheet($rows);
        if ($hasil && $hasil['item']) return ['sheet' => $sheet] + $hasil;
    }
    throw new RuntimeException($galat);
}

function rab_baca_sheet(array $rows): ?array {
    $col = null; $kelompok = null; $item = []; $totalFile = null;
    foreach ($rows as $no => $r) {
        if (!$col) {
            $h = []; foreach ($r as $c => $v) if (is_string($v) && ($k = imp_norm($v)) !== '') $h[$k] ??= $c;
            $cu = rab_cari_kolom($h, RAB_KOL_URAIAN); if ($cu === null) continue;
            $cq = rab_cari_kolom($h, RAB_KOL_QTY, [$cu]);
            $ch = rab_cari_kolom($h, RAB_KOL_HARGA, [$cu]);
            // "Jumlah" = banyaknya barang bila ada kolom total lain dan belum ada kolom qty
            $cj = rab_cari_kolom($h, array_diff(RAB_KOL_JUMLAH, ['jumlah']), array_filter([$cu, $cq, $ch], fn($x) => $x !== null));
            if ($cj === null) $cj = rab_cari_kolom($h, ['jumlah'], array_filter([$cu, $cq, $ch], fn($x) => $x !== null));
            elseif ($cq === null && isset($h['jumlah']) && $h['jumlah'] !== $cj) $cq = $h['jumlah'];
            if ($cj === null) continue;
            $col = ['u' => $cu, 'j' => $cj, 'q' => $cq, 'h' => $ch, 's' => rab_cari_kolom($h, RAB_KOL_SATUAN, [$cu, $cj]), 'no' => rab_cari_kolom($h, RAB_KOL_NO)];
            continue;
        }
        $ur = $r[$col['u']] ?? null;
        $noV = $col['no'] !== null ? ($r[$col['no']] ?? null) : null;
        $ur = is_string($ur) ? trim($ur) : (is_float($ur) ? null : $ur);
        if (($ur === null || $ur === '') && is_string($noV) && !is_numeric($noV) && mb_strlen(trim($noV)) > 3) $ur = trim($noV);   // judul ditulis di kolom No
        if ($ur === null || $ur === '') continue;
        $j = imp_angka($r[$col['j']] ?? null);
        $q = $col['q'] !== null ? imp_angka($r[$col['q']] ?? null) : null;
        $hg = $col['h'] !== null ? imp_angka($r[$col['h']] ?? null) : null;
        if ($j === null && $q && $hg) $j = round($q * $hg, 2);
        // baris total
        if (preg_match('/^(grand\s*total|total|jumlah|sub\s*total|subtotal|total\s+keseluruhan|jumlah\s+total|total\s+rab|total\s+anggaran)\b/i', $ur)) {
            if (preg_match('/^(grand|total\s+keseluruhan|jumlah\s+total|total\s+rab|total\s+anggaran|total$|jumlah$)/i', $ur) && $j) $totalFile = $j;
            continue;
        }
        if (!$j) {
            // judul kelompok: baris teks tanpa nominal (mis. "A. Konsumsi", "Perlengkapan")
            if (!$q && !$hg) $kelompok = mb_substr(trim(preg_replace('/^([A-Z]|[IVX]+|\d+)[.)]\s+/', '', $ur)), 0, 150);
            continue;
        }
        $sat = $col['s'] !== null && is_string($r[$col['s']] ?? null) ? mb_substr(trim($r[$col['s']]), 0, 30) : null;
        $item[] = ['kelompok' => $kelompok, 'uraian' => mb_substr($ur, 0, 255), 'qty' => $q, 'satuan' => $sat ?: null, 'harga' => $q ? $hg : null, 'jumlah' => round($j, 2), 'baris' => $no];
    }
    if (!$col) return null;
    return ['item' => $item, 'total' => round(array_sum(array_column($item, 'jumlah')), 2), 'total_file' => $totalFile];
}

/**
 * Simpan / ganti RAB sebuah pos dari file unggahan. Kaitan pengeluaran ke item lama dipindah ke item baru
 * yang uraian & kelompoknya sama; sisanya dilepas.
 * @throws RuntimeException
 */
function rab_simpan(int $posId, array $file, int $uid): array {
    if ($file['error'] !== UPLOAD_ERR_OK) throw new RuntimeException('Gagal mengunggah file RAB.');
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if ($ext === 'xls') throw new RuntimeException('Format .xls (Excel lama) belum didukung. Buka file RAB di Excel lalu Simpan Sebagai → Excel Workbook (.xlsx).');
    if ($ext !== 'xlsx' || file_get_contents($file['tmp_name'], false, null, 0, 2) !== 'PK') throw new RuntimeException('File RAB harus berformat Excel .xlsx.');
    if ($file['size'] > 10 * 1024 * 1024) throw new RuntimeException('Ukuran file RAB melebihi 10 MB.');
    if (!val('SELECT id FROM pos WHERE id = ?', [$posId])) throw new RuntimeException('Pos tidak ditemukan.');
    $GLOBALS['xlsx_rumus_kosong'] = 0;
    $d = rab_baca_file($file['tmp_name']);
    if ($GLOBALS['xlsx_rumus_kosong'] > 0 && !$d['total']) throw new RuntimeException('File RAB menyimpan rumus tanpa hasil hitungnya. Buka di Excel/Google Sheets, simpan ulang sebagai .xlsx, lalu unggah lagi.');

    $dir = UPLOAD_DIR . '/rab'; if (!is_dir($dir)) mkdir($dir, 0755, true);
    $nama = 'rab/pos-' . $posId . '-' . date('YmdHis') . '-' . bin2hex(random_bytes(4)) . '.xlsx';
    $ok = is_uploaded_file($file['tmp_name']) ? move_uploaded_file($file['tmp_name'], UPLOAD_DIR . '/' . $nama) : copy($file['tmp_name'], UPLOAD_DIR . '/' . $nama);
    if (!$ok) throw new RuntimeException('Gagal menyimpan file RAB. Periksa izin folder uploads.');

    $lama = rab_pos($posId);
    db()->beginTransaction();
    try {
        $kunciLama = [];
        if ($lama) {
            foreach (rab_item((int)$lama['id']) as $it) $kunciLama[(int)$it['id']] = imp_norm($it['kelompok'] . '|' . $it['uraian']);
            q('UPDATE rab SET nama_file = ?, file_path = ?, total = ?, dibuat_oleh = ?, updated_at = ? WHERE id = ?', [mb_substr(basename($file['name']), 0, 200), $nama, $d['total'], $uid, now(), $lama['id']]);
            $rid = (int)$lama['id'];
        } else {
            q('INSERT INTO rab (pos_id, nama_file, file_path, total, dibuat_oleh, created_at) VALUES (?,?,?,?,?,?)', [$posId, mb_substr(basename($file['name']), 0, 200), $nama, $d['total'], $uid, now()]);
            $rid = (int)db()->lastInsertId();
        }
        $baru = [];
        foreach ($d['item'] as $i => $it) {
            q('INSERT INTO rab_item (rab_id, urutan, kelompok, uraian, qty, satuan, harga, jumlah) VALUES (?,?,?,?,?,?,?,?)',
              [$rid, $i + 1, $it['kelompok'], $it['uraian'], $it['qty'], $it['satuan'], $it['harga'], $it['jumlah']]);
            $baru[imp_norm($it['kelompok'] . '|' . $it['uraian'])] ??= (int)db()->lastInsertId();
        }
        $pindah = 0;
        foreach ($kunciLama as $idLama => $k) {
            if (isset($baru[$k])) $pindah += q('UPDATE transaksi SET rab_item_id = ? WHERE rab_item_id = ?', [$baru[$k], $idLama])->rowCount();
            else q('UPDATE transaksi SET rab_item_id = NULL WHERE rab_item_id = ?', [$idLama]);
        }
        if ($kunciLama) q('DELETE FROM rab_item WHERE id IN (' . implode(',', array_keys($kunciLama)) . ')');
        db()->commit();
    } catch (Throwable $e) { db()->rollBack(); @unlink(UPLOAD_DIR . '/' . $nama); throw $e; }
    if ($lama && $lama['file_path']) @unlink(UPLOAD_DIR . '/' . $lama['file_path']);
    log_act(($lama ? 'Ganti' : 'Unggah') . ' RAB pos #' . $posId . ': ' . count($d['item']) . ' item, ' . rupiah($d['total']), 'rab', $rid);
    return ['n' => count($d['item']), 'total' => $d['total'], 'total_file' => $d['total_file'], 'sheet' => $d['sheet'], 'ganti' => (bool)$lama, 'pindah' => $pindah];
}

function rab_hapus(int $posId): void {
    $r = rab_pos($posId); if (!$r) return;
    db()->beginTransaction();
    q('UPDATE transaksi SET rab_item_id = NULL WHERE rab_item_id IN (SELECT id FROM rab_item WHERE rab_id = ?)', [$r['id']]);
    q('DELETE FROM rab_item WHERE rab_id = ?', [$r['id']]); q('DELETE FROM rab WHERE id = ?', [$r['id']]);
    db()->commit();
    if ($r['file_path']) @unlink(UPLOAD_DIR . '/' . $r['file_path']);
    log_act('Hapus RAB pos #' . $posId, 'rab', (int)$r['id']);
}

/** Item RAB + realisasi (jumlah pengeluaran yang dikaitkan). */
function rab_realisasi(int $rabId): array {
    return rows('SELECT i.*, COALESCE(SUM(t.biaya), 0) AS realisasi, COUNT(t.id) AS n FROM rab_item i LEFT JOIN transaksi t ON t.rab_item_id = i.id
                 WHERE i.rab_id = ? GROUP BY i.id ORDER BY i.urutan, i.id', [$rabId]);
}
/** Ringkasan semua RAB: total RAB, realisasi terkait, pengeluaran pos di luar RAB. */
function rab_ringkasan(): array {
    if (!rab_aktif()) return [];
    return rows("SELECT r.*, p.nama AS pos_nama, p.kode, p.aktif,
                        (SELECT COALESCE(SUM(t.biaya),0) FROM transaksi t JOIN rab_item i ON i.id = t.rab_item_id WHERE i.rab_id = r.id) AS realisasi,
                        (SELECT COALESCE(SUM(t.biaya),0) FROM transaksi t WHERE t.pos_id = r.pos_id AND t.rab_item_id IS NULL) AS di_luar,
                        (SELECT COUNT(*) FROM rab_item i WHERE i.rab_id = r.id) AS n_item
                 FROM rab r JOIN pos p ON p.id = r.pos_id ORDER BY p.aktif DESC, p.urutan, p.id");
}
/** Semua item RAB yang bisa dipilih saat mencatat pengeluaran: [pos_id => [item...]] */
function rab_pilihan(): array {
    if (!rab_aktif()) return [];
    $o = [];
    foreach (rows('SELECT i.id, i.kelompok, i.uraian, i.jumlah, r.pos_id FROM rab_item i JOIN rab r ON r.id = i.rab_id JOIN pos p ON p.id = r.pos_id WHERE p.aktif = 1 ORDER BY r.pos_id, i.urutan, i.id') as $r) $o[(int)$r['pos_id']][] = $r;
    return $o;
}
function rab_label(array $it): string { return ($it['kelompok'] ? $it['kelompok'] . ' › ' : '') . $it['uraian']; }

/** Tebak item RAB untuk satu pengeluaran dari kemiripan kata uraian/sub-kelompok. */
function rab_tebak(array $trx, array $items): ?int {
    $tok = array_flip(imp_token($trx['uraian'] . ' ' . $trx['subkelompok']));
    if (!$tok) return null;
    $best = null; $bs = 0;
    foreach ($items as $it) {
        $ti = imp_token($it['uraian']); $tk = imp_token((string)$it['kelompok']);
        $cocok = 0; foreach ($ti as $t) if (isset($tok[$t])) $cocok++;
        // cukup yakin bila ≥2 kata uraian sama, atau separuh lebih kata uraian item ada di pengeluaran
        if (!$cocok || ($cocok < 2 && $cocok / max(1, count($ti)) < 0.5)) continue;
        $s = $cocok * 2; foreach ($tk as $t) if (isset($tok[$t])) $s++;
        if ($s > $bs) { $bs = $s; $best = (int)$it['id']; }
    }
    return $best;
}

/** Template RAB kosong (.xlsx). */
function rab_template_xlsx(): Xlsx {
    $x = new Xlsx();
    $s = $x->sheet('RAB')->cols([6, 46, 9, 10, 15, 17, 30]);
    $s->row(['RENCANA ANGGARAN BIAYA (RAB)'], 1);
    $s->row(['Nama kegiatan: ...'], 11);
    $s->row([]);
    $s->row(array_map(fn($h) => ['v' => $h, 's' => 2], ['No', 'Uraian', 'Qty', 'Satuan', 'Harga Satuan', 'Jumlah', 'Keterangan']));
    $s->row(['A', 'Konsumsi', '', '', '', '', ''], 9);
    $s->row([['v' => 1, 's' => 3], ['v' => 'Snack peserta', 's' => 3], ['v' => 100, 's' => 5], ['v' => 'kotak', 's' => 3], ['v' => 15000, 's' => 4], ['v' => 1500000, 's' => 4, 'f' => 'C6*E6'], ['v' => '', 's' => 3]]);
    $s->row([['v' => 2, 's' => 3], ['v' => 'Makan siang peserta', 's' => 3], ['v' => 100, 's' => 5], ['v' => 'kotak', 's' => 3], ['v' => 30000, 's' => 4], ['v' => 3000000, 's' => 4, 'f' => 'C7*E7'], ['v' => '', 's' => 3]]);
    $s->row(['B', 'Perlengkapan', '', '', '', '', ''], 9);
    $s->row([['v' => 1, 's' => 3], ['v' => 'Sewa sound system', 's' => 3], ['v' => 1, 's' => 5], ['v' => 'paket', 's' => 3], ['v' => 2500000, 's' => 4], ['v' => 2500000, 's' => 4, 'f' => 'C9*E9'], ['v' => '', 's' => 3]]);
    $s->row(['', ['v' => 'TOTAL', 's' => 8], '', '', '', ['v' => 7000000, 's' => 7, 'f' => 'SUM(F6:F9)'], '']);
    $h = $x->sheet('Petunjuk')->cols([110]);
    foreach (['PETUNJUK RAB ' . APP_NAME, '',
              '1. Satu baris = satu item anggaran. Kolom wajib: Uraian dan Jumlah (atau Qty × Harga Satuan).',
              '2. Baris berisi teks tanpa nominal (mis. "Konsumsi", "Perlengkapan") dibaca sebagai judul kelompok.',
              '3. Baris TOTAL / SUBTOTAL tidak dihitung sebagai item.',
              '4. File RAB yang sudah ada (format sendiri) juga bisa langsung diunggah selama punya kolom Uraian/Nama Barang dan Jumlah/Total.',
              '5. Unggah di menu Pos & Akun Biaya (saat membuat/mengubah pos) atau di menu RAB & Realisasi.'] as $i => $t)
        $h->row([['v' => $t, 's' => $i === 0 ? 1 : 0]]);
    return $x;
}

/** Excel realisasi RAB satu pos. */
function rab_export(array $pos, array $rab): Xlsx {
    $items = rab_realisasi((int)$rab['id']);
    $luar = rows('SELECT t.*, a.nama AS akun_nama FROM transaksi t JOIN akun a ON a.id = t.akun_id WHERE t.pos_id = ? AND t.rab_item_id IS NULL ORDER BY t.bulan, t.tanggal, t.id', [$pos['id']]);
    $x = new Xlsx();
    $s = $x->sheet('Realisasi RAB')->cols([6, 46, 9, 10, 15, 17, 17, 17, 9]);
    $s->row(['REALISASI RAB ' . mb_strtoupper($pos['nama'])], 1);
    $s->row(['Per ' . tgl(date('Y-m-d')) . ' · file RAB: ' . $rab['nama_file']], 11);
    $s->row([]);
    $s->row(array_map(fn($h) => ['v' => $h, 's' => 2], ['No', 'Uraian', 'Qty', 'Satuan', 'Harga', 'RAB', 'Realisasi', 'Sisa', '%']));
    $kel = false; $no = 0; $baris = [];
    foreach ($items as $it) {
        if ($it['kelompok'] !== $kel) { $kel = $it['kelompok']; if ($kel) { $s->row(['', $kel], 9); } }
        $n = count($s->rows) + 1;
        $s->row([['v' => ++$no, 's' => 3], ['v' => $it['uraian'], 's' => 3], $it['qty'] !== null ? ['v' => (float)$it['qty'], 's' => 5] : ['v' => '', 's' => 3], ['v' => (string)$it['satuan'], 's' => 3],
                 $it['harga'] !== null ? ['v' => (float)$it['harga'], 's' => 4] : ['v' => '', 's' => 3], ['v' => (float)$it['jumlah'], 's' => 4], ['v' => (float)$it['realisasi'], 's' => 4],
                 ['v' => (float)$it['jumlah'] - (float)$it['realisasi'], 's' => 4, 'f' => "F$n-G$n"],
                 ['v' => (float)$it['jumlah'] ? round((float)$it['realisasi'] / (float)$it['jumlah'] * 100, 1) : 0, 's' => 5, 'f' => "IF(F$n=0,0,ROUND(G$n/F$n*100,1))"]]);
        $baris[] = $n;
    }
    $tR = array_sum(array_column($items, 'jumlah')); $tZ = array_sum(array_column($items, 'realisasi'));
    $sum = fn($c) => $baris ? 'SUM(' . implode(',', array_map(fn($b) => $c . $b, $baris)) . ')' : null;
    $s->row(['', ['v' => 'TOTAL', 's' => 8], '', '', '', ['v' => $tR, 's' => 7, 'f' => $sum('F')], ['v' => $tZ, 's' => 7, 'f' => $sum('G')], ['v' => $tR - $tZ, 's' => 7, 'f' => $sum('H')], '']);
    if ($luar) {
        $s->row([]);
        $s->row(['', 'Pengeluaran pos ini yang tidak termasuk item RAB'], 9);
        foreach ($luar as $t) $s->row([['v' => '', 's' => 3], ['v' => $t['uraian'] . ' (' . bulan_label($t['bulan']) . ')', 's' => 3], ['v' => '', 's' => 3], ['v' => '', 's' => 3], ['v' => '', 's' => 3], ['v' => '', 's' => 3], ['v' => (float)$t['biaya'], 's' => 4], ['v' => '', 's' => 3], ['v' => '', 's' => 3]]);
    }
    return $x;
}
