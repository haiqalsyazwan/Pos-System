<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->decimal('ingredient_cost', 12, 6)->nullable();
        });

        Schema::table('sale_items', function (Blueprint $table): void {
            $table->decimal('cost_at_sale', 18, 2)->nullable();
        });

        Schema::table('sales', function (Blueprint $table): void {
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table): void {
            $table->dropIndex(['created_at']);
        });

        Schema::table('sale_items', function (Blueprint $table): void {
            $table->dropColumn('cost_at_sale');
        });

        Schema::table('products', function (Blueprint $table): void {
            $table->dropColumn('ingredient_cost');
        });
    }
};
