<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Loan;
use App\Models\LoanInstallment;
use App\Models\LoanPayment;
use App\Services\LoanInterestCalculator;
use App\Support\AdminDateFilter;
use Illuminate\Http\Request;

class AdminPaymentController extends AdminController
{
    public function __construct()
    {
        $this->shareNotifications();
    }
    // 1. ALL PAYMENTS
    public function index(Request $request)
{
    $filter = new AdminDateFilter($request);
    $filter->values();
    $query = LoanPayment::with(['user', 'loan'])
        ->whereHas('loan');
    $filter->apply($query, 'loan_payments.confirmed_at', 'loan_payments.created_at');
    $totalPaid = (clone $query)->where('status', 'completed')->sum('amount');
    $payments = $query->orderByRaw('COALESCE(loan_payments.confirmed_at, loan_payments.created_at) DESC')
        ->paginate(50)
        ->withQueryString();

    return view('admin.payments.index', compact('payments', 'totalPaid'));
}

    // 2. OUTSTANDING LOANS
   public function overdue(Request $request)
{
    $filter = new AdminDateFilter($request);
    $filter->values();
    $query = LoanInstallment::with('loan.user')
        ->whereDate('due_date', '<', today())
        ->whereColumn('paid_amount', '<', 'amount')
        ->whereHas('loan', fn ($loanQuery) => $loanQuery->where('status', 'active'));
    $filter->apply($query, 'due_date');
    $overdueInstallments = $query->get();

    $members = $overdueInstallments
        ->groupBy(fn ($installment) => $installment->loan->user_id)
        ->map(function ($installments) {
            $loan = $installments->first()->loan;
            $installmentDetails = $installments
                ->sortBy('due_date')
                ->map(function ($installment) {
                    $amountCents = (int) round((float) $installment->amount * 100);
                    $paidCents = (int) round((float) $installment->paid_amount * 100);

                    return [
                        'loan_id' => $installment->loan_id,
                        'number' => $installment->installment_number,
                        'due_date' => $installment->due_date,
                        'amount' => $amountCents / 100,
                        'paid_amount' => $paidCents / 100,
                        'balance' => max($amountCents - $paidCents, 0) / 100,
                    ];
                })
                ->values();
            $balanceCents = $installmentDetails->sum(
                fn ($installment) => (int) round($installment['balance'] * 100)
            );

            return [
                'user_id' => $loan->user_id,
                'name' => $loan->user?->name ?? 'Unknown member',
                'loans_count' => $installments->pluck('loan_id')->unique()->count(),
                'installments_count' => $installmentDetails->count(),
                'oldest_due_date' => $installmentDetails->first()['due_date'],
                'overdue_installments' => $installmentDetails,
                'total_balance' => $balanceCents / 100,
            ];
        })
        ->sortByDesc('total_balance')
        ->values();
    $totalOverdueCents = $members->sum(
        fn ($member) => (int) round($member['total_balance'] * 100)
    );
    $totalOverdue = $totalOverdueCents / 100;

    return view('admin.payments.overdue', compact('members', 'totalOverdue'));
}

    // 3. TOTAL PROFIT (INTEREST ONLY)
    public function profit(Request $request)
{
    $filter = new AdminDateFilter($request);
    $filter->values();
    $query = Loan::with('payments')
        ->where('status', 'completed');
    $filter->apply($query, 'loans.completed_at', "(SELECT MAX(COALESCE(loan_payments.confirmed_at, loan_payments.created_at)) FROM loan_payments WHERE loan_payments.loan_id = loans.id AND loan_payments.status = 'completed')");
    $loans = $query->get();
    $calculator = app(LoanInterestCalculator::class);
    $profit = $loans->sum(fn ($loan) => $calculator->realizedOnCompletedLoan($loan)) / 100;

    return view('admin.payments.profit', compact('profit'));
}
}