<?php

namespace App\Services;

use App\Models\Contract;

/**
 * Generator PDF kontrak sewa tanpa dependency eksternal.
 */
class ContractPdfService
{
    private const PAGE_WIDTH = 595;

    private const PAGE_HEIGHT = 842;

    /** @var list<string> */
    private array $commands = [];

    private float $cursorY = 0;

    public function render(Contract $contract): string
    {
        $contract->loadMissing('user', 'room.property');
        $this->commands = [];

        $tenant = $contract->user;
        $room = $contract->room;
        $property = $room->property;

        $this->text((string) config('app.name'), 18, 50, self::PAGE_HEIGHT - 50, bold: true);
        $this->text($property->name, 11, 50, self::PAGE_HEIGHT - 70, bold: true);
        $this->text($this->clip((string) $property->address, 75), 9, 50, self::PAGE_HEIGHT - 84);

        $this->text('KONTRAK SEWA', 22, 390, self::PAGE_HEIGHT - 55, bold: true);
        $this->text('No. KTR-'.str_pad((string) $contract->id, 5, '0', STR_PAD_LEFT), 10, 390, self::PAGE_HEIGHT - 75);
        $this->text('Status: '.$contract->status, 9, 390, self::PAGE_HEIGHT - 90);

        $this->line(self::PAGE_HEIGHT - 120);

        $this->cursorY = self::PAGE_HEIGHT - 145;
        $this->text('PENYEWA', 8, 50, $this->cursorY, bold: true);
        $this->text('UNIT YANG DISEWA', 8, 320, $this->cursorY, bold: true);

        $this->cursorY -= 18;
        $this->text($tenant->name, 11, 50, $this->cursorY, bold: true);
        $this->text($property->name, 10, 320, $this->cursorY, bold: true);

        $this->cursorY -= 15;
        $this->text((string) $tenant->email, 9, 50, $this->cursorY);
        $this->text('Kamar '.$room->room_number.' ('.$room->type.')', 9, 320, $this->cursorY);

        $this->cursorY -= 15;
        $this->text($tenant->phone ? 'Telepon: '.$tenant->phone : 'Telepon: -', 9, 50, $this->cursorY);
        $this->text('Sewa: '.$this->money($contract->rent()).' / bulan', 9, 320, $this->cursorY);

        $this->cursorY -= 15;
        $this->text('Kontak darurat: '.$this->clip((string) $contract->emergency_contact, 40), 9, 50, $this->cursorY);
        $this->text('Jatuh tempo: tanggal '.$contract->due_day, 9, 320, $this->cursorY);

        $this->cursorY -= 30;
        $this->text('PERIODE SEWA', 8, 50, $this->cursorY, bold: true);
        $this->cursorY -= 17;
        $this->text(
            $contract->start_date->translatedFormat('d F Y').'  s/d  '.$contract->end_date->translatedFormat('d F Y'),
            11,
            50,
            $this->cursorY,
            bold: true,
        );

        $this->cursorY -= 34;
        $this->line($this->cursorY);
        $this->cursorY -= 24;
        $this->text('KETENTUAN', 9, 50, $this->cursorY, bold: true);

        $terms = [
            '1. Penyewa wajib membayar sewa sebesar '.$this->money($contract->rent()).' setiap bulan, paling lambat tanggal '.$contract->due_day.'.',
            '2. Masa sewa berlaku dari '.$contract->start_date->translatedFormat('d F Y').' sampai '.$contract->end_date->translatedFormat('d F Y').'.',
            '3. Perpanjangan sewa atau perpindahan kamar diajukan melalui Portal Penghuni dan wajib disetujui pengelola.',
            '4. Penyewa wajib menjaga kebersihan, keamanan, dan fasilitas kamar selama masa sewa berlangsung.',
            '5. Kerusakan yang disebabkan kelalaian penyewa menjadi tanggung jawab penyewa.',
        ];

        foreach ($terms as $term) {
            $this->cursorY -= 18;
            $this->text($this->clip($term, 100), 9, 50, $this->cursorY);
        }

        $this->cursorY -= 45;
        $this->text('Dokumen ini dibuat secara elektronik dan sah tanpa tanda tangan basah.', 8, 50, $this->cursorY);

        $this->cursorY = 175;
        $this->line($this->cursorY, 50, 250);
        $this->line($this->cursorY, 345, 545);
        $this->cursorY -= 16;
        $this->text('Pengelola / Pemilik', 9, 50, $this->cursorY, bold: true);
        $this->text('Penyewa', 9, 345, $this->cursorY, bold: true);

        $this->text('Dicetak '.now()->translatedFormat('d F Y H:i').' WIB', 8, 50, 70);
        $this->text('KTR-'.str_pad((string) $contract->id, 5, '0', STR_PAD_LEFT), 8, 470, 70);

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
