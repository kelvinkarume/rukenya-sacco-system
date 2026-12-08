<?php

namespace Tests\Feature;

use App\Models\Loan;
use App\Models\LoanPayment;
use App\Models\Saving;
use App\Services\LoanInterestCalculator;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class AdminDateFilterTest extends TestCase
{
    use RefreshDatabase;

    public function test_savings_report_filters_by_confirmation_date_and_only_counts_settled_deposits(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $member = User::factory()->create(['role' => 'member', 'status' => 'active']);

        Saving::create([
            'user_id' => $member->id,
            'amount' => 100,
            'transaction_type' => 'deposit',
            'status' => 'completed',
            'confirmed_at' => Carbon::parse('2025-02-12 10:00:00'),
        ]);
        Saving::create([
            'user_id' => $member->id,
            'amount' => 200,
            'transaction_type' => 'deposit',
            'status' => 'completed',
            'confirmed_at' => Carbon::parse('2025-03-12 10:00:00'),
        ]);
        Saving::create([
            'user_id' => $member->id,
            'amount' => -50,
            'transaction_type' => 'withdrawal',
            'status' => 'completed',
            'confirmed_at' => Carbon::parse('2025-02-14 10:00:00'),
        ]);
        Saving::create([
            'user_id' => $member->id,
            'amount' => 500,
            'transaction_type' => 'deposit',
            'status' => 'pending',
            'created_at' => Carbon::parse('2025-02-15 10:00:00'),
        ]);

        $filters = [
                'date_from' => '2025-02-01',
                'date_to' => '2025-02-28',
            ];

        $this->actingAs($admin)
            ->get(route('admin.reports.savings', $filters))
            ->assertOk()
            ->assertSee('KES 100')
            ->assertDontSee('KES 200')
            ->assertDontSee('KES 500')
            ->assertDontSee('KES -50');

        $csv = $this->get(route('admin.reports.savings', $filters + ['export' => 'csv']))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('confirmed_at', $csv);
        $this->assertStringContainsString('100', $csv);
        $this->assertStringNotContainsString('200', $csv);
    }

    public function test_loan_report_uses_disbursement_date_and_excludes_undisbursed_approvals(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $member = User::factory()->create(['role' => 'member', 'status' => 'active']);

        Loan::create([
            'user_id' => $member->id,
            'amount' => 1000,
            'balance' => 1120,
            'term_months' => 12,
            'type' => 'personal',
            'loan_type' => 'personal',
            'monthly_installment' => 93.33,
            'status' => 'active',
            'disbursed_at' => Carbon::parse('2025-02-12 10:00:00'),
        ]);
        Loan::create([
            'user_id' => $member->id,
            'amount' => 2000,
            'balance' => 2240,
            'term_months' => 12,
            'type' => 'personal',
            'loan_type' => 'personal',
            'monthly_installment' => 186.67,
            'status' => 'approved',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.reports.loans', [
                'month' => 2,
                'year' => 2025,
            ]))
            ->assertOk()
            ->assertSee('KES 1,000')
            ->assertDontSee('KES 2,000');
    }

    public function test_realized_interest_ignores_unconfirmed_payments_and_obeys_contract_cap(): void
    {
        $member = User::factory()->create(['role' => 'member', 'status' => 'active']);
        $loan = Loan::create([
            'user_id' => $member->id,
            'amount' => 1000,
            'balance' => 0,
            'term_months' => 12,
            'type' => 'personal',
            'loan_type' => 'personal',
            'monthly_installment' => 93.33,
            'status' => 'completed',
        ]);
        LoanPayment::create([
            'user_id' => $member->id,
            'loan_id' => $loan->id,
            'amount' => 1300,
            'balance_after' => 0,
            'method' => 'mpesa',
            'status' => 'completed',
            'confirmed_at' => Carbon::parse('2025-02-12 10:00:00'),
        ]);
        LoanPayment::create([
            'user_id' => $member->id,
            'loan_id' => $loan->id,
            'amount' => 1000,
            'balance_after' => 0,
            'method' => 'mpesa',
            'status' => 'pending_review',
        ]);

        $this->assertSame(12000, app(LoanInterestCalculator::class)->realizedOnCompletedLoan($loan));
    }

    public function test_repayment_report_filters_by_confirmation_date_not_stk_request_date(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $member = User::factory()->create(['role' => 'member', 'status' => 'active']);
        $loan = Loan::create([
            'user_id' => $member->id,
            'amount' => 1000,
            'balance' => 1120,
            'term_months' => 12,
            'type' => 'personal',
            'loan_type' => 'personal',
            'monthly_installment' => 93.33,
            'status' => 'active',
        ]);
        $payment = LoanPayment::create([
            'user_id' => $member->id,
            'loan_id' => $loan->id,
            'amount' => 100,
            'balance_after' => 1120,
            'method' => 'mpesa',
            'status' => 'completed',
            'confirmed_at' => Carbon::parse('2025-02-12 10:00:00'),
        ]);
        $payment->forceFill(['created_at' => Carbon::parse('2025-01-31 23:59:00')])->save();

        $this->actingAs($admin)
            ->get(route('admin.reports.repayments', [
                'month' => 2,
                'year' => 2025,
            ]))
            ->assertOk()
            ->assertSee('KES 100')
            ->assertSee('Feb 2025');
    }

    public function test_date_filter_rejects_a_reversed_date_range(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);

        $this->actingAs($admin)
            ->get(route('admin.reports.loans', [
                'date_from' => '2025-03-01',
                'date_to' => '2025-02-01',
            ]))
            ->assertSessionHasErrors('date_to');
    }
}
