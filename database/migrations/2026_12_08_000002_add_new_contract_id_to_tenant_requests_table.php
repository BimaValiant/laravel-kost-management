<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenant_requests', function (Blueprint $table) {
            // Kontrak baru yang lahir dari permintaan pindah kamar. Disimpan
            // terpisah dari contract_id yang menunjuk kontrak lama.
            $table->foreignId('new_contract_id')
                ->nullable()
                ->after('contract_id')
                ->constrained('contracts')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('tenant_requests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('new_contract_id');
        });
    }
};
