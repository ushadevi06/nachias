<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class StoreLocation extends Model
{
    use SoftDeletes;

    protected $fillable = ['store_location', 'warehouse_id', 'status', 'created_by', 'updated_by'];

    public function warehouse()
    {
        return $this->belongsTo(Warehouse::class, 'warehouse_id');
    }

    public function scopeActive($query)
    {
        return $query->where('status', 'Active');
    }
}
