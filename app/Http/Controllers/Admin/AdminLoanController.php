<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Loan;
use App\Models\LoanPayment;
use App\Models\Notification;
use App\Models\User;
use App\Services\AdminAuditLogger;
use App\Services\MpesaService;
use App\Support\AdminDateFilter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Http\Request;

class AdminLoanController extends AdminController
{
    public function __construct(
        private MpesaService $mpesaService,
        private AdminAuditLogger $auditLogger
    )
    {
        $this->shareNotifications();
    }
    // 1. LOAN APPLICATIONS (PENDING)
    public function applications(Request $request)
    {
        $filter = new AdminDateFilter($request);
        $filter->values();
        $query = Loan::where('status', 'pending')->with('user');
        $filter->apply($query, 'created_at');
        $loans = $query->latest()->get();

        return view('admin.loans.applications', compact('loans'));
    }

    // 2. ACTIVE LOANS
    public function active(Request $request)
{
    $filter = new AdminDateFilter($request);
    $filter->values();
    $query = Loan::with('user')
        ->whereIn('status', ['approved', 'active'])
        ->where('balance', '>', 0);
    $filter->apply($query, 'created_at');
    $loans = $query->latest()->get();

    $totalActive = $loans->sum('balance');

    return view('admin.loans.active', compact('loans', 'totalActive'));
}

    // 3. APPROVE LOAN (STEP 1: APPROVED, NOT ACTIVE YET)
    public function approve(Request $request, $id)
    {
        $loan = DB::transaction(function () use ($request, $id) {
            $record = Loan::lockForUpdate()->findOrFail($id);
            if ($record->status !== 'pending') {
                $this->auditLogger->record(
                    $request,
                    'loan.approval',
                    'blocked',
                    'Loan approval was blocked because the application was not pending.',
                    $record
                );

                return null;
            }

            $previousStatus = $record->status;
            $record->status = 'approved';
            $record->approved_at = now();
            $record->save();

            $this->auditLogger->record(
                $request,
                'loan.approved',
                'success',
                'Approved a loan application.',
                $record,
                ['status' => ['from' => $previousStatus, 'to' => $record->status]]
            );
            Notification::create([
                'user_id' => $record->user_id,
                'title' => 'Loan Approved',
                'message' => 'Your loan of KES ' . $record->amount . ' has been approved.',
                'type' => 'loan_approved',
            ]);

            return $record;
        });
        if (!$loan) return back()->with('error', 'Only pending loan applications can be approved.');

        return back()->with('success', 'Loan approved successfully. Ready for disbursement.');
    }

    public function memberLoans(Request $request, $id)
{
    $member = User::findOrFail($id);

    $filter = new AdminDateFilter($request);
    $filter->values();
    $query = Loan::where('user_id', $id)
                ->whereIn('status', ['approved', 'active'])
                ->with('installments');
    $filter->apply($query, 'created_at');
    $loans = $query->latest()->get();

    return view('admin.loans.member_loans', compact('member', 'loans'));
}

    // 4. DISBURSE LOAN (NEW STEP - REAL SACCO FLOW)
    public function disburse(Request $request, $id)
    {
        $loan = DB::transaction(function () use ($request, $id) {
            $record = Loan::with('user')->lockForUpdate()->findOrFail($id);
            if ($record->status !== 'approved' || !in_array($record->disbursement_status, ['not_started', 'failed'], true)) {
                $this->auditLogger->record(
                    $request,
                    'loan.disbursement',
                    'blocked',
                    'Loan disbursement was blocked because the loan was not eligible.',
                    $record
                );

                return null;
            }
            if (!$record->user->phone_number) {
                $this->auditLogger->record(
                    $request,
                    'loan.disbursement',
                    'blocked',
                    'Loan disbursement was blocked because the member has no registered phone number.',
                    $record
                );

                return 'missing_phone';
            }
            $previousStatus = $record->disbursement_status;
            $record->update(['disbursement_status' => 'processing']);

            $this->auditLogger->record(
                $request,
                'loan.disbursement_requested',
                'success',
                'Started a loan disbursement request.',
                $record,
                ['disbursement_status' => ['from' => $previousStatus, 'to' => $record->disbursement_status]]
            );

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
                    DB::transaction(function () use ($request, $loan) {
                        $record = Loan::lockForUpdate()->findOrFail($loan->id);
                        $previousStatus = $record->disbursement_status;
                        if ($previousStatus === 'processing') {
                            $record->update(['disbursement_status' => 'failed']);
                        }

                        $this->auditLogger->record(
                            $request,
                            'loan.disbursement_rejected',
                            'failed',
                            'The M-Pesa provider rejected a loan disbursement request.',
                            $record,
                            $previousStatus === 'processing'
                                ? ['disbursement_status' => ['from' => $previousStatus, 'to' => 'failed']]
                                : []
                        );

                        if ($previousStatus === 'processing') {
                            Notification::create([
                                'user_id' => $record->user_id,
                                'title' => 'Loan Disbursement Failed',
                                'message' => 'M-Pesa did not accept your loan payout request. The SACCO office will review it.',
                                'type' => 'loan_disbursement_failed',
                            ]);
                        }
                    });
                }
                Log::warning('Loan M-Pesa disbursement was rejected.', ['loan_id' => $loan->id, 'response' => $response]);
                if ($responseCode === '') {
                    $this->auditLogger->record(
                        $request,
                        'loan.disbursement_uncertain',
                        'uncertain',
                        'The M-Pesa provider response did not confirm whether the loan payout was accepted.',
                        $loan
                    );
                    Notification::create([
                        'user_id' => $loan->user_id,
                        'title' => 'Loan Payout Status Being Checked',
                        'message' => 'We could not confirm whether your loan payout was accepted. The SACCO office is checking it; please contact them before making plans based on the payout.',
                        'type' => 'loan_disbursement_uncertain',
                    ]);

                    return back()->with('error', 'M-Pesa returned an unclear response. The loan is held for reconciliation before retrying.');
                }
                return back()->with('error', 'M-Pesa did not accept the loan disbursement request.');
            }

            $requestId = $response['ConversationID'] ?? $response['OriginatorConversationID'] ?? null;
            if (!$requestId) {
                Log::error('Loan payout was accepted without a tracking ID.', ['loan_id' => $loan->id]);
                $this->auditLogger->record(
                    $request,
                    'loan.disbursement_uncertain',
                    'uncertain',
                    'M-Pesa accepted the loan payout without returning a tracking ID.',
                    $loan
                );
                Notification::create([
                    'user_id' => $loan->user_id,
                    'title' => 'Loan Payout Status Being Checked',
                    'message' => 'M-Pesa accepted the loan payout without a tracking reference. The SACCO office is checking it; please contact them before making plans based on the payout.',
                    'type' => 'loan_disbursement_uncertain',
                ]);

                return back()->with('error', 'M-Pesa accepted the request without a tracking ID. The loan is held for reconciliation.');
            }

            DB::transaction(function () use ($request, $loan, $requestId) {
                $record = Loan::lockForUpdate()->findOrFail($loan->id);
                $previousStatus = $record->disbursement_status;
                if ($previousStatus === 'processing') {
                    $record->update([
                        'disbursement_status' => 'queued',
                        'disbursement_request_id' => $requestId,
                    ]);
                }

                $this->auditLogger->record(
                    $request,
                    'loan.disbursement_accepted',
                    'success',
                    'M-Pesa accepted the loan disbursement request.',
                    $record,
                    $previousStatus === 'processing'
                        ? ['disbursement_status' => ['from' => $previousStatus, 'to' => 'queued']]
                        : []
                );
                if ($previousStatus === 'processing') {
                    Notification::create([
                        'user_id' => $record->user_id,
                        'title' => 'Loan Disbursement Processing',
                        'message' => 'Your loan payout has been sent to M-Pesa and is awaiting confirmation. We will notify you when it is resolved.',
                        'type' => 'loan_disbursement_processing',
                    ]);
                }
            });
        } catch (\Throwable $exception) {
            $this->auditLogger->record(
                $request,
                'loan.disbursement_uncertain',
                'uncertain',
                'The loan disbursement request ended with an uncertain provider status.',
                $loan
            );
            Notification::create([
                'user_id' => $loan->user_id,
                'title' => 'Loan Payout Status Being Checked',
                'message' => 'We could not confirm whether your loan payout was accepted. The SACCO office is checking it; do not request the payout again.',
                'type' => 'loan_disbursement_uncertain',
            ]);
            Log::error('Loan M-Pesa disbursement status is uncertain.', ['loan_id' => $loan->id, 'error' => $exception->getMessage()]);
            return back()->with('error', 'The transfer status is uncertain and requires reconciliation before retrying.');
        }

        return back()->with('success', 'Loan payout initiated. It will become active after M-Pesa confirms the transfer.');
    }

    // 5. REJECT LOAN
    public function reject(Request $request, $id)
    {
        $loan = DB::transaction(function () use ($request, $id) {
            $record = Loan::lockForUpdate()->findOrFail($id);
            if ($record->status !== 'pending') {
                $this->auditLogger->record(
                    $request,
                    'loan.rejection',
                    'blocked',
                    'Loan rejection was blocked because the application was not pending.',
                    $record
                );

                return null;
            }

            $previousStatus = $record->status;
            $record->status = 'rejected';
            $record->save();

            $this->auditLogger->record(
                $request,
                'loan.rejected',
                'success',
                'Rejected a loan application.',
                $record,
                ['status' => ['from' => $previousStatus, 'to' => $record->status]]
            );
            Notification::create([
                'user_id' => $record->user_id,
                'title' => 'Loan Rejected',
                'message' => 'Your loan application has been rejected.',
                'type' => 'loan_rejected',
            ]);

            return $record;
        });
        if (!$loan) return back()->with('error', 'Only pending loan applications can be rejected.');

        return back()->with('success', 'Loan rejected successfully.');
    }

    
    // 6. REPAYMENTS
    public function repayments(Request $request)
{
    $filter = new AdminDateFilter($request);
    $filter->values();
    $query = LoanPayment::with(['user', 'loan'])
        ->where('status', 'completed');
    $filter->apply($query, 'loan_payments.confirmed_at', 'loan_payments.created_at');
    $payments = $query->orderByRaw('COALESCE(loan_payments.confirmed_at, loan_payments.created_at) DESC')->get();
    $members = $payments->groupBy('user_id')
        ->map(function ($memberPayments, $userId) {
            $firstPayment = $memberPayments->first();

            return [
                'name' => $firstPayment->user->name,
                'user_id' => (int) $userId,
                'total_paid' => $memberPayments->sum('amount'),
                'repayment_count' => $memberPayments->count(),
                'last_payment' => $firstPayment->confirmed_at ?? $firstPayment->created_at,
            ];
        })
        ->values();

    return view('admin.loans.repayments', compact('members'));
}
public function repaymentDetails(Request $request, $userId)
{
    $filter = new AdminDateFilter($request);
    $filter->values();
    $query = LoanPayment::with('loan')
        ->where('user_id', $userId)
        ->where('status', 'completed');
    $filter->apply($query, 'loan_payments.confirmed_at', 'loan_payments.created_at');
    $payments = $query->orderByRaw('COALESCE(loan_payments.confirmed_at, loan_payments.created_at) DESC')->get();

    return view('admin.loans.repayment-details', compact('payments'));
}
}
