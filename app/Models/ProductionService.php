<?php


namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class ProductionService extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'service_name',
        'service_code',
        'operation_stage_id',
        'process_group_id',
        'store_category_id',
        'sequence',
        'status',
        'applies_to',
        'base_quantity_source',
        'cost',
        'timing',
        'pcs',
        'created_by',
        'updated_by',
    ];

    public function operationStage()
    {
        return $this->belongsTo(OperationStage::class, 'operation_stage_id');
    }

    public function processGroup()
    {
        return $this->belongsTo(ProcessGroup::class, 'process_group_id');
    }

    public function processGroups()
    {
        return $this->belongsToMany(ProcessGroup::class, 'production_service_process_group', 'production_service_id', 'process_group_id');
    }

    public function storeCategory()
    {
        return $this->belongsTo(StoreCategory::class, 'store_category_id');
    }
    public function scopeActive($query)
    {
        return $query->where('status', 'Active');
    }
}

