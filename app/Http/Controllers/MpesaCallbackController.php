<?php

namespace App\Http\Controllers;

use App\Models\Saving;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class MpesaCallbackController extends Controller
{
    // 1. YOUR EXISTING STK DEPOSIT CALLBACK LOGIC
    public function handleCallback(Request $request)
    {
        $data = $request->json()->all();
        Log::info('Mpesa STK Callback Payload Received: ', $data);

        $resultCode = $data['Body']['stkCallback']['ResultCode'] ?? null;
        $checkoutRequestID = $data['Body']['stkCallback']['CheckoutRequestID'] ?? null;

        if ($checkoutRequestID) {
            $saving = Saving::where('checkout_request_id', $checkoutRequestID)->first();

            if ($saving) {
                if ($resultCode == 0) {
                    $saving->update([
                        'status' => 'completed',
                        'description' => 'M-Pesa Deposit Completed Successfully.'
                    ]);
                } else {
                    $saving->update([
                        'status' => 'failed',
                        'description' => $data['Body']['stkCallback']['ResultDesc'] ?? 'Transaction failed.'
                    ]);
                }
            }
        }

        return response()->json(['ResultCode' => 0, 'ResultDesc' => 'STK Callback Handled']);
    }

    // 2. NEW: ADD THIS METHOD TO INTERCEPT THE DISBURSEMENT Payout Confirmation
    public function handleB2cCallback(Request $request)
    {
        $data = $request->json()->all();
        Log::info('Mpesa B2C Disbursement Callback Received: ', $data);

        $result = $data['Result'] ?? null;
        if (!$result) {
            return response()->json(['ResultCode' => 1, 'ResultDesc' => 'Missing Result Scope']);
        }

        $resultCode = $result['ResultCode'] ?? null;
        $resultDesc = $result['ResultDesc'] ?? 'No clear description reason recorded.';
        
        // B2C references track transactions via OriginatorConversationID or ConversationID
        $conversationID = $result['OriginatorConversationID'] ?? null;

        if ($conversationID) {
            // Find the pending transaction row matching this outbound request tracking key
            $withdrawal = Saving::where('checkout_request_id', $conversationID)->first();

            if ($withdrawal) {
                if ($resultCode == 0) {
                    // ResultCode 0 means Safaricom successfully deposited money to the customer's phone wallet
                    $withdrawal->update([
                        'status' => 'completed',
                        'description' => 'Withdrawal disbursed successfully via M-Pesa B2C.'
                    ]);
                    Log::info("Withdrawal ID {$withdrawal->id} status updated to COMPLETED.");
                } else {
                    // Payout failed on Safaricom's end (e.g. account limit exceeded, details mismatch)
                    // Switching to failed returns the balance pool back to the user safely
                    $withdrawal->update([
                        'status' => 'failed',
                        'description' => 'M-Pesa B2C Rejection: ' . $resultDesc
                    ]);
                    Log::warning("Withdrawal ID {$withdrawal->id} marked FAILED. Reason: " . $resultDesc);
                }
            }
        }

        return response()->json(['ResultCode' => 0, 'ResultDesc' => 'B2C Callback Processed']);
    }

    // NEW: ADD THIS METHOD TO INTERCEPT GATEWAY TIMEOUTS
    public function handleB2cTimeout(Request $request)
    {
        Log::error('M-Pesa B2C Disbursement Timeout triggered by Safaricom: ', $request->all());
        return response()->json(['ResultCode' => 0, 'ResultDesc' => 'Timeout Tracked']);
    }
}