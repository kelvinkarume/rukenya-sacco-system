<?php

namespace Tests\Feature;

use App\Models\Loan;
use App\Models\LoanInstallment;
use App\Models\LoanPayment;
use App\Models\Notification;
use App\Models\Saving;
use App\Models\User;
use App\Services\LoanInstallmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class LoanRepaymentTest extends TestCase
{
    use RefreshDatabase;

    public function test_repayment_is_not_recorded_until_mpesa_confirms_it(): void
    {
        Http::fake([
            'https://sandbox.safaricom.co.ke/oauth/*' => Http::response(['access_token' => 'test-token']),
            'https://sandbox.safaricom.co.ke/mpesa/stkpush/*' => Http::response([
                'ResponseCode' => '0',
                'CheckoutRequestID' => 'checkout-123',
            ]),
        ]);
        config([
            'services.mpesa.env' => 'sandbox',
            'services.mpesa.key' => 'key',
            'services.mpesa.secret' => 'secret',
            'services.mpesa.shortcode' => '123456',
            'services.mpesa.passkey' => 'passkey',
            'services.mpesa.callback' => 'https://sacco.example/webhook/mpesa-callback',
            'services.mpesa.callback_token' => 'callback-secret',
        ]);

        [$user, $loan] = $this->activeLoan();

        $this->actingAs($user)
            ->post(route('member.loans.pay', $loan), ['amount' => 100])
            ->assertSessionHas('success');

        $this->assertDatabaseHas('loan_payments', [
            'loan_id' => $loan->id,
            'amount' => 100,
            'status' => 'pending',
            'checkout_request_id' => 'checkout-123',
        ]);
        $this->assertEquals(1120, $loan->fresh()->balance);
        $this->assertCount(0, $loan->fresh()->payments);
        Http::assertSent(fn (ClientRequest $request) => $request->url() === 'https://sandbox.safaricom.co.ke/mpesa/stkpush/v1/processrequest'
            && $request['PhoneNumber'] === '254712345678'
            && $request['CallBackURL'] === 'https://sacco.example/webhook/mpesa-callback?token=callback-secret');
    }

    public function test_unclear_stk_response_keeps_repayment_reserved_for_reconciliation(): void
    {
        Http::fake([
            'https://sandbox.safaricom.co.ke/oauth/*' => Http::response(['access_token' => 'test-token']),
            'https://sandbox.safaricom.co.ke/mpesa/stkpush/*' => Http::response([], 200),
        ]);
        config([
            'services.mpesa.env' => 'sandbox',
            'services.mpesa.key' => 'key',
            'services.mpesa.secret' => 'secret',
            'services.mpesa.shortcode' => '123456',
            'services.mpesa.passkey' => 'passkey',
        ]);

        [$user, $loan] = $this->activeLoan();
        $this->actingAs($user)
            ->post(route('member.loans.pay', $loan), ['amount' => 100])
            ->assertSessionHas('error');

        $this->assertDatabaseHas('loan_payments', [
            'loan_id' => $loan->id,
            'status' => 'processing',
            'checkout_request_id' => null,
        ]);
        $this->assertEquals(1120, $loan->fresh()->balance);
    }

    public function test_successful_callback_updates_the_loan_once_and_records_receipt(): void
    {
        [$user, $loan] = $this->activeLoan();
        app(LoanInstallmentService::class)->createSchedule($loan, now());
        $payment = LoanPayment::create([
            'loan_id' => $loan->id,
            'user_id' => $user->id,
            'amount' => 100,
            'balance_after' => $loan->balance,
            'method' => 'mpesa',
            'status' => 'pending',
            'checkout_request_id' => 'checkout-123',
        ]);
        $callback = $this->successfulCallback('checkout-123', 100, 'QWE123');

        $this->postJson('/webhook/mpesa-callback', $callback)->assertOk();
        $this->postJson('/webhook/mpesa-callback', $callback)->assertOk();

        $this->assertEquals(1020, $loan->fresh()->balance);
        $this->assertSame('active', $loan->fresh()->status);
        $this->assertSame('completed', $payment->fresh()->status);
        $this->assertSame('QWE123', $payment->fresh()->mpesa_receipt_number);
        $this->assertSame(100.0, (float) $loan->installments()->sum('paid_amount'));
    }

    public function test_installment_schedule_uses_the_next_25th_and_preserves_the_total(): void
    {
        [, $beforeDueDate] = $this->activeLoan();
        app(LoanInstallmentService::class)->createSchedule(
            $beforeDueDate,
            Carbon::parse('2025-01-24 15:00:00')
        );

        [, $onDueDate] = $this->activeLoan();
        app(LoanInstallmentService::class)->createSchedule(
            $onDueDate,
            Carbon::parse('2025-01-25 09:00:00')
        );

        $this->assertSame('2025-01-25', $beforeDueDate->installments()->first()->due_date->toDateString());
        $this->assertSame('2025-02-25', $onDueDate->installments()->first()->due_date->toDateString());
        $this->assertSame(1120.0, (float) $onDueDate->installments()->sum('amount'));
        $this->assertCount(12, $onDueDate->installments);
    }

    public function test_loan_application_uses_rounded_flat_interest_and_integer_kes(): void
    {
        $user = User::factory()->create([
            'role' => 'member',
            'status' => 'active',
        ]);
        Saving::create([
            'user_id' => $user->id,
            'amount' => 1000,
            'transaction_type' => 'deposit',
            'status' => 'completed',
        ]);

        $this->actingAs($user)
            ->post(route('member.loans.store'), [
                'loan_type' => 'personal',
                'amount' => 3000,
                'term_months' => 12,
            ])
            ->assertSessionHas('success');

        $loan = Loan::where('user_id', $user->id)->firstOrFail();
        $this->assertSame(3000.0, (float) $loan->amount);
        $this->assertSame(3360.0, (float) $loan->balance);
        $this->assertSame(280.0, (float) $loan->monthly_installment);

        $this->actingAs($user)
            ->post(route('member.loans.store'), [
                'loan_type' => 'personal',
                'amount' => '1000.50',
                'term_months' => 12,
            ])
            ->assertSessionHasErrors('amount');
    }

    public function test_confirmed_repayment_allocates_oldest_installment_first(): void
    {
        [$user, $loan] = $this->activeLoan();
        app(LoanInstallmentService::class)->createSchedule(
            $loan,
            Carbon::parse('2025-01-24 15:00:00')
        );
        $payment = LoanPayment::create([
            'loan_id' => $loan->id,
            'user_id' => $user->id,
            'amount' => 100,
            'balance_after' => $loan->balance,
            'method' => 'mpesa',
            'status' => 'completed',
        ]);

        app(LoanInstallmentService::class)->allocatePayment($loan, $payment);

        $this->assertSame('paid', $loan->installments()->first()->status);
        $this->assertSame(93.34, (float) $loan->installments()->first()->paid_amount);
        $this->assertSame('partial', $loan->installments()->skip(1)->first()->status);
        $this->assertSame(6.66, (float) $loan->installments()->skip(1)->first()->paid_amount);
    }

    public function test_mismatched_callback_amount_does_not_change_the_loan_balance(): void
    {
        [$user, $loan] = $this->activeLoan();
        $payment = LoanPayment::create([
            'loan_id' => $loan->id,
            'user_id' => $user->id,
            'amount' => 100,
            'balance_after' => $loan->balance,
            'method' => 'mpesa',
            'status' => 'pending',
            'checkout_request_id' => 'checkout-123',
        ]);

        $this->postJson('/webhook/mpesa-callback', $this->successfulCallback('checkout-123', 99, 'QWE123'))
            ->assertOk();

        $this->assertEquals(1120, $loan->fresh()->balance);
        $this->assertSame('pending', $payment->fresh()->status);
    }

    public function test_configured_callback_token_is_required(): void
    {
        [, $loan] = $this->activeLoan();
        config(['services.mpesa.callback_token' => 'callback-secret']);

        $this->postJson('/webhook/mpesa-callback', $this->successfulCallback('checkout-123', 100, 'QWE123'))
            ->assertUnauthorized();

        $this->assertEquals(1120, $loan->fresh()->balance);
    }

    public function test_payment_cannot_exceed_balance_after_pending_repayments(): void
    {
        [$user, $loan] = $this->activeLoan();
        LoanPayment::create([
            'loan_id' => $loan->id,
            'user_id' => $user->id,
            'amount' => 1100,
            'balance_after' => $loan->balance,
            'method' => 'mpesa',
            'status' => 'pending',
            'checkout_request_id' => 'checkout-123',
        ]);

        $this->actingAs($user)
            ->post(route('member.loans.pay', $loan), ['amount' => 21])
            ->assertSessionHas('error');

        $this->assertDatabaseCount('loan_payments', 1);
        $this->assertEquals(1120, $loan->fresh()->balance);
    }

    public function test_legacy_manual_payment_requires_reconciliation_before_reporting_as_paid(): void
    {
        [$user, $loan] = $this->activeLoan();
        $payment = LoanPayment::create([
            'loan_id' => $loan->id,
            'user_id' => $user->id,
            'amount' => 100,
            'balance_after' => $loan->balance,
        ]);

        $this->assertSame('pending_review', $payment->fresh()->status);
        $this->assertCount(0, $loan->fresh()->payments);
    }

    public function test_approved_loan_cannot_be_repaid_before_disbursement(): void
    {
        [$user, $loan] = $this->activeLoan();
        $loan->update(['status' => 'approved']);

        $this->actingAs($user)
            ->post(route('member.loans.pay', $loan), ['amount' => 100])
            ->assertSessionHas('error');

        $this->assertDatabaseCount('loan_payments', 0);
        $this->assertEquals(1120, $loan->fresh()->balance);
    }

    public function test_reminders_are_sent_only_for_disbursed_active_loans(): void
    {
        [$activeUser, $activeLoan] = $this->activeLoan();
        LoanInstallment::create([
            'loan_id' => $activeLoan->id,
            'installment_number' => 1,
            'due_date' => today()->subDay(),
            'amount' => 93.33,
            'paid_amount' => 0,
            'status' => 'upcoming',
        ]);
        $approvedUser = User::factory()->create([
            'role' => 'member',
            'status' => 'active',
        ]);
        Loan::create([
            'user_id' => $approvedUser->id,
            'amount' => 1000,
            'balance' => 1120,
            'term_months' => 12,
            'type' => 'personal',
            'loan_type' => 'personal',
            'monthly_installment' => 93.33,
            'status' => 'approved',
        ]);

        $this->artisan('loan:reminder')->assertSuccessful();

        $this->assertSame(1, Notification::where('user_id', $activeUser->id)->count());
        $this->assertSame(0, Notification::where('user_id', $approvedUser->id)->count());
    }

    public function test_overdue_report_uses_only_unpaid_installments_past_the_due_date(): void
    {
        [, $loan] = $this->activeLoan();
        LoanInstallment::create([
            'loan_id' => $loan->id,
            'installment_number' => 1,
            'due_date' => today()->subDay(),
            'amount' => 100,
            'paid_amount' => 25,
            'status' => 'partial',
        ]);
        LoanInstallment::create([
            'loan_id' => $loan->id,
            'installment_number' => 2,
            'due_date' => today()->addDay(),
            'amount' => 300,
            'paid_amount' => 0,
            'status' => 'upcoming',
        ]);
        $admin = User::factory()->create([
            'role' => 'admin',
            'status' => 'active',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.reports.overdue'))
            ->assertOk()
            ->assertSee('KES 75')
            ->assertDontSee('KES 300')
            ->assertDontSee('KES 1,120');

        $this->get(route('admin.reports.overdue', ['export' => 'csv']))
            ->assertOk()
            ->assertSee('name,loans_count,total_balance')
            ->assertSee('75');
    }

    public function test_admin_overdue_payments_show_filtered_installment_balances(): void
    {
        [, $loan] = $this->activeLoan();
        LoanInstallment::create([
            'loan_id' => $loan->id,
            'installment_number' => 1,
            'due_date' => today()->subDays(2),
            'amount' => 100.01,
            'paid_amount' => 25.01,
            'status' => 'partial',
        ]);
        LoanInstallment::create([
            'loan_id' => $loan->id,
            'installment_number' => 4,
            'due_date' => today()->subDay(),
            'amount' => 10.02,
            'paid_amount' => 0.02,
            'status' => 'partial',
        ]);
        LoanInstallment::create([
            'loan_id' => $loan->id,
            'installment_number' => 2,
            'due_date' => today()->subDays(5),
            'amount' => 200,
            'paid_amount' => 0,
            'status' => 'upcoming',
        ]);
        LoanInstallment::create([
            'loan_id' => $loan->id,
            'installment_number' => 3,
            'due_date' => today()->addDay(),
            'amount' => 300,
            'paid_amount' => 0,
            'status' => 'upcoming',
        ]);
        $admin = User::factory()->create([
            'role' => 'admin',
            'status' => 'active',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.payments.overdue', [
                'date_from' => today()->subDays(3)->toDateString(),
                'date_to' => today()->subDay()->toDateString(),
            ]))
            ->assertOk()
            ->assertSee('Overdue repayments')
            ->assertSee('KES 85.00')
            ->assertSee('View overdue installments (2)')
            ->assertSee('KES 100.01')
            ->assertSee('KES 25.01')
            ->assertSee('KES 10.00')
            ->assertDontSee('KES 200.00')
            ->assertDontSee('KES 300.00');
    }

    public function test_admin_member_loans_page_renders_mobile_cards_and_desktop_table(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'status' => 'active',
        ]);
        [$member, $loan] = $this->activeLoan();

        $this->actingAs($admin)
            ->get(route('admin.loans.member', $member->id))
            ->assertOk()
            ->assertSee('lg:hidden')
            ->assertSee('hidden overflow-x-auto lg:block')
            ->assertSee('Loan #' . $loan->id);
    }

    public function test_loan_is_activated_only_after_confirmed_b2c_payout(): void
    {
        [$user, $loan] = $this->activeLoan();
        $loan->update([
            'status' => 'approved',
            'disbursement_status' => 'queued',
            'disbursement_request_id' => 'origin-123',
        ]);
        $callback = $this->successfulB2cCallback('origin-123', 1000, 'B2C123');

        $this->postJson('/webhook/mpesa-b2c-callback', $callback)->assertOk();
        $this->postJson('/webhook/mpesa-b2c-callback', $callback)->assertOk();

        $this->assertSame('active', $loan->fresh()->status);
        $this->assertSame('completed', $loan->fresh()->disbursement_status);
        $this->assertSame('B2C123', $loan->fresh()->disbursement_receipt_number);
        $this->assertCount(12, $loan->fresh()->installments);
        $this->assertSame(1, Notification::where('user_id', $user->id)->count());
        $this->assertDatabaseHas('admin_audit_logs', [
            'action' => 'loan.disbursement_completed',
            'actor_name' => 'M-Pesa callback',
            'subject_id' => (string) $loan->id,
        ]);
    }

    public function test_withdrawal_is_completed_only_after_matching_b2c_payout(): void
    {
        [$user] = $this->activeLoan();
        $withdrawal = Saving::create([
            'user_id' => $user->id,
            'amount' => -500,
            'transaction_type' => 'withdrawal',
            'status' => 'approved',
            'checkout_request_id' => 'origin-456',
        ]);

        $this->postJson('/webhook/mpesa-b2c-callback', $this->successfulB2cCallback('origin-456', 500, 'B2C456'))
            ->assertOk();

        $this->assertSame('completed', $withdrawal->fresh()->status);
        $this->assertSame('B2C456', $withdrawal->fresh()->mpesa_receipt_number);
        $this->assertDatabaseHas('admin_audit_logs', [
            'action' => 'withdrawal.payout_completed',
            'actor_name' => 'M-Pesa callback',
            'subject_id' => (string) $withdrawal->id,
        ]);
    }

    public function test_mismatched_b2c_amount_does_not_activate_a_loan(): void
    {
        [, $loan] = $this->activeLoan();
        $loan->update([
            'status' => 'approved',
            'disbursement_status' => 'queued',
            'disbursement_request_id' => 'origin-789',
        ]);

        $this->postJson('/webhook/mpesa-b2c-callback', $this->successfulB2cCallback('origin-789', 999, 'B2C789'))
            ->assertOk();

        $this->assertSame('approved', $loan->fresh()->status);
        $this->assertSame('queued', $loan->fresh()->disbursement_status);
    }

    private function activeLoan(): array
    {
        $user = User::factory()->create([
            'role' => 'member',
            'status' => 'active',
            'phone_number' => '0712345678',
        ]);
        $loan = Loan::create([
            'user_id' => $user->id,
            'amount' => 1000,
            'balance' => 1120,
            'term_months' => 12,
            'type' => 'personal',
            'loan_type' => 'personal',
            'monthly_installment' => 93.33,
            'status' => 'active',
        ]);

        return [$user, $loan];
    }

    private function successfulCallback(string $checkoutRequestId, int $amount, string $receipt): array
    {
        return [
            'Body' => [
                'stkCallback' => [
                    'ResultCode' => 0,
                    'CheckoutRequestID' => $checkoutRequestId,
                    'ResultDesc' => 'The service request is processed successfully.',
                    'CallbackMetadata' => [
                        'Item' => [
                            ['Name' => 'Amount', 'Value' => $amount],
                            ['Name' => 'MpesaReceiptNumber', 'Value' => $receipt],
                        ],
                    ],
                ],
            ],
        ];
    }

    private function successfulB2cCallback(string $conversationId, int $amount, string $receipt): array
    {
        return [
            'Result' => [
                'ResultCode' => 0,
                'ResultDesc' => 'The service request is processed successfully.',
                'OriginatorConversationID' => $conversationId,
                'ResultParameters' => [
                    'ResultParameter' => [
                        ['Key' => 'TransactionAmount', 'Value' => $amount],
                        ['Key' => 'TransactionReceipt', 'Value' => $receipt],
                    ],
                ],
            ],
        ];
    }
}
