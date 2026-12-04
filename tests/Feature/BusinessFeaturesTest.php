<?php

namespace Tests\Feature;

use App\Models\Contract;
use App\Models\Invoice;
use App\Models\Property;
use App\Models\Room;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class BusinessFeaturesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    public function test_admin_and_owner_can_view_printable_invoice_receipt_and_other_tenant_cannot(): void
    {
        $admin = User::where('email', 'admin@kost.test')->firstOrFail();
        $tenant = User::where('email', 'penghuni@kost.test')->firstOrFail();
        $otherTenant = User::factory()->create(['role' => User::ROLE_TENANT]);
        $room = Room::where('status', Room::STATUS_AVAILABLE)->firstOrFail();

        $contract = Contract::create([
            'user_id' => $tenant->id,
            'room_id' => $room->id,
            'start_date' => now()->subMonth()->toDateString(),
            'end_date' => now()->addMonths(11)->toDateString(),
            'due_day' => 5,
            'emergency_contact' => '081234567890',
            'status' => Contract::STATUS_ACTIVE,
        ]);

        $invoice = Invoice::create([
            'contract_id' => $contract->id,
            'invoice_number' => 'INV-RECEIPT-001',
            'billing_month' => now()->startOfMonth(),
            'base_amount' => 1500000,
            'additional_fee' => 100000,
            'additional_note' => 'Listrik token',
            'total_amount' => 1600000,
            'due_date' => now()->addDays(3)->toDateString(),
            'status' => Invoice::STATUS_PAID,
            'paid_at' => now(),
        ]);

        $this->actingAs($admin)
            ->get(route('admin.invoices.receipt', $invoice))
            ->assertOk()
            ->assertSee('INV-RECEIPT-001')
            ->assertSee('Listrik token')
            ->assertSee('LUNAS');

        $this->actingAs($tenant)
            ->get(route('tenant.invoices.receipt', $invoice))
            ->assertOk()
            ->assertSee('INV-RECEIPT-001')
            ->assertSee('Rp 1.600.000');

        $this->actingAs($otherTenant)
            ->get(route('tenant.invoices.receipt', $invoice))
            ->assertNotFound();
    }

    public function test_contracts_expire_sends_whatsapp_reminder_once_per_day(): void
    {
        config()->set('whatsapp.token', 'test-fonnte-token');
        config()->set('whatsapp.enabled', true);

        Http::fake(['*fonnte*' => Http::response(['status' => true], 200)]);

        $tenant = User::factory()->create([
            'role' => User::ROLE_TENANT,
            'phone' => '081234567890',
        ]);
        $property = Property::firstOrFail();
        $room = Room::create([
            'property_id' => $property->id,
            'room_number' => 'WA-01',
            'type' => 'Standard',
            'price_monthly' => 1500000,
            'status' => Room::STATUS_OCCUPIED,
        ]);

        Contract::create([
            'user_id' => $tenant->id,
            'room_id' => $room->id,
            'start_date' => now()->subMonths(6)->toDateString(),
            'end_date' => now()->addDays(7)->toDateString(),
            'due_day' => 5,
            'emergency_contact' => '081234567890',
            'status' => Contract::STATUS_ACTIVE,
        ]);

        $this->artisan('contracts:expire')->assertSuccessful();
        $this->artisan('contracts:expire')->assertSuccessful();

        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => str_contains($request['message'], 'WA-01') && str_contains($request['message'], '7 hari lagi'));
    }

    public function test_admin_dashboard_displays_six_month_cashflow_chart(): void
    {
        $admin = User::where('email', 'admin@kost.test')->firstOrFail();

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Tren arus kas 6 bulan terakhir')
            ->assertViewHas('monthlyCashflow', fn ($series) => $series->count() === 6);
    }
}
