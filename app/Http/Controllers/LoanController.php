<?php

namespace App\Http\Controllers;

use App\Models\Loan;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use App\Models\LoanPayment;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use App\Services\MpesaService;
use InvalidArgumentException;
use Throwable;

class LoanController extends Controller
{
    public function __construct(private MpesaService $mpesaService)
    {
    }

    /**
     * MAIN LOANS PAGE
     */
    public function index()
    {
        $loans = Loan::where('user_id', auth()->id())
            ->with(['payments', 'installments'])
            ->latest()
            ->get();

        $total = Loan::where('user_id', auth()->id())
            ->where('status', 'active')
            ->sum('balance');

        return view('loans', compact('loans', 'total'));
    }

    /**
     * LOAN HISTORY (FINTECH SAFE VERSION)
     */
    public function loanHistory(Request $request)
    {
        $filters = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'month' => ['nullable', 'integer', 'between:1,12'],
            'year' => ['nullable', 'integer', 'between:1900,' . (now()->year + 1)],
        ]);

        if (! empty($filters['from']) && ! empty($filters['to']) && $filters['to'] < $filters['from']) {
            throw ValidationException::withMessages([
                'to' => 'The end date must be on or after the start date.',
            ]);
        }

        $query = Loan::where('user_id', $request->user()->id);

        if (! empty($filters['from'])) {
            $query->whereDate('created_at', '>=', $filters['from']);
        }
        if (! empty($filters['to'])) {
            $query->whereDate('created_at', '<=', $filters['to']);
        }
        if (! empty($filters['month'])) {
            $query->whereMonth('created_at', $filters['month']);
        }
        if (! empty($filters['year'])) {
            $query->whereYear('created_at', $filters['year']);
        }

        $loans = (clone $query)->with('payments')->latest()->get();
        $allLoans = (clone $query)->with('payments')->get();

    $stats = [
        'approved' => $allLoans->where('status', 'approved')->count(),
        'rejected' => $allLoans->where('status', 'rejected')->count(),
        'pending'  => $allLoans->where('status', 'pending')->count(),
        'completed' => $allLoans->filter(function ($loan) {
            $paid = $loan->payments->sum('amount');
            $total = $loan->amount + ($loan->interest ?? ($loan->amount * 0.12));
            return $paid >= $total;
        })->count(),
    ];

        return view('history', compact('loans', 'stats', 'filters'));
    }

    /**
     * STORE LOAN
     */
    public function store(Request $request)
{
    $validated = $request->validate([
        'loan_type' => 'required|in:personal,business,emergency',
        'amount' => 'required|integer|min:1|max:8928571428',
        'term_months' => 'required|integer|min:1|max:120',
    ]);

    $principal = (int) $validated['amount'];
    $interest = intdiv($principal * 12 + 50, 100);
    $totalPayable = $principal + $interest;
    if ($totalPayable < $validated['term_months']) {
        return back()->withErrors([
            'term_months' => 'This loan amount and term would produce an installment below KES 1. Increase the amount or shorten the term.',
        ]);
    }

    $eligibleAmount = DB::transaction(function () use ($validated) {
    $user = auth()->user()->newQuery()->lockForUpdate()->findOrFail(auth()->id());

    /*
    |--------------------------------------------------------------------------
    | TOTAL SAVINGS
    |--------------------------------------------------------------------------
    */
    $totalSavings = $user->savings()->whereIn('status', ['completed', 'approved'])->sum('amount');

    /*
    |--------------------------------------------------------------------------
    | MAXIMUM LOAN LIMIT (3X SAVINGS)
    |--------------------------------------------------------------------------
    */
    $maxLoanLimit = $totalSavings * 3;

    /*
    |--------------------------------------------------------------------------
    | CURRENT ACTIVE/PENDING/APPROVED LOANS
    |--------------------------------------------------------------------------
    */
    $pendingLoans = Loan::where('user_id', $user->id)
        ->where('status', 'pending')
        ->sum('amount');
    $outstandingLoans = Loan::where('user_id', $user->id)
        ->whereIn('status', ['approved', 'active'])
        ->sum('balance');
    $currentLoans = (float) $pendingLoans + (float) $outstandingLoans;

    /*
    |--------------------------------------------------------------------------
    | NEW REQUESTED LOAN
    |--------------------------------------------------------------------------
    */
    $requestedAmount = (int) $validated['amount'];

    /*
    |--------------------------------------------------------------------------
    | TOTAL AFTER APPLYING
    |--------------------------------------------------------------------------
    */
    $newTotalLoans = $currentLoans + $requestedAmount;

    /*
    |--------------------------------------------------------------------------
    | REMAINING ELIGIBLE AMOUNT
    |--------------------------------------------------------------------------
    */
    $eligibleAmount = $maxLoanLimit - $currentLoans;

    /*
    |--------------------------------------------------------------------------
    | VALIDATION
    |--------------------------------------------------------------------------
    */
    if ($newTotalLoans > $maxLoanLimit) {

        // prevent negative
        $eligibleAmount = max($eligibleAmount, 0);

        return max($eligibleAmount, 0);
    }

    /*
    |--------------------------------------------------------------------------
    | LOAN CALCULATIONS
    |--------------------------------------------------------------------------
    */
    $amount = $requestedAmount;
    $interest = intdiv($amount * 12 + 50, 100);
    $totalPayable = $amount + $interest;

    $monthly = round($totalPayable / $validated['term_months'], 2);

    /*
    |--------------------------------------------------------------------------
    | STORE LOAN
    |--------------------------------------------------------------------------
    */
    Loan::create([
        'user_id' => $user->id,
        'type' => $validated['loan_type'],
        'loan_type' => $validated['loan_type'],
        'amount' => $amount,
        'balance' => $totalPayable,
        'term_months' => $validated['term_months'],
        'monthly_installment' => $monthly,
        'status' => 'pending',
    ]);

    return null;
    });

    if ($eligibleAmount !== null) {
        return back()->with(
            'error',
            'You are not eligible for that amount. Your maximum eligible loan is KES ' .
            number_format($eligibleAmount)
        );
    }

    return back()->with(
        'success',
        'Loan submitted successfully.'
    );
}
    /**
     * PAY LOAN
     */
    public function pay(Request $request, $id)
    {
        $validated = $request->validate([
            'amount' => 'required|integer|min:1|max:9999999999',
        ]);
        $attempt = DB::transaction(function () use ($id, $validated) {
            $loan = Loan::where('id', $id)
                ->where('user_id', auth()->id())
                ->lockForUpdate()
                ->firstOrFail();

            if ($loan->status !== 'active') {
                return ['error' => 'inactive'];
            }

            $balanceCents = (int) round((float) $loan->balance * 100);
            $pendingCents = (int) round((float) LoanPayment::where('loan_id', $loan->id)
                ->whereIn('status', ['pending', 'processing'])
                ->sum('amount') * 100);
            $amountCents = (int) $validated['amount'] * 100;
            if ($amountCents > $balanceCents - $pendingCents) {
                return ['error' => 'overpayment'];
            }

            $payment = LoanPayment::create([
                'loan_id' => $loan->id,
                'user_id' => auth()->id(),
                'amount' => $validated['amount'],
                'balance_after' => $loan->balance,
                'method' => 'mpesa',
                'status' => 'pending',
            ]);

            return ['payment' => $payment, 'phone' => auth()->user()->phone_number];
        });

        if (isset($attempt['error']) && $attempt['error'] === 'inactive') {
            return back()->with('error', 'Loan must be active to pay.');
        }
        if (isset($attempt['error']) && $attempt['error'] === 'overpayment') {
            return back()->with('error', 'The amount exceeds the available loan balance after pending payments.');
        }
        if (!$attempt['phone']) {
            $attempt['payment']->update(['status' => 'failed']);
            return back()->with('error', 'Add a valid M-Pesa phone number to your profile before making a repayment.');
        }

        try {
            $response = $this->mpesaService->stkPush(
                (int) $validated['amount'],
                $attempt['phone'],
                'Loan-' . $attempt['payment']->loan_id,
                'Loan repayment'
            );

            $responseCode = (string) ($response['ResponseCode'] ?? '');
            if ($responseCode !== '0') {
                $attempt['payment']->update([
                    'status' => $responseCode === '' ? 'processing' : 'failed',
                ]);
                if ($responseCode === '') {
                    return back()->with('error', 'M-Pesa returned an unclear response. Contact the SACCO office before retrying.');
                }

                return back()->with('error', 'M-Pesa did not accept the repayment request.');
            }

            $checkoutRequestId = $response['CheckoutRequestID'] ?? null;
            if (!$checkoutRequestId) {
                $attempt['payment']->update(['status' => 'processing']);
                return back()->with('error', 'M-Pesa accepted the request without a tracking ID. Contact the SACCO office before retrying.');
            }

            $attempt['payment']->update(['checkout_request_id' => $checkoutRequestId]);
        } catch (InvalidArgumentException $exception) {
            $attempt['payment']->update(['status' => 'failed']);
            return back()->with('error', 'M-Pesa is not configured for repayments. Contact the SACCO office.');
        } catch (Throwable $exception) {
            Log::error('Loan repayment STK request status is uncertain.', [
                'loan_id' => $attempt['payment']->loan_id,
                'payment_id' => $attempt['payment']->id,
                'error' => $exception->getMessage(),
            ]);
            $attempt['payment']->update(['status' => 'processing']);

            return back()->with('error', 'The repayment status is uncertain. Contact the SACCO office before retrying.');
        }

        return back()->with('success', 'M-Pesa payment prompt sent. Your loan balance will update after payment confirmation.');
    }
}
