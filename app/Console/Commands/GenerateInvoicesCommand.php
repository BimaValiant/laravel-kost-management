<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Services\AuditLogger;
use App\Services\InvoiceGenerator;
use Illuminate\Console\Command;

class GenerateInvoicesCommand extends Command
{
    protected $signature = 'invoices:generate
                            {--month= : Bulan tagihan (format Y-m), default bulan berjalan}';

    protected $description = 'Generate tagihan bulanan untuk semua kontrak aktif';

    public function handle(InvoiceGenerator $generator): int
    {
        $monthOption = $this->option('month');

        if ($monthOption !== null && $monthOption !== '' && ! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $monthOption)) {
            $this->error('Format --month tidak valid. Gunakan format YYYY-MM (contoh: 2026-12).');

            return self::FAILURE;
        }

        $month = ($monthOption !== null && $monthOption !== '') ? $monthOption : now()->format('Y-m');
        $result = $generator->generate($month);

        AuditLogger::record(
            AuditLog::EVENT_INVOICE_GENERATED,
            null,
            sprintf(
                'Generate tagihan otomatis %s: %d tagihan baru, %d tagihan dilewati.',
                $result['month']->translatedFormat('F Y'),
                $result['created'],
                $result['skipped'],
            ),
            [],
            [
                'month' => $result['month']->format('Y-m'),
                'created' => $result['created'],
                'skipped' => $result['skipped'],
            ],
        );

        $this->info(sprintf(
            'Tagihan %s: %d tagihan baru dibuat, %d tagihan dilewati.',
            $result['month']->translatedFormat('F Y'),
            $result['created'],
            $result['skipped'],
        ));

        return self::SUCCESS;
    }
}
