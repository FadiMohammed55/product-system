<?php

namespace App\Services;

class CartService
{
    /**
     * The maximum quantity allowed for one product in the cart.
     */
    public const MAX_CART_QUANTITY = 99;

    /**
     * Normalize cart product IDs and quantities.
     *
     * @return array{
     *      cart: array<int, int>,
     *      has_invalid_items: bool
     * }
     */
    public function normalize(mixed $cart): array
    {
        if (!is_array($cart)) {
            return [
                'cart' => [],
                'has_invalid_items' => true,
            ];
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

        return [
            'cart' => $normalizedCart,
            'has_invalid_items' => $hasInvalidItems,
        ];
    }
}