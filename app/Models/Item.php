<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Item extends Model
{
    use HasFactory;

    protected $fillable = [
        'item_name',
        'item_code',
        'opening_stock',
        'purchase_price',
        'sales_price',
        'description',
        'status',
    ];

    public function mainStock()
    {
        return $this->hasOne(MainStock::class, 'item_id');
    }

    public function staffStocks()
    {
        return $this->hasMany(StaffStock::class, 'item_id');
    }

    public function stockTransactions()
    {
        return $this->hasMany(StockTransaction::class, 'item_id');
    }

    public function stockTransfers()
    {
        return $this->hasMany(StockTransfer::class, 'item_id');
    }

    public function serviceItems()
    {
        return $this->hasMany(ServiceItem::class, 'item_id');
    }

    public function getMainStockQtyAttribute()
    {
        return $this->mainStock ? $this->mainStock->quantity : 0;
    }

    /**
     * Determine whether this item has any active transactions
     * (stock purchases/transfers/adjustments, stock transfers, service usage, or active staff stock).
     */
    public function hasActiveTransactions(): bool
    {
        return $this->stockTransfers()->exists()
            || $this->serviceItems()->exists()
            || $this->stockTransactions()->where('transaction_type', '!=', 'opening')->exists()
            || $this->staffStocks()->where('quantity', '>', 0)->exists();
    }
}
