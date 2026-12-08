<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Complaint;
use App\Models\Contract;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\Property;
use App\Models\Room;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminUxFilterTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_tenant_index_filters_by_search_and_contract_status(): void
    {
        $admin = User::where('email', 'admin@kost.test')->firstOrFail();
        $this->actingAs($admin);

        $this->get(route('admin.tenants.index', ['search' => 'penghuni']))
            ->assertOk()
            ->assertSee('penghuni@kost.test');

        $this->get(route('admin.tenants.index', ['contract_status' => 'none']))
            ->assertOk();
    }

    public function test_contract_edit_moves_room_and_keeps_status_guardrail(): void
    {
        $admin = User::where('email', 'admin@kost.test')->firstOrFail();
        $tenant = User::factory()->create(['role' => User::ROLE_TENANT]);
        $roomA = Room::where('status', Room::STATUS_AVAILABLE)->firstOrFail();
        $roomB = Room::where('status', Room::STATUS_AVAILABLE)->where('id', '!=', $roomA->id)->firstOrFail();

        $contract = Contract::create([
            'user_id' => $tenant->id,
            'room_id' => $roomA->id,
            'start_date' => now()->subMonth()->toDateString(),
            'end_date' => now()->addMonth()->toDateString(),
            'due_day' => 5,
            'emergency_contact' => '08123456789',
            'status' => Contract::STATUS_ACTIVE,
        ]);
        $roomA->update(['status' => Room::STATUS_OCCUPIED]);

        $this->actingAs($admin)
            ->get(route('admin.contracts.edit', $contract))
            ->assertOk()
            ->assertSee('name="room_id"', false)
            ->assertSee('Siklus kontrak otomatis');

        $this->actingAs($admin)
            ->put(route('admin.contracts.update', $contract), [
                'room_id' => $roomB->id,
                'status' => Contract::STATUS_ENDED, // still ignored
                'start_date' => now()->subMonth()->toDateString(),
                'end_date' => now()->addMonths(2)->toDateString(),
                'due_day' => 10,
                'emergency_contact' => '08999999999',
            ])
            ->assertRedirect(route('admin.contracts.index'));

        $contract->refresh();

        // Kontrak lama ditutup, bukan sekadar diganti room_id-nya.
        $this->assertSame($roomA->id, $contract->room_id);
        $this->assertSame(Contract::STATUS_ENDED, $contract->status);
        $this->assertSame(now()->toDateString(), $contract->end_date->toDateString());

        $newContract = Contract::where('user_id', $tenant->id)
            ->where('room_id', $roomB->id)
            ->where('status', Contract::STATUS_ACTIVE)
            ->firstOrFail();

        $this->assertSame(10, $newContract->due_day);
        $this->assertSame('08999999999', $newContract->emergency_contact);
        $this->assertEquals((float) $roomB->price_monthly, (float) $newContract->monthly_rent);

        $this->assertSame(Room::STATUS_AVAILABLE, $roomA->fresh()->status);
        $this->assertSame(Room::STATUS_OCCUPIED, $roomB->fresh()->status);
        $this->assertDatabaseHas('audit_logs', ['event' => AuditLog::EVENT_CONTRACT_MOVED]);
    }

    public function test_invoice_index_supports_search_and_pagination(): void
    {
        $admin = User::where('email', 'admin@kost.test')->firstOrFail();
        $tenant = User::factory()->create(['role' => User::ROLE_TENANT, 'name' => 'Budi Filter']);
        $room = Room::where('status', Room::STATUS_AVAILABLE)->firstOrFail();
        $contract = Contract::create([
            'user_id' => $tenant->id,
            'room_id' => $room->id,
            'start_date' => now()->subMonth()->toDateString(),
            'end_date' => now()->addYear()->toDateString(),
            'due_day' => 5,
            'emergency_contact' => '08123456789',
            'status' => Contract::STATUS_ACTIVE,
        ]);

        Invoice::create([
            'contract_id' => $contract->id,
            'invoice_number' => Invoice::generateInvoiceNumber(),
            'billing_month' => now()->startOfMonth(),
            'base_amount' => 1000000,
            'additional_fee' => 0,
            'total_amount' => 1000000,
            'due_date' => now()->addDays(5),
            'status' => Invoice::STATUS_UNPAID,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.invoices.index', ['month' => now()->format('Y-m'), 'search' => 'Budi']))
            ->assertOk()
            ->assertSee('Budi Filter');
    }

    public function test_invoice_index_can_filter_arbitrary_past_and_future_months(): void
    {
        $admin = User::where('email', 'admin@kost.test')->firstOrFail();
        $tenant = User::factory()->create(['role' => User::ROLE_TENANT]);
        $room = Room::where('status', Room::STATUS_AVAILABLE)->firstOrFail();
        $contract = Contract::create([
            'user_id' => $tenant->id,
            'room_id' => $room->id,
            'start_date' => now()->subYears(2)->toDateString(),
            'end_date' => now()->addYear()->toDateString(),
            'due_day' => 5,
            'emergency_contact' => '08123456789',
            'status' => Contract::STATUS_ACTIVE,
        ]);

        $pastMonth = now()->startOfMonth()->subMonths(18);
        $futureMonth = now()->startOfMonth()->addMonths(6);

        $pastInvoice = Invoice::create([
            'contract_id' => $contract->id,
            'invoice_number' => Invoice::generateInvoiceNumber(),
            'billing_month' => $pastMonth,
            'base_amount' => 1000000,
            'additional_fee' => 0,
            'total_amount' => 1000000,
            'due_date' => $pastMonth->copy()->addDays(5),
            'status' => Invoice::STATUS_UNPAID,
        ]);
        $futureInvoice = Invoice::create([
            'contract_id' => $contract->id,
            'invoice_number' => Invoice::generateInvoiceNumber(),
            'billing_month' => $futureMonth,
            'base_amount' => 1000000,
            'additional_fee' => 0,
            'total_amount' => 1000000,
            'due_date' => $futureMonth->copy()->addDays(5),
            'status' => Invoice::STATUS_UNPAID,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.invoices.index', ['month' => $pastMonth->format('Y-m')]))
            ->assertOk()
            ->assertSee($pastInvoice->invoice_number)
            ->assertDontSee($futureInvoice->invoice_number);

        $this->actingAs($admin)
            ->get(route('admin.invoices.index', ['month' => $futureMonth->format('Y-m')]))
            ->assertOk()
            ->assertSee($futureInvoice->invoice_number)
            ->assertDontSee($pastInvoice->invoice_number);
    }

    public function test_complaint_index_supports_search_status_and_pagination(): void
    {
        $admin = User::where('email', 'admin@kost.test')->firstOrFail();
        $tenant = User::where('email', 'penghuni@kost.test')->firstOrFail();
        $room = Room::firstOrFail();

        Complaint::create([
            'user_id' => $tenant->id,
            'room_id' => $room->id,
            'title' => 'AC kamar mati',
            'description' => 'AC tidak dingin sejak kemarin.',
            'status' => Complaint::STATUS_PENDING,
        ]);

        for ($i = 1; $i <= 20; $i++) {
            Complaint::create([
                'user_id' => $tenant->id,
                'room_id' => $room->id,
                'title' => 'Komplain massal '.$i,
                'description' => 'Sudah ditangani.',
                'status' => Complaint::STATUS_RESOLVED,
            ]);
        }

        $this->actingAs($admin)
            ->get(route('admin.complaints.index', ['search' => 'AC kamar', 'status' => Complaint::STATUS_PENDING]))
            ->assertOk()
            ->assertSee('AC kamar mati')
            ->assertViewHas('complaints', fn ($complaints) => $complaints->total() === 1);

        $this->actingAs($admin)
            ->get(route('admin.complaints.index', ['status' => Complaint::STATUS_RESOLVED]))
            ->assertOk()
            ->assertViewHas('complaints', fn ($complaints) => $complaints->total() === 20 && $complaints->perPage() === 20);
    }

    public function test_expense_index_supports_search_property_filter_and_pagination(): void
    {
        $admin = User::where('email', 'admin@kost.test')->firstOrFail();
        $property = Property::firstOrFail();
        $otherProperty = Property::create([
            'name' => 'Kontrakan Uji',
            'address' => 'Jl. Uji No. 7',
            'description' => 'Properti untuk pengujian filter.',
        ]);

        Expense::create([
            'property_id' => $property->id,
            'title' => 'Listrik bulan ini',
            'amount' => 250000,
            'expense_date' => now()->toDateString(),
            'category' => 'Utilitas',
        ]);
        Expense::create([
            'property_id' => $otherProperty->id,
            'title' => 'Perbaikan atap',
            'amount' => 500000,
            'expense_date' => now()->toDateString(),
            'category' => 'Maintenance',
        ]);

        for ($i = 1; $i <= 20; $i++) {
            Expense::create([
                'property_id' => $property->id,
                'title' => 'Operasional '.$i,
                'amount' => 10000,
                'expense_date' => now()->toDateString(),
                'category' => 'Operasional',
            ]);
        }

        $this->actingAs($admin)
            ->get(route('admin.expenses.index', ['month' => now()->format('Y-m'), 'search' => 'Listrik']))
            ->assertOk()
            ->assertSee('Listrik bulan ini')
            ->assertViewHas('total', fn ($total) => (float) $total === 250000.0)
            ->assertViewHas('expenses', fn ($expenses) => $expenses->total() === 1);

        $this->actingAs($admin)
            ->get(route('admin.expenses.index', ['month' => now()->format('Y-m'), 'property_id' => $otherProperty->id]))
            ->assertOk()
            ->assertSee('Perbaikan atap')
            ->assertViewHas('total', fn ($total) => (float) $total === 500000.0);

        $this->actingAs($admin)
            ->get(route('admin.expenses.index', ['month' => now()->format('Y-m')]))
            ->assertOk()
            ->assertViewHas('expenses', fn ($expenses) => $expenses->total() === 22 && $expenses->perPage() === 20);
    }

    public function test_property_index_supports_search_and_pagination(): void
    {
        $admin = User::where('email', 'admin@kost.test')->firstOrFail();

        for ($i = 1; $i <= 20; $i++) {
            Property::create([
                'name' => 'Properti Uji '.$i,
                'address' => 'Jl. Uji No. '.$i,
                'description' => 'Properti untuk pengujian pencarian.',
            ]);
        }

        $this->actingAs($admin)
            ->get(route('admin.properties.index', ['search' => 'Properti Uji 7']))
            ->assertOk()
            ->assertSee('Properti Uji 7')
            ->assertViewHas('properties', fn ($properties) => $properties->total() === 1);

        $this->actingAs($admin)
            ->get(route('admin.properties.index'))
            ->assertOk()
            ->assertViewHas('properties', fn ($properties) => $properties->total() === 21 && $properties->perPage() === 20);
    }
}
