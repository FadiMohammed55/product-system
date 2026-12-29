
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
- Transactional checkout with stock validation and locking (online payment processing is not included).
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
- Configured exchange rates are static values in config/currency.php, not live market rates.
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
- Node.js 22.12 or later and npm
- MySQL 8.0 or SQLite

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

The default configuration uses SQLite. Create the database file before running migrations.

On Windows PowerShell:

```powershell
if (!(Test-Path database/database.sqlite)) { New-Item -ItemType File -Path database/database.sqlite | Out-Null }
```

On macOS or Linux:

```bash
touch database/database.sqlite
```

Alternatively, configure your MySQL credentials in the `.env` file.

### 6. Run database migrations and seeders

```bash
php artisan migrate --seed
```

### 7. Create the public storage link

Product images uploaded through the admin panel are stored on Laravel's public disk. Create the symbolic link so they can be served by the web server:

```bash
php artisan storage:link
```

Run this command again on a fresh deployment if the `public/storage` link is missing.

### 8. Install frontend dependencies and build assets

```bash
npm ci
npm run build
```

### 9. Start the development server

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

Follow the prompts to enter the administrator's name, email, and password. Administrator passwords must be at least 12 characters and no more than 72 bytes.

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

## Production Deployment Checklist

Before exposing the application publicly:

- Set `APP_ENV=production`, `APP_DEBUG=false`, and the correct HTTPS `APP_URL`.
- Set `APP_TIMEZONE` to the store's business timezone; the default is UTC.
- Use a unique `APP_KEY` and keep all secrets in the server environment, never in Git.
- Configure MySQL 8.0 credentials; do not expose the database port publicly.
- Enable HTTPS and set `SESSION_SECURE_COOKIE=true`. Configure HSTS at the HTTPS web server or reverse proxy.
- Keep `SESSION_DRIVER=database` and `CACHE_STORE=database`, and run the migrations.
- Install production PHP dependencies with `composer install --no-dev --optimize-autoloader`.
- Build assets with `npm ci` and `npm run build`.
- Run `php artisan migrate --force`, `php artisan storage:link`, and `php artisan optimize`.
- Create the administrator with `php artisan app:create-admin`. Do not run demo seeders in production.
- Ensure the web server document root points to the Laravel `public` directory and that `storage` and `bootstrap/cache` are writable by the application user.
- Configure automated backups for MySQL and uploaded files in `storage/app/public`, and periodically test restoring them.
- Configure log rotation and monitor application errors.

The current checkout flow creates orders and updates stock; it does not process online payments. Exchange rates are configured statically and must be reviewed and updated before real transactions.

## License

This project is distributed under the MIT license. See the LICENSE file for the full terms.
