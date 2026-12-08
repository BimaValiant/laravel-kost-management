<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Complaint;
use App\Models\Contract;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Room;
use App\Models\TenantRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TenantPortalFeaturesTest extends TestCase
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

    private function activeContract(): Contract
    {
        $room = Room::where('room_number', 'A-01')->firstOrFail();

        return Contract::create([
            'user_id' => $this->tenant()->id,
            'room_id' => $room->id,
            'start_date' => now()->subMonth(),
            'end_date' => now()->addMonths(11),
            'due_day' => 5,
            'emergency_contact' => '081234567890',
            'status' => Contract::STATUS_ACTIVE,
        ]);
    }

    public function test_tenant_can_update_their_own_phone_number_from_profile(): void
    {
        $tenant = $this->tenant();

        $this->actingAs($tenant)
            ->patch(route('profile.update'), [
                'name' => $tenant->name,
                'email' => $tenant->email,
                'phone' => '081298765432',
            ])
            ->assertRedirect(route('profile.edit'));

        $this->assertSame('081298765432', $tenant->fresh()->phone);

        $this->actingAs($tenant)
            ->get(route('profile.edit'))
            ->assertOk()
            ->assertSee('Nomor HP')
            ->assertSee('081298765432');
    }

    public function test_tenant_can_request_extension_and_admin_approval_extends_contract(): void
    {
        $contract = $this->activeContract();
        $admin = $this->admin();
        $tenant = $this->tenant();
        $oldEndDate = $contract->end_date->copy();

        $this->actingAs($tenant)
            ->post(route('tenant.requests.store'), [
                'type' => TenantRequest::TYPE_EXTENSION,
                'duration_months' => 6,
                'reason' => 'Masih bekerja di kota yang sama.',
            ])
            ->assertRedirect(route('tenant.contracts.index'));

        $tenantRequest = TenantRequest::firstOrFail();

        $this->assertSame(TenantRequest::STATUS_PENDING, $tenantRequest->status);
        $this->assertSame(6, $tenantRequest->duration_months);
        $this->assertTrue($tenantRequest->requested_end_date->equalTo($oldEndDate->copy()->addMonthsNoOverflow(6)));
        $this->assertSame(1, $admin->notifications()->where('data->kind', 'tenant_request.created')->count());

        // A second pending extension for the same contract is rejected.
        $this->actingAs($tenant)
            ->post(route('tenant.requests.store'), [
                'type' => TenantRequest::TYPE_EXTENSION,
                'duration_months' => 3,
            ])
            ->assertSessionHas('error');

        $this->assertSame(1, TenantRequest::count());

        $this->actingAs($admin)
            ->get(route('admin.requests.index'))
            ->assertOk()
            ->assertSee($tenant->name)
            ->assertSee('Perpanjangan sewa');

        $this->actingAs($admin)
            ->patch(route('admin.requests.update', $tenantRequest), [
                'status' => TenantRequest::STATUS_APPROVED,
                'admin_note' => 'Disetujui, silakan lanjutkan pembayaran.',
            ])
            ->assertRedirect();

        $this->assertSame(TenantRequest::STATUS_APPROVED, $tenantRequest->fresh()->status);
        $this->assertSame($admin->id, $tenantRequest->fresh()->reviewed_by);
        $this->assertSame(
            $tenantRequest->requested_end_date->toDateString(),
            $contract->fresh()->end_date->toDateString(),
        );
        $this->assertSame(1, $tenant->notifications()->where('data->kind', 'tenant_request.updated')->count());
    }

    public function test_tenant_can_request_room_move_with_validation(): void
    {
        $contract = $this->activeContract();
        $target = Room::where('room_number', 'A-02')->firstOrFail();

        $this->actingAs($this->tenant())
            ->post(route('tenant.requests.store'), [
                'type' => TenantRequest::TYPE_MOVE,
                'preferred_room_id' => $contract->room_id,
                'reason' => 'Ingin kamar yang sama.',
            ])
            ->assertSessionHas('error');

        $this->assertSame(0, TenantRequest::count());

        $this->actingAs($this->tenant())
            ->post(route('tenant.requests.store'), [
                'type' => TenantRequest::TYPE_MOVE,
                'preferred_room_id' => $target->id,
                'reason' => 'Butuh kamar dekat akses jalan.',
            ])
            ->assertRedirect(route('tenant.contracts.index'));

        $tenantRequest = TenantRequest::firstOrFail();
        $this->assertSame(TenantRequest::TYPE_MOVE, $tenantRequest->type);
        $this->assertSame($target->id, $tenantRequest->preferred_room_id);

        $this->actingAs($this->tenant())
            ->get(route('tenant.contracts.index'))
            ->assertOk()
            ->assertSee('Ajukan Pindah Kamar')
            ->assertSee('A-02');
    }

    public function test_admin_approval_of_room_move_executes_move_and_links_new_contract(): void
    {
        $contract = $this->activeContract();
        $target = Room::where('room_number', 'A-02')->firstOrFail();
        $admin = $this->admin();
        $tenant = $this->tenant();
        $oldEndDate = $contract->end_date->copy();

        $this->actingAs($tenant)
            ->post(route('tenant.requests.store'), [
                'type' => TenantRequest::TYPE_MOVE,
                'preferred_room_id' => $target->id,
                'reason' => 'Butuh kamar dekat akses jalan.',
            ])
            ->assertRedirect(route('tenant.contracts.index'));

        $tenantRequest = TenantRequest::firstOrFail();

        $this->actingAs($admin)
            ->patch(route('admin.requests.update', $tenantRequest), [
                'status' => TenantRequest::STATUS_APPROVED,
                'admin_note' => 'Disetujui, silakan pindah.',
            ])
            ->assertRedirect();

        $tenantRequest->refresh();

        $this->assertSame(TenantRequest::STATUS_APPROVED, $tenantRequest->status);
        $this->assertNotNull($tenantRequest->new_contract_id);

        $contract->refresh();

        $this->assertSame(Contract::STATUS_ENDED, $contract->status);
        $this->assertSame(now()->toDateString(), $contract->end_date->toDateString());

        $newContract = Contract::findOrFail($tenantRequest->new_contract_id);

        $this->assertSame($tenant->id, $newContract->user_id);
        $this->assertSame($target->id, $newContract->room_id);
        $this->assertSame(Contract::STATUS_ACTIVE, $newContract->status);
        $this->assertSame(now()->toDateString(), $newContract->start_date->toDateString());
        $this->assertSame($oldEndDate->toDateString(), $newContract->end_date->toDateString());
        $this->assertEquals((float) $target->price_monthly, (float) $newContract->monthly_rent);

        $this->assertSame(Room::STATUS_AVAILABLE, $contract->room->fresh()->status);
        $this->assertSame(Room::STATUS_OCCUPIED, $target->fresh()->status);

        $this->assertDatabaseHas('audit_logs', [
            'event' => AuditLog::EVENT_CONTRACT_MOVED,
            'auditable_id' => $newContract->id,
        ]);

        $this->assertSame(1, $tenant->notifications()->where('data->kind', 'tenant_request.updated')->count());
        $this->assertStringContainsString(
            'Kontrak baru',
            $tenant->notifications()->where('data->kind', 'tenant_request.updated')->firstOrFail()->data['message'],
        );
    }

    public function test_room_move_approval_fails_when_target_room_is_no_longer_available(): void
    {
        $contract = $this->activeContract();
        $sourceRoomId = $contract->room_id;
        $target = Room::where('room_number', 'A-02')->firstOrFail();
        $admin = $this->admin();
        $tenant = $this->tenant();

        $this->actingAs($tenant)
            ->post(route('tenant.requests.store'), [
                'type' => TenantRequest::TYPE_MOVE,
                'preferred_room_id' => $target->id,
            ])
            ->assertRedirect(route('tenant.contracts.index'));

        $tenantRequest = TenantRequest::firstOrFail();

        // Kamar bisa berubah status sebelum admin menyetujui permintaan.
        $target->update(['status' => Room::STATUS_MAINTENANCE]);

        $this->actingAs($admin)
            ->patch(route('admin.requests.update', $tenantRequest), [
                'status' => TenantRequest::STATUS_APPROVED,
            ])
            ->assertSessionHas('error');

        $tenantRequest->refresh();
        $contract->refresh();

        $this->assertSame(TenantRequest::STATUS_PENDING, $tenantRequest->status);
        $this->assertNull($tenantRequest->new_contract_id);
        $this->assertSame(Contract::STATUS_ACTIVE, $contract->status);
        $this->assertSame($sourceRoomId, $contract->room_id);
        $this->assertSame(Room::STATUS_MAINTENANCE, $target->fresh()->status);
        $this->assertSame(1, Contract::where('user_id', $tenant->id)->count());
    }

    public function test_complaint_discussion_allows_both_tenant_and_admin_comments(): void
    {
        Storage::fake('local');
        $this->activeContract();

        $tenant = $this->tenant();
        $admin = $this->admin();

        $this->actingAs($tenant)
            ->post(route('tenant.complaints.store'), [
                'title' => 'Lampu kamar mati',
                'description' => 'Lampu utama tidak menyala sejak pagi.',
                'photo' => UploadedFile::fake()->image('lampu.jpg'),
            ]);

        $complaint = Complaint::firstOrFail();

        $this->actingAs($tenant)
            ->post(route('tenant.complaints.comments.store', $complaint), [
                'body' => 'Sudah saya coba ganti bohlam, tetap mati.',
            ])
            ->assertRedirect();

        $this->assertSame(1, $complaint->comments()->count());
        $this->assertSame(1, $admin->notifications()->where('data->kind', 'complaint.comment')->count());

        $this->actingAs($admin)
            ->post(route('admin.complaints.comments.store', $complaint), [
                'body' => 'Teknisi akan datang besok pagi.',
            ])
            ->assertRedirect();

        $this->assertSame(2, $complaint->comments()->count());
        $this->assertSame(1, $tenant->notifications()->where('data->kind', 'complaint.comment')->count());

        $this->actingAs($tenant)
            ->get(route('tenant.complaints.index'))
            ->assertOk()
            ->assertSee('Sudah saya coba ganti bohlam, tetap mati.')
            ->assertSee('Teknisi akan datang besok pagi.');

        $this->actingAs($admin)
            ->get(route('admin.complaints.edit', $complaint))
            ->assertOk()
            ->assertSee('Teknisi akan datang besok pagi.')
            ->assertSee('Sudah saya coba ganti bohlam, tetap mati.');
    }

    public function test_tenant_can_download_contract_and_payment_history_pdf(): void
    {
        $contract = $this->activeContract();

        $this->actingAs($this->tenant())
            ->get(route('tenant.contracts.pdf', $contract))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertSee('%PDF', false);

        $invoice = Invoice::create([
            'contract_id' => $contract->id,
            'invoice_number' => 'INV-PORTAL-001',
            'billing_month' => now()->startOfMonth(),
            'base_amount' => 1500000,
            'additional_fee' => 0,
            'total_amount' => 1500000,
            'amount_paid' => 1500000,
            'due_date' => now()->addDays(3),
            'status' => Invoice::STATUS_PAID,
            'paid_at' => now(),
        ]);

        Payment::create([
            'invoice_id' => $invoice->id,
            'amount' => 1500000,
            'status' => Payment::STATUS_SETTLEMENT,
            'payment_type' => 'bank_transfer',
            'paid_at' => now(),
        ]);

        $this->actingAs($this->tenant())
            ->get(route('tenant.payments.index'))
            ->assertOk()
            ->assertSee('Riwayat Pembayaran')
            ->assertSee('INV-PORTAL-001')
            ->assertSee('Rp 1.500.000');

        $this->actingAs($this->tenant())
            ->get(route('tenant.payments.pdf'))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertSee('%PDF', false);
    }

    public function test_tenant_cannot_download_another_tenants_contract(): void
    {
        $contract = $this->activeContract();

        $other = User::create([
            'name' => 'Penghuni Lain',
            'email' => 'lain@kost.test',
            'phone' => '081200000001',
            'password' => Hash::make('password'),
            'role' => User::ROLE_TENANT,
        ]);

        $other->forceFill(['email_verified_at' => now()])->save();

        $this->actingAs($other)
            ->get(route('tenant.contracts.pdf', $contract))
            ->assertNotFound();
    }

    public function test_extension_request_cannot_be_approved_after_contract_has_ended(): void
    {
        $contract = $this->activeContract();
        $tenant = $this->tenant();
        $admin = $this->admin();

        $this->actingAs($tenant)
            ->post(route('tenant.requests.store'), [
                'type' => TenantRequest::TYPE_EXTENSION,
                'duration_months' => 3,
            ])
            ->assertRedirect(route('tenant.contracts.index'));

        $tenantRequest = TenantRequest::firstOrFail();

        $this->actingAs($admin)
            ->patch(route('admin.contracts.end', $contract))
            ->assertRedirect();

        $this->actingAs($admin)
            ->patch(route('admin.requests.update', $tenantRequest), [
                'status' => TenantRequest::STATUS_APPROVED,
            ])
            ->assertSessionHas('error');

        $tenantRequest->refresh();

        $this->assertSame(TenantRequest::STATUS_PENDING, $tenantRequest->status);
        $this->assertSame(Contract::STATUS_ENDED, $contract->fresh()->status);
    }
}
