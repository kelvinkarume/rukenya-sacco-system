<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Saving;
use App\Models\Loan;
use App\Models\LoanPayment;
use Carbon\Carbon;
use App\Services\LoanInterestCalculator;
use App\Support\AdminDateFilter;
use Illuminate\Http\Request;

class AdminDashboardController extends AdminController
{
    public function __construct()
    {
        $this->shareNotifications();
    }
    public function index(Request $request)
    {
        $filter = new AdminDateFilter($request);
        $filters = $filter->values();

        $membersQuery = User::where('role', 'member');
        $filter->apply($membersQuery, 'created_at');
        $totalMembers = $membersQuery->count();

        $savingsQuery = Saving::where('status', 'completed');
        $filter->apply($savingsQuery, 'savings.confirmed_at', 'savings.created_at');
        $totalSavings = $savingsQuery->sum('amount');

        $loansQuery = Loan::whereIn('status', ['active', 'completed'])
            ->whereNotNull('disbursed_at');
        $filter->apply($loansQuery, 'disbursed_at');
        $totalLoans = $loansQuery->sum('amount');

        $outstandingLoansQuery = Loan::where('status', 'active')
            ->whereNotNull('disbursed_at');
        $filter->apply($outstandingLoansQuery, 'disbursed_at');
        $outstandingLoans = $outstandingLoansQuery->sum('balance');

        $repaymentsQuery = LoanPayment::where('status', 'completed');
        $filter->apply($repaymentsQuery, 'loan_payments.confirmed_at', 'loan_payments.created_at');
        $totalRepayments = $repaymentsQuery->sum('amount');

        $completedLoansQuery = Loan::with('payments')->where('status', 'completed');
        $filter->apply($completedLoansQuery, 'loans.completed_at');
        $calculator = app(LoanInterestCalculator::class);
        $profit = $completedLoansQuery->get()
            ->sum(fn ($loan) => $calculator->realizedOnCompletedLoan($loan)) / 100;

        $newMembersQuery = User::where('role', 'member');
        $filter->apply($newMembersQuery, 'created_at');
        $newMembers = $newMembersQuery->count();

        $pendingLoansQuery = Loan::where('status', 'pending');
        $filter->apply($pendingLoansQuery, 'created_at');
        $pendingLoans = $pendingLoansQuery->count();

        $topSaversQuery = Saving::where('transaction_type', 'deposit')
            ->where('status', 'completed');
        $filter->apply($topSaversQuery, 'savings.confirmed_at', 'savings.created_at');
        $topSavers = $topSaversQuery->distinct()->count('user_id');

        $loanStatsQuery = Loan::query()
            ->selectRaw('status, COUNT(*) AS aggregate')
            ->groupBy('status');
        $filter->apply($loanStatsQuery, 'created_at');
        $loanStatusCounts = $loanStatsQuery->pluck('aggregate', 'status');
        $loanStats = [
            $loanStatusCounts['active'] ?? 0,
            $loanStatusCounts['pending'] ?? 0,
            $loanStatusCounts['approved'] ?? 0,
            $loanStatusCounts['rejected'] ?? 0,
            $loanStatusCounts['completed'] ?? 0,
        ];

        $financialData = [
            $totalSavings,
            $totalLoans,
            $totalRepayments,
            $profit
        ];

        $repaymentRecords = (clone $repaymentsQuery)->get(['amount', 'confirmed_at', 'created_at']);
        $repaymentBuckets = $repaymentRecords->groupBy(fn ($payment) =>
            ($payment->confirmed_at ?? $payment->created_at)->format('Y-m')
        )->map(fn ($payments) => $payments->sum('amount'))->sortKeys();
        $months = $repaymentBuckets->keys()
            ->map(fn ($month) => Carbon::parse($month . '-01')->format('M Y'))
            ->values()
            ->all();
        $monthlyRepayments = $repaymentBuckets->values()->all();

        return view('admin.dashboard', compact(
            'filters',
            'totalMembers',
            'totalSavings',
            'totalLoans',
            'outstandingLoans',
            'totalRepayments',
            'profit',
            'newMembers',
            'pendingLoans',
            'topSavers',
            'loanStats',
            'financialData',
            'monthlyRepayments',
            'months'
        ));
    }

}
