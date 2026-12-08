<?php

namespace Tests\Feature;

use App\Models\Saving;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MpesaDepositTest extends TestCase
{
    use RefreshDatabase;

    public function test_deposit_is_credited_only_after_matching_stk_confirmation(): void
    {
        Http::fake([
            'https://sandbox.safaricom.co.ke/oauth/*' => Http::response(['access_token' => 'test-token']),
            'https://sandbox.safaricom.co.ke/mpesa/stkpush/*' => Http::response([
                'ResponseCode' => '0',
                'CheckoutRequestID' => 'deposit-checkout-1',
            ]),
        ]);
        $this->configureMpesa();
        $user = $this->member();

        $this->actingAs($user)
            ->post(route('savings.store'), [
                'amount' => 400,
                'phone_number' => '254712345678',
            ])
            ->assertRedirect(route('member.savings'));

        $saving = Saving::firstOrFail();
        $this->assertSame('pending', $saving->status);

        $this->postJson('/webhook/mpesa-callback', $this->successfulCallback('deposit-checkout-1', 400, 'DEP123'))
            ->assertOk();
        $this->postJson('/webhook/mpesa-callback', $this->successfulCallback('deposit-checkout-1', 400, 'DEP123'))
            ->assertOk();

        $this->assertSame('completed', $saving->fresh()->status);
        $this->assertSame('DEP123', $saving->fresh()->mpesa_receipt_number);
        $this->assertEquals(400, $user->availableSavings());
    }

    public function test_deposit_without_checkout_id_stays_in_reconciliation_state(): void
    {
        Http::fake([
            'https://sandbox.safaricom.co.ke/oauth/*' => Http::response(['access_token' => 'test-token']),
            'https://sandbox.safaricom.co.ke/mpesa/stkpush/*' => Http::response(['ResponseCode' => '0']),
        ]);
        $this->configureMpesa();

        $this->actingAs($this->member())
            ->post(route('savings.store'), [
                'amount' => 400,
                'phone_number' => '254712345678',
            ])
            ->assertSessionHasErrors('amount');

        $this->assertDatabaseHas('savings', [
            'amount' => 400,
            'status' => 'processing',
            'checkout_request_id' => null,
        ]);
    }

    public function test_mismatched_deposit_callback_does_not_credit_savings(): void
    {
        $user = $this->member();
        $saving = Saving::create([
            'user_id' => $user->id,
            'amount' => 400,
            'transaction_type' => 'deposit',
            'status' => 'pending',
            'checkout_request_id' => 'deposit-checkout-2',
        ]);

        $this->postJson('/webhook/mpesa-callback', $this->successfulCallback('deposit-checkout-2', 399, 'DEP456'))
            ->assertOk();

        $this->assertSame('pending', $saving->fresh()->status);
        $this->assertEquals(0, $user->availableSavings());
    }

    private function configureMpesa(): void
    {
        config([
            'services.mpesa.env' => 'sandbox',
            'services.mpesa.key' => 'key',
            'services.mpesa.secret' => 'secret',
            'services.mpesa.shortcode' => '123456',
            'services.mpesa.passkey' => 'passkey',
        ]);
    }

    private function member(): User
    {
        return User::factory()->create([
            'role' => 'member',
            'status' => 'active',
        ]);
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
}
