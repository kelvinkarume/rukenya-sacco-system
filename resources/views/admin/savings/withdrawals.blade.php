@extends('layouts.admin')

@section('content')

<h1 class="mb-6 text-2xl font-bold text-gray-900">Withdrawal Requests</h1>

@include('admin.partials.date-filters')

<!-- Withdrawal Requests Table -->
<div class="bg-white rounded shadow overflow-x-auto">
    <table class="w-full text-sm">
        <caption class="sr-only">Member withdrawal requests awaiting review</caption>
        <thead>
            <tr class="border-b bg-gray-100">
                <th scope="col" class="p-4 text-left font-semibold">Member Name</th>
                <th scope="col" class="p-4 text-left font-semibold">Email</th>
                <th scope="col" class="p-4 text-left font-semibold">Amount (KES)</th>
                <th scope="col" class="p-4 text-left font-semibold">Requested Date</th>
                <th scope="col" class="p-4 text-left font-semibold">Status</th>
                <th scope="col" class="p-4 text-left font-semibold">Actions</th>
            </tr>
        </thead>
        <tbody>
            @forelse($withdrawals as $withdrawal)
                <tr class="border-b hover:bg-gray-50">
                    <td class="p-4 font-semibold">{{ $withdrawal->user->name }}</td>
                    <td class="p-4">{{ $withdrawal->user->email }}</td>
                    <td class="p-4 text-orange-600 font-bold">KES {{ number_format(abs($withdrawal->amount), 2) }}</td>
                    <td class="p-4 text-gray-600">{{ $withdrawal->created_at->format('d M Y - H:i') }}</td>
                    <td class="p-4">
                        <span class="px-3 py-1 rounded-full text-xs font-semibold bg-yellow-100 text-yellow-700">
                            Pending
                        </span>
                    </td>
                    <td class="p-4 flex gap-2">
                        <!-- Approve Button -->
                        <form action="{{ route('admin.savings.withdrawals.approve', $withdrawal->id) }}" method="POST" class="inline">
                            @csrf
                            <button type="submit"
                                    aria-label="Approve withdrawal for {{ $withdrawal->user->name }}"
                                    class="rounded bg-green-700 px-3 py-2 text-xs text-white transition hover:bg-green-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-green-700 focus-visible:ring-offset-2"
                                    onclick="return confirm('Approve withdrawal for {{ $withdrawal->user->name }}?')">
                                <i class="fas fa-check"></i> Approve
                            </button>
                        </form>

                        <!-- Reject Button -->
                        <form action="{{ route('admin.savings.withdrawals.reject', $withdrawal->id) }}" method="POST" class="inline">
                            @csrf
                            <button type="submit"
                                    aria-label="Reject withdrawal for {{ $withdrawal->user->name }}"
                                    class="rounded bg-red-700 px-3 py-2 text-xs text-white transition hover:bg-red-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-red-700 focus-visible:ring-offset-2"
                                    onclick="return confirm('Reject withdrawal for {{ $withdrawal->user->name }}?')">
                                <i class="fas fa-times"></i> Reject
                            </button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="6" class="p-6 text-center text-gray-500">
                        <i class="fas fa-inbox text-3xl mb-2 block text-gray-300"></i>
                        No pending withdrawal requests
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>

@endsection
