@extends('layouts.admin')

@section('content')

<div class="space-y-6">

    <!-- TITLE -->
    <div>
        <h1 class="text-2xl font-bold text-gray-800">
            Overdue Loan Reports
        </h1>
        <p class="text-gray-500 text-sm">
            Unpaid installment amounts past their due date.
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
                    <th class="px-4 py-2 w-1/3 text-left">Member Name</th>
                    <th class="px-4 py-2 w-1/4 text-left">Loans Count</th>
                    <th class="px-4 py-2 w-1/4 text-left">Overdue Amount</th>
                </tr>
            </thead>
            <tbody>
                @foreach($overdueMembers as $index => $member)
                <tr x-show="showAll || {{ $index }} < 6">
                    <td class="px-4 py-2 text-left">{{ $member['name'] }}</td>
                    <td class="px-4 py-2 text-left">{{ $member['loans_count'] }}</td>
                    <td class="px-4 py-2 text-left text-red-600 font-semibold">KES {{ number_format($member['total_balance']) }}</td>
                </tr>
                @endforeach
            </tbody>
        </table>
        @if($overdueMembers->count() > 6)
            <button type="button" @click="showAll = !showAll" :aria-expanded="showAll.toString()"
                    x-text="showAll ? 'Show fewer' : 'View all ({{ $overdueMembers->count() }})'"
                    class="mt-4 rounded border border-blue-700 px-4 py-2 text-sm font-semibold text-blue-700 hover:bg-blue-50">
                View all ({{ $overdueMembers->count() }})
            </button>
        @endif
    </div>

    <!-- CHART -->
    <div class="bg-white p-4 rounded shadow">
        <canvas id="overdueChart"></canvas>
    </div>

</div>

<script>
    const ctx = document.getElementById('overdueChart').getContext('2d');
    const overdueChart = new Chart(ctx, {
        type: 'bar',
        data: {
            labels: @json($labels),
            datasets: [{
                label: 'Overdue Amount (KES)',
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
