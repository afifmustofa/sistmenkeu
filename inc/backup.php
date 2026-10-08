<?php
// Backup database (SQL) dan lampiran (ZIP) tanpa bergantung pada mysqldump.
const BACKUP_DIR = __DIR__ . '/../backups';
const BACKUP_SIMPAN = 14;   // jumlah backup otomatis yang disimpan

/** Tulis dump SQL seluruh tabel ke file .sql.gz. */
function backup_db(string $file): void {
    $gz = gzopen($file, 'wb6');
    if (!$gz) throw new RuntimeException('Tidak bisa menulis file backup. Periksa izin folder backups/.');
    $pdo = db();
    gzwrite($gz, "-- Backup " . APP_NAME . " " . date('Y-m-d H:i:s') . "\nSET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n\n");
    foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $tb) {
        $ddl = $pdo->query("SHOW CREATE TABLE `$tb`")->fetch(PDO::FETCH_NUM)[1];
        gzwrite($gz, "DROP TABLE IF EXISTS `$tb`;\n$ddl;\n");
        $st = $pdo->query("SELECT * FROM `$tb`", PDO::FETCH_NUM);
        $buf = []; 
        while ($r = $st->fetch()) {
            $buf[] = '(' . implode(',', array_map(fn($v) => $v === null ? 'NULL' : $pdo->quote((string)$v), $r)) . ')';
            if (count($buf) >= 200) { gzwrite($gz, "INSERT INTO `$tb` VALUES\n" . implode(",\n", $buf) . ";\n"); $buf = []; }
        }
        if ($buf) gzwrite($gz, "INSERT INTO `$tb` VALUES\n" . implode(",\n", $buf) . ";\n");
        gzwrite($gz, "\n");
    }
    gzwrite($gz, "SET FOREIGN_KEY_CHECKS=1;\n");
    gzclose($gz);
}
/** ZIP seluruh lampiran (nota & bukti bayar). */
function backup_lampiran(string $file): int {
    $z = new ZipArchive();
    if ($z->open($file, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) throw new RuntimeException('Tidak bisa membuat file ZIP.');
    $n = 0; $base = realpath(UPLOAD_DIR);
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) { if ($f->isFile() && $f->getFilename() !== '.htaccess') { $z->addFile($f->getPathname(), substr($f->getPathname(), strlen($base) + 1)); $n++; } }
    $z->close();
    return $n;
}
/** Backup otomatis (dipanggil cron): simpan ke folder backups/ dan hapus yang lama. */
function backup_otomatis(): string {
    if (!is_dir(BACKUP_DIR)) mkdir(BACKUP_DIR, 0755, true);
    $f = BACKUP_DIR . '/db-' . date('Ymd-His') . '.sql.gz';
    backup_db($f);
    $semua = glob(BACKUP_DIR . '/db-*.sql.gz'); rsort($semua);
    foreach (array_slice($semua, BACKUP_SIMPAN) as $lama) @unlink($lama);
    set_pengaturan('backup_terakhir', now());
    return basename($f);
}
