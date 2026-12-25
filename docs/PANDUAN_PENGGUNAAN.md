# Panduan Penggunaan Sistem POS & Backoffice

Sistem terdiri dari:

- **Backoffice (Web)** — admin/owner/pegawai: `https://domain-anda` (Laravel + Inertia React)
- **POS (Flutter Android)** — kasir: aplikasi `pos_getx`
- **WhatsApp** — WAHA untuk binding nomor, dan `wa.me` untuk kirim rekap gaji

Dokumen ini menjelaskan tata cara operasional harian sampai tutup buku.

---

## Daftar Isi

1. [Peran & Hak Akses](#1-peran--hak-akses)
2. [Setup Awal Admin](#2-setup-awal-admin)
3. [POS Flutter — Buka & Tutup Shift](#3-pos-flutter--buka--tutup-shift)
4. [Transaksi Penjualan POS](#4-transaksi-penjualan-pos)
5. [Cashbon Karyawan](#5-cashbon-karyawan)
6. [Backoffice — Transaksi: Void & Retur](#6-backoffice--transaksi-void--retur)
7. [Cash Out, Operational, Rekening & Bank](#7-cash-out-operational-rekening--bank)
8. [Settlement QRIS/Transfer](#8-settlement-qristransfer)
9. [Import Mutasi Rekening CSV](#9-import-mutasi-rekening-csv)
10. [Waste & Stock Adjustment](#10-waste--stock-adjustment)
11. [Tutup Periode](#11-tutup-periode)
12. [Report & Rekap Gaji](#12-report--rekap-gaji)
13. [WhatsApp Binding & Kirim Rekap Gaji](#13-whatsapp-binding--kirim-rekap-gaji)
14. [Activity Log](#14-activity-log)
15. [Rumus Penting](#15-rumus-penting)
16. [Troubleshooting](#16-troubleshooting)
17. [Checklist Sebelum Production](#17-checklist-sebelum-production)
18. [Batasan Saat Ini](#18-batasan-saat-ini)

---

## 1. Peran & Hak Akses

| Peran | Penggunaan utama |
|---|---|
| **Admin** | Semua menu backoffice: master data, cashflow, stock, period closing, WhatsApp, koreksi, void, retur |
| **Owner** | Melihat report, mengirim rekap gaji WA |
| **Kasir** | POS Flutter, transaksi, open bill, buka/tutup cash drawer |
| **Waiters/Helper/Barista** | Dashboard pegawai, absensi, pengajuan kasbon |

Catatan:
- API POS publik tanpa token; **wajib firewall/IP allowlist**.
- Halaman Report sebaiknya dibatasi untuk admin/owner di level server (saat ini tombol kirim WA yang dibatasi).
- Jangan berbagi akun admin.

---

## 2. Setup Awal Admin

### 2.1 Master Data
1. Login backoffice sebagai admin.
2. **Master Data → Categories**
   - Buat kategori.
   - Set **Kelompok Laporan**: `Kitchen / Dapur`, `Bar / Minuman`, atau biarkan kosong (akan masuk Unknown di report).
   - Kategori tanpa kelompok akan muncul di report sebagai **Belum Dikelompokkan**.
3. **Master Data → Bahan Baku**
   - Isi kode, nama, satuan, `per_unit`, harga, stok awal.
   - Stok awal akan tercatat sebagai stock movement `initial`.
   - Setelah ada transaksi, **stok tidak bisa diubah dari Edit Bahan Baku**; gunakan **Stock Adjustment**.
4. **Master Data → Menu / Variants / Recipes**
   - Menu wajib punya kategori.
   - Variant dihubungkan ke menu.
   - Recipe berisi bahan baku + quantity + satuan; resep varian dipilih sesuai variant option.
   - HPP transaksi dihitung dari `harga / per_unit` bahan saat transaksi.
5. **Users**
   - Isi nama, NIP, role, gaji pokok, password.
   - Isi **Nomor WhatsApp** (opsional) untuk rekap gaji.
6. **CashFlow → Operational**
   - Isi beban tetap bulanan (listrik, internet, dll). Report memakai prorata harian.
7. **CashFlow → Rekening & Bank**
   - Tambah rekening bank/QRIS/e-wallet.
   - Isi **nomor rekening** dan **saldo awal** sesuai saldo asli.
   - Rekening ini dipakai untuk Settlement, Cash Out Debit, dan import mutasi.
8. **Settings → Manage Printer** (Flutter)
   - Pair printer di Bluetooth HP, lalu pilih MAC printer kasir & kitchen di menu Settings aplikasi POS.
   - Tidak ada MAC hardcode; tiap perangkat set sendiri.

### 2.2 Binding WhatsApp (WAHA)
1. Pastikan `.env` server berisi:
   ```env
   WAHA_URL=https://waha.outsidecoffee.id
   WAHA_API_KEY=...
   WAHA_SESSION=default
   ```
2. Pastikan WAHA service berjalan dan bisa diakses dari server Laravel.
3. Login admin → sidebar **WhatsApp** (`/settings/whatsapp`).
4. Klik **Mulai / Tampilkan QR**.
5. Scan QR dari WhatsApp HP: **Perangkat Tertaut → Tautkan perangkat**.
6. Tunggu status berubah menjadi **Terhubung / WORKING**.
7. Tombol **Putuskan WhatsApp** untuk logout sesi.

---

## 3. POS Flutter — Buka & Tutup Shift

### 3.1 Buka Shift (Opening Balance)
1. Buka aplikasi POS.
2. Jika belum ada drawer hari operasional, muncul dialog **Starting Balance**.
3. Hitung uang fisik di drawer, masukkan nominal, klik **Buka Cash Drawer**.
4. Jika drawer sebelumnya sudah ditutup, halaman Casier terkunci dan ada tombol **Buka Cash Drawer Baru**.
5. Jika status `closed`, transaksi tidak bisa sampai drawer baru dibuka.

Hari operasional memakai cutoff **05:00 WIB**:
- transaksi `00:00–04:59` masuk tanggal operasional sebelumnya
- closing lewat tengah malam tetap masuk sesi drawer yang sama

### 3.2 Selama Shift
- Pastikan printer kasir & kitchen sudah diset.
- Semua penjualan wajib lewat POS.
- Pilih metode pembayaran yang benar:
  - **Cash** → masuk drawer
  - **QRIS / Transfer** → tidak masuk drawer
- Transaksi ditolak server jika tidak ada drawer aktif.

### 3.3 Tutup Shift
1. Buka **Settings → Close Cash Drawer**.
2. Layar menampilkan:
   - Opening Balance
   - Omset
   - Penjualan Cash
   - QRIS
   - Transfer
   - Cash Out (Cash)
   - Expected Balance
3. Hitung uang fisik aktual, isi **Closing Balance**.
4. Selisih dihitung otomatis: `Closing - Expected`.
5. Klik **Tutup Cash Drawer** → dialog konfirmasi → konfirmasi.
6. Setelah sukses:
   - rekap otomatis dicetak ke printer kasir
   - dialog hasil tampil dengan tombol **Cetak Rekap** (retry) dan **OK**
   - transaksi kasir diblokir sampai drawer baru dibuka
7. Simpan struk rekap untuk arsip shift.

Isi print rekap:
- Tanggal operasional, jam buka, jam tutup
- Opening
- Omset
- Cash
- QRIS
- Transfer
- Cash Out Cash
- Expected
- Closing
- Selisih
- Waktu cetak

Rumus:
```
Expected = Opening + Penjualan Cash - Cash Out Cash
Selisih  = Closing - Expected
```

QRIS/Transfer **tidak** mempengaruhi expected drawer. Cashbon tunai sudah masuk sebagai Cash Out Cash.

---

## 4. Transaksi Penjualan POS

### 4.1 Transaksi Baru
1. Pilih menu dari daftar / cari menu.
2. Pilih varian jika ada.
3. Tambah ke cart.
4. Isi customer/meja jika perlu.
5. Pilih tipe: Dine In / Take Away.
6. Klik bayar, pilih metode:
   - **Cash**: masukkan uang diterima, kembalian otomatis
   - **QRIS**: isi referensi (jika perlu)
   - **Transfer**
   - **Redeem**: hanya untuk total 0 setelah diskon 100%
7. Server memvalidasi ulang:
   - subtotal dari harga menu + varian
   - total = subtotal - diskon
   - cash >= total, kembalian sesuai
8. Stok bahan dipotong, HPP snapshot disimpan, stock movement `sale`/`redeem` dibuat.
9. Struk dicetak ke printer kasir; tiket kitchen/bar ke printer kitchen.

### 4.2 Open Bill
- Buat open bill dari POS; status `UNPAID`.
- Tambah item saat pelanggan masih duduk.
- Saat settle:
  - pilih metode bayar
  - `paid_at` diisi waktu pembayaran
  - open bill yang dibayar beda shift dihitung di shift pembayaran (`paid_at`)

### 4.3 Redeem
- Redeem `total_price = 0`, `payment_method = REDEEM`.
- Bahan dengan flag `is_redeem_excluded` tidak dipotong stoknya dan tidak masuk HPP redeem.
- Redeem tetap mengurangi stok bahan lain yang tidak excluded.

---

## 5. Cashbon Karyawan

### 5.1 Pengajuan oleh Pegawai
1. Login sebagai pegawai di web → **Dashboard**.
2. Klik **Ajukan Kasbon**.
3. Isi nominal.
4. Pilih **Diterima Sebagai**:
   - **Cash / Tunai** → uang diambil dari drawer
   - **Transfer** → pilih **Rekening Tujuan Transfer**
5. Submit.

### 5.2 Approval Admin
1. Login admin → menu **Kasbon**.
2. Kolom **Diterima** menunjukkan `Cash` / `Transfer` + rekening.
3. Klik **Setujui** (atau **Tolak** dengan alasan).
4. Sistem otomatis mengikuti pilihan pegawai:
   - Cash → membuat Cash Out source `Cash`, mengurangi expected drawer (butuh drawer aktif)
   - Transfer → membuat Cash Out source `Debit`, mengurangi saldo rekening tujuan
5. Deskripsi Cash Out netral: `Kasbon pegawai` (tanpa nama pegawai untuk privasi).
6. Kasbon mengurangi **Gaji Take Home** pegawai di report.

Catatan:
- Approve kasbon Cash saat drawer tidak aktif akan ditolak.
- Approve hanya dilakukan saat uang benar-benar siap diberikan/ditransfer.

---

## 6. Backoffice — Transaksi: Void & Retur

### 6.1 Melihat Transaksi
Menu **Transactions** (`/transactions`):
- filter tanggal
- melihat daftar, status **Aktif / Dibatalkan**
- informasi cash drawer: saldo awal, expected, saldo akhir, selisih
- tombol **Koreksi Closing** (admin) untuk drawer tertutup yang punya expected

### 6.2 Void Penuh
1. Di tabel transaksi, klik ikon **X merah**.
2. Isi alasan void (wajib).
3. Sistem:
   - mengubah status transaksi menjadi `CANCEL`
   - mengembalikan stok bahan dari snapshot + counter menu
   - mencatat stock movement tipe `void`
   - mengeluarkan transaksi dari omset/HPP drawer
   - untuk transaksi Cash dari sesi lama, membuat Cash Out refund Cash
4. Void ditolak jika:
   - transaksi sudah void
   - transaksi sudah di-settle ke rekening (reversal settlement belum tersedia)
   - transaksi sudah punya retur sebagian
   - periode transaksi/void sudah ditutup

### 6.3 Retur / Refund Sebagian
1. Di tabel transaksi, klik **Retur**.
2. Pilih quantity retur per item (tidak bisa melebihi sisa).
3. Centang **Restock** jika barang kembali ke stok; hilangkan centang jika tidak.
4. Pilih **Metode Refund**:
   - **Cash** → wajib cash drawer aktif; tercatat sebagai Cash Out Cash
   - **Transfer** → pilih rekening bank; mengurangi saldo rekening
5. Isi alasan retur (wajib).
6. Submit; sistem:
   - menghitung refund proporsional setelah diskon di server
   - membalikkan HPP hanya untuk item restock
   - mengembalikan stok bahan + menu untuk item restock
   - mencatat stock movement `return`
   - mengurangi omset & HPP di periode retur (adjustment period)
7. Report menampilkan section **Retur / Refund Sebagian** dan kolom Retur.
8. Transaksi redeem/unpaid/CANCEL tidak bisa diretur.

---

## 7. Cash Out, Operational, Rekening & Bank

### 7.1 Cash Out Pembelian Bahan
Menu **CashFlow → Cash Out**:
1. Pilih **Jenis Cash Out: Pembelian Bahan (Tambah Stok)**.
2. Pilih tanggal (terkunci ke hari operasional drawer aktif).
3. Tambah baris bahan: bahan, quantity (satuan dasar), harga per kemasan, isi per kemasan/per_unit.
4. Total dihitung server dari rincian; client tidak bisa memanipulasi total.
5. Pilih kategori, sumber dana:
   - **Cash** → wajib drawer aktif; mengurangi expected drawer
   - **Debit** → wajib rekening bank; mengurangi saldo rekening
6. Isi deskripsi, submit.
7. Efek:
   - stok bahan bertambah sesuai quantity
   - harga bahan diupdate rata-rata tertimbang
   - stock movement `purchase`
   - Cash Out tercatat di laporan

### 7.2 Cash Out Non-Stok
Contoh: ojek, parkir, operasional.
1. Pilih **Non-Stok**.
2. Isi total manual + deskripsi (wajib).
3. Stok bahan tidak berubah.
4. Sumber Cash mengurangi drawer; Debit mengurangi rekening.
5. Tanggal terkunci ke hari operasional berjalan.

### 7.3 Operational
Menu **CashFlow → Operational**:
- beban tetap bulanan.
- Report memakai total beban bulanan diprorata per hari.
- Perubahan setelah periode ditutup tidak memengaruhi snapshot laporan periode tertutup.

### 7.4 Rekening & Bank
Menu **CashFlow → Rekening & Bank**:
- lihat saldo tiap rekening
- tambah rekening (nama, tipe, nomor, saldo awal)
- lihat mutasi terakhir
- tambah **mutasi manual** untuk rekonsiliasi:
  - pilih rekening, tanggal, tipe `credit/debit`, nominal, deskripsi
  - debit ditolak jika saldo tidak cukup
  - tanggal di periode tertutup ditolak

---

## 8. Settlement QRIS/Transfer

Menu **CashFlow → Settlement**:
1. Daftar transaksi QRIS/Transfer yang belum di-settle.
2. Centang transaksi yang sudah masuk rekening.
3. Pilih **Rekening Tujuan**.
4. Isi **Tanggal Settlement**.
5. Isi **Fee / MDR** (opsional; 0 jika tidak ada).
6. Isi catatan (opsional).
7. Klik **Settle Terpilih** → konfirmasi.
8. Sistem:
   - membuat `PaymentSettlement` (bruto, fee, net)
   - menandai transaksi sudah settle (tidak bisa settle ulang)
   - menambah saldo rekening sebesar **net = bruto - fee**
   - mencatat bank mutation `credit`
   - fee masuk biaya laporan dan mengurangi laba bersih
9. Riwayat settlement tampil di halaman.

---

## 9. Import Mutasi Rekening CSV

Menu **CashFlow → Import Mutasi** (admin).

Format yang didukung saat ini: **CSV rekening koran BCA** seperti:
```
Account No.,=,'2801246151
Name,=,NAMA PEMILIK
Currency,=,IDR

Date,Description,Branch,Amount,,Balance
'01/11/2026,TRSF E-BANKING CR ...,'0283,500000.00,CR,1500000.00
'02/11/2026,BIAYA ADM ,'0000,17000.00,DB,1483000.00
Starting Balance,=,1000000.00
Credit,=,500000.00
Debet,=,17000.00
Ending Balance,=,1483000.00
```

### 9.1 Import
1. Pilih **Rekening Tujuan** (nomor rekening harus sama dengan di CSV).
2. Pilih file `.csv`.
3. Klik **Preview Import**.
4. Periksa:
   - periode, saldo awal, total kredit, total debit, saldo akhir
   - jumlah baris dan duplikat
   - warning saldo berjalan
   - selisih saldo ledger vs statement
5. Klik **Konfirmasi Import** (atau **Batal**).
6. Sistem:
   - menyimpan batch import + baris statement
   - validasi saldo berjalan/total/saldo akhir
   - mendeteksi duplikat file/baris
   - auto-match baris statement ke mutasi internal (`bank_mutations`): tipe sama, nominal sama ≤ 0,01, tanggal selisih ≤ 3 hari
   - menandai `matched` / `unmatched`

### 9.2 Tindak Lanjut
- **Cocok** = sudah ada pasangan mutasi internal (settlement/cash out debit/mutasi manual).
- **Belum Cocok** = belum ada di buku internal, misal:
  - biaya admin, bunga, pajak bunga
  - transfer pribadi
  - settlement yang tanggalnya beda jauh
  - transaksi belum dicatat
- Untuk item yang memang bagian buku bisnis, buat mutasi manual di **Rekening & Bank**.
- Untuk transfer pribadi, jangan dicampur ke rekening bisnis.

Catatan:
- Import statement tidak otomatis mengubah saldo ledger bank.
- File yang sama untuk rekening yang sama ditolak.
- Format PDF, bank lain, atau API bank belum didukung.

---

## 10. Waste & Stock Adjustment

### 10.1 Waste
1. Menu **Waste** (admin) atau menu Waste di Flutter.
2. Pilih bahan baku, quantity, catatan.
3. Submit; stok bahan berkurang, tercatat `stock_movements` tipe `waste`, biaya waste masuk laporan.

### 10.2 Stock Adjustment
Menu **Stock Adjustment** (admin):
1. Pilih tanggal.
2. Pilih bahan baku.
3. Isi **Stok Fisik** hasil hitung.
4. Sistem menampilkan stok sistem, selisih, dan nilai stok.
5. Isi **Alasan Penyesuaian** (wajib).
6. Submit; sistem:
   - membuat record `stock_adjustments`
   - mengubah stok bahan ke stok fisik
   - mencatat stock movement `adjustment` dengan referensi & alasan
   - activity log
7. Stok fisik yang sama dengan sistem ditolak.
8. Edit master Bahan Baku tidak mengubah stok.

### 10.3 Stock Opname
Menu **Stock Opname** hanya laporan pemakaian bahan berdasarkan transaksi/penjualan; bukan form penyesuaian stok.

---

## 11. Tutup Periode

Menu **Tutup Periode** (admin):
1. Pastikan semua drawer periode sudah tutup.
2. Pastikan semua settlement, import mutasi, cash out, waste, kasbon, retur, void, stock adjustment selesai.
3. Isi tanggal mulai & selesai (biasanya satu bulan penuh).
4. Isi catatan, klik **Tutup Periode** → konfirmasi.
5. Syarat:
   - tidak ada cash drawer aktif dalam rentang periode
   - tidak overlap dengan periode yang sudah ditutup
6. Sistem menyimpan **snapshot laporan** periode tersebut.
7. Efek:
   - transaksi/open bill/settle di tanggal periode ditolak
   - buka cash drawer, void, koreksi closing, cash out, waste, kasbon, stock adjustment, settlement, mutasi bank di periode ditolak
   - report dengan rentang **sama persis** periode tertutup membaca snapshot (banner biru) dan tidak berubah walau master diubah
8. Tombol **Lihat Snapshot** di tabel periode membuka report snapshot.
9. **Buka Kunci**: admin wajib isi alasan; kunci dibuka, koreksi, lalu tutup ulang untuk snapshot baru.

Catatan: filter report dengan sebagian tanggal di dalam periode tertutup tetap dihitung live.

---

## 12. Report & Rekap Gaji

Menu **Report** (`/report/{start}/{end}`):
- Filter Tanggal Mulai / Selesai, tombol Terapkan / Reset.
- Banner snapshot jika periode tertutup.
- Kartu ringkasan:
  - Total Omset (Terbayar) — net setelah retur
  - Total Semua Cash Out
  - Cash Out Tunai
  - Total HPP
  - Biaya Waste
  - Fee MDR / Settlement
  - Laba Kotor
  - Laba Bersih (Akrual)
- Blok **Cara baca angka** berisi rumus dan kebijakan akuntansi.
- Kartu:
  - Ringkasan Mutasi Kas (Cash)
  - Rekonsiliasi Kas Drawer
  - Diskon & Redeem
- Tabel:
  - Laporan Omset Harian (termasuk kolom Retur, Cash, QRIS, Transfer, HPP, Fee, dll)
  - Retur / Refund Sebagian
  - Void / Refund (Periode Void)
  - Rekap Penjualan (Bar / Kitchen / Unknown)
  - Rekap Gaji Karyawan
  - Pemakaian Bahan Baku
  - Laporan Cash Out
- Kolom rekap gaji:
  - Gaji Pokok, Hadir, Full Shift, Total Beban Gaji, Total Kasbon, Gaji Take Home
- Tombol **Kirim Rekap WA** per pegawai (admin/owner):
  - membuka WhatsApp `wa.me` dengan pesan rekap siap kirim
  - nomor kosong → tombol disabled “Nomor WA Kosong”

Rumus laba bersih:
```
Laba Kotor  = Omset Net - HPP Net
Laba Bersih = Omset Net - HPP Net - Operasional Prorata - Beban Gaji - Waste - Fee MDR/Settlement
```

---

## 13. WhatsApp Binding & Kirim Rekap Gaji

### 13.1 Binding WAHA
Lihat [Bagian 2.2](#22-binding-whatsapp-waha).

### 13.2 Kirim Rekap Gaji
1. Isi nomor WhatsApp pegawai di **Users**.
2. Buka **Report** periode gaji yang diinginkan.
3. Di tabel **Rekap Gaji Karyawan**, klik **Kirim Rekap WA**.
4. WhatsApp Web/app terbuka dengan pesan berisi:
   - Nama
   - Gaji Pokok
   - Kehadiran + Full Shift
   - Total Beban Gaji
   - Kasbon Disetujui
   - Gaji Take Home
5. Tekan kirim di WhatsApp, lalu transfer gaji sesuai nominal **Gaji Take Home**.

Catatan: tombol tidak mengirim otomatis dari server; user tetap menekan kirim di WhatsApp.

---

## 14. Activity Log

Menu **Activity Log** (admin):
- filter aksi, tanggal dari/sampai, search
- mencatat create/update/delete model, login/logout, koreksi drawer, tutup/buka periode
- perubahan JSON old/new
- password/token tidak dicatat
- perubahan massal via query builder tidak memicu event model, tapi stok tetap tercatat di Stock Movement

---

## 15. Rumus Penting

```
Expected Drawer = Opening + Penjualan CASH - Cash Out Cash
Selisih Drawer  = Closing - Expected

Omset Net       = Penjualan terbayar - Retur (periode retur)
HPP Net         = HPP penjualan - HPP dibalikkan retur restock
Laba Kotor      = Omset Net - HPP Net
Laba Bersih     = Omset Net - HPP Net - Operational Prorata - Beban Gaji - Waste - Fee MDR

Settlement Net  = Bruto QRIS/Transfer - Fee MDR
Saldo Rekening  = Saldo Awal + Mutasi Credit - Mutasi Debit
```

- Harga bahan rata-rata tertimbang saat pembelian:
  `((stok_lama × unit_cost_lama) + (qty × unit_cost_baru)) / (stok_lama + qty)`
- HPP penjualan memakai snapshot `transaction_detail_ingredients`, bukan harga master terbaru.

---

## 16. Troubleshooting

| Masalah | Penyebab & solusi |
|---|---|
| Transaksi ditolak “Cash drawer belum dibuka” | Buka drawer dulu di POS atau pastikan tidak ada drawer aktif lain |
| Kasbon Cash gagal di-approve | Drawer tidak aktif; buka drawer atau minta pegawai pilih Transfer |
| Cash Out Cash gagal | Drawer tidak aktif atau periode sudah ditutup |
| Cash Out Debit gagal | Rekening belum dipilih, nonaktif, saldo kurang, atau periode ditutup |
| Stok bahan tidak cukup | Cek stok; tambah lewat Cash Out pembelian atau Stock Adjustment |
| Printer tidak mencetak | Settings → Manage Printer; pilih MAC, test, pastikan Bluetooth & printer aktif |
| Rekap gagal auto-print | Drawer tetap tutup; cek printer lalu tekan **Cetak Rekap** di dialog hasil |
| Nomor WA kosong | Isi di menu Users |
| WA status UNREACHABLE | WAHA service mati / `WAHA_URL` / `WAHA_API_KEY` salah; cek koneksi server ke WAHA |
| Import CSV ditolak | Cek nomor rekening, saldo awal/akhir, total kredit/debit, saldo berjalan, atau file sudah pernah diimport |
| Selisih saldo ledger vs statement | Ada mutasi statement belum cocok; tindak lanjuti baris **Belum Cocok** di Import Mutasi |
| Tidak bisa buka/tutup periode | Tutup cash drawer aktif dalam rentang periode dulu, atau cek overlap periode |
| Void ditolak | Sudah void, sudah settle, sudah retur sebagian, atau periode terkunci |
| Retur ditolak | Qty melebihi sisa, transaksi redeem/unpaid/void, periode tertutup, atau drawer/rekening tidak valid |
| Laporan periode lama berubah | Pastikan periode sudah ditutup; report harus dibuka dengan rentang tanggal yang sama persis dengan periode tutup |

---

## 17. Checklist Sebelum Production

- [ ] Backup database production
- [ ] `php artisan migrate --force`
- [ ] `php artisan optimize:clear` lalu `php artisan config:cache`
- [ ] Isi `.env`: `APP_URL`, DB, `WAHA_URL`, `WAHA_API_KEY`, `WAHA_SESSION`, `BUSINESS_DAY_CUTOFF`
- [ ] Firewall / IP allowlist untuk API POS publik
- [ ] Batasi halaman Report/Gaji sesuai role
- [ ] Isi master data, kategori type, rekening + saldo awal, operational, user + no WA
- [ ] Binding WhatsApp via menu WhatsApp
- [ ] Set printer MAC di setiap perangkat POS
- [ ] Build release APK signed (bukan debug)
- [ ] Test restore backup
- [ ] Siapkan jadwal backup otomatis & monitoring error log
- [ ] Training kasir: buka/tutup drawer, cash out, waste, kasbon

---

## 18. Batasan Saat Ini

- API POS masih publik tanpa token → wajib firewall/IP allowlist.
- Halaman Report dapat diakses semua user yang login; role restriction belum penuh.
- Promo/promo engine belum diaktifkan.
- Import mutasi baru format CSV rekening koran BCA; PDF/bank lain/API bank belum.
- Import statement hanya rekonsiliasi; tidak otomatis membuat jurnal/mutasi internal.
- Void transaksi yang sudah di-settle belum didukung (reversal settlement belum ada).
- Retur sebagian non-tunai via Transfer mengurangi rekening, tidak membalik batch settlement otomatis.
- Retur, void, stock adjustment, kasbon hanya ada di web (belum di Flutter).
- Snapshot periode tertutup hanya untuk rentang tanggal yang sama persis.
- Filter tanggal sebagian di dalam periode tertutup masih dihitung live dari master.
- Belum ada backup otomatis/monitoring.
- APK Flutter saat ini debug build; production perlu release signing.
