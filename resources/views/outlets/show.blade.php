@extends('layouts.master')

@section('title', $outlet->name . ' POS')

@section('body_class', 'sidebar-collapse pos-mode')

@section('container')
    <section class="content">
        <div class="pos-header">
            <div><strong>{{ $outlet->name }}</strong></div>
            <div class="pos-header-actions">
                <a class="btn btn-xs btn-warning" href="{{ route('refundPenjualan.create', ['outlet_id' => $outlet->id]) }}">
                    <i class="fa fa-exchange"></i> Retur barang
                </a>
                <a class="btn btn-xs btn-info" href="{{ route('penjualan.index', ['outlet_id' => $outlet->id]) }}">
                    <i class="fa fa-file-text"></i> Daftar Penjualan
                </a>
            </div>
        </div>

        <div id="cart"></div>
    </section>
@endsection

@section('page-script')
    <script>
        window.outlet = @json($outlet);
        window.POS_OUTLET_ID = @json($outlet->id);
        window.POS_RESUME_CUSTOMER = @json(session('pos_customer_id'));
        window.POS_PRODUCTS_URL = @json(route('outlet.products', ['outlet' => $outlet->id]));
        window.user = @json(auth()->user());
    </script>
    @vite(['resources/js/pos.js'])
    <style>
        html:has(body.pos-mode), body.pos-mode { height:100%; overflow:hidden; }
        .pos-mode .wrapper { height:100vh; min-height:0; overflow:hidden; }
        .pos-mode .main-header, .pos-mode .main-sidebar, .pos-mode .main-footer { display:none !important; }
        .pos-mode { background:#f4f6f9; }
        body.pos-mode.sidebar-collapse .content-wrapper, body.pos-mode.sidebar-mini.sidebar-collapse .content-wrapper { margin-left:0 !important; min-height:0 !important; height:100vh; overflow:hidden; background:#f4f6f9; }
        .pos-mode .content { height:100%; min-height:0 !important; padding:15px; overflow:hidden; background:#f4f6f9; display:flex; flex-direction:column; }
        .pos-header { flex:0 0 auto; display:flex; justify-content:space-between; align-items:flex-start; gap:15px; min-height:46px; margin-bottom:12px; padding:10px 14px; background:#fff; border-left:4px solid #605ca8; box-shadow:0 1px 2px rgba(0,0,0,.08); font-size:16px; }
        .pos-header-actions { display:flex; justify-content:flex-end; align-items:center; gap:4px; flex-wrap:wrap; }
        .pos-header-actions .pos-shortcuts { margin-right:5px; }
        .pos-header span { font-size:12px; color:#777; }
        .pos-open-label { margin-left:7px; vertical-align:2px; font-size:10px !important; }
        .pos-cash-summary { display:flex; gap:14px; flex-wrap:wrap; margin-top:5px; font-size:11px; color:#777; }
        .pos-cash-summary b { color:#333; }
        #cart { flex:1 1 auto; min-height:0; overflow:hidden; }
        #cart > .pos-cashier-layout, #cart > .pos-cashier-layout > .pos-cashier-column { height:100%; min-height:0; }
        #cart > .pos-cashier-layout > .pos-cashier-column { display:flex; flex-direction:column; }
        .pos-cashier-details { flex:1 1 auto; min-height:0; display:flex; flex-direction:column; overflow:hidden; }
        .pos-cashier-details > .table-responsive:first-child { flex:1 1 0; min-height:0; max-height:none !important; overflow-y:auto !important; }
        .pos-cashier-details > .table-responsive:nth-child(2), .pos-cashier-details > .row, .pos-cashier-details > p, .pos-cashier-details > .alert { flex:0 0 auto; }
        .pos-cashier-details > .row { margin-bottom:0; }
        .pos-cashier-details > .table-responsive:nth-child(2) table { margin-bottom:0; }
        .pos-cashier-details tr[tabindex="0"]:focus, .pos-mode tr[tabindex="0"]:focus { outline:2px solid #605ca8; outline-offset:-2px; }
        /* Kasir mode klik */
        .pos-easy { height:100%; display:flex; flex-direction:column; max-width:900px; margin:0 auto; min-height:0; background:#fff; border-top:3px solid #605ca8; box-shadow:0 1px 3px rgba(0,0,0,.12); }
        .pos-easy-head { flex:0 0 auto; display:flex; justify-content:space-between; align-items:center; gap:8px; padding:10px 12px; border-bottom:1px solid #eee; }
        .pos-easy-add { height:52px; font-size:18px; font-weight:700; }
        .pos-easy-items { flex:1 1 auto; min-height:0; overflow-y:auto; padding:6px 12px; }
        .pos-easy-item { padding:10px 0; border-bottom:1px solid #f0f0f0; }
        .pos-easy-item-top { display:flex; justify-content:space-between; align-items:flex-start; gap:6px; }
        .pos-easy-item-name { font-size:15px; font-weight:600; }
        .pos-easy-item-top .btn-link { padding:0 4px; }
        .pos-easy-item-bottom { display:flex; justify-content:space-between; align-items:center; margin-top:4px; }
        .pos-easy-qty { display:flex; align-items:center; gap:4px; }
        .pos-easy-qty .btn { width:46px; height:46px; font-size:16px; padding:0; }
        .pos-easy-qty-val { min-width:64px; height:46px; border:1px solid #ddd; border-radius:4px; background:#fff; font-size:19px; font-weight:700; }
        .pos-easy-item-price { text-align:right; display:flex; flex-direction:column; line-height:1.2; }
        .pos-easy-item-price b { font-size:17px; }
        .pos-easy-foot { flex:0 0 auto; padding:10px 12px; border-top:2px solid #eee; background:#fafafa; display:flex; flex-direction:column; gap:8px; }
        .pos-easy-total { display:flex; justify-content:space-between; align-items:baseline; font-size:15px; }
        .pos-easy-total b { font-size:30px; color:#605ca8; }
        .pos-easy-submit { height:60px; font-size:24px; font-weight:700; letter-spacing:1px; }
        /* Popup pilih produk */
        .pos-modal { position:fixed; inset:0; z-index:1040; background:rgba(0,0,0,.45); padding:4vh 15px; }
        .pos-modal-box { display:flex; flex-direction:column; max-width:1000px; max-height:92vh; margin:0 auto; background:#fff; border-radius:6px; box-shadow:0 8px 30px rgba(0,0,0,.3); }
        .pos-modal-head { flex:0 0 auto; padding:12px 14px; border-bottom:1px solid #eee; display:flex; gap:10px; align-items:center; }
        .pos-modal-head .form-control { flex:1 1 auto; }
        .pos-modal-body { flex:1 1 auto; min-height:0; overflow-y:auto; padding:12px 14px; display:grid; grid-template-columns:repeat(auto-fill, minmax(150px, 1fr)); gap:10px; align-content:start; }
        .pos-modal-body > p, .pos-modal-body > .btn { grid-column:1 / -1; }
        .pos-product { position:relative; display:flex; flex-direction:column; align-items:center; text-align:center; padding:12px 8px; background:#fff; border:2px solid #e3e6ea; border-radius:6px; cursor:pointer; min-height:110px; }
        .pos-product:hover:not(:disabled) { border-color:#605ca8; }
        .pos-product:active:not(:disabled) { transform:scale(.97); }
        .pos-product:disabled { opacity:.45; cursor:not-allowed; }
        .pos-product.in-cart { border-color:#00a65a; background:#f1fbf5; }
        .pos-product-name { font-size:15px; font-weight:600; line-height:1.2; flex:1 1 auto; }
        .pos-product-cat { margin-top:2px; font-size:11px; color:#888; }
        .pos-product-price small { font-size:11px; font-weight:400; color:#888; }
        .pos-easy-unit { margin-left:6px; font-size:15px; font-weight:600; color:#555; }
        .pos-product-price { margin-top:4px; font-size:15px; font-weight:700; color:#605ca8; }
        .pos-product-stock { font-size:11px; color:#888; }
        .pos-product-badge { position:absolute; top:4px; right:4px; min-width:26px; padding:2px 7px; border-radius:13px; background:#00a65a; color:#fff; font-weight:700; font-size:13px; }
        .cashier-open-gate { flex:1 1 auto; display:flex; align-items:center; justify-content:center; overflow:auto; }
        .cashier-open-card { width:100%; max-width:460px; padding:30px; text-align:center; background:#fff; border-top:4px solid #00a65a; box-shadow:0 2px 8px rgba(0,0,0,.1); }
        .cashier-open-card h2 { margin-top:10px; }
        .cashier-open-icon { width:64px; height:64px; margin:0 auto; border-radius:50%; background:#e9f8ef; color:#00a65a; font-size:32px; line-height:64px; }
        @media (max-width: 900px) {
            .pos-header { display:block; }
            .pos-header-actions { justify-content:flex-start; margin-top:8px; }
            .pos-header-actions .pos-shortcuts { display:none; }
        }
    </style>
@endsection