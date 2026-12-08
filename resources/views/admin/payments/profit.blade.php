@extends('layouts.admin')

@section('content')

@include('admin.partials.date-filters')

<div class="bg-white p-6 rounded shadow text-center">

    <h2 class="text-xl font-bold mb-4">Interest on Fully Repaid Loans (12% flat-interest cap)</h2>

    <p class="text-3xl font-bold text-green-600">
        KES {{ number_format($profit, 2) }}
    </p>

</div>

@endsection