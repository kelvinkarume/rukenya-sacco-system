<?php

namespace App\Http\Controllers;

use App\Models\Saving;
use App\Services\MpesaService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Throwable;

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
        $validated = $request->validate([
            'amount' => 'required|integer|min:1|max:9999999999',
            'phone_number' => ['required', 'regex:/^(2547|2541)\d{8}$/'],
        ], [
            'phone_number.regex' => 'The phone number must start with 254 followed by 9 digits (e.g., 254712345678).',
        ]);

        $saving = Saving::create([
            'user_id' => Auth::id(),
            'amount' => $validated['amount'],
            'transaction_type' => 'deposit',
            'status' => 'processing',
            'phone_number' => $validated['phone_number'],
            'description' => 'M-Pesa STK Push initiation started.',
        ]);

        try {
            $response = $this->mpesaService->stkPush(
                $validated['amount'],
                $validated['phone_number']
            );

            $responseCode = (string) ($response['ResponseCode'] ?? '');
            if ($responseCode !== '0') {
                if ($responseCode !== '') {
                    $saving->update([
                        'status' => 'failed',
                        'description' => $response['ResponseDescription'] ?? 'M-Pesa rejected the deposit request.',
                    ]);
                }

                return back()->withErrors([
                    'amount' => $responseCode === ''
                        ? 'M-Pesa returned an unclear response. Contact the SACCO office before retrying.'
                        : 'M-Pesa did not accept the deposit request.',
                ]);
            }

            $checkoutRequestId = $response['CheckoutRequestID'] ?? null;
            if (!$checkoutRequestId) {
                Log::error('M-Pesa accepted a deposit without a checkout tracking ID.', ['saving_id' => $saving->id]);
                return back()->withErrors([
                    'amount' => 'M-Pesa accepted the request without a tracking ID. Contact the SACCO office before retrying.',
                ]);
            }

            $saving->update([
                'status' => 'pending',
                'checkout_request_id' => $checkoutRequestId,
                'description' => 'M-Pesa STK Push initiated.',
            ]);

            return redirect()->route('member.savings')
                ->with('success', 'STK Push prompt sent! Please enter your M-Pesa PIN on your phone.');
        } catch (InvalidArgumentException $exception) {
            $saving->update([
                'status' => 'failed',
                'description' => 'M-Pesa deposit request could not be configured.',
            ]);
            Log::error('M-Pesa STK request configuration failed.', [
                'saving_id' => $saving->id,
                'error' => $exception->getMessage(),
            ]);
            return back()->withErrors(['amount' => 'M-Pesa is not configured for deposits. Contact the SACCO office.']);
        } catch (Throwable $exception) {
            Log::error('M-Pesa STK Push status is uncertain.', [
                'saving_id' => $saving->id,
                'error' => $exception->getMessage(),
            ]);
            return back()->withErrors([
                'amount' => 'The deposit status is uncertain. Contact the SACCO office before retrying.',
            ]);
        }
    }

    // SHOW WITHDRAW FORM
    public function withdrawForm()
    {
        $settledSavings = Saving::where('user_id', auth()->id())
            ->whereIn('status', ['completed', 'approved'])
            ->sum('amount');
        $pendingWithdrawals = abs((float) Saving::where('user_id', auth()->id())
            ->where('transaction_type', 'withdrawal')
            ->whereIn('status', ['pending', 'processing'])
            ->sum('amount'));
        $totalSavings = max(0, round((float) $settledSavings - $pendingWithdrawals, 2));

        return view('savings.withdraw', compact('totalSavings'));
    }

    // PROCESS WITHDRAWAL REQUEST (MEMBER ACTION)
    public function processWithdraw(Request $request)
    {
        $validated = $request->validate([
            'amount' => 'required|integer|min:100|max:9999999999',
        ]);
        $available = DB::transaction(function () use ($validated) {
            // Locking the member row serializes simultaneous withdrawal requests.
            $user = Auth::user()->newQuery()->lockForUpdate()->findOrFail(Auth::id());
            $settledBalance = Saving::where('user_id', $user->id)
                ->whereIn('status', ['completed', 'approved'])
                ->sum('amount');
            $reserved = abs((float) Saving::where('user_id', $user->id)
                ->where('transaction_type', 'withdrawal')
            ->whereIn('status', ['pending', 'processing'])
                ->sum('amount'));
            $available = round((float) $settledBalance - $reserved, 2);

            if ((float) $validated['amount'] > $available) return $available;

            Saving::create([
                'user_id' => $user->id,
                'amount' => -$validated['amount'],
                'transaction_type' => 'withdrawal',
                'status' => 'pending',
                'description' => 'Withdrawal request submitted on ' . now()->format('d M Y'),
            ]);

            return null;
        });

        if ($available !== null) {
            return back()->withErrors(['amount' => 'Insufficient available savings. You have KES ' . number_format($available, 2)]);
        }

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
