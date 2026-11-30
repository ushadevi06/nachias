<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Swatch extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'swatches';

    protected $fillable = [
        'swatch_no',
        'season_code',
        'brand_id',
        'issued_by',
        'received_by',
        'issue_date',
        'expected_return_date',
        'remarks',
        'signature_file',
        'status',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'issue_date'           => 'date',
        'expected_return_date' => 'date',
    ];

    public function items()
    {
        return $this->hasMany(SwatchItem::class, 'swatch_id');
    }

    public function brand()
    {
        return $this->belongsTo(Brand::class, 'brand_id');
    }

    public function season()
    {
        return $this->belongsTo(SwatchSeason::class, 'season_code', 'season_code');
    }

    public function issuer()
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    public function receiver()
    {
        return $this->belongsTo(User::class, 'received_by');
    }
}
