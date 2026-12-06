<?php

namespace Tests\Feature;

use App\Mail\InvoiceMail;
use App\Models\AuditLog;
use App\Models\Contract;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Room;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class InvoiceLifecycleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    private function admin(): User
    {
        return User::where('email', 'admin@kost.test')->firstOrFail();
    }

    private function tenant(): User
    {
        return User::where('email', 'penghuni@kost.test')->firstOrFail();
    }

    private function contractFor(User $tenant, array $overrides = []): Contract
    {
        return Contract::create(array_merge([
            'user_id' => $tenant->id,
            'room_id' => Room::where('room_number', 'A-02')->firstOrFail()->id,
            'start_date' => now()->subMonth()->startOfMonth(),
            'end_date' => now()->addMonths(6)->endOfMonth(),
            'due_day' => 5,
            'emergency_contact' => '081234567890',
            'status' => Contract::STATUS_ACTIVE,
        ], $overrides));
    }

    private function invoiceFor(Contract $contract, array $overrides = []): Invoice
    {
        return Invoice::create(array_merge([
            'contract_id' => $contract->id,
            'invoice_number' => Invoice::generateInvoiceNumber(),
            'billing_month' => now()->startOfMonth(),
            'base_amount' => 1500000,
            'additional_fee' => 0,
            'total_amount' => 1500000,
            'due_date' => now()->addDays(3),
            'status' => Invoice::STATUS_UNPAID,
        ], $overrides));
    }

    public function test_first_month_invoice_is_prorated_and_period_is_stored(): void
    {
        $start = now()->startOfMonth()->addDays(9); // tanggal 10
        $contract = $this->contractFor($this->tenant(), [
            'start_date' => $start->toDateString(),
            'end_date' => now()->addMonths(6)->endOfMonth()->toDateString(),
        ]);

        $this->artisan('invoices:generate', ['--month' => now()->format('Y-m')])
            ->assertSuccessful();

        $invoice = Invoice::where('contract_id', $contract->id)->firstOrFail();
        $daysInMonth = now()->startOfMonth()->daysInMonth;
        $expectedDays = $start->copy()->startOfDay()->diffInDays(now()->endOfMonth()->startOfDay()) + 1;

        $this->assertTrue($invoice->is_prorated);
        $this->assertSame((int) $expectedDays, $invoice->proration_days);
        $this->assertSame($start->toDateString(), $invoice->period_start->toDateString());
        $this->assertSame(now()->endOfMonth()->toDateString(), $invoice->period_end->toDateString());
        $this->assertEquals(round(1500000 * $expectedDays / $daysInMonth, 2), (float) $invoice->base_amount);
        $this->assertEquals((float) $invoice->base_amount, (float) $invoice->total_amount);
        // Jatuh tempo tidak boleh sebelum tanggal mulai sewa.
        $this->assertFalse($invoice->due_date->lt($invoice->period_start));
    }

    public function test_admin_can_record_partial_payment_then_settle_the_rest(): void
    {
        $invoice = $this->invoiceFor($this->contractFor($this->tenant()));

        $this->actingAs($this->admin())
            ->post(route('admin.invoices.payments.store', $invoice), [
                'amount' => 500000,
                'payment_type' => 'bank_transfer',
                'transaction_id' => 'TRX-PARTIAL-1',
                'paid_at' => now()->toDateString(),
                'note' => 'Transfer BCA',
            ])
            ->assertRedirect();

        $invoice->refresh();

        $this->assertSame(Invoice::STATUS_PARTIAL, $invoice->status);
        $this->assertEquals(500000, (float) $invoice->amount_paid);
        $this->assertEquals(1000000, $invoice->remainingAmount());
        $this->assertNotNull($invoice->settlement_time);
        $this->assertDatabaseHas('payments', [
            'invoice_id' => $invoice->id,
            'status' => Payment::STATUS_SETTLEMENT,
            'transaction_id' => 'TRX-PARTIAL-1',
        ]);

        // Tagihan yang sudah menerima pembayaran tidak boleh langsung dibatalkan.
        $this->actingAs($this->admin())
            ->patch(route('admin.invoices.cancel', $invoice), ['reason' => 'Salah terbit'])
            ->assertSessionHas('error');

        $this->assertSame(Invoice::STATUS_PARTIAL, $invoice->fresh()->status);

        $this->actingAs($this->admin())
            ->post(route('admin.invoices.payments.store', $invoice), [
                'amount' => 1000000,
                'payment_type' => 'cash',
            ])
            ->assertRedirect();

        $invoice->refresh();

        $this->assertSame(Invoice::STATUS_PAID, $invoice->status);
        $this->assertEquals(1500000, (float) $invoice->amount_paid);
        $this->assertNotNull($invoice->paid_at);
    }

    public function test_cancelled_and_void_invoices_are_closed_and_cannot_be_paid(): void
    {
        $contract = $this->contractFor($this->tenant());
        $cancelled = $this->invoiceFor($contract, ['invoice_number' => 'INV-CANCEL-1']);
        $void = $this->invoiceFor($contract, [
            'invoice_number' => 'INV-VOID-1',
            'billing_month' => now()->subMonth()->startOfMonth(),
        ]);

        $this->actingAs($this->admin())
            ->patch(route('admin.invoices.cancel', $cancelled), ['reason' => 'Salah input'])
            ->assertRedirect();

        $this->actingAs($this->admin())
            ->patch(route('admin.invoices.void', $void), ['reason' => 'Duplikat'])
            ->assertRedirect();

        $this->assertSame(Invoice::STATUS_CANCELLED, $cancelled->fresh()->status);
        $this->assertNotNull($cancelled->fresh()->cancelled_at);
        $this->assertSame('Salah input', $cancelled->fresh()->cancellation_reason);
        $this->assertSame(Invoice::STATUS_VOID, $void->fresh()->status);
        $this->assertNotNull($void->fresh()->voided_at);

        $this->actingAs($this->tenant())
            ->post(route('tenant.invoices.pay', $cancelled))
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->actingAs($this->admin())
            ->get(route('admin.invoices.edit', $cancelled))
            ->assertRedirect();
    }

    public function test_midtrans_settlement_stores_payment_type_transaction_and_settlement_time(): void
    {
        config()->set('midtrans.server_key', 'test-server-key');
        config()->set('midtrans.client_key', 'test-client-key');
        Http::fake();

        $invoice = $this->invoiceFor($this->contractFor($this->tenant()));
        $invoice->update(['midtrans_order_id' => 'ORDER-META-1']);

        $payload = [
            'order_id' => 'ORDER-META-1',
            'status_code' => '200',
            'gross_amount' => '1500000.00',
            'transaction_status' => 'settlement',
            'fraud_status' => 'accept',
            'transaction_id' => 'MIDTRANS-TRX-9',
            'payment_type' => 'qris',
            'settlement_time' => '2026-12-06T10:00:00+07:00',
        ];
        $payload['signature_key'] = hash(
            'sha512',
            $payload['order_id'].$payload['status_code'].$payload['gross_amount'].'test-server-key'
        );

        $this->postJson(route('midtrans.webhook'), $payload)
            ->assertOk()
            ->assertJson(['invoice_status' => Invoice::STATUS_PAID]);

        $invoice->refresh();

        $this->assertSame('qris', $invoice->payment_type);
        $this->assertSame('MIDTRANS-TRX-9', $invoice->transaction_id);
        $this->assertNotNull($invoice->settlement_time);
        $this->assertDatabaseHas('payments', [
            'invoice_id' => $invoice->id,
            'status' => Payment::STATUS_SETTLEMENT,
            'transaction_id' => 'MIDTRANS-TRX-9',
            'payment_type' => 'qris',
        ]);
    }

    public function test_payment_check_button_reconciles_invoice_from_midtrans(): void
    {
        config()->set('midtrans.server_key', 'test-server-key');
        config()->set('midtrans.client_key', 'test-client-key');

        Http::fake([
            '*v2/ORDER-CHECK-1/status' => Http::response([
                'order_id' => 'ORDER-CHECK-1',
                'status_code' => '200',
                'gross_amount' => '1500000.00',
                'transaction_status' => 'settlement',
                'fraud_status' => 'accept',
                'transaction_id' => 'TRX-CHECK-1',
                'payment_type' => 'bank_transfer',
            ]),
        ]);

        $invoice = $this->invoiceFor($this->contractFor($this->tenant()));
        $invoice->update(['midtrans_order_id' => 'ORDER-CHECK-1']);

        $this->actingAs($this->admin())
            ->patch(route('admin.invoices.check-payment', $invoice))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame(Invoice::STATUS_PAID, $invoice->fresh()->status);
        $this->assertSame('bank_transfer', $invoice->fresh()->payment_type);
    }

    public function test_admin_can_download_pdf_and_email_the_invoice(): void
    {
        Mail::fake();

        $invoice = $this->invoiceFor($this->contractFor($this->tenant()));

        $pdf = $this->actingAs($this->admin())
            ->get(route('admin.invoices.pdf', $invoice))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');

        $this->assertStringStartsWith('%PDF-1.4', $pdf->getContent());
        $this->assertStringContainsString('%%EOF', $pdf->getContent());

        // Pastikan view email dan lampiran PDF benar-benar dapat dirender.
        $mailable = new InvoiceMail($invoice->fresh());
        $this->assertStringContainsString($invoice->invoice_number, $mailable->render());
        $this->assertCount(1, $mailable->attachments());

        $this->actingAs($this->admin())
            ->post(route('admin.invoices.email', $invoice))
            ->assertRedirect()
            ->assertSessionHas('success');

        Mail::assertSent(InvoiceMail::class, function (InvoiceMail $mail) {
            return $mail->hasTo('penghuni@kost.test');
        });

        $this->assertTrue(
            AuditLog::where('event', AuditLog::EVENT_INVOICE_EMAIL_SENT)
                ->where('auditable_id', $invoice->id)
                ->exists()
        );
    }

    public function test_contract_rent_change_is_stored_and_added_to_price_history(): void
    {
        $contract = $this->contractFor($this->tenant());
        $oldRent = (float) $contract->monthly_rent;

        $this->actingAs($this->admin())
            ->put(route('admin.contracts.update', $contract), [
                'start_date' => $contract->start_date->toDateString(),
                'end_date' => $contract->end_date->toDateString(),
                'due_day' => $contract->due_day,
                'monthly_rent' => 1750000,
                'price_change_reason' => 'Penyesuaian tahunan',
                'effective_date' => now()->toDateString(),
                'emergency_contact' => $contract->emergency_contact,
            ])
            ->assertRedirect(route('admin.contracts.index'));

        $contract->refresh();

        $this->assertEquals(1750000, (float) $contract->monthly_rent);
        $this->assertEquals(1750000, (float) $contract->rent_amount);
        $this->assertDatabaseHas('contract_price_histories', [
            'contract_id' => $contract->id,
            'old_rent' => $oldRent,
            'new_rent' => 1750000,
            'reason' => 'Penyesuaian tahunan',
            'changed_by' => $this->admin()->id,
        ]);
    }
}
