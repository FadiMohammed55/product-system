<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminProductTest extends TestCase
{
    use RefreshDatabase;

    private function createAdmin(): User
    {
        return User::factory()->create([
            'role' => 'admin',
        ]);
    }

    public function test_admin_can_search_products_by_name(): void
    {
        $admin = $this->createAdmin();

        Product::factory()->create([
            'name' => 'Gaming Laptop',
        ]);

        Product::factory()->create([
            'name' => 'Wireless Mouse',
        ]);

        $response = $this->actingAs($admin)
            ->get('/admin/products?search=Laptop');

        $response->assertOk();
        $response->assertSee('Gaming Laptop');
        $response->assertDontSee('Wireless Mouse');
    }

    public function test_admin_can_filter_products_by_category(): void
    {
        $admin = $this->createAdmin();

        $phones = Category::factory()->create([
            'name' => 'Phones',
        ]);

        $laptops = Category::factory()->create([
            'name' => 'Laptops',
        ]);

        Product::factory()->create([
            'name' => 'Test Phone',
            'category_id' => $phones->id,
        ]);

        Product::factory()->create([
            'name' => 'Test Laptop',
            'category_id' => $laptops->id,
        ]);

        $response = $this->actingAs($admin)
            ->get('/admin/products?category_id=' . $phones->id);

        $response->assertOk();
        $response->assertSee('Test Phone');
        $response->assertDontSee('Test Laptop');
    }

    public function test_admin_can_filter_products_by_currency(): void
    {
        $admin = $this->createAdmin();

        Product::factory()->create([
            'name' => 'USD Product',
            'currency' => 'USD',
        ]);

        Product::factory()->create([
            'name' => 'EUR Product',
            'currency' => 'EUR',
        ]);

        $response = $this->actingAs($admin)
            ->get('/admin/products?currency=USD');

        $response->assertOk();
        $response->assertSee('USD Product');
        $response->assertDontSee('EUR Product');
    }

    public function test_admin_can_filter_products_by_stock_status(): void
    {
        $admin = $this->createAdmin();

        Product::factory()->create([
            'name' => 'Empty Stock Product',
            'stock' => 0,
        ]);

        Product::factory()->create([
            'name' => 'Low Stock Product',
            'stock' => 3,
        ]);

        Product::factory()->create([
            'name' => 'Available Stock Product',
            'stock' => 10,
        ]);

        $response = $this->actingAs($admin)
            ->get('/admin/products?stock=low');

        $response->assertOk();
        $response->assertSee('Low Stock Product');
        $response->assertDontSee('Empty Stock Product');
        $response->assertDontSee('Available Stock Product');
    }

    public function test_admin_can_combine_product_filters(): void
    {
        $admin = $this->createAdmin();

        $category = Category::factory()->create();

        Product::factory()->create([
            'name' => 'Matching Phone',
            'category_id' => $category->id,
            'currency' => 'USD',
            'stock' => 3,
        ]);

        Product::factory()->create([
            'name' => 'Matching Phone EUR',
            'category_id' => $category->id,
            'currency' => 'EUR',
            'stock' => 3,
        ]);

        $response = $this->actingAs($admin)->get(
            '/admin/products?search=Matching'
            . '&category_id=' . $category->id
            . '&currency=USD&stock=low'
        );

        $response->assertOk();
        $response->assertSee('Matching Phone');
        $response->assertDontSee('Matching Phone EUR');
    }

    public function test_products_are_paginated_and_filters_are_preserved(): void
    {
        $admin = $this->createAdmin();

        Product::factory()->count(16)->create([
            'name' => 'Phone Model',
            'currency' => 'USD',
        ]);

        $response = $this->actingAs($admin)
            ->get('/admin/products?search=Phone&currency=USD');

        $response->assertOk();
        $response->assertSee('Showing 1');
        $response->assertSee('of 16 products');
        $response->assertSee('Phone Model');

        // Pagination links should preserve the active filters.
        $response->assertSee('search=Phone', false);
        $response->assertSee('currency=USD', false);

        // Only 15 products should appear on the first page.
        $this->assertSame(
            15,
            substr_count($response->getContent(), 'Phone Model')
        );

        $secondPage = $this->actingAs($admin)
            ->get('/admin/products?search=Phone&currency=USD&page=2');

        $secondPage->assertOk();
        $secondPage->assertSee('Phone Model');
        $secondPage->assertSee('of 16 products');
    }

    public function test_admin_dashboard_displays_product_image_from_public_storage(): void
    {
        Storage::fake('public');

        Storage::disk('public')->put(
            'products/dashboard-test.jpg',
            'fake image content'
        );

        $admin = $this->createAdmin();

        Product::factory()->create([
            'name' => 'Dashboard Image Product',
            'image' => 'products/dashboard-test.jpg',
        ]);

        $response = $this->actingAs($admin)
            ->get(route('admin.dashboard'));

        $response->assertOk();

        $response->assertSee(
            'src="' . asset('storage/products/dashboard-test.jpg') . '"',
            false
        );

        $response->assertSee('Dashboard Image Product');
    }

    public function test_admin_dashboard_displays_placeholder_when_product_has_no_image(): void
    {
        $admin = $this->createAdmin();

        Product::factory()->create([
            'name' => 'Product Without Image',
            'image' => null,
        ]);

        $response = $this->actingAs($admin)
            ->get(route('admin.dashboard'));

        $response->assertOk();

        $response->assertSee('Product Without Image');
        $response->assertSee('product-placeholder');
    }

    public function test_admin_product_filters_reject_malformed_query_values(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
        ]);

        $response = $this->actingAs($admin)
            ->get(route('admin.products.index', [
                'search' => ['invalid'],
                'category_id' => 'not-an-id',
                'currency' => 'GBP',
                'stock' => 'unknown',
            ]));

        $response->assertSessionHasErrors([
            'search',
            'category_id',
            'currency',
            'stock',
        ]);
    }


    public function test_admin_product_list_redirects_to_last_page_when_page_is_out_of_range(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
        ]);

        Product::factory()->create();

        $response = $this->actingAs($admin)
            ->get(route('admin.products.index', ['page' => 999]));

        $response->assertRedirect(route('admin.products.index', ['page' => 1]));
    }

}