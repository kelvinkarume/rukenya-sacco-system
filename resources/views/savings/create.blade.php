{{-- resources/views/savings/create.blade.php --}}
@extends('layouts.app')

@section('content')
<div class="min-h-screen bg-gradient-to-br from-amber-50 to-orange-50 py-8">
    <div class="max-w-xl mx-auto px-4">

        <div class="text-center mb-8">
            <h2 class="text-3xl font-bold text-gray-800 mb-2">Make a Deposit</h2>
            <p class="text-gray-600">Add funds to your savings account</p>
        </div>

        <div class="bg-white rounded-2xl shadow-lg p-5 sm:p-8">
            <form method="POST" action="{{ route('savings.store') }}" class="space-y-6">
                @csrf

                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-2">
                        Deposit Amount (KES)
                    </label>
                    <input type="number" 
                           name="amount"
                           id="amount"
                           step="0.01"
                           min="1"
                           value="{{ old('amount') }}"
                           placeholder="Enter amount to deposit"
                           class="w-full px-4 py-3 border-2 border-gray-300 rounded-lg focus:outline-none focus:border-emerald-500 transition @error('amount') border-red-500 @enderror"
                           required>
                    <p class="text-xs text-gray-500 mt-1">Minimum deposit: KES 1</p>
                    
                    @error('amount')
                        <p class="text-red-600 text-sm mt-2">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-2">
                        M-Pesa Phone Number
                    </label>
                    <input type="tel" 
                           name="phone_number"
                           id="phone_number"
                           value="{{ old('phone_number', auth()->user()->phone ?? '254') }}"
                           placeholder="e.g. 254712345678"
                           class="w-full px-4 py-3 border-2 border-gray-300 rounded-lg focus:outline-none focus:border-emerald-500 transition @error('phone_number') border-red-500 @enderror"
                           required>
                    <p class="text-xs text-gray-500 mt-1">Enter your phone number in international format (e.g., 2547XXXXXXXX)</p>
                    
                    @error('phone_number')
                        <p class="text-red-600 text-sm mt-2">{{ $message }}</p>
                    @enderror
                </div>

                <div class="bg-green-50 border-l-4 border-green-500 rounded p-4">
                    <p class="text-sm text-gray-700">
                        <span class="font-semibold">Secure Deposit:</span> An M-Pesa STK Push prompt will be sent to your phone instantly to authenticate this payment securely.
                    </p>
                </div>

                <div class="flex flex-col gap-3 sm:flex-row sm:gap-4">
                    <a href="{{ route('member.savings') }}"
                       class="flex-1 px-6 py-3 border-2 border-gray-300 text-gray-700 font-semibold rounded-lg hover:bg-gray-50 transition text-center">
                        Cancel
                    </a>
                    <button type="submit"
                            class="flex-1 px-6 py-3 bg-gradient-to-r from-emerald-500 to-cyan-500 text-white font-semibold rounded-lg hover:shadow-lg transition">
                        Deposit Now
                    </button>
                </div>

            </form>
        </div>

    </div>
</div>
@endsection
