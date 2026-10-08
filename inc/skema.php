<?php
// Pembaruan struktur database otomatis (pola sama dengan SIKENDALI).
// Setiap update yang menambah kolom/tabel dicatat di SKEMA_LANGKAH; saat aplikasi dibuka, langkah yang
// belum dijalankan diterapkan sendiri. Versi tersimpan di pengaturan (kunci 'skema_versi').

const SKEMA_VERSI = 2;
const SKEMA_LANGKAH = [
    2 => [   // Antrean pembayaran: pengajuan SIKENDALI dibayar Finance + bukti bayar
        'kolom' => [
            ['transaksi', 'status_bayar', "VARCHAR(10) NOT NULL DEFAULT 'dibayar'"],
            ['transaksi', 'tgl_bayar', 'DATE NULL'],
            ['transaksi', 'metode_bayar', 'VARCHAR(30) NULL'],
            ['transaksi', 'nominal_bayar', 'DECIMAL(15,2) NULL'],
            ['transaksi', 'rekening_bayar', 'VARCHAR(150) NULL'],
            ['transaksi', 'catatan_bayar', 'VARCHAR(255) NULL'],
            ['transaksi', 'dibayar_oleh', 'INT NULL'],
            ['transaksi', 'dibayar_at', 'DATETIME NULL'],
        ],
        'data' => [
            "UPDATE transaksi SET status_bayar = 'belum' WHERE sumber = 'sk_pengajuan' AND dibayar_at IS NULL",
            "UPDATE transaksi SET metode_bayar = 'Kas kecil', tgl_bayar = tanggal, nominal_bayar = biaya WHERE sumber = 'sk_kas' AND tgl_bayar IS NULL",
        ],
    ],
];

function skema_ada_kolom(PDO $pdo, string $tabel, string $kolom): bool {
    return (bool)$pdo->query("SHOW COLUMNS FROM `$tabel` LIKE " . $pdo->quote($kolom))->fetch();
}

function skema_pastikan(PDO $pdo): void {
    try {
        $v = (int)$pdo->query("SELECT nilai FROM pengaturan WHERE kunci = 'skema_versi'")->fetchColumn();
    } catch (PDOException $e) { return; }
    if ($v >= SKEMA_VERSI) return;
    foreach (SKEMA_LANGKAH as $n => $l) {
        if ($n <= $v) continue;
        foreach ($l['kolom'] ?? [] as [$t, $k, $def]) if (!skema_ada_kolom($pdo, $t, $k)) $pdo->exec("ALTER TABLE $t ADD COLUMN $k $def");
        foreach ($l['data'] ?? [] as $sql) $pdo->exec($sql);
        $pdo->prepare("REPLACE INTO pengaturan (kunci, nilai) VALUES ('skema_versi', ?)")->execute([(string)$n]);
    }
}

/** Halaman galat yang jelas (bukan layar kosong). */
function skema_halaman_galat(Throwable $e): void {
    error_log('[SIKOPS] ' . $e);
    while (ob_get_level()) ob_end_clean();
    if (!headers_sent()) { http_response_code(500); header('Content-Type: text/html; charset=utf-8'); }
    $pesan = preg_replace('/ in \/.*$/s', '', $e->getMessage());
    if (getenv('SIKOPS_DEBUG')) $pesan .= ' @ ' . $e->getFile() . ':' . $e->getLine();
    $struktur = preg_match('/Unknown column|doesn\'t exist|Base table or view not found/i', $pesan);
    echo '<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Terjadi kendala</title>'
       . '<style>body{font-family:system-ui,sans-serif;background:#eef1f5;color:#1b1d1c;margin:0;padding:24px}main{max-width:620px;margin:8vh auto;background:#fff;border-radius:16px;padding:28px}'
       . 'h1{font-size:1.3rem;margin:0 0 8px}p{line-height:1.5}code{display:block;background:#f4f5f7;border-radius:8px;padding:10px;font-size:.85rem;white-space:pre-wrap;word-break:break-word}a{color:#1d5fae}</style></head><body><main>'
       . '<h1>Sistem sedang mengalami kendala</h1>'
       . ($struktur
           ? '<p>Struktur database belum sesuai dengan versi aplikasi. Pastikan <b>database.sql</b> sudah diimpor dan user database punya izin <b>ALTER</b>.</p>'
           : '<p>Terjadi kesalahan saat membuka halaman ini. Coba muat ulang. Bila masih terjadi, sampaikan pesan di bawah ke Superadmin.</p>')
       . '<p><b>Pesan teknis:</b></p><code>' . htmlspecialchars($pesan) . '</code>'
       . '<p><a href="index.php">Kembali ke dashboard</a></p></main></body></html>';
    exit;
}
