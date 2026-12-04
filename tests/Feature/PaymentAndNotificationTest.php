<?php

namespace Tests\Feature;

use App\Models\Contract;
use App\Models\Invoice;
use App\Models\Room;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PaymentAndNotificationTest extends TestCase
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

    private function admin(): User
    {
        return User::where('email', 'admin@kost.test')->firstOrFail();
    }

    private function configureGateway(): void
    {
        config()->set('midtrans.server_key', 'test-server-key');
        config()->set('midtrans.client_key', 'test-client-key');
        config()->set('whatsapp.token', 'test-fonnte-token');
        config()->set('whatsapp.enabled', true);
    }

    private function contractFor(User $tenant, string $roomNumber = 'A-01'): Contract
    {
        return Contract::create([
            'user_id' => $tenant->id,
            'room_id' => $tenant->contracts()->count()
                ? $tenant->contracts()->first()->room_id
                : Room::where('room_number', $roomNumber)->firstOrFail()->id,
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

    private function midtransPayload(Invoice $invoice, string $status, array $overrides = []): array
    {
        $grossAmount = (string) (int) $invoice->total_amount;
        $orderId = (string) $invoice->midtrans_order_id;
        $statusCode = $overrides['status_code'] ?? '200';

        $payload = array_merge([
            'order_id' => $orderId,
            'status_code' => $statusCode,
            'gross_amount' => $grossAmount,
            'transaction_status' => $status,
            'fraud_status' => 'accept',
        ], $overrides);

        $payload['signature_key'] = hash('sha512', $payload['order_id'].$payload['status_code'].$payload['gross_amount'].'test-server-key');

        return $payload;
    }

    public function test_tenant_can_open_midtrans_snap_payment_page(): void
    {
        $this->configureGateway();

        Http::fake([
            '*snap/v1/transactions' => Http::response(['token' => 'snap-test-token'], 200),
        ]);

        $invoice = $this->invoiceFor($this->contractFor($this->tenant()));

        $this->actingAs($this->tenant())
            ->post(route('tenant.invoices.pay', $invoice))
            ->assertOk()
            ->assertSee('snap-test-token')
            ->assertSee('snap.js');

        $this->assertSame('snap-test-token', $invoice->fresh()->midtrans_snap_token);
        $this->assertNotNull($invoice->fresh()->midtrans_order_id);

        Http::assertSent(fn ($request) => str_contains($request->url(), 'snap/v1/transactions')
            && $request['transaction_details']['gross_amount'] === 1500000);
    }

    public function test_editing_invoice_amount_resets_stale_midtrans_transaction(): void
    {
        $invoice = $this->invoiceFor($this->contractFor($this->tenant()));
        $invoice->update([
            'midtrans_order_id' => 'ORDER-STALE',
            'midtrans_snap_token' => 'snap-stale',
        ]);

        $this->actingAs($this->admin())
            ->put(route('admin.invoices.update', $invoice), [
                'additional_fee' => 250000,
                'additional_note' => 'Listrik',
            ])
            ->assertRedirect();

        $invoice->refresh();

        $this->assertEquals(1500000 + 250000, $invoice->total_amount);
        $this->assertNull($invoice->midtrans_order_id);
        $this->assertNull($invoice->midtrans_snap_token);
    }

    public function test_editing_invoice_note_without_amount_change_keeps_midtrans_transaction(): void
    {
        $invoice = $this->invoiceFor($this->contractFor($this->tenant()), [
            'additional_fee' => 100000,
            'total_amount' => 1600000,
        ]);
        $invoice->update([
            'midtrans_order_id' => 'ORDER-KEEP',
            'midtrans_snap_token' => 'snap-keep',
        ]);

        $this->actingAs($this->admin())
            ->put(route('admin.invoices.update', $invoice), [
                'additional_fee' => 100000,
                'additional_note' => 'Keterangan baru',
            ])
            ->assertRedirect();

        $invoice->refresh();

        $this->assertSame('ORDER-KEEP', $invoice->midtrans_order_id);
        $this->assertSame('snap-keep', $invoice->midtrans_snap_token);
    }

    public function test_tenant_cannot_pay_invoice_of_another_tenant(): void
    {
        $this->configureGateway();

        Http::fake([
            '*snap/v1/transactions' => Http::response(['token' => 'snap-test-token'], 200),
        ]);

        $other = User::create([
            'name' => 'Penghuni Lain',
            'email' => 'lain@kost.test',
            'password' => 'password',
            'role' => User::ROLE_TENANT,
            'phone' => '081200000000',
        ]);

        $invoice = $this->invoiceFor($this->contractFor($other, 'A-02'));

        $this->actingAs($this->tenant())
            ->post(route('tenant.invoices.pay', $invoice))
            ->assertNotFound();

        Http::assertNothingSent();
    }

    public function test_webhook_settlement_marks_invoice_paid_and_sends_whatsapp_once(): void
    {
        $this->configureGateway();

        Http::fake([
            '*fonnte*' => Http::response(['status' => true], 200),
        ]);

        $invoice = $this->invoiceFor($this->contractFor($this->tenant()));
        $invoice->update(['midtrans_order_id' => 'ORDER-SETTLEMENT']);

        $payload = $this->midtransPayload($invoice, 'settlement');

        $this->postJson(route('midtrans.webhook'), $payload)
            ->assertOk()
            ->assertJson(['invoice_status' => Invoice::STATUS_PAID]);

        $this->assertSame(Invoice::STATUS_PAID, $invoice->fresh()->status);
        $this->assertNotNull($invoice->fresh()->paid_at);
        Http::assertSent(fn ($request) => str_contains($request['message'], 'LUNAS'));

        $this->postJson(route('midtrans.webhook'), $payload)->assertOk();
        Http::assertSentCount(1);
    }

    public function test_webhook_rejects_invalid_signature(): void
    {
        $this->configureGateway();

        Http::fake();

        $invoice = $this->invoiceFor($this->contractFor($this->tenant()));
        $invoice->update(['midtrans_order_id' => 'ORDER-INVALID']);

        $this->postJson(route('midtrans.webhook'), [
            'order_id' => 'ORDER-INVALID',
            'status_code' => '200',
            'gross_amount' => '1500000',
            'signature_key' => str_repeat('0', 128),
            'transaction_status' => 'settlement',
        ])->assertUnauthorized();

        $this->assertSame(Invoice::STATUS_UNPAID, $invoice->fresh()->status);
        Http::assertNothingSent();
    }

    public function test_webhook_rejects_gross_amount_mismatch(): void
    {
        $this->configureGateway();

        Http::fake();

        $invoice = $this->invoiceFor($this->contractFor($this->tenant()));
        $invoice->update(['midtrans_order_id' => 'ORDER-MISMATCH']);

        $payload = $this->midtransPayload($invoice, 'settlement', ['gross_amount' => '999999']);

        $this->postJson(route('midtrans.webhook'), $payload)->assertBadRequest();

        $this->assertSame(Invoice::STATUS_UNPAID, $invoice->fresh()->status);
        Http::assertNothingSent();
    }

    public function test_webhook_expire_resets_invoice_for_retry(): void
    {
        $this->configureGateway();
        Http::fake();

        $invoice = $this->invoiceFor($this->contractFor($this->tenant()), [
            'due_date' => now()->addDays(5)->toDateString(),
        ]);
        $invoice->update(['midtrans_order_id' => 'ORDER-EXPIRE', 'midtrans_snap_token' => 'snap-expire']);

        $payload = $this->midtransPayload($invoice, 'expire', ['status_code' => '407']);

        $this->postJson(route('midtrans.webhook'), $payload)
            ->assertOk()
            ->assertJson(['invoice_status' => Invoice::STATUS_UNPAID]);

        $invoice->refresh();
        $this->assertSame(Invoice::STATUS_UNPAID, $invoice->status);
        $this->assertNull($invoice->midtrans_order_id);
        $this->assertNull($invoice->midtrans_snap_token);
        $this->assertNull($invoice->paid_at);
    }

    public function test_webhook_expire_after_due_date_marks_overdue_and_clears_stale_token(): void
    {
        $this->configureGateway();
        Http::fake();

        $invoice = $this->invoiceFor($this->contractFor($this->tenant()), [
            'due_date' => now()->subDay()->toDateString(),
            'status' => Invoice::STATUS_UNPAID,
        ]);
        $invoice->update(['midtrans_order_id' => 'ORDER-EXPIRE-OVERDUE', 'midtrans_snap_token' => 'snap-old']);

        $payload = $this->midtransPayload($invoice, 'expire', ['status_code' => '407']);

        $this->postJson(route('midtrans.webhook'), $payload)
            ->assertOk()
            ->assertJson(['invoice_status' => Invoice::STATUS_OVERDUE]);

        $invoice->refresh();
        $this->assertSame(Invoice::STATUS_OVERDUE, $invoice->status);
        $this->assertNull($invoice->midtrans_order_id);
        $this->assertNull($invoice->midtrans_snap_token);
    }

    public function test_webhook_cancel_and_deny_reset_invoice_for_retry(): void
    {
        $this->configureGateway();
        Http::fake();

        foreach (['cancel' => '200', 'deny' => '202'] as $status => $code) {
            $invoice = $this->invoiceFor($this->contractFor($this->tenant()));
            $orderId = 'ORDER-'.strtoupper($status);
            $invoice->update(['midtrans_order_id' => $orderId, 'midtrans_snap_token' => 'snap-'.$status]);

            $payload = $this->midtransPayload($invoice, $status, ['status_code' => $code]);

            $this->postJson(route('midtrans.webhook'), $payload)
                ->assertOk()
                ->assertJson(['invoice_status' => Invoice::STATUS_UNPAID]);

            $invoice->refresh();
            $this->assertSame(Invoice::STATUS_UNPAID, $invoice->status);
            $this->assertNull($invoice->midtrans_order_id);
            $this->assertNull($invoice->midtrans_snap_token);
        }
    }

    public function test_webhook_refund_and_chargeback_reset_paid_invoice(): void
    {
        $this->configureGateway();

        Http::fake([
            '*fonnte*' => Http::response(['status' => true], 200),
        ]);

        foreach (['refund', 'partial_refund', 'chargeback', 'partial_chargeback'] as $status) {
            $invoice = $this->invoiceFor($this->contractFor($this->tenant()), [
                'status' => Invoice::STATUS_PAID,
                'paid_at' => now(),
            ]);
            $invoice->update([
                'midtrans_order_id' => 'ORDER-'.strtoupper($status),
                'midtrans_snap_token' => 'snap-'.$status,
            ]);

            $payload = $this->midtransPayload($invoice, $status, [
                'refund_amount' => '500000',
                'status_code' => '200',
            ]);

            $this->postJson(route('midtrans.webhook'), $payload)
                ->assertOk()
                ->assertJson(['invoice_status' => Invoice::STATUS_UNPAID]);

            $invoice->refresh();
            $this->assertSame(Invoice::STATUS_UNPAID, $invoice->status);
            $this->assertNull($invoice->paid_at);
            $this->assertNull($invoice->midtrans_order_id);
            $this->assertNull($invoice->midtrans_snap_token);
        }
    }

    public function test_webhook_refund_after_due_date_marks_invoice_overdue(): void
    {
        $this->configureGateway();
        Http::fake();

        $invoice = $this->invoiceFor($this->contractFor($this->tenant()), [
            'due_date' => now()->subDay()->toDateString(),
            'status' => Invoice::STATUS_PAID,
            'paid_at' => now(),
        ]);
        $invoice->update(['midtrans_order_id' => 'ORDER-REFUND-OVERDUE']);

        $payload = $this->midtransPayload($invoice, 'refund');

        $this->postJson(route('midtrans.webhook'), $payload)
            ->assertOk()
            ->assertJson(['invoice_status' => Invoice::STATUS_OVERDUE]);

        $invoice->refresh();
        $this->assertSame(Invoice::STATUS_OVERDUE, $invoice->status);
        $this->assertNull($invoice->paid_at);
    }

    public function test_webhook_refund_ignored_for_unpaid_invoice(): void
    {
        $this->configureGateway();
        Http::fake();

        $invoice = $this->invoiceFor($this->contractFor($this->tenant()), [
            'due_date' => now()->addDays(5)->toDateString(),
        ]);
        $invoice->update([
            'midtrans_order_id' => 'ORDER-REFUND-UNPAID',
            'midtrans_snap_token' => 'snap-unpaid',
        ]);

        $payload = $this->midtransPayload($invoice, 'refund');

        $this->postJson(route('midtrans.webhook'), $payload)
            ->assertOk()
            ->assertJson(['invoice_status' => Invoice::STATUS_UNPAID]);

        $invoice->refresh();
        $this->assertSame(Invoice::STATUS_UNPAID, $invoice->status);
        $this->assertSame('ORDER-REFUND-UNPAID', $invoice->midtrans_order_id);
        $this->assertSame('snap-unpaid', $invoice->midtrans_snap_token);
    }

    public function test_webhook_pending_does_not_change_invoice(): void
    {
        $this->configureGateway();
        Http::fake();

        $invoice = $this->invoiceFor($this->contractFor($this->tenant()));
        $invoice->update(['midtrans_order_id' => 'ORDER-PENDING', 'midtrans_snap_token' => 'snap-pending']);

        $payload = $this->midtransPayload($invoice, 'pending', ['status_code' => '201']);

        $this->postJson(route('midtrans.webhook'), $payload)
            ->assertOk()
            ->assertJson(['invoice_status' => Invoice::STATUS_UNPAID]);

        $invoice->refresh();
        $this->assertSame(Invoice::STATUS_UNPAID, $invoice->status);
        $this->assertSame('ORDER-PENDING', $invoice->midtrans_order_id);
        $this->assertSame('snap-pending', $invoice->midtrans_snap_token);
    }

    public function test_webhook_failed_status_does_not_override_paid_invoice(): void
    {
        $this->configureGateway();
        Http::fake();

        $invoice = $this->invoiceFor($this->contractFor($this->tenant()), [
            'status' => Invoice::STATUS_PAID,
            'paid_at' => now(),
        ]);
        $invoice->update(['midtrans_order_id' => 'ORDER-PAID-EXPIRE']);

        $payload = $this->midtransPayload($invoice, 'expire', ['status_code' => '407']);

        $this->postJson(route('midtrans.webhook'), $payload)
            ->assertOk()
            ->assertJson(['invoice_status' => Invoice::STATUS_PAID]);

        $invoice->refresh();
        $this->assertSame(Invoice::STATUS_PAID, $invoice->status);
        $this->assertNotNull($invoice->paid_at);
    }

    public function test_new_invoice_sends_whatsapp_notification(): void
    {
        $this->configureGateway();

        Http::fake([
            '*fonnte*' => Http::response(['status' => true], 200),
        ]);

        $this->contractFor($this->tenant());

        $this->actingAs($this->admin())
            ->post(route('admin.invoices.generate'), ['month' => now()->format('Y-m')])
            ->assertRedirect();

        Http::assertSent(fn ($request) => str_contains($request['message'], 'tagihan baru'));
    }

    public function test_reminder_command_sends_whatsapp_for_invoices_due_in_three_days(): void
    {
        $this->configureGateway();

        Http::fake([
            '*fonnte*' => Http::response(['status' => true], 200),
        ]);

        $this->invoiceFor($this->contractFor($this->tenant()), [
            'due_date' => now()->addDays(3),
        ]);

        $this->artisan('invoices:remind')
            ->expectsOutputToContain('1 tagihan ditemukan')
            ->assertSuccessful();

        Http::assertSent(fn ($request) => str_contains(strtolower($request['message']), 'pengingat'));
    }

    public function test_paid_invoice_cannot_open_payment_page(): void
    {
        $this->configureGateway();

        Http::fake();

        $invoice = $this->invoiceFor($this->contractFor($this->tenant()), [
            'status' => Invoice::STATUS_PAID,
            'paid_at' => now(),
        ]);

        $this->actingAs($this->tenant())
            ->post(route('tenant.invoices.pay', $invoice))
            ->assertRedirect();

        Http::assertNothingSent();
    }

    public function test_webhook_is_rate_limited(): void
    {
        $this->configureGateway();

        $client = $this->withServerVariables(['REMOTE_ADDR' => '10.20.30.40']);

        for ($i = 0; $i < 60; $i++) {
            $client->postJson(route('midtrans.webhook'), [])->assertStatus(401);
        }

        $client->postJson(route('midtrans.webhook'), [])->assertStatus(429);
    }
}
