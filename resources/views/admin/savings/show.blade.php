@extends('layouts.admin')

@section('content')

<h2 class="text-2xl font-bold mb-6">
    {{ $member->name }} Savings History
</h2>

@include('admin.partials.date-filters')

@php
    $settledSavings = $member->savings->whereIn('status', ['completed', 'approved']);
    $confirmedDeposits = $member->savings->where('transaction_type', 'deposit')->where('status', 'completed');
    $lastDeposit = $confirmedDeposits->sortByDesc(fn ($saving) => $saving->confirmed_at ?? $saving->created_at)->first();
@endphp

<div class="bg-white p-6 rounded shadow">

    <!-- SUMMARY -->
    <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-6">

        <div class="p-4 bg-gray-50 rounded">
            <p class="text-gray-500 text-sm">Total Savings</p>
            <p class="text-xl font-bold text-green-600">
                KES {{ number_format($settledSavings->sum('amount'), 2) }}
            </p>
        </div>

        <div class="p-4 bg-gray-50 rounded">
            <p class="text-gray-500 text-sm">Number of Deposits</p>
            <p class="text-xl font-bold text-blue-600">
                {{ $confirmedDeposits->count() }}
            </p>
        </div>

        <div class="p-4 bg-gray-50 rounded">
            <p class="text-gray-500 text-sm">Last Deposit</p>
            <p class="text-xl font-bold text-gray-700">
                {{ $lastDeposit ? ($lastDeposit->confirmed_at ?? $lastDeposit->created_at)->format('d M Y') : 'N/A' }}
            </p>
        </div>

    </div>

    <!-- TABLE -->
    <div class="overflow-x-auto">
    <table class="w-full min-w-[560px] text-sm border">

        <thead>
            <tr class="bg-gray-100 border-b">
                <th class="p-3 text-left">Date</th>
                <th class="p-3 text-left">Transaction</th>
                <th class="p-3 text-left">Amount</th>
                <th class="p-3 text-left">Status</th>
            </tr>
        </thead>

        <tbody>

            @forelse($member->savings as $saving)
                <tr class="border-b hover:bg-gray-50">

                    <td class="p-3">
                        {{ ($saving->confirmed_at ?? $saving->created_at)->format('d M Y H:i') }}
                    </td>

                    <td class="p-3">{{ ucfirst($saving->transaction_type) }}</td>

                    <td class="p-3 font-semibold {{ $saving->amount < 0 ? 'text-red-600' : 'text-green-600' }}">
                        KES {{ number_format(abs($saving->amount), 2) }}
                    </td>

                    <td class="p-3">{{ ucfirst($saving->status) }}</td>

                </tr>
            @empty
                <tr>
                    <td colspan="4" class="p-3 text-center text-gray-500">
                        No savings found
                    </td>
                </tr>
            @endforelse

        </tbody>

    </table>
    </div>

</div>

@endsection
