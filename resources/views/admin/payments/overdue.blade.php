@extends('layouts.admin')

@section('content')
<div class="space-y-6">
    <header class="rounded-lg bg-white p-5 shadow-sm sm:p-6">
        <div class="grid gap-5 md:grid-cols-2 md:items-center">
            <div>
                <p class="text-sm font-semibold uppercase tracking-wide text-red-700">Collections</p>
                <h1 class="mt-1 text-2xl font-bold text-gray-900">Overdue repayments</h1>
                <p class="mt-2 text-sm text-gray-600">
                    Unpaid installment balances for active loans, grouped by member. Date filters apply to the installment due date.
                </p>
            </div>
            <dl class="grid grid-cols-2 gap-3">
                <div class="rounded-lg border border-red-100 bg-red-50 p-4">
                    <dt class="text-sm font-medium text-red-800">Total overdue</dt>
                    <dd class="mt-1 text-xl font-bold text-red-700">KES {{ number_format((float) $totalOverdue, 2) }}</dd>
                </div>
                <div class="rounded-lg border border-gray-200 bg-gray-50 p-4">
                    <dt class="text-sm font-medium text-gray-700">Members affected</dt>
                    <dd class="mt-1 text-xl font-bold text-gray-900">{{ $members->count() }}</dd>
                </div>
            </dl>
        </div>
    </header>

    @include('admin.partials.date-filters')

    @if($members->isNotEmpty())
        <p role="status" aria-live="polite" class="text-sm text-gray-600">
            {{ $members->sum('installments_count') }} overdue installment(s) across {{ $members->count() }} member(s).
        </p>

        <section aria-label="Overdue members on mobile" class="space-y-4 lg:hidden">
            @foreach($members as $member)
                <article class="rounded-lg border border-gray-200 bg-white p-4 shadow-sm">
                    <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                        <div>
                            <h2 class="text-lg font-semibold text-gray-900">{{ $member['name'] }}</h2>
                            <p class="mt-1 text-sm text-gray-600">
                                {{ $member['loans_count'] }} active loan(s) · {{ $member['installments_count'] }} overdue installment(s)
                            </p>
                        </div>
                        <p class="font-bold text-red-700">KES {{ number_format((float) $member['total_balance'], 2) }}</p>
                    </div>

                    <p class="mt-3 text-sm text-gray-600">
                        Oldest due date:
                        <time datetime="{{ $member['oldest_due_date']->format('Y-m-d') }}">
                            {{ $member['oldest_due_date']->format('d M Y') }}
                        </time>
                    </p>

                    <details class="mt-4 rounded-md border border-gray-200">
                        <summary class="cursor-pointer rounded-md px-4 py-3 text-sm font-semibold text-blue-700 hover:bg-gray-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600">
                            View overdue installments ({{ $member['installments_count'] }})
                            <span class="sr-only"> for {{ $member['name'] }}</span>
                        </summary>
                        <div class="space-y-3 border-t border-gray-200 p-3">
                            @foreach($member['overdue_installments'] as $installment)
                                <div class="rounded-md bg-gray-50 p-3">
                                    <h3 class="font-semibold text-gray-900">
                                        Loan #{{ $installment['loan_id'] }} · Installment {{ $installment['number'] }}
                                    </h3>
                                    <dl class="mt-2 grid grid-cols-2 gap-x-3 gap-y-2 text-sm">
                                        <div>
                                            <dt class="text-gray-600">Due date</dt>
                                            <dd class="font-medium text-gray-900">{{ $installment['due_date']->format('d M Y') }}</dd>
                                        </div>
                                        <div>
                                            <dt class="text-gray-600">Outstanding</dt>
                                            <dd class="font-semibold text-red-700">KES {{ number_format((float) $installment['balance'], 2) }}</dd>
                                        </div>
                                        <div>
                                            <dt class="text-gray-600">Installment amount</dt>
                                            <dd class="text-gray-900">KES {{ number_format((float) $installment['amount'], 2) }}</dd>
                                        </div>
                                        <div>
                                            <dt class="text-gray-600">Paid</dt>
                                            <dd class="text-gray-900">KES {{ number_format((float) $installment['paid_amount'], 2) }}</dd>
                                        </div>
                                    </dl>
                                </div>
                            @endforeach
                        </div>
                    </details>

                    <a href="{{ route('admin.loans.member', $member['user_id']) }}"
                       aria-label="View all loans for {{ $member['name'] }}"
                       class="mt-4 inline-flex min-h-10 items-center rounded-md border border-blue-600 px-4 py-2 text-sm font-semibold text-blue-700 hover:bg-blue-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600">
                        View member loans
                    </a>
                </article>
            @endforeach
        </section>

        <section aria-label="Overdue members on desktop" tabindex="0" class="hidden overflow-x-auto rounded-lg bg-white shadow-sm focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600 lg:block">
            <table class="w-full text-left text-sm">
                <caption class="sr-only">Members with overdue installments on active loans</caption>
                <thead class="bg-gray-100 text-gray-700">
                    <tr>
                        <th scope="col" class="p-3">Member</th>
                        <th scope="col" class="p-3">Active loans</th>
                        <th scope="col" class="p-3">Overdue installments</th>
                        <th scope="col" class="p-3">Oldest due date</th>
                        <th scope="col" class="p-3">Total overdue</th>
                        <th scope="col" class="p-3">Installment details</th>
                        <th scope="col" class="p-3">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($members as $member)
                        <tr class="border-b border-gray-200 align-top hover:bg-gray-50">
                            <th scope="row" class="p-3 font-semibold text-gray-900">{{ $member['name'] }}</th>
                            <td class="p-3">{{ $member['loans_count'] }}</td>
                            <td class="p-3">{{ $member['installments_count'] }}</td>
                            <td class="p-3">
                                <time datetime="{{ $member['oldest_due_date']->format('Y-m-d') }}">
                                    {{ $member['oldest_due_date']->format('d M Y') }}
                                </time>
                            </td>
                            <td class="whitespace-nowrap p-3 font-bold text-red-700">
                                KES {{ number_format((float) $member['total_balance'], 2) }}
                            </td>
                            <td class="p-3">
                                <details>
                                    <summary class="cursor-pointer rounded text-sm font-semibold text-blue-700 hover:text-blue-900 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600">
                                        View ({{ $member['installments_count'] }})
                                        <span class="sr-only"> overdue installments for {{ $member['name'] }}</span>
                                    </summary>
                                    <div class="mt-3 min-w-96 space-y-3">
                                        @foreach($member['overdue_installments'] as $installment)
                                            <div class="rounded-md border border-gray-200 p-3">
                                                <h3 class="font-semibold text-gray-900">
                                                    Loan #{{ $installment['loan_id'] }} · Installment {{ $installment['number'] }}
                                                </h3>
                                                <dl class="mt-2 grid grid-cols-2 gap-x-4 gap-y-2">
                                                    <div>
                                                        <dt class="text-gray-600">Due date</dt>
                                                        <dd>{{ $installment['due_date']->format('d M Y') }}</dd>
                                                    </div>
                                                    <div>
                                                        <dt class="text-gray-600">Outstanding</dt>
                                                        <dd class="font-semibold text-red-700">KES {{ number_format((float) $installment['balance'], 2) }}</dd>
                                                    </div>
                                                    <div>
                                                        <dt class="text-gray-600">Installment amount</dt>
                                                        <dd>KES {{ number_format((float) $installment['amount'], 2) }}</dd>
                                                    </div>
                                                    <div>
                                                        <dt class="text-gray-600">Paid</dt>
                                                        <dd>KES {{ number_format((float) $installment['paid_amount'], 2) }}</dd>
                                                    </div>
                                                </dl>
                                            </div>
                                        @endforeach
                                    </div>
                                </details>
                            </td>
                            <td class="p-3">
                                <a href="{{ route('admin.loans.member', $member['user_id']) }}"
                                   aria-label="View all loans for {{ $member['name'] }}"
                                   class="inline-flex min-h-10 items-center whitespace-nowrap rounded-md border border-blue-600 px-3 py-2 font-semibold text-blue-700 hover:bg-blue-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600">
                                    Member loans
                                </a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </section>
    @else
        <div role="status" class="rounded-lg border border-gray-200 bg-white p-5 text-center shadow-sm sm:p-8">
            <h2 class="text-lg font-semibold text-gray-900">No overdue installments found</h2>
            <p class="mt-2 text-sm text-gray-600">
                No unpaid installments on active loans match the selected due-date filters.
            </p>
        </div>
    @endif
</div>
@endsection
