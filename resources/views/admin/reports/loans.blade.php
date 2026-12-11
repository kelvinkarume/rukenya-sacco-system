@extends('layouts.admin')

@section('content')

<div class="space-y-6">

    <!-- TITLE -->
    <div>
        <h1 class="text-2xl font-bold text-gray-800">
            Loan Reports
        </h1>
        <p class="text-gray-500 text-sm">
            Detailed report of all loans issued.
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
                    <th class="px-4 py-2 w-1/4 text-left">Disbursed At</th>
                </tr>
            </thead>
            <tbody>
                @foreach($loans as $index => $loan)
                <tr x-show="showAll || {{ $index }} < 6">
                    <td class="px-4 py-2 text-left">{{ $loan->id }}</td>
                    <td class="px-4 py-2 text-left">{{ $loan->user->name ?? 'N/A' }}</td>
                    <td class="px-4 py-2 text-left">KES {{ number_format($loan->amount) }}</td>
                    <td class="px-4 py-2 text-left">{{ $loan->status }}</td>
                    <td class="px-4 py-2 text-left">{{ $loan->disbursed_at->format('Y-m-d') }}</td>
                </tr>
                @endforeach
            </tbody>
        </table>
        @if($loans->count() > 6)
            <button type="button" @click="showAll = !showAll" :aria-expanded="showAll.toString()"
                    x-text="showAll ? 'Show fewer' : 'View all ({{ $loans->count() }})'"
                    class="mt-4 rounded border border-blue-700 px-4 py-2 text-sm font-semibold text-blue-700 hover:bg-blue-50">
                View all ({{ $loans->count() }})
            </button>
        @endif
    </div>

    <!-- CHART -->
    <div class="bg-white p-4 rounded shadow">
        <canvas id="loansChart"></canvas>
    </div>

</div>

<script>
    const ctx = document.getElementById('loansChart').getContext('2d');
    const loansChart = new Chart(ctx, {
        type: 'bar',
        data: {
            labels: @json($labels),
            datasets: [{
                label: 'Loans Issued',
                data: @json($data),
                backgroundColor: 'rgba(54, 162, 235, 0.2)',
                borderColor: 'rgba(54, 162, 235, 1)',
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
