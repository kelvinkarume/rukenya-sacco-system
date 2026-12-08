<?php

namespace App\Http\Controllers;

use App\Models\Saving;
use App\Models\Loan;
use App\Models\LoanPayment;
use App\Models\Notification;
use App\Services\AdminAuditLogger;
use App\Services\LoanInstallmentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;

class MpesaCallbackController extends Controller
{
    public function __construct(
        private LoanInstallmentService $installmentService,
        private AdminAuditLogger $auditLogger
    ) {
    }

    // 1. YOUR EXISTING STK DEPOSIT CALLBACK LOGIC
    public function handleCallback(Request $request)
    {
        if (!$this->callbackIsAuthorized($request)) {
            return response()->json(['ResultCode' => 1, 'ResultDesc' => 'Unauthorized callback'], 401);
        }

        $data = $request->json()->all();
        $resultCode = $data['Body']['stkCallback']['ResultCode'] ?? null;
        $checkoutRequestID = $data['Body']['stkCallback']['CheckoutRequestID'] ?? null;
        Log::info('M-Pesa STK callback received.', [
            'checkout_request_id' => $checkoutRequestID,
            'result_code' => $resultCode,
        ]);

        if (!$checkoutRequestID || !is_numeric($resultCode)) {
            return response()->json(['ResultCode' => 1, 'ResultDesc' => 'Invalid STK callback payload'], 400);
        }

        $callback = $data['Body']['stkCallback'];
        $metadataAmount = $this->metadataValue($callback, 'Amount');
        $receiptNumber = $this->metadataValue($callback, 'MpesaReceiptNumber');

        DB::transaction(function () use ($checkoutRequestID, $resultCode, $callback, $metadataAmount, $receiptNumber) {
            $saving = Saving::where('checkout_request_id', $checkoutRequestID)
                ->where('transaction_type', 'deposit')
                ->where('status', 'pending')
                ->lockForUpdate()
                ->first();

            if ($saving) {
                if ((int) $resultCode !== 0) {
                    $saving->update([
                        'status' => 'failed',
                        'description' => $callback['ResultDesc'] ?? 'Transaction failed.',
                    ]);
                    return;
                }

                if (!$this->amountMatches($saving->amount, $metadataAmount) || !$receiptNumber) {
                    Log::warning('M-Pesa deposit callback amount did not match the pending deposit.', [
                        'saving_id' => $saving->id,
                        'checkout_request_id' => $checkoutRequestID,
                    ]);
                    return;
                }

                if ($this->receiptAlreadyRecorded($receiptNumber, $saving->id)) {
                    Log::warning('M-Pesa receipt number is already recorded for another transaction.', [
                        'saving_id' => $saving->id,
                        'receipt_number' => $receiptNumber,
                    ]);
                    return;
                }

                $saving->update([
                    'status' => 'completed',
                    'description' => 'M-Pesa Deposit Completed Successfully.',
                    'mpesa_receipt_number' => $receiptNumber,
                    'confirmed_at' => now(),
                ]);
                return;
            }

            $payment = LoanPayment::where('checkout_request_id', $checkoutRequestID)
                ->whereIn('status', ['pending', 'processing'])
                ->lockForUpdate()
                ->first();

            if (!$payment) {
                return;
            }

            if ((int) $resultCode !== 0) {
                $payment->update(['status' => 'failed']);
                return;
            }

            if (!$this->amountMatches($payment->amount, $metadataAmount) || !$receiptNumber) {
                Log::warning('M-Pesa loan repayment callback details did not match the pending repayment.', [
                    'payment_id' => $payment->id,
                    'checkout_request_id' => $checkoutRequestID,
                ]);
                return;
            }

            if ($this->receiptAlreadyRecorded($receiptNumber, null, $payment->id)) {
                Log::warning('M-Pesa receipt number is already recorded for another loan repayment.', [
                    'payment_id' => $payment->id,
                    'receipt_number' => $receiptNumber,
                ]);
                return;
            }

            $loan = Loan::whereKey($payment->loan_id)->lockForUpdate()->firstOrFail();
            $balanceCents = (int) round((float) $loan->balance * 100);
            $amountCents = (int) round((float) $payment->amount * 100);
            if ($amountCents > $balanceCents) {
                Log::warning('M-Pesa loan repayment exceeds the remaining loan balance.', [
                    'payment_id' => $payment->id,
                    'loan_id' => $loan->id,
                ]);
                return;
            }

            $unallocatedCents = $this->installmentService->allocatePayment($loan, $payment);
            if ($unallocatedCents > 0) {
                Log::warning('Confirmed M-Pesa repayment could not be fully allocated to scheduled installments.', [
                    'payment_id' => $payment->id,
                    'unallocated_amount' => $unallocatedCents / 100,
                ]);
            }

            $newBalance = ($balanceCents - $amountCents) / 100;
            $loan->balance = $newBalance;
            $loan->status = $newBalance === 0.0 ? 'completed' : 'active';
            $loan->completed_at = $newBalance === 0.0 ? now() : null;
            $loan->save();

            $payment->update([
                'status' => 'completed',
                'mpesa_receipt_number' => $receiptNumber,
                'balance_after' => $newBalance,
                'confirmed_at' => now(),
            ]);
        });

        return response()->json(['ResultCode' => 0, 'ResultDesc' => 'STK Callback Handled']);
    }

    // 2. NEW: ADD THIS METHOD TO INTERCEPT THE DISBURSEMENT Payout Confirmation
    public function handleB2cCallback(Request $request)
    {
        if (!$this->callbackIsAuthorized($request)) {
            return response()->json(['ResultCode' => 1, 'ResultDesc' => 'Unauthorized callback'], 401);
        }

        $data = $request->json()->all();
        $result = $data['Result'] ?? null;
        if (!$result) {
            return response()->json(['ResultCode' => 1, 'ResultDesc' => 'Missing Result Scope']);
        }

        $resultCode = $result['ResultCode'] ?? null;
        $resultDesc = $result['ResultDesc'] ?? 'No clear description reason recorded.';
        $conversationID = $result['OriginatorConversationID'] ?? $result['ConversationID'] ?? null;
        Log::info('M-Pesa B2C callback received.', [
            'conversation_id' => $conversationID,
            'result_code' => $resultCode,
        ]);
        if (!$conversationID || !is_numeric($resultCode)) {
            return response()->json(['ResultCode' => 1, 'ResultDesc' => 'Invalid B2C callback payload'], 400);
        }

        $transactionAmount = $this->resultParameterValue($result, 'TransactionAmount');
        $receiptNumber = $this->resultParameterValue($result, 'TransactionReceipt');
        $conversationIds = array_filter([
            $result['OriginatorConversationID'] ?? null,
            $result['ConversationID'] ?? null,
        ]);

        DB::transaction(function () use ($request, $conversationIds, $result, $resultCode, $resultDesc, $transactionAmount, $receiptNumber) {
            $withdrawal = Saving::where('transaction_type', 'withdrawal')
                ->where('status', 'approved')
                ->whereIn('checkout_request_id', $conversationIds)
                ->lockForUpdate()
                ->first();

            if ($withdrawal) {
                if ((int) $resultCode !== 0) {
                    $previousStatus = $withdrawal->status;
                    $withdrawal->update([
                        'status' => 'failed',
                        'description' => 'M-Pesa B2C rejection: ' . $resultDesc,
                    ]);
                    $this->auditLogger->record(
                        $request,
                        'withdrawal.payout_failed',
                        'failed',
                        'M-Pesa confirmed that the withdrawal payout failed.',
                        $withdrawal,
                        ['status' => ['from' => $previousStatus, 'to' => $withdrawal->status]],
                        'M-Pesa callback'
                    );
                    Notification::create([
                        'user_id' => $withdrawal->user_id,
                        'title' => 'Withdrawal Failed',
                        'message' => 'M-Pesa could not complete your withdrawal. The SACCO office will review it; contact them if you need assistance.',
                        'type' => 'withdrawal_failed',
                    ]);
                    return;
                }

                if (!$this->amountMatches(abs($withdrawal->amount), $transactionAmount)
                    || !$receiptNumber
                    || $this->receiptAlreadyRecorded($receiptNumber, $withdrawal->id)) {
                    Log::warning('M-Pesa withdrawal callback details did not match the pending withdrawal.', [
                        'saving_id' => $withdrawal->id,
                        'conversation_id' => $conversationIds[0] ?? null,
                    ]);
                    return;
                }

                $withdrawal->update([
                    'status' => 'completed',
                    'mpesa_receipt_number' => $receiptNumber,
                    'confirmed_at' => now(),
                    'description' => 'Withdrawal disbursed successfully via M-Pesa B2C.',
                ]);
                $this->auditLogger->record(
                    $request,
                    'withdrawal.payout_completed',
                    'success',
                    'M-Pesa confirmed the withdrawal payout.',
                    $withdrawal,
                    ['status' => ['from' => 'approved', 'to' => 'completed']],
                    'M-Pesa callback'
                );
                Notification::create([
                    'user_id' => $withdrawal->user_id,
                    'title' => 'Withdrawal Completed',
                    'message' => 'Your withdrawal of KES ' . number_format(abs((float) $withdrawal->amount), 2) . ' has been confirmed by M-Pesa.',
                    'type' => 'withdrawal_completed',
                ]);
                return;
            }

            $loan = Loan::whereIn('disbursement_status', ['processing', 'queued'])
                ->whereIn('disbursement_request_id', $conversationIds)
                ->lockForUpdate()
                ->first();

            if (!$loan) {
                return;
            }

            if ((int) $resultCode !== 0) {
                $previousStatus = $loan->disbursement_status;
                $loan->update(['disbursement_status' => 'failed']);
                $this->auditLogger->record(
                    $request,
                    'loan.disbursement_failed',
                    'failed',
                    'M-Pesa confirmed that the loan disbursement failed.',
                    $loan,
                    ['disbursement_status' => ['from' => $previousStatus, 'to' => $loan->disbursement_status]],
                    'M-Pesa callback'
                );
                Notification::create([
                    'user_id' => $loan->user_id,
                    'title' => 'Loan Disbursement Failed',
                    'message' => 'M-Pesa could not complete your loan payout. The SACCO office will review it.',
                    'type' => 'loan_disbursement_failed',
                ]);
                return;
            }

            if (!$this->amountMatches($loan->amount, $transactionAmount)
                || !$receiptNumber
                || $this->receiptAlreadyRecorded($receiptNumber, null, null, $loan->id)) {
                Log::warning('M-Pesa loan disbursement callback details did not match the approved loan.', [
                    'loan_id' => $loan->id,
                    'conversation_id' => $conversationIds[0] ?? null,
                ]);
                return;
            }

            $disbursedAt = now();
            $previousStatus = $loan->status;
            $previousDisbursementStatus = $loan->disbursement_status;
            $this->installmentService->createSchedule($loan, $disbursedAt);
            $loan->update([
                'status' => 'active',
                'disbursement_status' => 'completed',
                'disbursement_receipt_number' => $receiptNumber,
                'disbursed_at' => $disbursedAt,
            ]);
            $this->auditLogger->record(
                $request,
                'loan.disbursement_completed',
                'success',
                'M-Pesa confirmed the loan disbursement.',
                $loan,
                [
                    'status' => ['from' => $previousStatus, 'to' => $loan->status],
                    'disbursement_status' => ['from' => $previousDisbursementStatus, 'to' => $loan->disbursement_status],
                ],
                'M-Pesa callback'
            );
            Notification::create([
                'user_id' => $loan->user_id,
                'title' => 'Loan Disbursed',
                'message' => 'Your loan payout of KES ' . number_format((float) $loan->amount, 2) . ' was confirmed by M-Pesa.',
                'type' => 'loan_disbursed',
            ]);
        });

        return response()->json(['ResultCode' => 0, 'ResultDesc' => 'B2C Callback Processed']);
    }

    // NEW: ADD THIS METHOD TO INTERCEPT GATEWAY TIMEOUTS
    public function handleB2cTimeout(Request $request)
    {
        if (!$this->callbackIsAuthorized($request)) {
            return response()->json(['ResultCode' => 1, 'ResultDesc' => 'Unauthorized callback'], 401);
        }

        Log::error('M-Pesa B2C disbursement timeout callback received.', [
            'conversation_id' => $request->input('Result.OriginatorConversationID'),
        ]);
        return response()->json(['ResultCode' => 0, 'ResultDesc' => 'Timeout Tracked']);
    }

    private function metadataValue(array $callback, string $name): mixed
    {
        foreach ($callback['CallbackMetadata']['Item'] ?? [] as $item) {
            if (($item['Name'] ?? null) === $name) {
                return $item['Value'] ?? null;
            }
        }

        return null;
    }

    private function resultParameterValue(array $result, string $name): mixed
    {
        foreach ($result['ResultParameters']['ResultParameter'] ?? [] as $parameter) {
            if (($parameter['Key'] ?? null) === $name) {
                return $parameter['Value'] ?? null;
            }
        }

        return null;
    }

    private function amountMatches(mixed $expected, mixed $actual): bool
    {
        return is_numeric($actual)
            && (int) round((float) $expected * 100) === (int) round((float) $actual * 100);
    }

    private function callbackIsAuthorized(Request $request): bool
    {
        $expectedToken = config('services.mpesa.callback_token');
        if (!$expectedToken) {
            return !app()->environment('production');
        }

        return hash_equals((string) $expectedToken, (string) $request->query('token', ''));
    }

    private function receiptAlreadyRecorded(
        string $receiptNumber,
        ?int $exceptSavingId = null,
        ?int $exceptPaymentId = null,
        ?int $exceptLoanId = null
    ): bool {
        return Saving::where('mpesa_receipt_number', $receiptNumber)
                ->when($exceptSavingId, fn ($query) => $query->where('id', '!=', $exceptSavingId))
                ->exists()
            || LoanPayment::where('mpesa_receipt_number', $receiptNumber)
                ->when($exceptPaymentId, fn ($query) => $query->where('id', '!=', $exceptPaymentId))
                ->exists()
            || Loan::where('disbursement_receipt_number', $receiptNumber)
                ->when($exceptLoanId, fn ($query) => $query->where('id', '!=', $exceptLoanId))
                ->exists();
    }
}
