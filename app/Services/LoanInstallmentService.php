<?php

namespace App\Services;

use App\Models\Loan;
use App\Models\LoanInstallment;
use App\Models\LoanPayment;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use InvalidArgumentException;

class LoanInstallmentService
{
    public function createSchedule(Loan $loan, CarbonInterface $disbursedAt): void
    {
        if ($loan->installments()->exists()) {
            $loan->due_date = $loan->installments()
                ->whereColumn('paid_amount', '<', 'amount')
                ->orderBy('installment_number')
                ->value('due_date');
            $loan->save();

            return;
        }

        $termMonths = (int) $loan->term_months;
        $totalCents = (int) round((float) $loan->balance * 100);
        if ($termMonths < 1 || $totalCents < $termMonths * 100) {
            throw new InvalidArgumentException('Loan terms cannot produce at least KES 1 per installment.');
        }

        $firstDueDate = Carbon::instance($disbursedAt)->startOfMonth()->day(25);
        if ($firstDueDate->lessThanOrEqualTo($disbursedAt)) {
            $firstDueDate->addMonthNoOverflow();
        }

        $baseInstallmentCents = intdiv($totalCents, $termMonths);
        $remainderCents = $totalCents % $termMonths;

        for ($number = 1; $number <= $termMonths; $number++) {
            $installmentCents = $baseInstallmentCents + ($number <= $remainderCents ? 1 : 0);

            LoanInstallment::create([
                'loan_id' => $loan->id,
                'installment_number' => $number,
                'due_date' => $firstDueDate->copy()->addMonthsNoOverflow($number - 1)->toDateString(),
                'amount' => $installmentCents / 100,
                'paid_amount' => 0,
                'status' => 'upcoming',
            ]);
        }

        $loan->due_date = $firstDueDate->toDateString();
        $loan->save();
    }

    public function allocatePayment(Loan $loan, LoanPayment $payment): int
    {
        if (!$loan->installments()->exists()) {
            return 0;
        }

        $remainingCents = (int) round((float) $payment->amount * 100);
        $installments = $loan->installments()
            ->whereColumn('paid_amount', '<', 'amount')
            ->orderBy('installment_number')
            ->lockForUpdate()
            ->get();

        foreach ($installments as $installment) {
            if ($remainingCents === 0) {
                break;
            }

            $amountCents = (int) round((float) $installment->amount * 100);
            $paidCents = (int) round((float) $installment->paid_amount * 100);
            $appliedCents = min($remainingCents, $amountCents - $paidCents);
            $newPaidCents = $paidCents + $appliedCents;
            $fullyPaid = $newPaidCents >= $amountCents;

            $installment->update([
                'paid_amount' => $newPaidCents / 100,
                'status' => $fullyPaid ? 'paid' : 'partial',
                'paid_at' => $fullyPaid ? now() : null,
            ]);

            $remainingCents -= $appliedCents;
        }

        $loan->due_date = $loan->installments()
            ->whereColumn('paid_amount', '<', 'amount')
            ->orderBy('installment_number')
            ->value('due_date');

        return $remainingCents;
    }
}
