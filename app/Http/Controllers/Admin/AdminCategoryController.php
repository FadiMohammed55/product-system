<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use RuntimeException;

class AdminCategoryController extends Controller
{
    public function index(Request $request)
    {
        $validator = Validator::make($request->query(), [
            'search' => ['nullable', 'string', 'max:100'],
        ]);

        if ($validator->fails()) {
            return redirect()
                ->route('admin.categories.index')
                ->withErrors($validator);
        }

        $filters = $validator->validated();

        $categories = Category::withCount('products')
            ->when(!empty($filters['search']), function ($query) use ($filters) {
                $search = trim($filters['search']);

                $query->where('name', 'like', '%' . $search . '%');
            })
            ->orderBy('id', 'desc')
            ->paginate(10)
            ->withQueryString();

        if ($categories->isEmpty() && $categories->total() > 0) {
            return redirect()->to($categories->url($categories->lastPage()));
        }

        return view('admin.categories.index', compact('categories'));
    }

    public function create()
    {
        return view('admin.categories.create');
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:255',
                function ($attribute, $value, $fail) {
                    $nameKey = hash('sha256', Str::lower(trim($value)));

                    if (Category::where('name_key', $nameKey)->exists()) {
                        $fail('The category name has already been taken.');
                    }
                },
            ],
        ]);

        $category = Category::create($validated);

        if (!$category->exists) {
            throw new RuntimeException('Category creation was prevented.');
        }

        return redirect()
            ->route('admin.categories.index')
            ->with('success', 'Category created successfully.');
    }

    public function edit(Category $category)
    {
        return view('admin.categories.edit', compact('category'));
    }

    public function update(Request $request, Category $category)
    {
        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:255',
                function ($attribute, $value, $fail) use ($category) {
                    $nameKey = hash('sha256', Str::lower(trim($value)));

                    $exists = Category::where('name_key', $nameKey)
                        ->where('id', '<>', $category->id)
                        ->exists();

                    if ($exists) {
                        $fail('The category name has already been taken.');
                    }
                },
            ],
        ]);

        $updated = $category->update($validated);

        if (!$updated) {
            throw new RuntimeException('Category update was prevented.');
        }

        return redirect()
            ->route('admin.categories.index')
            ->with('success', 'Category updated successfully.');
    }

    public function destroy(Category $category)
    {
        $result = DB::transaction(function () use ($category) {
            // Lock the category while checking its products.
            $lockedCategory = Category::whereKey($category->id)
                ->lockForUpdate()
                ->firstOrFail();

            // A category containing products cannot be deleted.
            if ($lockedCategory->products()->exists()) {
                return 'has_products';
            }

            // Detect deletion prevented by an Eloquent event.
            if (!$lockedCategory->delete()) {
                return 'delete_prevented';
            }

            return 'deleted';
        });

        if ($result === 'has_products') {
            return redirect()
                ->route('admin.categories.index')
                ->with(
                    'error',
                    'This category cannot be deleted because it contains products.'
                );
        }

        if ($result === 'delete_prevented') {
            throw new RuntimeException('Category deletion was prevented.');
        }

        return redirect()
            ->route('admin.categories.index')
            ->with('success', 'Category deleted successfully.');
    }
}