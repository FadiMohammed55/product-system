<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use App\Models\User;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_can_login_with_correct_credentials(): void
    {
        $customer = User::factory()->create([
            'email' => 'customer@test.com',
            'password' => 'password123',
            'role' => 'customer'
        ]);

        $response = $this->post('/login', [
            'email' => 'customer@test.com',
            'password' => 'password123',
        ]);

        $response->assertRedirectToRoute('products.index');

        $this->assertAuthenticatedAs($customer);
    }

    public function test_admin_can_login_with_correct_credentials(): void
    {
        $admin = User::factory()->create([
            'email' => 'admin@test.com',
            'password' => 'password123',
            'role' => 'admin',
        ]);

        $response = $this->post('/login', [
            'email' => 'admin@test.com',
            'password' => 'password123',
        ]);

        $response->assertRedirectToRoute('admin.dashboard');

        $this->assertAuthenticatedAs($admin);
    }

    public function test_user_cannot_login_with_incorrect_password(): void
    {
        User::factory()->create([
            'email' => 'customer@test.com',
            'password' => 'password123',
            'role' => 'customer',
        ]);

        $response = $this->from('/login')->post('/login', [
            'email' => 'customer@test.com',
            'password' => 'wrong-password',
        ]);

        $response->assertRedirect('/login');

        $response->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_user_can_logout(): void
    {
        $customer = User::factory()->create([
            'role' => 'customer',
        ]);

        $response = $this->actingAs($customer)
            ->post('/logout');

        $response->assertRedirect('/login');

        $this->assertGuest();
    }

    public function test_login_is_rate_limited_after_five_attempts(): void
    {
        User::factory()->create([
            'email' => 'customer@test.com',
            'password' => 'password123',
            'role' => 'customer',
        ]);

        for ($i = 0; $i < 5; $i++) {
            $this->from('/login')->post('/login', [
                'email' => 'customer@test.com',
                'password' => 'wrong-password',
            ])->assertRedirect('/login');
        }

        $response = $this->post('/login', [
            'email' => 'customer@test.com',
            'password' => 'password123',
        ]);

        $response->assertStatus(429); // Too Many Requests

        $this->assertGuest();
    }

    public function test_login_is_rate_limited_by_ip_across_different_emails(): void
    {
        for ($i = 1; $i <= 20; $i++) {
            $this->from('/login')->post('/login', [
                'email' => "customer{$i}@test.com",
                'password' => 'wrong-password',
            ])->assertRedirect('/login');
        }

        $response = $this->from('/login')->post('/login', [
            'email' => 'another@test.com',
            'password' => 'wrong-password',
        ]);

        $response->assertStatus(429);
    }

    public function test_customer_can_login_with_uppercase_email(): void
    {
        $customer = User::factory()->create([
            'email' => 'customer@test.com',
            'password' => 'password123',
            'role' => 'customer',
        ]);

        $response = $this->post('/login', [
            'email' => 'CUSTOMER@TEST.COM',
            'password' => 'password123',
        ]);

        $response->assertRedirectToRoute('products.index');

        $this->assertAuthenticatedAs($customer);
    }

    public function test_security_headers_are_added_to_web_responses(): void
    {
        $response = $this->get('/login');

        $response->assertOk();

        $response->assertHeader('X-Content-Type-Options', 'nosniff');

        $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');

        $response->assertHeader(
            'Referrer-Policy',
            'strict-origin-when-cross-origin'
        );

        $response->assertHeader(
            'Permissions-Policy',
            'camera=(), microphone=(), geolocation=()'
        );
    }

    public function test_login_rejects_array_email_input_without_rate_limiter_error(): void
    {
        $response = $this->post('/login', [
            'email' => ['invalid@example.com'],
            'password' => 'password123',
        ]);

        $response->assertSessionHasErrors('email');
    }


    public function test_production_responses_include_a_restrictive_content_security_policy(): void
    {
        config(['app.env' => 'production']);

        $response = $this->get('/login');

        $response->assertOk();
        $response->assertHeader('Content-Security-Policy');

        $policy = $response->headers->get('Content-Security-Policy');

        $this->assertStringContainsString("script-src 'self'", $policy);
        $this->assertStringContainsString("style-src 'self'", $policy);
        $this->assertStringContainsString("object-src 'none'", $policy);
    }


    public function test_login_rejects_passwords_longer_than_bcrypt_byte_limit(): void
    {
        $password = str_repeat('a', 72);

        $user = User::factory()->create([
            'role' => 'customer',
            'password' => $password,
        ]);

        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => $password . 'x',
        ]);

        $response->assertSessionHasErrors('password');
        $this->assertGuest();

        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => $password,
        ]);

        $response->assertRedirect(route('products.index'));
        $this->assertAuthenticatedAs($user);
    }

}
