<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Draft/hold penjualan kasir. Belum punya nomor invoice, belum mengurangi stok.
 * Menjadi Penjualan hanya lewat CashierSaleService::checkoutDraft().
 */
class PenjualanDraft extends Model
{
    public const STATUS_DRAFT = 'draft';

    public const STATUS_PROCESSED = 'processed';

    protected $fillable = [
        'outlet_id',
        'customer_id',
        'created_by',
        'voucher_codes',
        'note',
        'status',
        'penjualan_id',
        'processed_by',
        'processed_at',
    ];

    protected $casts = [
        'voucher_codes' => 'array',
        'processed_at' => 'datetime',
    ];

    public function isDraft(): bool
    {
        return $this->status === self::STATUS_DRAFT;
    }

    public function scopeOpen($query)
    {
        return $query->where('status', self::STATUS_DRAFT);
    }

    public function items()
    {
        return $this->hasMany(PenjualanDraftItem::class);
    }

    public function outlet()
    {
        return $this->belongsTo(Outlet::class);
    }

    public function customer()
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function penjualan()
    {
        return $this->belongsTo(Penjualan::class);
    }
}
