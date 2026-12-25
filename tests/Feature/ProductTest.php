<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class ProductTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_view_products(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
        ]);

        Product::factory()->count(3)->create();

        $response = $this->actingAs($admin)
            ->get('/admin/products');

        $response->assertOk();
    }

    public function test_admin_can_create_product(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
        ]);

        $category = Category::factory()->create();

        $response = $this->actingAs($admin)
            ->post('/admin/products', [
                'name' => 'iPhone 15',
                'price' => 999.99,
                'currency' => 'USD',
                'rating' => 4.5,
                'category_id' => $category->id,
                'stock' => 10,
            ]);

        $response->assertRedirect('/admin/products');

        $this->assertDatabaseHas('products', [
            'name' => 'iPhone 15',
            'price' => 999.99,
            'currency' => 'USD',
            'rating' => 4.5,
            'category_id' => $category->id,
            'stock' => 10,
        ]);
    }

    public function test_product_creation_fails_with_invalid_data(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
        ]);

        $response = $this->actingAs($admin)
            ->post('/admin/products', [
                'name' => '',
                'price' => -100,
                'currency' => 'GBP',
                'rating' => 10,
                'category_id' => 99999,
            ]);

        $response->assertSessionHasErrors([
            'name',
            'price',
            'currency',
            'rating',
            'category_id',
        ]);
    }

    public function test_admin_cannot_create_product_with_more_than_two_decimal_places(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
        ]);

        $category = Category::factory()->create();

        $response = $this->actingAs($admin)
            ->post('/admin/products', [
                'name' => 'Invalid Price Product',
                'price' => '99.999',
                'currency' => 'USD',
                'rating' => 4.5,
                'category_id' => $category->id,
                'stock' => 10,
            ]);

        $response->assertSessionHasErrors([
            'price',
        ]);

        $this->assertDatabaseMissing('products', [
            'name' => 'Invalid Price Product',
        ]);
    }

    public function test_admin_cannot_create_product_with_price_exceeding_database_limit(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
        ]);

        $category = Category::factory()->create();

        $response = $this->actingAs($admin)
            ->post('/admin/products', [
                'name' => 'Too Expensive Product',
                'price' => '100000000.00',
                'currency' => 'USD',
                'rating' => 4.5,
                'category_id' => $category->id,
                'stock' => 10,
            ]);

        $response->assertSessionHasErrors([
            'price',
        ]);

        $this->assertDatabaseMissing('products', [
            'name' => 'Too Expensive Product',
        ]);
    }

    public function test_admin_cannot_update_product_with_more_than_two_decimal_places(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
        ]);

        $category = Category::factory()->create();

        $product = Product::factory()->create([
            'category_id' => $category->id,
            'name' => 'Original Product',
            'price' => 100,
        ]);

        $response = $this->actingAs($admin)
            ->put("/admin/products/{$product->id}", [
                'name' => 'Updated Product',
                'price' => '99.999',
                'currency' => 'USD',
                'rating' => 4.5,
                'category_id' => $category->id,
                'stock' => 10,
            ]);

        $response->assertSessionHasErrors([
            'price',
        ]);

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'name' => 'Original Product',
            'price' => 100,
        ]);
    }

    public function test_admin_cannot_create_product_with_stock_exceeding_database_limit(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
        ]);

        $category = Category::factory()->create();

        $response = $this->actingAs($admin)
            ->post('/admin/products', [
                'name' => 'Test Product',
                'price' => 100,
                'currency' => 'USD',
                'rating' => 4.5,
                'category_id' => $category->id,
                'stock' => '4294967296',
            ]);

        $response->assertSessionHasErrors([
            'stock',
        ]);

        $this->assertDatabaseMissing('products', [
            'name' => 'Test Product',
        ]);
    }

    public function test_admin_can_update_product(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
        ]);

        $category = Category::factory()->create();

        $product = Product::factory()->create([
            'category_id' => $category->id,
            'name' => 'Old Product',
            'price' => 100,
        ]);

        $response = $this->actingAs($admin)
            ->put("/admin/products/{$product->id}", [
                'name' => 'Updated Product',
                'price' => 250,
                'currency' => 'USD',
                'rating' => 4.5,
                'category_id' => $category->id,
                'stock' => 20,
            ]);

        $response->assertRedirect('/admin/products');

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'name' => 'Updated Product',
            'price' => 250,
            'currency' => 'USD',
            'rating' => 4.5,
            'category_id' => $category->id,
            'stock' => 20,
        ]);
    }

    public function test_admin_cannot_update_product_with_stock_exceeding_database_limit(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
        ]);

        $category = Category::factory()->create();

        $product = Product::factory()->create([
            'category_id' => $category->id,
            'name' => 'Original Product',
            'stock' => 10,
        ]);

        $response = $this->actingAs($admin)
            ->put("/admin/products/{$product->id}", [
                'name' => 'Updated Product',
                'price' => 100,
                'currency' => 'USD',
                'rating' => 4.5,
                'category_id' => $category->id,
                'stock' => '4294967296',
            ]);

        $response->assertSessionHasErrors([
            'stock',
        ]);

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'name' => 'Original Product',
            'stock' => 10,
        ]);
    }

    public function test_admin_cannot_update_product_with_nonexistent_category(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
        ]);

        $category = Category::factory()->create();

        $product = Product::factory()->create([
            'category_id' => $category->id,
            'name' => 'Original Product',
        ]);

        $response = $this->actingAs($admin)
            ->put("/admin/products/{$product->id}", [
                'name' => 'Updated Product',
                'price' => 100,
                'currency' => 'USD',
                'rating' => 4.5,
                'category_id' => 99999,
                'stock' => 10,
            ]);

        $response->assertSessionHasErrors([
            'category_id',
        ]);

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'name' => 'Original Product',
            'category_id' => $category->id,
        ]);
    }

    public function test_admin_can_delete_product(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
        ]);

        $product = Product::factory()->create();

        $response = $this->actingAs($admin)
            ->delete("/admin/products/{$product->id}");

        $response->assertRedirect('/admin/products');

        $this->assertDatabaseMissing('products', [
            'id' => $product->id,
        ]);
    }

    public function test_customer_cannot_create_product(): void
    {
        $customer = User::factory()->create([
            'role' => 'customer',
        ]);

        $category = Category::factory()->create();

        $response = $this->actingAs($customer)
            ->post('/admin/products', [
                'name' => 'Unauthorized Product',
                'price' => 100,
                'currency' => 'USD',
                'rating' => 4.5,
                'category_id' => $category->id,
            ]);

        $response->assertStatus(403);

        $this->assertDatabaseMissing('products', [
            'name' => 'Unauthorized Product',
        ]);
    }

    public function test_customer_cannot_update_product(): void
    {
        $customer = User::factory()->create([
            'role' => 'customer',
        ]);

        $product = Product::factory()->create([
            'name' => 'Original Product',
            'price' => 100,
        ]);

        $response = $this->actingAs($customer)
            ->put("/admin/products/{$product->id}", [
                'name' => 'Hacked Product',
                'price' => 999,
                'currency' => 'USD',
                'rating' => 5,
                'category_id' => $product->category_id,
            ]);

        $response->assertStatus(403);

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'name' => 'Original Product',
            'price' => 100,
        ]);
    }

    public function test_customer_cannot_delete_product(): void
    {
        $customer = User::factory()->create([
            'role' => 'customer',
        ]);

        $product = Product::factory()->create();

        $response = $this->actingAs($customer)
            ->delete("/admin/products/{$product->id}");

        $response->assertStatus(403);

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
        ]);
    }


    public function test_admin_can_upload_product_image(): void
    {
        Storage::fake('public');

        $admin = User::factory()->create([
            'role' => 'admin',
        ]);

        $category = Category::factory()->create();

        $response = $this->actingAs($admin)
            ->post('/admin/products', [
                'name' => 'Image Test Product',
                'price' => 100,
                'currency' => 'USD',
                'rating' => 4.5,
                'category_id' => $category->id,
                'stock' => 10,
                'image' => UploadedFile::fake()->image('product.jpg'),
            ]);

        $response->assertRedirect('/admin/products');

        $product = Product::where('name', 'Image Test Product')->firstOrFail();

        $this->assertNotNull($product->image);

        $this->assertTrue(Storage::disk('public')->exists($product->image));
    }

    public function test_uploaded_image_is_deleted_when_product_creation_fails(): void
    {
        Storage::fake('public');

        $admin = User::factory()->create([
            'role' => 'admin',
        ]);

        $category = Category::factory()->create();

        // Simulate a failure when Laravel attempts to create the product.
        Product::creating(function (Product $product): void {
            throw new RuntimeException('Simulated product creation failure.');
        });

        // Allow the exception to reach this test instead of Laravel handling it.
        $this->withoutExceptionHandling();

        try {
            $this->actingAs($admin)
                ->post('/admin/products', [
                    'name' => 'Failed Image Product',
                    'price' => 100,
                    'currency' => 'USD',
                    'rating' => 4.5,
                    'category_id' => $category->id,
                    'stock' => 10,
                    'image' => UploadedFile::fake()->image('product.jpg'),
                ]);

            $this->fail('The product creation exception was not thrown.');
        } catch (RuntimeException $exception) {
            $this->assertSame(
                'Simulated product creation failure.',
                $exception->getMessage()
            );
        }

        // No Product should have been created.
        $this->assertDatabaseMissing('products', [
            'name' => 'Failed Image Product',
        ]);

        // The uploaded image should have been removed.
        $this->assertSame(
            [],
            Storage::disk('public')->allFiles('products')
        );
    }

    public function test_admin_can_replace_product_image(): void
    {
        Storage::fake('public');

        $admin = User::factory()->create([
            'role' => 'admin',
        ]);

        $category = Category::factory()->create();

        $oldImage = UploadedFile::fake()
            ->image('old-product.jpg')
            ->store('products', 'public');

        $product = Product::factory()->create([
            'category_id' => $category->id,
            'image' => $oldImage,
        ]);

        $response = $this->actingAs($admin)
            ->put("/admin/products/{$product->id}", [
                'name' => $product->name,
                'price' => $product->price,
                'currency' => $product->currency,
                'rating' => $product->rating,
                'category_id' => $category->id,
                'stock' => $product->stock,
                'image' => UploadedFile::fake()->image('new-product.jpg'),
            ]);

        $response->assertRedirect('/admin/products');

        $product->refresh();

        $this->assertNotSame($oldImage, $product->image);

        $this->assertFalse(Storage::disk('public')->exists($oldImage));
        $this->assertTrue(Storage::disk('public')->exists($product->image));
    }

    public function test_new_image_is_deleted_when_product_update_fails(): void
    {
        Storage::fake('public');

        $admin = User::factory()->create([
            'role' => 'admin',
        ]);

        $category = Category::factory()->create();

        $oldImage = UploadedFile::fake()
            ->image('old-product.jpg')
            ->store('products', 'public');

        $product = Product::factory()->create([
            'category_id' => $category->id,
            'image' => $oldImage,
        ]);

        Product::updating(function (Product $product): void {
            throw new RuntimeException('Simulated product update failure.');
        });

        $this->withoutExceptionHandling();

        try {
            $this->actingAs($admin)
                ->put("/admin/products/{$product->id}", [
                    'name' => $product->name,
                    'price' => $product->price,
                    'currency' => $product->currency,
                    'rating' => $product->rating,
                    'category_id' => $category->id,
                    'stock' => $product->stock,
                    'image' => UploadedFile::fake()->image('new-product.jpg'),
                ]);

            $this->fail('The product update exception was not thrown.');
        } catch (RuntimeException $exception) {
            $this->assertSame(
                'Simulated product update failure.',
                $exception->getMessage()
            );
        }

        $product->refresh();

        // The original image must remain associated with the product.
        $this->assertSame($oldImage, $product->image);

        // The original image must still exist.
        $this->assertTrue(Storage::disk('public')->exists($oldImage));

        // The newly uploaded image must have been deleted.
        $this->assertSame(
            [$oldImage],
            Storage::disk('public')->allFiles('products')
        );
    }

    public function test_deleting_product_also_deletes_its_stored_image(): void
    {
        Storage::fake('public');

        $admin = User::factory()->create([
            'role' => 'admin',
        ]);

        $image = UploadedFile::fake()
            ->image('product.jpg')
            ->store('products', 'public');

        $product = Product::factory()->create([
            'image' => $image,
        ]);

        $this->assertTrue(Storage::disk('public')->exists($image));

        $response = $this->actingAs($admin)
            ->delete("/admin/products/{$product->id}");

        $response->assertRedirect('/admin/products');

        $this->assertDatabaseMissing('products', [
            'id' => $product->id,
        ]);

        $this->assertFalse(Storage::disk('public')->exists($image));
    }

    public function test_product_deletion_succeeds_when_image_cleanup_fails(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
        ]);

        $product = Product::factory()->create([
            'image' => 'products/test-image.jpg',
        ]);

        Storage::shouldReceive('disk')
            ->once()
            ->with('public')
            ->andThrow(new RuntimeException('Simulated image deletion failure.'));

        $response = $this->actingAs($admin)
            ->delete("/admin/products/{$product->id}");

        $response->assertRedirect(route('admin.products.index'));

        $response->assertSessionHas(
            'success',
            'Product deleted successfully.'
        );

        $this->assertDatabaseMissing('products', [
            'id' => $product->id,
        ]);
    }

    public function test_product_image_url_returns_public_storage_url(): void
    {
        Storage::fake('public');

        $imagePath = UploadedFile::fake()
            ->image('product.jpg')
            ->store('products', 'public');

        $product = Product::factory()->create([
            'image' => $imagePath,
        ]);

        $this->assertSame(
            asset('storage/' . $imagePath),
            $product->image_url
        );
    }

    public function test_product_image_url_returns_null_when_stored_image_is_missing(): void
    {
        Storage::fake('public');

        $product = Product::factory()->create([
            'image' => 'products/missing-image.jpg',
        ]);

        $this->assertNull($product->image_url);
    }

    public function test_product_image_url_returns_null_when_product_has_no_image(): void
    {
        $product = Product::factory()->create([
            'image' => null,
        ]);

        $this->assertNull($product->image_url);
    }

    public function test_product_image_url_supports_legacy_uploads_path(): void
    {
        $directory = public_path('uploads');
        $createdDirectory = !is_dir($directory);

        if ($createdDirectory) {
            mkdir($directory, 0777, true);
        }

        $filename = 'legacy-product-test.jpg';
        $path = $directory . DIRECTORY_SEPARATOR . $filename;

        file_put_contents($path, 'test image content');

        try {
            $product = Product::factory()->create([
                'image' => 'uploads/' . $filename,
            ]);

            $this->assertSame(
                asset('uploads/' . $filename),
                $product->image_url
            );
        } finally {
            if (file_exists($path)) {
                unlink($path);
            }

            if ($createdDirectory && is_dir($directory)) {
                rmdir($directory);
            }
        }
    }

    public function test_uploaded_image_is_deleted_when_product_creation_is_prevented(): void
    {
        Storage::fake('public');

        $admin = User::factory()->create([
            'role' => 'admin',
        ]);

        $category = Category::factory()->create();

        Product::creating(function (Product $product): bool {
            return false;
        });

        $this->withoutExceptionHandling();

        try {
            $this->actingAs($admin)
                ->post('/admin/products', [
                    'name' => 'Test Product',
                    'price' => 100,
                    'currency' => 'USD',
                    'rating' => 4.5,
                    'category_id' => $category->id,
                    'stock' => 10,
                    'image' => UploadedFile::fake()->image('product.jpg'),
                ]);

            $this->fail('The product creation prevention exception was not thrown.');
        } catch (RuntimeException $exception) {
            $this->assertSame(
                'Product creation was prevented.',
                $exception->getMessage()
            );
        }

        $this->assertDatabaseMissing('products', [
            'name' => 'Test Product',
        ]);

        $this->assertEmpty(Storage::disk('public')->allFiles('products'));
    }

    public function test_new_image_is_deleted_when_product_update_is_prevented(): void
    {
        Storage::fake('public');

        $admin = User::factory()->create([
            'role' => 'admin',
        ]);

        $category = Category::factory()->create();

        $oldImage = UploadedFile::fake()
            ->image('old.jpg')
            ->store('products', 'public');

        $product = Product::factory()->create([
            'category_id' => $category->id,
            'image' => $oldImage,
        ]);

        Product::updating(function (Product $product): bool {
            return false;
        });

        $this->withoutExceptionHandling();

        try {
            $this->actingAs($admin)
                ->put("/admin/products/{$product->id}", [
                    'name' => $product->name,
                    'price' => $product->price,
                    'currency' => $product->currency,
                    'rating' => $product->rating,
                    'category_id' => $category->id,
                    'stock' => $product->stock,
                    'image' => UploadedFile::fake()->image('new.jpg'),
                ]);

            $this->fail('The product update prevention exception was not thrown.');
        } catch (RuntimeException $exception) {
            $this->assertSame(
                'Product update was prevented.',
                $exception->getMessage()
            );
        }

        $product->refresh();

        $this->assertSame($oldImage, $product->image);

        $this->assertTrue(
            Storage::disk('public')->exists($oldImage)
        );

        $this->assertCount(
            1,
            Storage::disk('public')->allFiles('products')
        );
    }

    public function test_product_image_is_kept_when_product_deletion_is_prevented(): void
    {
        Storage::fake('public');

        $admin = User::factory()->create([
            'role' => 'admin',
        ]);

        $image = UploadedFile::fake()
            ->image('product.jpg')
            ->store('products', 'public');

        $product = Product::factory()->create([
            'image' => $image,
        ]);

        Product::deleting(function (Product $product): bool {
            return false;
        });

        $this->withoutExceptionHandling();

        try {
            $this->actingAs($admin)
                ->delete("/admin/products/{$product->id}");

            $this->fail('The product deletion prevention exception was not thrown.');
        } catch (RuntimeException $exception) {
            $this->assertSame(
                'Product deletion was prevented.',
                $exception->getMessage()
            );
        }

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
        ]);

        $this->assertTrue(
            Storage::disk('public')->exists($image)
        );
    }

    public function test_admin_cannot_create_product_with_more_than_one_decimal_place_in_rating(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
        ]);

        $category = Category::factory()->create();

        $response = $this->actingAs($admin)
            ->post('/admin/products', [
                'name' => 'Invalid Rating Product',
                'price' => '19.99',
                'currency' => 'USD',
                'rating' => '4.25',
                'category_id' => $category->id,
                'stock' => 5,
            ]);

        $response->assertSessionHasErrors('rating');

        $this->assertDatabaseMissing('products', [
            'name' => 'Invalid Rating Product',
        ]);
    }

}
