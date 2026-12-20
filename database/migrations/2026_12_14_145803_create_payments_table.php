<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();

            $table->foreignId('order_id')
                ->constrained()
                ->cascadeOnDelete();

            // cod, online
            $table->string('method', 30);

            // Example: kbzpay, wavepay, bank_transfer
            $table->string('provider', 50)->nullable();

            $table->string('transaction_reference')->nullable();

            $table->decimal('amount', 14, 2);
            $table->string('currency', 10)->default('MMK');

            // pending, processing, paid, failed, cancelled, refunded
            $table->string('status', 30)->default('pending');

            $table->timestamp('paid_at')->nullable();

            $table->json('metadata')->nullable();

            $table->text('failure_reason')->nullable();

            $table->timestamps();

            $table->index(['order_id', 'status']);
            $table->index(['provider', 'transaction_reference']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
