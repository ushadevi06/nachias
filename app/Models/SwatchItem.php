<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class SwatchItem extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'swatch_items';

    protected $fillable = [
        'swatch_id',
        'art_no',
        'style_id',
        'mrp',
        'size_ratio_id',
        'sleeve',
        'material_name',
        'no_of_swatches',
        'no_of_sample_shirts',
        'fabric_stock',
        'fabric_consumption',
        'est_shirts',
        'variant_qtys',
        'files',
        'status',
    ];

    protected $casts = [
        'mrp' => 'decimal:2',
        'fabric_stock' => 'decimal:2',
        'fabric_consumption' => 'decimal:3',
        'variant_qtys' => 'array',
        'files' => 'array',
    ];

    public function swatch()
    {
        return $this->belongsTo(Swatch::class, 'swatch_id');
    }

    public function style()
    {
        return $this->belongsTo(Style::class, 'style_id');
    }

    public function sizeRatio()
    {
        return $this->belongsTo(SizeRatio::class, 'size_ratio_id');
    }
}
