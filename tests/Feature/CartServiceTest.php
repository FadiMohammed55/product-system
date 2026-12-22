<?php

namespace Tests\Feature;

use App\Services\CartService;
use PHPUnit\Framework\TestCase;

class CartServiceTest extends TestCase
{
    public function test_it_normalizes_valid_cart_data(): void
    {
        $service = new CartService();

        $result = $service->normalize([
            '1' => '2',
            3 => 5,
        ]);

        $this->assertSame([
            'cart' => [
                1 => 2,
                3 => 5,
            ],
            'has_invalid_items' => false,
        ], $result);
    }

    public function test_it_removes_invalid_cart_items(): void
    {
        $service = new CartService();

        $result = $service->normalize([
            1 => 2,
            2 => 0,
            3 => -1,
            4 => 'invalid',
            5 => 100,
            6 => [],
        ]);

        $this->assertSame([
            'cart' => [
                1 => 2,
            ],
            'has_invalid_items' => true,
        ], $result);
    }

    public function test_it_rejects_non_array_cart_data(): void
    {
        $service = new CartService();

        $result = $service->normalize('invalid-cart-data');

        $this->assertSame([
            'cart' => [],
            'has_invalid_items' => true,
        ], $result);
    }

    public function test_it_accepts_maximum_allowed_quantity(): void
    {
        $service = new CartService();

        $result = $service->normalize([
            1 => CartService::MAX_CART_QUANTITY,
        ]);

        $this->assertSame([
            'cart' => [
                1 => 99,
            ],
            'has_invalid_items' => false,
        ], $result);
    }
}
