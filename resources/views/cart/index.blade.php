@extends('layouts.customer')

@section('title', 'Shopping Cart')

@section('content')

    <div class="customer-page-header">

        <div>
            <h1>Shopping Cart</h1>
            <p>Review your selected products before checkout</p>
        </div>

        <a href="{{ route('products.index') }}" class="store-btn store-btn-secondary">
            ← Continue Shopping
        </a>

    </div>

    @if (session('success'))
        <div class="store-alert store-alert-success" role="status">
            {{ session('success') }}
        </div>
    @endif

    @if (session('error'))
        <div class="store-alert store-alert-danger" role="alert">
            {{ session('error') }}
        </div>
    @endif

    @if ($totalExceedsMaximum)
        <div class="store-alert store-alert-danger" role="alert">
            Cart total exceeds the maximum supported order amount. Remove some products or reduce quantities before checkout.
        </div>
    @endif

    @if ($errors->has('quantity'))
        <div class="store-alert store-alert-danger" role="alert">
            {{ $errors->first('quantity') }}
        </div>
    @endif

    @if ($products->isEmpty())

        <div class="customer-empty-state">

            <div class="customer-empty-icon" aria-hidden="true">
                🛒
            </div>

            <h2>Your Cart is Empty</h2>

            <p>You haven't added any products yet</p>

            <a href="{{ route('products.index') }}" class="store-btn store-btn-primary">
                Browse Products
            </a>

        </div>

    @else

        <div class="customer-table-card">

            <div class="customer-table-wrapper">

                <table class="customer-table">

                    <thead>

                        <tr>
                            <th>Product</th>
                            <th>Category</th>
                            <th>Price</th>
                            <th>Quantity</th>
                            <th>Subtotal</th>
                            <th>Action</th>
                        </tr>

                    </thead>

                    <tbody>

                        @foreach ($products as $product)

                            @php
                                $quantity = $cart[$product->id];
                                $convertedPrice = $convertedPrices[$product->id];
                                $subtotal = $convertedPrice * $quantity;
                            @endphp

                            <tr>
                                <td>
                                    <div class="cart-product">
                                        @if ($product->image_url)
                                            <img src="{{ $product->image_url }}" alt="{{ $product->name }}" class="cart-product-image">
                                        @else
                                            <div class="cart-product-placeholder" aria-hidden="true">
                                                📦
                                            </div>
                                        @endif
                                        <div class="cart-product-info">
                                            <strong>{{ $product->name }}</strong>
                                            <span>Product #{{ $product->id }}</span>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <span class="product-category">
                                        {{ $product->category->name }}
                                    </span>
                                </td>
                                <td>
                                    <strong>
                                        {{ number_format($product->price, 2) }}
                                    </strong>
                                    <span class="product-currency">
                                        {{ $product->currency }}
                                    </span>
                                    <br>
                                    <small>
                                        ≈ {{ number_format($convertedPrice, 2) }}
                                        {{ $baseCurrency }}
                                    </small>
                                </td>
                                <td>
                                    <form action="{{ route('cart.update', ['product' => $product->id]) }}" method="post"
                                        class="quantity-form">
                                        @csrf
                                        @method('PATCH')
                                        <input type="number" name="quantity" value="{{ $quantity }}" min="1" max="99"
                                            class="store-input quantity-input" aria-label="Quantity for {{ $product->name }}">
                                        <button type="submit" class="store-btn store-btn-secondary">
                                            Update
                                        </button>
                                    </form>
                                </td>
                                <td>
                                    <strong>
                                        {{ number_format($subtotal, 2) }}
                                    </strong>
                                    <span class="product-currency">
                                        {{ $baseCurrency }}
                                    </span>
                                </td>
                                <td>
                                    <form action="{{ route('cart.destroy', ['product' => $product->id]) }}" method="post">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="store-btn store-btn-danger">
                                            Remove
                                        </button>
                                    </form>
                                </td>
                            </tr>

                        @endforeach

                    </tbody>

                </table>

            </div>

        </div>

        <div class="cart-summary">

            <div class="cart-total">
                <span>
                    Cart Total
                </span>
                <strong>
                    @if ($totalExceedsMaximum)
                        Exceeds supported limit
                    @else
                        {{ number_format($total, 2) }}
                        {{ $baseCurrency }}
                    @endif
                </strong>
            </div>

            <form action="{{ route('checkout.store') }}" method="post">

                @csrf

                <button type="submit" class="store-btn store-btn-primary" @disabled($totalExceedsMaximum)>
                    Proceed to Checkout
                </button>

            </form>

        </div>

    @endif

@endsection