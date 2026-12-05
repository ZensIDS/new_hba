# TODOLIST — Aturan Nomor Invoice per Outlet, Tanggal Print, & Tabel A4 Dinamis

Status: **KODING SELESAI (Tahap 1–8 + revisi lanjutan bagian 10). Tahap 9 (pengujian) perlu dijalankan di aplikasi nyata:** jalankan `php artisan migrate`, lalu uji checklist Tahap 9 dan cetak nyata di printer. Logika generator diuji lewat simulasi terpisah; tampilan A4 dicek lewat render PDF Chromium.

---

## 0. Hasil pengecekan (akar masalah)

### Masalah 1 — Nomor invoice nyambung padahal beda outlet
- File: `app/Http/Controllers/PenjualanController.php` → `invoiceNumberA4()`
- Nomor urut dihitung dari `Penjualan` dengan filter **bulan + tahun + customer_id saja**. **Tidak ada filter `outlet_id`**.
- Akibatnya customer yang sama yang belanja di 2 outlet berbeda urutannya jadi satu (outlet B lanjut dari outlet A).
- Tambahan yang ikut bermasalah di logika yang sama:
  - Nomor **dihitung saat cetak, tidak disimpan**. Kalau ada nota dihapus (soft delete) atau nota lama diubah, nomor nota lain **bisa bergeser**, sehingga re-print hari ini bisa beda dengan print kemarin.
  - Format di-hardcode (`INV/OUTLET/CUST/BULAN ROMAWI/TAHUN/URUT`), tidak bisa diatur per outlet.

### Masalah 2 — Nomor di print A4 beda dengan list penjualan depan
- List penjualan (`index.blade.php` + `PenjualanController@data`, kolom `code`) membaca **`penjualans.code`**.
- `code` dibuat di `app/Services/CashierSaleService.php` dengan format `INV000123` (urut per outlet, 6 digit).
- Print (A4, 58, 80, faktur) memakai `$invoiceNumber` hasil `invoiceNumberA4()` yang formatnya lain.
- Jadi ada **dua sumber nomor yang tidak saling tahu**. Solusi: nomor **dibuat sekali saat checkout, disimpan di database, lalu semua tempat membaca nomor yang sama**.
- Catatan risiko: pembuatan `code` saat ini mengambil `latest('id')` per outlet. Karena `Penjualan` memakai SoftDeletes, kalau nota terakhir dihapus, nomor berikutnya bisa **kembar**. Counter baru (Tahap 2) menyelesaikan ini.

### Tempat lain yang menampilkan `code` (harus ikut dicek)
- `resources/views/penjualan/index.blade.php` (kolom list), `show.blade.php`, `rekap-pdf.blade.php`
- `app/Services/OutletLaporanService.php` (kolom invoice laporan + retur), `DashboardSalesService.php`
- Export: `OutletPenjualanExport`, `PenjualanRekapExport`, `exports/outlet/*`, `exports/pdf/outlet/*`
- Refund penjualan (`RefundPenjualanController`, `refundPenjualans/create.blade.php`) yang menampilkan invoice asal
- Struk 58 / 80 / faktur (`print.blade.php`, `print-faktur.blade.php`)

---

## 1. Rancangan format nomor (supaya fleksibel)

Pemilik outlet menyusun **template** berupa teks bebas + token. Contoh:

```
INV/{OUTLET}/{CUST}/{BLN_ROMAWI}/{TAHUN}/{URUT:3}
→ INV/LUWES/SPPG07/XII/2026/001

{URUT:4}/KWI/{BLN_ROMAWI}/{TAHUN}
→ 0007/KWI/XII/2026

NOTA-{TAHUN2}{BULAN}{HARI}-{URUT:3}
→ NOTA-261201-012      (jika "geser tanggal" = +1 hari)
```

### Token yang disediakan
| Token | Hasil |
|---|---|
| `{URUT}` / `{URUT:n}` | Nomor urut, `n` = jumlah digit (padding nol). Contoh `{URUT:3}` → 007 |
| `{HARI}` | Tanggal 2 digit (01–31) |
| `{BULAN}` | Bulan angka 2 digit (01–12) |
| `{BLN_ROMAWI}` | Bulan romawi (I–XII) |
| `{TAHUN}` / `{TAHUN2}` | 2026 / 26 |
| `{OUTLET}` | Nama depan outlet (seperti sekarang) |
| `{KODE_OUTLET}` | Kode singkat outlet (field baru, opsional) |
| `{CUST}` | Kode Customer (`kode_customer`), fallback singkatan nama (logika yang sudah ada) |
| teks manual | Huruf, angka, `/ - . _` bebas diketik di template |

### Opsi aturan per outlet
- **Geser tanggal nomor**: `-1 hari / sama / +1 hari` (wajib ada, dipakai semua token tanggal: `{HARI} {BULAN} {BLN_ROMAWI} {TAHUN}`).
- **Reset nomor urut**: `Tidak pernah` / `Per bulan` / `Per tahun` (opsional tambahan: `Per hari`). Periode reset dihitung dari tanggal **setelah digeser**.
- **Nomor urut dihitung per outlet saja** (tidak ada opsi per customer). Tiap outlet menghitung sendiri-sendiri.
- **Mulai dari nomor**: default 1 (berguna kalau outlet baru lanjut dari nomor manual lama).
- Tiap outlet punya setting + counter sendiri, jadi **format beda dan hitungan terpisah**.

---

## 2. Rancangan format tampilan tanggal di print

Pengaturan per outlet:
- **Format tanggal**: pilihan preset, misalnya `01/12/2026`, `1 Desember 2026`, `01 Des 2026`, `01-12-2026`, `2026-12-01`.
- **Geser Tanggal Invoice**: `-1 / sama / +1`.
- **Geser Tanggal Pengiriman**: `-1 / sama / +1` (dipisah dari tanggal invoice karena di A4 keduanya ada kotak sendiri).
- Tanggal di bagian tanda tangan ("Pacitan, 01 Des 2026") ikut aturan Tanggal Invoice. Kota "Pacitan" dan data rekening bank tetap hardcode seperti sekarang.
- **Jam tidak ditampilkan** di print mana pun (A4, 58, 80, faktur); hanya tanggal.
- Bulan memakai bahasa Indonesia.

---

## 3. TODO

### Tahap 1 — Database
- [x] Migration `outlets`: tambah kolom pengaturan
  - `invoice_template` (string, default = format lama agar outlet lama tidak berubah)
  - `invoice_date_offset` (tinyint, -1/0/1, default 0)
  - `invoice_reset` (enum: never, monthly, yearly, daily; default monthly)
  - `invoice_seq_start` (unsigned int, default 1)
  - `kode_outlet` (string nullable)
  - `print_date_format` (string, default `d/m/Y`)
  - `print_invoice_date_offset` (tinyint, default 0)
  - `print_ship_date_offset` (tinyint, default 0)
- [x] Migration `penjualans`: tambah `invoice_number` (string, **nullable** karena nota lama tidak diisi), index `(outlet_id, invoice_number)`; unique per outlet (nilai NULL boleh banyak)
- [x] Cek skema kolom `code` lama (NOT NULL / unique?) supaya migration dan checkout tidak error
- [x] Migration tabel counter `invoice_sequences`: `outlet_id`, `period_key` (mis. `2026-12`, `2026`, `all`), `last_number`; unique `(outlet_id, period_key)`

### Tahap 2 — Generator nomor (satu sumber kebenaran)
- [x] Buat class `App\Support\InvoiceNumber` (atau service) berisi: parser template, resolver token, hitung tanggal ter-offset, hitung `period_key`, ambil + naikkan counter
- [x] Ambil counter dengan `lockForUpdate()` di dalam transaksi checkout supaya aman saat dua kasir checkout bersamaan dan tidak kembar walau ada soft delete
- [x] Validasi template: wajib mengandung `{URUT}`, token tidak dikenal ditolak, panjang maksimal, karakter yang tidak aman untuk nomor ditolak
- [x] Method `preview(Outlet, sampleData)` untuk contoh hasil di form (memakai class yang sama, tidak menulis ulang logika)
- [x] Hapus `invoiceNumberA4()` dari controller setelah semua dipindah ke generator

### Tahap 3 — Simpan nomor saat checkout
- [x] `CashierSaleService::checkout()`: panggil generator, isi `penjualans.invoice_number` (di transaksi yang sama dengan pembuatan nota)
- [x] Kode lama `INV000123` tidak dipakai lagi untuk tampilan. Hapus pembuatan `code` lama dari checkout; bila kolom `code` ternyata wajib diisi (hasil cek skema), isi dengan nilai yang sama dengan `invoice_number`. Kolom tidak dihapus dari database
- [x] Nomor tidak berubah lagi setelah tersimpan (re-print selalu sama)

### Tahap 4 — Data lama
- [x] Keputusan: **nota lama dibiarkan**, tidak di-backfill. Aturan baru hanya untuk nota baru
- [x] Nota lama (`invoice_number` kosong) tetap tampil dengan `code` lama di list, show, print, laporan, dan export (fallback)
- [x] Counter `invoice_sequences` mulai dari "Mulai dari nomor" di setting outlet; tidak perlu disinkronkan dengan nota lama

### Tahap 5 — Satukan tampilan nomor di semua tempat
- [x] `PenjualanController@print`: pakai `$penjualan->invoice_number` (tanpa hitung ulang; untuk nota lama pakai `code`)
- [x] `PenjualanController@data` + `index.blade.php`: kolom nomor di list penjualan membaca `invoice_number`; urut kolom (`sortable`) dan pencarian ikut kolom baru
- [x] `show.blade.php`, `rekap-pdf.blade.php`, struk 58/80, faktur
- [x] Laporan & export: `OutletLaporanService`, `DashboardSalesService`, export Excel/PDF, refund penjualan
- [x] Fallback satu tempat saja (accessor di model, mis. `nomor_tampil` = `invoice_number` ?? `code`) supaya semua layar konsisten

### Tahap 6 — Form pengaturan di menu Outlet (create + edit)
- [x] Update `Outlet` model (`$fillable`) dan `OutletRequest` (validasi semua field baru)
- [x] Card baru "Aturan Nomor Invoice" di `outlets/create.blade.php` dan `edit.blade.php`:
  - input template + tombol token yang bisa diklik untuk menyisipkan di posisi kursor
  - dropdown geser tanggal, reset urut, mulai dari nomor
  - **preview langsung** (AJAX ke endpoint preview) supaya hasilnya terlihat sebelum disimpan
- [x] Card "Tampilan Tanggal Print": format tanggal + geser tanggal invoice + geser tanggal pengiriman, dengan contoh hasil
- [x] Peringatan di form: mengubah template/reset hanya berlaku untuk nota **baru**, nota lama tidak berubah
- [x] Outlet lama yang belum diatur otomatis memakai default (format lama, tapi urutan sudah terpisah per outlet)

### Tahap 7 — Tanggal di print
- [x] Helper tanggal print (format + offset) dipakai oleh `print-a4`, `print` (58/80), `print-faktur`
- [x] A4: Tanggal Invoice, Tanggal Pengiriman, dan tanggal tanda tangan memakai aturan outlet
- [x] Struk 58/80 dan faktur: baris Tanggal ikut format yang sama, **tanpa jam** (hapus `H:i`)

### Tahap 8 — Tabel A4 mengikuti jumlah barang
- [x] `print-a4.blade.php`: hapus baris pengisi (`$minRows = 15` dan loop `filler`) supaya tabel hanya sebanyak barang
- [x] Ubah `.sheet { min-height: 297mm }` jadi tinggi otomatis, sehingga ringkasan total, bank, dan tanda tangan langsung menempel di bawah tabel (nota 2 barang tidak memakai 1 kertas penuh)
- [x] Cek nota panjang (banyak barang): header tabel berulang di halaman 2, baris tidak terpotong, blok total + tanda tangan tidak terpisah dari tabel
- [x] Cek padding atas/bawah halaman ke-2 dst, karena `@page margin: 0` dengan padding di `.sheet` hanya berlaku di sisi awal/akhir dokumen
- [ ] Uji cetak nyata di printer: nota 1, 2, 10, 15, dan 40 barang (render PDF 2/15/40 barang sudah OK; printer fisik belum)

### Tahap 9 — Pengujian
- [ ] Dua outlet, customer sama, checkout bergantian → nomor urut **terpisah** per outlet — (simulasi logika lulus; uji di aplikasi)
- [ ] Nota lama tetap tampil dengan `code` lama dan tidak berubah
- [ ] Format beda tiap outlet tampil sesuai template masing-masing
- [ ] Nomor di list = nomor di A4 = nomor di 58/80/faktur = nomor di laporan/export
- [ ] Geser tanggal +1 / -1 → token tanggal di nomor benar, termasuk **pergantian bulan/tahun** (31 Des +1 → Januari tahun depan, dan reset urut mengikuti) — (simulasi logika lulus; uji di aplikasi)
- [ ] Reset per bulan, per tahun, tidak reset → urut kembali ke 1 / lanjut sesuai aturan
- [ ] Dua kasir checkout bersamaan → tidak ada nomor kembar
- [ ] Hapus nota lalu checkout lagi → nomor tidak kembar dan nomor nota lain tidak bergeser (nomor yang terhapus tidak dipakai ulang) — (simulasi logika lulus; uji di aplikasi)
- [ ] Re-print nota lama → nomor tidak berubah walau template outlet sudah diganti
- [ ] Format tanggal print + offset di semua ukuran kertas
- [ ] Template tidak valid (tanpa `{URUT}`, token salah) → ditolak dengan pesan jelas

---

## 4. Keputusan (sudah dijawab)

1. **Dasar bulan/tahun untuk reset urut** → pakai yang paling proper: tanggal **setelah digeser**, supaya nomor yang tercetak dan reset urut selalu konsisten.
2. **Kolom `code` (INV000123)** → semua layar memakai `invoice_number`. `code` lama tidak dipakai lagi.
3. **Nota lama** → dibiarkan (tidak di-backfill). Aturan baru hanya untuk nota baru.
4. **Urut per customer** → tidak ada. Nomor urut dihitung **per outlet saja**, tiap outlet sendiri-sendiri.
5. **Jam di print** → dibuang, hanya tanggal.
6. **Kota tanda tangan dan rekening bank** → tetap hardcode seperti sekarang.

---

## 5. Catatan implementasi

- File baru: `app/Support/InvoiceNumber.php` (generator + validasi + preview + format tanggal print), 3 migration `2026_11_30_1500xx_*`, `resources/views/outlets/_invoice-settings.blade.php`.
- Endpoint preview: `POST /outlet-invoice-preview` (`outlet.invoice-preview`).
- `Penjualan::nomor_tampil` = `invoice_number` ?? `code`; dipakai di list, show, print, laporan, export, refund, dashboard. Pencarian list mencari di `invoice_number` dan `code`.
- Kolom `code` tidak diisi lagi saat checkout (kolomnya nullable, jadi aman).
- "Mulai dari nomor" berlaku untuk periode pertama outlet saja (saat belum ada counter); periode berikutnya (bulan/tahun baru) mulai dari 1.
- Tabel A4: margin atas/bawah dipindah ke `@page { margin: 10mm 0 }` supaya berlaku di tiap halaman; kalibrasi jarak atas/bawah ada di situ.
- Struk 58/80: baris "Jam Cetak" dan "Tgl Cetak" ikut dihapus (jam tidak ditampilkan di print mana pun).

---

## 10. Revisi lanjutan

### 10.1 Nomor struk tidak bisa dilanjutkan (reset per hari + "Mulai dari nomor" tidak berefek)
Akar masalah: outlet disetel **Reset per hari** sehingga urutan kembali 001 tiap hari, dan "Mulai dari nomor" hanya dipakai untuk nota pertama outlet sehingga tidak bisa dipakai untuk melanjutkan.
- [x] Ubah "Mulai dari nomor" di form outlet → langsung jadi nomor urut **berikutnya** di periode berjalan (`InvoiceNumber::setNextNumber()`, dipanggil dari `OutletController::update`)
- [x] Counter periode baru dimulai dari jumlah nota outlet yang **sudah ada** di periode itu (bukan 0), supaya tidak kembali ke 001
- [x] Nomor yang sudah dipakai outlet itu (termasuk nota terhapus) dilewati saat generate → tidak kembar, tidak error unik
- [x] Teks form diperbarui (reset dan "Mulai dari nomor")
- [ ] Di aplikasi nyata: setel Reset = **Tidak pernah**, Mulai dari nomor = nomor berikutnya (mis. 87), buat 1 nota percobaan per outlet, cek nomornya
- Catatan: nota yang sudah tersimpan dengan nomor 001 **tidak berubah otomatis** (nomor sengaja tidak berubah saat cetak ulang). Koreksi lewat database bila perlu.

### 10.2 Cetak A4: jarak antar baris item dirapatkan
Akar masalah: tinggi baris item 7,7 mm (padding vertikal 1,6 mm per sisi) sehingga nota banyak item cepat jadi 2 lembar.
- [x] `table.items tbody td`: padding vertikal memakai variabel `--row-pad-y` (default 0,6 mm) + `line-height: 1.15`; header tabel padding 2 mm → 1,5 mm
- [x] Hasil render Chromium (nama item 1 baris): tinggi baris **7,70 → 5,72 mm**; nota muat **1 halaman sampai 19 item** (sebelumnya 14), **2 halaman sampai 66 item** (sebelumnya 49)
- [x] Blok total + tanda tangan tetap satu blok; header tabel tetap berulang di halaman berikutnya
- [ ] Uji cetak nyata di printer (nota 10, 19, 20, 40 barang). Bila masih kurang rapat / terlalu sesak, ubah `--row-pad-y` di bagian `:root` file `resources/views/penjualan/print-a4.blade.php` (mis. 0.3mm lebih rapat, 1mm lebih longgar)
- Catatan: nama barang yang panjang tetap membungkus ke 2 baris dan membuat baris itu lebih tinggi.

### 10.3 Cetak A4 berhalaman banyak: kop hanya di lembar pertama (DIKEMBALIKAN seperti semula)
Keputusan: kop (logo, NOTA/INVOICE, nomor, tanggal, Kepada Yth, tanggal pengiriman) **tidak diulang** di lembar kedua dan seterusnya. Lembar berikutnya langsung melanjutkan tabel item; blok penutup (Note/total/rekening/tanda tangan/stempel) tetap di akhir nota. Revisi sebelumnya (skrip `a4-paginate` yang mengulang kop di tiap lembar) dibatalkan.
- [x] Hapus skrip `a4-paginate` dan CSS `.page` di `resources/views/penjualan/print-a4.blade.php`
- [x] Nota kembali berupa satu tabel yang dipecah otomatis oleh browser; judul kolom (No, Nama Barang, Qty, Satuan, Harga, Jumlah) tetap berulang di lembar berikutnya lewat `thead { display: table-header-group }`
- [x] Margin atas/bawah tiap lembar tetap lewat `@page { margin: 10mm 0 }`; baris item tidak terpotong; blok total + tanda tangan tetap satu blok (`.closing`)
- [x] Pengaturan kerapatan baris (10.2) tidak berubah
- [ ] Uji cetak nyata di printer (nota 25 dan 60 barang): cek kop hanya di lembar 1, lembar 2 dst. langsung tabel, tidak ada lembar kosong di akhir

### 10.4 Cetak A4: area kop (nomor, tanggal, Kepada Yth) dipersempit
Akar masalah: label "Nomor :" 15pt, kotak tanggal, bar "Kepada. Yth.", dan nama/alamat customer memakai padding dan ukuran huruf besar sehingga kop memakan ±60 mm dari lembar.
- [x] Logo **tetap ukuran awal** (maks tinggi 24 mm, maks lebar 45 mm), tidak dikecilkan; judul NOTA/INVOICE 14 → 12 pt
- [x] Kotak Nomor: label 15 → 11 pt, padding vertikal 2 → 1 mm, lebar label 34 → 28 mm
- [x] Info outlet 11 → 10 pt dengan jarak baris 1,45 → 1,25; kotak Tanggal Invoice dan Tanggal Pengiriman padding dan huruf dikecilkan
- [x] Bar "Kepada. Yth." dan baris nama/alamat customer dirapatkan (padding, ukuran huruf, tinggi minimum alamat 9 → 5 mm)
- [x] Struktur dan isi kop tidak berubah, hanya ukuran; semua di bagian CSS `print-a4.blade.php`
- [ ] Uji cetak nyata (nota 1 item, 20 item, 40 item). Bila masih kurang rapat atau terlalu sesak, ubah nilai di CSS `.nomor`, `.to-name`, `.to-addr`

---

## 11. Laporan HPP Batch & Margin (transparansi HPP lama vs HPP baru)

Kebutuhan: tidak bisa melihat secara transparan HPP lama dan HPP baru yang dipakai. Contoh: telur batch lama HPP 5.000, batch baru HPP 7.000, harga jual 8.000 → harus terlihat batch mana yang terjual, HPP yang jadi dasar laba, HPP yang jadi acuan harga jual, dan efeknya ke margin.

### Aturan sistem yang diperlihatkan (tidak diubah)
- Stok keluar **FIFO** per batch (batch tertua dulu), `CashierSaleService::lockedStocksForCartItem`.
- **HPP Batch** (`penjualan_items.hpp`) = biaya asli batch yang terjual → dasar **laba**.
- **HPP Terbaru** (`LatestHpp`) = HPP batch terbaru yang masih tersedia → dasar **harga jual**, berlaku untuk semua batch.
- HPP terbaru saat nota dibuat dibaca ulang dari snapshot nota: `hpp_setelah_pajak - pajak_amount` (tanpa kolom/migration baru).

### TODO
- [x] Service `HppBatchReportService` (turunan `OutletLaporanService`: filter outlet, rentang tanggal, retur, dan voucher sama dengan Laporan Penjualan, file lama tidak diubah)
- [x] Export Excel 3 sheet `OutletHppBatchExport`
  - **Ringkasan Produk**: qty terjual, jumlah HPP berbeda, HPP terendah/tertinggi/rata-rata, HPP terbaru saat ini, harga jual rata-rata, penjualan bersih, total HPP, laba, margin
  - **Penjualan per Batch**: per baris nota → batch terjual, HPP batch, HPP terbaru (acuan), selisih, harga jual, voucher, laba, margin, efek selisih ke laba
  - **Posisi Batch Stok**: batch yang masih ada → HPP batch, HPP terbaru, urutan FIFO, batch acuan harga jual, harga jual saat ini, laba/unit, nilai persediaan
- [x] PDF `exports/pdf/outlet/hpp-batch.blade.php` (3 bagian sama; tombol PDF tetap ikut `LAPORAN_SHOW_PDF`)
- [x] Controller `LaporanHppController` (`export`, `pdf`), route `laporan.outlet.hpp-batch` dan `laporan.pdf.outlet.hpp-batch`
- [x] Didaftarkan di `config/laporan.php` → Laporan Outlet > Stok > "Laporan HPP Batch & Margin" (filter tanggal + outlet, role sama seperti All Stock)
- [ ] Uji di aplikasi nyata (belum dijalankan; hanya lolos cek sintaks):
  - [ ] Skenario telur: batch 5.000 (stok lama) + batch 7.000 (belanja baru), harga jual tetap 8.000 → jual melewati dua batch; di sheet "Penjualan per Batch" muncul 2 baris: HPP batch 5.000 laba 3.000/unit dan HPP batch 7.000 laba 1.000/unit, HPP terbaru (acuan) keduanya 7.000
  - [ ] Sheet "Posisi Batch Stok": batch 5.000 urutan FIFO 1, batch 7.000 urutan 2 dan bertanda "Ya" di Batch Acuan Harga Jual
  - [ ] Total laba sheet Ringkasan = total laba sheet Penjualan per Batch; penjualan bersih sama dengan Laporan Penjualan Outlet di periode yang sama
  - [ ] Nota yang sebagian diretur: qty dan laba hanya menghitung sisa qty
  - [ ] Pilih satu outlet dan semua outlet; user staff-outlet hanya melihat outletnya
  - [ ] Nota lama sebelum aturan HPP batch: kolom HPP Terbaru (acuan) bisa sama dengan HPP batch (snapshot lama), ini wajar
- Catatan: "Penjualan Bersih" = harga jual x qty dikurangi alokasi voucher; rafaksi/promosi sudah tercermin di harga jual item. "Efek Selisih HPP ke Laba" = (HPP terbaru - HPP batch) x qty, positif berarti laba lebih besar karena batch yang terjual lebih murah dari HPP acuan harga.

---

## 12. Belanja Langsung (/outlet-purchases): Draft dulu, stok bertambah setelah dikonfirmasi

Kebutuhan: setiap habis belanja langsung jangan langsung masuk stok. Simpan dulu sebagai **Draft** (hold) supaya bisa ditambah barang atau diedit bila ada yang salah. Yang membuat status "tersimpan" dan **menambah stok** adalah orang yang belanja tadi.

### Akar masalah
`OutletPurchaseController@store` langsung memanggil `OutletStockService::receive()` (stok + kartu stok) dan status langsung `received`. Tidak ada edit, tambah barang, atau hapus sama sekali (route hanya index/create/store/show).

### Keputusan implementasi
- Status: **draft** (belum menyentuh stok) dan **received** (sudah masuk stok). Kolom `status` sudah ada; tambahan kolom `confirmed_at` dan `confirmed_by`.
- Form tambah **selalu** menyimpan draft. Stok baru bertambah lewat tombol **Simpan & Tambah Stok** di halaman detail (ada dialog konfirmasi).
- Draft boleh: **Edit / tambah / hapus barang**, ganti supplier/tanggal/outlet, **Hapus Draft**. Setelah dikonfirmasi: tidak bisa diedit atau dihapus dari menu ini.
- Siapa yang boleh mengelola draft (edit/konfirmasi/hapus): **pembuatnya**, serta **owner dan superadmin** bila pembuatnya berhalangan. Diatur di satu method `OutletPurchaseController::canManageDraft()`.
- Kode (`POUT-...`) dan nomor batch dibuat saat draft disimpan dan **tidak berganti** saat dikonfirmasi. Batch/FIFO tetap dibuat saat konfirmasi (batch stok baru lahir pada saat itu).
- Konfirmasi dikunci per baris (`lockForUpdate`): klik ganda atau dua perangkat **tidak menambah stok dua kali**. Bila ada kegagalan (mis. batch sudah ada dengan HPP berbeda) seluruh konfirmasi dibatalkan, tidak ada stok yang setengah masuk, draft tetap utuh.

### TODO
- [x] Migration `2026_12_04_090000_add_draft_confirmation_to_outlet_purchases_table` (`confirmed_at`, `confirmed_by`, index outlet+status; data lama `received` diisi tanggal konfirmasinya dari `created_at`)
- [x] Model `OutletPurchase`: konstanta status, `isDraft()`, scope `draft()` / `notDraft()`, relasi `confirmer`
- [x] Controller: `store` -> draft; `edit`, `update`, `confirm` (tambah stok), `destroy` (hanya draft); `authorizeOutlet` memakai request terpisah agar outlet di form edit bisa diubah
- [x] Route: `edit`, `update`, `destroy` + `POST /outlet-purchases/{id}/confirm`
- [x] Form bersama `outlet-purchases/form.blade.php` (tambah dan edit draft); baris barang draft terisi ulang (produk, qty desimal, harga tersimpan, batch lama, expired); produk yang sudah tidak ada di daftar supplier tetap tampil
- [x] Daftar: kolom Dibuat oleh + Status (Draft / Masuk Stok), filter Semua / Draft / Masuk Stok, pengingat jumlah draft yang belum masuk stok
- [x] Detail: banner draft, tombol Edit, Simpan & Tambah Stok, Hapus Draft; setelah masuk stok tampil siapa dan kapan dikonfirmasi
- [x] Draft **tidak bocor** ke laporan: kartu stok toko (`OwnerStockController`, baris "stok masuk" untuk item tanpa pergerakan) dan frekuensi PO di laporan minimal stok (`OutletLaporanService`) kini memakai `notDraft()`. Daftar stok, HPP terbaru, dan laporan HPP batch membaca batch stok sehingga draft otomatis tidak terhitung
- [x] Diuji di browser (Chromium + jQuery): JS form edit draft mengisi ulang 3 baris dengan benar (harga tersimpan tidak tertimpa HPP terbaru, qty 1,25 pada produk desimal, batch lama, expired, produk hilang dari daftar), ganti supplier dan tambah baru tetap normal, tanpa error JS
- [ ] Uji di aplikasi nyata (kode PHP belum dijalankan; hanya lolos cek sintaks). Jalankan `php artisan migrate`, lalu:
  - [ ] Buat belanja baru -> status **Draft**, **Stock Toko dan kartu stok belum berubah**
  - [ ] Edit draft: tambah barang, ubah qty/harga, hapus satu baris, ganti tanggal -> tersimpan, stok tetap belum berubah
  - [ ] Klik **Simpan & Tambah Stok** -> status **Masuk Stok**, stok bertambah sesuai qty, ada batch baru dengan HPP = harga beli, muncul di kartu stok
  - [ ] Klik konfirmasi dua kali cepat / buka dua tab lalu konfirmasi keduanya -> stok bertambah **sekali saja**
  - [ ] Setelah Masuk Stok: tombol Edit/Hapus tidak ada; membuka `/outlet-purchases/{id}/edit` langsung -> ditolak dengan pesan
  - [ ] User lain (bukan pembuat, bukan owner) membuka detail draft -> tidak ada tombol Edit/Konfirmasi/Hapus; akses langsung ke edit/konfirmasi -> 403
  - [ ] Owner membuka draft milik staff -> bisa mengedit dan mengonfirmasi
  - [ ] Hapus draft -> hilang dari daftar, stok tidak berubah; pembelian yang sudah Masuk Stok tidak bisa dihapus
  - [ ] Draft tidak muncul di kartu stok toko dan tidak menambah hitungan frekuensi PO (Laporan Outlet > Minimal Stock)
  - [ ] Skenario HPP: stok lama telur HPP 5.000, buat draft telur 7.000 -> HPP terbaru (harga beli default form berikutnya) **belum** berubah selama draft; setelah dikonfirmasi baru menjadi 7.000
  - [ ] Draft dengan nomor batch sama dengan batch yang sudah ada tetapi HPP berbeda -> konfirmasi ditolak dengan pesan jelas, tidak ada stok yang setengah masuk
  - [ ] Staff outlet hanya melihat draft/belanja outletnya; admin gudang/owner bisa memilih outlet
- Catatan: pembelian lama (sebelum fitur ini) berstatus `received` dan tidak berubah. Tanggal di kartu stok mengikuti waktu **konfirmasi** (saat stok benar-benar masuk); tanggal belanja tetap terlihat sebagai Tanggal pada belanjaan.


---

## 13. Penjualan Kasir (/outlet/{id}): Draft + Pratinjau Invoice dulu, stok berkurang setelah diproses

Kebutuhan: setelah klik proses, invoice langsung jadi dan stok langsung berkurang, sehingga kalau ada salah input barang pengguna bingung. Dibuat mirip hold/draft di Belanja Langsung: simpan dulu sebagai draft, **pratinjau invoice**, baru **Proses Invoice**.

### Akar masalah
`Cart.jsx` -> tombol PROSES memanggil `POST /penjualan` -> `CashierSaleService::checkout()` yang sekaligus membuat nomor invoice, mengurangi stok (FIFO), mencatat transaksi, dan mengosongkan keranjang. Tidak ada langkah tinjau.

### Keputusan implementasi
- Draft disimpan di **tabel terpisah** (`penjualan_drafts` + `penjualan_draft_items`), bukan di `penjualans`. Akibatnya draft otomatis **tidak bisa bocor** ke laporan, dashboard, export, refund, dan nomor invoice tidak terpakai oleh draft.
- Draft hanya menyimpan produk + qty + pelanggan. Harga, promo, voucher, dan batch stok dihitung **saat pratinjau dan saat diproses** dengan rumus checkout yang sama (satu kode: `CashierSaleService::calculate()`), jadi angka pratinjau = angka invoice (selama stok/harga tidak berubah di antaranya).
- Tombol kasir: **PRATINJAU INVOICE** (simpan draft lalu buka pratinjau) dan **Simpan Draft (hold)** (simpan, keranjang kosong untuk pelanggan lain). Tombol **Draft (n)** membuka daftar draft: Pratinjau & Proses, Edit di Kasir, Hapus.
- Halaman pratinjau memakai nota A4 yang sama, bertanda air **DRAFT** dan tulisan "nomor dibuat saat diproses". Tombol: **Proses Invoice**, **Edit Pesanan**, **Kembali ke Kasir**, **Hapus Draft**.
- **Proses Invoice** = `checkoutDraft()`: draft dikunci per baris (klik ganda / dua perangkat tidak membuat dua invoice), stok dikurangi, nomor invoice dibuat (aturan nomor per outlet tetap berlaku), draft ditandai `processed`. Bila stok kurang, seluruh proses dibatalkan dan draft tetap utuh.
- Bila stok tidak cukup saat pratinjau, halaman menampilkan alasan + isi draft dan tombol Edit/Hapus (tanpa tombol proses).
- **Edit Pesanan**: isi draft dikembalikan ke keranjang kasir dan draft lama dihapus (simpan lagi untuk membuat draft baru). Bila keranjang sedang terisi, diminta konfirmasi ganti.
- Hak akses: draft dikelola **pembuatnya**, serta owner/superadmin; kasir/staff hanya outletnya sendiri.
- `POST /penjualan` (checkout langsung) tetap ada untuk kompatibilitas, tetapi layar kasir tidak lagi memakainya.

### TODO
- [x] Migration `2026_12_04_120000_create_penjualan_drafts_tables`
- [x] Model `PenjualanDraft`, `PenjualanDraftItem`
- [x] `CashierSaleService`: pecah menjadi `calculate()` / `process()` / `itemAttributes()`; tambah `previewDraft()` (tanpa lock, tanpa tulis) dan `checkoutDraft()`
- [x] `PenjualanDraftController` (index, store, show/pratinjau, resume, confirm, destroy) + 6 route `penjualan-drafts`
- [x] `InvoiceNumber::printDatesFor()` dipakai bersama oleh print nota dan pratinjau
- [x] `print-a4.blade.php`: mode draft (tanda air, banner, tombol proses/edit/hapus)
- [x] `penjualan-drafts/error.blade.php` (stok tidak cukup, dsb.)
- [x] `Cart.jsx`: PRATINJAU INVOICE, Simpan Draft, daftar Draft; `outlets/show.blade.php`: pelanggan dipulihkan setelah Edit Pesanan
- [x] Cek sintaks PHP + kompilasi JSX
- [ ] Uji di aplikasi nyata. Jalankan `php artisan migrate` dan **`npm run build`** (Cart.jsx berubah), lalu:
  - [ ] Isi keranjang -> PRATINJAU INVOICE -> halaman nota bertanda DRAFT; **stok & kartu stok belum berubah**, nomor invoice berikutnya belum terpakai, draft tidak muncul di /penjualan maupun laporan
  - [ ] Di pratinjau klik **Edit Pesanan** -> kembali ke kasir dengan isi + pelanggan yang sama; ubah qty/tambah barang -> pratinjau lagi
  - [ ] **Proses Invoice** -> invoice jadi dengan nomor sesuai aturan outlet, stok berkurang sesuai FIFO, halaman pilih format cetak muncul
  - [ ] Klik Proses dua kali cepat / buka pratinjau di dua tab lalu proses keduanya -> hanya satu invoice, stok berkurang sekali
  - [ ] **Simpan Draft (hold)** -> keranjang kosong; layani pelanggan lain; buka **Draft (n)** -> Pratinjau & Proses / Edit di Kasir / Hapus
  - [ ] Edit di Kasir saat keranjang terisi -> muncul konfirmasi ganti
  - [ ] Stok dikurangi pihak lain setelah draft dibuat (stok jadi kurang) -> pratinjau menampilkan pesan stok tidak cukup, tidak ada invoice/stok setengah jalan
  - [ ] Harga/HPP/promo berubah setelah draft dibuat -> pratinjau menampilkan harga terbaru, invoice mengikuti pratinjau
  - [ ] Hapus Draft -> hilang dari daftar, stok tidak berubah
  - [ ] Kasir B tidak bisa membuka draft kasir A (403); owner bisa; kasir outlet lain tidak bisa
  - [ ] Pelanggan non-Umum + pelanggan Umum: nama di pratinjau benar, nomor invoice memakai kode pelanggan saat diproses
  - [ ] Nota yang sudah diproses: tombol cetak 58/80/faktur/A4 tetap normal (tidak ada tanda air DRAFT)
- Catatan: draft yang sudah diproses tetap tersimpan di `penjualan_drafts` (status `processed`, terhubung ke `penjualan_id`) sebagai jejak; tidak tampil di daftar draft.

---

## 14. Nota A4 (/penjualan/{id}/print?paper=a4): footer dirapatkan

Footer (Note, Total, pembayaran, tanda tangan) terlalu tinggi dibanding header yang sudah dipersempit. Hanya CSS di `resources/views/penjualan/print-a4.blade.php` yang diubah; isi dan data tidak berubah.

Hasil ukur (render Chromium, blok footer saja): **81,5 mm -> 51 mm** (sekitar 37% lebih ringkas).

| Bagian | Sebelum | Sesudah |
|---|---|---|
| Bar "Note:" | padding 2mm, 11pt | 0.8mm, 10pt |
| Kotak Note | tinggi min 22mm | 12mm |
| Kolom Total | lebar 75mm, padding 1.6mm, 10.5pt | 68mm, 0.7mm, 10pt |
| Baris Total Invoice | 11.5pt, padding 2.4mm | 10.5pt, 1.2mm |
| Jarak ke pembayaran | 7mm | 2.5mm |
| Teks rekening | 11pt, line-height 1.75 | 9.5pt, 1.3 |
| Area stempel & TTD | tinggi 34mm | 22mm |
| Teks tanda tangan | 11pt, kolom 68mm | 9.5pt, kolom 58mm |

- [x] Rapatkan footer (nilai di atas)
- [ ] Cetak nyata: cek stempel/TTD outlet masih terbaca dengan tinggi 22mm (bila terlalu kecil, naikkan `.sign .box { height }` dan `max-height` di `.stempel-ttd`)
- [ ] Cetak nota 1, 2, 15, 40 barang: total + tanda tangan tetap satu blok dan tidak terpotong antar halaman

### 14b. Footer A4: garis disejajarkan dengan tabel + ruang bagian pembayaran

- [x] Kolom Total kini selebar Satuan + Harga + Jumlah (18 + 28 + 32 = **78 mm**): tepi kiri kotak Total = tepi kiri kolom Satuan, **garis tengah "Total Invoice | nominal" = garis Harga | Jumlah**, tepi kanan = tepi kanan tabel.
- [x] Kotak **Note** berakhir tepat di tepi kiri kolom Satuan (sisa lebar), sehingga garis kanannya lurus dengan garis kolom tabel.
- [x] `table.items` memakai `table-layout: fixed` supaya lebar kolom pasti dan keselarasan terjaga di semua nota. Terukur: selisih garis <= 1px (0,3 mm) di render Chromium.
- [x] Blok pembayaran diberi ruang: jarak dari total 2,5 -> 5 mm, jarak baris 1,3 -> 1,45, sisi kanan 10 mm dari area tanda tangan, tinggi area stempel 22 -> 24 mm, jarak tanggal ke stempel +1 mm.
- Catatan: bila lebar `.c-sat`, `.c-price`, atau `.c-total` diubah, ubah juga `.total-col` (jumlah ketiganya) dan `.total-col td:first-child` (Satuan + Harga) / `td.v` (Jumlah).
- [ ] Cetak nyata: cek garis sejajar pada nota dengan diskon/voucher (baris Subtotal, Diskon Rafaksi, Voucher ikut kolom yang sama)

### 14c. Footer A4: stempel dibesarkan, jarak tabel ke pembayaran/tanggal dirapatkan

- [x] Area stempel & TTD: tinggi 24 -> **32 mm** (`.sign .box` dan `max-height` `.stempel-ttd`), kolom tanda tangan 58 -> 64 mm agar stempel lebih lebar.
- [x] Jarak dari kotak Note/Total ke baris "Pembayaran Rekening" dan "Pacitan, tanggal": 5 -> **1,5 mm** (`.foot margin-top`), padding atas blok pembayaran 2 -> 0,5 mm.
- Kalibrasi: ukuran stempel di `.sign .box { height }` + `.stempel-ttd { max-height }` (samakan); jarak di `.foot { margin-top }`.
- [ ] Cetak nyata: cek stempel/TTD outlet tidak menimpa tanggal di atasnya dan garis "Hormat Kami" tidak tertutup.

### 14d. Footer A4: tanggal & stempel naik tepat di bawah kotak Total

- [x] Susunan footer diubah menjadi dua kolom: **kiri** = Note + blok pembayaran rekening; **kanan** = kotak Total + "Pacitan, tanggal" + stempel/TTD tepat di bawahnya (jarak 1,5 mm). Sebelumnya tanggal/stempel berada di baris sendiri di bawah kotak Note yang lebih tinggi, sehingga ada celah kosong.
- [x] Posisi tanggal/stempel kini mengikuti kotak Total, jadi tetap menempel walau ada baris Subtotal / Diskon Rafaksi / Voucher.
- [x] Garis sejajar tabel (14b) tidak berubah (terukur selisih <= 1px).
- [ ] Cetak nyata: nota dengan diskon/voucher (kotak Total lebih tinggi) dan nota panjang lintas halaman.

### 14e. Footer A4: jarak tanggal/stempel ke kotak Total dilonggarkan

- [x] Jarak kotak Total -> "Pacitan, tanggal" 1,5 -> **4 mm** (`.sign { margin: 4mm 0 0 auto }`). Blok pembayaran di kiri tidak berubah.
- Kalibrasi: ubah angka pertama pada `margin` di `.sign` (naik = lebih jauh dari tabel).
