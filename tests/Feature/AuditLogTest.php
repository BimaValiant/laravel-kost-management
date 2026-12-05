<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Contract;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\Property;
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

    public function test_property_room_tenant_and_expense_changes_are_logged(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);

        $propertyName = 'Kost Audit '.uniqid();

        $this->post(route('admin.properties.store'), [
            'name' => $propertyName,
            'address' => 'Jl. Audit No. 1',
            'description' => 'Properti untuk pengujian audit.',
        ])->assertRedirect(route('admin.properties.index'));

        $property = Property::where('name', $propertyName)->firstOrFail();

        $propertyCreated = AuditLog::where('event', AuditLog::EVENT_PROPERTY_CREATED)->latest('id')->firstOrFail();
        $this->assertSame($admin->id, $propertyCreated->user_id);
        $this->assertTrue($propertyCreated->auditable->is($property));
        $this->assertSame($propertyName, $propertyCreated->new_values['name']);

        $this->put(route('admin.properties.update', $property), [
            'name' => $propertyName,
            'address' => 'Jl. Audit No. 2',
            'description' => 'Properti untuk pengujian audit.',
        ])->assertRedirect(route('admin.properties.index'));

        $propertyUpdated = AuditLog::where('event', AuditLog::EVENT_PROPERTY_UPDATED)->latest('id')->firstOrFail();
        $this->assertSame('Jl. Audit No. 1', $propertyUpdated->old_values['address']);
        $this->assertSame('Jl. Audit No. 2', $propertyUpdated->new_values['address']);

        $this->post(route('admin.properties.rooms.store', $property), [
            'room_number' => 'Z-01',
            'type' => 'Standar',
            'price_monthly' => 1000000,
            'facilities' => ['WiFi'],
            'status' => Room::STATUS_AVAILABLE,
        ])->assertRedirect(route('admin.properties.rooms.index', $property));

        $room = $property->rooms()->where('room_number', 'Z-01')->firstOrFail();

        $roomCreated = AuditLog::where('event', AuditLog::EVENT_ROOM_CREATED)->latest('id')->firstOrFail();
        $this->assertTrue($roomCreated->auditable->is($room));
        $this->assertSame('Z-01', $roomCreated->new_values['room_number']);

        $this->patch(route('admin.rooms.status', $room), [
            'status' => Room::STATUS_MAINTENANCE,
        ])->assertRedirect();

        $roomStatus = AuditLog::where('event', AuditLog::EVENT_ROOM_STATUS_CHANGED)->latest('id')->firstOrFail();
        $this->assertSame(Room::STATUS_AVAILABLE, $roomStatus->old_values['status']);
        $this->assertSame(Room::STATUS_MAINTENANCE, $roomStatus->new_values['status']);

        $tenant = User::where('email', 'penghuni@kost.test')->firstOrFail();

        $this->put(route('admin.tenants.update', $tenant), [
            'name' => 'Penghuni Audit',
            'email' => $tenant->email,
            'phone' => '081200002222',
            'password' => 'rahasia-baru',
        ])->assertRedirect(route('admin.tenants.index'));

        $tenantUpdated = AuditLog::where('event', AuditLog::EVENT_TENANT_UPDATED)->latest('id')->firstOrFail();
        $this->assertSame('Penghuni Contoh', $tenantUpdated->old_values['name']);
        $this->assertSame('Penghuni Audit', $tenantUpdated->new_values['name']);
        $this->assertSame('diubah', $tenantUpdated->new_values['password']);

        $this->post(route('admin.expenses.store'), [
            'property_id' => $property->id,
            'title' => 'Audit listrik',
            'amount' => 300000,
            'expense_date' => now()->toDateString(),
            'category' => 'Listrik',
        ])->assertRedirect(route('admin.expenses.index'));

        $expense = Expense::where('title', 'Audit listrik')->firstOrFail();

        $expenseCreated = AuditLog::where('event', AuditLog::EVENT_EXPENSE_CREATED)->latest('id')->firstOrFail();
        $this->assertTrue($expenseCreated->auditable->is($expense));

        $this->put(route('admin.expenses.update', $expense), [
            'property_id' => $property->id,
            'title' => 'Audit listrik',
            'amount' => 350000,
            'expense_date' => now()->toDateString(),
            'category' => 'Listrik',
        ])->assertRedirect(route('admin.expenses.index'));

        $expenseUpdated = AuditLog::where('event', AuditLog::EVENT_EXPENSE_UPDATED)->latest('id')->firstOrFail();
        $this->assertEquals(300000, (float) $expenseUpdated->old_values['amount']);
        $this->assertEquals(350000, (float) $expenseUpdated->new_values['amount']);

        $this->delete(route('admin.expenses.destroy', $expense))->assertRedirect();

        $expenseDeleted = AuditLog::where('event', AuditLog::EVENT_EXPENSE_DELETED)->latest('id')->firstOrFail();
        $this->assertSame('Audit listrik', $expenseDeleted->old_values['title']);
        $this->assertSame('Pengeluaran Audit listrik dihapus.', $expenseDeleted->description);
    }

    public function test_booking_creation_approval_and_rejection_are_logged(): void
    {
        $room = Room::where('status', Room::STATUS_AVAILABLE)->firstOrFail();

        $this->post(route('bookings.store'), [
            'room_id' => $room->id,
            'name' => 'Calon Audit',
            'email' => 'audit-booking@example.test',
            'phone' => '081200003333',
            'move_in_date' => now()->addDays(3)->toDateString(),
            'duration_months' => 3,
        ])->assertRedirect(route('home'));

        $booking = Booking::where('email', 'audit-booking@example.test')->firstOrFail();

        $created = AuditLog::where('event', AuditLog::EVENT_BOOKING_CREATED)->latest('id')->firstOrFail();
        $this->assertNull($created->user_id);
        $this->assertTrue($created->auditable->is($booking));
        $this->assertSame(Booking::STATUS_PENDING, $created->new_values['status']);

        $admin = $this->admin();

        $this->actingAs($admin)
            ->patch(route('admin.bookings.approve', $booking), ['admin_note' => 'Silakan datang.'])
            ->assertRedirect();

        $approved = AuditLog::where('event', AuditLog::EVENT_BOOKING_APPROVED)->latest('id')->firstOrFail();
        $this->assertSame($admin->id, $approved->user_id);
        $this->assertSame(Booking::STATUS_PENDING, $approved->old_values['status']);
        $this->assertSame(Booking::STATUS_APPROVED, $approved->new_values['status']);

        $secondRoom = Room::where('status', Room::STATUS_AVAILABLE)->firstOrFail();

        $this->post(route('bookings.store'), [
            'room_id' => $secondRoom->id,
            'name' => 'Calon Audit Ditolak',
            'email' => 'audit-booking-reject@example.test',
            'phone' => '081200004444',
            'move_in_date' => now()->addDays(4)->toDateString(),
            'duration_months' => 6,
        ])->assertRedirect(route('home'));

        $rejectedBooking = Booking::where('email', 'audit-booking-reject@example.test')->firstOrFail();

        $this->actingAs($admin)
            ->patch(route('admin.bookings.reject', $rejectedBooking), ['admin_note' => 'Kamar penuh.'])
            ->assertRedirect();

        $rejected = AuditLog::where('event', AuditLog::EVENT_BOOKING_REJECTED)->latest('id')->firstOrFail();
        $this->assertSame(Booking::STATUS_PENDING, $rejected->old_values['status']);
        $this->assertSame(Booking::STATUS_REJECTED, $rejected->new_values['status']);
        $this->assertSame('Kamar penuh.', $rejected->new_values['admin_note']);
    }

    public function test_delete_actions_are_logged_for_property_room_and_tenant(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);

        $property = Property::create([
            'name' => 'Kost Hapus '.uniqid(),
            'address' => 'Jl. Hapus No. 1',
        ]);

        $this->delete(route('admin.properties.destroy', $property))
            ->assertRedirect(route('admin.properties.index'));

        $propertyDeleted = AuditLog::where('event', AuditLog::EVENT_PROPERTY_DELETED)->latest('id')->firstOrFail();
        $this->assertSame($property->name, $propertyDeleted->old_values['name']);
        $this->assertSame("Properti {$property->name} dihapus.", $propertyDeleted->description);

        $property = Property::create([
            'name' => 'Kost Kamar Hapus '.uniqid(),
            'address' => 'Jl. Hapus No. 2',
        ]);

        $room = Room::create([
            'property_id' => $property->id,
            'room_number' => 'H-01',
            'type' => 'Standar',
            'price_monthly' => 1000000,
            'facilities' => [],
            'status' => Room::STATUS_AVAILABLE,
        ]);

        $this->delete(route('admin.rooms.destroy', $room))
            ->assertRedirect(route('admin.rooms.index'));

        $roomDeleted = AuditLog::where('event', AuditLog::EVENT_ROOM_DELETED)->latest('id')->firstOrFail();
        $this->assertSame('H-01', $roomDeleted->old_values['room_number']);
        $this->assertSame('Kamar H-01 ('.$property->name.') dihapus.', $roomDeleted->description);

        $tenant = User::factory()->create([
            'name' => 'Ahmad Hapus',
            'role' => User::ROLE_TENANT,
        ]);

        $this->delete(route('admin.tenants.destroy', $tenant))
            ->assertRedirect(route('admin.tenants.index'));

        $tenantDeleted = AuditLog::where('event', AuditLog::EVENT_TENANT_DELETED)->latest('id')->firstOrFail();
        $this->assertSame('Ahmad Hapus', $tenantDeleted->old_values['name']);
        $this->assertSame('Penghuni Ahmad Hapus dihapus.', $tenantDeleted->description);
    }
}
