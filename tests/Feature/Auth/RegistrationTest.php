<?php

namespace Tests\Feature\Auth;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_screen_can_be_rendered(): void
    {
        $response = $this->get('/register');

        $response->assertStatus(200);
    }

    public function test_new_users_can_register(): void
    {
        $this->get('/register')->assertOk();

        $response = $this->post('/register', [
            'registration_token' => session('registration_token'),
            'full_name' => 'Test User',
            'email' => 'test@example.com',
            'phone_number' => '254712345678',
            'year_of_birth' => 1990,
            'home_place' => 'Rukenya',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard', absolute: false));
    }
}
