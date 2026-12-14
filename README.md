
# Product System

A full-stack e-commerce web application built with Laravel 13, featuring a customer storefront and an administrative dashboard.

The system provides product and category management, shopping cart functionality, checkout, order management, inventory tracking, and multi-currency support.

## Features

### Customer Features
- Customer registration and authentication.
- Browse and search products.
- Filter products by category.
- Sort and paginate products.
- View product prices in supported currencies.
- Add and remove products from the shopping cart.
- Stock availability validation.
- Secure checkout process.
- View personal orders and order details.

### Admin Features
- Secure admin authentication and authorization.
- Dashboard for managing the store.
- Create, edit, and delete categories.
- Create, edit, and delete products.
- Upload and manage product images.
- Manage product stock and prices.
- Search and filter products.
- View and manage customer orders.
- Update order statuses.
- Manage customer accounts.
- Prevent unauthorized or unsafe order status changes.

### Additional Features
- Multi-currency support: USD, EUR, and ILS.
- Currency conversion with USD as the base currency.
- Database transactions during checkout.
- Product stock locking during order processing.
- Order item snapshots to preserve historical product information.
- Automatic stock restoration when an order is cancelled.
- Protection against restoring stock more than once.
- Feature tests covering authentication, authorization, cart, checkout, and orders.

## Technology Stack

- **Backend:** PHP 8.5, Laravel 13
- **Database:** MySQL / SQLite
- **Frontend:** Blade, HTML, CSS, JavaScript
- **Build Tool:** Vite
- **Testing:** PHPUnit
- **Development Environment:** Laravel Herd

## Requirements

- PHP 8.3 or later
- Composer
- Node.js and npm
- MySQL or SQLite

## Installation

### 1. Clone the repository

```bash
git clone https://github.com/FadiMohammed55/product-system.git
cd product-system
```

### 2. Install PHP dependencies

```bash
composer install
```

### 3. Configure the environment

```bash
cp .env.example .env
```

On Windows PowerShell, use:

```powershell
Copy-Item .env.example .env
```

### 4. Generate the application key

```bash
php artisan key:generate
```

### 5. Configure the database

The default configuration uses SQLite.

The setup script creates the SQLite database file automatically.

Alternatively, configure your MySQL credentials in the `.env` file.

### 6. Run database migrations and seeders

```bash
php artisan migrate --seed
```

### 7. Install frontend dependencies and build assets

```bash
npm install
npm run build
```

### 8. Start the development server

```bash
php artisan serve
```

Open the application at:

http://127.0.0.1:8000

## Admin Account

For security reasons, an admin account is not created automatically by the database seeder.

Create an administrator using:

```bash
php artisan app:create-admin
```

Follow the prompts to enter the administrator's name, email, and password.

## Demo Customer Account

The database seeder creates a demo customer account:

| Field | Value |
|---|---|
| Email | customer@test.com |
| Password | password |
| Role | Customer |

Change or remove demo credentials before deploying the application publicly.

## Running Tests

Run the complete test suite:

```bash
php artisan test
```

The automated tests use an isolated SQLite in-memory database.

## Project Structure

```text
app/
├── Console/
├── Http/
│   ├── Controllers/
│   └── Middleware/
├── Models/
└── Services/

database/
├── factories/
├── migrations/
└── seeders/

resources/
├── css/
├── js/
└── views/

routes/
└── web.php

tests/
└── Feature/
```

## Security and Data Integrity

- Role-based access control for administrators and customers.
- Server-side validation for user input.
- Password hashing.
- Protected admin routes.
- Database transactions during checkout.
- Row-level locking for stock updates.
- Historical order data preservation.
- Safe order cancellation and stock restoration.

## License

This project is open-sourced under the MIT license.
