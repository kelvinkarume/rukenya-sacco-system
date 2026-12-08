<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Loan;
use App\Models\LoanInstallment;
use App\Models\LoanPayment;
use App\Models\Saving;
use Illuminate\Http\Request;
use PDF;

class AdminReportController extends AdminController
{
    public function __construct()
    {
        $this->shareNotifications();
    }
    public function loans(Request $request)
    {
        $month = $request->get('month', 'all');
        $query = Loan::whereIn('status', ['approved', 'active', 'completed']); // Include completed loans

        if ($month != 'all') {
            $query->whereMonth('created_at', $month)->whereYear('created_at', now()->year);
        }

        $loans = $query->get();

        // Chart data: loans per month (approved/active/completed)
        $chartData = Loan::whereIn('status', ['approved', 'active', 'completed'])
            ->whereYear('created_at', now()->year)
            ->get(['created_at'])
            ->countBy(fn ($loan) => $loan->created_at->month)
            ->toArray();

        $labels = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
        $data = [];
        for ($i = 1; $i <= 12; $i++) {
            $data[] = $chartData[$i] ?? 0;
        }

        if ($request->get('export') == 'pdf') {
            $pdf = PDF::loadView('admin.reports.loans_pdf', compact('loans', 'month'));
            return $pdf->download('loans_report.pdf');
        } elseif ($request->get('export') == 'csv') {
            return $this->exportCsv($loans, ['id', 'user_id', 'amount', 'status', 'created_at'], 'loans_report.csv');
        }

        return view('admin.reports.loans', compact('loans', 'month', 'labels', 'data'));
    }

    public function repayments(Request $request)
    {
        $month = $request->get('month', 'all');
        $query = LoanPayment::with('loan')
            ->where('status', 'completed')
            ->whereHas('loan', function ($q) {
            $q->whereIn('status', ['approved', 'active', 'completed']); // Include completed loans
        });

        if ($month != 'all') {
            $query->whereMonth('created_at', $month)->whereYear('created_at', now()->year);
        }

        $repayments = $query->get();

        // Chart data: repayments per month (only for approved/active/completed loans)
        $chartData = LoanPayment::with('loan')
            ->where('status', 'completed')
            ->whereHas('loan', function ($q) {
                $q->whereIn('status', ['approved', 'active', 'completed']);
            })
            ->whereYear('loan_payments.created_at', now()->year)
            ->get(['amount', 'created_at'])
            ->groupBy(fn ($payment) => $payment->created_at->month)
            ->map(fn ($payments) => $payments->sum('amount'))
            ->toArray();

        $labels = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
        $data = [];
        for ($i = 1; $i <= 12; $i++) {
            $data[] = $chartData[$i] ?? 0;
        }

        if ($request->get('export') == 'pdf') {
            $pdf = PDF::loadView('admin.reports.repayments_pdf', compact('repayments', 'month'));
            return $pdf->download('repayments_report.pdf');
        } elseif ($request->get('export') == 'csv') {
            return $this->exportCsv($repayments, ['id', 'loan_id', 'amount', 'created_at'], 'repayments_report.csv');
        }

        return view('admin.reports.repayments', compact('repayments', 'month', 'labels', 'data'));
    }

    public function savings(Request $request)
    {
        $month = $request->get('month', 'all');
        $query = Saving::whereIn('status', ['completed', 'approved']);

        if ($month != 'all') {
            $query->whereMonth('created_at', $month)->whereYear('created_at', now()->year);
        }

        $savings = $query->get();

        // Chart data: savings per month
        $chartData = Saving::whereIn('status', ['completed', 'approved'])
            ->whereYear('created_at', now()->year)
            ->get(['amount', 'created_at'])
            ->groupBy(fn ($saving) => $saving->created_at->month)
            ->map(fn ($savings) => $savings->sum('amount'))
            ->toArray();

        $labels = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
        $data = [];
        for ($i = 1; $i <= 12; $i++) {
            $data[] = $chartData[$i] ?? 0;
        }

        if ($request->get('export') == 'pdf') {
            $pdf = PDF::loadView('admin.reports.savings_pdf', compact('savings', 'month'));
            return $pdf->download('savings_report.pdf');
        } elseif ($request->get('export') == 'csv') {
            return $this->exportCsv($savings, ['id', 'user_id', 'amount', 'created_at'], 'savings_report.csv');
        }

        return view('admin.reports.savings', compact('savings', 'month', 'labels', 'data'));
    }

    public function overdue(Request $request)
    {
        $month = $request->get('month', 'all');
        $query = LoanInstallment::with('loan.user')
            ->whereDate('due_date', '<', today())
            ->whereColumn('paid_amount', '<', 'amount')
            ->whereHas('loan', fn ($loanQuery) => $loanQuery->where('status', 'active'));

        if ($month != 'all') {
            $query->whereMonth('due_date', $month)->whereYear('due_date', now()->year);
        }

        $overdueInstallments = $query->get();
        $overdueMembers = $overdueInstallments
            ->groupBy(fn ($installment) => $installment->loan->user_id)
            ->map(function ($installments) {
                $loan = $installments->first()->loan;

                return [
                    'user_id' => $loan->user_id,
                    'name' => $loan->user->name,
                    'loans_count' => $installments->pluck('loan_id')->unique()->count(),
                    'total_balance' => $installments->sum(fn ($installment) =>
                        (float) $installment->amount - (float) $installment->paid_amount
                    ),
                ];
            })
            ->values();

        $chartData = LoanInstallment::whereDate('due_date', '<', today())
            ->whereColumn('paid_amount', '<', 'amount')
            ->whereHas('loan', fn ($loanQuery) => $loanQuery->where('status', 'active'))
            ->whereYear('due_date', now()->year)
            ->get(['due_date', 'amount', 'paid_amount'])
            ->groupBy(fn ($installment) => $installment->due_date->month)
            ->map(fn ($installments) => $installments->sum(fn ($installment) =>
                (float) $installment->amount - (float) $installment->paid_amount
            ))
            ->toArray();

        $labels = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
        $data = [];
        for ($i = 1; $i <= 12; $i++) {
            $data[] = $chartData[$i] ?? 0;
        }

        if ($request->get('export') == 'pdf') {
            $pdf = PDF::loadView('admin.reports.overdue_pdf', compact('overdueMembers', 'month'));
            return $pdf->download('overdue_report.pdf');
        } elseif ($request->get('export') == 'csv') {
            return $this->exportCsv($overdueMembers, ['user_id', 'name', 'loans_count', 'total_balance'], 'overdue_report.csv');
        }

        return view('admin.reports.overdue', compact('overdueMembers', 'month', 'labels', 'data'));
    }

    public function profit(Request $request)
    {
        $month = $request->get('month', 'all');

        // Get loans with their payments
        $loansQuery = Loan::with('payments')->whereIn('status', ['approved', 'active', 'completed']);

        if ($month != 'all') {
            $loansQuery->whereMonth('created_at', $month)->whereYear('created_at', now()->year);
        }

        $loans = $loansQuery->get();

        // Calculate profit: total payments received - total principal lent
        $totalProfit = 0;
        $monthlyProfits = [];

        foreach ($loans as $loan) {
            $totalPaid = $loan->payments->sum('amount');
            $principal = $loan->amount;
            $profit = $totalPaid - $principal;

            // Only count profit if loan has been paid (avoid negative profit for new loans)
            if ($totalPaid > 0) {
                $totalProfit += max(0, $profit); // Ensure no negative profit

                $monthKey = $loan->created_at->format('n'); // 1-12
                if (!isset($monthlyProfits[$monthKey])) {
                    $monthlyProfits[$monthKey] = 0;
                }
                $monthlyProfits[$monthKey] += max(0, $profit);
            }
        }

        // Chart data: profit per month
        $labels = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
        $data = [];
        for ($i = 1; $i <= 12; $i++) {
            $data[] = $monthlyProfits[$i] ?? 0;
        }

        if ($request->get('export') == 'pdf') {
            $pdf = PDF::loadView('admin.reports.profit_pdf', compact('totalProfit', 'month'));
            return $pdf->download('profit_report.pdf');
        } elseif ($request->get('export') == 'csv') {
            $dataCsv = [['Total Profit', $totalProfit]];
            return $this->exportCsv($dataCsv, ['Description', 'Amount'], 'profit_report.csv');
        }

        return view('admin.reports.profit', compact('totalProfit', 'month', 'labels', 'data'));
    }

    public function savingsWithdrawals(Request $request)
    {
        $month = $request->get('month', 'all');
        $query = \App\Models\Saving::where('transaction_type', 'withdrawal')
            ->where('status', 'completed');

        if ($month != 'all') {
            $query->whereMonth('created_at', $month)->whereYear('created_at', now()->year);
        }

        $withdrawals = $query->with('user')->get();

        // Chart data: withdrawals per month (only approved)
        $chartData = \App\Models\Saving::where('transaction_type', 'withdrawal')
            ->where('status', 'completed')
            ->whereYear('created_at', now()->year)
            ->get(['created_at'])
            ->countBy(fn ($withdrawal) => $withdrawal->created_at->month)
            ->toArray();

        $labels = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
        $data = [];
        for ($i = 1; $i <= 12; $i++) {
            $data[] = $chartData[$i] ?? 0;
        }

        if ($request->get('export') == 'pdf') {
            $pdf = PDF::loadView('admin.reports.savings_withdrawals_pdf', compact('withdrawals', 'month'));
            return $pdf->download('savings_withdrawals_report.pdf');
        } elseif ($request->get('export') == 'csv') {
            return $this->exportCsv($withdrawals, ['id', 'user_id', 'amount', 'status', 'created_at'], 'savings_withdrawals_report.csv');
        }

        return view('admin.reports.savings-withdrawals', compact('withdrawals', 'month', 'labels', 'data'));
    }

    private function exportCsv($data, $headers, $filename)
    {
        $handle = fopen('php://temp', 'w+');
        fputcsv($handle, $headers);
        foreach ($data as $row) {
            $csvRow = [];
            foreach ($headers as $header) {
                $csvRow[] = is_array($row) ? ($row[$header] ?? '') : ($row->{$header} ?? '');
            }
            fputcsv($handle, $csvRow);
        }
        rewind($handle);
        $csv = stream_get_contents($handle);
        fclose($handle);
        return response($csv)->header('Content-Type', 'text/csv')->header('Content-Disposition', 'attachment; filename="' . $filename . '"');
    }
}
