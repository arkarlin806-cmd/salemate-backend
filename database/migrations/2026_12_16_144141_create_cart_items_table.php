<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('cart_items', function (Blueprint $table) {
            $table->id();

            $table->foreignId('cart_id')
                ->constrained('carts')
                ->cascadeOnDelete();

            $table->foreignId('product_id')
                ->constrained('products')
                ->cascadeOnDelete();

            $table->foreignId('product_variant_id')
                ->constrained('product_variants')
                ->cascadeOnDelete();

            $table->unsignedInteger('quantity')->default(1);

            // Cart ထဲစထည့်ချိန်က ဈေးနှုန်းကို မှတ်တမ်းတင်ရန်
            // Checkout အချိန်မှာတော့ လက်ရှိဈေးနှုန်းကို ပြန်စစ်ပါမယ်။
            $table->decimal('unit_price_at_added', 14, 2);

            $table->timestamps();

            $table->unique(
                ['cart_id', 'product_variant_id'],
                'cart_variant_unique'
            );

            $table->index('product_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cart_items');
    }
};
