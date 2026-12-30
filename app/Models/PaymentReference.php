<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PaymentReference extends Model
{
    use HasFactory;

    protected $fillable = [
        'payment_id',
        'reference_type',
        'reference_id',
        'reference_no',
        'amount',
        'discount',
        'other_deduction',
        'credit_note_amount',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'discount' => 'decimal:2',
        'other_deduction' => 'decimal:2',
        'credit_note_amount' => 'decimal:2',
    ];

    public function payment()
    {
        return $this->belongsTo(Payment::class);
    }
}
