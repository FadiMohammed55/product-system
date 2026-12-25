<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // SQLite does not enforce DECIMAL precision; avoid rebuilding tables with custom triggers.
        if (DB::getDriverName() === 'sqlite') {
            return;
        }

        Schema::table('orders', function (Blueprint $table) {
            $table->decimal('total', 15, 2)->change();
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->decimal('converted_price', 11, 2)->nullable()->change();
        });
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            return;
        }

        if (DB::table('orders')->where('total', '>', '99999999.99')->exists()) {
            throw new \RuntimeException(
                'Cannot reduce orders.total precision while larger order totals exist.'
            );
        }

        if (DB::table('order_items')->where('converted_price', '>', '99999999.99')->exists()) {
            throw new RuntimeException(
                'Cannot reduce order_items.converted_price precision while larger converted prices exist.'
            );
        }

        Schema::table('orders', function (Blueprint $table) {
            $table->decimal('total', 10, 2)->change();
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->decimal('converted_price', 10, 2)->nullable()->change();
        });
    }
};
