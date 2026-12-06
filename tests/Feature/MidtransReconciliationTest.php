<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Contract;
use App\Models\Invoice;
use App\Models\Room;
use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MidtransReconciliationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    private function tenant(): User
    {
        return User::where('email', 'penghuni@kost.test')->firstOrFail();
    }

    private function configureGateway(): void
    {
        config()->set('midtrans.server_key', 'test-server-key');
        config()->set('midtrans.client_key', 'test-client-key');
        config()->set('whatsapp.token', 'test-fonnte-token');
        config()->set('whatsapp.enabled', true);
    }

    private function contractFor(User $tenant): Contract
    {
        return Contract::create([
            'user_id' => $tenant->id,
            'room_id' => Room::where('room_number', 'A-01')->firstOrFail()->id,
            'start_date' => now()->subMonth(),
            'end_date' => now()->addMonths(11),
            'due_day' => 5,
            'emergency_contact' => '081234567890',
            'status' => Contract::STATUS_ACTIVE,
        ]);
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

    /**
     * @return array<string, mixed>
     */
    private function statusPayload(string $orderId, string $status, string $grossAmount = '1500000.00'): array
    {
        return [
            'status_code' => $status === 'expire' ? '407' : ($status === 'pending' ? '201' : '200'),
            'status_message' => 'Success',
            'order_id' => $orderId,
            'gross_amount' => $grossAmount,
            'transaction_status' => $status,
            'fraud_status' => 'accept',
        ];
    }

    public function test_command_marks_invoice_paid_when_webhook_was_missed(): void
    {
        $this->configureGateway();

        Http::fake([
            '*v2/ORDER-MISSED/status' => Http::response($this->statusPayload('ORDER-MISSED', 'settlement')),
            '*fonnte*' => Http::response(['status' => true]),
        ]);

        $invoice = $this->invoiceFor($this->contractFor($this->tenant()));
        $invoice->update(['midtrans_order_id' => 'ORDER-MISSED']);

        $this->artisan('midtrans:check-status')
            ->expectsOutputToContain('1 diperbarui')
            ->assertSuccessful();

        $invoice->refresh();

        $this->assertSame(Invoice::STATUS_PAID, $invoice->status);
        $this->assertNotNull($invoice->paid_at);
        $this->assertSame('ORDER-MISSED', $invoice->midtrans_order_id);
        $this->assertTrue(
            AuditLog::where('event', AuditLog::EVENT_INVOICE_PAID_MIDTRANS)
                ->where('auditable_id', $invoice->id)
                ->exists()
        );

        Http::assertSent(fn ($request) => str_contains($request->url(), '/v2/ORDER-MISSED/status')
            && $request->hasHeader('Authorization'));
        Http::assertSent(fn ($request) => str_contains($request->url(), 'fonnte')
            && str_contains((string) $request['message'], 'LUNAS'));
    }

    public function test_repeated_reconciliation_does_not_duplicate_audit_or_whatsapp(): void
    {
        $this->configureGateway();

        Http::fake([
            '*v2/ORDER-REPEAT/status' => Http::response($this->statusPayload('ORDER-REPEAT', 'settlement')),
            '*fonnte*' => Http::response(['status' => true]),
        ]);

        $invoice = $this->invoiceFor($this->contractFor($this->tenant()));
        $invoice->update(['midtrans_order_id' => 'ORDER-REPEAT']);

        $this->artisan('midtrans:check-status')->assertSuccessful();
        $this->artisan('midtrans:check-status --include-paid')->assertSuccessful();

        $this->assertSame(Invoice::STATUS_PAID, $invoice->fresh()->status);
        $this->assertSame(1, AuditLog::where('event', AuditLog::EVENT_INVOICE_PAID_MIDTRANS)->count());
        $this->assertSame(0, AuditLog::where('event', AuditLog::EVENT_INVOICE_PAYMENT_DUPLICATE)->count());

        Http::assertSentCount(3);
    }

    public function test_command_clears_expired_transaction_and_marks_invoice_overdue(): void
    {
        $this->configureGateway();

        Http::fake([
            '*v2/ORDER-EXPIRE/status' => Http::response($this->statusPayload('ORDER-EXPIRE', 'expire')),
        ]);

        $invoice = $this->invoiceFor($this->contractFor($this->tenant()), [
            'due_date' => now()->subDay()->toDateString(),
        ]);
        $invoice->update([
            'midtrans_order_id' => 'ORDER-EXPIRE',
            'midtrans_snap_token' => 'snap-expire',
        ]);

        $this->artisan('midtrans:check-status')->assertSuccessful();

        $invoice->refresh();

        $this->assertSame(Invoice::STATUS_OVERDUE, $invoice->status);
        $this->assertNull($invoice->midtrans_order_id);
        $this->assertNull($invoice->midtrans_snap_token);
        $this->assertNull($invoice->paid_at);
    }

    public function test_command_leaves_invoice_untouched_when_status_is_not_found(): void
    {
        $this->configureGateway();

        Http::fake([
            '*v2/*/status' => Http::response(['status_code' => '404', 'status_message' => 'Transaction not found'], 404),
        ]);

        $invoice = $this->invoiceFor($this->contractFor($this->tenant()));
        $invoice->update(['midtrans_order_id' => 'ORDER-NOT-FOUND']);

        $this->artisan('midtrans:check-status')
            ->expectsOutputToContain('1 gagal')
            ->assertSuccessful();

        $invoice->refresh();

        $this->assertSame(Invoice::STATUS_UNPAID, $invoice->status);
        $this->assertSame('ORDER-NOT-FOUND', $invoice->midtrans_order_id);
        $this->assertNull($invoice->paid_at);
    }

    public function test_command_does_not_mark_paid_when_gross_amount_mismatches(): void
    {
        $this->configureGateway();

        Http::fake([
            '*v2/ORDER-MISMATCH/status' => Http::response(
                $this->statusPayload('ORDER-MISMATCH', 'settlement', '999999.00')
            ),
        ]);

        $invoice = $this->invoiceFor($this->contractFor($this->tenant()));
        $invoice->update(['midtrans_order_id' => 'ORDER-MISMATCH']);

        $this->artisan('midtrans:check-status')
            ->expectsOutputToContain('nominal tidak cocok')
            ->assertSuccessful();

        $invoice->refresh();

        $this->assertSame(Invoice::STATUS_UNPAID, $invoice->status);
        $this->assertNull($invoice->paid_at);
        $this->assertFalse(AuditLog::where('event', AuditLog::EVENT_INVOICE_PAID_MIDTRANS)->exists());
    }

    public function test_dry_run_reports_status_without_changing_invoice(): void
    {
        $this->configureGateway();

        Http::fake([
            '*v2/ORDER-DRY/status' => Http::response($this->statusPayload('ORDER-DRY', 'settlement')),
        ]);

        $invoice = $this->invoiceFor($this->contractFor($this->tenant()));
        $invoice->update(['midtrans_order_id' => 'ORDER-DRY']);

        $this->artisan('midtrans:check-status --dry-run')
            ->expectsOutputToContain('(dry-run)')
            ->assertSuccessful();

        $invoice->refresh();

        $this->assertSame(Invoice::STATUS_UNPAID, $invoice->status);
        $this->assertNull($invoice->paid_at);
        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'fonnte'));
    }

    public function test_command_can_check_a_single_invoice_by_number(): void
    {
        $this->configureGateway();

        Http::fake([
            '*v2/ORDER-ONE/status' => Http::response($this->statusPayload('ORDER-ONE', 'pending')),
        ]);

        $contract = $this->contractFor($this->tenant());
        $first = $this->invoiceFor($contract);
        $first->update(['midtrans_order_id' => 'ORDER-ONE']);

        $second = $this->invoiceFor($contract, [
            'billing_month' => now()->subMonth()->startOfMonth(),
        ]);
        $second->update(['midtrans_order_id' => 'ORDER-TWO']);

        $this->artisan('midtrans:check-status', ['invoice' => $first->invoice_number])
            ->assertSuccessful();

        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => str_contains($request->url(), '/v2/ORDER-ONE/status'));
    }

    public function test_scheduler_registers_midtrans_reconciliation(): void
    {
        $events = collect(app(Schedule::class)->events());

        $this->assertTrue($events->contains(
            fn ($event) => str_contains((string) $event->command, 'midtrans:check-status --days=30')
        ));
        $this->assertTrue($events->contains(
            fn ($event) => str_contains((string) $event->command, 'midtrans:check-status --include-paid --days=30')
        ));
    }
}
