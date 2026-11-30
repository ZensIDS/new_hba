<?php

namespace App\Http\Requests;

use App\Models\Product;
use App\Support\IndonesianNumber;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CampaignRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->canAccess('admin-gudang', 'owner');
    }

    public function rules(): array
    {
        return [
            'campaign_type' => ['required', Rule::in(['voucher', 'flash_sale', 'bundle'])],
            'name' => 'required|string|max:255',
            'code' => 'nullable|string|max:100',
            'code_auto' => 'nullable|boolean',
            'discount_type' => ['nullable', Rule::in(['percentage', 'nominal'])],
            'discount_value' => 'nullable|numeric|min:0',
            'max_discount_amount' => 'nullable|numeric|min:0',
            'max_qty' => 'nullable|numeric|min:0.001|max:999999999',
            'quota_qty' => 'nullable|numeric|min:0.001|max:999999999',
            'min_purchase' => 'nullable|numeric|min:0',
            'outlet_id' => 'nullable|integer|exists:outlets,id',
            'outlet_ids' => 'nullable|array',
            'outlet_ids.*' => 'integer|exists:outlets,id',
            'daterange' => 'nullable|string',
            'is_active' => 'nullable|boolean',
            'desc' => 'nullable|string',
            'products' => 'nullable|array',
            'products.*' => 'numeric|min:0.01',
            'bonuses' => 'nullable|array',
            'bonuses.*.name' => 'required|string|max:255',
            'bonuses.*.qty' => 'required|numeric|min:0.001|max:999999',
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'discount_value' => IndonesianNumber::parse($this->input('discount_value')),
            'max_discount_amount' => IndonesianNumber::parse($this->input('max_discount_amount')),
            'min_purchase' => IndonesianNumber::parse($this->input('min_purchase')),
            // Qty promo boleh pecahan (koma diterima).
            'max_qty' => $this->qtyInput('max_qty'),
            'quota_qty' => $this->qtyInput('quota_qty'),
        ]);
        if (is_array($this->input('bonuses'))) {
            $bonuses = $this->input('bonuses');
            foreach ($bonuses as $key => $bonus) {
                if (is_array($bonus) && array_key_exists('qty', $bonus)) {
                    $bonuses[$key]['qty'] = \App\Support\Qty::parse($bonus['qty']) ?? $bonus['qty'];
                }
            }
            $this->merge(['bonuses' => $bonuses]);
        }
    }

    private function qtyInput(string $key)
    {
        $value = $this->input($key);

        return ($value === null || $value === '') ? null : (\App\Support\Qty::parse($value) ?? $value);
    }

    protected function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $type = $this->input('campaign_type');
            $products = $this->input('products', []);
            $productIds = is_array($products) ? array_map('intval', array_keys($products)) : [];

            if (in_array($type, ['flash_sale', 'bundle'], true) && count($productIds) === 0) {
                $validator->errors()->add('products', 'Pilih minimal satu produk.');
            }

            if (in_array($type, ['voucher', 'flash_sale'], true)
                && (! $this->filled('discount_type') || ! $this->filled('discount_value'))) {
                $validator->errors()->add('discount_value', 'Isi tipe dan nilai potongan.');
            }

            // Voucher: kuota = jumlah kode, harus bilangan bulat.
            if ($type === 'voucher' && $this->filled('quota_qty') && ! \App\Support\Qty::isWhole($this->input('quota_qty'))) {
                $validator->errors()->add('quota_qty', 'Jumlah kode voucher harus bilangan bulat.');
            }

            if ($type === 'voucher' && (int) $this->input('quota_qty', 1) > 500) {
                $validator->errors()->add('quota_qty', 'Jumlah kode voucher maksimal 500.');
            }

            if ($productIds && Product::whereIn('id', $productIds)->count() !== count(array_unique($productIds))) {
                $validator->errors()->add('products', 'Satu atau lebih produk tidak ditemukan.');
            }

            if (in_array($type, ['voucher', 'flash_sale'], true)
                && $this->input('discount_type') === 'percentage'
                && (float) $this->input('discount_value', 0) > 100) {
                $validator->errors()->add('discount_value', 'Nilai percentage maksimal 100%.');
            }

            if ($type === 'bundle'
                && (float) $this->input('discount_value', 0) <= 0
                && empty($this->input('bonuses', []))) {
                $validator->errors()->add('discount_value', 'Isi nilai potongan atau tambahkan minimal satu bonus.');
            }
        });
    }
}