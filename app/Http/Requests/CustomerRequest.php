<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CustomerRequest extends FormRequest
{
    public function authorize()
    {
        return true;
    }

    public function messages()
    {
        return ['kode_customer.regex' => 'Kode customer hanya boleh huruf, angka, dan tanda minus (-).'];
    }

    public function rules()
    {
        return [
            'name' => 'required',
            'username' => 'nullable',
            'alamat' => 'required',
            'no_telp' => 'required',
            'kode_customer' => ['nullable', 'string', 'max:20', 'regex:/^[A-Za-z0-9\-]+$/'],
            // 'email' => 'required|email',
            // 'password' => 'required|same:confirm-password',
        ];
    }
}