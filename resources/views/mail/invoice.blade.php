<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Tagihan {{ $invoice->invoice_number }}</title>
</head>
<body style="margin:0;padding:24px;background:#f1f5f9;font-family:Arial,Helvetica,sans-serif;color:#0f172a;">
    <div style="max-width:600px;margin:0 auto;background:#ffffff;border:1px solid #e2e8f0;border-radius:14px;overflow:hidden;">
        <div style="padding:24px 28px;border-bottom:1px solid #e2e8f0;">
            <p style="margin:0;font-size:11px;letter-spacing:.12em;text-transform:uppercase;color:#254EDB;font-weight:700;">
                {{ config('app.name') }}
            </p>
            <h1 style="margin:8px 0 0;font-size:22px;line-height:1.3;">
                {{ $invoice->contract->room->property->name }}
            </h1>
            <p style="margin:4px 0 0;font-size:12px;color:#64748b;">
                {{ $invoice->contract->room->property->address }}
            </p>
        </div>

        <div style="padding:24px 28px;">
            <p style="margin:0;font-size:14px;">Halo <strong>{{ $invoice->contract->user->name }}</strong>,</p>
            <p style="margin:10px 0 0;font-size:13px;line-height:1.6;color:#334155;">
                Berikut kami kirimkan tagihan sewa kamar {{ $invoice->contract->room->room_number }}
                untuk periode <strong>{{ $invoice->billing_month->translatedFormat('F Y') }}</strong>.
                Invoice dalam format PDF terlampir pada email ini.
            </p>

            <table style="width:100%;margin-top:20px;border-collapse:collapse;font-size:13px;">
                <tr>
                    <td style="padding:7px 0;color:#64748b;">Nomor tagihan</td>
                    <td style="padding:7px 0;text-align:right;font-weight:700;">{{ $invoice->invoice_number }}</td>
                </tr>
                <tr>
                    <td style="padding:7px 0;color:#64748b;">Jatuh tempo</td>
                    <td style="padding:7px 0;text-align:right;font-weight:700;">{{ $invoice->due_date->translatedFormat('d F Y') }}</td>
                </tr>
                <tr>
                    <td style="padding:7px 0;color:#64748b;">Status</td>
                    <td style="padding:7px 0;text-align:right;font-weight:700;">{{ $invoice->statusLabel() }}</td>
                </tr>
                <tr>
                    <td style="padding:12px 0 0;border-top:1px solid #e2e8f0;font-weight:700;">Total tagihan</td>
                    <td style="padding:12px 0 0;border-top:1px solid #e2e8f0;text-align:right;font-size:18px;font-weight:700;">
                        {{ rupiah($invoice->total_amount) }}
                    </td>
                </tr>
                @if ((float) $invoice->amount_paid > 0)
                    <tr>
                        <td style="padding:7px 0;color:#64748b;">Sudah dibayar</td>
                        <td style="padding:7px 0;text-align:right;font-weight:700;">{{ rupiah($invoice->amount_paid) }}</td>
                    </tr>
                    <tr>
                        <td style="padding:7px 0;color:#64748b;font-weight:700;">Sisa tagihan</td>
                        <td style="padding:7px 0;text-align:right;font-weight:700;">{{ rupiah($invoice->remainingAmount()) }}</td>
                    </tr>
                @endif
            </table>

            <p style="margin:22px 0 0;font-size:13px;line-height:1.6;color:#334155;">
                Silakan masuk ke portal penghuni untuk melihat rincian dan melakukan pembayaran.
            </p>

            <p style="margin:22px 0 0;">
                <a href="{{ route('tenant.invoices.index') }}"
                   style="display:inline-block;padding:11px 18px;border-radius:10px;background:#254EDB;color:#ffffff;text-decoration:none;font-size:13px;font-weight:700;">
                    Buka Portal Tagihan
                </a>
            </p>
        </div>

        <div style="padding:18px 28px;border-top:1px solid #e2e8f0;background:#f8fafc;font-size:11px;color:#64748b;">
            Email ini dikirim otomatis oleh {{ config('app.name') }}. Invoice PDF terlampir untuk arsip Anda.
        </div>
    </div>
</body>
</html>
