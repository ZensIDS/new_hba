@extends('layouts.master')

@section('title', 'Detail Pembelian Langsung')

@section('container')
    <section class="content-header">
        <h1>Detail Pembelian Langsung
            @if($purchase->isDraft())<span class="label label-warning">Draft</span>@else<span class="label label-success">Masuk Stok</span>@endif
        </h1>
    </section>
    <section class="content">
        <div class="box box-primary">
            <div class="box-body">
                @if($purchase->isDraft())
                    <div class="alert alert-warning">
                        <i class="fa fa-clock-o"></i> <strong>Draft: stok toko BELUM bertambah.</strong>
                        Barang masih bisa diedit atau ditambah. Bila semua sudah benar, klik <strong>Simpan &amp; Tambah Stok</strong>.
                        @unless($canManage)
                            <br><small>Draft ini hanya bisa diedit/dikonfirmasi oleh pembuatnya ({{ $purchase->creator?->name ?? '-' }}) atau owner.</small>
                        @endunless
                    </div>
                @endif
                <dl class="dl-horizontal">
                    <dt>Kode</dt>
                    <dd>{{ $purchase->code }}</dd>
                    <dt>Status</dt>
                    <dd>{{ $purchase->isDraft() ? 'Draft (belum masuk stok)' : 'Masuk stok' }}</dd>
                    <dt>Outlet</dt>
                    <dd>{{ $purchase->outlet?->name }}</dd>
                    <dt>Supplier</dt>
                    <dd>{{ $purchase->supplier?->name }}</dd>
                    <dt>Tanggal</dt>
                    <dd>{{ optional($purchase->purchase_date)->format('Y-m-d') }}</dd>
                    <dt>No. Nota</dt>
                    <dd>{{ $purchase->invoice_number ?: '-' }}</dd>
                    <dt>Dibuat oleh</dt>
                    <dd>{{ $purchase->creator?->name ?? '-' }}, {{ optional($purchase->created_at)->format('d/m/Y H:i') }}</dd>
                    @if(! $purchase->isDraft())
                        <dt>Masuk stok</dt>
                        <dd>{{ optional($purchase->confirmed_at)->format('d/m/Y H:i') ?? '-' }}@if($purchase->confirmer) oleh {{ $purchase->confirmer->name }}@endif</dd>
                    @endif
                </dl>
                <table class="table table-bordered">
                    <thead>
                        <tr>
                            <th>Produk</th>
                            <th>Qty</th>
                            <th>HPP</th>
                            <th>Batch</th>
                            <th>Subtotal</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($purchase->items as $item)
                            <tr>
                                <td>{{ $item->product?->code }} — {{ $item->product?->name }}</td>
                                <td>@qty($item->qty)</td>
                                <td>@currency($item->harga_beli)</td>
                                <td>{{ $item->batch_number }}</td>
                                <td>@currency($item->subtotal)</td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr>
                            <th colspan="4" class="text-right">Subtotal</th>
                            <th>@currency($purchase->subtotal)</th>
                        </tr>
                    </tfoot>
                </table>
            </div>
            <div class="box-footer">
                <a class="btn btn-default" href="{{ route('outlet-purchases.index') }}">Kembali</a>
                @if($canManage)
                    <a class="btn btn-warning" href="{{ route('outlet-purchases.edit', $purchase) }}"><i class="fa fa-pencil"></i> Edit / Tambah Barang</a>
                    <form method="POST" action="{{ route('outlet-purchases.confirm', $purchase) }}" style="display:inline"
                          onsubmit="if (this.dataset.sent) { return false; } if (!confirm('Simpan dan tambahkan ke stok toko sekarang? Setelah ini tidak bisa diedit lagi.')) { return false; } this.dataset.sent = '1'; return true;">
                        @csrf
                        <button type="submit" class="btn btn-primary"><i class="fa fa-check"></i> Simpan &amp; Tambah Stok</button>
                    </form>
                    <form method="POST" action="{{ route('outlet-purchases.destroy', $purchase) }}" style="display:inline"
                          onsubmit="return confirm('Hapus draft ini? Stok tidak terpengaruh.');">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-danger pull-right"><i class="fa fa-trash"></i> Hapus Draft</button>
                    </form>
                @endif
            </div>
        </div>
    </section>
@endsection
