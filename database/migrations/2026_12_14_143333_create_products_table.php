
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();

            $table->foreignId('category_id')
                ->nullable()
                ->constrained('categories')
                ->nullOnDelete();

            $table->string('name', 200);

            $table->string('slug', 220)->unique();

            $table->string('brand', 150)->nullable();

            $table->text('description')->nullable();

            $table->string('status', 30)->default('draft');

            $table->boolean('has_variants')->default(false);

            $table->json('attributes')->nullable();

            $table->timestamps();

            $table->softDeletes();

            $table->index(['status', 'created_at']);
            $table->index('category_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
