<?php

namespace App\Services;

use App\Models\Loan;

class LoanInterestCalculator
{
    public function realizedOnCompletedLoan(Loan $loan): int
    {
        $principalCents = (int) round((float) $loan->amount * 100);
        $paymentsCents = (int) round((float) $loan->payments->sum('amount') * 100);
        $contractInterestCents = intdiv($principalCents * 12 + 5000, 10000) * 100;

        return min(
            max($paymentsCents - $principalCents, 0),
            $contractInterestCents
        );
    }
}
