<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class SwatchSeason extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'swatch_seasons';

    protected $fillable = [
        'season_code',
        'name',
        'status',
        'created_by',
        'updated_by'
    ];

    public function scopeActive($query)
    {
        return $query->where('status', 'Active');
    }
}
