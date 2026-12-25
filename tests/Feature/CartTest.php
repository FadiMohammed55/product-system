<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use App\Services\CurrencyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CartTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_can_view_cart(): void
    {
        $customer = User::factory()->create([
            'role' => 'customer',
        ]);

        $response = $this->actingAs($customer)
            ->get('/cart');

        $response->assertOk();
    }

    public function test_cart_displays_product_image_from_public_storage(): void
    {
        Storage::fake('public');

        $customer = User::factory()->create([
            'role' => 'customer',
        ]);

        $imagePath = 'products/test-product.jpg';

        Storage::disk('public')->put($imagePath, 'fake image content');

        $product = Product::factory()->create([
            'name' => 'Test Product',
            'image' => $imagePath,
            'stock' => 5,
        ]);

        $response = $this->actingAs($customer)
            ->withSession([
                'cart' => [
                    $product->id => 1,
                ],
            ])
            ->get(route('cart.index'));

        $response->assertOk();

        $response->assertSee(
            asset('storage/' . $imagePath),
            false
        );

        $response->assertSee('alt="Test Product"', false);
    }

    public function test_cart_displays_placeholder_when_product_image_is_missing(): void
    {
        Storage::fake('public');

        $customer = User::factory()->create([
            'role' => 'customer',
        ]);

        $product = Product::factory()->create([
            'name' => 'Missing Image Product',
            'image' => 'products/missing-image.jpg',
            'stock' => 5,
        ]);

        $response = $this->actingAs($customer)
            ->withSession([
                'cart' => [
                    $product->id => 1,
                ],
            ])
            ->get(route('cart.index'));

        $response->assertOk();

        $response->assertSee(
            'cart-product-placeholder',
            false
        );

        $response->assertDontSee(
            'storage/products/missing-image.jpg',
            false
        );
    }

    public function test_customer_can_add_product_to_cart(): void
    {
        $customer = User::factory()->create([
            'role' => 'customer',
        ]);

        $product = Product::factory()->create([
            'stock' => 5,
        ]);

        $response = $this->actingAs($customer)
            ->post("/cart/{$product->id}");

        $response->assertRedirect('/products');

        $response->assertSessionHas('cart', [
            $product->id => 1,
        ]);
    }

    public function test_customer_cannot_add_more_than_available_stock(): void
    {
        $customer = User::factory()->create([
            'role' => 'customer',
        ]);

        $product = Product::factory()->create([
            'stock' => 2,
        ]);

        $response = $this->actingAs($customer)
            ->post("/cart/{$product->id}");

        $response->assertRedirect('/products');

        $response = $this->actingAs($customer)
            ->post("/cart/{$product->id}");

        $response->assertRedirect('/products');

        $response = $this->actingAs($customer)
            ->post("/cart/{$product->id}");

        $response->assertRedirect('/products');

        $response->assertSessionHas(
            'error',
            'This product is out of stock or the maximum available quantity has been reached.'
        );

        $this->assertSame(
            2,
            session('cart')[$product->id]
        );
    }

    public function test_adding_same_product_increases_quantity(): void
    {
        $customer = User::factory()->create([
            'role' => 'customer',
        ]);

        $product = Product::factory()->create([
            'stock' => 5,
        ]);

        $this->actingAs($customer)
            ->post("/cart/{$product->id}");

        $this->actingAs($customer)
            ->post("/cart/{$product->id}");

        $this->assertEquals(
            2,
            session('cart')[$product->id]
        );
    }

    public function test_customer_can_update_product_quantity(): void
    {
        $customer = User::factory()->create([
            'role' => 'customer',
        ]);

        $product = Product::factory()->create([
            'stock' => 5,
        ]);

        $response = $this->actingAs($customer)
            ->withSession([
                'cart' => [
                    $product->id => 1,
                ],
            ])
            ->patch("/cart/{$product->id}", [
                'quantity' => 5,
            ]);

        $response->assertRedirect('/cart');

        $response->assertSessionHas('cart', [
            $product->id => 5,
        ]);
    }

    public function test_customer_cannot_update_invalid_quantity(): void
    {
        $customer = User::factory()->create([
            'role' => 'customer',
        ]);

        $product = Product::factory()->create();

        $response = $this->actingAs($customer)
            ->withSession([
                'cart' => [
                    $product->id => 1,
                ],
            ])
            ->patch("/cart/{$product->id}", [
                'quantity' => 0,
            ]);

        $response->assertSessionHasErrors([
            'quantity',
        ]);
    }

    public function test_cart_displays_validation_error_for_invalid_quantity(): void
    {
        $customer = User::factory()->create([
            'role' => 'customer',
        ]);

        $product = Product::factory()->create([
            'stock' => 5,
        ]);

        $response = $this->actingAs($customer)
            ->withSession([
                'cart' => [
                    $product->id => 1,
                ],
            ])
            ->from(route('cart.index'))
            ->followingRedirects()
            ->patch(route('cart.update', $product), [
                'quantity' => 0,
            ]);

        $response->assertOk();

        $response->assertSee(
            'The quantity field must be at least 1.'
        );
    }

    public function test_customer_can_remove_product_from_cart(): void
    {
        $customer = User::factory()->create([
            'role' => 'customer',
        ]);

        $product = Product::factory()->create();

        $response = $this->actingAs($customer)
            ->withSession([
                'cart' => [
                    $product->id => 2,
                ],
            ])
            ->delete("/cart/{$product->id}");

        $response->assertRedirect('/cart');

        $response->assertSessionHas('cart', []);
    }

    public function test_guest_cannot_access_cart(): void
    {
        $response = $this->get('/cart');

        $response->assertRedirect('/login');
    }

    public function test_guest_cannot_add_product_to_cart(): void
    {
        $product = Product::factory()->create();

        $response = $this->post("/cart/{$product->id}");

        $response->assertRedirect('/login');
    }

    public function test_cart_removes_products_that_no_longer_exist(): void
    {
        $customer = User::factory()->create([
            'role' => 'customer',
        ]);

        $product = Product::factory()->create([
            'name' => 'Deleted Product',
            'price' => 100,
            'currency' => 'USD',
        ]);

        $productId = $product->id;

        // Add the product to the cart.
        $this->withSession([
            'cart' => [
                $productId => 2,
            ],
        ]);

        // Delete the product after it was added to the cart.
        $product->delete();

        $response = $this->actingAs($customer)
            ->get('/cart');

        $response->assertOk();

        $response->assertSessionHas(
            'error',
            'Some Products in your cart are no longer available.'
        );

        // The deleted product should no longer exist in the cart.
        $cart = session('cart', []);

        $this->assertArrayNotHasKey($productId, $cart);
    }

    public function test_cart_handles_unsupported_product_currency(): void
    {
        $customer = User::factory()->create([
            'role' => 'customer',
        ]);

        $product = Product::factory()->create([
            'name' => 'Unsupported Currency Product',
            'price' => 100,
            'currency' => 'GBP',
        ]);

        $response = $this->actingAs($customer)
            ->withSession([
                'cart' => [
                    $product->id => 1,
                ],
            ])
            ->get('/cart');

        $response->assertOk();

        $response->assertSessionHas(
            'error',
            'Some products were removed because they have an unsupported currency.'
        );

        $response->assertSessionHas('cart', []);

        $response->assertSee('Your Cart is Empty');
    }

    public function test_cart_calculates_total_for_mixed_currencies(): void
    {
        $customer = User::factory()->create([
            'role' => 'customer',
        ]);

        $usdProduct = Product::factory()->create([
            'name' => 'USD Product',
            'price' => 100,
            'currency' => 'USD',
            'stock' => 5,
        ]);

        $eurProduct = Product::factory()->create([
            'name' => 'EUR Product',
            'price' => 100,
            'currency' => 'EUR',
            'stock' => 5,
        ]);

        $response = $this->actingAs($customer)
            ->withSession([
                'cart' => [
                    $usdProduct->id => 1,
                    $eurProduct->id => 2,
                ],
            ])
            ->get('/cart');

        $response->assertOk();

        // 100 USD + (100 EUR × 1.15 × 2) = 330 USD
        $response->assertSee('330.00');
        $response->assertSee('USD');
    }

    public function test_customer_cannot_add_out_of_stock_product(): void
    {
        $customer = User::factory()->create([
            'role' => 'customer',
        ]);

        $product = Product::factory()->create([
            'stock' => 0,
        ]);

        $response = $this->actingAs($customer)
            ->post("/cart/{$product->id}");

        $response->assertRedirect('/products');

        $response->assertSessionHas(
            'error',
            'This product is out of stock or the maximum available quantity has been reached.'
        );

        $response->assertSessionMissing('cart');
    }

    public function test_customer_cannot_update_quantity_beyond_available_stock(): void
    {
        $customer = User::factory()->create([
            'role' => 'customer',
        ]);

        $product = Product::factory()->create([
            'stock' => 5,
        ]);

        $response = $this->actingAs($customer)
            ->withSession([
                'cart' => [
                    $product->id => 2,
                ],
            ])
            ->patch("/cart/{$product->id}", [
                'quantity' => 6,
            ]);

        $response->assertRedirect('/cart');

        $response->assertSessionHas(
            'error',
            'Requested quantity is greater than the available stock or maximum allowed quantity.'
        );

        $response->assertSessionHas('cart', [
            $product->id => 2,
        ]);
    }

    public function test_customer_cannot_add_product_with_unsupported_currency(): void
    {
        $customer = User::factory()->create([
            'role' => 'customer',
        ]);

        $product = Product::factory()->create([
            'currency' => 'GBP',
            'stock' => 5,
        ]);

        $response = $this->actingAs($customer)
            ->post("/cart/{$product->id}");

        $response->assertRedirect('/products');

        $response->assertSessionHas(
            'error',
            'This product cannot be added because it has an unsupported currency.'
        );

        $response->assertSessionMissing('cart');
    }

    public function test_cart_calculates_decimal_prices_using_minor_units(): void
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
            ->get(route('cart.index'))
            ->assertOk()
            ->assertViewHas('convertedPrices', function ($prices) use ($product) {
                return $prices[$product->id] === 22.99;
            })
            ->assertViewHas('total', 68.97);
    }

    public function test_cart_removes_invalid_session_quantities(): void
    {
        $customer = User::factory()->create([
            'role' => 'customer',
        ]);

        $products = Product::factory()->count(6)->create();

        $cart = [
            $products[0]->id => 0,
            $products[1]->id => -2,
            $products[2]->id => 1.5,
            $products[3]->id => 'invalid',
            $products[4]->id => 100,
            $products[5]->id => [],
        ];

        $response = $this->actingAs($customer)
            ->withSession([
                'cart' => $cart,
            ])
            ->get('/cart');

        $response->assertOk();

        $response->assertSessionHas('cart', []);

        $response->assertSessionHas(
            'error',
            'Some invalid cart items were removed.'
        );
    }

    public function test_customer_cannot_add_more_than_99_units_of_product(): void
    {
        $customer = User::factory()->create([
            'role' => 'customer',
        ]);

        $product = Product::factory()->create([
            'stock' => 150,
        ]);

        $response = $this->actingAs($customer)
            ->withSession([
                'cart' => [
                    $product->id => 99,
                ],
            ])
            ->post("/cart/{$product->id}");

        $response->assertRedirect('/products');

        $response->assertSessionHas(
            'error',
            'This product is out of stock or the maximum available quantity has been reached.'
        );

        $response->assertSessionHas('cart', [
            $product->id => 99,
        ]);
    }

    public function test_customer_cannot_update_product_not_in_cart(): void
    {
        $customer = User::factory()->create([
            'role' => 'customer',
        ]);

        $product = Product::factory()->create();

        $response = $this->actingAs($customer)
            ->withSession([
                'cart' => [],
            ])
            ->patch("/cart/{$product->id}", [
                'quantity' => 2,
            ]);

        $response->assertRedirect('/cart');

        $response->assertSessionHas(
            'error',
            'This product is no longer in your cart.'
        );

        $response->assertSessionHas('cart', []);
    }

    public function test_customer_cannot_update_quantity_above_99(): void
    {
        $customer = User::factory()->create([
            'role' => 'customer',
        ]);

        $product = Product::factory()->create([
            'stock' => 150,
        ]);

        $response = $this->actingAs($customer)
            ->withSession([
                'cart' => [
                    $product->id => 1,
                ],
            ])
            ->patch("/cart/{$product->id}", [
                'quantity' => 100,
            ]);

        $response->assertSessionHasErrors([
            'quantity',
        ]);

        $response->assertSessionHas('cart', [
            $product->id => 1,
        ]);
    }

    public function test_cart_disables_checkout_when_total_exceeds_supported_limit(): void
    {
        $customer = User::factory()->create([
            'role' => 'customer',
        ]);

        $product = Product::factory()->create([
            'price' => '1.00',
            'currency' => 'USD',
            'stock' => 2,
        ]);

        $currencyService = \Mockery::mock(CurrencyService::class);
        $currencyService->shouldReceive('convertToBaseMinorUnits')
            ->once()
            ->andReturn(CurrencyService::MAX_ORDER_TOTAL_MINOR_UNITS);
        $currencyService->shouldReceive('baseCurrency')
            ->once()
            ->andReturn('USD');

        $this->app->instance(CurrencyService::class, $currencyService);

        $response = $this->actingAs($customer)
            ->withSession([
                'cart' => [$product->id => 2],
            ])
            ->get(route('cart.index'));

        $response->assertOk();
        $response->assertViewHas('totalExceedsMaximum', true);
        $response->assertViewHas('total', null);
    }

}