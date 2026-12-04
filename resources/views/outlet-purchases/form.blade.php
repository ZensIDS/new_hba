@extends('layouts.master')

{{-- Form bersama: tambah belanja baru ($purchase = null) dan edit DRAFT ($purchase terisi). --}}
@php
    $isEdit = (bool) ($purchase ?? null);
    // Baris barang: isi form sebelumnya (setelah gagal validasi) > isi draft dari database > kosong.
    $restoredItems = collect(old('items', []))->map(fn ($i) => [
        'product_id' => $i['product_id'] ?? null,
        'qty' => $i['qty'] ?? 1,
        'harga_beli' => $i['harga_beli'] ?? null,
        'batch_number' => $i['batch_number'] ?? null,
        'expired_at' => $i['expired_at'] ?? null,
    ])->values();
    $formItems = $restoredItems->isNotEmpty() ? $restoredItems : collect($initialItems ?? []);
@endphp

@section('title', $isEdit ? 'Edit Draft Belanja Langsung' : 'Direct Outlet Purchase')

@section('container')
<section class="content-header"><h1>{{ $isEdit ? 'Edit Draft Belanja Langsung' : 'Direct Outlet Purchase' }} <small>{{ $isEdit ? $purchase->code : 'Disimpan sebagai draft dulu, stok belum bertambah' }}</small></h1></section>
<section class="content"><form method="POST" action="{{ $isEdit ? route('outlet-purchases.update', $purchase) : route('outlet-purchases.store') }}"><div class="box box-primary">
    @csrf
    @if($isEdit) @method('PUT') @endif
    <div class="box-body">
        <div class="alert alert-warning"><i class="fa fa-info-circle"></i>
            Belanjaan disimpan sebagai <strong>DRAFT</strong>. <strong>Stok toko belum bertambah</strong> dan masih bisa diedit atau ditambah barang.
            Setelah semua benar, buka detailnya lalu klik <strong>Simpan &amp; Tambah Stok</strong>. Nomor batch dibuat otomatis dan pembayaran memakai nilai bawaan internal.
        </div>
        <div class="row">
            <div class="col-md-3"><label>Outlet</label><select name="outlet_id" class="form-control" required {{ auth()->user()->outlet_id ? 'disabled' : '' }}><option value="">Select outlet</option>@foreach($outlets as $outlet)<option value="{{ $outlet->id }}" {{ old('outlet_id', $selectedOutletId) == $outlet->id ? 'selected' : '' }}>{{ $outlet->name }}</option>@endforeach</select>@if(auth()->user()->outlet_id)<input type="hidden" name="outlet_id" value="{{ auth()->user()->outlet_id }}">@endif</div>
            <div class="col-md-3"><label>Supplier</label><select id="purchase-supplier" name="supplier_id" class="form-control select2" required><option value="">Select supplier</option>@foreach($suppliers as $supplier)<option value="{{ $supplier->id }}" {{ old('supplier_id', $purchase?->supplier_id) == $supplier->id ? 'selected' : '' }}>{{ $supplier->name }}</option>@endforeach</select></div>
            <div class="col-md-3"><label>Date</label><input type="date" name="purchase_date" class="form-control" value="{{ old('purchase_date', $purchase?->purchase_date?->format('Y-m-d') ?? date('Y-m-d')) }}" required></div>
            <div class="col-md-3"><label>Supplier invoice no. <small>(optional)</small></label><input name="invoice_number" class="form-control" value="{{ old('invoice_number', $purchase?->invoice_number) }}"></div>
        </div>
        <hr>
        <div class="table-responsive"><table class="table table-bordered" id="purchase-items"><thead><tr><th>Product</th><th width="110">Qty</th><th width="180">Purchase price</th><th width="170">Subtotal</th><th width="150">Expired</th><th width="60"></th></tr></thead><tbody></tbody><tfoot><tr><th colspan="3" class="text-right">Grand Total</th><th class="text-right" id="purchase-grand-total">Rp 0</th><th colspan="2"></th></tr></tfoot></table></div>
        <button type="button" class="btn btn-warning" id="open-cek-barang"><i class="fa fa-search"></i> Cek Barang</button> <button type="button" class="btn btn-default" id="add-purchase-row"><i class="fa fa-plus"></i> Add product</button>
        <input type="hidden" name="paid_amount" value="0">
        <input type="hidden" name="payment_method" value="Internal outlet purchase">
        <div class="form-group" style="margin-top:15px"><label>Notes <small>(optional)</small></label><input name="notes" class="form-control" value="{{ old('notes', $purchase?->notes) }}"></div>
    </div><div class="box-footer"><a href="{{ $isEdit ? route('outlet-purchases.show', $purchase) : route('outlet-purchases.index') }}" class="btn btn-default">Batal</a> <button class="btn btn-primary"><i class="fa fa-save"></i> Simpan Draft</button> <small class="text-muted">Stok belum bertambah sampai dikonfirmasi.</small></div>
</div></form>
<div class="modal fade" id="modalCekBarang" tabindex="-1" role="dialog">
    <div class="modal-dialog modal-lg" role="document"><div class="modal-content">
        <div class="modal-header"><button type="button" class="close" data-dismiss="modal"><span>&times;</span></button>
            <h4 class="modal-title"><i class="fa fa-search"></i> Pilih Produk <small>produk milik supplier terpilih</small></h4></div>
        <div class="modal-body">
            <table id="tableCekBarang" class="table table-bordered table-striped table-hover" style="width:100%">
                <thead><tr><th width="30"><input type="checkbox" id="cekCheckAll"></th><th>Kode</th><th>Nama Produk</th><th>Konversi</th><th>Harga Beli</th><th width="90">Qty</th></tr></thead>
                <tbody id="cekBarangBody"></tbody>
            </table>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-default" data-dismiss="modal">Tutup</button>
            <button type="button" class="btn btn-primary" id="btnTambahkanPembelian"><i class="fa fa-check"></i> Tambahkan</button></div>
    </div></div>
</div></section>
@endsection

@section('page-script')
<script>
let products = [];
let rowIndex = 0;
let productRequest = null;
// Baris barang yang harus terisi saat halaman dibuka (edit draft / isi form sebelumnya).
const initialItems = @json($formItems);

function escapeAttr(value) {
    return String(value).replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;');
}

function productOptions() {
    return '<option value="">Select product</option>' + products.map(product => `<option value="${product.id}" data-price="${product.harga_beli || 0}" data-decimal="${product.qty_desimal ? 1 : 0}">${product.code} — ${product.name}</option>`).join('');
}

function addPurchaseRow(prefill) {
    const index = rowIndex++;
    // Draft yang diedit mempertahankan nomor batch-nya; baris baru mendapat nomor batch baru.
    const batch = (prefill && prefill.batch_number)
        ? escapeAttr(prefill.batch_number)
        : `OUTLET-${new Date().toISOString().replace(/[-:TZ.]/g, '').slice(0, 14)}-${index + 1}`;
    const row = $(`<tr>
        <td><input type="hidden" name="items[${index}][batch_number]" value="${batch}"><select name="items[${index}][product_id]" class="form-control select2 purchase-product" required>${productOptions()}</select></td>
        <td><input name="items[${index}][qty]" type="number" min="1" step="1" value="1" class="form-control purchase-qty" required></td>
        <td><div class="input-group"><span class="input-group-addon">Rp</span><input name="items[${index}][harga_beli]" type="text" inputmode="decimal" data-currency-input data-currency-decimals="2" class="form-control purchase-price" required></div></td>
        <td class="text-right purchase-subtotal">Rp 0</td>
        <td><input name="items[${index}][expired_at]" type="date" class="form-control"></td>
        <td><button type="button" class="btn btn-danger btn-xs remove-purchase-row"><i class="fa fa-trash"></i></button></td>
    </tr>`);
    $('#purchase-items tbody').append(row);
    row.find('.select2').select2({ width: '100%' });
    window.initCurrencyInputs?.(row[0]);
    if (prefill && prefill.product_id) {
        const $select = row.find('.purchase-product');
        // Produk draft yang sudah tidak ada di daftar produk supplier tetap ditampilkan agar tidak hilang diam-diam.
        if (!$select.find('option[value="' + prefill.product_id + '"]').length) {
            $select.append($('<option>').val(String(prefill.product_id))
                .text(prefill.label || ('Produk #' + prefill.product_id))
                .attr('data-decimal', prefill.qty_desimal ? 1 : 0)
                .attr('data-price', prefill.harga_beli || 0));
        }
        $select.val(String(prefill.product_id)).trigger('change');
        if (prefill.qty) row.find('.purchase-qty').val(prefill.qty);
        // Harga yang tersimpan di draft dipakai apa adanya (bukan HPP terbaru), dan dianggap diisi manual.
        if (prefill.harga_beli !== undefined && prefill.harga_beli !== null && prefill.harga_beli !== '') {
            row.find('.purchase-price').val(priceToInput(prefill.harga_beli)).trigger('input');
        }
        if (prefill.expired_at) row.find('input[name$="[expired_at]"]').val(prefill.expired_at);
    }
    recalcPurchase();
    return row;
}

// Rupiah dibulatkan sekali per baris (qty x harga), sama dengan Qty::money() di server.
// toFixed(4) membuang sisa floating point (mis. 24998.499999999996) sebelum dibulatkan.
function lineMoney(qty, price) {
    return Math.round(Number((qty * price).toFixed(4)));
}

// Harga untuk dimasukkan ke input: maksimal 2 desimal, koma sebagai pemisah (tidak ambigu saat diparse).
function priceToInput(value) {
    const n = Math.round((Number(value) || 0) * 100) / 100;
    return String(n).replace('.', ',');
}

function numberFmt(n) {
    return 'Rp ' + (window.formatIdNumber ? window.formatIdNumber(n, 2) : String(n));
}

function rowPrice($row) {
    const el = $row.find('.purchase-price')[0];
    return shownPrice(el);
}

// Angka yang tampil di input (sama dengan yang dikirim saat submit).
function shownPrice(el) {
    const n = window.parseIdNumber ? window.parseIdNumber(el.value) : Number(el.value);
    return Number(n) || 0;
}

function recalcPurchase() {
    let grand = 0;
    $('#purchase-items tbody tr').each(function () {
        const $row = $(this);
        const qty = parseFloat(String($row.find('.purchase-qty').val()).replace(',', '.')) || 0;
        const subtotal = lineMoney(qty, rowPrice($row));
        grand += subtotal;
        $row.find('.purchase-subtotal').text(numberFmt(subtotal));
    });
    $('#purchase-grand-total').text(numberFmt(grand));
}

// Baris kosong (belum pilih produk) boleh dipakai ulang saat produk ditambahkan dari Cek Barang.
function addOrMergeProduct(item) {
    let merged = false;
    $('#purchase-items tbody tr').each(function () {
        const $row = $(this);
        const pid = String($row.find('.purchase-product').val() || '');
        if (pid === String(item.product_id)) {
            const cur = parseFloat(String($row.find('.purchase-qty').val()).replace(',', '.')) || 0;
            $row.find('.purchase-qty').val(Math.round((cur + item.qty) * 1000) / 1000);
            merged = true;
            return false;
        }
    });
    if (merged) return;
    const $empty = $('#purchase-items tbody tr').filter(function () { return !$(this).find('.purchase-product').val(); }).first();
    if ($empty.length) {
        $empty.find('.purchase-product').val(String(item.product_id)).trigger('change');
        $empty.find('.purchase-qty').val(item.qty);
    } else {
        addPurchaseRow(item);
    }
}

function currentOutletId() {
    return $('select[name="outlet_id"]').val() || $('input[name="outlet_id"]').val() || '';
}

// Harga beli default = HPP terbaru (outlet terpilih; bila belum ada batch -> HPP terbaru semua outlet).
function fetchLatestHpp(supplierId) {
    return $.get('{{ route('outlet-purchases.latest-hpp') }}', { supplier_id: supplierId, outlet_id: currentOutletId() })
        .done(map => { products.forEach(p => { if (map && map[p.id] !== undefined) p.harga_beli = map[p.id]; }); })
        .fail(() => {});
}

function loadSupplierProducts(supplierId, initial) {
    products = [];
    $('#purchase-items tbody').empty();
    // Setelah daftar produk siap: isi baris dari data awal (edit draft) atau satu baris kosong.
    const fillRows = () => {
        if (initial && initial.length) { initial.forEach(item => addPurchaseRow(item)); } else { addPurchaseRow(); }
    };
    if (!supplierId) { addPurchaseRow(); return; }
    if (productRequest) productRequest.abort();
    productRequest = $.get('{{ route('pembelian.all-products') }}', { supplier_id: supplierId })
        .done(data => { products = data || []; fetchLatestHpp(supplierId).always(fillRows); })
        .fail(xhr => { if (xhr.statusText !== 'abort') alert('Unable to load products for this supplier.'); fillRows(); })
        .always(() => { productRequest = null; });
}

$(function () {
    $('#purchase-supplier').select2({ width: '100%', placeholder: 'Select supplier' });
    $('#purchase-supplier').on('change', function () { loadSupplierProducts(this.value); });
    $('#add-purchase-row').on('click', function () { addPurchaseRow(); });
    // Ganti outlet: harga default ikut HPP terbaru outlet itu. Harga yang sudah diubah manual tidak ditimpa.
    $('select[name="outlet_id"]').on('change', function () {
        const supplierId = $('#purchase-supplier').val();
        if (!supplierId || !products.length) return;
        fetchLatestHpp(supplierId).always(() => {
            // Opsi produk di baris yang sudah ada ikut memakai HPP baru (dipakai bila produk diganti).
            $('.purchase-product option[value]').each(function () {
                const p = products.find(x => String(x.id) === this.value);
                if (p) { $(this).attr('data-price', p.harga_beli || 0).data('price', p.harga_beli || 0); }
            });
            $('#purchase-items tbody tr').each(function () {
                const $row = $(this);
                const pid = $row.find('.purchase-product').val();
                const el = $row.find('.purchase-price')[0];
                const p = products.find(x => String(x.id) === String(pid));
                if (!p) return;
                const current = String(shownPrice(el));
                if (el.dataset.auto === undefined || current === el.dataset.auto || current === '') {
                    $(el).val(priceToInput(p.harga_beli)).trigger('input');
                    el.dataset.auto = String(shownPrice(el));
                }
            });
            recalcPurchase();
        });
    });
    $(document).on('click', '.remove-purchase-row', function () {
        if ($('#purchase-items tbody tr').length > 1) $(this).closest('tr').remove();
        recalcPurchase();
    });
    $(document).on('input change', '.purchase-qty, .purchase-price', recalcPurchase);
    $(document).on('change', '.purchase-product', function () {
        const price = $(this).find('option:selected').data('price') || 0;
        const row = $(this).closest('tr');
        row.find('.purchase-price').val(priceToInput(price)).trigger('input');
        row.find('.purchase-price')[0].dataset.auto = String(shownPrice(row.find('.purchase-price')[0]));
        // Produk desimal (kg, liter, dst.): qty boleh pecahan sampai 3 angka di belakang koma.
        const decimal = Number($(this).find('option:selected').data('decimal')) === 1;
        row.find('.purchase-qty').attr({ min: decimal ? '0.001' : '1', step: decimal ? '0.001' : '1' });
        if (!decimal) {
            const current = Number(row.find('.purchase-qty').val());
            if (!Number.isInteger(current)) row.find('.purchase-qty').val(Math.max(1, Math.round(current)));
        }
        recalcPurchase();
    });
    loadSupplierProducts($('#purchase-supplier').val(), initialItems);

    // ---- Cek Barang (seperti halaman PO) ----
    let cekTable = null;
    function fmtKonversi(p) {
        if (!p.konversi_qty || !p.satuan_besar) return '-';
        return '1 ' + p.satuan_besar + ' = ' + p.konversi_qty + ' ' + (p.satuan || 'PCS');
    }
    $('#open-cek-barang').on('click', function () {
        if (!$('#purchase-supplier').val()) { alert('Pilih supplier terlebih dahulu.'); return; }
        if (!products.length) { alert('Produk supplier belum tersedia. Coba pilih supplier atau muat ulang halaman.'); return; }
        if (cekTable) { cekTable.destroy(); cekTable = null; }
        const $body = $('#cekBarangBody').empty();
        $('#cekCheckAll').prop('checked', false);
        products.forEach(function (p) {
            const $qty = $('<input type="text" class="form-control input-sm cek-qty">').css('width', '70px').val(0)
                .on('input', function () {
                    let v = $(this).val().replace(/[^0-9.,]/g, '');
                    if (p.qty_desimal) {
                        v = v.replace(',', '.');
                        let parts = v.split('.');
                        if (parts.length > 2) parts = [parts[0], parts.slice(1).join('')];
                        if (parts.length === 2) parts[1] = parts[1].substring(0, 3);
                        v = parts.join('.');
                    } else {
                        v = v.replace(/[.,]/g, '');
                    }
                    if (v.length > 1 && /^0[0-9]/.test(v)) v = v.replace(/^0+/, '') || '0';
                    $(this).val(v);
                    $(this).closest('tr').find('.cek-check').prop('checked', (parseFloat(v) || 0) > 0);
                }).on('blur', function () { if ($(this).val() === '') $(this).val(0); });
            $body.append($('<tr>').append(
                $('<td class="text-center">').append($('<input type="checkbox" class="cek-check">').val(p.id)),
                $('<td>').text(p.code),
                $('<td>').text(p.name),
                $('<td>').text(fmtKonversi(p)),
                $('<td class="text-right">').text(numberFmt(Number(p.harga_beli) || 0)),
                $('<td>').append($qty)
            ));
        });
        cekTable = $('#tableCekBarang').DataTable({
            destroy: true, pageLength: 10, order: [],
            columnDefs: [{ orderable: false, targets: [0, 5] }],
            language: { search: 'Cari:', lengthMenu: 'Tampilkan _MENU_ baris', info: 'Menampilkan _START_-_END_ dari _TOTAL_ produk',
                paginate: { previous: 'Prev', next: 'Next' }, zeroRecords: 'Tidak ada produk ditemukan' }
        });
        $('#modalCekBarang').modal('show');
    });
    $('#cekCheckAll').on('change', function () {
        const checked = $(this).prop('checked');
        if (!cekTable) return;
        cekTable.rows().nodes().each(function (node) {
            const $n = $(node);
            $n.find('.cek-check').prop('checked', checked);
            if (checked && !(parseFloat($n.find('.cek-qty').val()) > 0)) $n.find('.cek-qty').val(1);
        });
    });
    $('#btnTambahkanPembelian').on('click', function () {
        if (!cekTable) return;
        let count = 0;
        cekTable.rows().nodes().each(function (node) {
            const $n = $(node);
            const qty = parseFloat($n.find('.cek-qty').val()) || 0;
            if ($n.find('.cek-check').prop('checked') && qty > 0) {
                addOrMergeProduct({ product_id: $n.find('.cek-check').val(), qty: qty });
                count++;
            }
        });
        if (!count) { alert('Pilih produk dan isi qty lebih dari 0.'); return; }
        recalcPurchase();
        $('#modalCekBarang').modal('hide');
    });
});
</script>
@endsection