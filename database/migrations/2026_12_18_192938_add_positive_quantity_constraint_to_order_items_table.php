<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $driver = DB::getDriverName();

        if ($driver === 'mysql') {
            DB::statement(
                'ALTER TABLE order_items
                ADD CONSTRAINT order_items_quantity_positive
                CHECK (quantity > 0)'
            );

            return;
        }

        if ($driver === 'sqlite') {
            DB::unprepared("
                CREATE TRIGGER order_items_quantity_positive_insert
                BEFORE INSERT ON order_items
                FOR EACH ROW
                WHEN NEW.quantity <= 0
                BEGIN
                    SELECT RAISE(ABORT, 'Order item quantity must be greater than zero');
                END
            ");

            DB::unprepared("
                CREATE TRIGGER order_items_quantity_positive_update
                BEFORE UPDATE OF quantity ON order_items
                FOR EACH ROW
                WHEN NEW.quantity <= 0
                BEGIN
                    SELECT RAISE(ABORT, 'Order item quantity must be greater than zero');
                END
            ");

            return;
        }

        throw new RuntimeException(
            "Unsupported database driver for quantity constraint: {$driver}"
        );
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $driver = DB::getDriverName();

        if ($driver === 'mysql') {
            DB::statement(
                'ALTER TABLE order_items
                 DROP CHECK order_items_quantity_positive'
            );

            return;
        }

        if ($driver === 'sqlite') {
            DB::unprepared(
                'DROP TRIGGER IF EXISTS order_items_quantity_positive_insert'
            );

            DB::unprepared(
                'DROP TRIGGER IF EXISTS order_items_quantity_positive_update'
            );

            return;
        }

        throw new RuntimeException(
            "Unsupported database driver for quantity constraint: {$driver}"
        );

    }
};
