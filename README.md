# SIKOPS – Sistem Keuangan Operasional

Aplikasi web PHP/MySQL untuk **Finance Operasional HYR Leadership Institute**, pengganti file Excel `MASTER <BULAN>.xlsx` (sheet MASTER, LM_DAPUR, LM_LAUNDRY, LM_OPERASIONAL, ATRIBUT, RAKER, MILAD, ASET ALL). Tersambung ke **SIKENDALI** (sistem stok Dapur & Laundry).

## Fitur

| Menu | Isi |
|---|---|
| **Dashboard** | Total pengeluaran vs bulan lalu, anggaran terpakai, biaya makan/siswa/hari, data SIKENDALI, grafik 6 bulan, per pos, kenaikan terbesar, hal yang perlu ditindaklanjuti |
| **Pembayaran** | Pengajuan dana yang **disetujui di SIKENDALI otomatis masuk antrean**. Finance membayar, isi tanggal/metode/nominal (rekening tujuan otomatis dari data vendor yang diisi tim logistik di SIKENDALI), lalu **unggah bukti bayar** → status lunas. Ada umur antrean (hari), riwayat per bulan, deteksi selisih bila realisasi berubah setelah dibayar, dan Excel |
| **Pengeluaran** | Daftar semua transaksi + filter (pos, akun, sumber, cari) + Excel |
| **Catat Pengeluaran** | Input banyak baris sekaligus; biaya otomatis = qty × harga × %; lampiran nota |
| **Tagihan Bersama** | Gas, listrik, internet diinput sekali lalu dibagi otomatis (mis. Dapur 60% – Laundry 40%). Bisa salin dari bulan lalu |
| **Tarik SIKENDALI** | Pengajuan dana yang disetujui (pakai angka realisasi bila sudah dikonfirmasi) + belanja kas kecil Dapur/Laundry. Tidak dobel, ikut berubah bila data SIKENDALI berubah |
| **Rekap Bulanan** | Pengganti sheet MASTER: per pos → kelompok → akun, vs bulan lalu & anggaran, biaya per siswa, **tutup buku** |
| **Laporan per Pos** | Pengganti sheet LM_…: rincian A, B, C… per akun dengan sub-kelompok & subtotal |
| **Tren & Perbandingan** | 3/6/12 bulan per pos atau per akun |
| **Anggaran** | Anggaran per akun per bulan, salin dari bulan lalu / isi dari realisasi |
| **Register Aset** | Pengganti sheet ASET ALL: per nota, multi barang, ongkir/biaya layanan/diskon |
| **Pos & Akun Biaya** | Atur struktur laporan; tambah pos **kegiatan** (Milad, Raker, dll.) kapan saja |

Semua laporan bisa **Excel** dan **Cetak**. Excel rekap berisi sheet MASTER + sheet rincian per pos dengan rumus SUM yang saling terhubung (seperti file lama).

### Peran
- **Finance Operasional** – input, tarik SIKENDALI, laporan, anggaran, aset, tutup buku.
- **Pimpinan** – hanya melihat dashboard, rekap, laporan, tren, aset.
- **Superadmin** – semua + pengguna, pengaturan, log aktivitas, membuka kembali tutup buku.

## Instalasi di cPanel

1. **Subdomain**: cPanel → *Domains* → buat mis. `keuangan.kelolahyrschools.com`.
2. **Database**: cPanel → *MySQL® Databases* → buat database + user baru, beri *All Privileges*.
3. **Import**: phpMyAdmin → pilih database → *Import* `database.sql`. Lalu (opsional) import `data_awal_september_2026.sql` untuk data September dari Excel.
4. **Unggah file** ke folder subdomain, salin `config.example.php` → `config.php`, isi `DB_NAME`, `DB_USER`, `DB_PASS`.
5. **Sambungkan SIKENDALI** (opsional, bisa belakangan): di *MySQL® Databases → Add User To Database*, tambahkan user SIKOPS ke database SIKENDALI dengan hak **SELECT** saja. Isi `SK_DB_NAME`, `SK_DB_USER`, `SK_DB_PASS`, `SK_URL` di `config.php`.
6. Pastikan folder `uploads/` bisa ditulis (755/775).
7. Buka subdomain → login **admin / admin123** → **segera ganti password** → menu *Pengguna*: buat akun Finance & Pimpinan.

Kebutuhan: PHP 8.0+ dengan `pdo_mysql`, `zip`, `fileinfo`, `mbstring`.

## Alur bulanan
0. Setiap hari: buka **Pembayaran**, bayar pengajuan yang masuk dari SIKENDALI, unggah bukti bayar.
1. Awal bulan: **Tagihan Bersama → Salin dari bulan lalu**, sesuaikan nominal tagihan baru.
2. Selama bulan berjalan: catat pengeluaran manual (gaji, operasional, kegiatan). Data belanja dapur & laundry masuk sendiri dari SIKENDALI.
3. Akhir bulan: **Rekap Bulanan** → isi jumlah siswa → pastikan tidak ada pengajuan belum dibayar → **Tutup buku** → unduh Excel / cetak.

Sudah memasang versi sebelumnya? Cukup unggah file baru; kolom pembayaran ditambahkan otomatis saat aplikasi dibuka (user database perlu izin ALTER).

## Koreksi dari Excel September 2026
Data awal sudah dihitung ulang oleh sistem, sehingga total berbeda dari Excel lama karena:
- Gaji Guru SMA Rp 82.849.450 tidak ikut subtotal di Excel (`H20 = SUM(G18)`).
- Listrik Masjid & PJU Rp 8.834.845 tidak ikut subtotal (`H49 = SUM(G45:G46)`).
- Internet Laundry dihitung 70% padahal seharusnya 30% (selisih Rp 196.116).
- Listrik & Internet Wisma Tamu tertukar di MASTER.
- Tanggal Laundry Operasional 04/09 & 11/09 terbaca April/November.

Total Excel: Rp 1.218.905.251 → total sistem: **Rp 1.310.393.430**.
