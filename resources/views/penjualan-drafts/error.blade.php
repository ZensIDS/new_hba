@extends('layouts.master')

@section('title', 'Draft Penjualan')

@section('container')
    <section class="content">
        <div class="row">
            <div class="col-md-8 col-md-offset-2">
                <div class="box box-danger">
                    <div class="box-header with-border">
                        <h3 class="box-title">Draft belum bisa diproses</h3>
                    </div>
                    <div class="box-body">
                        <div class="alert alert-danger" style="margin-bottom:12px">{{ $error }}</div>
                        <p class="text-muted">Stok belum berubah dan invoice belum dibuat. Perbaiki pesanan lewat <b>Edit Pesanan</b>, lalu pratinjau lagi.</p>

                        <table class="table table-bordered">
                            <thead><tr><th>Produk</th><th class="text-right">Qty</th></tr></thead>
                            <tbody>
                                @foreach ($draft->items as $item)
                                    <tr>
                                        <td>{{ $item->product?->name ?? 'Produk (sudah dihapus)' }}</td>
                                        <td class="text-right">@qty($item->qty) {{ $item->product?->satuan }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div class="box-footer">
                        <form method="POST" action="{{ route('penjualan-drafts.resume', $draft) }}" style="display:inline">
                            @csrf
                            <button type="submit" class="btn btn-primary">Edit Pesanan (kembali ke kasir)</button>
                        </form>
                        <a href="{{ route('outlet.show', $draft->outlet_id) }}" class="btn btn-default">Kembali ke Kasir</a>
                        <form method="POST" action="{{ route('penjualan-drafts.destroy', $draft) }}" style="display:inline" onsubmit="return confirm('Hapus draft ini? Stok tidak berubah.');">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-danger pull-right">Hapus Draft</button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </section>
@endsection
