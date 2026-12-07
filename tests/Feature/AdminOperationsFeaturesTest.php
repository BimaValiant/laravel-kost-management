<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Contract;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\Property;
use App\Models\Room;
use App\Models\User;
use App\Notifications\AppNotification;
use App\Services\NotificationService;
use App\Services\TwoFactorService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminOperationsFeaturesTest extends TestCase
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

    private function melati(): Property
    {
        return Property::where('name', 'Kost Melati')->firstOrFail();
    }

    private function secondProperty(): Property
    {
        return Property::firstOrCreate(
            ['name' => 'Kost Anggrek'],
            ['address' => 'Jl. Anggrek No. 2'],
        );
    }

    private function manager(string $role, Property $property, string $email): User
    {
        $user = User::factory()->create([
            'name' => ucfirst($role).' Properti',
            'email' => $email,
            'role' => $role,
        ]);

        $user->properties()->attach($property->id);

        return $user;
    }

    public function test_property_access_is_enforced_for_staff_and_owner(): void
    {
        $melati = $this->melati();
        $anggrek = $this->secondProperty();

        Room::create([
            'property_id' => $anggrek->id,
            'room_number' => 'B-01',
            'type' => 'Standar',
            'price_monthly' => 900000,
            'facilities' => [],
            'status' => Room::STATUS_AVAILABLE,
        ]);

        $staff = $this->manager(User::ROLE_STAFF, $melati, 'staff@kost.test');
        $owner = $this->manager(User::ROLE_OWNER, $melati, 'owner@kost.test');

        $this->actingAs($staff)
            ->get(route('admin.properties.index'))
            ->assertOk()
            ->assertSee('Kost Melati')
            ->assertDontSee('Kost Anggrek');

        $this->actingAs($staff)
            ->get(route('admin.rooms.index'))
            ->assertOk()
            ->assertSee('A-01')
            ->assertDontSee('B-01');

        $this->actingAs($staff)
            ->post(route('admin.expenses.store'), [
                'property_id' => $anggrek->id,
                'title' => 'Listrik properti lain',
                'amount' => 100000,
                'expense_date' => now()->toDateString(),
                'category' => 'Listrik',
            ])
            ->assertForbidden();

        $this->actingAs($owner)
            ->get(route('admin.properties.index'))
            ->assertOk()
            ->assertSee('Kost Melati')
            ->assertDontSee('Kost Anggrek');

        $this->actingAs($owner)
            ->put(route('admin.properties.update', $melati), [
                'name' => 'Nama Baru',
                'address' => 'Alamat baru',
                'description' => 'Tidak boleh tersimpan.',
            ])
            ->assertForbidden();

        $this->assertSame('Kost Melati', $melati->fresh()->name);

        $this->actingAs($this->admin())
            ->get(route('admin.properties.index'))
            ->assertOk()
            ->assertSee('Kost Melati')
            ->assertSee('Kost Anggrek');
    }

    public function test_admin_can_manage_manager_accounts_and_assign_properties(): void
    {
        $melati = $this->melati();
        $admin = $this->admin();

        $this->actingAs($admin)
            ->get(route('admin.users.index'))
            ->assertOk()
            ->assertSee($admin->email)
            ->assertSee('Owner (hanya lihat)')
            ->assertSee('Staff (operasional)');

        $this->actingAs($this->manager(User::ROLE_STAFF, $melati, 'staff-users@kost.test'))
            ->get(route('admin.users.index'))
            ->assertForbidden();

        $this->actingAs($admin)
            ->post(route('admin.users.store'), [
                'name' => 'Owner Baru',
                'email' => 'owner-baru@kost.test',
                'phone' => '081200000000',
                'role' => User::ROLE_OWNER,
                'password' => 'Rahasia123',
                'property_ids' => [$melati->id],
            ])
            ->assertRedirect();

        $owner = User::where('email', 'owner-baru@kost.test')->firstOrFail();

        $this->assertSame(User::ROLE_OWNER, $owner->role);
        $this->assertTrue($owner->properties()->whereKey($melati->id)->exists());
        $this->assertTrue(
            AuditLog::where('event', AuditLog::EVENT_USER_ROLE_UPDATED)
                ->where('auditable_id', $owner->id)
                ->exists()
        );
    }

    public function test_expense_receipts_are_private_and_scoped_to_property(): void
    {
        Storage::fake('local');

        $melati = $this->melati();
        $anggrek = $this->secondProperty();

        $staff = $this->manager(User::ROLE_STAFF, $melati, 'staff-receipt@kost.test');
        $outsider = $this->manager(User::ROLE_STAFF, $anggrek, 'staff-outsider@kost.test');

        $this->actingAs($staff)
            ->post(route('admin.expenses.store'), [
                'property_id' => $melati->id,
                'title' => 'Perbaikan atap',
                'amount' => 450000,
                'expense_date' => now()->toDateString(),
                'category' => 'Perbaikan',
                'receipt' => UploadedFile::fake()->create('nota.pdf', 120, 'application/pdf'),
            ])
            ->assertRedirect(route('admin.expenses.index'));

        $expense = Expense::where('title', 'Perbaikan atap')->firstOrFail();

        $this->assertNotNull($expense->receipt_path);
        Storage::disk('local')->assertExists($expense->receipt_path);
        $this->assertTrue(
            AuditLog::where('event', AuditLog::EVENT_EXPENSE_RECEIPT_UPLOADED)
                ->where('auditable_id', $expense->id)
                ->exists()
        );

        $url = route('files.show', ['expenses', basename($expense->receipt_path)]);

        $this->actingAs($staff)->get($url)->assertOk();
        $this->actingAs($this->admin())->get($url)->assertOk();
        $this->actingAs($outsider)->get($url)->assertForbidden();
    }

    public function test_reports_show_property_level_occupancy_income_receivables_and_profit(): void
    {
        $melati = $this->melati();
        $anggrek = $this->secondProperty();

        $tenant = User::where('email', 'penghuni@kost.test')->firstOrFail();
        $room = Room::where('property_id', $melati->id)->where('status', Room::STATUS_AVAILABLE)->firstOrFail();

        $contract = Contract::create([
            'user_id' => $tenant->id,
            'room_id' => $room->id,
            'start_date' => now()->subMonth(),
            'end_date' => now()->addMonths(2),
            'due_day' => 5,
            'monthly_rent' => 1500000,
            'rent_amount' => 1500000,
            'emergency_contact' => '081234567890',
            'status' => Contract::STATUS_ACTIVE,
        ]);

        Invoice::create([
            'contract_id' => $contract->id,
            'invoice_number' => Invoice::generateInvoiceNumber(),
            'billing_month' => now()->startOfMonth(),
            'base_amount' => 1500000,
            'additional_fee' => 0,
            'total_amount' => 1500000,
            'amount_paid' => 1500000,
            'paid_at' => now(),
            'due_date' => now()->addDays(3),
            'status' => Invoice::STATUS_PAID,
        ]);

        Invoice::create([
            'contract_id' => $contract->id,
            'invoice_number' => Invoice::generateInvoiceNumber(),
            'billing_month' => now()->addMonth()->startOfMonth(),
            'base_amount' => 500000,
            'additional_fee' => 0,
            'total_amount' => 500000,
            'amount_paid' => 0,
            'due_date' => now()->addDays(10),
            'status' => Invoice::STATUS_UNPAID,
        ]);

        Expense::create([
            'property_id' => $melati->id,
            'title' => 'Listrik Melati',
            'amount' => 200000,
            'expense_date' => now()->toDateString(),
            'category' => 'Listrik',
        ]);

        Expense::create([
            'property_id' => $anggrek->id,
            'title' => 'Listrik Anggrek',
            'amount' => 999999,
            'expense_date' => now()->toDateString(),
            'category' => 'Listrik',
        ]);

        $this->actingAs($this->admin())
            ->get(route('admin.reports.index', ['month' => now()->format('Y-m'), 'property_id' => $melati->id]))
            ->assertOk()
            ->assertSee('Kost Melati')
            ->assertViewHas('summaries', function ($summaries) use ($melati) {
                $row = $summaries->firstWhere('property_id', $melati->id);

                return $summaries->count() === 1
                    && $row !== null
                    && $row['income'] === 1500000.0
                    && $row['receivable'] === 500000.0
                    && $row['expense'] === 200000.0
                    && $row['profit'] === 1300000.0;
            })
            ->assertViewHas('transactions', fn ($transactions) => $transactions->every(
                fn ($transaction) => $transaction['property'] === 'Kost Melati'
            ));

        $export = $this->get(route('admin.reports.export', ['month' => now()->format('Y-m'), 'property_id' => $melati->id]));
        $export->assertOk();
        $this->assertStringContainsString('Kost Melati', $export->streamedContent());
        $this->assertStringNotContainsString('Kost Anggrek', $export->streamedContent());
    }

    public function test_rooms_and_tenants_can_be_exported_and_imported_from_csv(): void
    {
        $melati = $this->melati();

        $this->actingAs($this->admin())
            ->get(route('admin.rooms.export'))
            ->assertOk()
            ->assertHeader('Content-Type', 'text/csv; charset=utf-8');

        $roomCsv = "property_id,properti,nomor_kamar,tipe,harga_bulanan,fasilitas,status\n"
            ."{$melati->id},Kost Melati,C-01,Standar,1200000,WiFi|AC,available\n";

        $this->actingAs($this->admin())
            ->post(route('admin.rooms.import'), [
                'file' => UploadedFile::fake()->createWithContent('kamar.csv', $roomCsv),
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('rooms', [
            'property_id' => $melati->id,
            'room_number' => 'C-01',
            'price_monthly' => 1200000,
        ]);

        $tenantCsv = "nama,email,telepon,password,property_id,properti,nomor_kamar,tanggal_mulai,tanggal_selesai,jatuh_tempo,harga_sewa,status\n"
            ."Import Penghuni,import@kost.test,081234567899,Rahasia123,{$melati->id},Kost Melati,C-01,"
            .now()->toDateString().','.now()->addYear()->toDateString().",5,1200000,active\n";

        $this->actingAs($this->admin())
            ->post(route('admin.tenants.import'), [
                'file' => UploadedFile::fake()->createWithContent('penghuni.csv', $tenantCsv),
            ])
            ->assertRedirect();

        $tenant = User::where('email', 'import@kost.test')->firstOrFail();

        $this->assertSame(User::ROLE_TENANT, $tenant->role);
        $this->assertTrue($tenant->contracts()->where('status', Contract::STATUS_ACTIVE)->exists());
        $this->assertSame(Room::STATUS_OCCUPIED, Room::where('property_id', $melati->id)->where('room_number', 'C-01')->firstOrFail()->status);
        $this->assertTrue(AuditLog::where('event', AuditLog::EVENT_ROOMS_IMPORTED)->exists());
        $this->assertTrue(AuditLog::where('event', AuditLog::EVENT_TENANTS_IMPORTED)->exists());
    }

    public function test_two_factor_enrollment_and_login_challenge(): void
    {
        $admin = $this->admin();
        $service = app(TwoFactorService::class);

        $this->actingAs($admin)
            ->get(route('admin.two-factor.setup'))
            ->assertOk()
            ->assertSee('Kode rahasia');

        $secret = (string) session('two_factor_pending_secret');
        $this->assertNotSame('', $secret);

        $this->actingAs($admin)
            ->post(route('admin.two-factor.confirm'), [
                'code' => $service->currentCode($secret),
            ])
            ->assertRedirect(route('admin.two-factor.setup'));

        $admin->refresh();

        $this->assertTrue($admin->hasTwoFactorEnabled());
        $this->assertNotEmpty($admin->two_factor_recovery_codes);

        $this->assertTrue(
            AuditLog::where('event', AuditLog::EVENT_TWO_FACTOR_ENABLED)
                ->where('auditable_id', $admin->id)
                ->exists()
        );

        // An authenticated admin without a passed challenge is sent to the
        // challenge screen and logged out.
        auth()->logout();
        $this->flushSession();

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertRedirect(route('two-factor.challenge'));

        $this->assertGuest();

        // Complete the challenge with a valid TOTP code.
        $this->withSession(['two_factor_user_id' => $admin->id])
            ->post(route('two-factor.challenge.store'), [
                'code' => $service->currentCode((string) $admin->two_factor_secret),
            ])
            ->assertRedirect(route('admin.dashboard'));

        $this->assertAuthenticatedAs($admin->fresh());
    }

    public function test_notifications_use_database_and_mail_channels_through_the_queue(): void
    {
        Notification::fake();

        $tenant = User::where('email', 'penghuni@kost.test')->firstOrFail();
        $room = Room::where('status', Room::STATUS_AVAILABLE)->firstOrFail();

        $contract = Contract::create([
            'user_id' => $tenant->id,
            'room_id' => $room->id,
            'start_date' => now()->subMonth(),
            'end_date' => now()->addMonths(2),
            'due_day' => 5,
            'emergency_contact' => '081234567890',
            'status' => Contract::STATUS_ACTIVE,
        ]);

        $invoice = Invoice::create([
            'contract_id' => $contract->id,
            'invoice_number' => Invoice::generateInvoiceNumber(),
            'billing_month' => now()->startOfMonth(),
            'base_amount' => 1500000,
            'additional_fee' => 0,
            'total_amount' => 1500000,
            'due_date' => now()->addDays(3),
            'status' => Invoice::STATUS_UNPAID,
        ]);

        app(NotificationService::class)->invoiceCreated($invoice);

        Notification::assertSentTo(
            $tenant,
            AppNotification::class,
            fn (AppNotification $notification, array $channels) => in_array('database', $channels, true)
                && in_array('mail', $channels, true),
        );
    }

    public function test_system_monitor_reports_heartbeats_and_can_ping_the_queue(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->get(route('admin.system.index'))
            ->assertOk()
            ->assertSee('Monitoring sistem')
            ->assertSee('Scheduler')
            ->assertSee('Queue worker');

        Cache::forget('system.queue.heartbeat');

        $this->actingAs($admin)
            ->post(route('admin.system.queue-heartbeat'))
            ->assertRedirect();

        // The test environment uses the sync queue, so the heartbeat job runs
        // immediately instead of waiting for a worker.
        $this->assertNotNull(Cache::get('system.queue.heartbeat'));

        $this->artisan('system:heartbeat')->assertSuccessful();
        $this->assertNotNull(Cache::get('system.scheduler.heartbeat'));
    }
}
