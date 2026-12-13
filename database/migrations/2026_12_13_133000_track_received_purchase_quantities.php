<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_items', function (Blueprint $table): void {
            $table->unsignedInteger('quantity_received')->default(0);
        });

        // Previously, receiving an order always received every line in full.
        DB::table('purchase_items')
            ->whereIn('purchase_id', DB::table('purchases')->select('id')->where('status', 'received'))
            ->update(['quantity_received' => DB::raw('quantity')]);

        Schema::table('inventory_movements', function (Blueprint $table): void {
            $table->index(['reference_type', 'reference_id']);
        });
    }

    public function down(): void
    {
        Schema::table('inventory_movements', function (Blueprint $table): void {
            $table->dropIndex(['reference_type', 'reference_id']);
        });

        Schema::table('purchase_items', function (Blueprint $table): void {
            $table->dropColumn('quantity_received');
        });
    }
};
