<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Outlet extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'logo',
        'stempel_ttd',
        'name',
        'jenis_outlet',
        'alamat',
        'npwp',
        'slogan',
        'desc',
        'footer',
        'invoice_template',
        'invoice_date_offset',
        'invoice_reset',
        'invoice_seq_start',
        'kode_outlet',
        'print_date_format',
        'print_invoice_date_offset',
        'print_ship_date_offset',
    ];

    public function penjualan()
    {
        return $this->hasMany(Penjualan::class);
    }

    public function pembelian()
    {
        return $this->hasMany(Pembelian::class);
    }
}