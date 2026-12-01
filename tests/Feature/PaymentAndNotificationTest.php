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

        $grossAmount = (string) (int) $invoice->total_amount;
        $payload = [
            'order_id' => 'ORDER-SETTLEMENT',
            'status_code' => '200',
            'gross_amount' => $grossAmount,
            'signature_key' => hash('sha512', 'ORDER-SETTLEMENT200'.$grossAmount.'test-server-key'),
            'transaction_status' => 'settlement',
            'fraud_status' => 'accept',
        ];

        $this->postJson(route('midtrans.webhook'), $payload)
            ->assertOk()
            ->assertJson(['invoice_status' => Invoice::STATUS_PAID]);

        $this->assertSame(Invoice::STATUS_PAID, $invoice->fresh()->status);
        $this->assertNotNull($invoice->fresh()->paid_at);
        Http::assertSent(fn ($request) => str_contains($request['message'], 'LUNAS'));

        // Duplicate notification must not send another WhatsApp message.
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

        $grossAmount = '999999';
        $this->postJson(route('midtrans.webhook'), [
            'order_id' => 'ORDER-MISMATCH',
            'status_code' => '200',
            'gross_amount' => $grossAmount,
            'signature_key' => hash('sha512', 'ORDER-MISMATCH200'.$grossAmount.'test-server-key'),
            'transaction_status' => 'settlement',
        ])->assertBadRequest();

        $this->assertSame(Invoice::STATUS_UNPAID, $invoice->fresh()->status);
        Http::assertNothingSent();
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
}
