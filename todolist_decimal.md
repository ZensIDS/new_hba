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

## Tahap D: Stok, batch, dan HPP

- [ ] D1. StockController, adjustment, dan opname (stok fisik 12,35 kg).
- [ ] D2. FIFO / pemotongan batch (`CashierSaleService`, `OutletStockService`) dengan aritmetika
      desimal; jangan membandingkan pecahan dengan `==` (pakai toleransi 0,0005 atau bcmath).
- [ ] D3. Perhitungan HPP (`LatestHpp`) dan kartu stok (`KartuStokBuilder`, `OwnerKartuStokBuilder`).
- [ ] D4. Pilih batch manual di SO (`so-manual-batch`).
- [ ] D5. Set Stock (scan barcode) dan stok minimum.

## Tahap E: Kasir dan penjualan

- [ ] E1. Cart kasir (`CartController`, `CartUserController`): input qty desimal, tombol +/-
      untuk produk desimal naik/turun 0,25 per klik (sudah disetujui).
- [ ] E2. `CashierSaleService.checkout`: potong stok, hitung subtotal, rafaksi/promo per qty desimal.
- [ ] E3. Promo & voucher yang berbasis qty (`PromotionService`, bonus, kuota).
- [ ] E4. Refund penjualan dan hapus penjualan (`SaleDeletionService`) mengembalikan stok desimal.
- [ ] E5. Gabung item di `displayItems()` memakai qty desimal.

## Tahap F: Gudang dan distribusi

- [ ] F1. Request order, picking list, delivery order (qty diminta, disetujui, dikirim, diterima).
- [ ] F2. Pembelian outlet (`OutletPurchase*`) dan owner stock.

## Tahap G: Tampilan, cetak, dan laporan

- [ ] G1. Ganti semua `(int)` qty, `parseInt`, dan `number_format(qty, 0)` di view dengan helper
      `qty_format()` (daftar lengkap dikumpulkan di awal tahap ini).
- [ ] G2. Nota 58 / 80 / faktur / A4: kolom Qty memakai `qty_format()`.
- [ ] G3. Export Excel/PDF (laporan gudang, laporan toko, kassa harian, rekap penjualan,
      Set Stock) dan format sel angka di Excel.
- [ ] G4. Dashboard dan agregasi (`DashboardSalesService`, `OutletLaporanService`).
- [ ] G5. Label harga, price checker, dan marketplace.

## Tahap H: Uji dan rilis

- [ ] H1. Skenario uji: beli 10,5 kg, jual 1,25 kg, jual lagi 0,75 kg, refund 0,25 kg,
      opname, lalu cek stok akhir = 8,75 kg dan HPP benar.
- [ ] H2. Uji produk non-desimal: input 1,5 pcs harus ditolak.
- [ ] H3. Cek tidak ada perubahan perilaku pada data lama (semua qty lama tetap tampil bulat).
- [ ] H4. Rilis bertahap: A-B dulu, lalu C-D, lalu E-G, dengan backup sebelum tiap tahap.

## Status

- Keputusan desain: disetujui.
- Tahap A: selesai. Tahap B: file selesai dibuat (belum dijalankan; lihat peringatan). Tahap C: selesai (file dikirim, menunggu dites). Tahap D sampai H: belum dikerjakan.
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