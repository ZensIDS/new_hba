@php
    use App\Support\InvoiceNumber;

    $o = $outlet ?? null;
    $val = fn ($key, $default) => old($key, $o?->{$key} ?? $default);
    $offsets = [-1 => '-1 hari', 0 => 'Sama (tanpa geser)', 1 => '+1 hari'];
@endphp

<div class="box box-info" id="invoiceSettings" data-preview-url="{{ route('outlet.invoice-preview') }}">
    <div class="box-header with-border"><h3 class="box-title">Aturan Nomor Invoice</h3></div>
    <div class="box-body">
        <div class="alert alert-warning" style="margin-bottom:12px">
            Perubahan template / reset hanya berlaku untuk nota <b>baru</b>. Nota lama tidak berubah.
            Nomor urut dihitung <b>per outlet</b> (tidak per customer) dan <b>kembali ke 1</b> sesuai pilihan "Reset nomor urut".
            Pilih <b>Tidak pernah</b> bila nomor harus terus lanjut tanpa kembali ke 001.
        </div>

        <div class="form-group">
            <label for="invoice_template">Template Nomor</label>
            <input type="text" class="form-control" id="invoice_template" name="invoice_template" maxlength="100"
                value="{{ $val('invoice_template', InvoiceNumber::DEFAULT_TEMPLATE) }}">
            <div style="margin-top:6px">
                @foreach (InvoiceNumber::TOKENS as $token => $desc)
                    <button type="button" class="btn btn-xs btn-default inv-token" data-token="{{ $token === 'URUT' ? '{URUT:3}' : '{'.$token.'}' }}" title="{{ $desc }}">
                        {{ $token === 'URUT' ? '{URUT:3}' : '{'.$token.'}' }}
                    </button>
                @endforeach
            </div>
            <small class="text-muted">Teks manual boleh huruf, angka, spasi, dan / - . _ &nbsp;|&nbsp; Wajib ada satu {URUT}. Klik token untuk menyisipkan di posisi kursor.</small>
            @error('invoice_template') <div class="invalid-feedback text-danger">{{ $message }}</div> @enderror
        </div>

        <div class="row">
            <div class="col-md-3 form-group">
                <label for="invoice_date_offset">Geser tanggal nomor</label>
                <select class="form-control" id="invoice_date_offset" name="invoice_date_offset">
                    @foreach ($offsets as $v => $label)
                        <option value="{{ $v }}" @selected((int) $val('invoice_date_offset', 0) === $v)>{{ $label }}</option>
                    @endforeach
                </select>
                <small class="text-muted">Dipakai token {HARI} {BULAN} {BLN_ROMAWI} {TAHUN}.</small>
            </div>
            <div class="col-md-3 form-group">
                <label for="invoice_reset">Reset nomor urut</label>
                <select class="form-control" id="invoice_reset" name="invoice_reset">
                    @foreach (InvoiceNumber::RESETS as $v => $label)
                        <option value="{{ $v }}" @selected($val('invoice_reset', 'monthly') === $v)>{{ $label }}</option>
                    @endforeach
                </select>
                <small class="text-muted">Periode dihitung dari tanggal setelah digeser.</small>
            </div>
            <div class="col-md-3 form-group">
                <label for="invoice_seq_start">Mulai dari nomor</label>
                <input type="number" min="1" class="form-control" id="invoice_seq_start" name="invoice_seq_start"
                    value="{{ $val('invoice_seq_start', 1) }}">
                <small class="text-muted">Nomor urut <b>nota berikutnya</b> di periode berjalan. Isi mis. 87 untuk melanjutkan dari 86. Nota yang sudah dibuat tidak berubah.</small>
                @error('invoice_seq_start') <div class="invalid-feedback text-danger">{{ $message }}</div> @enderror
            </div>
            <div class="col-md-3 form-group">
                <label for="kode_outlet">Kode Outlet <small>(opsional)</small></label>
                <input type="text" class="form-control" id="kode_outlet" name="kode_outlet" maxlength="20"
                    value="{{ $val('kode_outlet', '') }}" placeholder="mis. LWS">
                <small class="text-muted">Untuk token {KODE_OUTLET}.</small>
                @error('kode_outlet') <div class="invalid-feedback text-danger">{{ $message }}</div> @enderror
            </div>
        </div>

        <div class="callout callout-info" style="margin-bottom:0">
            Contoh hasil: <b id="invPreview">-</b>
            <div id="invPreviewErr" class="text-danger" style="margin-top:4px"></div>
        </div>
    </div>
</div>

<div class="box box-info">
    <div class="box-header with-border"><h3 class="box-title">Tampilan Tanggal Print</h3></div>
    <div class="box-body">
        <div class="row">
            <div class="col-md-4 form-group">
                <label for="print_date_format">Format tanggal</label>
                <select class="form-control" id="print_date_format" name="print_date_format">
                    @foreach (InvoiceNumber::DATE_FORMATS as $v => $example)
                        <option value="{{ $v }}" @selected($val('print_date_format', 'd/m/Y') === $v)>{{ $example }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-4 form-group">
                <label for="print_invoice_date_offset">Geser Tanggal Invoice</label>
                <select class="form-control" id="print_invoice_date_offset" name="print_invoice_date_offset">
                    @foreach ($offsets as $v => $label)
                        <option value="{{ $v }}" @selected((int) $val('print_invoice_date_offset', 0) === $v)>{{ $label }}</option>
                    @endforeach
                </select>
                <small class="text-muted">Tanggal tanda tangan ikut aturan ini.</small>
            </div>
            <div class="col-md-4 form-group">
                <label for="print_ship_date_offset">Geser Tanggal Pengiriman</label>
                <select class="form-control" id="print_ship_date_offset" name="print_ship_date_offset">
                    @foreach ($offsets as $v => $label)
                        <option value="{{ $v }}" @selected((int) $val('print_ship_date_offset', 0) === $v)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
        </div>
        <div class="callout callout-info" style="margin-bottom:0">
            Tanggal Invoice: <b id="prevDateInv">-</b> &nbsp;|&nbsp; Tanggal Pengiriman: <b id="prevDateShip">-</b>
            <small class="text-muted">(contoh memakai tanggal hari ini; jam tidak dicetak)</small>
        </div>
    </div>
</div>

@section('page-script')
<script>
(function () {
    var root = document.getElementById('invoiceSettings');
    if (!root) return;
    var form = root.closest('form');
    var tpl = document.getElementById('invoice_template');
    var timer = null;

    function field(n) { return form.querySelector('[name="' + n + '"]'); }
    function val(n) { var f = field(n); return f ? f.value : ''; }

    function refresh() {
        var body = new URLSearchParams();
        ['name', 'invoice_template', 'invoice_date_offset', 'kode_outlet', 'invoice_seq_start',
         'print_date_format', 'print_invoice_date_offset', 'print_ship_date_offset'
        ].forEach(function (n) { body.append(n, val(n)); });
        body.append('_token', form.querySelector('[name="_token"]').value);

        fetch(root.dataset.previewUrl, {
            method: 'POST', body: body,
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
        }).then(function (r) { return r.json(); }).then(function (d) {
            document.getElementById('invPreview').textContent = d.valid ? d.preview : '-';
            document.getElementById('invPreviewErr').textContent = d.valid ? '' : d.errors.join(' ');
            document.getElementById('prevDateInv').textContent = d.date_invoice;
            document.getElementById('prevDateShip').textContent = d.date_ship;
        }).catch(function () {});
    }
    function schedule() { clearTimeout(timer); timer = setTimeout(refresh, 250); }

    form.querySelectorAll('#invoiceSettings input, #invoiceSettings select, #print_date_format, #print_invoice_date_offset, #print_ship_date_offset, [name="name"]')
        .forEach(function (el) { el.addEventListener('input', schedule); el.addEventListener('change', schedule); });

    root.querySelectorAll('.inv-token').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var t = btn.dataset.token, s = tpl.selectionStart, e = tpl.selectionEnd;
            if (s == null) { s = e = tpl.value.length; }
            tpl.value = tpl.value.slice(0, s) + t + tpl.value.slice(e);
            tpl.focus();
            tpl.selectionStart = tpl.selectionEnd = s + t.length;
            schedule();
        });
    });
    refresh();
})();
</script>
@endsection
