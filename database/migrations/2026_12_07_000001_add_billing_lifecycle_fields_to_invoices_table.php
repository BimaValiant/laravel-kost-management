<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            // Nominal yang benar-benar sudah dibayar. Bisa kurang dari total
            // ketika admin mencatat pembayaran sebagian.
            $table->decimal('amount_paid', 12, 2)->default(0)->after('total_amount');

            // Metadata transaksi Midtrans yang berguna untuk rekonsiliasi.
            $table->string('payment_type')->nullable()->after('midtrans_order_id');
            $table->string('transaction_id')->nullable()->index()->after('payment_type');
            $table->timestamp('settlement_time')->nullable()->after('transaction_id');

            // Periode sewa yang ditagihkan pada invoice ini. Untuk bulan
            // pertama, periode bisa lebih pendek karena prorata.
            $table->date('period_start')->nullable()->after('billing_month');
            $table->date('period_end')->nullable()->after('period_start');
            $table->boolean('is_prorated')->default(false)->after('period_end');
            $table->unsignedSmallInteger('proration_days')->nullable()->after('is_prorated');

            // Jejak pembatalan invoice.
            $table->timestamp('cancelled_at')->nullable()->after('paid_at');
            $table->timestamp('voided_at')->nullable()->after('cancelled_at');
            $table->string('cancellation_reason')->nullable()->after('voided_at');
        });

        // Kolom status pada MySQL masih berupa ENUM, sehingga nilai baru harus
        // ditambahkan eksplisit. SQLite menyimpan enum sebagai varchar sehingga
        // tidak membutuhkan perubahan skema.
        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'mysql') {
            DB::statement(
                'ALTER TABLE invoices MODIFY status '
                ."ENUM('unpaid', 'paid', 'overdue', 'partial', 'cancelled', 'void') "
                ."NOT NULL DEFAULT 'unpaid'"
            );
        } elseif ($driver === 'pgsql') {
            DB::statement('ALTER TABLE invoices DROP CONSTRAINT IF EXISTS invoices_status_check');
            DB::statement(
                'ALTER TABLE invoices ADD CONSTRAINT invoices_status_check '
                ."CHECK (status IN ('unpaid', 'paid', 'overdue', 'partial', 'cancelled', 'void'))"
            );
        }
    }

    public function down(): void
    {
        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'mysql') {
            DB::statement(
                'ALTER TABLE invoices MODIFY status '
                ."ENUM('unpaid', 'paid', 'overdue') NOT NULL DEFAULT 'unpaid'"
            );
        } elseif ($driver === 'pgsql') {
            DB::statement('ALTER TABLE invoices DROP CONSTRAINT IF EXISTS invoices_status_check');
            DB::statement(
                'ALTER TABLE invoices ADD CONSTRAINT invoices_status_check '
                ."CHECK (status IN ('unpaid', 'paid', 'overdue'))"
            );
        }

        Schema::table('invoices', function (Blueprint $table) {
            $table->dropIndex(['transaction_id']);
            $table->dropColumn([
                'amount_paid',
                'payment_type',
                'transaction_id',
                'settlement_time',
                'period_start',
                'period_end',
                'is_prorated',
                'proration_days',
                'cancelled_at',
                'voided_at',
                'cancellation_reason',
            ]);
        });
    }
};
