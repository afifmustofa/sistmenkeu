# SISMENKEU – Sistem Manajemen Keuangan

Aplikasi web PHP/MySQL untuk **Finance Operasional HYR Leadership Institute**, pengganti file Excel `MASTER <BULAN>.xlsx` (sheet MASTER, LM_DAPUR, LM_LAUNDRY, LM_OPERASIONAL, ATRIBUT, RAKER, MILAD, ASET ALL). Tersambung ke **SIKENDALI** (sistem stok Dapur & Laundry).

## Fitur

| Menu | Isi |
|---|---|
| **Dashboard** | Total pengeluaran vs bulan lalu, anggaran terpakai, biaya makan/siswa/hari, data SIKENDALI, grafik 6 bulan, per pos, kenaikan terbesar, hal yang perlu ditindaklanjuti |
| **Pembayaran** | Pengajuan dana yang **disetujui di SIKENDALI otomatis masuk antrean**. Status bayar **otomatis tertulis ke PO di SIKENDALI** (transfer: lunas + tautan bukti; cash: uang diserahkan → Procurement konfirmasi & unggah nota → sisa/kekurangan diselesaikan di SISMENKEU). Finance membayar, isi tanggal/metode/nominal (rekening tujuan otomatis dari data vendor yang diisi tim logistik di SIKENDALI), lalu **unggah bukti bayar** → status lunas. Ada umur antrean (hari), riwayat per bulan, deteksi selisih bila realisasi berubah setelah dibayar, dan Excel |
| **Tarik Gaji** | Total gaji per perusahaan dari **SIGAJI**, sama persis dengan **Form Pengajuan Dana** SIGAJI, dicatat otomatis ke akun yang dipetakan (mis. Dapur › Biaya Gaji). Karyawan prorata dihitung sebesar prorata (menggantikan gaji pokok + tunjangan jabatan + tunjangan kehadiran). Perusahaan bisa **dirinci per departemen** (mis. Pegawai Lapangan → Satpam, House Keeping, Tukang Taman) sehingga gaji tiap departemen masuk ke akun/pos masing-masing; departemen diambil dari kolom **Departemen** atau **Jabatan** data karyawan SIGAJI (dipilih per perusahaan) dan dikunci saat periode final ditarik. Rumus di `inc/sigaji.php`; lihat `INTEGRASI-SISMENKEU.md` di repo SIGAJI |
| **RAB & Realisasi** | Opsional per pos (mis. kegiatan/proyek): unggah file Excel RAB saat membuat/mengubah pos atau di menu RAB & Realisasi. Setiap pengeluaran pos itu dikaitkan ke item RAB (saat dicatat, atau dari halaman RAB dengan tebakan otomatis), lalu terlihat RAB vs realisasi per item, sisa anggaran, dan pengeluaran di luar RAB; bisa diunduh ke Excel |
| **Impor Excel** | Masukkan data bulan-bulan sebelumnya (mis. Januari–September 2026): unggah **file MASTER &lt;BULAN&gt;.xlsx apa adanya** atau **template impor** (satu baris = satu pengeluaran, boleh banyak bulan). Pratinjau dulu: setiap bagian Excel dipetakan ke akun (diingat untuk bulan berikutnya), jumlah baris dicocokkan dengan GRANDTOTAL tiap sheet & total di sheet MASTER, peringatan bila bulan sudah berisi data. Hasil impor bisa diganti atau dibatalkan selama bulan belum tutup buku |
| **Notifikasi email** | Pengajuan baru menunggu dibayar, tutup buku, ringkasan harian |
| **Backup** | Unduh database (.sql.gz) & semua lampiran (.zip); backup harian otomatis lewat cron (14 terakhir disimpan) |
| **Pengeluaran** | Daftar semua transaksi + filter (pos, akun, sumber, cari) + Excel |
| **Catat Pengeluaran** | Input banyak baris sekaligus; biaya otomatis = qty × harga × %; lampiran nota |
| **Tagihan Bersama** | Gas, listrik, internet diinput sekali lalu dibagi otomatis (mis. Dapur 60% – Laundry 40%). Bisa salin dari bulan lalu |
| **Tarik SIKENDALI** | Pengajuan dana yang disetujui (pakai angka realisasi bila sudah dikonfirmasi) + belanja kas kecil Dapur/Laundry. Tidak dobel, ikut berubah bila data SIKENDALI berubah |
| **Tarik SIPROYEK** | Pengajuan dana proyek yang disetujui Manajer/Direktur di SIPROYEK masuk antrean Pembayaran, dicatat ke akun yang dipetakan per proyek (kelompok biaya jadi sub-kelompok). Setelah dibayar, status "Dibayar", tanggal, referensi, dan tautan bukti bayar ditulis balik ke SIPROYEK; dibatalkan = kembali "Disetujui". Pengajuan yang ditandai dibayar langsung di SIPROYEK ikut tercatat lunas. Butuh hak SELECT pada database SIPROYEK, UPDATE pada `funds`, INSERT pada `fund_logs` |
| **Rekap Bulanan** | Pengganti sheet MASTER: per pos → kelompok → akun, vs bulan lalu & anggaran, biaya per siswa, **tutup buku** |
| **Laporan per Pos** | Pengganti sheet LM_…: rincian A, B, C… per akun dengan sub-kelompok & subtotal |
| **Tren & Perbandingan** | 3/6/12 bulan per pos atau per akun |
| **Anggaran** | Anggaran per akun per bulan, salin dari bulan lalu / isi dari realisasi |
| **Register Aset** | Pengganti sheet ASET ALL: per nota, multi barang, ongkir/biaya layanan/diskon |
| **Pos & Akun Biaya** | Atur struktur laporan; tambah pos **kegiatan** (Milad, Raker, dll.) kapan saja |

Semua laporan bisa **Excel** dan **Cetak**. Excel rekap berisi sheet MASTER + sheet rincian per pos dengan rumus SUM yang saling terhubung (seperti file lama).

### Peran
- **Manager Keuangan** – sama seperti Finance.
- **Finance Operasional** – input, pembayaran, tarik SIKENDALI/gaji, laporan, anggaran, aset, tutup buku.
- **Pimpinan** – hanya melihat dashboard, rekap, laporan, tren, aset.
- **Superadmin** – semua + pengguna, pengaturan, log aktivitas, membuka kembali tutup buku.

## Instalasi di cPanel

1. **Subdomain**: cPanel → *Domains* → buat mis. `keuangan.kelolahyrschools.com`.
2. **Database**: cPanel → *MySQL® Databases* → buat database + user baru, beri *All Privileges*.
3. **Import**: phpMyAdmin → pilih database → *Import* `database.sql`. Lalu (opsional) import `data_awal_september_2026.sql` untuk data September dari Excel.
4. **Unggah file** ke folder subdomain, salin `config.example.php` → `config.php`, isi `DB_NAME`, `DB_USER`, `DB_PASS`.
5. **Sambungkan SIKENDALI**: di *MySQL® Databases → Add User To Database*, tambahkan user SISMENKEU ke database SIKENDALI dengan hak **SELECT** dan **UPDATE** (UPDATE hanya dipakai untuk menulis status bayar ke tabel `po`). Isi `SK_DB_NAME`, `SK_DB_USER`, `SK_DB_PASS`, `SK_URL` di `config.php`. Di SIKENDALI: Pengaturan → centang **Pembayaran PO dilakukan Finance Operasional di SISMENKEU**.
   - Ingin membatasi UPDATE hanya ke tabel `po`? Lewat phpMyAdmin → SQL: `GRANT SELECT ON dbsikendali.* TO 'usersismenkeu'@'localhost'; GRANT UPDATE ON dbsikendali.po TO 'usersismenkeu'@'localhost';`
6. **Sambungkan Sistem Slip Gaji**: tambahkan user SISMENKEU ke database slip gaji dengan hak **SELECT**, isi `GJ_DB_*` di `config.php`, lalu atur pemetaan perusahaan → akun di menu **Tarik Gaji**.
7. Isi `APP_URL` (alamat SISMENKEU), `APP_SECRET` (kunci acak ≥ 32 karakter, untuk tautan bukti bayar), `MAIL_FROM` (buat dulu di cPanel → Email Accounts), dan `CRON_KEY`.
8. **Cron harian** (cPanel → Cron Jobs, sekali sehari mis. 06:00): `php /home/USERCPANEL/PATH-SISMENKEU/cron.php` — menarik SIKENDALI & gaji, mengirim ulang status bayar yang gagal, backup database, dan email ringkasan.
9. Pastikan folder `uploads/` dan `backups/` bisa ditulis (755/775).
10. Buka subdomain → login **admin / admin123** → **segera ganti password** → menu *Pengguna*: buat akun Manager Keuangan, Finance & Pimpinan **beserta emailnya**.

Kebutuhan: PHP 8.0+ dengan `pdo_mysql`, `zip`, `fileinfo`, `mbstring`.

## Impor data lama (Januari–September)

1. Menu **Impor Excel** → pilih file `MASTER <BULAN>.xlsx` → **Baca & pratinjau**. Bulan dibaca otomatis dari judul sheet MASTER (bisa dipilih manual).
2. Periksa **Cek total**: jumlah baris yang terbaca per sheet dibandingkan dengan GRANDTOTAL sheet itu dan total per pos di sheet MASTER. Selisih biasanya karena rumus subtotal di Excel tidak mencakup semua baris.
3. Periksa **Bagian di Excel → akun** (contoh: *BIAYA GAS, LISTRIK… › TAGIHAN GAS* → Dapur › Biaya Gas). Pilihan ini diingat, jadi bulan berikutnya hampir tidak perlu diubah. Bila satu baris perlu akun lain, pilih di rincian baris; hilangkan centang "ikut" untuk baris yang tidak perlu (mis. sudah tercatat dari SIKENDALI).
4. **Simpan**. Bila bulan yang sama diimpor ulang, centang *Ganti hasil impor sebelumnya* agar tidak dobel. Data yang dicatat langsung di sistem tidak ikut terhapus.

Catatan: file harus **.xlsx** yang terakhir disimpan di Excel/Google Sheets (agar hasil rumus ikut tersimpan). Sheet ASET dilewati — catat lewat Register Aset. Bila susunan file suatu bulan sangat berbeda, gunakan **template impor** (tombol *Unduh template*).

## Keamanan

- **Login**: dikunci 15 menit setelah 5× salah password untuk satu username atau 15× dari satu IP; setiap percobaan gagal tercatat (Pengaturan → Keamanan, Log Aktivitas).
- **Password**: minimal 8 karakter berisi huruf & angka, tidak memuat username, bukan password umum. Password bawaan `admin123` dan password yang direset Superadmin **wajib diganti** saat masuk. Mengganti password mengeluarkan akun itu dari perangkat lain.
- **Sesi**: keluar otomatis setelah 2 jam tidak aktif (maks. 12 jam), cookie HttpOnly/SameSite/Secure, terikat ke browser.
- **Header keamanan**: CSP, X-Frame-Options, nosniff, Referrer-Policy, HSTS (saat HTTPS). Bila `APP_URL` memakai `https://`, akses http otomatis dialihkan ke https.
- **File sensitif diblokir** (`.htaccess`): `config.php`, `*.sql`, `.git`, folder `inc/`, `uploads/`, `backups/` (skrip di folder unggahan tidak bisa dijalankan).
- **Halaman error** tidak menampilkan detail teknis (nama user database, dll.) kecuali kepada Superadmin.
- Setelah instalasi: isi `APP_SECRET` (≥ 32 karakter acak) dan `CRON_KEY` (≥ 16 karakter), aktifkan SSL, lalu **hapus `database.sql` & `data_awal_*.sql` dari server**. Dashboard Superadmin memberi peringatan bila belum.

## Alur bulanan
0. Setiap hari: buka **Pembayaran**, bayar pengajuan yang masuk dari SIKENDALI, unggah bukti bayar.
1. Awal bulan: **Tagihan Bersama → Salin dari bulan lalu**, sesuaikan nominal tagihan baru.
2. Selama bulan berjalan: catat pengeluaran manual (gaji, operasional, kegiatan). Data belanja dapur & laundry masuk sendiri dari SIKENDALI.
3. Akhir bulan: **Rekap Bulanan** → isi jumlah siswa → pastikan tidak ada pengajuan belum dibayar → **Tutup buku** → unduh Excel / cetak.

Sudah memasang versi sebelumnya? Cukup unggah file baru (jangan timpa `config.php`, tambahkan konstanta baru dari `config.example.php`). Tabel & kolom baru ditambahkan otomatis saat aplikasi dibuka (user database perlu izin CREATE & ALTER).

## Koreksi dari Excel September 2026
Data awal sudah dihitung ulang oleh sistem, sehingga total berbeda dari Excel lama karena:
- Gaji Guru SMA Rp 82.849.450 tidak ikut subtotal di Excel (`H20 = SUM(G18)`).
- Listrik Masjid & PJU Rp 8.834.845 tidak ikut subtotal (`H49 = SUM(G45:G46)`).
- Internet Laundry dihitung 70% padahal seharusnya 30% (selisih Rp 196.116).
- Listrik & Internet Wisma Tamu tertukar di MASTER.
- Tanggal Laundry Operasional 04/09 & 11/09 terbaca April/November.

Total Excel: Rp 1.218.905.251 → total sistem: **Rp 1.310.393.430**.
