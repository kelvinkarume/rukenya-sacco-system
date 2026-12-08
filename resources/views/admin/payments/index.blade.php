@extends('layouts.admin')

@section('content')

<div class="space-y-5">
    <div>
        <h1 class="text-2xl font-bold text-gray-800">Loan Payment Ledger</h1>
        <p class="text-sm text-gray-500">Confirmed receipts, pending transactions, failures, and legacy payments under review.</p>
    </div>

    @include('admin.partials.date-filters')

    <div class="rounded-lg border border-gray-200 bg-white p-4 shadow-sm">
        <p class="text-sm text-gray-500">Confirmed repayments in selected period</p>
        <p class="mt-1 text-2xl font-bold text-green-700">KES {{ number_format($totalPaid, 2) }}</p>
    </div>

    <div class="overflow-x-auto rounded-lg bg-white shadow">
        <table class="w-full min-w-[760px] text-sm">
            <thead>
                <tr class="border-b bg-gray-100 text-left">
                    <th class="p-3">Member</th>
                    <th class="p-3">Loan</th>
                    <th class="p-3">Amount</th>
                    <th class="p-3">M-Pesa Receipt</th>
                    <th class="p-3">Status</th>
                    <th class="p-3">Transaction Date</th>
                </tr>
            </thead>
            <tbody>
                @forelse($payments as $payment)
                    @php
                        $statusClass = match ($payment->status) {
                            'completed' => 'bg-green-100 text-green-700',
                            'failed' => 'bg-red-100 text-red-700',
                            'processing', 'pending' => 'bg-blue-100 text-blue-700',
                            default => 'bg-amber-100 text-amber-800',
                        };
                    @endphp
                    <tr class="border-b last:border-b-0">
                        <td class="p-3">{{ $payment->user->name ?? 'Unknown member' }}</td>
                        <td class="p-3">#{{ $payment->loan_id }}</td>
                        <td class="whitespace-nowrap p-3">KES {{ number_format($payment->amount, 2) }}</td>
                        <td class="p-3">{{ $payment->mpesa_receipt_number ?? '—' }}</td>
                        <td class="p-3">
                            <span class="rounded-full px-2.5 py-1 text-xs font-semibold {{ $statusClass }}">
                                {{ str_replace('_', ' ', ucfirst($payment->status ?? 'pending review')) }}
                            </span>
                        </td>
                        <td class="whitespace-nowrap p-3">
                            {{ ($payment->confirmed_at ?? $payment->created_at)->format('d M Y H:i') }}
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="p-6 text-center text-gray-500">No loan payment records match these filters.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div>{{ $payments->links() }}</div>
</div>

@endsection
