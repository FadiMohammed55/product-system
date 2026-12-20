<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Services\CurrencyService;
use Illuminate\Http\Request;
use InvalidArgumentException;

class CartController extends Controller
{
    /**
     * The maximum quantity allowed for one product in the cart.
     */
    private const MAX_CART_QUANTITY = 99;

    public function index(Request $request, CurrencyService $currencyService)
    {
        [$cart, $hasInvalidCartItems] = $this->normalizeCart(
            $request->session()->get('cart', [])
        );

        $request->session()->put('cart', $cart);

        $products = Product::whereIn('id', array_keys($cart))
            ->with('category')
            ->get();

        $foundProductIds = $products
            ->pluck('id')
            ->map(fn($id) => (int) $id)
            ->all();

        $missingProductIds = array_diff(
            array_keys($cart),
            $foundProductIds
        );

        $hasMissingProducts = !empty($missingProductIds);

        foreach ($missingProductIds as $productId) {
            unset($cart[$productId]);
        }

        $convertedPrices = [];
        $total = 0;
        $hasUnsupportedCurrency = false;

        foreach ($products as $product) {
            if (!isset($cart[$product->id])) {
                continue;
            }

            $quantity = $cart[$product->id];

            try {
                $convertedPrice = $currencyService->convertToBaseMinorUnits(
                    $product->price,
                    $product->currency,
                );
            } catch (InvalidArgumentException $exception) {
                unset($cart[$product->id]);

                $hasUnsupportedCurrency = true;

                continue;
            }

            $convertedPrices[$product->id] = $convertedPrice / 100;

            $total += $convertedPrice * $quantity;
        }

        $total = $total / 100;

        // Save the cleaned cart after removing unavailable products.
        $request->session()->put('cart', $cart);

        // Combine cart warnings into one flash message.
        $messages = [];

        if ($hasInvalidCartItems) {
            $messages[] = 'Some invalid cart items were removed.';
        }

        if ($hasMissingProducts) {
            $messages[] = 'Some Products in your cart are no longer available.';
        }

        if ($hasUnsupportedCurrency) {
            $messages[] = 'Some products were removed because they have an unsupported currency.';
        }

        if (!empty($messages)) {
            $request->session()->flash('error', implode(' ', $messages));
        }

        $products = $products->filter(function ($product) use ($cart, $convertedPrices) {
            return isset($cart[$product->id])
                && isset($convertedPrices[$product->id]);
        });

        $baseCurrency = $currencyService->baseCurrency();

        return view('cart.index', compact(
            'products',
            'cart',
            'convertedPrices',
            'total',
            'baseCurrency'
        ));
    }

    public function store(
        Request $request,
        Product $product,
        CurrencyService $currencyService
    ) {
        [$cart] = $this->normalizeCart(
            $request->session()->get('cart', [])
        );

        /**
         * Validate Product Currency.
         */
        try {
            $currencyService->rate($product->currency);
        } catch (InvalidArgumentException $exception) {
            return redirect()
                ->route('products.index')
                ->with(
                    'error',
                    'This product cannot be added because it has an unsupported currency.'
                );
        }

        /**
         * Check Product Stock and Maximum Cart Quantity.
         */
        $currentQuantity = $cart[$product->id] ?? 0;

        $maximumQuantity = min(
            self::MAX_CART_QUANTITY,
            $product->stock
        );

        if ($currentQuantity >= $maximumQuantity) {
            return redirect()
                ->route('products.index')
                ->with(
                    'error',
                    'This product is out of stock or the maximum available quantity has been reached.'
                );
        }

        /**
         * Add Product To Cart.
         */
        $cart[$product->id] = $currentQuantity + 1;

        $request->session()->put('cart', $cart);

        return redirect()
            ->route('products.index')
            ->with('success', 'Product added to cart successfully');
    }

    public function update(Request $request, Product $product)
    {
        $validated = $request->validate([
            'quantity' => 'required|integer|min:1|max:99',
        ]);

        [$cart] = $this->normalizeCart(
            $request->session()->get('cart', [])
        );

        $request->session()->put('cart', $cart);

        if (!isset($cart[$product->id])) {
            return redirect()
                ->route('cart.index')
                ->with(
                    'error',
                    'This product is no longer in your cart.'
                );
        }

        $maximumQuantity = min(
            self::MAX_CART_QUANTITY,
            $product->stock
        );

        if ($validated['quantity'] > $maximumQuantity) {
            return redirect()
                ->route('cart.index')
                ->with(
                    'error',
                    'Requested quantity is greater than the available stock or maximum allowed quantity.'
                );
        }

        $cart[$product->id] = $validated['quantity'];

        $request->session()->put('cart', $cart);

        return redirect()
            ->route('cart.index')
            ->with('success', 'Cart quantity updated successfully.');
    }

    public function destroy(Request $request, Product $product)
    {
        [$cart] = $this->normalizeCart(
            $request->session()->get('cart', [])
        );

        unset($cart[$product->id]);

        $request->session()->put('cart', $cart);

        return redirect()
            ->route('cart.index')
            ->with('success', 'Product removed from cart');
    }

    /**
     * Remove invalid product IDs and quantities from the session cart.
     *
     * @return array{0: array<int, int>, 1: bool}
     */
    private function normalizeCart(mixed $cart): array
    {
        if (!is_array($cart)) {
            return [[], true];
        }

        $normalizedCart = [];
        $hasInvalidItems = false;

        foreach ($cart as $productId => $quantity) {
            $validProductId = filter_var(
                $productId,
                FILTER_VALIDATE_INT
            );

            $validQuantity = is_int($quantity) || is_string($quantity)
                ? filter_var($quantity, FILTER_VALIDATE_INT)
                : false;

            if (
                $validProductId === false ||
                $validProductId < 1 ||
                $validQuantity === false ||
                $validQuantity < 1 ||
                $validQuantity > self::MAX_CART_QUANTITY
            ) {
                $hasInvalidItems = true;

                continue;
            }

            $normalizedCart[$validProductId] = $validQuantity;
        }

        return [$normalizedCart, $hasInvalidItems];
    }
}