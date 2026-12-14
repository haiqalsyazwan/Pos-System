<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->string('ingredient_unit', 8)->nullable();
        });

        Schema::create('recipe_ingredients', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ingredient_id')->constrained('products')->restrictOnDelete();
            $table->unsignedInteger('quantity');
            $table->unique(['product_id', 'ingredient_id']);
        });

        Schema::table('sale_items', function (Blueprint $table): void {
            $table->boolean('uses_recipe')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('sale_items', function (Blueprint $table): void {
            $table->dropColumn('uses_recipe');
        });
        Schema::dropIfExists('recipe_ingredients');
        Schema::table('products', function (Blueprint $table): void {
            $table->dropColumn('ingredient_unit');
        });
    }
};
