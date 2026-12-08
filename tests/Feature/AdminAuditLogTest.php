<?php

namespace Tests\Feature;

use App\Models\AdminAuditLog;
use App\Models\Loan;
use App\Models\Saving;
use App\Models\User;
use App\Services\MpesaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use LogicException;
use Tests\TestCase;

class AdminAuditLogTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_member_status_change_is_logged_with_actor_target_and_safe_changes(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $member = User::factory()->create(['role' => 'member', 'status' => 'active']);

        $this->actingAs($admin)
            ->post(route('admin.members.toggle', $member->id))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('users', ['id' => $member->id, 'status' => 'inactive']);
        $auditLog = AdminAuditLog::where('action', 'member.status_changed')->sole();

        $this->assertSame($admin->id, $auditLog->actor_id);
        $this->assertSame('User', $auditLog->subject_type);
        $this->assertSame((string) $member->id, $auditLog->subject_id);
        $this->assertSame([
            'status' => ['from' => 'active', 'to' => 'inactive'],
        ], $auditLog->changes);
    }

    public function test_settings_audit_records_changed_field_names_without_setting_values(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);

        $this->actingAs($admin)
            ->post(route('admin.settings.save'), ['interest_rate' => '14%'])
            ->assertSessionHas('success');

        $auditLog = AdminAuditLog::where('action', 'settings.updated')->sole();

        $this->assertSame(['fields' => ['interest_rate']], $auditLog->changes);
        $this->assertStringNotContainsString('14%', json_encode($auditLog->changes));
    }

    public function test_settings_request_without_supported_fields_is_blocked_and_audited(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);

        $this->actingAs($admin)
            ->post(route('admin.settings.save'), ['unsupported' => 'value'])
            ->assertSessionHasErrors('settings');

        $this->assertDatabaseHas('admin_audit_logs', [
            'actor_id' => $admin->id,
            'action' => 'settings.update',
            'outcome' => 'blocked',
        ]);
    }

    public function test_loan_approval_is_audited_and_notified_in_the_same_action(): void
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
            'status' => 'pending',
        ]);

        $this->actingAs($admin)
            ->post(route('admin.loans.approve', $loan->id))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('loans', ['id' => $loan->id, 'status' => 'approved']);
        $this->assertDatabaseHas('admin_audit_logs', [
            'actor_id' => $admin->id,
            'action' => 'loan.approved',
            'subject_type' => 'Loan',
            'subject_id' => (string) $loan->id,
        ]);
        $this->assertDatabaseHas('notifications', [
            'user_id' => $member->id,
            'type' => 'loan_approved',
        ]);
    }

    public function test_loan_payout_initiation_is_audited_and_the_member_is_told_to_wait_for_confirmation(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $member = User::factory()->create([
            'role' => 'member',
            'status' => 'active',
            'phone_number' => '0712345678',
        ]);
        $loan = Loan::create([
            'user_id' => $member->id,
            'amount' => 1000,
            'balance' => 1120,
            'term_months' => 12,
            'type' => 'personal',
            'loan_type' => 'personal',
            'monthly_installment' => 93.33,
            'status' => 'approved',
            'disbursement_status' => 'not_started',
        ]);

        $mpesa = \Mockery::mock(MpesaService::class);
        $mpesa->shouldReceive('b2cDisburse')
            ->once()
            ->with($member->phone_number, 1000, 'Sacco Loan-'.$loan->id)
            ->andReturn(['ResponseCode' => '0', 'ConversationID' => 'provider-123']);
        $this->app->instance(MpesaService::class, $mpesa);

        $this->actingAs($admin)
            ->post(route('admin.loans.disburse', $loan->id))
            ->assertSessionHas('success');

        $this->assertSame('queued', $loan->fresh()->disbursement_status);
        $this->assertDatabaseHas('admin_audit_logs', [
            'action' => 'loan.disbursement_requested',
            'subject_id' => (string) $loan->id,
        ]);
        $this->assertDatabaseHas('admin_audit_logs', [
            'action' => 'loan.disbursement_accepted',
            'subject_id' => (string) $loan->id,
        ]);
        $this->assertDatabaseHas('notifications', [
            'user_id' => $member->id,
            'type' => 'loan_disbursement_processing',
        ]);
    }

    public function test_withdrawal_rejection_is_audited_and_the_member_is_notified(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $member = User::factory()->create(['role' => 'member', 'status' => 'active']);
        $withdrawal = Saving::create([
            'user_id' => $member->id,
            'amount' => -100,
            'transaction_type' => 'withdrawal',
            'status' => 'pending',
        ]);

        $this->actingAs($admin)
            ->post(route('admin.savings.withdrawals.reject', $withdrawal->id))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('savings', ['id' => $withdrawal->id, 'status' => 'rejected']);
        $this->assertDatabaseHas('admin_audit_logs', [
            'actor_id' => $admin->id,
            'action' => 'withdrawal.rejected',
            'subject_type' => 'Saving',
            'subject_id' => (string) $withdrawal->id,
        ]);
        $this->assertDatabaseHas('notifications', [
            'user_id' => $member->id,
            'type' => 'withdrawal_rejected',
        ]);
    }

    public function test_admin_audit_page_is_authorized_and_filters_by_date_and_outcome(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $member = User::factory()->create(['role' => 'member', 'status' => 'active']);

        AdminAuditLog::create([
            'actor_id' => $admin->id,
            'action' => 'loan.approved',
            'outcome' => 'success',
            'subject_type' => 'Loan',
            'subject_id' => '12',
            'description' => 'Approved a loan application.',
            'created_at' => Carbon::parse('2025-02-12 10:00:00'),
        ]);
        AdminAuditLog::create([
            'actor_id' => $admin->id,
            'action' => 'loan.rejected',
            'outcome' => 'success',
            'subject_type' => 'Loan',
            'subject_id' => '13',
            'description' => 'Rejected a loan application.',
            'created_at' => Carbon::parse('2025-01-12 10:00:00'),
        ]);
        AdminAuditLog::create([
            'actor_id' => $admin->id,
            'action' => 'loan.approval',
            'outcome' => 'blocked',
            'subject_type' => 'Loan',
            'subject_id' => '12',
            'description' => 'Approval was blocked because the loan was not pending.',
            'created_at' => Carbon::parse('2025-02-13 10:00:00'),
        ]);

        $this->actingAs($admin)
            ->get(route('admin.audit-logs', ['month' => 2, 'year' => 2025, 'outcome' => 'success', 'search' => '12']))
            ->assertOk()
            ->assertSee('loan.approved')
            ->assertDontSee('loan.rejected')
            ->assertDontSee('loan.approval');

        $this->actingAs($member)
            ->get(route('admin.audit-logs'))
            ->assertForbidden();
    }

    public function test_admin_audit_entries_cannot_be_updated_or_deleted_through_the_model(): void
    {
        $auditLog = AdminAuditLog::create([
            'action' => 'test.event',
            'outcome' => 'success',
            'description' => 'Test entry.',
        ]);

        try {
            $auditLog->update(['description' => 'Changed entry.']);
            $this->fail('Expected audit updates to be rejected.');
        } catch (LogicException $exception) {
            $this->assertSame('Admin audit entries cannot be changed.', $exception->getMessage());
        }

        try {
            $auditLog->delete();
            $this->fail('Expected audit deletion to be rejected.');
        } catch (LogicException $exception) {
            $this->assertSame('Admin audit entries cannot be deleted.', $exception->getMessage());
        }
    }

    public function test_audit_record_survives_actor_deletion(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $auditLog = AdminAuditLog::create([
            'actor_id' => $admin->id,
            'actor_name' => $admin->name,
            'action' => 'member.status_changed',
            'outcome' => 'success',
            'description' => 'Changed a member account status.',
        ]);

        $admin->delete();

        $this->assertDatabaseHas('admin_audit_logs', [
            'id' => $auditLog->id,
            'actor_id' => $admin->id,
            'actor_name' => $admin->name,
        ]);
    }
}
