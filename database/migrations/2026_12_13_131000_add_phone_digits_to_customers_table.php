<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table): void {
            $table->string('phone_digits', 50)->nullable();
        });

        DB::table('customers')->select('id', 'phone')->whereNotNull('phone')->chunkById(250, function (Collection $customers): void {
            foreach ($customers as $customer) {
                $digits = preg_replace('/[^0-9]+/', '', $customer->phone) ?? '';

                DB::table('customers')->where('id', $customer->id)->update([
                    'phone_digits' => $digits !== '' ? $digits : null,
                ]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table): void {
            $table->dropColumn('phone_digits');
        });
    }
};
