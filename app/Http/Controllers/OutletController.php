<?php

namespace App\Http\Controllers;

use App\Http\Requests\OutletRequest;
use App\Models\CashierSession;
use App\Models\Kas;
use App\Models\Outlet;
use App\Support\InvoiceNumber;
use App\Support\OutletAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class OutletController extends Controller
{
    public function getKas($outlet_id)
    {
        $kas = Kas::where('outlet_id', $outlet_id)->get();

        return response()->json($kas);
    }

    /** Preview nomor invoice + tanggal print untuk form pengaturan (memakai class generator yang sama). */
    public function invoicePreview(Request $request)
    {
        $errors = InvoiceNumber::validateTemplate($request->input('invoice_template'));
        $now = now();

        return response()->json([
            'valid' => empty($errors),
            'errors' => $errors,
            'preview' => empty($errors) ? InvoiceNumber::preview($request->only([
                'name', 'invoice_template', 'invoice_date_offset', 'kode_outlet', 'invoice_seq_start',
            ]), $now) : null,
            'date_invoice' => InvoiceNumber::formatPrintDate($now, $request->input('print_date_format'), (int) $request->input('print_invoice_date_offset', 0)),
            'date_ship' => InvoiceNumber::formatPrintDate($now, $request->input('print_date_format'), (int) $request->input('print_ship_date_offset', 0)),
        ]);
    }

    public function index()
    {
        return view('outlets.index', [
            'outlets' => Outlet::get(),
        ]);
    }

    public function create()
    {
        return view('outlets.create', []);
    }

    public function store(OutletRequest $request)
    {
        $data = $request->validated();
        $data['jenis_outlet'] = 'toko';

        // Handle file upload
        if ($request->hasFile('logo')) {
            // Get the uploaded file
            $file = $request->file('logo');

            // Generate a unique file name
            $fileName = time().'.'.$file->getClientOriginalExtension();

            // Store the file
            $file->storeAs('public/logos', $fileName);

            // Add the file path to the data array
            $data['logo'] = 'storage/logos/'.$fileName;
        }

        unset($data['stempel_ttd']);
        if ($request->hasFile('stempel_ttd')) {
            $file = $request->file('stempel_ttd');
            $fileName = time().'_stempel.'.$file->getClientOriginalExtension();
            $file->storeAs('public/stempel', $fileName);
            $data['stempel_ttd'] = 'storage/stempel/'.$fileName;
        }

        Outlet::create($data);

        return redirect(route('outlet.index'))->with('toast_success', 'Berhasil Menyimpan Data!');
    }

    public function show(Request $request, Outlet $outlet)
    {
        $request->merge(['outlet_id' => $outlet->id]);
        OutletAccess::id($request);

        return view('outlets.show', [
            'outlet' => $outlet,
        ]);
    }

    public function edit(Outlet $outlet)
    {
        return view('outlets.edit', [
            'outlet' => $outlet,
        ]);
    }

    public function update(OutletRequest $request, Outlet $outlet)
    {
        $data = $request->validated();
        $data['jenis_outlet'] = 'toko';
        if ($request->hasFile('logo')) {
            // Delete the old image file
            if ($outlet->logo) {
                Storage::delete(str_replace('storage', 'public', $outlet->logo));
            }
            // Store the new image file
            $file = $request->file('logo');
            $fileName = time().'.'.$file->getClientOriginalExtension();
            $file->storeAs('public/logos', $fileName);
            $data['logo'] = 'storage/logos/'.$fileName;
        }
        unset($data['stempel_ttd']); // nilai lama tidak ditimpa bila tidak upload baru
        if ($request->hasFile('stempel_ttd')) {
            if ($outlet->stempel_ttd) {
                Storage::delete(str_replace('storage', 'public', $outlet->stempel_ttd));
            }
            $file = $request->file('stempel_ttd');
            $fileName = time().'_stempel.'.$file->getClientOriginalExtension();
            $file->storeAs('public/stempel', $fileName);
            $data['stempel_ttd'] = 'storage/stempel/'.$fileName;
        }
        $oldStart = (int) $outlet->invoice_seq_start;
        $outlet->update($data);

        // "Mulai dari nomor" diubah -> langsung jadi nomor urut berikutnya di periode berjalan
        // (sebelumnya hanya berlaku untuk nota pertama outlet, sehingga perubahan diam-diam tidak berefek).
        if (isset($data['invoice_seq_start']) && (int) $data['invoice_seq_start'] !== $oldStart) {
            InvoiceNumber::setNextNumber($outlet->fresh(), (int) $data['invoice_seq_start']);
        }

        return redirect(route('outlet.index'))->with('toast_success', 'Berhasil Menyimpan Data!');
    }

    public function destroy(Outlet $outlet)
    {
        // Tahap 4C.0: outlet yang masih menyimpan stok tidak boleh dihapus (stok akan yatim).
        $stock = (int) \App\Models\OwnerStock::where('owner_id', $outlet->id)->sum('qty');
        if ($stock > 0) {
            return redirect(route('outlet.index'))->with(
                'toast_error',
                "Outlet \"{$outlet->name}\" masih memiliki stok sebanyak {$stock}. Kosongkan/pindahkan stok terlebih dahulu."
            );
        }

        // Delete the image file
        if ($outlet->logo) {
            Storage::delete(str_replace('storage', 'public', $outlet->logo));
        }

        if ($outlet->stempel_ttd) {
            Storage::delete(str_replace('storage', 'public', $outlet->stempel_ttd));
        }

        $outlet->delete();

        return redirect(route('outlet.index'))->with('toast_success', 'Berhasil Menghapus Data!');
    }
}