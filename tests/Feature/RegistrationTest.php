<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use App\Models\User;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * A basic feature test example.
     */
    public function test_guest_can_view_registration_page(): void
    {
        $response = $this->get('/register');

        $response->assertStatus(200);
        $response->assertViewIs('auth.register');
    }

    public function test_customer_can_create_an_account(): void
    {
        $response = $this->post('/register', [
            'name' => 'Test Customer',
            'email' => 'newcustomer@test.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]);

        $response->assertRedirect('/login');

        $this->assertDatabaseHas('users', [
            'name' => 'Test Customer',
            'email' => 'newcustomer@test.com',
            'role' => 'customer',
        ]);
    }

    public function test_customer_cannot_register_with_existing_email(): void
    {
        User::factory()->create([
            'email' => 'existing@test.com',
        ]);

        $response = $this->from('/register')->post('/register', [
            'name' => 'Another Customer',
            'email' => 'existing@test.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]);

        $response->assertRedirect('/register');

        $response->assertSessionHasErrors('email');
    }

    public function test_customer_cannot_register_with_unconfirmed_password(): void
    {
        $response = $this->from('/register')->post('/register', [
            'name' => 'Test Customer',
            'email' => 'customer1@test.com',
            'password' => 'password123',
            'password_confirmation' => 'different123',
        ]);

        $response->assertRedirect('/register');

        $response->assertSessionHasErrors('password');

        $this->assertDatabaseMissing('users', [
            'email' => 'customer1@test.com'
        ]);
    }

    public function test_registration_normalizes_email_to_lowercase_and_trims_whitespace(): void
    {
        $response = $this->post('/register', [
            'name' => 'Test Customer',
            'email' => '  NewCustomer@Test.com  ',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]);

        $response->assertRedirect('/login');

        $this->assertDatabaseHas('users', [
            'name' => 'Test Customer',
            'email' => 'newcustomer@test.com',
            'role' => 'customer',
        ]);
    }

    public function test_registration_is_rate_limited_after_three_attempts(): void
    {
        for ($i = 1; $i <= 3; $i++) {
            $response = $this->post('/register', [
                'name' => 'Test Customer',
                'email' => "customer{$i}@test.com",
                'password' => 'password123',
                'password_confirmation' => 'password123',
            ]);

            $response->assertRedirect('/login');
        }

        $response = $this->post('/register', [
            'name' => 'Fourth Customer',
            'email' => 'customer4@test.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]);

        $response->assertStatus(429);

        $this->assertDatabaseCount('users', 3);
    }

    public function test_registration_is_rate_limited_after_ten_attempts_per_hour(): void
    {
        for ($i = 1; $i <= 10; $i++) {
            $this->travel($i === 1 ? 0 : 20)->seconds();

            $response = $this->post('/register', [
                'name' => 'Test Customer',
                'email' => "hourly{$i}@test.com",
                'password' => 'password123',
                'password_confirmation' => 'password123',
            ]);

            $response->assertRedirect('/login');
        }

        $this->travel(20)->seconds();

        $response = $this->post('/register', [
            'name' => 'Eleventh Customer',
            'email' => 'hourly11@test.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]);

        $response->assertStatus(429);

        $this->assertDatabaseCount('users', 10);
    }

    public function test_registration_rejects_email_that_already_exists_with_different_case(): void
    {
        User::factory()->create([
            'email' => 'existing@test.com',
        ]);

        $response = $this->post('/register', [
            'name' => 'Another Customer',
            'email' => 'Existing@Test.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]);

        $response->assertSessionHasErrors('email');

        $this->assertDatabaseCount('users', 1);
    }

    public function test_registration_rejects_passwords_longer_than_bcrypt_byte_limit(): void
    {
        $password = str_repeat('a', 73);

        $response = $this->post('/register', [
            'name' => 'Long Password User',
            'email' => 'long-password@example.com',
            'password' => $password,
            'password_confirmation' => $password,
        ]);

        $response->assertSessionHasErrors('password');

        $this->assertDatabaseMissing('users', [
            'email' => 'long-password@example.com',
        ]);
    }

}
