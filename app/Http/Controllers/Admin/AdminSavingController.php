<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Saving;
use App\Models\User;
use App\Services\MpesaService; // Injecting your M-Pesa wrapper service
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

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
            ->with(['savings'])
            ->get()
            ->map(function ($user) {

                $totalSavings = $user->savings->sum('amount');
                $depositsCount = $user->savings->count();
                $lastDeposit = $user->savings->sortByDesc('created_at')->first();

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
        $withdrawal = Saving::with('user')->findOrFail($id);

        // Only approve pending withdrawals
        if ($withdrawal->status !== 'pending') {
            return back()->withErrors('This withdrawal request cannot be approved.');
        }

        // Extract the user's phone line safely
        $userPhone = $withdrawal->user->phone_number ?? $withdrawal->user->phone;

        if (!$userPhone) {
            return back()->withErrors('Could not detect a valid registered M-Pesa phone number for this member.');
        }

        try {
            // Convert the saved negative withdrawal amount to absolute positive for Daraja execution
            $disbursementAmount = abs($withdrawal->amount);

            // Call the B2C handler in your service class
            $response = $this->mpesaService->b2cDisburse($userPhone, $disbursementAmount, "Sacco Wd-" . $withdrawal->id);

            // Check if Safaricom accepted the API payment payload handoff
            if (isset($response['ResponseCode']) && $response['ResponseCode'] == '0') {
                
                // Track transaction by setting status to approved and logging the conversation tracking IDs
                $withdrawal->update([
                    'status' => 'approved',
                    'checkout_request_id' => $response['ConversationID'] ?? ($response['OriginatorConversationID'] ?? null),
                    'description' => ($withdrawal->description ?? '') . ' | B2C Queued on ' . now()->format('d M Y') . '. Awaiting confirmation.',
                ]);

                return back()->with('success', 'Withdrawal request approved! B2C Disbursement has been initiated for ' . $withdrawal->user->name);
            }

            // Fallback error from Safaricom API response rules
            Log::error('M-Pesa B2C Gateway Rejection: ', $response);
            return back()->withErrors('M-Pesa B2C Initiation Failed: ' . ($response['ResponseDescription'] ?? 'Unknown Gateway Error'));

        } catch (\Exception $e) {
            Log::error('M-Pesa B2C Disbursement Controller Crash: ' . $e->getMessage());
            return back()->withErrors('An internal crash occurred trying to connect to Safaricom channels. Please try again.');
        }
    }

    // REJECT WITHDRAWAL REQUEST
    public function rejectWithdrawal($id)
    {
        $withdrawal = Saving::with('user')->findOrFail($id);

        // Only reject pending withdrawals
        if ($withdrawal->status !== 'pending') {
            return back()->withErrors('This withdrawal request cannot be rejected.');
        }

        // Update withdrawal status (Leaves the money safely back in calculation pool since status becomes 'rejected')
        $withdrawal->update([
            'status' => 'rejected',
            'description' => ($withdrawal->description ?? '') . ' | Rejected on ' . now()->format('d M Y'),
        ]);

        return back()->with('success', 'Withdrawal request rejected! Member: ' . $withdrawal->user->name);
    }
}