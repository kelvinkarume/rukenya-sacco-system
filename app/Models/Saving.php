<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Saving extends Model
{
    protected $fillable = [
        'user_id',
        'amount',
        'phone_number',
        'transaction_type',
        'status',
        'checkout_request_id', 
        'mpesa_receipt_number',
        'confirmed_at',
        'transaction_type',
        'description'

    ];

    protected function casts(): array
    {
        return [
            'confirmed_at' => 'datetime',
        ];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
