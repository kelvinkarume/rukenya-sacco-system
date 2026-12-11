@extends('layouts.admin')

@section('content')

<div class="space-y-6">

    <!-- TITLE -->
    <div>
        <h1 class="text-2xl font-bold text-gray-800">
            Savings Report
        </h1>
        <p class="text-gray-500 text-sm">
            Detailed report of all savings deposits.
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
                    <th class="px-4 py-2 w-1/4 text-left">Confirmed At</th>
                </tr>
            </thead>
            <tbody>
                @foreach($savings as $index => $saving)
                <tr x-show="showAll || {{ $index }} < 6">
                    <td class="px-4 py-2 text-left">{{ $saving->id }}</td>
                    <td class="px-4 py-2 text-left">{{ $saving->user->name ?? 'N/A' }}</td>
                    <td class="px-4 py-2 text-left">KES {{ number_format($saving->amount) }}</td>
                    <td class="px-4 py-2 text-left">{{ ($saving->confirmed_at ?? $saving->created_at)->format('Y-m-d') }}</td>
                </tr>
                @endforeach
            </tbody>
        </table>
        @if($savings->count() > 6)
            <button type="button" @click="showAll = !showAll" :aria-expanded="showAll.toString()"
                    x-text="showAll ? 'Show fewer' : 'View all ({{ $savings->count() }})'"
                    class="mt-4 rounded border border-blue-700 px-4 py-2 text-sm font-semibold text-blue-700 hover:bg-blue-50">
                View all ({{ $savings->count() }})
            </button>
        @endif
    </div>

    <!-- CHART -->
    <div class="bg-white p-4 rounded shadow">
        <canvas id="savingsChart"></canvas>
    </div>

</div>

<script>
    const ctx = document.getElementById('savingsChart').getContext('2d');
    const savingsChart = new Chart(ctx, {
        type: 'bar',
        data: {
            labels: @json($labels),
            datasets: [{
                label: 'Savings Deposits',
                data: @json($data),
                backgroundColor: 'rgba(255, 206, 86, 0.2)',
                borderColor: 'rgba(255, 206, 86, 1)',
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
