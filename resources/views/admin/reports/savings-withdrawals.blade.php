@extends('layouts.admin')

@section('content')

<div class="space-y-6">

    <!-- TITLE -->
    <div>
        <h1 class="text-2xl font-bold text-gray-800">
            Savings Withdrawals Report
        </h1>
        <p class="text-gray-500 text-sm">
            Completed withdrawals confirmed by M-Pesa.
        </p>
    </div>

    @include('admin.partials.date-filters')

    <div class="flex flex-wrap gap-2">
        <a href="{{ request()->fullUrlWithQuery(['export' => 'pdf']) }}" class="rounded bg-red-500 px-4 py-2 text-white">Export PDF</a>
        <a href="{{ request()->fullUrlWithQuery(['export' => 'csv']) }}" class="rounded bg-green-500 px-4 py-2 text-white">Export CSV</a>
    </div>

    <!-- TABLE -->
    <div x-data="{ showAll: false }" class="bg-white p-4 rounded shadow overflow-x-auto">
        <table class="w-full table-fixed">
            <thead>
                <tr class="bg-gray-100">
                    <th class="px-4 py-2 w-16 text-left">ID</th>
                    <th class="px-4 py-2 w-1/4 text-left">Member Name</th>
                    <th class="px-4 py-2 w-1/4 text-left">Amount</th>
                    <th class="px-4 py-2 w-1/4 text-left">Status</th>
                    <th class="px-4 py-2 w-1/4 text-left">Created At</th>
                </tr>
            </thead>
            <tbody>
                @foreach($withdrawals as $index => $withdrawal)
                <tr x-show="showAll || {{ $index }} < 6">
                    <td class="px-4 py-2 text-left">{{ $withdrawal->id }}</td>
                    <td class="px-4 py-2 text-left">{{ $withdrawal->user->name ?? 'N/A' }}</td>
                    <td class="px-4 py-2 text-left">KES {{ number_format($withdrawal->amount) }}</td>
                    <td class="px-4 py-2 text-left">
                        <span class="px-2 py-1 rounded text-xs font-medium
                            {{ $withdrawal->status == 'approved' ? 'bg-green-100 text-green-800' :
                               ($withdrawal->status == 'pending' ? 'bg-yellow-100 text-yellow-800' :
                               ($withdrawal->status == 'rejected' ? 'bg-red-100 text-red-800' : 'bg-gray-100 text-gray-800')) }}">
                            {{ ucfirst($withdrawal->status) }}
                        </span>
                    </td>
                    <td class="px-4 py-2 text-left">{{ ($withdrawal->confirmed_at ?? $withdrawal->created_at)->format('Y-m-d') }}</td>
                </tr>
                @endforeach
            </tbody>
        </table>
        @if($withdrawals->count() > 6)
            <button type="button" @click="showAll = !showAll" :aria-expanded="showAll.toString()"
                    x-text="showAll ? 'Show fewer' : 'View all ({{ $withdrawals->count() }})'"
                    class="mt-4 rounded border border-blue-700 px-4 py-2 text-sm font-semibold text-blue-700 hover:bg-blue-50">
                View all ({{ $withdrawals->count() }})
            </button>
        @endif
    </div>

    <!-- CHART -->
    <div class="bg-white p-4 rounded shadow">
        <canvas id="withdrawalsChart"></canvas>
    </div>

</div>

<script>
    const ctx = document.getElementById('withdrawalsChart').getContext('2d');
    const withdrawalsChart = new Chart(ctx, {
        type: 'bar',
        data: {
            labels: @json($labels),
            datasets: [{
                label: 'Approved Withdrawals',
                data: @json($data),
                backgroundColor: 'rgba(255, 99, 132, 0.2)',
                borderColor: 'rgba(255, 99, 132, 1)',
                borderWidth: 1
            }]
        },
        options: {
            scales: {
                y: {
                    beginAtZero: true
                }
            }
        }
    });
</script>

@endsection
