<?php

namespace App\Http\Requests;

use App\Support\InvoiceNumber;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class OutletRequest extends FormRequest
{
    public function authorize()
    {
        return true;
    }

    public function rules()
    {
        return [
            'logo' => 'nullable',
            'stempel_ttd' => 'nullable|image|mimes:png,jpg,jpeg,webp|max:2048',
            'name' => 'required',
            'alamat' => 'required',
            // 'npwp' => 'required',
            // 'slogan' => 'required',
            'desc' => 'nullable',
            'invoice_template' => ['required', 'string', 'max:100', function ($attribute, $value, $fail) {
                foreach (InvoiceNumber::validateTemplate($value) as $error) {
                    $fail($error);
                }
            }],
            'invoice_date_offset' => ['required', 'integer', Rule::in([-1, 0, 1])],
            'invoice_reset' => ['required', Rule::in(array_keys(InvoiceNumber::RESETS))],
            'invoice_seq_start' => ['required', 'integer', 'min:1', 'max:999999999'],
            'kode_outlet' => ['nullable', 'string', 'max:20', 'regex:/^[A-Za-z0-9\-]+$/'],
            'print_date_format' => ['required', Rule::in(array_keys(InvoiceNumber::DATE_FORMATS))],
            'print_invoice_date_offset' => ['required', 'integer', Rule::in([-1, 0, 1])],
            'print_ship_date_offset' => ['required', 'integer', Rule::in([-1, 0, 1])],
            // 'footer' => 'required',
        ];
    }

    public function messages()
    {
        return [
            'name.required' => 'Nama outlet wajib diisi.',
            'alamat.required' => 'Alamat outlet wajib diisi.',
            'invoice_template.required' => 'Template nomor invoice wajib diisi.',
            'invoice_seq_start.min' => 'Mulai dari nomor minimal 1.',
            'kode_outlet.regex' => 'Kode outlet hanya boleh huruf, angka, dan tanda minus.',
            'stempel_ttd.image' => 'Stempel & TTD harus berupa gambar.',
            'stempel_ttd.max' => 'Ukuran Stempel & TTD maksimal 2 MB.',
        ];
    }
}