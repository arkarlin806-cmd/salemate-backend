
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('delivery_services', function (Blueprint $table) {
            $table->id();

            $table->string('name', 150);

            $table->string('code', 60)->unique();

            $table->string('phone', 30)->nullable();

            $table->string('website')->nullable();

            $table->text('description')->nullable();

            $table->boolean('supports_cod')->default(false);

            $table->boolean('is_active')->default(true);

            $table->timestamps();

            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('delivery_services');
    }
};
