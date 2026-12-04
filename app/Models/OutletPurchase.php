<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class OutletPurchase extends Model
{
    use SoftDeletes;

    /** Belum menambah stok; boleh diedit/ditambah barang/dihapus. */
    public const STATUS_DRAFT = 'draft';

    /** Sudah dikonfirmasi: stok toko & kartu stok sudah bertambah. */
    public const STATUS_RECEIVED = 'received';

    protected $fillable = [
        'code',
        'outlet_id',
        'supplier_id',
        'created_by',
        'purchase_date',
        'invoice_number',
        'subtotal',
        'paid_amount',
        'payment_method',
        'status',
        'confirmed_at',
        'confirmed_by',
        'notes',
    ];

    protected $casts = [
        'purchase_date' => 'date',
        'subtotal' => 'float',
        'paid_amount' => 'float',
        'confirmed_at' => 'datetime',
    ];

    public function isDraft(): bool
    {
        return $this->status === self::STATUS_DRAFT;
    }

    /** Hanya draft. */
    public function scopeDraft($query)
    {
        return $query->where('status', self::STATUS_DRAFT);
    }

    /**
     * Semua yang BUKAN draft (= yang sudah masuk stok). Dipakai laporan/kartu stok supaya draft
     * tidak pernah terhitung sebagai pembelian.
     */
    public function scopeNotDraft($query)
    {
        return $query->where('status', '!=', self::STATUS_DRAFT);
    }

    public function confirmer()
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    public function outlet()
    {
        return $this->belongsTo(Outlet::class);
    }

    public function supplier()
    {
        return $this->belongsTo(Supplier::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function items()
    {
        return $this->hasMany(OutletPurchaseItem::class);
    }
}
