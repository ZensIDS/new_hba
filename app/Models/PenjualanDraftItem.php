<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PenjualanDraftItem extends Model
{
    protected $fillable = ['penjualan_draft_id', 'product_id', 'qty'];

    protected $casts = ['qty' => 'float'];

    public function draft()
    {
        return $this->belongsTo(PenjualanDraft::class, 'penjualan_draft_id');
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }
}
