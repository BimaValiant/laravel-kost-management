<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Contract;
use App\Models\Invoice;
use App\Models\Room;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AuditLogTest extends TestCase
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
            'room_id' => Room::where('status', Room::STATUS_AVAILABLE)->firstOrFail()->id,
            'start_date' => now()->subMonth(),
            'end_date' => now()->addMonths(2),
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
        $payload = array_merge([
            'order_id' => (string) $invoice->midtrans_order_id,
            'status_code' => '200',
            'gross_amount' => (string) (int) $invoice->total_amount,
            'transaction_status' => $status,
            'fraud_status' => 'accept',
        ], $overrides);

        $payload['signature_key'] = hash(
            'sha512',
            $payload['order_id'].$payload['status_code'].$payload['gross_amount'].'test-server-key',
        );

        return $payload;
    }

    public function test_admin_marking_invoice_paid_records_actor_and_history(): void
    {
        $admin = $this->admin();
        $invoice = $this->invoiceFor($this->contractFor($this->tenant()));

        $this->actingAs($admin)
            ->patch(route('admin.invoices.pay', $invoice))
            ->assertRedirect();

        $log = AuditLog::where('event', AuditLog::EVENT_INVOICE_PAID_MANUAL)->firstOrFail();

        $this->assertSame($admin->id, $log->user_id);
        $this->assertTrue($log->auditable->is($invoice));
        $this->assertSame(Invoice::STATUS_UNPAID, $log->old_values['status']);
        $this->assertSame(Invoice::STATUS_PAID, $log->new_values['status']);
        $this->assertNotNull($log->new_values['paid_at']);
        $this->assertStringContainsString($invoice->invoice_number, $log->description);

        $this->actingAs($admin)
            ->get(route('admin.invoices.history', $invoice))
            ->assertOk()
            ->assertSee($invoice->invoice_number)
            ->assertSee($log->description);
    }

    public function test_midtrans_settlement_is_logged_without_actor_and_is_idempotent(): void
    {
        $this->configureGateway();
        Http::fake(['*fonnte*' => Http::response(['status' => true], 200)]);

        $invoice = $this->invoiceFor($this->contractFor($this->tenant()));
        $invoice->update(['midtrans_order_id' => 'ORDER-AUDIT']);

        $payload = $this->midtransPayload($invoice, 'settlement');

        $this->postJson(route('midtrans.webhook'), $payload)->assertOk();

        $log = AuditLog::where('event', AuditLog::EVENT_INVOICE_PAID_MIDTRANS)->firstOrFail();

        $this->assertNull($log->user_id);
        $this->assertTrue($log->auditable->is($invoice));
        $this->assertSame(Invoice::STATUS_UNPAID, $log->old_values['status']);
        $this->assertSame(Invoice::STATUS_PAID, $log->new_values['status']);
        $this->assertSame('ORDER-AUDIT', $log->new_values['order_id']);

        $this->postJson(route('midtrans.webhook'), $payload)->assertOk();

        $this->assertSame(1, AuditLog::where('event', AuditLog::EVENT_INVOICE_PAID_MIDTRANS)->count());
        $this->assertSame(1, AuditLog::where('event', AuditLog::EVENT_INVOICE_PAYMENT_DUPLICATE)->count());
    }

    public function test_admin_contract_changes_are_logged(): void
    {
        $admin = $this->admin();
        $tenant = User::factory()->create(['role' => User::ROLE_TENANT]);
        $room = Room::where('status', Room::STATUS_AVAILABLE)->firstOrFail();
        $contract = Contract::create([
            'user_id' => $tenant->id,
            'room_id' => $room->id,
            'start_date' => now()->subMonth(),
            'end_date' => now()->addMonth(),
            'due_day' => 5,
            'emergency_contact' => '081234567890',
            'status' => Contract::STATUS_ACTIVE,
        ]);
        $room->update(['status' => Room::STATUS_OCCUPIED]);

        $this->actingAs($admin)
            ->put(route('admin.contracts.update', $contract), [
                'start_date' => $contract->start_date->toDateString(),
                'end_date' => $contract->end_date->toDateString(),
                'due_day' => 10,
                'emergency_contact' => '089999999999',
            ])
            ->assertRedirect(route('admin.contracts.index'));

        $updated = AuditLog::where('event', AuditLog::EVENT_CONTRACT_UPDATED)->firstOrFail();
        $this->assertSame($admin->id, $updated->user_id);
        $this->assertSame(5, $updated->old_values['due_day']);
        $this->assertSame(10, $updated->new_values['due_day']);
        $this->assertSame('081234567890', $updated->old_values['emergency_contact']);
        $this->assertSame('089999999999', $updated->new_values['emergency_contact']);

        $oldEndDate = $contract->fresh()->end_date->toDateString();

        $this->actingAs($admin)
            ->patch(route('admin.contracts.extend', $contract), ['duration' => '1_month'])
            ->assertRedirect();

        $extended = AuditLog::where('event', AuditLog::EVENT_CONTRACT_EXTENDED)->firstOrFail();
        $this->assertSame($oldEndDate, $extended->old_values['end_date']);
        $this->assertSame('1_month', $extended->new_values['duration']);

        $this->actingAs($admin)
            ->patch(route('admin.contracts.end', $contract))
            ->assertRedirect();

        $ended = AuditLog::where('event', AuditLog::EVENT_CONTRACT_ENDED)->firstOrFail();
        $this->assertSame(Contract::STATUS_ACTIVE, $ended->old_values['status']);
        $this->assertSame(Contract::STATUS_ENDED, $ended->new_values['status']);
        $this->assertSame(Room::STATUS_AVAILABLE, $ended->new_values['room_status']);
        $this->assertSame(Room::STATUS_AVAILABLE, $room->fresh()->status);
    }

    public function test_admin_creating_contract_is_logged(): void
    {
        Storage::fake('local');

        $admin = $this->admin();
        $room = Room::where('status', Room::STATUS_AVAILABLE)->firstOrFail();

        $this->actingAs($admin)
            ->post(route('admin.contracts.store'), [
                'name' => 'Penghuni Audit',
                'email' => 'audit@kost.test',
                'password' => 'password123',
                'phone' => '081200001111',
                'room_id' => $room->id,
                'start_date' => now()->toDateString(),
                'end_date' => now()->addYear()->toDateString(),
                'due_day' => 5,
                'ktp_photo' => UploadedFile::fake()->image('ktp.jpg'),
                'emergency_contact' => '081234567890',
                'status' => Contract::STATUS_ACTIVE,
            ])
            ->assertRedirect(route('admin.contracts.index'));

        $log = AuditLog::where('event', AuditLog::EVENT_CONTRACT_CREATED)->firstOrFail();

        $this->assertSame($admin->id, $log->user_id);
        $this->assertSame(Contract::STATUS_ACTIVE, $log->new_values['status']);
        $this->assertSame($room->id, $log->new_values['room_id']);
    }

    public function test_audit_page_filters_by_category_actor_and_paginates(): void
    {
        $admin = $this->admin();

        for ($i = 1; $i <= 31; $i++) {
            AuditLog::create([
                'user_id' => null,
                'event' => AuditLog::EVENT_INVOICE_PAYMENT_PENDING,
                'description' => 'Aktivitas tagihan '.$i,
                'old_values' => ['status' => Invoice::STATUS_UNPAID],
                'new_values' => ['status' => Invoice::STATUS_UNPAID],
            ]);
        }

        $this->actingAs($admin)
            ->get(route('admin.audit-logs.index', [
                'search' => 'Aktivitas tagihan',
                'category' => 'invoice',
                'actor' => 'system',
            ]))
            ->assertOk()
            ->assertSee('Aktivitas tagihan 1')
            ->assertViewHas('logs', fn ($logs) => $logs->total() === 31 && $logs->perPage() === 30);
    }
}
