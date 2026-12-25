<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Category;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Validator;

class ProductController extends Controller
{
    public function index(Request $request)
    {
        // Only expose currencies supported by the conversion service.
        $currencies = array_keys(config('currency.rates'));

        // Validate search and filter inputs.
        $validator = Validator::make($request->query(), [
            'search' => ['nullable', 'string', 'max:100'],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'currency' => ['nullable', 'string', Rule::in($currencies)],
            'sort' => ['nullable', Rule::in(['price_asc', 'price_desc'])],
        ]);

        if ($validator->fails()) {
            return redirect()
                ->route('products.index')
                ->withErrors($validator);
        }

        $validated = $validator->validated();

        // Start building the products query.
        $query = Product::with('category')
            ->whereIn('currency', $currencies);

        // Search by product name.
        if (!empty($validated['search'])) {
            $query->where('name', 'like', '%' . $validated['search'] . '%');
        }

        // Filter by category.
        if (!empty($validated['category_id'])) {
            $query->where('category_id', $validated['category_id']);
        }

        // Filter by currency.
        if (!empty($validated['currency'])) {
            $query->where('currency', $validated['currency']);
        }

        // Compare products using their value in the configured base currency.
        $sort = $validated['sort'] ?? null;

        if (in_array($sort, ['price_asc', 'price_desc'], true)) {
            $rateCases = [];
            $rateBindings = [];

            foreach (config('currency.rates') as $currency => $rate) {
                $rateCases[] = 'WHEN ? THEN ?';
                $rateBindings[] = $currency;
                $rateBindings[] = $rate;
            }

            $rateExpression = 'CASE currency ' . implode(' ', $rateCases) . ' ELSE 0 END';
            $direction = $sort === 'price_asc' ? 'ASC' : 'DESC';

            $query->orderByRaw(
                "price * {$rateExpression} {$direction}",
                $rateBindings
            );
        } else {
            $query->latest();
        }

        // Paginate products.
        $products = $query->paginate(12)->withQueryString();

        if ($products->isEmpty() && $products->total() > 0) {
            return redirect()->to($products->url($products->lastPage()));
        }

        // Get categories for the filter dropdown.
        $categories = Category::orderBy('name')->get();
        $baseCurrency = config('currency.base');

        return view('products.index', compact(
            'products',
            'categories',
            'currencies',
            'baseCurrency'
        ));
    }
}
