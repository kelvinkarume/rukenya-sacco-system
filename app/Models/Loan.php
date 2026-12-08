<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Loan extends Model
{
    protected $fillable = [
        'user_id',
        'amount',
        'balance',
        'type',
        'loan_type',
        'term_months',
        'monthly_installment',
        'status',
        'due_date',
        'disbursed_at',
        'completed_at',
        'disbursement_status',
        'disbursement_request_id',
        'disbursement_receipt_number',
    ];

    protected function casts(): array
    {
        return [
            'approved_at' => 'datetime',
            'disbursed_at' => 'datetime',
            'completed_at' => 'datetime',
            'due_date' => 'datetime',
        ];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
        
    }
      // ✅ ADD THIS RELATIONSHIP
    public function payments()
    {
        return $this->hasMany(LoanPayment::class)->where('status', 'completed');
    }

    public function installments()
    {
        return $this->hasMany(LoanInstallment::class)->orderBy('installment_number');
    }

}
