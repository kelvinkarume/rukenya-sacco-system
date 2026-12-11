<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>RUKENYA SACCO</title>

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

<body class="bg-gray-100">

<!-- ================= NAVBAR ================= -->
<div x-data="{ mobileOpen: false }" class="bg-white shadow fixed w-full z-50">

    <div class="flex justify-between items-center px-4 sm:px-6 py-4">

        <h1 class="text-xl font-bold text-sky-500">
            RUKENYA SACCO
        </h1>

        <div class="hidden md:flex gap-6 items-center">

            <a href="{{ route('home') }}" class="hover:text-sky-500">
              Home
              </a>

            <!-- PRODUCTS -->
            <div x-data="{ open: false }" class="relative">
                <button type="button" @click="open = !open" class="hover:text-sky-500">
                    Products 
                </button>

    <div x-show="open"
         x-transition
         @click.outside="open = false"
         class="absolute bg-white shadow rounded mt-2 w-48 z-50">

        <a href="{{ route('products.savings') }}"
           @click="open = false"
           class="block px-4 py-2 hover:bg-gray-100">
            Savings Products
        </a>

        <a href="{{ route('products.loans') }}"
           @click="open = false"
           class="block px-4 py-2 hover:bg-gray-100">
            Loan Products
        </a>

    </div>
</div>

           <!-- ABOUT -->
<div x-data="{ open: false }" class="relative">
    <button type="button" @click="open = !open" class="hover:text-sky-500">
        About Us
    </button>

    <div x-show="open" @click.away="open=false"
         class="absolute bg-white shadow rounded mt-2 w-56">

        <a href="{{ route('about.who-we-are') }}"
           class="block px-4 py-2 hover:bg-gray-100">
            Who We Are
        </a>

        <a href="{{ route('about.our-journey') }}"
           class="block px-4 py-2 hover:bg-gray-100">
            Our Journey
        </a>

        <a href="{{ route('about.board') }}"
           class="block px-4 py-2 hover:bg-gray-100">
            Board of Directors
        </a>

        <a href="{{ route('about.management') }}"
           class="block px-4 py-2 hover:bg-gray-100">
            Management Team
        </a>

        <a href="{{ route('about.members') }}"
           class="block px-4 py-2 hover:bg-gray-100">
            Members
        </a>

    </div>
</div>

        </div>

        <div class="hidden gap-3 md:flex">

            <a href="{{ route('login') }}"
               class="px-4 py-2 border rounded hover:bg-gray-100">
                Login
            </a>

            <a href="{{ route('register') }}"
               class="px-4 py-2 bg-sky-500 text-white rounded hover:bg-sky-600">
                Sign Up
            </a>

        </div>

        <button type="button" @click="mobileOpen = !mobileOpen" :aria-expanded="mobileOpen.toString()"
                aria-controls="welcome-mobile-navigation" :aria-label="mobileOpen ? 'Close navigation' : 'Open navigation'"
                class="ml-2 inline-flex h-10 w-10 items-center justify-center rounded border border-gray-300 text-gray-700 md:hidden">
            <svg x-show="!mobileOpen" aria-hidden="true" class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" d="M4 6h16M4 12h16M4 18h16" /></svg>
            <svg x-show="mobileOpen" aria-hidden="true" class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" d="m6 6 12 12M18 6 6 18" /></svg>
        </button>

    </div>
    <nav id="welcome-mobile-navigation" x-show="mobileOpen" x-cloak class="border-t border-gray-200 bg-white px-4 py-3 md:hidden" aria-label="Mobile navigation">
        <div class="grid gap-1">
            <a @click="mobileOpen = false" href="{{ route('home') }}" class="rounded px-3 py-2 hover:bg-gray-100">Home</a>
            <a @click="mobileOpen = false" href="{{ route('products.savings') }}" class="rounded px-3 py-2 hover:bg-gray-100">Savings Products</a>
            <a @click="mobileOpen = false" href="{{ route('products.loans') }}" class="rounded px-3 py-2 hover:bg-gray-100">Loan Products</a>
            <a @click="mobileOpen = false" href="{{ route('about.who-we-are') }}" class="rounded px-3 py-2 hover:bg-gray-100">About Us</a>
            <div class="grid grid-cols-2 gap-2 pt-2">
                <a href="{{ route('login') }}" class="rounded border border-gray-300 px-3 py-2 text-center">Login</a>
                <a href="{{ route('register') }}" class="rounded bg-sky-500 px-3 py-2 text-center text-white">Sign Up</a>
            </div>
        </div>
    </nav>
</div>

<!-- ================= HERO SLIDER ================= -->
<div x-data="{
    images: [
        '{{ asset('images/board-2858ed967097.webp') }}',
        '{{ asset('images/sacco-41ddd2a2c733.webp') }}',
        '{{ asset('images/money-bb8e72eb1904.webp') }}',
        '{{ asset('images/coins-13ae17d03ab8.webp') }}'
    ],
    current: 0
}"
x-init="setInterval(() => current = (current + 1) % images.length, 8000)"
class="pt-20">

    <div class="relative h-[80vh] overflow-hidden">

        <template x-for="(image, index) in images" :key="index">

            <div
                x-show="current === index"
                x-cloak
                class="absolute inset-0">

                <img :src="current === index ? image : null" alt="Rukenya SACCO community"
                     :loading="index === 0 ? 'eager' : 'lazy'"
                     :fetchpriority="index === 0 ? 'high' : 'auto'" decoding="async"
                     class="absolute inset-0 h-full w-full object-cover object-center">

                <!-- LIGHT OVERLAY -->
                <div class="absolute inset-0 bg-black bg-opacity-30"></div>

                <!-- TEXT -->
                <div class="relative z-10 flex flex-col justify-center items-center h-full text-white text-center px-4">

                    <h2 class="text-3xl sm:text-4xl md:text-5xl font-bold mb-4">
                        Join Rukenya SACCO and grow your financial future
                    </h2>

                    <p class="max-w-xl text-lg">
                        Save smarter, access affordable loans, and build wealth with us.
                    </p>

                </div>

            </div>

        </template>

    </div>

</div>

<!-- ================= WELCOME SECTION ================= -->
<div class="p-10 bg-white text-center">

    <h2 class="text-3xl font-bold text-sky-500 mb-4">
        Welcome to Rukenya SACCO
    </h2>

    <p class="max-w-2xl mx-auto text-gray-600">
        Rukenya SACCO empowers members through smart savings, accessible loans, and financial growth opportunities designed for long-term stability.
    </p>

</div>

<!-- ================= SERVICES ================= -->
<div class="p-10 bg-gray-100">

    <h2 class="text-2xl font-bold text-center text-sky-500 mb-8">
        Key Services
    </h2>

    <div class="grid md:grid-cols-3 gap-6">

        <div class="bg-white p-6 rounded shadow text-center border-t-4 border-sky-400">
            <h3 class="font-bold text-lg mb-2 text-sky-500">Open Account</h3>
            <p class="text-gray-600 text-sm">
                Join SACCO and start your financial journey.
            </p>
        </div>

        <div class="bg-white p-6 rounded shadow text-center border-t-4 border-sky-400">
            <h3 class="font-bold text-lg mb-2 text-sky-500">Save With Us</h3>
            <p class="text-gray-600 text-sm">
                Secure savings with growth opportunities.
            </p>
        </div>

        <div class="bg-white p-6 rounded shadow text-center border-t-4 border-sky-400">
            <h3 class="font-bold text-lg mb-2 text-sky-500">Get Loan</h3>
            <p class="text-gray-600 text-sm">
                Quick and affordable loans anytime.
            </p>
        </div>

    </div>

</div>

</body>
</html>
