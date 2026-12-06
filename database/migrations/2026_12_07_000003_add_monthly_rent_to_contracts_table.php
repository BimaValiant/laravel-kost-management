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
            // Nama eksplisit untuk harga sewa yang terkunci di kontrak.
            // rent_amount tetap dipertahankan agar data lama dan kode lain
            // yang belum dimigrasikan tidak rusak; keduanya disinkronkan model.
            $table->decimal('monthly_rent', 12, 2)->nullable()->after('rent_amount');
        });

        DB::table('contracts')->update([
            'monthly_rent' => DB::raw('rent_amount'),
        ]);

        Schema::table('contracts', function (Blueprint $table) {
            $table->decimal('monthly_rent', 12, 2)->nullable(false)->change();
        });
    }

    public function down(): void
    {
        Schema::table('contracts', function (Blueprint $table) {
            $table->dropColumn('monthly_rent');
        });
    }
};
