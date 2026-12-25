<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\CurrencyService;
use PDOException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CheckoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_can_checkout_cart(): void
    {
        $customer = User::factory()->create([
            'role' => 'customer',
        ]);

        $product = Product::factory()->create([
            'price' => 100,
        ]);

        $response = $this->actingAs($customer)
            ->withSession([
                'cart' => [
                    $product->id => 2,
                ],
            ])
            ->post('/checkout');

        $response->assertRedirect();

        $this->assertDatabaseHas('orders', [
            'user_id' => $customer->id,
            'total' => 200,
            'status' => 'pending',
        ]);

        $order = Order::where('user_id', $customer->id)->first();

        $this->assertDatabaseHas('order_items', [
            'order_id' => $order->id,
            'product_id' => $product->id,
            'quantity' => 2,
            'price' => 100,
        ]);
    }

    public function test_checkout_calculates_total_correctly(): void
    {
        $customer = User::factory()->create([
            'role' => 'customer',
        ]);

        $productOne = Product::factory()->create([
            'price' => 100,
        ]);

        $productTwo = Product::factory()->create([
            'price' => 50,
        ]);

        $response = $this->actingAs($customer)
            ->withSession([
                'cart' => [
                    $productOne->id => 2,
                    $productTwo->id => 3,
                ],
            ])
            ->post('/checkout');

        $response->assertRedirect();

        $this->assertDatabaseHas('orders', [
            'user_id' => $customer->id,
            'total' => 350,
        ]);
    }

    public function test_cart_is_cleared_after_successful_checkout(): void
    {
        $customer = User::factory()->create([
            'role' => 'customer',
        ]);

        $product = Product::factory()->create([
            'price' => 100,
        ]);

        $response = $this->actingAs($customer)
            ->withSession([
                'cart' => [
                    $product->id => 2,
                ],
            ])
            ->post('/checkout');

        $response->assertRedirect();

        $response->assertSessionMissing('cart');
    }

    public function test_checkout_fails_when_cart_is_empty(): void
    {
        $customer = User::factory()->create([
            'role' => 'customer',
        ]);

        $response = $this->actingAs($customer)
            ->withSession([
                'cart' => [],
            ])
            ->post('/checkout');

        $response->assertRedirect('/cart');

        $response->assertSessionHas('error', 'Your cart is empty');

        $this->assertDatabaseCount('orders', 0);
    }

    public function test_guest_cannot_checkout(): void
    {
        $response = $this->post('/checkout');

        $response->assertRedirect('/login');

        $this->assertDatabaseCount('orders', 0);
    }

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

    public function test_customer_can_view_their_order_details(): void
    {
        $customer = User::factory()->create([
            'role' => 'customer',
        ]);

        $product = Product::factory()->create();

        $order = Order::factory()->create([
            'user_id' => $customer->id,
        ]);

        $order->items()->create([
            'product_id' => $product->id,
            'quantity' => 2,
            'price' => $product->price,
        ]);

        $response = $this->actingAs($customer)
            ->get("/orders/{$order->id}");

        $response->assertOk();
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

    public function test_checkout_converts_mixed_currencies_to_usd(): void
    {
        $customer = User::factory()->create([
            'role' => 'customer',
        ]);

        $usdProduct = Product::factory()->create([
            'name' => 'USD Product',
            'price' => 100,
            'currency' => 'USD',
            'stock' => 2,
        ]);

        $eurProduct = Product::factory()->create([
            'name' => 'EUR Product',
            'price' => 100,
            'currency' => 'EUR',
            'stock' => 1,
        ]);

        $ilsProduct = Product::factory()->create([
            'name' => 'ILS Product',
            'price' => 100,
            'currency' => 'ILS',
            'stock' => 3,
        ]);

        $response = $this->actingAs($customer)
            ->withSession([
                'cart' => [
                    $usdProduct->id => 2,
                    $eurProduct->id => 1,
                    $ilsProduct->id => 3,
                ],
            ])
            ->post('/checkout');

        $response->assertRedirect();

        $order = Order::where('user_id', $customer->id)->first();

        $this->assertNotNull($order);

        $this->assertSame('USD', $order->currency);

        $this->assertEquals(414.00, $order->total);

        $this->assertDatabaseHas('order_items', [
            'order_id' => $order->id,
            'product_id' => $usdProduct->id,
            'product_name' => 'USD Product',
            'quantity' => 2,
            'price' => 100,
            'currency' => 'USD',
            'converted_price' => 100,
        ]);

        $this->assertDatabaseHas('order_items', [
            'order_id' => $order->id,
            'product_id' => $eurProduct->id,
            'product_name' => 'EUR Product',
            'quantity' => 1,
            'price' => 100,
            'currency' => 'EUR',
            'converted_price' => 115,
        ]);

        $this->assertDatabaseHas('order_items', [
            'order_id' => $order->id,
            'product_id' => $ilsProduct->id,
            'product_name' => 'ILS Product',
            'quantity' => 3,
            'price' => 100,
            'currency' => 'ILS',
            'converted_price' => 33,
        ]);
    }

    public function test_order_keeps_product_snapshot_after_product_is_updated(): void
    {
        $customer = User::factory()->create([
            'role' => 'customer'
        ]);

        $product = Product::factory()->create([
            'name' => 'Original Product',
            'price' => 100,
            'currency' => 'EUR'
        ]);

        $response = $this->actingAs($customer)
            ->withSession([
                'cart' => [
                    $product->id => 2,
                ],
            ])
            ->post('/checkout');

        $response->assertRedirect();

        $order = Order::where('user_id', $customer->id)->first();

        $this->assertNotNull($order);

        $product->update([
            'name' => 'Updated Product',
            'price' => 200,
            'currency' => 'USD',
        ]);

        $orderItem = $order->items()->first();

        $this->assertNotNull($orderItem);
        $this->assertSame('Original Product', $orderItem->product_name);
        $this->assertEquals(100, $orderItem->price);
        $this->assertSame('EUR', $orderItem->currency);
        $this->assertEquals(115, $orderItem->converted_price);
        $this->assertEquals(2, $orderItem->quantity);

        $this->assertEquals(230, $order->total);
        $this->assertSame('USD', $order->currency);
    }

    public function test_order_item_keeps_snapshot_after_product_is_deleted(): void
    {
        $customer = User::factory()->create([
            'role' => 'customer'
        ]);

        $product = Product::factory()->create([
            'name' => 'Deleted Product',
            'price' => 100,
            'currency' => 'EUR',
        ]);

        $this->assertNotNull($product->id);

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
        ]);

        $response = $this->actingAs($customer)
            ->withSession([
                'cart' => [
                    $product->id => 2,
                ],
            ])
            ->post('/checkout');

        $response->assertRedirect();

        $order = Order::where('user_id', $customer->id)->first();

        $this->assertNotNull($order);

        $orderItem = $order->items()->first();

        $this->assertNotNull($orderItem);

        $productId = $product->id;

        $product->delete();

        $this->assertDatabaseMissing('products', [
            'id' => $productId,
        ]);

        $orderItem = $order->items()->first();

        $this->assertNotNull($orderItem);

        $this->assertNull($orderItem->product_id);

        $this->assertSame('Deleted Product', $orderItem->product_name);
        $this->assertEquals(100, $orderItem->price);
        $this->assertSame('EUR', $orderItem->currency);
        $this->assertEquals(115, $orderItem->converted_price);
        $this->assertEquals(2, $orderItem->quantity);

        $this->assertEquals(230, $order->total);
        $this->assertSame('USD', $order->currency);
    }

    public function test_customer_can_view_order_with_deleted_product(): void
    {
        $customer = User::factory()->create([
            'role' => 'customer',
        ]);

        $product = Product::factory()->create([
            'name' => 'Deleted Product',
            'price' => 100,
            'currency' => 'EUR',
        ]);

        $response = $this->actingAs($customer)
            ->withSession([
                'cart' => [
                    $product->id => 2,
                ],
            ])
            ->post('/checkout');

        $response->assertRedirect();

        $order = Order::where('user_id', $customer->id)->first();

        $this->assertNotNull($order);

        $product->delete();

        $response = $this->actingAs($customer)
            ->get("/orders/{$order->id}");

        $response->assertOk();

        $response->assertSee('Deleted Product');
        $response->assertSee('Product no longer available');
        $response->assertSee('100.00');
        $response->assertSee('EUR');
        $response->assertSee('115.00');
        $response->assertSee('USD');
        $response->assertSee('230');
    }

    public function test_admin_can_view_order_with_deleted_product(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
        ]);

        $customer = User::factory()->create([
            'role' => 'customer',
        ]);

        $product = Product::factory()->create([
            'name' => 'Deleted Product',
            'price' => 100,
            'currency' => 'EUR',
            'stock' => 2,
        ]);

        $response = $this->actingAs($customer)
            ->withSession([
                'cart' => [
                    $product->id => 2,
                ],
            ])
            ->post('/checkout');

        $response->assertRedirect();

        $order = Order::where('user_id', $customer->id)->first();

        $this->assertNotNull($order);

        $product->delete();

        $response = $this->actingAs($admin)
            ->get("/admin/orders/{$order->id}");

        $response->assertOk();

        $response->assertSee('Deleted Product');
        $response->assertSee('Product no longer available');
        $response->assertSee('100.00');
        $response->assertSee('EUR');
        $response->assertSee('115.00');
        $response->assertSee('USD');
        $response->assertSee('230.00');
    }

    public function test_checkout_fails_when_product_in_cart_no_longer_exists(): void
    {
        $customer = User::factory()->create([
            'role' => 'customer',
        ]);

        $product = Product::factory()->create([
            'price' => 100,
            'currency' => 'USD',
        ]);

        $productId = $product->id;

        // Product exists when it is added to the cart
        $this->assertDatabaseHas('products', [
            'id' => $productId,
        ]);

        // Product is deleted before checkout
        $product->delete();

        $this->assertDatabaseMissing('products', [
            'id' => $productId,
        ]);

        // Customer still has the deleted product in the cart
        $response = $this->actingAs($customer)
            ->withSession([
                'cart' => [
                    $productId => 2,
                ],
            ])
            ->post('/checkout');

        // Checkout should return the customer to the cart
        $response->assertRedirect('/cart');

        // The correct error should be shown
        $response->assertSessionHas(
            'error',
            'Some products in your cart are no longer available.'
        );

        // No order should have been created
        $this->assertDatabaseCount('orders', 0);

        // The cart should still contain the deleted product
        $this->assertNotEmpty(session('cart'));

        $this->assertSame(
            2,
            session('cart')[$productId]
        );
    }

    public function test_checkout_decreases_product_stock(): void
    {
        $customer = User::factory()->create([
            'role' => 'customer',
        ]);

        $product = Product::factory()->create([
            'price' => 100,
            'stock' => 10,
        ]);

        $response = $this->actingAs($customer)
            ->withSession([
                'cart' => [
                    $product->id => 3,
                ],
            ])
            ->post('/checkout');

        $response->assertRedirect();

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'stock' => 7,
        ]);
    }

    public function test_checkout_fails_when_cart_quantity_exceeds_stock(): void
    {
        $customer = User::factory()->create([
            'role' => 'customer',
        ]);

        $product = Product::factory()->create([
            'price' => 100,
            'stock' => 2,
        ]);

        $response = $this->actingAs($customer)
            ->withSession([
                'cart' => [
                    $product->id => 5,
                ],
            ])
            ->post('/checkout');

        $response->assertRedirect('/cart');

        $response->assertSessionHas(
            'error',
            "Insufficient stock for product: {$product->name}"
        );

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'stock' => 2,
        ]);

        $this->assertSame(
            5,
            session('cart')[$product->id]
        );
    }

    public function test_checkout_succeeds_when_cart_quantity_equals_stock(): void
    {
        $customer = User::factory()->create([
            'role' => 'customer',
        ]);

        $product = Product::factory()->create([
            'price' => 100,
            'stock' => 3,
        ]);

        $response = $this->actingAs($customer)
            ->withSession([
                'cart' => [
                    $product->id => 3,
                ],
            ])
            ->post('/checkout');

        $response->assertRedirect();

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'stock' => 0,
        ]);

        $this->assertDatabaseCount('orders', 1);

        $response->assertSessionMissing('cart');
    }


    public function test_checkout_rolls_back_all_changes_when_one_product_has_insufficient_stock(): void
    {
        $customer = User::factory()->create([
            'role' => 'customer',
        ]);

        $availableProduct = Product::factory()->create([
            'name' => 'iPhone',
            'price' => 100,
            'stock' => 10,
        ]);

        $unavailableProduct = Product::factory()->create([
            'name' => 'MacBook',
            'price' => 500,
            'stock' => 2,
        ]);

        $response = $this->actingAs($customer)
            ->withSession([
                'cart' => [
                    $availableProduct->id => 2,
                    $unavailableProduct->id => 5,
                ],
            ])
            ->post('/checkout');

        // Checkout should fail.
        $response->assertRedirect('/cart');

        $response->assertSessionHas(
            'error',
            "Insufficient stock for product: {$unavailableProduct->name}"
        );

        // No order should be created.
        $this->assertDatabaseCount('orders', 0);

        $this->assertDatabaseCount('order_items', 0);

        // Both products should keep their original stock.
        $this->assertDatabaseHas('products', [
            'id' => $availableProduct->id,
            'stock' => 10,
        ]);

        $this->assertDatabaseHas('products', [
            'id' => $unavailableProduct->id,
            'stock' => 2,
        ]);

        // The cart should remain unchanged.
        $this->assertSame(
            [
                $availableProduct->id => 2,
                $unavailableProduct->id => 5,
            ],
            session('cart')
        );
    }

    public function test_checkout_fails_when_product_has_unsupported_currency(): void
    {
        $customer = User::factory()->create([
            'role' => 'customer',
        ]);

        $product = Product::factory()->create([
            'name' => 'Unsupported Currency Product',
            'price' => 100,
            'currency' => 'GBP',
            'stock' => 5,
        ]);

        $response = $this->actingAs($customer)
            ->withSession([
                'cart' => [
                    $product->id => 2,
                ],
            ])
            ->post('/checkout');

        $response->assertRedirect('/cart');

        $response->assertSessionHas(
            'error',
            'One or more products have an unsupported currency.'
        );

        $this->assertDatabaseCount('orders', 0);

        $this->assertDatabaseCount('order_items', 0);

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'stock' => 5,
        ]);

        $this->assertSame(
            2,
            session('cart')[$product->id]
        );
    }

    public function test_checkout_does_not_catch_unexpected_database_exceptions(): void
    {
        $customer = User::factory()->create([
            'role' => 'customer',
        ]);

        $product = Product::factory()->create([
            'currency' => 'USD',
            'stock' => 5,
        ]);

        $currencyService = \Mockery::mock(CurrencyService::class);

        $currencyService->shouldReceive('rate')
            ->once()
            ->with('USD')
            ->andThrow(new PDOException('Simulated database failure'));

        $this->app->instance(CurrencyService::class, $currencyService);

        $this->withoutExceptionHandling();

        try {
            $this->actingAs($customer)
                ->withSession([
                    'cart' => [
                        $product->id => 2,
                    ],
                ])
                ->post('/checkout');

            $this->fail('Expected PDOException was not thrown.');
        } catch (PDOException $exception) {
            $this->assertSame(
                'Simulated database failure',
                $exception->getMessage()
            );
        }

        $this->assertDatabaseCount('orders', 0);

        $this->assertDatabaseCount('order_items', 0);

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'stock' => 5,
        ]);
    }

    public function test_checkout_calculates_decimal_prices_and_order_total_accurately(): void
    {
        $customer = User::factory()->create([
            'role' => 'customer',
        ]);

        $product = Product::factory()->create([
            'price' => '19.99',
            'currency' => 'EUR',
            'stock' => 10,
        ]);

        $this->actingAs($customer)
            ->withSession([
                'cart' => [
                    $product->id => 3,
                ],
            ])
            ->post(route('checkout.store'))
            ->assertRedirect();

        $order = Order::where('user_id', $customer->id)->firstOrFail();

        $this->assertSame('68.97', (string) $order->total);

        $this->assertDatabaseHas('order_items', [
            'order_id' => $order->id,
            'product_id' => $product->id,
            'price' => '19.99',
            'currency' => 'EUR',
            'converted_price' => '22.99',
            'quantity' => 3,
        ]);

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'stock' => 7,
        ]);
    }

    public function test_checkout_rejects_invalid_session_quantities(): void
    {
        $customer = User::factory()->create([
            'role' => 'customer',
        ]);

        $product = Product::factory()->create([
            'price' => 100,
            'stock' => 10,
        ]);

        $invalidQuantities = [
            0,
            -1,
            1.5,
            'invalid',
            100,
            [],
        ];

        foreach ($invalidQuantities as $quantity) {
            $response = $this->actingAs($customer)
                ->withSession([
                    'cart' => [
                        $product->id => $quantity,
                    ],
                ])
                ->post('/checkout');

            $response->assertRedirect('/cart');

            $response->assertSessionHas(
                'error',
                'Your cart contains invalid quantities. Please review your cart.'
            );

            $this->assertDatabaseCount('orders', 0);

            $this->assertDatabaseCount('order_items', 0);

            $this->assertDatabaseHas('products', [
                'id' => $product->id,
                'stock' => 10,
            ]);

            $this->assertSame(
                $quantity,
                session('cart')[$product->id]
            );
        }
    }

    public function test_checkout_rejects_cart_that_is_not_an_array(): void
    {
        $customer = User::factory()->create([
            'role' => 'customer',
        ]);

        $response = $this->actingAs($customer)
            ->withSession([
                'cart' => 'invalid-cart-data',
            ])
            ->post('/checkout');

        $response->assertRedirect('/cart');

        $response->assertSessionHas(
            'error',
            'Your cart contains invalid data. Please review your cart.'
        );

        $this->assertDatabaseCount('orders', 0);
    }

    public function test_checkout_rolls_back_order_items_and_stock_when_item_creation_fails(): void
    {
        $customer = User::factory()->create([
            'role' => 'customer',
        ]);

        $firstProduct = Product::factory()->create([
            'price' => 100,
            'currency' => 'USD',
            'stock' => 10,
        ]);

        $secondProduct = Product::factory()->create([
            'price' => 100,
            'currency' => 'USD',
            'stock' => 8,
        ]);

        $currencyService = \Mockery::mock(CurrencyService::class);

        $currencyService->shouldReceive('rate')
            ->twice()
            ->with('USD')
            ->andReturn(1);

        $currencyService->shouldReceive('baseCurrency')
            ->once()
            ->andReturn('USD');

        $currencyService->shouldReceive('convertToBaseMinorUnits')
            ->twice()
            ->with('100.00', 'USD')
            ->andReturn(10000);

        $formatCallCount = 0;

        $currencyService->shouldReceive('formatMinorUnits')
            ->times(3)
            ->andReturnUsing(function ($amount) use (&$formatCallCount) {
                $formatCallCount++;

                if ($formatCallCount === 3) {
                    throw new PDOException('Simulated order item failure');
                }

                return number_format($amount / 100, 2, '.', '');
            });

        $this->app->instance(CurrencyService::class, $currencyService);

        $this->withoutExceptionHandling();

        try {
            $this->actingAs($customer)
                ->withSession([
                    'cart' => [
                        $firstProduct->id => 2,
                        $secondProduct->id => 3,
                    ],
                ])
                ->post('/checkout');

            $this->fail('Expected PDOException was not thrown.');
        } catch (PDOException $exception) {
            $this->assertSame(
                'Simulated order item failure',
                $exception->getMessage()
            );
        }

        // The order and its items must be rolled back.
        $this->assertDatabaseCount('orders', 0);

        $this->assertDatabaseCount('order_items', 0);

        // Both products must retain their original stock.
        $this->assertDatabaseHas('products', [
            'id' => $firstProduct->id,
            'stock' => 10,
        ]);

        $this->assertDatabaseHas('products', [
            'id' => $secondProduct->id,
            'stock' => 8,
        ]);

        // The cart must remain available after the failure.
        $this->assertSame([
            $firstProduct->id => 2,
            $secondProduct->id => 3,
        ], session('cart'));
    }

    public function test_checkout_saves_converted_prices_above_the_old_decimal_limit(): void
    {
        $customer = User::factory()->create([
            'role' => 'customer',
        ]);

        $product = Product::factory()->create([
            'price' => '99999999.99',
            'currency' => 'EUR',
            'stock' => 1,
        ]);

        $response = $this->actingAs($customer)
            ->withSession([
                'cart' => [$product->id => 1],
            ])
            ->post(route('checkout.store'));

        $order = Order::query()->firstOrFail();

        $response->assertRedirect(route('orders.show', $order));

        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'total' => '114999999.99',
        ]);

        $this->assertDatabaseHas('order_items', [
            'order_id' => $order->id,
            'product_id' => $product->id,
            'converted_price' => '114999999.99',
        ]);

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'stock' => 0,
        ]);
    }

    public function test_checkout_rejects_totals_above_the_supported_order_limit(): void
    {
        $customer = User::factory()->create([
            'role' => 'customer',
        ]);

        $firstProduct = Product::factory()->create([
            'price' => '1.00',
            'currency' => 'USD',
            'stock' => 1,
        ]);

        $secondProduct = Product::factory()->create([
            'price' => '1.00',
            'currency' => 'USD',
            'stock' => 1,
        ]);

        $currencyService = \Mockery::mock(CurrencyService::class);
        $currencyService->shouldReceive('rate')
            ->twice()
            ->with('USD')
            ->andReturn(1.0);
        $currencyService->shouldReceive('convertToBaseMinorUnits')
            ->twice()
            ->andReturn(600_000_000_000_000);

        $this->app->instance(CurrencyService::class, $currencyService);

        $response = $this->actingAs($customer)
            ->withSession([
                'cart' => [
                    $firstProduct->id => 1,
                    $secondProduct->id => 1,
                ],
            ])
            ->post(route('checkout.store'));

        $response->assertRedirect(route('cart.index'));
        $response->assertSessionHas(
            'error',
            'The order total exceeds the maximum supported amount.'
        );

        $this->assertDatabaseCount('orders', 0);

        $this->assertDatabaseHas('products', [
            'id' => $firstProduct->id,
            'stock' => 1,
        ]);

        $this->assertDatabaseHas('products', [
            'id' => $secondProduct->id,
            'stock' => 1,
        ]);
    }

}