# Todolist: Qty Desimal (Sembako: 1,25 kg, 0,5 liter, dst.)

Tujuan: pembelian, stok, dan penjualan bisa memakai angka pecahan (mis. 1,25 kg),
sementara barang satuan (pcs, bungkus, dus) tetap bulat.

## Kenapa tidak bisa langsung dikerjakan sekali jalan

Hasil pengecekan project:

- Sekitar 25 kolom qty di database bertipe `integer` (stocks, owner_stocks, penjualan_items,
  pembelian_products, user_cart, stock_movements, delivery_order_items, picking_list_items,
  request_order_items, refund_*, outlet_purchase_items, promotions, dll).
- Ada 2 kolom generated (`qty_available`, `qty_difference`) yang ikut tipe integer.
- Sekitar 180 file memakai `qty`: 119 tempat memakai `(int)` atau `number_format` pada qty,
  41 aturan validasi `integer`, dan 38 `parseInt` di view/JS.
- Kalau hanya kolom DB yang diubah, angka desimal akan terpotong diam-diam oleh `(int)` /
  `parseInt` dan stok bisa jadi salah tanpa error. Jadi harus bertahap dan diuji per tahap.

## Keputusan desain (SUDAH DISETUJUI)

1. **Tipe kolom:** `decimal(12,3)` untuk semua kolom qty (presisi sampai gram). Tidak pakai float.
2. **Tidak semua produk boleh desimal:** tambah kolom `products.qty_desimal` (boolean, default false).
   Produk berstatus desimal (beras, gula, minyak curah, dll.) boleh 1,25. Produk lain tetap bulat
   dan ditolak kalau diinput pecahan. Ini mencegah salah input seperti 1,5 pcs telur.
3. **Tampilan angka:** helper `qty_format()` supaya 2,000 tampil "2", 1,250 tampil "1,25" (koma
   sebagai pemisah desimal, titik untuk ribuan, sesuai format Indonesia).
4. **Perhitungan uang:** harga x qty dibulatkan ke rupiah sekali di akhir baris, tidak di tiap langkah.
5. **Konversi satuan besar** (`konversi_qty` sudah decimal(10,2)): diselaraskan ke 3 desimal.

Keputusan tambahan yang sudah disetujui:

- **Penanda per produk:** pakai `products.qty_desimal` (tidak semua produk boleh desimal).
- **Satuan yang dianggap desimal:** kg, gram, liter, ml (dipakai untuk mengisi otomatis penanda
  pada produk lama; bisa diubah per produk lewat form produk).
- **Tombol +/- di kasir untuk produk desimal:** naik/turun **0,25** per klik. Produk non-desimal
  tetap 1 per klik. Nilai 0,25 disimpan sebagai konstanta/pengaturan agar mudah diubah.

## Tahap A: Fondasi (SELESAI, file sudah dikirim, menunggu dites)

- [x] A1. Migrasi `2026_11_28_120000_add_qty_desimal_to_products_table.php`: kolom
      `products.qty_desimal` (boolean, default false); produk lama bersatuan kg/kilo/kilogram/gram/gr/g/
      liter/ltr/l/ml/mililiter otomatis ditandai true. Checkbox "Qty Desimal" ditambahkan di form
      tambah & edit produk (otomatis tercentang saat satuan diketik kg/liter/dst., bisa diubah manual).
      File: `database/migrations/...`, `app/Models/Product.php`, `app/Http/Requests/ProductRequest.php`,
      `resources/views/products/create.blade.php`, `resources/views/products/edit.blade.php`.
- [x] A2. `app/Support/Qty.php`: `format()`, `parse()`, `normalize()`, `eq/gte/lte()` (perbandingan
      pecahan dengan toleransi), `isWhole()`, `step()`, `isDecimalUnit()`. Blade directive `@qty($nilai)`
      di `app/Providers/AppServiceProvider.php` (2 -> "2", 1.25 -> "1,25").
      Dibuat sebagai class (bukan fungsi global) karena composer.json tidak ikut di zip.
- [ ] A3. DIPINDAH ke Tahap B: cast `decimal:3` pada model baru dipasang bersamaan dengan migrasi tiap
      kelompok tabel. Kalau dipasang sekarang, qty dari model berubah menjadi teks ("5.000") dan bisa
      merusak kode lama (perbandingan `===`, JS yang menjumlah qty).
- [x] A4. Aturan validasi: `Qty::rule($product->allowsDecimalQty())` (closure, jalan di semua versi
      Laravel): produk non-desimal harus bulat, produk desimal maksimal 3 angka di belakang koma.
      Dipasang ke form masing-masing di Tahap C sampai F.

## Tahap B: Migrasi database + cast model (SELESAI, file sudah dikirim, BELUM dijalankan)

Pakai `ALTER TABLE ... MODIFY` lewat `app/Support/QtyColumnMigrator.php` (NULL/DEFAULT tiap kolom
dipertahankan, kolom generated di-drop lalu dibuat ulang). Satu migrasi per kelompok:

- [x] B1. `2026_11_28_130000_qty_decimal_b1_stok_inti.php`: stocks (qty, qty_reserved, qty_available),
      owner_stocks, stock_pembelians, stock_movements, stock_adjustments, products.min_stock.
- [x] B2. `..._130100_qty_decimal_b2_penjualan.php`: penjualan_items, user_cart, user_wishlist,
      refund_items, refund_penjualan_items, nota_fiktif_items.
- [x] B3. `..._130200_qty_decimal_b3_pembelian.php`: pembelian_products (qty, qty_diterima),
      refund_pembelian_items.
- [x] B4. `..._130300_qty_decimal_b4_gudang_distribusi.php`: delivery_order_items, picking_list_items,
      request_order_items (+ qty_difference dibuat ulang), request_order_notes, outlet_purchase_items.
- [x] B5. Kolom generated `stocks.qty_available` dan `request_order_items.qty_difference` sudah
      ditangani di dalam B1 dan B4 (harus dibuat ulang di migrasi yang sama dengan kolom asalnya).
- [x] B6. `..._130400_qty_decimal_b6_promo.php`: promotions (max/quota/used), promotion_products,
      promotion_applications, promotion_bonuses.
- [x] B3-lama (A3). Cast model `'float'` (bukan `decimal:3`) di 17 model: Stock, OwnerStock,
      StockPembelian, StockMovement, Product (min_stock), PenjualanItem, RefundItem,
      RefundPembelianItem, RefundPenjualanItem, PembelianProduct, RequestOrderItem, RequestOrderNote,
      PickingListItem, DeliveryOrderItem, OutletPurchaseItem, Promotion, PromotionBonus. Cast `integer`
      lama pada Promotion dan PromotionBonus diganti `float`. Cast `decimal:3` tidak dipakai karena
      mengembalikan teks ("5.000").
- [ ] B7. Backup database sebelum menjalankan (WAJIB di database asli).

PERINGATAN (penting, baca sebelum `php artisan migrate`):

1. Kolom DECIMAL dari MySQL dibaca sebagai teks. Nilai langsung dari model aman karena sudah di-cast
   float (5 tampil "5"). Tetapi hasil agregat (`withSum`, `->sum('qty')`, `SUM(...)` di query) untuk
   kolom DECIMAL berbentuk "12.000", dan di layar yang belum diperbaiki akan terbaca seperti
   "dua belas ribu". Ada sekitar 90 tempat agregat di `app/` dan ~119 tempat `(int)` / `number_format`.
   Itu dikerjakan di Tahap D (service) dan G (tampilan).
2. Jadi: jalankan Tahap B hanya di database TESTING dulu. Jangan di database harian sebelum Tahap G
   selesai, atau jalankan B bersama C-G dalam satu rilis.
3. `user_cart` dan `user_wishlist` dibaca lewat pivot (`withPivot('qty')`) sehingga tidak kena cast
   model; nilainya tetap teks "5.000" sampai Tahap E memperbaikinya.
4. Rollback (`migrate:rollback`) mengubah kolom kembali ke integer dan membulatkan pecahan.
   Jangan rollback setelah ada data pecahan.
5. Kolom `products.konversi_qty` (decimal 10,2) dan validasi `min_stock integer` belum diubah;
   masuk Tahap D5 / G.

## Tahap C: Pembelian dan penerimaan barang (SELESAI, file sudah dikirim, menunggu dites)

- [x] C1. Form pembelian (`pembelians/create`, `pembelians/edit`): input qty `step="0.001"` untuk produk
      desimal, `step="1"` untuk produk biasa (diatur dari `data-desimal` pilihan produk); modal Cek Barang
      menerima koma/titik untuk produk desimal; tampilan qty dan konversi satuan besar memakai format
      Indonesia (`fmtQty` di JS); subtotal baris dibulatkan ke rupiah sekali di akhir.
- [x] C2. `PembelianRequest` (qty dinormalkan, aturan per produk lewat `Qty::rule`), `autosaveItem`
      (validasi desimal per produk, subtotal `Qty::money`), `storePenerimaan` dan `savePenerimaanItem`
      (`qty_diterima` numeric, produk non-desimal ditolak kalau pecahan, perbandingan batch pakai
      `Qty::eq`, bukan `(int)`), `updateStock`, hapus PO. Form penerimaan: `step` per produk,
      `max` dan nilai awal lewat `Qty::plain()`.
- [x] C3. Pembuatan stok/batch dari pembelian: Stock, StockPembelian, StockMovement (qty_in/qty_out,
      balance, catatan) memakai qty desimal; sisa StockPembelian dihapus pakai `Qty::lte($qty, 0)`.
- [x] C4. Refund pembelian (`RefundPembelianController` + `refundPembelians/create|terima|show`): validasi
      `numeric|min:0.001` + aturan per produk, stok dicek dengan `Qty::gte`, pengurangan/penambahan stok
      dinormalkan 3 desimal, total retur `Qty::money`. Endpoint stok mengirim `qty_desimal`.

Tambahan di Tahap C: `Qty::plain()` (nilai untuk input HTML), `Qty::money()` (qty x harga dibulatkan ke
rupiah), `Qty::forProduct()`; `Product::konversiDisplay()` kini mendukung pecahan.

Belum disentuh (sengaja, masuk tahap lain): `Product::getEffectiveMinStockAttribute()` yang masih
mengembalikan `int` (D5), tampilan PO `pembelian/show`, PDF faktur/laporan (G), `calculateHPP` (D3).

## Tahap D: Stok, batch, dan HPP (SELESAI sebagian, file sudah dikirim, menunggu dites)

- [x] D1. `StockController` (daftar stok, riwayat, data & simpan opname, template opname) dan
      `OwnerStockController` (daftar, kartu, data & simpan opname toko) tidak lagi memakai `(int)`:
      qty memakai `Qty::normalize`. Simpan opname gudang: produk non-desimal ditolak kalau stok fisik
      pecahan, produk desimal maksimal 3 angka di belakang koma, baris stok dikunci (`lockForUpdate`).
      Opname toko: validasi yang sama di `saveOpname`. Tampilan: `stocks/index|kartu|opname` dan
      `owner-stocks/index|kartu|opname` memakai format Indonesia (1,25), `step` input 0.001 untuk
      produk desimal dan 1 untuk produk biasa, selisih dibulatkan 3 desimal (bukan `toFixed(2)`).
- [x] D2. `OutletStockService` (receive/issue/restore/adjust): parameter `int $qty` diganti `float`
      (sebelumnya 1,25 terpotong jadi 1), semua perbandingan pakai `Qty::gte/lte/eq`.
      `CashierSaleService.checkout` (hanya bagian FIFO/potong batch): qty keranjang tidak lagi
      di-`(int)`, produk non-desimal ditolak kalau pecahan, subtotal dan diskon baris `Qty::money`,
      harga satuan tidak lagi dibagi `max(1, qty)` (salah untuk qty 0,5). `Stock::reserve/unreserve/allocate`
      memakai toleransi.
- [x] D3. `KartuStokBuilder` dan `OwnerKartuStokBuilder`: saldo, selisih, total, dan nilai persediaan
      memakai desimal. `Product::getTotalStockAttribute` tidak lagi `(int)` (sebelumnya stok 8,75 terbaca 8),
      `Product::calculateHPP` dan `updateStockValue` memakai qty desimal. Perhitungan harga jual dari
      `LatestHpp` tidak perlu diubah (hanya membaca HPP batch).
- [x] D4. Pilih batch manual di opname ("Tambah Baris" pilih stok): `step` mengikuti produk
      (`data-desimal`). Catatan: nama `so-manual-batch` tidak ditemukan di zip ini; kalau yang dimaksud
      fitur lain (mis. pilih batch di request order / picking), akan ikut Tahap F1.
- [x] D5a. Stok minimum boleh pecahan: `ProductRequest` (numeric + aturan per produk), form produk
      create/edit (koma atau titik), `ProductsImport` dan `ProductsMinStockImport`,
      `Product::effective_min_stock` (float) dan `Product::applyMinAdjustment()` (dibulatkan ke atas
      3 desimal), `AppServiceProvider` (notifikasi hampir habis), `ProductController`,
      `DashboardController`, tampilan `products/index`, `dashboard/_gudang`, `layouts/master`.
- [ ] D5b. Set Stock (scan barcode): file/route Set Stock tidak ada di zip ini (tidak ada kata
      "set stock"/"barcode scan" di `routes/web.php` maupun controller). Mohon kirim file Set Stock
      (controller + view) kalau mau ikut dikerjakan.
- [ ] D5c. Sisa stok minimum yang masih `(int)`: `OutletLaporanService` (laporan Minimal Stock outlet),
      `LaporanController`/`StockExport`/`LaporanPergerakanExport`/PDF `laporan-stok` (ikut Tahap G3/G4).
      `products.konversi_qty` masih dibulatkan 2 desimal dan input form tetap bilangan bulat.

Yang BELUM disentuh di Tahap D (sengaja): `CashierSaleService` bagian promo/voucher (E3), `CartController`
(E1), `SaleDeletionService` (E4), `RequestOrderController`/`DeliveryOrderController` (F1).

## Tahap E: Kasir dan penjualan (SELESAI sebagian, file sudah dikirim, menunggu dites)

- [x] E1. Cart kasir. Backend `CartController`: qty keranjang float (`changeQty` menerima koma/titik,
      produk non-desimal ditolak kalau pecahan), scan barcode menambah 1 satuan (produk desimal dengan stok
      kurang dari 1 memasukkan sisa stoknya), alokasi batch + subtotal `Qty::money`, harga satuan tidak lagi
      dibagi `max(1, qty)`, pivot qty dikirim sebagai angka, `qty_step` (0,25 / 1) dikirim ke JS, Wishlist
      (`addToWishlist`, `moveToCart`) ikut desimal. Frontend `Cart.jsx` (+/-, tombol keyboard + dan - naik
      0,25 untuk produk desimal, 1 untuk produk biasa; hapus item kalau hasil < 0,001) dan `CartTableBody.jsx`
      (input qty produk desimal berupa teks, dikirim saat Enter/blur, menerima "1,25").
      Perlu `npm run build` setelah file JSX diganti.
- [x] E2. `CashierSaleService.checkout` sudah desimal sejak D2 (diperiksa ulang, tidak ada perubahan).
- [x] E3. `PromotionService`: flash sale (kuota, batas per transaksi, diskon per baris `Qty::money`) dan
      bundle (`required_qty` pecahan, tidak lagi `ceil`/`max(1, ...)`, jumlah paket tetap bulat), `used_qty`
      bertambah desimal, qty bonus float. `PromotionRequest` + `promotions/form|index`: max qty, kuota, dan qty
      bonus boleh pecahan (koma diterima).
- [x] E3b. Campaign: `CampaignRequest` (max qty, kuota, qty bonus numeric + koma; kuota voucher tetap harus
      bulat karena = jumlah kode), `campaigns/form.blade.php`, `CampaignController` (isi ulang bonus),
      `VoucherController` (qty bonus), `PriceCheckerController` (sisa kuota promo, teks angka memakai
      `Qty::format` agar 0,125 tidak jadi 0,13). Selesai, file dikirim, menunggu dites.
- [x] E4. `SaleDeletionService` (stok dikembalikan per batch tidak lagi terpotong: 1,25 sebelumnya jadi 1) dan
      `RefundPenjualanController` (invoices, products, stocks, store: validasi numeric, produk non-desimal
      ditolak kalau pecahan, sisa retur dihitung desimal, alokasi barang pengganti per batch desimal, subtotal
      `Qty::money`). View `refundPenjualans/create` (input qty step 0,001 untuk produk desimal, format 1,25,
      subtotal per baris dibulatkan), `show`, `index`.
- [x] E5. `Penjualan::displayItems()` menjumlah qty desimal; `MergeDuplicatePenjualanItems` (artisan) juga.

Catatan E: `RefundController` (retur customer lama) tidak punya route aktif di `routes/web.php`; masih ada
`(int)` di dalamnya, dibiarkan. Kalau ternyata masih dipakai, kabari. `CartUserController` (keranjang
marketplace, library Darryldecode) ikut Tahap G5.

## Tahap F: Gudang dan distribusi

- [x] F1. Request order, picking list, delivery order. `RequestOrderController` (qty diminta di autosave +
      simpan, qty disetujui, pembagian stok per SKU, scan/split FEFO, ubah qty picking, selesai picking dan
      pelepasan sisa reservasi; qty koma diterima, produk non-desimal ditolak kalau pecahan, qty sample tetap
      bulat), `PickingListController` (qty_picked tunggal dan massal), `DeliveryOrderController` (qty kirim,
      pengembalian sisa ke gudang dan saldo ledger tidak lagi dipotong ke bulat). View: `request-orders/edit`,
      `verify`, `process`, `picking-lists/pick`, `delivery-orders/_send-modal`. Selesai, file dikirim,
      menunggu dites. Catatan: angka di layar RO/picking masih tampil dengan titik ("1.25"); format koma
      lewat `@qty` ikut Tahap G. `DashboardController:118` (Stock::sum) ikut Tahap G.
- [x] F2. Pembelian outlet: `OutletPurchaseController` (qty numeric + koma, produk non-desimal ditolak kalau
      pecahan, subtotal `Qty::money`), `outlet-purchases/create` (step 0,001 untuk produk desimal, ikut produk
      yang dipilih), `show` (format qty), dan `BackfillOwnerStockLedger` (saldo awal ledger tidak lagi
      terpotong ke bilangan bulat). Selesai, file dikirim, menunggu dites. Catatan: `OwnerStockController`
      (stok opname) sudah desimal dari tahap sebelumnya.

## Tahap G: Tampilan, cetak, dan laporan

- [x] G1. Tampilan qty memakai `@qty(...)` (format Indonesia: 1,25). Sudah: nota/penjualan (lihat G2),
      `customers/show`, `request-orders/show`, `delivery-orders/show`, `picking-lists/show|index`,
      `nota-fiktif`, `pembelians/pembayaran-edit`, `pembelians/pembelian_pdf`, `refunds/show`,
      `dashboard/_gudang` (barang slow moving dan batch hampir expired; sebelumnya `(int)`),
      `vouchers/_campaign-table` (pemakaian/kuota campaign). `refundPembelians/show|terima` sudah
      `@qty` sejak Tahap C. Selesai, file dikirim, menunggu dites.
      Sengaja tidak diubah: `request-orders/verify|process` (angkanya dibaca JS, tetap titik),
      `refunds/create|edit` dan `refundPembelians/edit` (view lama tanpa route/controller aktif yang
      sesuai; `RefundController` tidak punya route aktif), `pembelian/show` (label, tidak ada qty).
- [x] G2. Nota 58 (`print`), faktur, A4, `_detail`, `show`, `marketplace`, nota fiktif: kolom Qty dan teks
      diskon per item memakai `@qty`, jumlah item dihitung desimal, diskon/subtotal per baris dibulatkan
      sekali lewat `Qty::money`. Selesai, file dikirim, menunggu dites (cetak nota dengan qty 1,25).
- [~] G3. Export Excel/PDF. Sudah (file dikirim, menunggu dites):
      Excel: `BaseReportExport` (format sel qty mengikuti data: 0 sampai 3 desimal, sebelumnya 2 desimal
      sehingga 1,125 tampil 1,13), `StockExport` dan `LaporanPergerakanExport` (min stok, selisih, total
      stok, status Aman/Kritis/Habis tidak lagi `(int)`), `KartuStokExport`, `StockOpnameExport`,
      `StockOpnameTemplateExport`, export satuan (delivery order, pembelian, picking list, request order,
      retur pembelian, retur outlet, penerimaan): teks qty memakai `Qty::format` (1,25), bukan "1.25".
      PDF: semua view `exports/pdf/*` (stok, pergerakan, opname, kartu stok, penerimaan, retur, faktur
      pembelian, laporan PO/PR/pengiriman/picking, aktivitas, barang masuk/keluar, 5 laporan outlet) dan
      `LaporanController` (baris laporan PO/PR/pengiriman/picking/pembelian/pergerakan).
      Perbaikan bug lama: `pdfStok` tidak mengirim `$productTotals` ke view, sehingga PDF Laporan Stok
      menampilkan total stok 0 (status "Habis") untuk semua baris; sekarang dikirim.
      Belum: Set Stock (file belum ada di zip), kassa harian dan rekap penjualan (`PenjualanRekapExport`,
      tidak ada kolom qty berpecahan, perlu dicek bersama G4), dan angka dari `OutletLaporanService`
      (masuk G4).
- [x] G4. Dashboard dan agregasi. `OutletLaporanService`: semua qty (penjualan, rafaksi, retur, all stock,
      total) dinormalkan 3 desimal (tidak ada sisa floating point seperti 0,30000000000000004); laporan
      Minimal Stock outlet: min stok manual tidak lagi `(int)`, hasil auto (rata-rata 3 bulan x faktor)
      dibulatkan ke atas 3 desimal untuk produk desimal dan ke atas bilangan bulat untuk produk biasa,
      status "out_of_stock" dan saran PO memakai `Qty::gte`. `DashboardController`: total stok,
      filter stok minimum (`Qty::lte`), nilai `stocks`. `DashboardSalesService`: qty Top 10 produk
      terjual tidak lagi `(int)`. View `dashboard/index` (grafik stok dan top produk terkirim) dan
      `dashboard/_gudang` (kartu total stok `@qty`). Selesai, file dikirim, menunggu dites.
      Dicek dan sengaja dibiarkan bulat: qty sample (request order notes, delivery order), kuota voucher,
      jumlah cetak label, `RefundController` lama (tanpa route aktif). Kassa harian dan rekap penjualan
      tidak punya kolom qty pecahan (hanya rupiah dan jumlah nota), jadi tidak ada yang diubah.
- [x] G5. Label harga, price checker, marketplace. Label harga (`CashierPrintController`,
      `cashier/print-products|print-vouchers`): "qty" di sini jumlah label yang dicetak, tetap bulat, tidak ada
      yang diubah. Price checker: `PriceCheckerController` sudah desimal sejak E3b; angka `quantity` di
      layar hanya hitungan scan, tetap bulat. Marketplace: sengaja tetap jual per satuan utuh.
      `CartUserController` (tambah/ubah keranjang) kini memvalidasi `quantity` bulat min 1 dan
      membandingkan stok dengan toleransi; `MarketplaceController` (checkout) memotong stok per batch
      dengan `Qty::gte/normalize` (tidak ada sisa floating point); `market/show` menampilkan stok
      lewat `@qty` (sebelumnya terbaca "12.000"). Selesai, file dikirim, menunggu dites.

## Tahap H: Uji dan rilis

- [ ] H1. Skenario uji: beli 10,5 kg, jual 1,25 kg, jual lagi 0,75 kg, refund 0,25 kg,
      opname, lalu cek stok akhir = 8,75 kg dan HPP benar.
- [ ] H2. Uji produk non-desimal: input 1,5 pcs harus ditolak.
- [ ] H3. Cek tidak ada perubahan perilaku pada data lama (semua qty lama tetap tampil bulat).
- [ ] H4. Rilis bertahap: A-B dulu, lalu C-D, lalu E-G, dengan backup sebelum tiap tahap.

## Status

- Keputusan desain: disetujui.
- Tahap A: selesai. Tahap B: file selesai dibuat (belum dijalankan; lihat peringatan). Tahap C: selesai (file dikirim, menunggu dites). Tahap D: D1-D4 dan D5a selesai (file dikirim, menunggu dites); D5b (Set Stock, file belum ada di zip) dan D5c belum. Tahap E: E1-E5 selesai (file dikirim, menunggu dites; E3b selesai). Tahap F: F1 dan F2 selesai (file dikirim, menunggu dites). Tahap G: G1 dan G2 selesai (file dikirim, menunggu dites), G3 sebagian (lihat daftar Belum), G4 selesai (file dikirim, menunggu dites), G5 selesai (file dikirim, menunggu dites). Sisa Tahap G: G3 (Set Stock, menunggu file) saja. Tahap H: belum dikerjakan.
- Setelah Tahap A, jalankan `php artisan migrate`; tampilan dan perilaku aplikasi belum berubah
  (qty masih bulat di semua alur sampai Tahap B-G).

## Catatan

- Project terbaru (Archive_1.zip) sudah diterima dan dipakai untuk Tahap A. Isinya app, database,
  resources, routes (tanpa composer.json, bootstrap, config).
- `Qty::parse()` menganggap titik tunggal sebagai desimal ("1.250" = 1,25), karena input angka browser
  mengirim titik. Pemisah ribuan pada qty tidak didukung kecuali bersama koma ("1.234,5").
- Min stock (`products.min_stock`) dan validasi `min_stock integer` ikut diubah di Tahap B1/D5.
- Urutan wajib: A, B, lalu C-F, dan G terakhir. Jangan menjalankan B tanpa A.
- Rekomendasi: kerjakan per tahap dalam percakapan terpisah, kirim file yang relevan, dan
  centang tahap yang selesai di file ini.