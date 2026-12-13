<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->string('image_key')->nullable();
        });

        Schema::table('sales', function (Blueprint $table): void {
            $table->foreignId('cashier_shift_id')->nullable()->constrained()->restrictOnDelete();
            $table->uuid('checkout_key')->nullable()->unique();
            $table->char('checkout_fingerprint', 64)->nullable();
            $table->char('currency', 3)->nullable();
            $table->timestamp('reversed_at')->nullable();
            $table->foreignId('reversed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->text('reversal_reason')->nullable();
        });

        Schema::table('sale_items', function (Blueprint $table): void {
            $table->string('product_name')->nullable();
            $table->string('product_sku')->nullable();
        });

        Schema::table('payments', function (Blueprint $table): void {
            $table->foreignId('cashier_shift_id')->nullable()->constrained()->restrictOnDelete();
            $table->decimal('cash_tendered', 10, 2)->nullable();
            $table->decimal('change_given', 10, 2)->nullable();
            $table->index(['cashier_shift_id', 'payment_method']);
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table): void {
            $table->dropIndex(['cashier_shift_id', 'payment_method']);
            $table->dropConstrainedForeignId('cashier_shift_id');
            $table->dropColumn(['cash_tendered', 'change_given']);
        });

        Schema::table('sale_items', function (Blueprint $table): void {
            $table->dropColumn(['product_name', 'product_sku']);
        });

        Schema::table('sales', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('cashier_shift_id');
            $table->dropConstrainedForeignId('reversed_by');
            $table->dropUnique(['checkout_key']);
            $table->dropColumn(['checkout_key', 'checkout_fingerprint', 'currency', 'reversed_at', 'reversal_reason']);
        });

        Schema::table('products', fn (Blueprint $table) => $table->dropColumn('image_key'));
    }
};
