<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Payment extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'payment_no',
        'payment_type',
        'customer_id',
        'supplier_id',
        'reference_type',
        'reference_id',
        'reference_no',
        'payment_mode',
        'amount',
        'discount',
        'other_deduction',
        'credit_note_amount',
        'payment_date',
        'status',
        'transaction_no',
        'bank_name',
        'cheque_no',
        'cheque_date',
        'attachment',
        'remarks',
        'created_by',
        'updated_by'
    ];

    protected $casts = [
        'payment_date' => 'date',
        'cheque_date' => 'date',
        'amount' => 'decimal:2',
        'discount' => 'decimal:2',
        'other_deduction' => 'decimal:2',
        'credit_note_amount' => 'decimal:2',
    ];

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function supplier()
    {
        return $this->belongsTo(Supplier::class);
    }

    public function purchaseInvoice()
    {
        return $this->belongsTo(PurchaseInvoice::class, 'reference_id');
    }

    public function debitNote()
    {
        return $this->belongsTo(DebitNote::class, 'reference_id');
    }

    public function references()
    {
        return $this->hasMany(PaymentReference::class, 'payment_id');
    }

    public function creditNotes()
    {
        return $this->hasMany(PaymentCreditNote::class, 'payment_id');
    }
}
