<?php
// Menampilkan nota/bukti hanya untuk pengguna yang login (folder uploads diblokir dari akses langsung)
require_once __DIR__ . '/inc/auth.php';
require_login();
$l = row('SELECT * FROM lampiran WHERE id = ?', [(int)($_GET['id'] ?? 0)]);
$path = $l ? realpath(UPLOAD_DIR . '/' . $l['file_path']) : false;
if (!$path || strpos($path, realpath(UPLOAD_DIR)) !== 0 || !is_file($path)) { http_response_code(404); exit('Lampiran tidak ditemukan.'); }
header('Content-Type: ' . (new finfo(FILEINFO_MIME_TYPE))->file($path));
header('Content-Length: ' . filesize($path));
$nm = $l['nama_asli'] ?: basename($path); header('Content-Disposition: inline; filename="' . preg_replace('/[^A-Za-z0-9._ -]/', '_', $nm) . '"; filename*=UTF-8\'\'' . rawurlencode($nm));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, max-age=86400');
readfile($path);
