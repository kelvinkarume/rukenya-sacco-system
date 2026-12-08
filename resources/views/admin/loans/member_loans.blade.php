@extends('layouts.admin')

@section('content')

<section class="overflow-hidden rounded-xl bg-white shadow">
    <div class="border-b border-gray-100 px-4 py-4 sm:px-6 sm:py-5">
        <h2 class="break-words text-lg font-bold text-gray-800 sm:text-xl">
            {{ $member->name }} Active Loans
        </h2>
    </div>

    <div class="space-y-3 p-4 lg:hidden">
        @forelse($loans as $loan)
            @php
                $nextInstallment = $loan->installments->first(fn ($installment) => $installment->status !== 'paid');
            @endphp

            <article class="rounded-lg border border-gray-200 p-4">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h3 class="font-semibold text-gray-800">Loan #{{ $loan->id }}</h3>
                    <span class="rounded-full bg-green-100 px-3 py-1 text-xs font-semibold text-green-700">
                        {{ ucfirst($loan->status) }}
                    </span>
                </div>

                <dl class="mt-4 grid grid-cols-2 gap-x-3 gap-y-4 text-sm">
                    <div>
                        <dt class="text-gray-500">Loan amount</dt>
                        <dd class="mt-1 font-semibold text-green-700">KES {{ number_format($loan->amount) }}</dd>
                    </div>
                    <div>
                        <dt class="text-gray-500">Balance</dt>
                        <dd class="mt-1 font-semibold text-red-600">KES {{ number_format($loan->balance) }}</dd>
                    </div>
                    <div>
                        <dt class="text-gray-500">Application date</dt>
                        <dd class="mt-1 text-gray-700">{{ $loan->created_at->format('d M Y') }}</dd>
                    </div>
                    <div>
                        <dt class="text-gray-500">Next installment</dt>
                        <dd class="mt-1 break-words text-gray-700">
                            @if($nextInstallment)
                                {{ $nextInstallment->due_date->format('d M Y') }}<br>
                                KES {{ number_format((float) $nextInstallment->amount - (float) $nextInstallment->paid_amount, 2) }}
                            @elseif($loan->status === 'active')
                                <span class="text-amber-700">Schedule requires reconciliation</span>
                            @else
                                —
                            @endif
                        </dd>
                    </div>
                </dl>

                <div class="mt-4 border-t border-gray-100 pt-3">
                    @if($loan->status === 'approved' && in_array($loan->disbursement_status, ['not_started', 'failed'], true))
                        <form method="POST" action="{{ route('admin.loans.disburse', $loan->id) }}">
                            @csrf
                            <button class="w-full rounded-lg bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-700 sm:w-auto">
                                Send M-Pesa payout
                            </button>
                        </form>
                    @elseif(in_array($loan->disbursement_status, ['processing', 'queued'], true))
                        <span class="text-sm font-medium text-amber-700">Payout processing</span>
                    @elseif($loan->disbursement_status === 'completed')
                        <span class="text-sm font-medium text-green-700">Payout confirmed</span>
                    @endif
                </div>
            </article>
        @empty
            <p class="rounded-lg border border-gray-200 px-4 py-6 text-center text-sm text-gray-500">
                No active loans found.
            </p>
        @endforelse
    </div>

    <div class="hidden overflow-x-auto lg:block">
        <table class="w-full min-w-[900px] text-sm">
            <thead>
                <tr class="border-b bg-gray-100 text-left">
                    <th class="whitespace-nowrap p-3">Loan ID</th>
                    <th class="whitespace-nowrap p-3">Loan Amount</th>
                    <th class="whitespace-nowrap p-3">Balance</th>
                    <th class="whitespace-nowrap p-3">Status</th>
                    <th class="whitespace-nowrap p-3">Date</th>
                    <th class="whitespace-nowrap p-3">Next Installment</th>
                    <th class="whitespace-nowrap p-3">Action</th>
                </tr>
            </thead>
            <tbody>
                @forelse($loans as $loan)
                    @php
                        $nextInstallment = $loan->installments->first(fn ($installment) => $installment->status !== 'paid');
                    @endphp
                    <tr class="border-b last:border-b-0">
                        <td class="whitespace-nowrap p-3">#{{ $loan->id }}</td>
                        <td class="whitespace-nowrap p-3 font-semibold text-green-600">KES {{ number_format($loan->amount) }}</td>
                        <td class="whitespace-nowrap p-3 font-semibold text-red-600">KES {{ number_format($loan->balance) }}</td>
                        <td class="whitespace-nowrap p-3">
                            <span class="rounded-full bg-green-100 px-3 py-1 text-xs font-semibold text-green-700">
                                {{ ucfirst($loan->status) }}
                            </span>
                        </td>
                        <td class="whitespace-nowrap p-3 text-gray-500">{{ $loan->created_at->format('d M Y') }}</td>
                        <td class="p-3">
                            @if($nextInstallment)
                                {{ $nextInstallment->due_date->format('d M Y') }}:
                                KES {{ number_format((float) $nextInstallment->amount - (float) $nextInstallment->paid_amount, 2) }}
                            @elseif($loan->status === 'active')
                                <span class="text-amber-700">Schedule requires reconciliation</span>
                            @else
                                —
                            @endif
                        </td>
                        <td class="whitespace-nowrap p-3">
                            @if($loan->status === 'approved' && in_array($loan->disbursement_status, ['not_started', 'failed'], true))
                                <form method="POST" action="{{ route('admin.loans.disburse', $loan->id) }}">
                                    @csrf
                                    <button class="rounded bg-blue-600 px-3 py-2 text-sm text-white hover:bg-blue-700">Send M-Pesa payout</button>
                                </form>
                            @elseif(in_array($loan->disbursement_status, ['processing', 'queued'], true))
                                <span class="text-amber-700">Payout processing</span>
                            @elseif($loan->disbursement_status === 'completed')
                                <span class="text-green-700">Payout confirmed</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="p-6 text-center text-gray-500">No active loans found.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>

@endsection
