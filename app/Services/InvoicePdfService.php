<?php

namespace App\Services;

use App\Models\Invoice;

/**
 * Generator PDF ringan tanpa dependency eksternal.
 *
 * Hanya menggunakan font standar PDF (Helvetica) dan teks Latin, sehingga
 * invoice/kwitansi dapat diunduh dan dilampirkan ke email tanpa menambah
 * paket Composer baru.
 */
class InvoicePdfService
{
    private const PAGE_WIDTH = 595;

    private const PAGE_HEIGHT = 842;

    /** @var list<string> */
    private array $commands = [];

    private float $cursorY = 0;

    public function render(Invoice $invoice): string
    {
        $invoice->loadMissing('contract.user', 'contract.room.property', 'payments');
        $this->commands = [];
        $this->cursorY = self::PAGE_HEIGHT - 50;

        $contract = $invoice->contract;
        $tenant = $contract->user;
        $room = $contract->room;
        $property = $room->property;
        $isPaid = $invoice->isPaid();
        $title = $isPaid ? 'KWITANSI' : 'INVOICE';

        // Header perusahaan / properti.
        $this->text((string) config('app.name'), 18, 50, $this->cursorY, bold: true);
        $this->cursorY -= 20;
        $this->text($property->name, 11, 50, $this->cursorY, bold: true);
        $this->cursorY -= 14;
        $this->text($this->clip((string) $property->address, 65), 9, 50, $this->cursorY);

        // Judul dokumen di kanan.
        $this->text($title, 24, 430, self::PAGE_HEIGHT - 55, bold: true);
        $this->text($invoice->invoice_number, 10, 430, self::PAGE_HEIGHT - 75);
        $this->text($invoice->statusLabel(), 10, 430, self::PAGE_HEIGHT - 90, bold: true);

        $this->cursorY = self::PAGE_HEIGHT - 130;
        $this->line($this->cursorY);

        // Informasi penghuni dan periode.
        $this->cursorY -= 24;
        $this->text('DITAGIHKAN KEPADA', 8, 50, $this->cursorY, bold: true);
        $this->text('DETAIL HUNIAN', 8, 320, $this->cursorY, bold: true);
        $this->cursorY -= 16;
        $this->text($tenant->name, 11, 50, $this->cursorY, bold: true);
        $this->text('Kamar '.$room->room_number.' ('.$room->type.')', 10, 320, $this->cursorY);
        $this->cursorY -= 14;
        $this->text((string) $tenant->email, 9, 50, $this->cursorY);
        $this->text($property->name, 9, 320, $this->cursorY);
        $this->cursorY -= 14;
        if ($tenant->phone) {
            $this->text((string) $tenant->phone, 9, 50, $this->cursorY);
        }

        $period = $this->periodLabel($invoice);
        $this->text($period, 9, 320, $this->cursorY);

        $this->cursorY -= 22;
        $this->text('Bulan tagihan: '.$invoice->billing_month->translatedFormat('F Y'), 9, 50, $this->cursorY);
        $this->text('Jatuh tempo: '.$invoice->due_date->translatedFormat('d F Y'), 9, 320, $this->cursorY);

        // Tabel rincian.
        $this->cursorY -= 34;
        $tableTop = $this->cursorY + 14;
        $this->filledRect(50, $tableTop - 18, 495, 18, 0.94);
        $this->text('KETERANGAN', 8, 58, $this->cursorY, bold: true);
        $this->text('JUMLAH', 8, 470, $this->cursorY, bold: true);

        $this->cursorY -= 26;
        $rentLabel = 'Sewa kamar '.$invoice->billing_month->translatedFormat('F Y');

        if ($invoice->is_prorated) {
            $rentLabel .= ' (prorata '.$invoice->proration_days.'/'.$invoice->billing_month->daysInMonth.' hari)';
        }

        $this->text($this->clip($rentLabel, 60), 10, 58, $this->cursorY);
        $this->text($this->money($invoice->base_amount), 10, 470, $this->cursorY);
        $this->cursorY -= 18;

        // Baris keterangan tambahan (bila ada).
        if ((float) $invoice->additional_fee > 0) {
            $this->text('Biaya tambahan', 10, 58, $this->cursorY);
            $this->text($this->money($invoice->additional_fee), 10, 470, $this->cursorY);
            $this->cursorY -= 14;

            if ($invoice->additional_note) {
                $this->text($this->clip((string) $invoice->additional_note, 70), 8, 58, $this->cursorY);
                $this->cursorY -= 14;
            }
        }

        $this->cursorY -= 4;
        $this->line($this->cursorY);
        $this->cursorY -= 22;
        $this->text('TOTAL TAGIHAN', 11, 58, $this->cursorY, bold: true);
        $this->text($this->money($invoice->total_amount), 12, 470, $this->cursorY, bold: true);
        $this->cursorY -= 18;
        $this->text('Sudah dibayar', 9, 58, $this->cursorY);
        $this->text($this->money($invoice->amount_paid), 9, 470, $this->cursorY);
        $this->cursorY -= 16;
        $this->text('Sisa tagihan', 9, 58, $this->cursorY, bold: true);
        $this->text($this->money($invoice->remainingAmount()), 9, 470, $this->cursorY, bold: true);

        // Status pembayaran Midtrans.
        if ($invoice->payment_type || $invoice->transaction_id || $invoice->settlement_time) {
            $this->cursorY -= 30;
            $this->text('INFORMASI PEMBAYARAN', 8, 50, $this->cursorY, bold: true);
            $this->cursorY -= 15;

            if ($invoice->payment_type) {
                $this->text('Metode: '.$this->clip((string) $invoice->payment_type, 40), 9, 50, $this->cursorY);
                $this->cursorY -= 14;
            }

            if ($invoice->transaction_id) {
                $this->text('ID transaksi: '.$this->clip((string) $invoice->transaction_id, 50), 9, 50, $this->cursorY);
                $this->cursorY -= 14;
            }

            if ($invoice->settlement_time) {
                $this->text('Waktu settlement: '.$invoice->settlement_time->translatedFormat('d F Y H:i'), 9, 50, $this->cursorY);
                $this->cursorY -= 14;
            }
        }

        // Riwayat pembayaran singkat.
        $payments = $invoice->payments->take(5);

        if ($payments->isNotEmpty()) {
            $this->cursorY -= 24;
            $this->text('RIWAYAT PEMBAYARAN', 8, 50, $this->cursorY, bold: true);
            $this->cursorY -= 15;

            foreach ($payments as $payment) {
                $label = $payment->isRefund() ? 'Refund' : 'Pembayaran';
                $date = ($payment->paid_at ?? $payment->created_at)?->translatedFormat('d M Y');
                $type = $payment->payment_type ? ' · '.$payment->payment_type : '';
                $this->text($this->clip("{$label} {$date}{$type}", 58), 8, 58, $this->cursorY);
                $this->text($this->money($payment->amount), 8, 470, $this->cursorY);
                $this->cursorY -= 13;

                if ($this->cursorY < 110) {
                    break;
                }
            }
        }

        // Footer.
        $this->cursorY = 90;
        $this->line($this->cursorY);
        $this->cursorY -= 16;

        if ($isPaid) {
            $this->text('Dibayar pada '.$invoice->paid_at?->translatedFormat('d F Y H:i').' WIB', 9, 50, $this->cursorY, bold: true);
        } else {
            $this->text('Mohon selesaikan pembayaran sebelum '.$invoice->due_date->translatedFormat('d F Y').'.', 9, 50, $this->cursorY);
        }

        $this->text('Dicetak '.now()->translatedFormat('d F Y H:i').' WIB', 8, 400, $this->cursorY);

        return $this->buildPdf();
    }

    private function periodLabel(Invoice $invoice): string
    {
        if ($invoice->period_start && $invoice->period_end) {
            return 'Periode: '.$invoice->period_start->translatedFormat('d M Y')
                .' - '.$invoice->period_end->translatedFormat('d M Y');
        }

        return 'Periode: '.$invoice->billing_month->translatedFormat('F Y');
    }

    private function money(mixed $amount): string
    {
        return 'Rp '.number_format((float) $amount, 0, ',', '.');
    }

    private function text(
        string $text,
        float $size,
        float $x,
        float $y,
        bool $bold = false,
        float $gray = 0.1,
    ): void {
        $font = $bold ? 'F2' : 'F1';
        $this->commands[] = sprintf(
            'BT /%s %.2F Tf %.2F %.2F Td %.3F g (%s) Tj ET',
            $font,
            $size,
            $x,
            $y,
            $gray,
            $this->escape($text),
        );
    }

    private function line(float $y, float $x1 = 50, float $x2 = 545): void
    {
        $this->commands[] = sprintf('0.80 g %.2F %.2F m %.2F %.2F l S', $x1, $y, $x2, $y);
    }

    private function filledRect(float $x, float $y, float $width, float $height, float $gray): void
    {
        $this->commands[] = sprintf('%.3F g %.2F %.2F %.2F %.2F re f', $gray, $x, $y, $width, $height);
    }

    private function clip(string $text, int $max): string
    {
        $text = trim(preg_replace('/\s+/', ' ', $text) ?? '');

        if (mb_strlen($text) <= $max) {
            return $text;
        }

        return mb_substr($text, 0, max(0, $max - 3)).'...';
    }

    private function escape(string $text): string
    {
        $encoded = @mb_convert_encoding($text, 'Windows-1252', 'UTF-8');

        if (! is_string($encoded) || $encoded === '') {
            $encoded = $text;
        }

        // Karakter di luar Windows-1252 tidak dapat dirender font standar.
        $encoded = preg_replace('/[^\x09\x0A\x0D\x20-\x7E\x80-\xFF]/', '?', $encoded) ?? $encoded;

        return str_replace(['\\', '(', ')', "\r", "\n"], ['\\\\', '\\(', '\\)', '', ' '], $encoded);
    }

    private function buildPdf(): string
    {
        $content = implode("\n", $this->commands);
        $objects = [
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            2 => '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            3 => '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 '
                .self::PAGE_WIDTH.' '.self::PAGE_HEIGHT.'] '
                .'/Resources << /Font << /F1 4 0 R /F2 5 0 R >> >> '
                .'/Contents 6 0 R >>',
            4 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
            5 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>',
            6 => '<< /Length '.strlen($content)." >>\nstream\n".$content."\nendstream",
        ];

        $pdf = "%PDF-1.4\n";
        $offsets = [];

        foreach ($objects as $number => $body) {
            $offsets[$number] = strlen($pdf);
            $pdf .= $number." 0 obj\n".$body."\nendobj\n";
        }

        $xref = strlen($pdf);
        $pdf .= 'xref'."\n".'0 '.(count($objects) + 1)."\n";
        $pdf .= "0000000000 65535 f \n";

        foreach (array_keys($objects) as $number) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$number]);
        }

        $pdf .= 'trailer'."\n".'<< /Size '.(count($objects) + 1).' /Root 1 0 R >>'."\n";
        $pdf .= 'startxref'."\n".$xref."\n%%EOF";

        return $pdf;
    }
}
