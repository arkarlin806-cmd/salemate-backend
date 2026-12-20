<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();

            $table->string('order_number', 50)->unique();

            $table->foreignId('customer_id')
                ->nullable()
                ->constrained()
                ->nullOnDelete();

            $table->foreignId('warehouse_id')
                ->nullable()
                ->constrained()
                ->nullOnDelete();

            $table->foreignId('delivery_service_id')
                ->nullable()
                ->constrained()
                ->nullOnDelete();

            $table->foreignId('delivery_township_id')
                ->nullable()
                ->constrained()
                ->nullOnDelete();

            $table->foreignId('created_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            // website, telegram, viber
            $table->string('channel', 30)->default('website');
            $table->string('external_order_id')->nullable();

            // Customer snapshot
            $table->string('customer_name');
            $table->string('customer_phone', 30);
            $table->string('customer_email')->nullable();

            // Delivery address snapshot
            $table->string('region')->nullable();
            $table->string('township')->nullable();
            $table->string('city')->nullable();
            $table->text('delivery_address')->nullable();
            $table->string('landmark')->nullable();

            // Order amounts
            $table->decimal('subtotal', 14, 2)->default(0);
            $table->decimal('discount_amount', 14, 2)->default(0);
            $table->decimal('delivery_fee', 14, 2)->default(0);
            $table->decimal('tax_amount', 14, 2)->default(0);
            $table->decimal('total_amount', 14, 2)->default(0);

            $table->string('currency', 10)->default('MMK');

            // draft, pending_confirmation, confirmed,
            // processing, shipped, delivered, cancelled
            $table->string('status', 40)->default('draft');

            // pending, paid, failed, partially_refunded, refunded
            $table->string('payment_status', 40)->default('pending');

            $table->text('customer_note')->nullable();
            $table->text('internal_note')->nullable();

            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();

            $table->timestamps();
            $table->softDeletes();

            $table->index(['status', 'created_at']);
            $table->index(['channel', 'created_at']);
            $table->index(['payment_status', 'created_at']);
            $table->index('customer_phone');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
