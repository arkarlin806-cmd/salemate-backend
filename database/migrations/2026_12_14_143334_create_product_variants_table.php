<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_variants', function (Blueprint $table) {
            $table->id();

            $table->foreignId('product_id')
                ->constrained('products')
                ->cascadeOnDelete();

            $table->string('name', 150)->nullable();

            $table->string('sku', 100)->unique();

            $table->string('barcode', 100)->nullable()->unique();

            // Example: {"size":"M","color":"Black"}
            $table->json('attributes')->nullable();

            $table->decimal('price', 14, 2);

            $table->decimal('compare_at_price', 14, 2)
                ->nullable();

            $table->decimal('cost_price', 14, 2)
                ->nullable();

            $table->decimal('weight', 10, 3)
                ->nullable();

            $table->boolean('is_active')->default(true);

            $table->timestamps();

            $table->index(['product_id', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_variants');
    }
};
