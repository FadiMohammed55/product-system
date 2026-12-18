<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->string('currency', 3)
                ->default('USD')
                ->after('total');
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->string('product_name')
                ->nullable()
                ->after('product_id');

            $table->string('currency', 3)
                ->nullable()
                ->after('price');

            $table->decimal('converted_price', 10, 2)
                ->nullable()
                ->after('currency');
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->dropForeign(['product_id']);
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->unsignedBigInteger('product_id')
                ->nullable()
                ->change();
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->foreign('product_id')
                ->references('id')
                ->on('products')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        // Prevent rollback if historical order items have no linked product.
        if (DB::table('order_items')->whereNull('product_id')->exists()) {
            throw new RuntimeException(
                'Cannot rollback this migration because some order items have no linked product. Rolling back would require deleting or changing historical order data.'
            );
        }

        // Remove the current foreign key before changing the column.
        Schema::table('order_items', function (Blueprint $table) {
            $table->dropForeign(['product_id']);
        });

        // Restore product_id to its original non-nullable definition.
        Schema::table('order_items', function (Blueprint $table) {
            $table->unsignedBigInteger('product_id')
                ->nullable(false)
                ->change();
        });

        // Restore the original foreign key and remove snapshot columns.
        Schema::table('order_items', function (Blueprint $table) {
            $table->foreign('product_id')
                ->references('id')
                ->on('products')
                ->cascadeOnDelete();

            $table->dropColumn([
                'product_name',
                'currency',
                'converted_price',
            ]);
        });

        // Remove the currency column from orders.
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn('currency');
        });
    }
};
