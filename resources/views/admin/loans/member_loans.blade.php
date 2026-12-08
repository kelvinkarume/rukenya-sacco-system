@extends('layouts.admin')

@section('content')

@include('admin.partials.date-filters')

<section aria-labelledby="member-loans-title" class="overflow-hidden rounded-xl bg-white shadow">
    <div class="border-b border-gray-100 px-4 py-4 sm:px-6 sm:py-5">
        <h1 id="member-loans-title" class="break-words text-xl font-bold text-gray-900 sm:text-2xl">
            Loans for {{ $member->name }}
        </h1>
    </div>

    <div class="space-y-3 p-4 lg:hidden">
        @forelse($loans as $loan)
            @php
                $nextInstallment = $loan->installments->first(fn ($installment) => $installment->status !== 'paid');
            @endphp

            <article aria-labelledby="loan-card-title-{{ $loan->id }}" class="rounded-lg border border-gray-200 p-4">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 id="loan-card-title-{{ $loan->id }}" class="font-semibold text-gray-900">Loan #{{ $loan->id }}</h2>
                    <span class="rounded-full bg-green-100 px-3 py-1 text-xs font-semibold text-green-800">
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
                                <span class="text-amber-800">Schedule requires reconciliation</span>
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
                            <button type="submit" aria-label="Send M-Pesa payout for loan {{ $loan->id }}" class="w-full rounded-lg bg-blue-700 px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 focus-visible:ring-offset-2 sm:w-auto">
                                Send payout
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
            <p class="rounded-lg border border-gray-200 px-4 py-6 text-center text-sm text-gray-700">
                No loans found for this member and selected date filters.
            </p>
        @endforelse
    </div>

    <div class="hidden overflow-x-auto lg:block">
        <table class="w-full min-w-[900px] text-sm">
            <caption class="sr-only">Loans for {{ $member->name }}, including status, balances, due dates, and available actions</caption>
            <thead>
                <tr class="border-b bg-gray-100 text-left">
                    <th scope="col" class="whitespace-nowrap p-3">Loan ID</th>
                    <th scope="col" class="whitespace-nowrap p-3">Loan Amount</th>
                    <th scope="col" class="whitespace-nowrap p-3">Balance</th>
                    <th scope="col" class="whitespace-nowrap p-3">Status</th>
                    <th scope="col" class="whitespace-nowrap p-3">Application Date</th>
                    <th scope="col" class="whitespace-nowrap p-3">Next Installment</th>
                    <th scope="col" class="whitespace-nowrap p-3">Action</th>
                </tr>
            </thead>
            <tbody>
                @forelse($loans as $loan)
                    @php
                        $nextInstallment = $loan->installments->first(fn ($installment) => $installment->status !== 'paid');
                    @endphp
                    <tr class="border-b last:border-b-0">
                        <th scope="row" class="whitespace-nowrap p-3 font-medium">#{{ $loan->id }}</th>
                        <td class="whitespace-nowrap p-3 font-semibold text-green-600">KES {{ number_format($loan->amount) }}</td>
                        <td class="whitespace-nowrap p-3 font-semibold text-red-600">KES {{ number_format($loan->balance) }}</td>
                        <td class="whitespace-nowrap p-3">
                            <span class="rounded-full bg-green-100 px-3 py-1 text-xs font-semibold text-green-800">
                                {{ ucfirst($loan->status) }}
                            </span>
                        </td>
                        <td class="whitespace-nowrap p-3 text-gray-500">{{ $loan->created_at->format('d M Y') }}</td>
                        <td class="p-3">
                            @if($nextInstallment)
                                {{ $nextInstallment->due_date->format('d M Y') }}:
                                KES {{ number_format((float) $nextInstallment->amount - (float) $nextInstallment->paid_amount, 2) }}
                            @elseif($loan->status === 'active')
                                <span class="text-amber-800">Schedule requires reconciliation</span>
                            @else
                                —
                            @endif
                        </td>
                        <td class="whitespace-nowrap p-3">
                            @if($loan->status === 'approved' && in_array($loan->disbursement_status, ['not_started', 'failed'], true))
                                <form method="POST" action="{{ route('admin.loans.disburse', $loan->id) }}">
                                    @csrf
                                    <button type="submit" aria-label="Send M-Pesa payout for loan {{ $loan->id }}" class="rounded bg-blue-700 px-3 py-2 text-sm font-semibold text-white hover:bg-blue-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 focus-visible:ring-offset-2">Send payout</button>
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
                        <td colspan="7" class="p-6 text-center text-gray-700">No loans found for this member and selected date filters.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>

@endsection
