<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Notification;
use App\Models\Saving;
use App\Models\User;
use App\Services\AdminAuditLogger;
use App\Services\MpesaService;
use App\Support\AdminDateFilter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;

class AdminSavingController extends AdminController
{
    public function __construct(
        private MpesaService $mpesaService,
        private AdminAuditLogger $auditLogger
    )
    {
        $this->shareNotifications();
    }

    // ALL MEMBERS SUMMARY (ONE ROW PER MEMBER)
    public function index(Request $request)
    {
        $filter = new AdminDateFilter($request);
        $filter->values();
        $settledSavings = function ($query) use ($filter) {
            $query->whereIn('status', ['completed', 'approved']);
            $filter->apply($query, 'savings.confirmed_at', 'savings.created_at');
        };
        $members = User::where('role', 'member')
            ->whereHas('savings', $settledSavings)
            ->with(['savings' => function ($query) use ($settledSavings) {
                $settledSavings($query);
                $query->orderByRaw('COALESCE(savings.confirmed_at, savings.created_at) DESC');
            }])
            ->get()
            ->map(function ($user) {

                $totalSavings = $user->savings->sum('amount');
                $deposits = $user->savings
                    ->where('transaction_type', 'deposit')
                    ->where('status', 'completed');

                $user->total_savings = $totalSavings;
                $user->deposits_count = $deposits->count();
                $lastDeposit = $deposits->sortByDesc(fn ($saving) => $saving->confirmed_at ?? $saving->created_at)->first();
                $user->last_deposit = $lastDeposit ? ($lastDeposit->confirmed_at ?? $lastDeposit->created_at) : null;

                return $user;
            });

        return view('admin.savings.index', compact('members'));
    }

    // SINGLE MEMBER SAVINGS HISTORY
    public function show(Request $request, $id)
    {
        $member = User::findOrFail($id);
        $filter = new AdminDateFilter($request);
        $filter->values();
        $query = Saving::where('user_id', $member->id);
        $filter->apply($query, 'savings.confirmed_at', 'savings.created_at');
        $member->setRelation('savings', $query->orderByRaw('COALESCE(savings.confirmed_at, savings.created_at) DESC')->get());

        return view('admin.savings.show', compact('member'));
    }

    // VIEW PENDING WITHDRAWAL REQUESTS
    public function withdrawals(Request $request)
    {
        $filter = new AdminDateFilter($request);
        $filter->values();
        $query = Saving::where('transaction_type', 'withdrawal')
            ->where('status', 'pending')
            ->with('user');
        $filter->apply($query, 'created_at');
        $withdrawals = $query->latest()->get();

        return view('admin.savings.withdrawals', compact('withdrawals'));
    }

    // APPROVE WITHDRAWAL REQUEST & TRIGGER DISBURSEMENT
    public function approveWithdrawal(Request $request, $id)
    {
        $withdrawal = DB::transaction(function () use ($request, $id) {
            $record = Saving::with('user')->lockForUpdate()->findOrFail($id);
            if ($record->transaction_type !== 'withdrawal' || $record->status !== 'pending') {
                $this->auditLogger->record(
                    $request,
                    'withdrawal.approval',
                    'blocked',
                    'Withdrawal approval was blocked because the request was not pending.',
                    $record
                );

                return null;
            }

            $previousStatus = $record->status;
            $record->update(['status' => 'processing']);
            $this->auditLogger->record(
                $request,
                'withdrawal.payout_requested',
                'success',
                'Started a withdrawal payout request.',
                $record,
                ['status' => ['from' => $previousStatus, 'to' => $record->status]]
            );

            return $record;
        });

        if (!$withdrawal) {
            return back()->withErrors('This withdrawal request cannot be approved.');
        }

        // Extract the user's phone line safely
        $userPhone = $withdrawal->user->phone_number ?? $withdrawal->user->phone;

        if (!$userPhone) {
            DB::transaction(function () use ($request, $withdrawal) {
                $record = Saving::lockForUpdate()->findOrFail($withdrawal->id);
                $record->update(['status' => 'pending']);
                $this->auditLogger->record(
                    $request,
                    'withdrawal.payout_failed',
                    'failed',
                    'Withdrawal payout could not start because the member has no registered phone number.',
                    $record,
                    ['status' => ['from' => 'processing', 'to' => 'pending']]
                );
                Notification::create([
                    'user_id' => $record->user_id,
                    'title' => 'Withdrawal Needs Attention',
                    'message' => 'Your withdrawal could not be sent because your account has no registered M-Pesa number. Update your number or contact the SACCO office.',
                    'type' => 'withdrawal_payout_failed',
                ]);
            });

            return back()->withErrors('Could not detect a valid registered M-Pesa phone number for this member.');
        }

        try {
            // Convert the saved negative withdrawal amount to absolute positive for Daraja execution
            $disbursementAmount = abs($withdrawal->amount);

            // Call the B2C handler in your service class
            $response = $this->mpesaService->b2cDisburse($userPhone, $disbursementAmount, "Sacco Wd-" . $withdrawal->id);

            $responseCode = (string) ($response['ResponseCode'] ?? '');
            if ($responseCode === '0') {
                $requestId = $response['ConversationID'] ?? $response['OriginatorConversationID'] ?? null;
                if (!$requestId) {
                    Log::error('M-Pesa accepted a withdrawal without a tracking ID.', ['withdrawal_id' => $withdrawal->id]);
                    $this->auditLogger->record(
                        $request,
                        'withdrawal.payout_uncertain',
                        'uncertain',
                        'M-Pesa accepted the withdrawal without returning a tracking ID.',
                        $withdrawal
                    );
                    Notification::create([
                        'user_id' => $withdrawal->user_id,
                        'title' => 'Withdrawal Status Being Checked',
                        'message' => 'M-Pesa accepted the request without a tracking reference. The SACCO office is checking it; please do not submit another request.',
                        'type' => 'withdrawal_payout_uncertain',
                    ]);

                    return back()->withErrors('M-Pesa accepted the transfer without a tracking ID. The withdrawal is held for reconciliation.');
                }

                DB::transaction(function () use ($request, $withdrawal, $requestId) {
                    $record = Saving::lockForUpdate()->findOrFail($withdrawal->id);
                    $previousStatus = $record->status;

                    if ($previousStatus === 'processing') {
                        $record->update([
                            'status' => 'approved',
                            'checkout_request_id' => $requestId,
                            'description' => ($record->description ?? '') . ' | B2C Queued on ' . now()->format('d M Y') . '. Awaiting confirmation.',
                        ]);
                    }

                    $this->auditLogger->record(
                        $request,
                        'withdrawal.payout_accepted',
                        'success',
                        'M-Pesa accepted the withdrawal payout request.',
                        $record,
                        $previousStatus === 'processing'
                            ? ['status' => ['from' => $previousStatus, 'to' => 'approved']]
                            : []
                    );

                    if ($previousStatus === 'processing') {
                        Notification::create([
                            'user_id' => $record->user_id,
                            'title' => 'Withdrawal Processing',
                            'message' => 'Your withdrawal request has been sent to M-Pesa and is awaiting confirmation. We will notify you when it is resolved.',
                            'type' => 'withdrawal_processing',
                        ]);
                    }
                });

                return back()->with('success', 'Withdrawal request approved! B2C Disbursement has been initiated for ' . $withdrawal->user->name);
            }

            if ($responseCode !== '') {
                DB::transaction(function () use ($request, $withdrawal) {
                    $record = Saving::lockForUpdate()->findOrFail($withdrawal->id);
                    $previousStatus = $record->status;
                    if ($previousStatus === 'processing') {
                        $record->update(['status' => 'pending']);
                    }

                    $this->auditLogger->record(
                        $request,
                        'withdrawal.payout_rejected',
                        'failed',
                        'The M-Pesa provider rejected a withdrawal payout request.',
                        $record,
                        $previousStatus === 'processing'
                            ? ['status' => ['from' => $previousStatus, 'to' => 'pending']]
                            : []
                    );

                    if ($previousStatus === 'processing') {
                        Notification::create([
                            'user_id' => $record->user_id,
                            'title' => 'Withdrawal Could Not Be Started',
                            'message' => 'M-Pesa did not accept your withdrawal request. No payout was confirmed; contact the SACCO office if you need help.',
                            'type' => 'withdrawal_payout_failed',
                        ]);
                    }
                });
            } else {
                $this->auditLogger->record(
                    $request,
                    'withdrawal.payout_uncertain',
                    'uncertain',
                    'The M-Pesa provider response did not confirm whether the withdrawal payout was accepted.',
                    $withdrawal
                );
                Notification::create([
                    'user_id' => $withdrawal->user_id,
                    'title' => 'Withdrawal Status Being Checked',
                    'message' => 'We could not confirm whether your withdrawal was accepted by M-Pesa. The SACCO office is checking it; please do not submit another request.',
                    'type' => 'withdrawal_payout_uncertain',
                ]);
            }

            Log::error('M-Pesa B2C Gateway Rejection: ', $response);
            if ($responseCode === '') {
                return back()->withErrors('M-Pesa returned an unclear response. The withdrawal is held for reconciliation before retrying.');
            }

            return back()->withErrors('M-Pesa B2C initiation failed: ' . ($response['ResponseDescription'] ?? 'Unknown gateway error'));

        } catch (\Exception $e) {
            $this->auditLogger->record(
                $request,
                'withdrawal.payout_uncertain',
                'uncertain',
                'The withdrawal payout request ended with an uncertain provider status.',
                $withdrawal
            );
            Notification::create([
                'user_id' => $withdrawal->user_id,
                'title' => 'Withdrawal Status Being Checked',
                'message' => 'We could not confirm whether your withdrawal was accepted by M-Pesa. The SACCO office is checking it; please do not submit another request.',
                'type' => 'withdrawal_payout_uncertain',
            ]);
            Log::error('M-Pesa B2C Disbursement Controller Crash: ' . $e->getMessage());
            // The gateway may have accepted the transfer before the connection failed.
            // Keep the record in processing so it cannot be paid twice; reconcile it manually.
            return back()->withErrors('The transfer status is uncertain and requires reconciliation before retrying.');
        }
    }

    // REJECT WITHDRAWAL REQUEST
    public function rejectWithdrawal(Request $request, $id)
    {
        $withdrawal = DB::transaction(function () use ($request, $id) {
            $record = Saving::with('user')->lockForUpdate()->findOrFail($id);
            if ($record->transaction_type !== 'withdrawal' || $record->status !== 'pending') {
                $this->auditLogger->record(
                    $request,
                    'withdrawal.rejection',
                    'blocked',
                    'Withdrawal rejection was blocked because the request was not pending.',
                    $record
                );

                return null;
            }

            $previousStatus = $record->status;
            $record->update([
                'status' => 'rejected',
                'description' => ($record->description ?? '') . ' | Rejected on ' . now()->format('d M Y'),
            ]);
            $this->auditLogger->record(
                $request,
                'withdrawal.rejected',
                'success',
                'Rejected a withdrawal request.',
                $record,
                ['status' => ['from' => $previousStatus, 'to' => $record->status]]
            );
            Notification::create([
                'user_id' => $record->user_id,
                'title' => 'Withdrawal Request Declined',
                'message' => 'Your withdrawal request was not approved. Contact the SACCO office if you need more information.',
                'type' => 'withdrawal_rejected',
            ]);

            return $record;
        });

        // Only reject pending withdrawals
        if (!$withdrawal) {
            return back()->withErrors('This withdrawal request cannot be rejected.');
        }

        return back()->with('success', 'Withdrawal request rejected! Member: ' . $withdrawal->user->name);
    }
}
