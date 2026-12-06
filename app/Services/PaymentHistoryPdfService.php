<?php

namespace App\Services;

use App\Models\Payment;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Generator PDF riwayat pembayaran penghuni tanpa dependency eksternal.
 */
class PaymentHistoryPdfService
{
    private const PAGE_WIDTH = 595;

    private const PAGE_HEIGHT = 842;

    /** @var list<string> */
    private array $commands = [];

    private float $cursorY = 0;

    /**
     * @param  Collection<int, Payment>  $payments
     */
    public function render(User $user, Collection $payments): string
    {
        $this->commands = [];

        $paid = (float) $payments->where('status', Payment::STATUS_SETTLEMENT)->sum('amount');
        $refunded = (float) $payments->where('status', Payment::STATUS_REFUND)->sum('amount');

        $this->text((string) config('app.name'), 18, 50, self::PAGE_HEIGHT - 50, bold: true);
        $this->text('Riwayat Pembayaran Penghuni', 10, 50, self::PAGE_HEIGHT - 70);
        $this->text($user->name, 12, 50, self::PAGE_HEIGHT - 88, bold: true);
        $this->text((string) $user->email, 9, 50, self::PAGE_HEIGHT - 102);

        $this->text('LAPORAN PEMBAYARAN', 18, 360, self::PAGE_HEIGHT - 55, bold: true);
        $this->text('Dicetak '.now()->translatedFormat('d F Y H:i').' WIB', 9, 360, self::PAGE_HEIGHT - 75);

        $this->line(self::PAGE_HEIGHT - 130);

        $this->cursorY = self::PAGE_HEIGHT - 160;
        $this->text('TOTAL DIBAYAR', 8, 50, $this->cursorY, bold: true);
        $this->text('TOTAL REFUND', 8, 230, $this->cursorY, bold: true);
        $this->text('SALDO BERSIH', 8, 410, $this->cursorY, bold: true);

        $this->cursorY -= 20;
        $this->text($this->money($paid), 14, 50, $this->cursorY, bold: true);
        $this->text($this->money($refunded), 14, 230, $this->cursorY, bold: true);
        $this->text($this->money(max(0, $paid - $refunded)), 14, 410, $this->cursorY, bold: true);

        $this->cursorY -= 36;
        $this->filledRect(50, $this->cursorY - 5, 495, 20, 0.94);
        $this->text('TANGGAL', 8, 58, $this->cursorY, bold: true);
        $this->text('TAGIHAN', 8, 140, $this->cursorY, bold: true);
        $this->text('METODE', 8, 260, $this->cursorY, bold: true);
        $this->text('STATUS', 8, 380, $this->cursorY, bold: true);
        $this->text('JUMLAH', 8, 475, $this->cursorY, bold: true);

        $this->cursorY -= 22;

        if ($payments->isEmpty()) {
            $this->text('Belum ada transaksi pembayaran.', 10, 58, $this->cursorY);
        }

        foreach ($payments->take(24) as $payment) {
            $date = ($payment->paid_at ?? $payment->created_at)?->translatedFormat('d M Y');
            $invoice = $payment->invoice?->invoice_number ?? '-';
            $method = $payment->payment_type ? $this->clip((string) $payment->payment_type, 18) : '-';
            $status = $payment->isRefund() ? 'Refund' : 'Settlement';

            $this->text((string) $date, 8, 58, $this->cursorY);
            $this->text($this->clip($invoice, 20), 8, 140, $this->cursorY);
            $this->text($method, 8, 260, $this->cursorY);
            $this->text($status, 8, 380, $this->cursorY);
            $this->text($this->money($payment->amount), 8, 475, $this->cursorY);

            $this->cursorY -= 16;

            if ($this->cursorY < 90) {
                break;
            }
        }

        if ($payments->count() > 24) {
            $this->text('Menampilkan 24 transaksi terbaru dari total '.$payments->count().' transaksi.', 8, 58, max(80, $this->cursorY - 6));
        }

        $this->text('Dokumen ini dihasilkan otomatis oleh Portal Penghuni.', 8, 50, 60);

        return $this->buildPdf();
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
