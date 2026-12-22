<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration {
    /**
     * Add a normalized key to enforce case-insensitive category names.
     */
    public function up(): void
    {
        // Check existing data before changing the schema.
        $normalizedNames = [];

        DB::table('categories')
            ->select('id', 'name')
            ->orderBy('id')
            ->get()
            ->each(function ($category) use (&$normalizedNames) {
                $key = hash('sha256', Str::lower(trim($category->name)));

                if (isset($normalizedNames[$key])) {
                    throw new RuntimeException(
                        "Categories with IDs {$normalizedNames[$key]} and {$category->id} "
                        . "have names that differ only by letter case."
                    );
                }

                $normalizedNames[$key] = $category->id;
            });

        // Add the new column temporarily as nullable.
        Schema::table('categories', function (Blueprint $table) {
            $table->string('name_key')->nullable();
        });

        // Populate the normalized key for existing categories.
        DB::table('categories')
            ->select('id', 'name')
            ->orderBy('id')
            ->chunk(100, function ($categories) {
                foreach ($categories as $category) {
                    DB::table('categories')
                        ->where('id', $category->id)
                        ->update([
                            'name_key' => hash('sha256', Str::lower(trim($category->name))),
                        ]);
                }
            });

        // Every category must have a normalized key.
        Schema::table('categories', function (Blueprint $table) {
            $table->string('name_key')->nullable(false)->change();
            $table->unique('name_key');
        });
    }

    /**
     * Remove the normalized key and its unique constraint.
     */
    public function down(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->dropUnique('categories_name_key_unique');
        });

        Schema::table('categories', function (Blueprint $table) {
            $table->dropColumn('name_key');
        });
    }
};
