
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_addresses', function (Blueprint $table) {
            $table->id();

            $table->foreignId('customer_id')
                ->constrained('customers')
                ->cascadeOnDelete();

            $table->string('label', 50)->nullable();

            $table->string('recipient_name', 150);

            $table->string('phone', 30);

            $table->string('region', 100)->nullable();

            $table->string('township', 120);

            $table->string('city', 120)->nullable();

            $table->text('address_line');

            $table->string('landmark')->nullable();

            $table->string('postal_code', 20)->nullable();

            $table->string('country', 100)->default('Myanmar');

            $table->boolean('is_default')->default(false);

            $table->timestamps();

            $table->index(['customer_id', 'is_default']);
            $table->index(['region', 'township']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_addresses');
    }
};
