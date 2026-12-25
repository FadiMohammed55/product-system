<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminUserTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_view_users(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
        ]);

        User::factory()
            ->count(3)
            ->create([
                'role' => 'customer',
            ]);

        $response = $this->actingAs($admin)
            ->get('/admin/users');

        $response->assertOk();
        $response->assertSee('Users');
    }

    public function test_customer_cannot_access_users_management(): void
    {
        $customer = User::factory()->create([
            'role' => 'customer',
        ]);

        $response = $this->actingAs($customer)
            ->get('/admin/users');

        $response->assertStatus(403);
    }

    public function test_guest_cannot_access_users_management(): void
    {
        $response = $this->get('/admin/users');

        $response->assertRedirect('/login');
    }

    public function test_admin_can_search_users(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
        ]);

        User::factory()->create([
            'name' => 'John Customer',
            'email' => 'john@example.com',
            'role' => 'customer',
        ]);

        User::factory()->create([
            'name' => 'Jane Customer',
            'email' => 'jane@example.com',
            'role' => 'customer',
        ]);

        $response = $this->actingAs($admin)
            ->get('/admin/users?search=john');

        $response->assertOk();
        $response->assertSee('John Customer');
        $response->assertDontSee('Jane Customer');
    }

    public function test_admin_can_filter_users_by_role(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
        ]);

        User::factory()
            ->count(2)
            ->create([
                'role' => 'customer',
            ]);

        $response = $this->actingAs($admin)
            ->get('/admin/users?role=customer');

        $response->assertOk();
        $response->assertSee('Customer');
    }

    public function test_admin_can_update_user(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
        ]);

        $user = User::factory()->create([
            'name' => 'Old Name',
            'email' => 'old@example.com',
            'role' => 'customer',
        ]);

        $response = $this->actingAs($admin)
            ->put("/admin/users/{$user->id}", [
                'name' => 'New Name',
                'email' => 'new@example.com',
                'role' => 'customer',
            ]);

        $response->assertRedirect("/admin/users/{$user->id}");

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'name' => 'New Name',
            'email' => 'new@example.com',
            'role' => 'customer',
        ]);
    }

    public function test_admin_normalizes_email_when_updating_user(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
        ]);

        $user = User::factory()->create([
            'email' => 'old@example.com',
            'role' => 'customer',
        ]);

        $response = $this->actingAs($admin)
            ->put("/admin/users/{$user->id}", [
                'name' => $user->name,
                'email' => '  NewCustomer@Test.com  ',
                'role' => 'customer',
            ]);

        $response->assertRedirect("/admin/users/{$user->id}");

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'email' => 'newcustomer@test.com',
        ]);
    }

    public function test_admin_keeps_existing_password_when_password_is_empty(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
        ]);

        $user = User::factory()->create([
            'role' => 'customer',
            'password' => 'OldPassword123!',
        ]);

        $oldPasswordHash = $user->password;

        $response = $this->actingAs($admin)
            ->put("/admin/users/{$user->id}", [
                'name' => $user->name,
                'email' => $user->email,
                'role' => 'customer',
                'password' => '',
                'password_confirmation' => '',
            ]);

        $response->assertRedirect("/admin/users/{$user->id}");

        $user->refresh();

        $this->assertSame($oldPasswordHash, $user->password);
        $this->assertTrue(Hash::check('OldPassword123!', $user->password));
    }

    public function test_admin_can_update_user_password(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
        ]);

        $user = User::factory()->create([
            'role' => 'customer',
            'password' => 'OldPassword123!',
        ]);

        $response = $this->actingAs($admin)
            ->put("/admin/users/{$user->id}", [
                'name' => $user->name,
                'email' => $user->email,
                'role' => 'customer',
                'password' => 'NewPassword123!',
                'password_confirmation' => 'NewPassword123!',
            ]);

        $response->assertRedirect("/admin/users/{$user->id}");

        $user->refresh();

        $this->assertTrue(Hash::check('NewPassword123!', $user->password));
        $this->assertFalse(Hash::check('OldPassword123!', $user->password));
    }

    public function test_admin_cannot_update_user_with_duplicate_email(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
        ]);

        $existingUser = User::factory()->create([
            'email' => 'existing@example.com',
            'role' => 'customer',
        ]);

        $user = User::factory()->create([
            'email' => 'old@example.com',
            'role' => 'customer',
        ]);

        $response = $this->actingAs($admin)
            ->put("/admin/users/{$user->id}", [
                'name' => $user->name,
                'email' => $existingUser->email,
                'role' => 'customer',
            ]);

        $response->assertSessionHasErrors('email');

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'email' => 'old@example.com',
        ]);
    }

    public function test_admin_cannot_assign_invalid_role(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
        ]);

        $user = User::factory()->create([
            'role' => 'customer',
        ]);

        $response = $this->actingAs($admin)
            ->put("/admin/users/{$user->id}", [
                'name' => $user->name,
                'email' => $user->email,
                'role' => 'super-admin',
            ]);

        $response->assertSessionHasErrors('role');

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'role' => 'customer',
        ]);
    }

    public function test_admin_cannot_remove_own_admin_role(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
        ]);

        $response = $this->actingAs($admin)
            ->put("/admin/users/{$admin->id}", [
                'name' => $admin->name,
                'email' => $admin->email,
                'role' => 'customer',
            ]);

        $response->assertSessionHasErrors('role');
    }

    public function test_admin_cannot_delete_own_account(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
        ]);

        $response = $this->actingAs($admin)
            ->delete("/admin/users/{$admin->id}");

        $response->assertRedirect('/admin/users');

        $response->assertSessionHas(
            'error',
            'You cannot delete your own account'
        );

        $this->assertDatabaseHas('users', [
            'id' => $admin->id,
        ]);
    }

    public function test_admin_can_delete_another_administrator_when_two_exist(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
        ]);

        $secondAdmin = User::factory()->create([
            'role' => 'admin',
        ]);

        $response = $this->actingAs($admin)
            ->delete("/admin/users/{$secondAdmin->id}");

        $response->assertRedirect('/admin/users');

        $this->assertDatabaseMissing('users', [
            'id' => $secondAdmin->id,
        ]);
    }

    public function test_admin_cannot_delete_user_with_orders(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
        ]);

        $customer = User::factory()->create([
            'role' => 'customer',
        ]);

        $customer->orders()->create([
            'total' => 100,
            'status' => 'pending',
        ]);

        $response = $this->actingAs($admin)
            ->delete("/admin/users/{$customer->id}");

        $response->assertRedirect('/admin/users');

        $response->assertSessionHas(
            'error',
            'This user cannot be deleted because they have existing orders'
        );

        $this->assertDatabaseHas('users', [
            'id' => $customer->id,
        ]);

        $this->assertDatabaseCount('orders', 1);
    }

    public function test_admin_can_delete_customer(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
        ]);

        $customer = User::factory()->create([
            'role' => 'customer',
        ]);

        $response = $this->actingAs($admin)
            ->delete("/admin/users/{$customer->id}");

        $response->assertRedirect('/admin/users');

        $this->assertDatabaseMissing('users', [
            'id' => $customer->id,
        ]);
    }

    public function test_admin_does_not_report_success_when_user_update_is_prevented(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
        ]);

        $user = User::factory()->create([
            'name' => 'Old Name',
            'role' => 'customer',
        ]);

        User::updating(function (User $model) use ($user) {
            if ($model->is($user)) {
                return false;
            }
        });

        $response = $this->actingAs($admin)
            ->put("/admin/users/{$user->id}", [
                'name' => 'New Name',
                'email' => $user->email,
                'role' => 'customer',
            ]);

        $response->assertSessionMissing('success');

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'name' => 'Old Name',
        ]);
    }

    public function test_admin_does_not_report_success_when_user_deletion_is_prevented(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
        ]);

        $user = User::factory()->create([
            'role' => 'customer',
        ]);

        User::deleting(function (User $model) use ($user) {
            if ($model->is($user)) {
                return false;
            }
        });

        $response = $this->actingAs($admin)
            ->delete("/admin/users/{$user->id}");

        $response->assertSessionMissing('success');

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
        ]);
    }

    public function test_edit_user_page_displays_error_flash_message(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
        ]);

        $user = User::factory()->create([
            'role' => 'customer',
        ]);

        $response = $this->actingAs($admin)
            ->withSession([
                'error' => 'Unable to update user. Please try again.',
            ])
            ->get(route('admin.users.edit', $user));

        $response->assertOk();

        $response->assertSee(
            'Unable to update user. Please try again.'
        );
    }

    public function test_user_filters_reject_malformed_query_values(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
        ]);

        $response = $this->actingAs($admin)
            ->get(route('admin.users.index', [
                'search' => ['invalid'],
                'role' => ['admin'],
            ]));

        $response->assertSessionHasErrors([
            'search',
            'role',
        ]);
    }

    public function test_admin_cannot_promote_customer_without_setting_a_strong_password(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
        ]);

        $customer = User::factory()->create([
            'role' => 'customer',
        ]);

        $response = $this->actingAs($admin)
            ->put(route('admin.users.update', $customer), [
                'name' => $customer->name,
                'email' => $customer->email,
                'role' => 'admin',
                'password' => '',
                'password_confirmation' => '',
            ]);

        $response->assertSessionHasErrors('password');

        $this->assertDatabaseHas('users', [
            'id' => $customer->id,
            'role' => 'customer',
        ]);
    }

    public function test_admin_cannot_set_password_longer_than_bcrypt_byte_limit(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
        ]);

        $customer = User::factory()->create([
            'role' => 'customer',
            'password' => 'OldPassword123!',
        ]);

        $longPassword = str_repeat('a', 73);

        $response = $this->actingAs($admin)
            ->put(route('admin.users.update', $customer), [
                'name' => $customer->name,
                'email' => $customer->email,
                'role' => 'customer',
                'password' => $longPassword,
                'password_confirmation' => $longPassword,
            ]);

        $response->assertSessionHasErrors('password');

        $this->assertTrue(
            \Illuminate\Support\Facades\Hash::check('OldPassword123!', $customer->fresh()->password)
        );
    }


    public function test_user_initial_supports_multibyte_names(): void
    {
        $user = User::factory()->create([
            'name' => 'محمد',
        ]);

        $this->assertSame('م', $user->initial);
    }


    public function test_admin_user_list_redirects_to_last_page_when_page_is_out_of_range(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
        ]);

        User::factory()->create([
            'role' => 'customer',
        ]);

        $response = $this->actingAs($admin)
            ->get(route('admin.users.index', ['page' => 999]));

        $response->assertRedirect(route('admin.users.index', ['page' => 1]));
    }

}
