<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Saving;
use App\Models\User;
use App\Services\MpesaService; // Injecting your M-Pesa wrapper service
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;

class AdminSavingController extends AdminController
{
    protected $mpesaService;

    // Inject the MpesaService via constructor dependency injection
    public function __construct(MpesaService $mpesaService)
    {
        $this->mpesaService = $mpesaService;
        $this->shareNotifications();
    }

    // ALL MEMBERS SUMMARY (ONE ROW PER MEMBER)
    public function index()
    {
        $members = User::where('role', 'member')
            ->with(['savings' => function ($query) {
                $query->orderByDesc('created_at');
            }])
            ->get()
            ->map(function ($user) {

                $settledSavings = $user->savings->whereIn('status', ['completed', 'approved']);
                $totalSavings = $settledSavings->sum('amount');
                $depositsCount = $user->savings->where('transaction_type', 'deposit')->count();
                $lastDeposit = $user->savings->first();

                $user->total_savings = $totalSavings;
                $user->deposits_count = $depositsCount;
                $user->last_deposit = $lastDeposit ? $lastDeposit->created_at : null;

                return $user;
            });

        return view('admin.savings.index', compact('members'));
    }

    // SINGLE MEMBER SAVINGS HISTORY
    public function show($id)
    {
        $member = User::with('savings')->findOrFail($id);

        return view('admin.savings.show', compact('member'));
    }

    // VIEW PENDING WITHDRAWAL REQUESTS
    public function withdrawals()
    {
        $withdrawals = Saving::where('transaction_type', 'withdrawal')
            ->where('status', 'pending')
            ->with('user')
            ->latest()
            ->get();

        return view('admin.savings.withdrawals', compact('withdrawals'));
    }

    // APPROVE WITHDRAWAL REQUEST & TRIGGER DISBURSEMENT
    public function approveWithdrawal($id)
    {
        // Fetch the withdrawal record along with user details
        $withdrawal = DB::transaction(function () use ($id) {
            $record = Saving::with('user')->lockForUpdate()->findOrFail($id);
            if ($record->transaction_type !== 'withdrawal' || $record->status !== 'pending') {
                return null;
            }
            $record->update(['status' => 'processing']);
            return $record;
        });

        if (!$withdrawal) {
            return back()->withErrors('This withdrawal request cannot be approved.');
        }

        // Extract the user's phone line safely
        $userPhone = $withdrawal->user->phone_number ?? $withdrawal->user->phone;

        if (!$userPhone) {
            $withdrawal->update(['status' => 'pending']);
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
                    return back()->withErrors('M-Pesa accepted the transfer without a tracking ID. The withdrawal is held for reconciliation.');
                }
                
                $withdrawal->update([
                    'status' => 'approved',
                    'checkout_request_id' => $requestId,
                    'description' => ($withdrawal->description ?? '') . ' | B2C Queued on ' . now()->format('d M Y') . '. Awaiting confirmation.',
                ]);

                return back()->with('success', 'Withdrawal request approved! B2C Disbursement has been initiated for ' . $withdrawal->user->name);
            }

            if ($responseCode !== '') {
                $withdrawal->update(['status' => 'pending']);
            }

            Log::error('M-Pesa B2C Gateway Rejection: ', $response);
            if ($responseCode === '') {
                return back()->withErrors('M-Pesa returned an unclear response. The withdrawal is held for reconciliation before retrying.');
            }

            return back()->withErrors('M-Pesa B2C initiation failed: ' . ($response['ResponseDescription'] ?? 'Unknown gateway error'));

        } catch (\Exception $e) {
            Log::error('M-Pesa B2C Disbursement Controller Crash: ' . $e->getMessage());
            // The gateway may have accepted the transfer before the connection failed.
            // Keep the record in processing so it cannot be paid twice; reconcile it manually.
            return back()->withErrors('The transfer status is uncertain and requires reconciliation before retrying.');
        }
    }

    // REJECT WITHDRAWAL REQUEST
    public function rejectWithdrawal($id)
    {
        $withdrawal = DB::transaction(function () use ($id) {
            $record = Saving::with('user')->lockForUpdate()->findOrFail($id);
            if ($record->transaction_type !== 'withdrawal' || $record->status !== 'pending') return null;
            $record->update(['status' => 'rejected']);
            return $record;
        });

        // Only reject pending withdrawals
        if (!$withdrawal) {
            return back()->withErrors('This withdrawal request cannot be rejected.');
        }

        // Update withdrawal status (Leaves the money safely back in calculation pool since status becomes 'rejected')
        $withdrawal->update([
            'description' => ($withdrawal->description ?? '') . ' | Rejected on ' . now()->format('d M Y'),
        ]);

        return back()->with('success', 'Withdrawal request rejected! Member: ' . $withdrawal->user->name);
    }
}
