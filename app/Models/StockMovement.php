<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class StockMovement extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'movement_no',
        'movement_date',
        'movement_type',
        'warehouse_id',
        'brand_id',
        'from_store_type_id',
        'to_store_type_id',
        'target_location_mode',
        'to_store_location_id',
        'out_stock_entry_id',
        'in_stock_entry_id',
        'total_qty',
        'total_skus',
        'status',
        'remarks',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'movement_date' => 'date',
        'total_qty' => 'decimal:2',
    ];

    public function items()
    {
        return $this->hasMany(StockMovementItem::class);
    }

    public function warehouse()
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function brand()
    {
        return $this->belongsTo(Brand::class);
    }

    public function fromStoreType()
    {
        return $this->belongsTo(StoreType::class, 'from_store_type_id');
    }

    public function toStoreType()
    {
        return $this->belongsTo(StoreType::class, 'to_store_type_id');
    }

    public function toStoreLocation()
    {
        return $this->belongsTo(StoreLocation::class, 'to_store_location_id');
    }

    public function outStockEntry()
    {
        return $this->belongsTo(StockEntry::class, 'out_stock_entry_id');
    }

    public function inStockEntry()
    {
        return $this->belongsTo(StockEntry::class, 'in_stock_entry_id');
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
