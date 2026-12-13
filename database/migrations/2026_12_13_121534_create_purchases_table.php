<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('purchases', function (Blueprint $table) {
            $table->id();

            $table->foreignId('supplier_id')
                ->constrained()
                ->restrictOnDelete();

            $table->foreignId('user_id')
                ->constrained()
                ->restrictOnDelete();

            $table->string('purchase_number')->unique();

            $table->decimal('subtotal', 10, 2)->default(0);

            $table->decimal('discount_amount', 10, 2)->default(0);

            $table->decimal('tax_amount', 10, 2)->default(0);

            $table->decimal('total_amount', 10, 2)->default(0);

            $table->string('status')->default('pending');

            $table->date('purchase_date');

            $table->text('notes')->nullable();

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('purchases');
    }
};
