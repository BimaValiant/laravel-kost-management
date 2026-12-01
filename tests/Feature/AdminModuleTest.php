<?php

namespace Tests\Feature;

use App\Models\Contract;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\Property;
use App\Models\Room;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminModuleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    public function test_admin_module_is_protected_by_role_middleware(): void
    {
        $this->get('/admin/dashboard')->assertRedirect('/login');

        $this->actingAs(User::where('email', 'penghuni@kost.test')->firstOrFail())
            ->get('/admin/dashboard')
            ->assertForbidden();

        $this->actingAs(User::where('email', 'admin@kost.test')->firstOrFail())
            ->get('/admin/dashboard')
            ->assertOk()
            ->assertSee('Laba Bersih');
    }

    public function test_admin_can_manage_properties_and_rooms(): void
    {
        $this->actingAs(User::where('email', 'admin@kost.test')->firstOrFail());

        $name = 'Kost Test '.Str::upper(Str::random(4));

        $this->post('/admin/properties', [
            'name' => $name,
            'address' => 'Jl. Test No. 1',
            'description' => 'Properti untuk pengujian.',
        ])->assertRedirect(route('admin.properties.index'));

        $property = Property::where('name', $name)->firstOrFail();

        $this->post(route('admin.properties.rooms.store', $property), [
            'room_number' => 'B-99',
            'type' => 'Standar',
            'price_monthly' => 1750000,
            'facilities' => ['AC', 'WiFi'],
            'status' => Room::STATUS_AVAILABLE,
        ])->assertRedirect(route('admin.properties.rooms.index', $property));

        $room = $property->rooms()->where('room_number', 'B-99')->firstOrFail();
        $this->assertSame(['AC', 'WiFi'], $room->facilities);

        $this->patch(route('admin.rooms.status', $room), [
            'status' => Room::STATUS_MAINTENANCE,
        ])->assertRedirect();

        $this->assertSame(Room::STATUS_MAINTENANCE, $room->fresh()->status);
    }

    public function test_registering_tenant_creates_account_contract_and_occupies_room(): void
    {
        Storage::fake('public');

        $this->actingAs(User::where('email', 'admin@kost.test')->firstOrFail());

        $room = Room::where('status', Room::STATUS_AVAILABLE)->firstOrFail();
        $email = 'tenant-'.Str::lower(Str::random(6)).'@example.test';

        $this->post(route('admin.contracts.store'), [
            'name' => 'Penghuni Baru',
            'email' => $email,
            'password' => 'password123',
            'room_id' => $room->id,
            'start_date' => now()->toDateString(),
            'end_date' => now()->addYear()->toDateString(),
            'due_day' => 5,
            'ktp_photo' => UploadedFile::fake()->image('ktp.jpg'),
            'emergency_contact' => '08123456789',
            'status' => Contract::STATUS_ACTIVE,
        ])->assertRedirect(route('admin.contracts.index'));

        $user = User::where('email', $email)->firstOrFail();

        $this->assertSame(User::ROLE_TENANT, $user->role);
        $this->assertTrue(Hash::check('password123', $user->password));
        $this->assertDatabaseHas('contracts', [
            'user_id' => $user->id,
            'room_id' => $room->id,
            'status' => Contract::STATUS_ACTIVE,
        ]);
        $this->assertSame(Room::STATUS_OCCUPIED, $room->fresh()->status);
        Storage::disk('local')->assertExists($user->contracts()->firstOrFail()->ktp_photo_path);
    }

    public function test_invoice_generation_is_idempotent_and_additional_fee_updates_total(): void
    {
        $this->actingAs(User::where('email', 'admin@kost.test')->firstOrFail());

        $tenant = User::where('email', 'penghuni@kost.test')->firstOrFail();
        $room = Room::where('status', Room::STATUS_AVAILABLE)->firstOrFail();

        $contract = Contract::create([
            'user_id' => $tenant->id,
            'room_id' => $room->id,
            'start_date' => now()->startOfMonth(),
            'end_date' => now()->addYear(),
            'due_day' => 5,
            'emergency_contact' => '08123456789',
            'status' => Contract::STATUS_ACTIVE,
        ]);

        $month = now()->format('Y-m');
        $query = fn () => Invoice::where('contract_id', $contract->id)
            ->whereDate('billing_month', now()->startOfMonth());

        $this->post(route('admin.invoices.generate'), ['month' => $month])->assertRedirect();
        $this->assertSame(1, $query()->count());

        $this->post(route('admin.invoices.generate'), ['month' => $month])->assertRedirect();
        $this->assertSame(1, $query()->count());

        $invoice = $query()->firstOrFail();

        $this->put(route('admin.invoices.update', $invoice), [
            'additional_fee' => 175000,
            'additional_note' => 'Listrik, Air',
        ])->assertRedirect();

        $this->assertEquals($invoice->base_amount + 175000, $invoice->fresh()->total_amount);
        $this->assertSame('Listrik, Air', $invoice->fresh()->additional_note);
    }

    public function test_expense_is_recorded_and_cashflow_report_exports_csv(): void
    {
        $this->actingAs(User::where('email', 'admin@kost.test')->firstOrFail());

        $this->post(route('admin.expenses.store'), [
            'property_id' => Property::firstOrFail()->id,
            'title' => 'Bayar listrik gedung',
            'amount' => 300000,
            'expense_date' => now()->toDateString(),
            'category' => 'Listrik',
        ])->assertRedirect(route('admin.expenses.index'));

        $month = now()->format('Y-m');

        $this->get(route('admin.reports.index', ['month' => $month]))
            ->assertOk()
            ->assertSee('Bayar listrik gedung');

        $response = $this->get(route('admin.reports.export', ['month' => $month]));

        $response->assertOk();
        $this->assertStringContainsString('text/csv', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('arus-kas-'.$month.'.csv', $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('Bayar listrik gedung', $response->streamedContent());
    }

    public function test_all_admin_pages_render(): void
    {
        $this->actingAs(User::where('email', 'admin@kost.test')->firstOrFail());

        $property = Property::firstOrFail();
        $room = $property->rooms()->firstOrFail();
        $tenant = User::where('email', 'penghuni@kost.test')->firstOrFail();

        $contract = Contract::create([
            'user_id' => $tenant->id,
            'room_id' => $room->id,
            'start_date' => now()->startOfMonth(),
            'end_date' => now()->addYear(),
            'due_day' => 5,
            'emergency_contact' => '08123456789',
            'status' => Contract::STATUS_ACTIVE,
        ]);

        $invoice = Invoice::create([
            'contract_id' => $contract->id,
            'invoice_number' => Invoice::generateInvoiceNumber(),
            'billing_month' => now()->startOfMonth(),
            'base_amount' => $room->price_monthly,
            'additional_fee' => 0,
            'total_amount' => $room->price_monthly,
            'due_date' => now()->startOfMonth()->addDays(4),
            'status' => Invoice::STATUS_UNPAID,
        ]);

        $expense = Expense::create([
            'property_id' => $property->id,
            'title' => 'Biaya kebersihan',
            'amount' => 150000,
            'expense_date' => now(),
            'category' => 'Kebersihan',
        ]);

        $urls = [
            route('admin.dashboard'),
            route('admin.properties.index'),
            route('admin.properties.create'),
            route('admin.properties.edit', $property),
            route('admin.properties.rooms.index', $property),
            route('admin.properties.rooms.create', $property),
            route('admin.properties.rooms.edit', [$property, $room]),
            route('admin.tenants.index'),
            route('admin.contracts.index'),
            route('admin.contracts.create'),
            route('admin.contracts.edit', $contract),
            route('admin.invoices.index'),
            route('admin.invoices.edit', $invoice),
            route('admin.expenses.index'),
            route('admin.expenses.create'),
            route('admin.expenses.edit', $expense),
            route('admin.reports.index'),
        ];

        foreach ($urls as $url) {
            $this->get($url)->assertOk();
        }
    }
}
