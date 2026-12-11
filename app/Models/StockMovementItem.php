<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class StockMovementItem extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'stock_movement_id',
        'warehouse_id',
        'from_store_type_id',
        'to_store_type_id',
        'from_store_location_id',
        'to_store_location_id',
        'brand_id',
        'style_id',
        'art_no',
        'finished_item_code',
        'sku',
        'barcode',
        'size',
        'sleeve_type',
        'color_id',
        'uom_id',
        'store_category_id',
        'fabric_type_id',
        'fit_id',
        'fabric_width_id',
        'price',
        'available_qty',
        'move_qty',
    ];

    protected $casts = [
        'price' => 'decimal:2',
        'available_qty' => 'decimal:2',
        'move_qty' => 'decimal:2',
    ];

    public function stockMovement()
    {
        return $this->belongsTo(StockMovement::class);
    }

    public function fromStoreLocation()
    {
        return $this->belongsTo(StoreLocation::class, 'from_store_location_id');
    }

    public function toStoreLocation()
    {
        return $this->belongsTo(StoreLocation::class, 'to_store_location_id');
    }

    public function fromStoreType()
    {
        return $this->belongsTo(StoreType::class, 'from_store_type_id');
    }

    public function toStoreType()
    {
        return $this->belongsTo(StoreType::class, 'to_store_type_id');
    }

    public function warehouse()
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function brand()
    {
        return $this->belongsTo(Brand::class);
    }

    public function style()
    {
        return $this->belongsTo(Style::class);
    }

    public function color()
    {
        return $this->belongsTo(Color::class);
    }

    public function uom()
    {
        return $this->belongsTo(Uom::class);
    }
}
