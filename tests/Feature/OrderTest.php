<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class OrderTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_can_view_their_orders(): void
    {
        $customer = User::factory()->create([
            'role' => 'customer',
        ]);

        Order::factory()->create([
            'user_id' => $customer->id,
        ]);

        $response = $this->actingAs($customer)
            ->get('/orders');

        $response->assertOk();
    }

    public function test_checkout_success_message_is_displayed_on_order_details_page(): void
    {
        $customer = User::factory()->create([
            'role' => 'customer',
        ]);

        $product = Product::factory()->create([
            'price' => 100,
            'currency' => 'USD',
            'stock' => 5,
        ]);

        $response = $this->actingAs($customer)
            ->withSession([
                'cart' => [
                    $product->id => 1,
                ],
            ])
            ->post(route('checkout.store'))
            ->assertRedirect();

        $order = Order::where('user_id', $customer->id)->firstOrFail();

        $this->actingAs($customer)
            ->get(route('orders.show', $order))
            ->assertOk()
            ->assertSee('Order placed successfully');
    }

    public function test_historical_order_without_snapshot_data_displays_fallback_messages(): void
    {
        $customer = User::factory()->create([
            'role' => 'customer',
        ]);

        $admin = User::factory()->create([
            'role' => 'admin',
        ]);

        $order = Order::factory()->create([
            'user_id' => $customer->id,
        ]);

        // Simulate an old order item with missing historical data.
        $order->items()->create([
            'product_id' => null,
            'product_name' => null,
            'quantity' => 2,
            'price' => 100,
            'currency' => null,
            'converted_price' => null,
        ]);

        // Check the customer order details page.
        $customerResponse = $this->actingAs($customer)
            ->get("/orders/{$order->id}");

        $customerResponse->assertOk();

        $customerResponse->assertSee(
            'Historical product information unavailable'
        );

        $customerResponse->assertSee('Currency not recorded');

        $customerResponse->assertSee(
            'Converted price unavailable for this historical item'
        );

        $customerResponse->assertDontSee('≈ 0.00');

        // Check the admin order details page.
        $adminResponse = $this->actingAs($admin)
            ->get("/admin/orders/{$order->id}");

        $adminResponse->assertOk();

        $adminResponse->assertSee(
            'Historical product information unavailable'
        );

        $adminResponse->assertSee('Currency not recorded');

        $adminResponse->assertSee(
            'Converted price unavailable for this historical item'
        );

        $adminResponse->assertDontSee('≈ 0.00');
    }

    public function test_database_prevents_deleting_customer_with_orders(): void
    {
        $customer = User::factory()->create([
            'role' => 'customer',
        ]);

        $order = Order::factory()->create([
            'user_id' => $customer->id,
        ]);

        try {
            $customer->delete();

            $this->fail('The database should prevent deleting a customer who has orders.');
        } catch (QueryException) {
            // Expected: the foreign key prevents deleting the customer.
        }

        $this->assertDatabaseHas('users', [
            'id' => $customer->id,
        ]);

        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'user_id' => $customer->id,
        ]);
    }

    public function test_customer_cannot_view_another_customers_order(): void
    {
        $customerOne = User::factory()->create([
            'role' => 'customer',
        ]);

        $customerTwo = User::factory()->create([
            'role' => 'customer',
        ]);

        $order = Order::factory()->create([
            'user_id' => $customerTwo->id,
        ]);

        $response = $this->actingAs($customerOne)
            ->get("/orders/{$order->id}");

        $response->assertNotFound();
    }

    public function test_guest_cannot_view_orders(): void
    {
        $response = $this->get('/orders');

        $response->assertRedirect('/login');
    }

    public function test_guest_cannot_view_order_details(): void
    {
        $order = Order::factory()->create();

        $response = $this->get("/orders/{$order->id}");

        $response->assertRedirect('/login');
    }

    public function test_admin_can_view_all_orders(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
        ]);

        Order::factory()->count(3)->create();

        $response = $this->actingAs($admin)
            ->get('/admin/orders');

        $response->assertOk();
    }

    public function test_admin_can_view_order_details(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
        ]);

        $product = Product::factory()->create();

        $order = Order::factory()->create();

        $order->items()->create([
            'product_id' => $product->id,
            'quantity' => 2,
            'price' => $product->price,
        ]);

        $response = $this->actingAs($admin)
            ->get("/admin/orders/{$order->id}");

        $response->assertOk();
    }

    public function test_admin_can_update_order_status(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
        ]);

        $order = Order::factory()->create([
            'status' => 'pending',
        ]);

        $response = $this->actingAs($admin)
            ->patch("/admin/orders/{$order->id}/status", [
                'status' => 'processing',
            ]);

        $response->assertRedirect();

        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'status' => 'processing',
        ]);
    }

    public function test_admin_cannot_update_order_with_invalid_status(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
        ]);

        $order = Order::factory()->create([
            'status' => 'pending',
        ]);

        $response = $this->actingAs($admin)
            ->patch("/admin/orders/{$order->id}/status", [
                'status' => 'invalid-status',
            ]);

        $response->assertSessionHasErrors([
            'status',
        ]);

        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'status' => 'pending',
        ]);
    }

    public function test_customer_cannot_update_order_status(): void
    {
        $customer = User::factory()->create([
            'role' => 'customer',
        ]);

        $order = Order::factory()->create([
            'user_id' => $customer->id,
            'status' => 'pending',
        ]);

        $response = $this->actingAs($customer)
            ->patch("/admin/orders/{$order->id}/status", [
                'status' => 'completed',
            ]);

        $response->assertStatus(403);

        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'status' => 'pending',
        ]);
    }

    public function test_customer_cannot_access_admin_orders(): void
    {
        $customer = User::factory()->create([
            'role' => 'customer',
        ]);

        $response = $this->actingAs($customer)
            ->get('/admin/orders');

        $response->assertStatus(403);
    }

    public function test_admin_can_view_product_image_in_order_details(): void
    {
        Storage::fake('public');

        $admin = User::factory()->create([
            'role' => 'admin',
        ]);

        $imagePath = UploadedFile::fake()
            ->image('product.jpg')
            ->store('products', 'public');

        $product = Product::factory()->create([
            'name' => 'Test Product',
            'image' => $imagePath,
        ]);

        $order = Order::factory()->create();

        $order->items()->create([
            'product_id' => $product->id,
            'product_name' => $product->name,
            'quantity' => 2,
            'price' => $product->price,
            'currency' => $product->currency,
            'converted_price' => $product->price,
        ]);

        $response = $this->actingAs($admin)
            ->get("/admin/orders/{$order->id}");

        $response->assertOk();

        $response->assertSee('Test Product');

        $response->assertSee(
            Storage::disk('public')->url($imagePath),
            false
        );

        Storage::disk('public')->assertExists($imagePath);
    }

    public function test_admin_cancelling_order_restores_product_stock(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
        ]);

        $product = Product::factory()->create([
            'stock' => 7,
        ]);

        $order = Order::factory()->create([
            'status' => 'pending',
        ]);

        $order->items()->create([
            'product_id' => $product->id,
            'product_name' => $product->name,
            'quantity' => 3,
            'price' => $product->price,
            'currency' => $product->currency,
            'converted_price' => $product->price,
        ]);

        $response = $this->actingAs($admin)
            ->patch("/admin/orders/{$order->id}/status", [
                'status' => 'cancelled',
            ]);

        $response->assertRedirect();

        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'status' => 'cancelled',
        ]);

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'stock' => 10,
        ]);
    }

    public function test_cancelling_order_twice_does_not_restore_stock_twice(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
        ]);

        $product = Product::factory()->create([
            'stock' => 7,
        ]);

        $order = Order::factory()->create([
            'status' => 'pending',
        ]);

        $order->items()->create([
            'product_id' => $product->id,
            'product_name' => $product->name,
            'quantity' => 3,
            'price' => $product->price,
            'currency' => $product->currency,
            'converted_price' => $product->price,
        ]);

        $this->actingAs($admin)
            ->patch("/admin/orders/{$order->id}/status", [
                'status' => 'cancelled',
            ]);

        $this->actingAs($admin)
            ->patch("/admin/orders/{$order->id}/status", [
                'status' => 'cancelled',
            ]);

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'stock' => 10,
        ]);
    }

    public function test_admin_cannot_reopen_cancelled_order(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
        ]);

        $product = Product::factory()->create([
            'stock' => 13,
        ]);

        $order = Order::factory()->create([
            'status' => 'cancelled',
        ]);

        $order->items()->create([
            'product_id' => $product->id,
            'product_name' => $product->name,
            'quantity' => 3,
            'price' => $product->price,
            'currency' => $product->currency,
            'converted_price' => $product->price,
        ]);

        $response = $this->actingAs($admin)
            ->patch("/admin/orders/{$order->id}/status", [
                'status' => 'processing',
            ]);

        $response->assertSessionHasErrors([
            'status',
        ]);

        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'status' => 'cancelled',
        ]);

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'stock' => 13,
        ]);
    }

    public function test_admin_cannot_cancel_completed_order(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
        ]);

        $product = Product::factory()->create([
            'stock' => 10,
        ]);

        $order = Order::factory()->create([
            'status' => 'completed',
        ]);

        $order->items()->create([
            'product_id' => $product->id,
            'product_name' => $product->name,
            'quantity' => 3,
            'price' => $product->price,
            'currency' => $product->currency,
            'converted_price' => $product->price,
        ]);

        $response = $this->actingAs($admin)
            ->patch("/admin/orders/{$order->id}/status", [
                'status' => 'cancelled',
            ]);

        $response->assertSessionHasErrors([
            'status',
        ]);

        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'status' => 'completed',
        ]);

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'stock' => 10,
        ]);
    }

    public function test_admin_cannot_change_completed_order_status(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
        ]);

        $order = Order::factory()->create([
            'status' => 'completed',
        ]);

        $response = $this->actingAs($admin)
            ->patch("/admin/orders/{$order->id}/status", [
                'status' => 'processing',
            ]);

        $response->assertSessionHasErrors([
            'status',
        ]);

        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'status' => 'completed',
        ]);
    }

    public function test_database_rejects_order_items_with_zero_or_negative_quantity(): void
    {
        $order = Order::factory()->create();

        foreach ([0, -1] as $quantity) {
            try {
                $order->items()->create([
                    'product_id' => null,
                    'product_name' => 'Test Product',
                    'quantity' => $quantity,
                    'price' => 100,
                    'currency' => 'USD',
                    'converted_price' => 100,
                ]);

                $this->fail(
                    "The database should reject quantity {$quantity}."
                );
            } catch (QueryException) {
                // Expected: the database rejects invalid quantities.
            }
        }

        $this->assertDatabaseMissing('order_items', [
            'order_id' => $order->id,
            'quantity' => 0,
        ]);

        $this->assertDatabaseMissing('order_items', [
            'order_id' => $order->id,
            'quantity' => -1,
        ]);
    }

    public function test_database_rejects_updating_order_item_quantity_to_zero(): void
    {
        $order = Order::factory()->create();

        $item = $order->items()->create([
            'product_id' => null,
            'product_name' => 'Test Product',
            'quantity' => 1,
            'price' => 100,
            'currency' => 'USD',
            'converted_price' => 100,
        ]);

        try {
            $item->update([
                'quantity' => 0,
            ]);

            $this->fail(
                'The database should reject updating quantity to zero.'
            );
        } catch (QueryException) {
            // Expected: the database rejects the invalid update.
        }

        $this->assertDatabaseHas('order_items', [
            'id' => $item->id,
            'quantity' => 1,
        ]);
    }

    public function test_cancelling_order_rolls_back_when_status_update_is_prevented(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
        ]);

        $product = Product::factory()->create([
            'stock' => 7,
        ]);

        $order = Order::factory()->create([
            'status' => 'pending',
        ]);

        $order->items()->create([
            'product_id' => $product->id,
            'product_name' => $product->name,
            'quantity' => 3,
            'price' => $product->price,
            'currency' => $product->currency,
            'converted_price' => $product->price,
        ]);

        // Simulate an Eloquent event preventing the order update.
        Order::updating(function (Order $order): bool {
            return $order->status !== 'cancelled';
        });

        $this->withoutExceptionHandling();

        try {
            $this->actingAs($admin)
                ->patch("/admin/orders/{$order->id}/status", [
                    'status' => 'cancelled',
                ]);

            $this->fail('Expected the prevented update to throw an exception.');
        } catch (RuntimeException $exception) {
            $this->assertSame(
                'Order status update was prevented.',
                $exception->getMessage()
            );
        }

        // The order status must remain unchanged.
        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'status' => 'pending',
        ]);

        // The product stock must remain unchanged.
        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'stock' => 7,
        ]);
    }


    public function test_admin_cannot_cancel_order_when_restoring_stock_would_overflow(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
        ]);

        $customer = User::factory()->create([
            'role' => 'customer',
        ]);

        $product = Product::factory()->create([
            'stock' => 4_294_967_295,
        ]);

        $order = Order::factory()->create([
            'user_id' => $customer->id,
            'total' => '10.00',
            'currency' => 'USD',
            'status' => 'pending',
        ]);

        $order->items()->create([
            'product_id' => $product->id,
            'product_name' => $product->name,
            'quantity' => 1,
            'price' => '10.00',
            'currency' => 'USD',
            'converted_price' => '10.00',
        ]);

        $response = $this->actingAs($admin)
            ->patch(route('admin.orders.status', $order), [
                'status' => 'cancelled',
            ]);

        $response->assertSessionHasErrors('status');

        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'status' => 'pending',
        ]);

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'stock' => 4_294_967_295,
        ]);
    }


    public function test_customer_order_list_redirects_to_last_page_when_page_is_out_of_range(): void
    {
        $customer = User::factory()->create([
            'role' => 'customer',
        ]);

        Order::factory()->create([
            'user_id' => $customer->id,
        ]);

        $response = $this->actingAs($customer)
            ->get(route('orders.index', ['page' => 999]));

        $response->assertRedirect(route('orders.index', ['page' => 1]));
    }

    public function test_admin_order_list_redirects_to_last_page_when_page_is_out_of_range(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
        ]);

        $customer = User::factory()->create([
            'role' => 'customer',
        ]);

        Order::factory()->create([
            'user_id' => $customer->id,
        ]);

        $response = $this->actingAs($admin)
            ->get(route('admin.orders.index', ['page' => 999]));

        $response->assertRedirect(route('admin.orders.index', ['page' => 1]));
    }

}