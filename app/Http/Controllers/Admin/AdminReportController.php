<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Loan;
use App\Models\LoanInstallment;
use App\Models\LoanPayment;
use App\Models\Saving;
use App\Services\LoanInterestCalculator;
use App\Support\AdminDateFilter;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use PDF;

class AdminReportController extends AdminController
{
    public function __construct()
    {
        $this->shareNotifications();
    }
    public function loans(Request $request)
    {
        $filter = new AdminDateFilter($request);
        $filters = $filter->values();
        $query = Loan::with('user')
            ->whereIn('status', ['active', 'completed'])
            ->whereNotNull('disbursed_at');
        $filter->apply($query, 'disbursed_at');
        $loans = $query->orderByDesc('disbursed_at')->get();
        [$labels, $data] = $this->timeline(
            $loans,
            fn ($loan) => $loan->disbursed_at,
            fn () => 1
        );
        $periodLabel = $this->periodLabel($filters);

        if ($request->get('export') == 'pdf') {
            $pdf = PDF::loadView('admin.reports.loans_pdf', compact('loans', 'periodLabel'));
            return $pdf->download('loans_report.pdf');
        } elseif ($request->get('export') == 'csv') {
            return $this->exportCsv($loans, ['id', 'user_id', 'amount', 'status', 'disbursed_at'], 'loans_report.csv');
        }

        return view('admin.reports.loans', compact('loans', 'filters', 'labels', 'data'));
    }

    public function repayments(Request $request)
    {
        $filter = new AdminDateFilter($request);
        $filters = $filter->values();
        $query = LoanPayment::with(['loan.user'])
            ->where('status', 'completed')
            ->whereHas('loan', fn ($loanQuery) => $loanQuery->whereIn('status', ['active', 'completed']));
        $filter->apply($query, 'loan_payments.confirmed_at', 'loan_payments.created_at');
        $repayments = $query->orderByRaw('COALESCE(loan_payments.confirmed_at, loan_payments.created_at) DESC')->get();
        $repayments->each(fn ($payment) => $payment->confirmed_at = $payment->confirmed_at ?? $payment->created_at);
        [$labels, $data] = $this->timeline(
            $repayments,
            fn ($payment) => $payment->confirmed_at ?? $payment->created_at,
            fn ($payment) => (float) $payment->amount
        );
        $periodLabel = $this->periodLabel($filters);

        if ($request->get('export') == 'pdf') {
            $pdf = PDF::loadView('admin.reports.repayments_pdf', compact('repayments', 'periodLabel'));
            return $pdf->download('repayments_report.pdf');
        } elseif ($request->get('export') == 'csv') {
            return $this->exportCsv($repayments, ['id', 'loan_id', 'amount', 'confirmed_at'], 'repayments_report.csv');
        }

        return view('admin.reports.repayments', compact('repayments', 'filters', 'labels', 'data'));
    }

    public function savings(Request $request)
    {
        $filter = new AdminDateFilter($request);
        $filters = $filter->values();
        $query = Saving::with('user')
            ->where('transaction_type', 'deposit')
            ->where('status', 'completed');
        $filter->apply($query, 'savings.confirmed_at', 'savings.created_at');
        $savings = $query->orderByRaw('COALESCE(savings.confirmed_at, savings.created_at) DESC')->get();
        $savings->each(fn ($saving) => $saving->confirmed_at = $saving->confirmed_at ?? $saving->created_at);
        [$labels, $data] = $this->timeline(
            $savings,
            fn ($saving) => $saving->confirmed_at ?? $saving->created_at,
            fn ($saving) => (float) $saving->amount
        );
        $periodLabel = $this->periodLabel($filters);

        if ($request->get('export') == 'pdf') {
            $pdf = PDF::loadView('admin.reports.savings_pdf', compact('savings', 'periodLabel'));
            return $pdf->download('savings_report.pdf');
        } elseif ($request->get('export') == 'csv') {
            return $this->exportCsv($savings, ['id', 'user_id', 'amount', 'confirmed_at'], 'savings_report.csv');
        }

        return view('admin.reports.savings', compact('savings', 'filters', 'labels', 'data'));
    }

    public function overdue(Request $request)
    {
        $filter = new AdminDateFilter($request);
        $filters = $filter->values();
        $query = LoanInstallment::with('loan.user')
            ->whereDate('due_date', '<', today())
            ->whereColumn('paid_amount', '<', 'amount')
            ->whereHas('loan', fn ($loanQuery) => $loanQuery->where('status', 'active'));
        $filter->apply($query, 'due_date');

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

        [$labels, $data] = $this->timeline(
            $overdueInstallments,
            fn ($installment) => $installment->due_date,
            fn ($installment) => (float) $installment->amount - (float) $installment->paid_amount
        );
        $periodLabel = $this->periodLabel($filters);

        if ($request->get('export') == 'pdf') {
            $pdf = PDF::loadView('admin.reports.overdue_pdf', compact('overdueMembers', 'periodLabel'));
            return $pdf->download('overdue_report.pdf');
        } elseif ($request->get('export') == 'csv') {
            return $this->exportCsv($overdueMembers, ['user_id', 'name', 'loans_count', 'total_balance'], 'overdue_report.csv');
        }

        return view('admin.reports.overdue', compact('overdueMembers', 'filters', 'labels', 'data'));
    }

    public function profit(Request $request)
    {
        $filter = new AdminDateFilter($request);
        $filters = $filter->values();
        $query = Loan::with('payments')
            ->where('status', 'completed');
        $filter->apply($query, 'loans.completed_at', "(SELECT MAX(COALESCE(loan_payments.confirmed_at, loan_payments.created_at)) FROM loan_payments WHERE loan_payments.loan_id = loans.id AND loan_payments.status = 'completed')");
        $loans = $query->get();
        $interestCalculator = app(LoanInterestCalculator::class);
        $profitByLoan = $loans->mapWithKeys(fn ($loan) => [
            $loan->id => $interestCalculator->realizedOnCompletedLoan($loan) / 100,
        ]);
        $totalProfit = $profitByLoan->sum();
        [$labels, $data] = $this->timeline(
            $loans,
            fn ($loan) => $loan->completed_at ?? $loan->payments->max('confirmed_at') ?? $loan->payments->max('created_at'),
            fn ($loan) => $profitByLoan[$loan->id] ?? 0
        );
        $periodLabel = $this->periodLabel($filters);

        if ($request->get('export') == 'pdf') {
            $pdf = PDF::loadView('admin.reports.profit_pdf', compact('totalProfit', 'periodLabel'));
            return $pdf->download('profit_report.pdf');
        } elseif ($request->get('export') == 'csv') {
            $dataCsv = [['Total Interest on Fully Repaid Loans', $totalProfit]];
            return $this->exportCsv($dataCsv, ['Description', 'Amount'], 'profit_report.csv');
        }

        return view('admin.reports.profit', compact('totalProfit', 'filters', 'labels', 'data'));
    }

    public function savingsWithdrawals(Request $request)
    {
        $filter = new AdminDateFilter($request);
        $filters = $filter->values();
        $query = Saving::with('user')
            ->where('transaction_type', 'withdrawal')
            ->where('status', 'completed');
        $filter->apply($query, 'savings.confirmed_at', 'savings.created_at');
        $withdrawals = $query->orderByRaw('COALESCE(savings.confirmed_at, savings.created_at) DESC')->get();
        [$labels, $data] = $this->timeline(
            $withdrawals,
            fn ($withdrawal) => $withdrawal->confirmed_at ?? $withdrawal->created_at,
            fn ($withdrawal) => abs((float) $withdrawal->amount)
        );
        $withdrawals->each(fn ($withdrawal) => $withdrawal->amount = abs((float) $withdrawal->amount));
        $withdrawals->each(fn ($withdrawal) => $withdrawal->confirmed_at = $withdrawal->confirmed_at ?? $withdrawal->created_at);
        $periodLabel = $this->periodLabel($filters);

        if ($request->get('export') == 'pdf') {
            $pdf = PDF::loadView('admin.reports.savings_withdrawals_pdf', compact('withdrawals', 'periodLabel'));
            return $pdf->download('savings_withdrawals_report.pdf');
        } elseif ($request->get('export') == 'csv') {
            return $this->exportCsv($withdrawals, ['id', 'user_id', 'amount', 'status', 'confirmed_at'], 'savings_withdrawals_report.csv');
        }

        return view('admin.reports.savings-withdrawals', compact('withdrawals', 'filters', 'labels', 'data'));
    }

    private function timeline(iterable $records, callable $date, callable $amount): array
    {
        $buckets = [];

        foreach ($records as $record) {
            $dateValue = $date($record);
            if (!$dateValue) {
                continue;
            }

            $dateValue = $dateValue instanceof Carbon ? $dateValue : Carbon::parse($dateValue);
            $key = $dateValue->format('Y-m');
            $buckets[$key] = ($buckets[$key] ?? 0) + $amount($record);
        }

        ksort($buckets);

        return [
            array_map(fn ($key) => Carbon::parse($key . '-01')->format('M Y'), array_keys($buckets)),
            array_values($buckets),
        ];
    }

    private function periodLabel(array $filters): string
    {
        $parts = [];
        if (!empty($filters['date_from']) || !empty($filters['date_to'])) {
            $parts[] = ($filters['date_from'] ?? 'Beginning') . ' to ' . ($filters['date_to'] ?? 'No end date');
        }
        if (!empty($filters['month'])) {
            $parts[] = Carbon::createFromDate(2000, (int) $filters['month'], 1)->format('F');
        }
        if (!empty($filters['year'])) {
            $parts[] = (string) $filters['year'];
        }

        return $parts ? implode(' · ', $parts) : 'All history';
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
