<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\Category;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Storage;
use Throwable;
use RuntimeException;

class AdminProductController extends Controller
{
    public function index(Request $request)
    {
        $categories = Category::orderBy('name')->get();

        $currencies = array_keys(config('currency.rates'));

        $validator = Validator::make($request->query(), [
            'search' => ['nullable', 'string', 'max:100'],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'currency' => ['nullable', 'string', Rule::in($currencies)],
            'stock' => ['nullable', Rule::in(['out', 'low', 'in'])],
        ]);

        if ($validator->fails()) {
            return redirect()
                ->route('admin.products.index')
                ->withErrors($validator);
        }

        $filters = $validator->validated();

        $products = Product::with('category')
            // Search by product name
            ->when(!empty($filters['search']), function ($query) use ($filters) {
                $search = trim($filters['search']);
                $query->where('name', 'like', "%{$search}%");
            })
            // Filter by category
            ->when(!empty($filters['category_id']), function ($query) use ($filters) {
                $query->where('category_id', $filters['category_id']);
            })
            // Filter by currency
            ->when(!empty($filters['currency']), function ($query) use ($filters) {
                $query->where('currency', $filters['currency']);
            })
            // Filter by stock status
            ->when(($filters['stock'] ?? null) === 'out', function ($query) {
                $query->where('stock', 0);
            })
            ->when(($filters['stock'] ?? null) === 'low', function ($query) {
                $query->whereBetween('stock', [1, 5]);
            })
            ->when(($filters['stock'] ?? null) === 'in', function ($query) {
                $query->where('stock', '>', 5);
            })
            ->latest()
            ->paginate(15)
            ->withQueryString();

        if ($products->isEmpty() && $products->total() > 0) {
            return redirect()->to($products->url($products->lastPage()));
        }

        return view('admin.products.index', compact('products', 'categories', 'currencies'));
    }

    public function create()
    {
        $categories = Category::all();

        return view('admin.products.create', compact('categories'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'price' => [
                'required',
                'numeric',
                'min:0',
                'max:99999999.99',
                'decimal:0,2',
            ],
            'currency' => [
                'required',
                'string',
                'size:3',
                Rule::in(array_keys(config('currency.rates'))),
            ],
            'rating' => [
                'required',
                'numeric',
                'min:0',
                'max:5',
                'decimal:0,1'
            ],
            'category_id' => 'required|exists:categories,id',
            'image' => 'nullable|image|max:2048',
            'stock' => [
                'required',
                'integer',
                'min:0',
                'max:4294967295',
            ],
        ]);

        $imagePath = null;

        if ($request->hasFile('image')) {
            $imagePath = $request->file('image')->store('products', 'public');

            if (!$imagePath) {
                return back()
                    ->withInput()
                    ->withErrors([
                        'image' => 'The image could not be uploaded. Please try again.',
                    ]);
            }

            $validated['image'] = $imagePath;
        }

        try {
            $product = Product::create($validated);

            if (!$product->exists) {
                throw new RuntimeException(
                    'Product creation was prevented.'
                );
            }
        } catch (Throwable $exception) {
            // Remove the uploaded image if product creation fails.
            if ($imagePath) {
                $this->deleteStoredImage($imagePath);
            }

            // Preserve the original exception for Laravel to handle.
            throw $exception;
        }

        return redirect()
            ->route('admin.products.index')
            ->with('success', 'Product created successfully.');
    }

    public function edit(Product $product)
    {
        $categories = Category::all();

        return view('admin.products.edit', compact('product', 'categories'));
    }

    public function update(Request $request, Product $product)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'price' => [
                'required',
                'numeric',
                'min:0',
                'max:99999999.99',
                'decimal:0,2',
            ],
            'currency' => [
                'required',
                'string',
                'size:3',
                Rule::in(array_keys(config('currency.rates'))),
            ],
            'rating' => [
                'required',
                'numeric',
                'min:0',
                'max:5',
                'decimal:0,1'
            ],
            'category_id' => 'required|exists:categories,id',
            'image' => 'nullable|image|max:2048',
            'stock' => [
                'required',
                'integer',
                'min:0',
                'max:4294967295',
            ],
        ]);

        $oldImage = $product->image;
        $newImagePath = null;

        if ($request->hasFile('image')) {
            $newImagePath = $request->file('image')->store('products', 'public');

            if (!$newImagePath) {
                return back()
                    ->withInput()
                    ->withErrors([
                        'image' => 'The new image could not be uploaded. The current image was kept.',
                    ]);
            }

            $validated['image'] = $newImagePath;
        }

        try {
            $updated = $product->update($validated);

            if (!$updated) {
                throw new RuntimeException(
                    'Product update was prevented.'
                );
            }
        } catch (Throwable $exception) {
            // Remove the new image if updating the product fails.
            if ($newImagePath) {
                $this->deleteStoredImage($newImagePath);
            }

            // Preserve the original exception.
            throw $exception;
        }

        // Delete the old image only after the product was updated successfully.
        if (
            $newImagePath &&
            $oldImage &&
            !str_starts_with($oldImage, 'uploads/')
        ) {
            $this->deleteStoredImage($oldImage);
        }

        return redirect()
            ->route('admin.products.index')
            ->with('success', 'Product updated successfully.');
    }

    public function destroy(Product $product)
    {
        $imagePath = $product->image;

        // Delete the product first.
        $deleted = $product->delete();

        if (!$deleted) {
            throw new RuntimeException(
                'Product deletion was prevented.'
            );
        }

        // Keep compatibility with legacy uploads.
        if ($imagePath && !str_starts_with($imagePath, 'uploads/')) {
            $this->deleteStoredImage($imagePath);
        }

        return redirect()
            ->route('admin.products.index')
            ->with('success', 'Product deleted successfully.');
    }

    private function deleteStoredImage(string $path): void
    {
        try {
            if (!Storage::disk('public')->delete($path)) {
                report(new RuntimeException(
                    "Failed to delete product image: {$path}"
                ));
            }
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}