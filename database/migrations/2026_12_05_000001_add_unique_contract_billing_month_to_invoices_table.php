<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Refuse to add the index silently when duplicates already exist.
        // Deleting invoice rows automatically would remove financial records,
        // so the duplicates must be reviewed manually first.
        $duplicates = DB::table('invoices')
            ->select('contract_id', 'billing_month')
            ->groupBy('contract_id', 'billing_month')
            ->havingRaw('COUNT(*) > 1')
            ->get();

        if ($duplicates->isNotEmpty()) {
            throw new RuntimeException(
                'Tidak dapat menambahkan unique index invoices(contract_id, billing_month): '
                .'ditemukan invoice ganda. Bersihkan data duplikat terlebih dahulu.'
            );
        }

        Schema::table('invoices', function (Blueprint $table) {
            $table->unique(['contract_id', 'billing_month']);
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropUnique(['contract_id', 'billing_month']);
        });
    }
};
