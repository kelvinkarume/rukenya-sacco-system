<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Loan;
use App\Models\LoanPayment;
use App\Models\Notification;
use App\Models\User;
use App\Services\MpesaService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class AdminLoanController extends AdminController
{
    public function __construct(private MpesaService $mpesaService)
    {
        $this->shareNotifications();
    }
    // 1. LOAN APPLICATIONS (PENDING)
    public function applications()
    {
        $loans = Loan::where('status', 'pending')
            ->with('user')
            ->latest()
            ->get();

        return view('admin.loans.applications', compact('loans'));
    }

    // 2. ACTIVE LOANS
    public function active()
{
    $loans = Loan::with('user')
        ->whereIn('status', ['approved', 'active'])
        ->where('balance', '>', 0)
        ->latest()
        ->get();

    $totalActive = $loans->sum('balance');

    return view('admin.loans.active', compact('loans', 'totalActive'));
}

    // 3. APPROVE LOAN (STEP 1: APPROVED, NOT ACTIVE YET)
    public function approve($id)
    {
        $loan = DB::transaction(function () use ($id) {
            $record = Loan::lockForUpdate()->findOrFail($id);
            if ($record->status !== 'pending') return null;
            $record->status = 'approved';
            $record->approved_at = now();
            $record->save();
            return $record;
        });
        if (!$loan) return back()->with('error', 'Only pending loan applications can be approved.');
          Notification::create([
    'user_id' => $loan->user_id,
    'title' => 'Loan Approved',
    'message' => 'Your loan of KES ' . $loan->amount . ' has been approved.',
    'type' => 'loan_approved'
]);

        return back()->with('success', 'Loan approved successfully. Ready for disbursement.');
    }

    public function memberLoans($id)
{
    $member = User::findOrFail($id);

    // ONLY ACTIVE / APPROVED LOANS
    $loans = Loan::where('user_id', $id)
                ->whereIn('status', ['approved', 'active'])
                ->with('installments')
                ->latest()
                ->get();

    return view('admin.loans.member_loans', compact('member', 'loans'));
}

    // 4. DISBURSE LOAN (NEW STEP - REAL SACCO FLOW)
    public function disburse($id)
    {
        $loan = DB::transaction(function () use ($id) {
            $record = Loan::with('user')->lockForUpdate()->findOrFail($id);
            if ($record->status !== 'approved' || !in_array($record->disbursement_status, ['not_started', 'failed'], true)) {
                return null;
            }
            if (!$record->user->phone_number) {
                return 'missing_phone';
            }
            $record->update(['disbursement_status' => 'processing']);
            return $record;
        });

        if ($loan === 'missing_phone') {
            return back()->with('error', 'The member needs a registered M-Pesa phone number before disbursement.');
        }
        if (!$loan) {
            return back()->with('error', 'Loan must be approved first.');
        }

        try {
            $response = $this->mpesaService->b2cDisburse(
                $loan->user->phone_number,
                $loan->amount,
                'Sacco Loan-' . $loan->id
            );

            $responseCode = (string) ($response['ResponseCode'] ?? '');
            if ($responseCode !== '0') {
                if ($responseCode !== '') {
                    $loan->update(['disbursement_status' => 'failed']);
                }
                Log::warning('Loan M-Pesa disbursement was rejected.', ['loan_id' => $loan->id, 'response' => $response]);
                if ($responseCode === '') {
                    return back()->with('error', 'M-Pesa returned an unclear response. The loan is held for reconciliation before retrying.');
                }
                return back()->with('error', 'M-Pesa did not accept the loan disbursement request.');
            }

            $requestId = $response['ConversationID'] ?? $response['OriginatorConversationID'] ?? null;
            if (!$requestId) {
                Log::error('Loan payout was accepted without a tracking ID.', ['loan_id' => $loan->id]);
                return back()->with('error', 'M-Pesa accepted the request without a tracking ID. The loan is held for reconciliation.');
            }

            $loan->update([
                'disbursement_status' => 'queued',
                'disbursement_request_id' => $requestId,
            ]);
        } catch (\Throwable $exception) {
            Log::error('Loan M-Pesa disbursement status is uncertain.', ['loan_id' => $loan->id, 'error' => $exception->getMessage()]);
            return back()->with('error', 'The transfer status is uncertain and requires reconciliation before retrying.');
        }

        Notification::create([
        'user_id' => $loan->user_id,
        'title' => 'Loan Disbursement Processing',
        'message' => 'Your loan payout has been sent to M-Pesa and is awaiting confirmation.',
        'type' => 'loan_disbursement_processing'
    ]);

        return back()->with('success', 'Loan payout initiated. It will become active after M-Pesa confirms the transfer.');
    }

    // 5. REJECT LOAN
    public function reject($id)
    {
        $loan = DB::transaction(function () use ($id) {
            $record = Loan::lockForUpdate()->findOrFail($id);
            if ($record->status !== 'pending') return null;
            $record->status = 'rejected';
            $record->save();
            return $record;
        });
        if (!$loan) return back()->with('error', 'Only pending loan applications can be rejected.');

        Notification::create([
    'user_id' => $loan->user_id,
    'title' => 'Loan Rejected',
    'message' => 'Your loan application has been rejected.',
    'type' => 'loan_rejected'
]);

        return back()->with('error', 'Loan rejected');
    }

    
    // 6. REPAYMENTS
    public function repayments()
{
    $members = \App\Models\User::with(['loans.payments'])
        ->get()
        ->map(function ($user) {

            $payments = $user->loans->flatMap->payments;

            return [
                'name' => $user->name,
                'user_id' => $user->id,
                'total_paid' => $payments->sum('amount'),
                'repayment_count' => $payments->count(),
                'last_payment' => optional($payments->sortByDesc('created_at')->first())->created_at,
            ];
        })
        ->filter(fn($u) => $u['repayment_count'] > 0); // only members with payments

    return view('admin.loans.repayments', compact('members'));
}
public function repaymentDetails($userId)
{
    $payments = \App\Models\LoanPayment::with('loan')
        ->where('user_id', $userId)
        ->where('status', 'completed')
        ->latest()
        ->get();

    return view('admin.loans.repayment-details', compact('payments'));
}
}
