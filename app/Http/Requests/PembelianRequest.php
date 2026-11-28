<?php

namespace App\Http\Requests;

use App\Models\Product;
use App\Support\Qty;
use Illuminate\Foundation\Http\FormRequest;

class PembelianRequest extends FormRequest
{
    protected function prepareForValidation()
    {
        $this->merge([
            'total' => $this->cleanNumeric($this->total),
        ]);

        if ($this->has('product')) {
            $products = $this->product;
            foreach ($products as $key => $product) {
                // Qty boleh pecahan ("1,25" atau "1.25"): dinormalkan ke angka dengan titik desimal.
                if (isset($product['qty'])) {
                    $parsedQty = Qty::parse($product['qty']);
                    $products[$key]['qty'] = $parsedQty ?? $product['qty'];
                }
                if (isset($product['harga_beli'])) {
                    $products[$key]['harga_beli'] = $this->cleanNumeric($product['harga_beli']);
                }
                if (isset($product['subtotal'])) {
                    $products[$key]['subtotal'] = $this->cleanNumeric($product['subtotal']);
                }
            }
            $this->merge(['product' => $products]);
        }
    }

    private function cleanNumeric($value)
    {
        // Remove all non-digit characters (thousand separators: comma or dot)
        return preg_replace('/[^\d]/', '', $value);
    }

    public function authorize()
    {
        return true;
    }

    public function rules()
    {
        return array_merge($this->baseRules(), $this->qtyRules());
    }

    /**
     * Aturan qty per baris, tergantung produknya: produk non-desimal harus bulat,
     * produk desimal maksimal 3 angka di belakang koma.
     */
    private function qtyRules(): array
    {
        $rules = [];
        $products = (array) $this->input('product', []);
        $productIds = collect($products)->pluck('product_id')->filter()->unique()->all();
        $decimalMap = Product::whereIn('id', $productIds)->pluck('qty_desimal', 'id');

        foreach ($products as $key => $row) {
            $allowDecimal = (bool) ($decimalMap[$row['product_id'] ?? null] ?? false);
            $rules["product.{$key}.qty"] = ['required', 'numeric', 'min:0.001', Qty::rule($allowDecimal, 'Qty')];
        }

        return $rules;
    }

    private function baseRules(): array
    {
        return [
            // 'code' => 'required',
            // 'outlet_id' => 'required',
            'supplier_id' => 'required|exists:suppliers,id',
            // 'kas_id' => 'required',
            // 'qty' => 'required',
            // 'expired' => 'required',
            // 'harga_beli' => 'required',
            'subtotal' => 'nullable',
            'total' => 'nullable',
            'product' => 'required|array',
            'product.*.product_id' => 'required|exists:products,id',
            'product.*.qty' => 'required|numeric|min:0.001',
            'product.*.harga_beli' => 'required|min:0',
            'product.*.subtotal' => 'required|min:0',
            'product.*.serial_numbers' => 'nullable|string',
        ];
    }

    public function messages()
    {
        return [
            'code.required' => 'Kode pembelian wajib diisi.',

            'supplier_id.required' => 'Supplier wajib dipilih.',
            'supplier_id.exists' => 'Supplier yang dipilih tidak valid.',

            'product.required' => 'Produk wajib diisi.',
            'product.array' => 'Format produk tidak valid.',

            'product.*.product_id.required' => 'ID produk wajib diisi.',
            'product.*.product_id.exists' => 'Produk yang dipilih tidak valid.',

            'product.*.qty.required' => 'Jumlah produk wajib diisi.',
            'product.*.qty.numeric' => 'Jumlah produk harus berupa angka.',
            'product.*.qty.min' => 'Jumlah produk minimal 0,001.',

            'product.*.harga_beli.required' => 'Harga beli produk wajib diisi.',
            'product.*.harga_beli.min' => 'Harga beli tidak boleh kurang dari 0.',

            'product.*.subtotal.required' => 'Subtotal produk wajib diisi.',
            'product.*.subtotal.min' => 'Subtotal tidak boleh kurang dari 0.',

            'product.*.serial_numbers.string' => 'Nomor seri harus berupa teks.',
        ];
    }
}