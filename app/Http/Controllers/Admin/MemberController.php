<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Loan;
use App\Models\LoanPayment;
use App\Models\Saving;
use App\Models\User;
use App\Services\AdminAuditLogger;
use App\Support\AdminDateFilter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MemberController extends AdminController
{
    public function __construct(private AdminAuditLogger $auditLogger)
    {
        $this->shareNotifications();
    }
    // VIEW ALL MEMBERS
    public function index(Request $request)
    {
        $filter = new AdminDateFilter($request);
        $filter->values();
        $query = User::where('role', 'member');
        $filter->apply($query, 'created_at');
        $members = $query->latest()->get();

        return view('admin.members.index', compact('members'));
    }

    // VIEW SINGLE MEMBER DETAILS
    public function show(Request $request, $id)
    {
        $member = User::findOrFail($id);
        $filter = new AdminDateFilter($request);
        $filter->values();

        $loansQuery = Loan::where('user_id', $member->id);
        $filter->apply($loansQuery, 'created_at');
        $loans = $loansQuery->latest()->get();

        $savingsQuery = Saving::where('user_id', $member->id);
        $filter->apply($savingsQuery, 'savings.confirmed_at', 'savings.created_at');
        $savings = $savingsQuery->orderByDesc('confirmed_at')->orderByDesc('created_at')->get();

        $paymentsQuery = LoanPayment::where('user_id', $member->id);
        $filter->apply($paymentsQuery, 'loan_payments.confirmed_at', 'loan_payments.created_at');
        $loanPayments = $paymentsQuery->orderByDesc('confirmed_at')->orderByDesc('created_at')->get();

        return view('admin.members.show', compact('member', 'loans', 'savings', 'loanPayments'));
    }

    // TOGGLE MEMBER STATUS (ACTIVE / INACTIVE)
    public function toggleStatus(Request $request, $id)
    {
        DB::transaction(function () use ($request, $id) {
            $member = User::where('role', 'member')->lockForUpdate()->findOrFail($id);
            $previousStatus = $member->status;
            $member->status = $previousStatus === 'active' ? 'inactive' : 'active';
            $member->save();

            $this->auditLogger->record(
                $request,
                'member.status_changed',
                'success',
                'Changed a member account status.',
                $member,
                ['status' => ['from' => $previousStatus, 'to' => $member->status]]
            );
        });

        return redirect()->back()->with('success', 'Member status updated successfully.');
    }
}