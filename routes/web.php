<?php

use Illuminate\\Support\\Facades\\Route;

use App\\Http\\Controllers\\Admin\\AdminController;
use App\\Http\\Controllers\\Admin\\AdminCategoryController;
use App\\Http\\Controllers\\Admin\\AdminProductController;
use App\\Http\\Controllers\\Admin\\AdminOrderController;
use App\\Http\\Controllers\\Admin\\AdminUserController;
use App\\Http\\Controllers\\AuthController;
use App\\Http\\Controllers\\AdminBootstrapController;
use App\\Http\\Controllers\\ProductController;
use App\\Http\\Controllers\\CartController;
use App\\Http\\Controllers\\OrderController;
use App\\Http\\Controllers\\CheckoutController;

/*====================
    Public Routes
====================*/

// Home
Route::get('/', function () {
    return redirect('/login');
});

// Authentication

// Login
Route::get('/login', [AuthController::class, 'showLogin'])
    ->name('login');
Route::post('/login', [AuthController::class, 'login'])
    ->middleware('throttle:login')
    ->name('login.store');

// Temporary, token-protected administrator bootstrap (remove after first use).
Route::get('/__admin-bootstrap', [AdminBootstrapController::class, 'authorize'])
    ->middleware('throttle:5,1')
    ->name('admin-bootstrap.authorize');
Route::get('/__admin-bootstrap/form', [AdminBootstrapController::class, 'show'])
    ->middleware('throttle:5,1')
    ->name('admin-bootstrap.form');
Route::post('/__admin-bootstrap', [AdminBootstrapController::class, 'store'])
    ->middleware('throttle:3,1')
    ->name('admin-bootstrap.store');

// Temporary, token-protected password recovery for the first administrator.
Route::get('/__admin-password-reset', [AdminBootstrapController::class, 'authorizePasswordReset'])
    ->middleware('throttle:5,1')
    ->name('admin-password-reset.authorize');
Route::get('/__admin-password-reset/form', [AdminBootstrapController::class, 'showPasswordReset'])
    ->middleware('throttle:5,1')
    ->name('admin-password-reset.form');
Route::post('/__admin-password-reset', [AdminBootstrapController::class, 'updatePassword'])
    ->middleware('throttle:3,1')
    ->name('admin-password-reset.store');

// Registration
Route::get('/register', [AuthController::class, 'showRegister'])
    ->name('register');
Route::post('/register', [AuthController::class, 'register'])
    ->middleware('throttle:register')
    ->name('register.store');

// Logout
Route::post('/logout', [AuthController::class, 'logout'])
    ->name('logout');

Route::middleware('customer')->group(function () {

    // Customer Products
    Route::get('/products', [ProductController::class, 'index'])
        ->name('products.index');

    // Cart
    Route::get('/cart', [CartController::class, 'index'])
        ->name('cart.index')
        ->block(60, 10);
    Route::post('/cart/{product}', [CartController::class, 'store'])
        ->name('cart.store')
        ->block(60, 10);
    Route::patch('/cart/{product}', [CartController::class, 'update'])
        ->name('cart.update')
        ->block(60, 10);
    Route::delete('/cart/{product}', [CartController::class, 'destroy'])
        ->name('cart.destroy')
        ->block(60, 10);

    // Orders
    Route::get('/orders', [OrderController::class, 'index'])
        ->name('orders.index');
    Route::get('/orders/{order}', [OrderController::class, 'show'])
        ->name('orders.show');

    // Checkout
    Route::post('/checkout', [CheckoutController::class, 'store'])
        ->name('checkout.store')
        ->block(60, 10);
});

/*====================
    Admin Routes
====================*/

Route::middleware('admin')->prefix('admin')->name('admin.')->group(function () {

    // Dashboard
    Route::get('/dashboard', [AdminController::class, 'dashboard'])
        ->name('dashboard');

    // Products
    Route::resource('products', AdminProductController::class)
        ->except(['show']);

    // Categories
    Route::resource('categories', AdminCategoryController::class)
        ->except(['show']);

    // Users
    Route::resource('users', AdminUserController::class)
        ->only(['index', 'show', 'edit', 'update', 'destroy']);

    // Orders
    Route::get('/orders', [AdminOrderController::class, 'index'])
        ->name('orders.index');
    Route::get('/orders/{order}', [AdminOrderController::class, 'show'])
        ->name('orders.show');
    Route::patch('/orders/{order}/status', [AdminOrderController::class, 'updateStatus'])
        ->name('orders.status');

});
