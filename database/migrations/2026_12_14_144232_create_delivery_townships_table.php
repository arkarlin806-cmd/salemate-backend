
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('delivery_townships', function (Blueprint $table) {
            $table->id();

            $table->string('region', 100);

            $table->string('township', 120);

            $table->string('slug', 180)->unique();

            $table->string('postal_code', 20)->nullable();

            $table->boolean('is_active')->default(true);

            $table->timestamps();

            $table->unique(
                ['region', 'township'],
                'delivery_region_township_unique'
            );

            $table->index(['region', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('delivery_townships');
    }
};
