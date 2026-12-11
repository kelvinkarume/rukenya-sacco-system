<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Sign Up | Rukenya SACCO</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="flex min-h-screen flex-col bg-gray-100 text-gray-900">
    <header class="shrink-0 bg-white shadow-sm">
        <nav class="mx-auto flex max-w-7xl items-center justify-between px-4 py-4 sm:px-6 lg:px-8" aria-label="Main navigation">
            <a href="{{ route('home') }}" class="text-lg font-bold text-sky-600">RUKENYA SACCO</a>
            <div class="flex items-center gap-3">
                <a href="{{ route('home') }}" class="rounded px-3 py-2 text-sm text-gray-700 hover:bg-gray-100">Home</a>
                <a href="{{ route('login') }}" class="rounded border border-gray-300 px-3 py-2 text-sm text-gray-700 hover:bg-gray-50">Login</a>
            </div>
        </nav>
    </header>

    <main class="flex flex-1">
        <div class="grid w-full flex-1 lg:grid-cols-2">
            <section class="relative flex min-h-[360px] items-end bg-cover bg-center px-6 py-8 text-white sm:px-10 sm:py-12 lg:min-h-0 lg:items-center lg:px-12 xl:px-20"
                style="background-image: url('{{ asset('images/sacco-41ddd2a2c733.webp') }}');" aria-label="Become a Rukenya SACCO member">
                <div class="absolute inset-0 bg-gradient-to-t from-slate-950/85 via-slate-900/55 to-slate-900/20 lg:bg-gradient-to-r lg:from-slate-950/80 lg:via-slate-900/50 lg:to-slate-900/20"></div>
                <div class="relative z-10 max-w-lg">
                    <p class="text-sm font-semibold uppercase tracking-wider text-sky-200">Become a member</p>
                    <h1 class="mt-3 text-3xl font-bold sm:text-4xl">Build your financial future with Rukenya SACCO</h1>
                    <p class="mt-4 leading-7 text-sky-50">Create an account to start saving, access affordable loans, and grow with our community.</p>
                </div>
            </section>

            <section class="flex items-center justify-center bg-white px-6 py-8 sm:px-10 lg:px-12 lg:py-12 xl:px-20" aria-labelledby="signup-heading">
                <div class="w-full max-w-xl">

        <h2 id="signup-heading" class="text-2xl font-bold text-gray-800">Create your account</h2>
        <p class="mt-1 text-sm text-gray-600">Enter your details to get started.</p>

        <form method="POST" action="{{ route('register') }}">
            @csrf
            <input type="hidden" name="registration_token" value="{{ $registrationToken }}">
            <div aria-hidden="true" style="position:absolute;left:-10000px;width:1px;height:1px;overflow:hidden">
                <label for="website">Leave this field empty</label>
                <input id="website" name="website" type="text" tabindex="-1" autocomplete="off">
            </div>
            <x-input-error :messages="$errors->get('registration')" class="mt-2" />

            <!-- Full Name -->
            <div>
                <x-input-label for="full_name" value="Full Name" />
                <x-text-input id="full_name" class="block mt-1 w-full"
                    type="text" name="full_name" :value="old('full_name')" required autofocus />
                <x-input-error :messages="$errors->get('full_name')" class="mt-2" />
            </div>

            <!-- Email -->
            <div class="mt-4">
                <x-input-label for="email" value="Email Address" />
                <x-text-input id="email" class="block mt-1 w-full"
                    type="email" name="email" :value="old('email')" required />
                <x-input-error :messages="$errors->get('email')" class="mt-2" />
            </div>

            <!-- Phone -->
            <div class="mt-4">
                <x-input-label for="phone_number" value="Phone Number" />
                <x-text-input id="phone_number" class="block mt-1 w-full"
                    type="text" name="phone_number" :value="old('phone_number')" required />
                <x-input-error :messages="$errors->get('phone_number')" class="mt-2" />
            </div>

            <!-- Year -->
            <div class="mt-4">
                <x-input-label for="year_of_birth" value="Year of Birth" />
                <x-text-input id="year_of_birth" class="block mt-1 w-full"
                    type="number" name="year_of_birth"
                    max="{{ date('Y') }}" :value="old('year_of_birth')" required />
                <x-input-error :messages="$errors->get('year_of_birth')" class="mt-2" />
            </div>

            <!-- Home -->
            <div class="mt-4">
                <x-input-label for="home_place" value="Home Place" />
                <x-text-input id="home_place" class="block mt-1 w-full"
                    type="text" name="home_place" :value="old('home_place')" required />
                <x-input-error :messages="$errors->get('home_place')" class="mt-2" />
            </div>

            <!-- Password -->
            <div class="mt-4 relative">
                <x-input-label for="password" value="Password" />
                <x-text-input id="password" class="block mt-1 w-full pr-10"
                    type="password" name="password" required />

                <span onclick="togglePassword('password')" 
                      class="absolute right-3 top-9 cursor-pointer text-gray-500">👁️</span>

                <x-input-error :messages="$errors->get('password')" class="mt-2" />
            </div>

            <!-- Confirm Password -->
            <div class="mt-4 relative">
                <x-input-label for="password_confirmation" value="Confirm Password" />
                <x-text-input id="password_confirmation" class="block mt-1 w-full pr-10"
                    type="password" name="password_confirmation" required />

                <span onclick="togglePassword('password_confirmation')" 
                      class="absolute right-3 top-9 cursor-pointer text-gray-500">👁️</span>
            </div>

            <!-- Actions -->
            <div class="mt-6 space-y-3">

                <x-primary-button class="w-full justify-center">
                    Register
                </x-primary-button>

                <a href="{{ route('login') }}"
                   class="block text-center w-full border border-gray-300 p-2 rounded hover:bg-gray-100">
                    Already have an account? Login
                </a>

            </div>

        </form>

                </div>
            </section>
        </div>
    </main>

<script>
function togglePassword(id) {
    const input = document.getElementById(id);
    input.type = input.type === 'password' ? 'text' : 'password';
}
</script>

</body>
</html>
