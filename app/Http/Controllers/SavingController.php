<?php

namespace App\Http\Controllers;

use App\Models\Saving;
use App\Services\MpesaService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class SavingController extends Controller
{
    protected $mpesaService;

    // Inject your MpesaService wrapper
    public function __construct(MpesaService $mpesaService)
    {
        $this->mpesaService = $mpesaService;
    }

    // SHOW SAVINGS PAGE
    public function index()
    {
        $savings = Saving::where('user_id', auth()->id())
            ->latest()
            ->get();

        // Calculate total based on approved/completed transactions only
        $total = Saving::where('user_id', auth()->id())
            ->whereIn('status', ['completed', 'approved'])
            ->sum('amount');

        return view('savings', compact('savings', 'total'));
    }

    // SHOW DEPOSIT FORM
    public function create()
    {
        return view('savings.create');
    }

    // STORE DEPOSIT & TRIGGER MPESA STK PUSH
    public function store(Request $request)
    {
        $request->validate([
            'amount' => 'required|numeric|min:1',
            'phone_number' => ['required', 'regex:/^(2547|2541)\d{8}$/'],
        ], [
            'phone_number.regex' => 'The phone number must start with 254 followed by 9 digits (e.g., 254712345678).',
        ]);

        try {
            // FIXED: Swapped out the undefined property $this->mpService for the valid injected instance variable
            $response = $this->mpesaService->stkPush(
                $request->amount, 
                $request->phone_number
            );

            if (isset($response['ResponseCode']) && $response['ResponseCode'] == '0') {
                
                Saving::create([
                    'user_id' => Auth::id(),
                    'amount' => $request->amount,
                    'transaction_type' => 'deposit',
                    'status' => 'pending', 
                    'phone_number' => $request->phone_number,
                    'checkout_request_id' => $response['CheckoutRequestID'],
                    'description' => 'M-Pesa STK Push initiated.',
                ]);

                return redirect()->route('member.savings')
                    ->with('success', 'STK Push prompt sent! Please enter your M-Pesa PIN on your phone.');
            }

            return back()->withErrors(['amount' => 'M-Pesa initiation rejected: ' . ($response['ResponseDescription'] ?? 'Unknown Error')]);

        } catch (\Exception $e) {
            Log::error('Mpesa STK Push Error: ' . $e->getMessage());
            return back()->withErrors(['amount' => 'An error occurred while connecting to M-Pesa. Please try again later.']);
        }
    }

    // SHOW WITHDRAW FORM
    public function withdrawForm()
    {
        $totalSavings = Saving::where('user_id', auth()->id())
            ->whereIn('status', ['completed', 'approved'])
            ->sum('amount');

        return view('savings.withdraw', compact('totalSavings'));
    }

    // PROCESS WITHDRAWAL REQUEST (MEMBER ACTION)
    public function processWithdraw(Request $request)
    {
        $request->validate([
            'amount' => 'required|numeric|min:100',
        ]);

        $totalSavings = Saving::where('user_id', auth()->id())
            ->whereIn('status', ['completed', 'approved'])
            ->sum('amount');

        if ($request->amount > $totalSavings) {
            return back()->withErrors(['amount' => 'Insufficient savings balance. You have KES ' . number_format($totalSavings, 2)]);
        }

        Saving::create([
            'user_id' => Auth::id(),
            'amount' => -$request->amount,
            'transaction_type' => 'withdrawal',
            'status' => 'pending',
            'description' => 'Withdrawal request submitted on ' . now()->format('d M Y'),
        ]);

        return redirect()->route('member.savings')
            ->with('success', 'Withdrawal request of KES ' . number_format($request->amount, 2) . ' has been submitted for approval. You will be notified once it is processed.');
    }

    // ADMIN APPROVE WITHDRAWAL & DISBURSE VIA MPESA B2C
    public function approveWithdrawal($id)
    {
        // 1. Fetch the withdrawal transaction with the member details
        $withdrawal = Saving::with('user')->findOrFail($id);

        // Validation guard check
        if ($withdrawal->transaction_type !== 'withdrawal' || $withdrawal->status !== 'pending') {
            return back()->with('error', 'This transaction is not a pending withdrawal request.');
        }

        // 2. Safely grab the member's registered phone string 
        $userPhone = $withdrawal->user->phone_number ?? $withdrawal->user->phone;

        if (!$userPhone) {
            return back()->with('error', 'The system could not detect a valid phone line mapped to this member.');
        }

        try {
            // 3. Call your MpesaService to execute a B2C automated transfer
            $disbursementAmount = abs($withdrawal->amount);

            $response = $this->mpesaService->b2cDisburse($userPhone, $disbursementAmount, "Withdrawal Appv");

            if (isset($response['ResponseCode']) && $response['ResponseCode'] == '0') {
                
                // Track standard Daraja API keys asynchronously
                $withdrawal->update([
                    'status' => 'approved', 
                    'checkout_request_id' => $response['ConversationID'] ?? ($response['OriginatorConversationID'] ?? null),
                    'description' => 'Disbursement processing. Awaiting callback confirmation.',
                ]);

                return back()->with('success', 'Withdrawal approved! Funds disbursement has been queued through M-Pesa.');
            }

            return back()->with('error', 'M-Pesa B2C Gateway Error: ' . ($response['ResponseDescription'] ?? 'Disbursement execution rejected.'));

        } catch (\Exception $e) {
            Log::error('M-Pesa B2C Disbursement Error: ' . $e->getMessage());
            return back()->with('error', 'An internal crash occurred trying to route payment request directly out to Safaricom.');
        }
    }
}