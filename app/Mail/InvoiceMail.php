<?php

namespace App\Mail;

use App\Models\Invoice;
use App\Services\InvoicePdfService;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class InvoiceMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public readonly Invoice $invoice) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Tagihan '.$this->invoice->invoice_number.' - '
                .$this->invoice->billing_month->translatedFormat('F Y'),
        );
    }

    public function content(): Content
    {
        $this->invoice->loadMissing('contract.user', 'contract.room.property');

        return new Content(
            view: 'mail.invoice',
            with: ['invoice' => $this->invoice],
        );
    }

    /**
     * @return array<int, Attachment>
     */
    public function attachments(): array
    {
        $pdf = app(InvoicePdfService::class)->render($this->invoice);

        return [
            Attachment::fromData(
                fn () => $pdf,
                'invoice-'.$this->invoice->invoice_number.'.pdf',
            )->withMime('application/pdf'),
        ];
    }
}
