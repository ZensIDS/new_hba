<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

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
            // 'footer' => 'required',
        ];
    }

    public function messages()
    {
        return [
            'name.required' => 'Nama outlet wajib diisi.',
            'alamat.required' => 'Alamat outlet wajib diisi.',
            'stempel_ttd.image' => 'Stempel & TTD harus berupa gambar.',
            'stempel_ttd.max' => 'Ukuran Stempel & TTD maksimal 2 MB.',
        ];
    }
}