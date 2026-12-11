<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class RegisteredUserController extends Controller
{
    /**
     * Display the registration view.
     */
    public function create(Request $request): View
    {
        $registrationToken = Str::random(40);
        $request->session()->put('registration_token', $registrationToken);

        return view('auth.register', compact('registrationToken'));
    }

    /**
     * Handle an incoming registration request.
     *
     * @throws ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        // Honeypot and per-form token make basic scripted submissions cheap to reject.
        if ($request->filled('website') || ! $request->session()->has('registration_token') ||
            ! hash_equals((string) $request->session()->get('registration_token'), (string) $request->input('registration_token', ''))) {
            return back()->withErrors(['registration' => 'Unable to process this registration. Please reload the form and try again.']);
        }
        $request->session()->forget('registration_token');

        $validated = $request->validate([
            'full_name' => ['required', 'string', 'max:255'],
            'phone_number' => ['required', 'string', 'max:20', 'unique:users,phone_number'],
            'year_of_birth' => ['required', 'integer', 'min:1900', 'max:' . date('Y')],
            'home_place' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
        ]);

        $user = User::create([
            'name' => $validated['full_name'],
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
            'phone_number' => $validated['phone_number'],
            'year_of_birth' => $validated['year_of_birth'],
            'home_place' => $validated['home_place'],
        ]);

        event(new Registered($user));
        Auth::login($user);

        return redirect(route('dashboard', absolute: false));
    }
}
