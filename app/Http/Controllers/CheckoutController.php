<?php

namespace App\Http\Controllers;

use App\Exceptions\CheckoutException;
use App\Models\Order;
use App\Models\Product;
use App\Services\CartService;
use App\Services\CurrencyService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class CheckoutController extends Controller
{
    public function store(Request $request, CurrencyService $currencyService, CartService $cartService)
    {
        $cart = $request->session()->get('cart', []);

        // Prevent checkout when the cart is empty.
        if (empty($cart)) {
            return redirect()
                ->route('cart.index')
                ->with('error', 'Your cart is empty');
        }

        if (!is_array($cart)) {
            return redirect()
                ->route('cart.index')
                ->with(
                    'error',
                    'Your cart contains invalid data. Please review your cart.'
                );
        }

        $normalizedCart = $cartService->normalize($cart);

        if ($normalizedCart['has_invalid_items']) {
            return redirect()
                ->route('cart.index')
                ->with(
                    'error',
                    'Your cart contains invalid quantities. Please review your cart.'
                );
        }

        $cart = $normalizedCart['cart'];

        try {
            $order = DB::transaction(function () use ($request, $cart, $currencyService) {

                // Retrieve and lock products to prevent concurrent stock changes.
                $products = Product::whereIn('id', array_keys($cart))
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();

                $cartProductIds = array_keys($cart);

                $foundProductIds = $products
                    ->pluck('id')
                    ->map(fn($id) => (int) $id)
                    ->all();

                $missingProductIds = array_diff(
                    $cartProductIds,
                    $foundProductIds
                );

                // A product in the cart no longer exists.
                if (!empty($missingProductIds)) {
                    throw new CheckoutException(
                        'Some products in your cart are no longer available.'
                    );
                }

                // Validate all product currencies before calculating totals.
                try {
                    foreach ($products as $product) {
                        $currencyService->rate($product->currency);
                    }
                } catch (InvalidArgumentException $exception) {
                    throw new CheckoutException(
                        'One or more products have an unsupported currency.',
                        0,
                        $exception
                    );
                }

                // Check stock availability for every product.
                foreach ($products as $product) {
                    $quantity = $cart[$product->id];

                    if ($quantity > $product->stock) {
                        throw new CheckoutException(
                            "Insufficient stock for product: {$product->name}"
                        );
                    }
                }

                // Calculate converted unit prices and order total in minor units.
                $convertedPrices = [];
                $total = 0;

                foreach ($products as $product) {
                    $quantity = $cart[$product->id];

                    $convertedPrice = $currencyService->convertToBaseMinorUnits(
                        $product->price,
                        $product->currency
                    );

                    $convertedPrices[$product->id] = $convertedPrice;

                    $lineTotal = $convertedPrice * $quantity;

                    if ($lineTotal > CurrencyService::MAX_ORDER_TOTAL_MINOR_UNITS - $total) {
                        throw new CheckoutException(
                            'The order total exceeds the maximum supported amount.'
                        );
                    }

                    $total += $lineTotal;
                }

                // Create the order using an exact decimal amount.
                $order = Order::create([
                    'user_id' => $request->user()->id,
                    'total' => $currencyService->formatMinorUnits($total),
                    'currency' => $currencyService->baseCurrency(),
                    'status' => 'pending',
                ]);

                // Save item snapshots and decrease product stock.
                foreach ($products as $product) {
                    $quantity = $cart[$product->id];

                    $order->items()->create([
                        'product_id' => $product->id,
                        'product_name' => $product->name,
                        'quantity' => $quantity,
                        'price' => $product->price,
                        'currency' => $product->currency,
                        'converted_price' => $currencyService->formatMinorUnits(
                            $convertedPrices[$product->id]
                        ),
                    ]);

                    $product->decrement('stock', $quantity);
                }

                return $order;
            });
        } catch (CheckoutException $exception) {
            // Display expected checkout errors without hiding unexpected failures.
            return redirect()
                ->route('cart.index')
                ->with('error', $exception->getMessage());
        }

        // Clear the cart only after the transaction succeeds.
        $request->session()->forget('cart');

        return redirect()
            ->route('orders.show', $order)
            ->with('success', 'Order placed successfully');
    }
}