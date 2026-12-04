<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contracts', function (Blueprint $table) {
            $table->decimal('rent_amount', 12, 2)->nullable()->after('room_id');
        });

        // Backfill existing contracts with the room price they were signed at,
        // so the price is no longer read from the (mutable) room row.
        DB::table('contracts')
            ->select('id', 'room_id')
            ->chunkById(100, function ($contracts) {
                $prices = DB::table('rooms')
                    ->whereIn('id', $contracts->pluck('room_id'))
                    ->pluck('price_monthly', 'id');

                foreach ($contracts as $contract) {
                    DB::table('contracts')
                        ->where('id', $contract->id)
                        ->update(['rent_amount' => $prices[$contract->room_id] ?? 0]);
                }
            });

        Schema::table('contracts', function (Blueprint $table) {
            $table->decimal('rent_amount', 12, 2)->nullable(false)->change();
        });
    }

    public function down(): void
    {
        Schema::table('contracts', function (Blueprint $table) {
            $table->dropColumn('rent_amount');
        });
    }
};
