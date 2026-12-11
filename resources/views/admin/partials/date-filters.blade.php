<form method="GET" action="{{ url()->current() }}" class="mb-5 rounded-lg border border-gray-200 bg-white p-4 shadow-sm">
    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-5 xl:items-end">
        <div>
            <label for="date_from" class="mb-1 block text-sm font-medium text-gray-700">From</label>
            <input id="date_from" name="date_from" type="date" value="{{ request('date_from') }}" onchange="this.form.requestSubmit()"
                class="w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
        </div>
        <div>
            <label for="date_to" class="mb-1 block text-sm font-medium text-gray-700">To</label>
            <input id="date_to" name="date_to" type="date" value="{{ request('date_to') }}" onchange="this.form.requestSubmit()"
                class="w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
        </div>
        <div>
            <label for="month" class="mb-1 block text-sm font-medium text-gray-700">Month</label>
            <select id="month" name="month" onchange="this.form.requestSubmit()" class="w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                <option value="">All months</option>
                @foreach(range(1, 12) as $monthNumber)
                    <option value="{{ $monthNumber }}" @selected((string) request('month') === (string) $monthNumber)>
                        {{ \Illuminate\Support\Carbon::createFromDate(2000, $monthNumber, 1)->format('F') }}
                    </option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="year" class="mb-1 block text-sm font-medium text-gray-700">Year</label>
            <input id="year" name="year" type="number" min="1900" max="{{ now()->year + 1 }}" onchange="this.form.requestSubmit()"
                value="{{ request('year') }}" placeholder="All years"
                class="w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
        </div>
        <div class="flex gap-2">
            @if(request()->hasAny(['date_from', 'date_to', 'month', 'year']))
                <a href="{{ url()->current() }}" class="inline-flex min-h-10 items-center rounded-md border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">
                    Clear
                </a>
            @else
                <span class="inline-flex min-h-10 items-center px-2 text-sm text-gray-500">Filters update automatically</span>
            @endif
        </div>
    </div>
    <p class="mt-3 text-xs text-gray-500">All history is shown when no date filters are selected. Filters combine when used together.</p>
</form>
