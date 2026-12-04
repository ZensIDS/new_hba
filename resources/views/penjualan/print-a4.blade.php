<!doctype html>
<html lang="id">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Nota {{ $invoiceNumber ?? $penjualan->code }}</title>
    <script>
        // Simpan pilihan kertas per-perangkat (sama dengan halaman struk 58 / 80 / faktur).
        (function () {
            try {
                var url = new URL(window.location.href);
                var chosen = url.searchParams.get('paper');
                if (chosen === '58' || chosen === '80' || chosen === 'faktur' || chosen === 'a4') {
                    window.localStorage.setItem('receipt-paper', chosen);
                    return;
                }
                var saved = window.localStorage.getItem('receipt-paper');
                if (saved === '58' || saved === '80' || saved === 'faktur' || saved === 'a4') {
                    url.searchParams.set('paper', saved);
                    window.location.replace(url.toString());
                }
            } catch (e) {}
        })();
    </script>
    @php
        $items = $penjualan->displayItems();
        $itemCount = \App\Support\Qty::normalize($items->sum(fn ($item) => (float) $item->qty));

        // Rumus sama persis dengan struk & faktur supaya angka konsisten.
        $lineBase = fn ($item) => (float) (
            $item->base_subtotal
                ?? ($item->base_price !== null
                    ? \App\Support\Qty::money($item->qty, $item->base_price)
                    : ($item->subtotal ?? \App\Support\Qty::money($item->qty, $item->price)))
        );
        $subtotalBeforePromotion = $items->sum($lineBase);
        $promotionTotal = (float) ($penjualan->promotion_total ?? 0);
        $voucherTotal = (float) ($penjualan->voucher_total ?? 0);
        $grandTotal = (float) ($penjualan->grand_total
            ?? max(0, $subtotalBeforePromotion - $promotionTotal - $voucherTotal));
        $money = fn ($value) => number_format((float) $value, 0, ',', '.');

        $outletName = $penjualan->outlet?->name ?? 'LUWES';
        $tanggal = optional($penjualan->created_at);
        $banks = $banks ?? collect();

        // Tanggal print (format + geser per outlet) disiapkan controller; fallback bila view dipanggil tanpa itu.
        $printDates = $printDates ?? [
            'invoice' => $tanggal?->format('d/m/Y'),
            'ship' => $tanggal?->format('d/m/Y'),
            'sign' => $tanggal?->format('d/m/Y'),
        ];
    @endphp
    <style>
        /* Margin atas/bawah dipasang di @page (bukan padding .sheet) supaya berlaku di SETIAP halaman
           saat nota panjang. KALIBRASI jarak atas/bawah di sini; jarak kiri/kanan lewat --pad-x. */
        @page { size: A4 portrait; margin: 10mm 0; }
        :root {
            --navy: #12305f;
            --navy-soft: #1f3f73;
            --blue-soft: #e1e8f4;
            --gray-dark: #666666;
            --gray-row: #d9d9d9;
            --gray-label: #cccccc;
            --pad-x: 12mm;   /* KALIBRASI: jarak isi dari tepi kiri/kanan kertas */
            --pad-y: 10mm;   /* KALIBRASI: jarak isi dari tepi atas/bawah kertas */
            --row-pad-y: 0.6mm; /* KALIBRASI: jarak atas/bawah teks di setiap baris item (makin kecil = makin rapat) */
        }
        * { box-sizing: border-box; }
        html { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        body {
            margin: 0;
            padding: 0;
            background: #fff;
            font-family: 'Cambria', 'Georgia', 'Times New Roman', serif;
            font-size: 10.5pt;
            color: #000;
        }
        .sheet {
            width: 210mm;
            /* tinggi mengikuti isi: nota 2 barang tidak memakai 1 kertas penuh */
            margin: 0 auto;
            padding: 0 var(--pad-x);
        }
        .bold { font-weight: bold; }
        .right { text-align: right; }
        .center { text-align: center; }
        .nowrap { white-space: nowrap; }

        /* ===== Header ===== */
        .head { display: flex; justify-content: space-between; align-items: flex-start; }
        .head-left { flex: 0 0 38%; }
        .head-right { flex: 1 1 auto; }
        .logo { max-height: 24mm; max-width: 45mm; display: block; }
        .doc-title { text-align: right; font-size: 14pt; font-weight: bold; color: var(--navy); letter-spacing: .3px; }
        .nomor { display: flex; margin-top: 3mm; }
        .nomor .lbl { flex: 0 0 34mm; background: var(--gray-label); color: var(--navy); font-size: 15pt; font-weight: bold; padding: 2mm 3mm; }
        .nomor .val { flex: 1 1 auto; background: var(--gray-dark); color: #fff; font-weight: bold; font-size: 11pt; display: flex; align-items: center; justify-content: center; padding: 2mm; }

        .head-sub { display: flex; justify-content: space-between; align-items: flex-start; margin-top: 3mm; }
        .outlet-info { flex: 1 1 auto; font-weight: bold; font-size: 11pt; line-height: 1.45; padding-right: 6mm; }
        .outlet-info .small { font-weight: normal; font-size: 9.5pt; }
        .dates { border-collapse: collapse; flex: 0 0 auto; }
        .dates th { background: var(--navy); color: #fff; font-weight: normal; font-size: 9pt; padding: 1mm 3mm; text-align: center; border-left: 1px solid #fff; }
        .dates td { text-align: center; padding: 2mm 3mm; font-size: 11pt; border-left: 1px solid #fff; background: #f2f2f2; }
        .dates td.dark { background: var(--gray-dark); color: #fff; }

        /* ===== Kepada Yth ===== */
        .to-bar { margin-top: 4mm; background: var(--navy); color: var(--blue-soft); font-weight: bold; font-size: 11pt; padding: 2mm 3mm; }
        .to-body { background: var(--blue-soft); display: flex; justify-content: space-between; align-items: stretch; }
        .to-left { flex: 1 1 auto; }
        .to-name { background: #f2f2f2; font-weight: bold; font-size: 11.5pt; padding: 2.5mm 3mm; width: 62%; }
        .to-addr { padding: 2mm 3mm 3mm; font-size: 10pt; min-height: 9mm; }
        .ship { flex: 0 0 38mm; align-self: flex-end; text-align: center; }
        .ship .h { background: var(--navy); color: #fff; font-size: 9pt; padding: 1mm 2mm; }
        .ship .v { background: var(--gray-dark); color: #fff; font-size: 11pt; padding: 1.5mm 2mm; }

        /* ===== Halaman: tiap lembar = KOP penuh + tabel item (judul kolom) ; lembar terakhir + blok penutup =====
           Disusun oleh skrip di bawah (a4-paginate) supaya kop tampil di SETIAP lembar. */
        .page { display: flow-root; }
        @media print {
            .page { break-after: page; page-break-after: always; }
            .page:last-child { break-after: auto; page-break-after: auto; }
        }
        @media screen { .page + .page { margin-top: 10mm; padding-top: 6mm; border-top: 1px dashed #aaa; } }

        /* ===== Tabel item ===== */
        table.items { width: 100%; border-collapse: collapse; }
        table.items thead { display: table-header-group; } /* header diulang di halaman berikutnya */
        table.items thead th { background: var(--navy); color: #fff; font-size: 9.5pt; padding: 1.5mm 2mm; text-align: left; border-left: 1px solid #fff; }
        table.items thead th:first-child { border-left: none; }
        table.items tbody td { background: var(--gray-row); padding: var(--row-pad-y) 2mm; border-top: 1px solid #fff; border-left: 1px solid #fff; vertical-align: top; font-size: 10.5pt; line-height: 1.15; }
        table.items tbody td:first-child { border-left: none; }
        table.items tbody tr { page-break-inside: avoid; }
        .c-no { width: 10mm; text-align: center; }
        .c-qty { width: 18mm; text-align: right; }
        .c-sat { width: 18mm; text-align: center; }
        .c-price { width: 28mm; text-align: right; }
        .c-total { width: 32mm; text-align: right; }
        table.items th.c-no, table.items th.c-sat { text-align: center; }
        table.items th.c-qty, table.items th.c-price, table.items th.c-total { text-align: right; }
        .disc-note { font-size: 8.5pt; color: #333; }

        /* ===== Note & Total ===== */
        .closing { break-inside: avoid; page-break-inside: avoid; }
        .summary { display: flex; margin-top: 0; page-break-inside: avoid; }
        .note-col { flex: 1 1 auto; }
        .note-bar { background: var(--navy); color: #fff; font-weight: bold; padding: 2mm 3mm; font-size: 11pt; }
        .note-box { border: 1px solid #000; border-top: none; min-height: 22mm; padding: 2mm 3mm; font-size: 10pt; }
        .total-col { flex: 0 0 75mm; }
        .total-col table { width: 100%; border-collapse: collapse; }
        .total-col td { border: 1px solid #000; border-top: none; padding: 1.6mm 2.5mm; font-size: 10.5pt; }
        .total-col tr.first td { border-top: 1px solid #000; }
        .total-col td.v { text-align: right; white-space: nowrap; width: 32mm; }
        .total-col tr.grand td { font-weight: bold; font-size: 11.5pt; padding: 2.4mm 2.5mm; }

        /* ===== Pembayaran & tanda tangan ===== */
        .foot { display: flex; justify-content: space-between; align-items: flex-start; margin-top: 7mm; page-break-inside: avoid; }
        .pay { flex: 1 1 auto; font-size: 11pt; line-height: 1.75; }
        .pay .t { font-weight: bold; }
        .pay table.bank { border-collapse: collapse; margin-top: 1mm; }
        .pay table.bank td { border: none; padding: 0; vertical-align: top; }
        .pay table.bank td.k { width: 14mm; }
        .pay table.bank td.s { width: 4mm; }
        .pay b { font-weight: bold; }
        .sign { flex: 0 0 68mm; text-align: center; font-weight: bold; font-size: 11pt; }
        .sign .place { text-align: left; }
        .sign .box { position: relative; height: 34mm; }
        .sign .box img { position: absolute; }
        .sign .box .stamp { left: 2mm; top: 3mm; width: 30mm; opacity: .9; }
        .sign .box .stempel-ttd { left: 50%; top: 0; transform: translateX(-50%); max-width: 100%; max-height: 34mm; mix-blend-mode: multiply; }
        .sign .box .ttd { left: 20mm; top: 2mm; width: 40mm; }
        .sign .name { border-top: 1px solid #000; padding-top: 1mm; margin: 0 6mm; font-weight: normal; font-size: 10pt; }

        /* ===== Tampilan layar saja ===== */
        @media screen {
            body { background: #e9ecef; }
            .sheet { background: #fff; box-shadow: 0 0 8px rgba(0,0,0,.25); margin: 8px auto; padding: var(--pad-y) var(--pad-x); }
        }
        .no-print { margin: 0.6cm auto 1cm; width: 100%; max-width: 12cm; font-family: Arial, sans-serif; font-size: 14px; }
        .no-print a, .no-print button { display: block; width: 100%; margin-top: 6px; padding: 10px; border: 1px solid #777; background: #fff; color: #000; font: inherit; text-align: center; text-decoration: none; cursor: pointer; border-radius: 4px; }
        .no-print .primary { background: #111; color: #fff; border-color: #111; font-weight: bold; }
        .no-print .papers { display: flex; gap: 6px; flex-wrap: wrap; }
        .no-print .papers a { flex: 1 1 22%; }
        .no-print .papers a.active { background: #e8f0fe; border-color: #1a56db; font-weight: bold; }
        .no-print .tips { margin-top: 10px; padding: 8px 10px; background: #fff8e1; border: 1px solid #f0d98a; border-radius: 4px; font-size: 12px; line-height: 1.5; text-align: left; }
        @media print {
            body { background: #fff; }
            .sheet { box-shadow: none; margin: 0; }
            .no-print { display: none !important; }
        }
    </style>
</head>

<body>
<div class="sheet">

    <div class="kop">{{-- KOP: disalin ke setiap lembar --}}
    {{-- Header --}}
    <div class="head">
        <div class="head-left">
            <img class="logo" src="{{ asset($penjualan->outlet?->logo ?: 'img/logo.png') }}" alt="{{ $outletName }}" onerror="this.onerror=null; this.src='{{ asset('img/logo.png') }}';">
        </div>
        <div class="head-right">
            <div class="doc-title">NOTA/INVOICE</div>
            <div class="nomor">
                <div class="lbl">Nomor :</div>
                <div class="val">{{ $invoiceNumber ?? $penjualan->code }}</div>
            </div>
        </div>
    </div>

    <div class="head-sub">
        <div class="outlet-info">
            <div>{{ $outletName }}</div>
            @if ($penjualan->outlet?->alamat)<div class="small">{{ $penjualan->outlet->alamat }}</div>@endif
            @if ($penjualan->outlet?->desc)<div class="small">{{ $penjualan->outlet->desc }}</div>@endif
        </div>
        <table class="dates">
            <tr>
                <th>Tanggal Invoice</th>
            </tr>
            <tr>
                <td class="dark">{{ $printDates['invoice'] }}</td>
            </tr>
        </table>
    </div>

    {{-- Kepada Yth --}}
    <div class="to-bar">Kepada. Yth.</div>
    <div class="to-body">
        <div class="to-left">
            <div class="to-name">{{ $penjualan->customer?->name ?? 'Umum' }}</div>
            <div class="to-addr">
                @if ($penjualan->customer?->alamat){{ $penjualan->customer->alamat }}@endif
                @if ($penjualan->customer?->no_telp)
                    <div>Telp : {{ $penjualan->customer->no_telp }}</div>
                @endif
            </div>
        </div>
        <div class="ship">
            <div class="h">Tanggal Pengiriman</div>
            <div class="v">{{ $printDates['ship'] }}</div>
        </div>
    </div>
    </div>{{-- /.kop --}}

    {{-- Item --}}
    <table class="items">
        <thead>
            <tr>
                <th class="c-no">No</th>
                <th>Nama Barang</th>
                <th class="c-qty">Qty</th>
                <th class="c-sat">Satuan</th>
                <th class="c-price">Harga</th>
                <th class="c-total">Jumlah</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($items as $item)
                @php
                    $unitPrice = (float) $item->price;
                    $referencePrice = (float) ($item->harga_aktif ?? $item->base_price ?? $unitPrice);
                    $discountPerUnit = max(0, $referencePrice - $unitPrice);
                    $discountTotal = \App\Support\Qty::money($item->qty, $discountPerUnit);
                @endphp
                <tr>
                    <td class="c-no">{{ $loop->iteration }}</td>
                    <td>
                        {{ $item->product?->name ?? 'Produk' }}
                        @if ($discountTotal > 0)
                            <div class="disc-note">Diskon item @qty($item->qty) x {{ $money($discountPerUnit) }} = -{{ $money($discountTotal) }}</div>
                        @endif
                    </td>
                    <td class="c-qty">@qty($item->qty)</td>
                    <td class="c-sat">{{ $item->product?->satuan }}</td>
                    <td class="c-price">{{ $money($unitPrice) }}</td>
                    <td class="c-total">{{ $money($lineBase($item)) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    {{-- Note + Total + tanda tangan: satu blok, tidak dipecah antar halaman --}}
    <div class="closing">
    <div class="summary">
        <div class="note-col">
            <div class="note-bar">Note:</div>
            <div class="note-box"></div>
        </div>
        <div class="total-col">
            <table>
                @php $firstRow = true; @endphp
                @if ($promotionTotal > 0 || $voucherTotal > 0)
                    <tr class="first"><td>Subtotal</td><td class="v">@currency($subtotalBeforePromotion)</td></tr>
                    @php $firstRow = false; @endphp
                @endif
                @if ($promotionTotal > 0)
                    <tr><td>Diskon Rafaksi</td><td class="v">-@currency($promotionTotal)</td></tr>
                @endif
                @if ($voucherTotal > 0)
                    <tr><td>Voucher</td><td class="v">-@currency($voucherTotal)</td></tr>
                @endif
                <tr class="grand {{ $firstRow ? 'first' : '' }}"><td>Total Invoice (Rp)</td><td class="v">@currency($grandTotal)</td></tr>
            </table>
        </div>
    </div>

    {{-- Pembayaran & tanda tangan --}}
    <div class="foot">
        <div class="pay">
            <div class="t">Pembayaran Rekening hanya melalui Transfer ke:</div>
            <table class="bank">
                <tr><td class="k">Nama</td><td class="s">:</td><td>Koperasi Konsumen Harapan Baru Abadi</td></tr>
                <tr><td class="k">Bank</td><td class="s">:</td><td>BNI</td></tr>
                <tr><td class="k">No</td><td class="s">:</td><td>2033502736</td></tr>
            </table>
        </div>
        <div class="sign">
            <div class="place">Pacitan, &nbsp;{{ $printDates['sign'] }}</div>
            <div class="box">
                @if ($penjualan->outlet?->stempel_ttd)
                    <img class="stempel-ttd" src="{{ asset($penjualan->outlet->stempel_ttd) }}" alt="Stempel & TTD">
                @endif
            </div>{{-- stempel & TTD per outlet; kosong bila belum diupload (untuk stempel basah) --}}
            <div class="name">Hormat Kami</div>
        </div>
    </div>

    </div>{{-- /.closing --}}

</div>{{-- /.sheet --}}

    <div class="no-print">
        <a href="{{ route('outlet.show', $penjualan->outlet_id) }}">Kembali</a>
        <button type="button" class="primary" onclick="window.print(); return false;">Print Nota A4</button>
        <div class="papers">
            <a href="{{ route('penjualan.print', [$penjualan, 'paper' => '58']) }}">Kertas 58mm</a>
            <a href="{{ route('penjualan.print', [$penjualan, 'paper' => '80']) }}">Kertas 80mm</a>
            <a href="{{ route('penjualan.print', [$penjualan, 'paper' => 'faktur']) }}">Faktur</a>
            <a href="{{ route('penjualan.print', [$penjualan, 'paper' => 'a4']) }}" class="active">A4</a>
        </div>
        <div class="tips">
            <b>Supaya pas di kertas A4:</b><br>
            1. Di dialog print pilih printer biasa (inkjet/laser), ukuran kertas <b>A4</b>, orientasi <b>Portrait</b>.<br>
            2. Margins: <b>None</b> atau Default (hasilnya sama), Scale: <b>100%</b> (jangan "Fit to page").<br>
            3. Aktifkan <b>Background graphics</b> supaya warna biru tua &amp; abu-abu ikut tercetak, dan matikan <b>Headers and footers</b>.
        </div>
    </div>

    <script id="a4-paginate">
        // Bagi nota ke beberapa lembar A4. Setiap lembar memuat KOP penuh + judul kolom tabel; sisa item berlanjut di
        // lembar berikutnya; blok total / rekening / tanda tangan / stempel hanya di lembar TERAKHIR.
        // Tanpa JavaScript, nota tetap tercetak (satu tabel yang dipecah otomatis oleh browser, tanpa kop berulang).
        (function () {
            var MM = 96 / 25.4;
            var PAGE_H = (297 - 20 - 3) * MM; // tinggi A4 - margin @page 10mm atas+bawah - 3mm pengaman
            var sheet = document.querySelector('.sheet');
            if (!sheet) return;
            var kop = sheet.querySelector('.kop');
            var table = sheet.querySelector('table.items');
            var closing = sheet.querySelector('.closing');
            if (!kop || !table || !table.tHead || !table.tBodies[0] || !closing) return;

            var src = {
                kop: kop.cloneNode(true),
                thead: table.tHead.cloneNode(true),
                rows: Array.prototype.map.call(table.tBodies[0].rows, function (r) { return r.cloneNode(true); }),
                closing: closing.cloneNode(true)
            };

            function newPage() {
                var page = document.createElement('div');
                page.className = 'page';
                page.appendChild(src.kop.cloneNode(true));
                var t = document.createElement('table');
                t.className = 'items';
                t.appendChild(src.thead.cloneNode(true));
                var body = document.createElement('tbody');
                t.appendChild(body);
                page.appendChild(t);
                sheet.appendChild(page);
                return { page: page, body: body };
            }

            function build() {
                while (sheet.firstChild) sheet.removeChild(sheet.firstChild);
                var cur = newPage();
                src.rows.forEach(function (row) {
                    var r = row.cloneNode(true);
                    cur.body.appendChild(r);
                    if (cur.page.offsetHeight > PAGE_H && cur.body.rows.length > 1) {
                        cur.body.removeChild(r);
                        cur = newPage();
                        cur.body.appendChild(r);
                    }
                });
                // Blok penutup di lembar terakhir. Bila tidak muat, item terakhir ikut pindah bersamanya
                // supaya lembar terakhir tidak hanya berisi total tanpa satu pun baris tabel.
                var end = src.closing.cloneNode(true);
                cur.page.appendChild(end);
                if (cur.page.offsetHeight > PAGE_H && cur.body.rows.length > 1) {
                    var last = cur.body.rows[cur.body.rows.length - 1];
                    cur.page.removeChild(end);
                    cur.body.removeChild(last);
                    cur = newPage();
                    cur.body.appendChild(last);
                    cur.page.appendChild(end);
                }
            }

            build();
            // Logo/font bisa mengubah tinggi kop setelah dimuat -> susun ulang (hasilnya sama bila tidak berubah).
            window.addEventListener('load', build);
            window.addEventListener('beforeprint', build);
        })();
    </script>

    @if (request('auto'))
        <script>
            (function () {
                var printed = false;
                function doPrint() {
                    if (printed) return;
                    printed = true;
                    setTimeout(function () { window.print(); }, 150);
                }
                window.addEventListener('load', function () {
                    var pending = Array.prototype.filter.call(document.images, function (img) { return !img.complete; });
                    if (!pending.length) return doPrint();
                    var left = pending.length;
                    pending.forEach(function (img) {
                        var done = function () { if (--left <= 0) doPrint(); };
                        img.addEventListener('load', done);
                        img.addEventListener('error', done);
                    });
                    setTimeout(doPrint, 2000);
                });
                window.addEventListener('afterprint', function () { window.location.href = @json(route('outlet.show', $penjualan->outlet_id)); });
            })();
        </script>
    @endif
</body>

</html>