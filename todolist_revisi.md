# TODOLIST — Revisi Produk, Pembelian Outlet, Owner Stock, Admin Pusat & Role Akuntan

Status: [ ] belum | [~] sedang | [x] selesai
Aturan kerja: 1 tahap per balasan -> setelah selesai todolist diupdate & dikirim lagi. Hanya file yang berubah yang dikirim (bukan zip).
Saat ini: Tahap A-H selesai (kode dikirim). Tahap Z (uji akhir) berikutnya.

## Temuan dari code (dasar rencana)
- "Admin Pusat" = role `admin` (User::isAdmin(); sidebar pakai `$isPusat`).
- Pembatasan filter/laporan belum ada. PenjualanFilter default sudah "hari ini" tapi masih bisa diganti (preset/tanggal). Dashboard salesData default bulan berjalan, rentang bebas.
- Index product: kolom Stock Owner, Reserved, Warehouse, INBOUND, Minimum, Notif ada di `products/index.blade.php`. Harga Beli diambil dari `products.harga_beli` (tidak ikut HPP terbaru).
- HPP terbaru yang dipakai preview kalkulator harga jual = `App\Services\LatestHpp` (batch owner_stocks terbaru).
- `owner-stocks` (OwnerStockController@getIndexData ~baris 137) menghitung HPP = rata-rata tertimbang SUM(qty*hpp)/SUM(qty) -> inilah penyebab harga beli jadi rata-rata.
- Form product: warna, ukuran, brand, model, harga_beli, harga_jual, lokasi, min_stock, status_produk(+note) akan disembunyikan.
- Role dicek di banyak tempat: route middleware `role:...|admin`, User.php, sidebar, PenjualanFilter, RoleMiddleware (homeRoutes), AdminController (FORM_ROLES), config/roles.php, config/laporan.php.

## Pertanyaan keputusan (jawab singkat saja, ada rekomendasi)
- (JAWABAN: K1-K6 semua SETUJU sesuai rekomendasi)
- K1. "Harga beli terbaru" di index product & owner-stocks = HPP batch terbaru (sama dengan LatestHpp). Untuk index product (tanpa pilih outlet) ambil batch terbaru dari semua outlet? **Rekomendasi: ya, batch terbaru global; bila belum ada batch pakai products.harga_beli.**
- K2. Kolom "Stock" (ex Stock Owner) di index product = total semua outlet seperti sekarang? **Rekomendasi: ya, tetap.**
- K3. Admin Pusat yang buka URL laporan langsung -> ditolak (403/redirect dashboard), bukan sekadar menu disembunyikan? **Rekomendasi: ya ditolak.**
- K4. Akuntan "sama persis" dengan Admin Pusat -> hapus data tetap lewat Permintaan Hapus (menunggu superadmin) seperti admin? **Rekomendasi: ya sama.**
- K5. Field product yang disembunyikan: saat tambah diisi nilai default (harga_beli 0, dst), saat edit nilai lama TIDAK ditimpa. **Rekomendasi: ya.**
- K6. Nama role di DB: `akuntan`, label "Akuntan". Setuju?

## Tahap 0 — Persiapan (butuh file tambahan)
- [~] 0.1 (config/roles.php tidak dibutuhkan untuk tahap A; file lain diminta saat tahapnya tiba) Minta file yang belum ada di Archive.zip: `config/roles.php`, `config/laporan.php`, `app/Models/Product.php`, `app/Http/Requests/*Product*`, `app/Http/Controllers/OutletPurchaseController.php`, `OwnerStockController.php`, `DashboardController.php`, `PenjualanController.php`, `resources/views/dashboard/index.blade.php`, `penjualan/index.blade.php`, `owner-stocks/index.blade.php`, `outlet-purchases/create.blade.php`, `products/create|edit.blade.php`
- [x] 0.2 `users.role` = string -> TIDAK perlu migration
- [x] 0.3 K1-K6 dijawab

## Tahap A — Role Akuntan (fondasi, dikerjakan dulu agar tahap lain bisa membedakan)
- [x] A1. (dikerjakan di `User.php` tanpa mengubah config: allRoles()/label/hasFullAccess/sales dashboard sudah menyertakan akuntan; config/roles.php boleh tetap) tambah `akuntan` (label "Akuntan"), masuk `full_access`, aturan hapus = sama dengan admin (K4), `manageable_by_admin` bila perlu.
- [x] A2. `User.php`: tambah `isAkuntan()` dan helper `isPusatGroup()` (admin ATAU akuntan) untuk semua tempat yang selama ini "admin pusat"; helper `hasPeriodLock()` (hanya admin = true).
- [x] A3. Ganti pengecekan `isAdmin()` yang bermakna "akses pusat" (hasFullAccess, mustRequestDeletion, assignableRoles, dst) agar ikut akuntan.
- [x] A4. Semua `role:...|admin` di `routes/web.php` + middleware lain -> tambah `akuntan`.
- [x] A5. `RoleMiddleware` homeRoutes: `akuntan => dashboard`.
- [x] A6. `AdminController` FORM_ROLES + validasi AdminRequest: akuntan bisa dibuat/diedit oleh superadmin (& admin sesuai aturan yang berlaku untuk admin).
- [x] A7. `PenjualanFilter` (daftar role kasir list) & tempat lain yang menyebut 'admin' ikut akuntan.
- [x] A8. Sidebar: `$isPusat` dipakai untuk menu ringkas -> ikut akuntan; menu Laporan khusus akuntan tetap tampil (tahap H).
- [x] A10. (tambahan) Form user: Admin Pusat & Akuntan tanpa outlet (field outlet disembunyikan + outlet_id dikosongkan di server). File: AdminController, admins/create, admins/edit.
- [x] A9. Tidak perlu migration (kolom string). Akun Akuntan dibuat dari menu Admin oleh superadmin.

## Tahap B — Index Product
- [x] B1. Hapus kolom: Stock Reserved, Stock Warehouse, Stock INBOUND, Stock Minimum, Notif (header + isi + hitung terkait di view; query withSum yang tidak dipakai lagi dibuang di controller bila aman).
- [x] B2. Kolom "Stock Owner" -> judul "Stock" (angka & satuan/konversi tetap).
- [x] B3. (LatestHpp::forProductsAllOutlets baru, 2 query per halaman) Harga Beli = HPP terbaru via `LatestHpp` (batch query, bukan per baris -> tidak N+1; sesuai K1). Tombol riwayat harga tetap.
- [x] B4. Tabel index bukan DataTables -> tidak ada index kolom yang bergeser. Catatan: tombol riwayat harga masih membaca log perubahan products.harga_beli (bukan HPP batch).

## Tahap C — Tambah & Edit Product
- [x] C1. Tampilkan hanya: Nama, Barcode (code), Satuan Besar, Satuan, Qty Desimal, Isi Konversi (konversi_qty), Category, Supplier.
- [x] C2. Sembunyikan (bukan dihapus dari DB): warna, ukuran, brand, model, harga_beli, harga_jual, lokasi, min_stock, status_produk, status_produk_note.
- [x] C3. Validasi (FormRequest) field tersembunyi jadi `nullable`/default; update() tidak menimpa nilai lama (K5).
- [x] C4. Cek JS di form (cek barcode otomatis, uppercase nama, konversi) tidak error karena elemen hilang.

## Tahap D — /outlet-purchases/create
- [x] D1. Subtotal per item (qty x harga beli) realtime, mendukung qty desimal.
- [x] D2. Grand total semua item di bawah tabel.
- [x] D3. Tombol "Cek Barang" + modal seperti halaman PO (`pembelians/create`): cari/lihat produk & stok, klik untuk menambah ke baris. Memakai endpoint yang sama (`pembelian.all-products`); modal menampilkan kode, nama, konversi, harga beli, qty (tanpa kolom stok gudang/min stok karena tidak relevan untuk outlet).
- [x] D4. (revisi: harga di baris & modal = HPP terbaru via endpoint outlet-purchases.latest-hpp; outlet terpilih -> HPP batch terbaru outlet, belum ada batch -> HPP terbaru semua outlet -> harga_beli; ganti outlet ikut update, harga yang diubah manual tidak ditimpa) Pastikan harga di baris terisi dari harga beli/HPP terbaru dan format rupiah (data-currency-input) tetap jalan.

## Tahap E — /owner-stocks harga beli terbaru
- [x] E1. `OwnerStockController@getIndexData`: ganti HPP rata-rata tertimbang -> HPP batch terbaru per produk (subquery batch dengan created_at/id terbesar, selaras LatestHpp).
- [x] E2. Sorting kolom hpp ikut logika baru. Cek: `show` hanya redirect; opname/kartu/history memakai HPP per batch (memang per batch, tidak diubah).
- [x] E3. Pastikan nilai persediaan/kartu stok TIDAK berubah (HPP per batch tetap untuk pembukuan).

## Tahap F — Dashboard Admin Pusat: khusus hari ini
- [x] F1. Dashboard & `dashboard.sales-data`: untuk role `admin`, paksa tanggal = hari ini di server (abaikan parameter tanggal).
- [x] F2. Tampilan: filter tanggal dikunci (disabled/disembunyikan) dengan label "Hari ini".
- [x] F3. Akuntan & superadmin tetap bebas filter.

## Tahap G — /penjualan: filter terkunci hari ini (admin pusat)
- [x] G1. `PenjualanFilter::fromRequest`: bila user `admin` -> preset `today`, abaikan preset/tanggal dari request (berlaku untuk data, summary, rekap, export karena satu pintu).
- [x] G2. View: dropdown periode/tanggal dikunci "Hari ini"; filter lain (outlet, kasir, metode, status, cari) tetap.
- [x] G3. Cek `penjualan/rekap` (unduh) & `penjualan/{id}/detail` tetap aman.

## Tahap H — Sidebar & Laporan
- [x] H1. (sidebar.blade.php + LaporanCatalog mengembalikan kosong untuk admin) Sidebar admin pusat: hapus menu Laporan (Gudang & Outlet).
- [x] H2. (config/laporan.php TIDAK diubah: LaporanCatalog menolak admin & akuntan memakai hak `admin` di config; middleware baru LaporanAccess menolak URL index laporan & export katalog tanpa parameter dokumen -> 403 untuk admin; export per-dokumen berparameter tetap jalan) K3.
- [x] H3. (tombol export di retur index & stock opname disembunyikan via LaporanCatalog::routeAllowed) Cek tombol/link laporan lain (dashboard, halaman penjualan) agar tidak tampil untuk admin.
- [x] H4. (max_days akuntan = null) Akuntan: laporan tampil lengkap & tanpa batas filter (termasuk `max_range_days` tidak membatasi bila memang ada batas untuk admin).

## Tahap Z — Uji akhir
- [ ] Z1. Admin: dashboard & penjualan terkunci hari ini (coba paksa lewat URL ?tanggal_mulai=...), tidak ada Laporan (menu & URL).
- [ ] Z2. Akuntan: sama dengan admin tapi filter bebas + laporan ada; hapus lewat Permintaan Hapus.
- [ ] Z3. Superadmin/owner/gudang/kasir tidak terpengaruh.
- [ ] Z4. Index product, form product, outlet-purchases/create, owner-stocks sesuai permintaan; qty desimal tetap benar.