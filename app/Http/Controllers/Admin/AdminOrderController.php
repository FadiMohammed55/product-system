<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class AdminOrderController extends Controller
{
    private const MAX_PRODUCT_STOCK = 4_294_967_295;

    public function index()
    {
        $orders = Order::with('user')
            ->latest()
            ->paginate(10);

        if ($orders->isEmpty() && $orders->total() > 0) {
            return redirect()->to($orders->url($orders->lastPage()));
        }

        return view('admin.orders.index', compact('orders'));
    }

    public function show(Order $order)
    {
        $order->load('user', 'items.product.category');

        return view('admin.orders.show', compact('order'));
    }

    public function updateStatus(Request $request, Order $order)
    {
        $validated = $request->validate([
            'status' => 'required|in:pending,processing,completed,cancelled',
        ]);

        DB::transaction(function () use ($order, $validated) {

            // Lock the order to prevent concurrent status changes.
            $lockedOrder = Order::whereKey($order->id)
                ->lockForUpdate()
                ->firstOrFail();

            $newStatus = $validated['status'];

            // Cancelled orders cannot be reopened.
            if (
                $lockedOrder->status === 'cancelled' &&
                $newStatus !== 'cancelled'
            ) {
                throw ValidationException::withMessages([
                    'status' => 'A cancelled order cannot be reopened.',
                ]);
            }

            // Completed orders cannot be changed.
            if (
                $lockedOrder->status === 'completed' &&
                $newStatus !== 'completed'
            ) {
                throw ValidationException::withMessages([
                    'status' => 'A completed order cannot be changed.',
                ]);
            }

            $previousStatus = $lockedOrder->status;

            // Update the order before restoring stock.
            // If an Eloquent event prevents the update, roll back the transaction.
            if (
                !$lockedOrder->update([
                    'status' => $newStatus,
                ])
            ) {
                throw new RuntimeException(
                    'Order status update was prevented.'
                );
            }

            // Restore stock only when cancelling for the first time.
            if (
                $previousStatus !== 'cancelled' &&
                $newStatus === 'cancelled'
            ) {
                $items = $lockedOrder->items()
                    ->orderBy('id')
                    ->get();

                // Lock all affected products in a consistent order to reduce deadlocks.
                $productIds = $items->pluck('product_id')
                    ->filter()
                    ->unique()
                    ->sort()
                    ->values();

                $products = Product::whereIn('id', $productIds)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('id');

                foreach ($items as $item) {

                    // Skip products that have already been deleted.
                    if ($item->product_id === null) {
                        continue;
                    }

                    $product = $products->get($item->product_id);

                    if ($product) {
                        if ($product->stock > self::MAX_PRODUCT_STOCK - $item->quantity) {
                            throw ValidationException::withMessages([
                                'status' => 'Cannot cancel this order because restoring stock would exceed the product stock limit.',
                            ]);
                        }

                        $product->increment('stock', $item->quantity);
                    }
                }
            }
        });

        return redirect()
            ->route('admin.orders.show', $order)
            ->with('success', 'Order status updated successfully.');
    }
}
