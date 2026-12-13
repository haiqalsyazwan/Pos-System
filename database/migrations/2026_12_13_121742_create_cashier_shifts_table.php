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
        Schema::create('cashier_shifts', function (Blueprint $table) {
            $table->id();

            $table->foreignId('register_id')
                ->constrained()
                ->restrictOnDelete();

            $table->foreignId('user_id')
                ->constrained()
                ->restrictOnDelete();

            $table->decimal('opening_cash', 10, 2)->default(0);

            $table->decimal('closing_cash', 10, 2)->nullable();

            $table->decimal('expected_cash', 10, 2)->nullable();

            $table->decimal('cash_difference', 10, 2)->nullable();

            $table->timestamp('opened_at');

            $table->timestamp('closed_at')->nullable();

            $table->string('status')->default('open');

            $table->text('notes')->nullable();

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('cashier_shifts');
    }
};
