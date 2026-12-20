
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('delivery_rates', function (Blueprint $table) {
            $table->id();

            $table->foreignId('delivery_service_id')
                ->constrained('delivery_services')
                ->cascadeOnDelete();

            $table->foreignId('delivery_township_id')
                ->constrained('delivery_townships')
                ->cascadeOnDelete();

            $table->decimal('base_fee', 14, 2);

            $table->decimal('additional_weight_fee', 14, 2)
                ->default(0);

            $table->decimal('free_delivery_minimum', 14, 2)
                ->nullable();

            $table->unsignedInteger('estimated_days_min')
                ->default(1);

            $table->unsignedInteger('estimated_days_max')
                ->default(3);

            $table->boolean('is_active')->default(true);

            $table->timestamps();

            $table->unique(
                ['delivery_service_id', 'delivery_township_id'],
                'delivery_service_township_unique'
            );

            $table->index(['delivery_township_id', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('delivery_rates');
    }
};
