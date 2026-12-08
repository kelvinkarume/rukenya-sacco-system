@extends('layouts.admin')

@section('content')
<div class="space-y-6">
    <header>
        <h1 class="text-2xl font-bold text-gray-900">Admin audit log</h1>
        <p class="mt-1 text-sm text-gray-600">
            Review administrative changes and their outcomes. Read-only actions are not recorded.
        </p>
    </header>

    <form method="GET" action="{{ route('admin.audit-logs') }}" class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <div>
                <label for="audit-search" class="mb-1 block text-sm font-medium text-gray-700">Search</label>
                <input id="audit-search" name="search" type="search" value="{{ $filters['search'] ?? '' }}"
                    placeholder="Actor, target, description or IP"
                    class="w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
            </div>
            <div>
                <label for="audit-action" class="mb-1 block text-sm font-medium text-gray-700">Action</label>
                <input id="audit-action" name="action" type="search" value="{{ $filters['action'] ?? '' }}"
                    placeholder="For example loan.approved"
                    class="w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
            </div>
            <div>
                <label for="audit-outcome" class="mb-1 block text-sm font-medium text-gray-700">Outcome</label>
                <select id="audit-outcome" name="outcome" class="w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                    <option value="">All outcomes</option>
                    @foreach(['success' => 'Successful', 'blocked' => 'Blocked', 'failed' => 'Failed', 'uncertain' => 'Uncertain', 'no_change' => 'No change'] as $value => $label)
                        <option value="{{ $value }}" @selected(($filters['outcome'] ?? '') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="audit-date-from" class="mb-1 block text-sm font-medium text-gray-700">From</label>
                <input id="audit-date-from" name="date_from" type="date" value="{{ $filters['date_from'] ?? '' }}"
                    class="w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
            </div>
            <div>
                <label for="audit-date-to" class="mb-1 block text-sm font-medium text-gray-700">To</label>
                <input id="audit-date-to" name="date_to" type="date" value="{{ $filters['date_to'] ?? '' }}"
                    class="w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
            </div>
            <div>
                <label for="audit-month" class="mb-1 block text-sm font-medium text-gray-700">Month</label>
                <select id="audit-month" name="month" class="w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                    <option value="">All months</option>
                    @foreach(range(1, 12) as $monthNumber)
                        <option value="{{ $monthNumber }}" @selected((string) ($filters['month'] ?? '') === (string) $monthNumber)>
                            {{ \Illuminate\Support\Carbon::createFromDate(2000, $monthNumber, 1)->format('F') }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="audit-year" class="mb-1 block text-sm font-medium text-gray-700">Year</label>
                <input id="audit-year" name="year" type="number" min="1900" max="{{ now()->year + 1 }}"
                    value="{{ $filters['year'] ?? '' }}" placeholder="All years"
                    class="w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
            </div>
            <div class="flex items-end gap-2">
                <button type="submit" class="min-h-10 flex-1 rounded-md bg-blue-700 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-800 focus:outline-none focus:ring-2 focus:ring-blue-700 focus:ring-offset-2">
                    Apply filters
                </button>
                <a href="{{ route('admin.audit-logs') }}" class="inline-flex min-h-10 items-center rounded-md border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-blue-700 focus:ring-offset-2">
                    Clear
                </a>
            </div>
        </div>
        <p class="mt-3 text-xs text-gray-600">No date filters shows all retained audit history. Filters combine.</p>
    </form>

    <section aria-labelledby="audit-results-heading" class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
        <div class="border-b border-gray-200 px-4 py-3 sm:px-6">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 id="audit-results-heading" class="font-semibold text-gray-900">Audit events</h2>
                <p role="status" aria-live="polite" class="text-sm text-gray-600">{{ number_format($auditLogs->total()) }} events found</p>
            </div>
        </div>

        <div class="divide-y divide-gray-200 lg:hidden">
            @forelse($auditLogs as $log)
                <article class="space-y-2 p-4">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h3 class="font-semibold text-gray-900">{{ $log->action }}</h3>
                        <span class="rounded-full px-2.5 py-1 text-xs font-semibold
                            {{ match($log->outcome) {
                                'success' => 'bg-green-100 text-green-800',
                                'blocked' => 'bg-amber-100 text-amber-900',
                                'uncertain' => 'bg-orange-100 text-orange-900',
                                'no_change' => 'bg-gray-100 text-gray-800',
                                default => 'bg-red-100 text-red-800',
                            } }}">
                            {{ str_replace('_', ' ', ucfirst($log->outcome)) }}
                        </span>
                    </div>
                    <p class="text-sm text-gray-700">{{ $log->description }}</p>
                    <dl class="grid grid-cols-2 gap-3 text-sm">
                        <div>
                            <dt class="text-gray-500">Administrator</dt>
                            <dd class="break-words font-medium text-gray-900">{{ $log->actor_name ?? $log->actor?->name ?? 'Deleted/unknown account' }}</dd>
                        </div>
                        <div>
                            <dt class="text-gray-500">Target</dt>
                            <dd class="break-words text-gray-900">{{ $log->subject_type ? $log->subject_type . ' #' . $log->subject_id : '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-gray-500">Time</dt>
                            <dd><time datetime="{{ $log->created_at->toIso8601String() }}">{{ $log->created_at->format('d M Y, H:i:s') }}</time></dd>
                        </div>
                        <div>
                            <dt class="text-gray-500">IP address</dt>
                            <dd class="break-all">{{ $log->ip_address ?? '—' }}</dd>
                        </div>
                    </dl>
                    @if($log->changes)
                        <details class="text-sm">
                            <summary class="cursor-pointer font-medium text-blue-800 focus:outline-none focus:ring-2 focus:ring-blue-700">Changed fields</summary>
                            <pre class="mt-2 overflow-x-auto rounded bg-gray-50 p-3 text-xs text-gray-800">{{ json_encode($log->changes, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre>
                        </details>
                    @endif
                </article>
            @empty
                <p class="p-6 text-center text-sm text-gray-600">No audit events match these filters.</p>
            @endforelse
        </div>

        <div class="hidden overflow-x-auto lg:block">
            <table class="w-full min-w-[1000px] text-left text-sm">
                <caption class="sr-only">Administrative actions, outcomes, target records, and timestamps</caption>
                <thead class="bg-gray-50 text-gray-700">
                    <tr>
                        <th scope="col" class="whitespace-nowrap px-4 py-3">Time</th>
                        <th scope="col" class="px-4 py-3">Administrator</th>
                        <th scope="col" class="px-4 py-3">Action</th>
                        <th scope="col" class="px-4 py-3">Outcome</th>
                        <th scope="col" class="px-4 py-3">Target</th>
                        <th scope="col" class="px-4 py-3">Details</th>
                        <th scope="col" class="px-4 py-3">IP address</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    @forelse($auditLogs as $log)
                        <tr class="align-top">
                            <td class="whitespace-nowrap px-4 py-3">
                                <time datetime="{{ $log->created_at->toIso8601String() }}">{{ $log->created_at->format('d M Y, H:i:s') }}</time>
                            </td>
                            <td class="px-4 py-3">{{ $log->actor_name ?? $log->actor?->name ?? 'Deleted/unknown account' }}</td>
                            <td class="px-4 py-3 font-medium">{{ $log->action }}</td>
                            <td class="px-4 py-3">{{ str_replace('_', ' ', ucfirst($log->outcome)) }}</td>
                            <td class="px-4 py-3">{{ $log->subject_type ? $log->subject_type . ' #' . $log->subject_id : '—' }}</td>
                            <td class="max-w-sm whitespace-normal px-4 py-3">
                                {{ $log->description }}
                                @if($log->changes)
                                    <details class="mt-2">
                                        <summary class="cursor-pointer font-medium text-blue-800 focus:outline-none focus:ring-2 focus:ring-blue-700">Changed fields</summary>
                                        <pre class="mt-2 overflow-x-auto rounded bg-gray-50 p-3 text-xs">{{ json_encode($log->changes, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre>
                                    </details>
                                @endif
                            </td>
                            <td class="whitespace-nowrap px-4 py-3">{{ $log->ip_address ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="p-6 text-center text-gray-600">No audit events match these filters.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <nav aria-label="Audit log pages">
        {{ $auditLogs->links() }}
    </nav>
</div>
@endsection
