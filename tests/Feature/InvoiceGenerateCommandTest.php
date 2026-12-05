<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Contract;
use App\Models\Invoice;
use App\Models\Room;
use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class InvoiceGenerateCommandTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    public function test_command_generates_invoices_for_active_contracts_and_is_idempotent(): void
    {
        $tenant = User::factory()->create(['role' => User::ROLE_TENANT]);
        $room = Room::where('status', Room::STATUS_AVAILABLE)->firstOrFail();

        Contract::create([
            'user_id' => $tenant->id,
            'room_id' => $room->id,
            'start_date' => now()->subMonth()->toDateString(),
            'end_date' => now()->addYear()->toDateString(),
            'due_day' => 5,
            'emergency_contact' => '08123456789',
            'status' => Contract::STATUS_ACTIVE,
        ]);

        $targetMonth = now()->addMonth()->format('Y-m');
        $activeCount = Contract::where('status', Contract::STATUS_ACTIVE)->count();

        $this->artisan('invoices:generate', ['--month' => $targetMonth])
            ->expectsOutputToContain("{$activeCount} tagihan baru dibuat, 0 tagihan dilewati")
            ->assertSuccessful();

        $this->assertSame(
            $activeCount,
            Invoice::whereDate('billing_month', $targetMonth.'-01')->count(),
        );

        $this->assertDatabaseHas('audit_logs', [
            'event' => AuditLog::EVENT_INVOICE_GENERATED,
            'user_id' => null,
        ]);

        // Re-running for the same month skips existing invoices.
        $this->artisan('invoices:generate', ['--month' => $targetMonth])
            ->expectsOutputToContain("0 tagihan baru dibuat, {$activeCount} tagihan dilewati")
            ->assertSuccessful();
    }

    public function test_database_rejects_duplicate_invoice_for_same_contract_and_billing_month(): void
    {
        $tenant = User::factory()->create(['role' => User::ROLE_TENANT]);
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

        $attributes = [
            'contract_id' => $contract->id,
            'billing_month' => now()->startOfMonth()->toDateString(),
            'base_amount' => $contract->rent_amount,
            'additional_fee' => 0,
            'total_amount' => $contract->rent_amount,
            'due_date' => now()->day(5)->toDateString(),
            'status' => Invoice::STATUS_UNPAID,
        ];

        Invoice::create($attributes + ['invoice_number' => Invoice::generateInvoiceNumber()]);

        $this->expectException(UniqueConstraintViolationException::class);

        Invoice::create($attributes + ['invoice_number' => Invoice::generateInvoiceNumber()]);
    }

    public function test_generator_skips_invoice_created_by_another_process_during_generation(): void
    {
        $tenant = User::factory()->create(['role' => User::ROLE_TENANT]);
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

        $billingMonth = now()->startOfMonth();

        // Simulate another process (web request or cron) inserting the invoice
        // after the generator's existence check but before its own insert.
        Invoice::creating(function (Invoice $invoice) use ($contract, $billingMonth) {
            static $inserted = false;

            if ($inserted) {
                return;
            }

            $inserted = true;

            DB::table('invoices')->insert([
                'contract_id' => $contract->id,
                'invoice_number' => 'INV-RACE-WINNER',
                'billing_month' => $billingMonth->toDateTimeString(),
                'base_amount' => $contract->rent_amount,
                'additional_fee' => 0,
                'total_amount' => $contract->rent_amount,
                'due_date' => $billingMonth->copy()->day(5)->toDateString(),
                'status' => Invoice::STATUS_UNPAID,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        $this->artisan('invoices:generate', ['--month' => $billingMonth->format('Y-m')])
            ->expectsOutputToContain('0 tagihan baru dibuat, 1 tagihan dilewati')
            ->assertSuccessful();

        $this->assertDatabaseCount('invoices', 1);
        $this->assertDatabaseHas('invoices', ['invoice_number' => 'INV-RACE-WINNER']);
    }

    public function test_invoice_uses_rent_locked_in_contract_instead_of_current_room_price(): void
    {
        $tenant = User::factory()->create(['role' => User::ROLE_TENANT]);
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

        // Changing the room price must not silently change an active contract.
        $room->update(['price_monthly' => (float) $room->price_monthly + 500000]);

        $this->artisan('invoices:generate', ['--month' => now()->format('Y-m')])
            ->assertSuccessful();

        $invoice = Invoice::where('contract_id', $contract->id)->firstOrFail();

        $this->assertEquals((float) $contract->rent_amount, (float) $invoice->base_amount);
        $this->assertEquals((float) $contract->rent_amount, (float) $invoice->total_amount);
        $this->assertNotEquals((float) $room->fresh()->price_monthly, (float) $invoice->base_amount);
    }

    public function test_command_skips_contracts_that_start_after_the_billing_month(): void
    {
        $tenant = User::factory()->create(['role' => User::ROLE_TENANT]);
        $room = Room::where('status', Room::STATUS_AVAILABLE)->firstOrFail();

        Contract::create([
            'user_id' => $tenant->id,
            'room_id' => $room->id,
            'start_date' => now()->addMonths(5)->startOfMonth()->toDateString(),
            'end_date' => now()->addMonths(10)->endOfMonth()->toDateString(),
            'due_day' => 5,
            'emergency_contact' => '08123456789',
            'status' => Contract::STATUS_ACTIVE,
        ]);

        $this->artisan('invoices:generate', ['--month' => now()->format('Y-m')])
            ->expectsOutputToContain('0 tagihan baru dibuat, 0 tagihan dilewati')
            ->assertSuccessful();

        $this->assertDatabaseCount('invoices', 0);
    }

    public function test_command_skips_contracts_that_ended_before_the_billing_month(): void
    {
        $tenant = User::factory()->create(['role' => User::ROLE_TENANT]);
        $room = Room::where('status', Room::STATUS_AVAILABLE)->firstOrFail();

        Contract::create([
            'user_id' => $tenant->id,
            'room_id' => $room->id,
            'start_date' => now()->subMonths(5)->startOfMonth()->toDateString(),
            'end_date' => now()->subMonth()->endOfMonth()->toDateString(),
            'due_day' => 5,
            'emergency_contact' => '08123456789',
            'status' => Contract::STATUS_ACTIVE,
        ]);

        $this->artisan('invoices:generate', ['--month' => now()->format('Y-m')])
            ->expectsOutputToContain('0 tagihan baru dibuat, 0 tagihan dilewati')
            ->assertSuccessful();

        $this->assertDatabaseCount('invoices', 0);
    }

    public function test_command_bills_contracts_that_overlap_the_billing_month(): void
    {
        $tenant = User::factory()->create(['role' => User::ROLE_TENANT]);
        $room = Room::where('status', Room::STATUS_AVAILABLE)->firstOrFail();

        Contract::create([
            'user_id' => $tenant->id,
            'room_id' => $room->id,
            'start_date' => now()->subMonths(2)->startOfMonth()->toDateString(),
            'end_date' => now()->endOfMonth()->toDateString(),
            'due_day' => 5,
            'emergency_contact' => '08123456789',
            'status' => Contract::STATUS_ACTIVE,
        ]);

        $this->artisan('invoices:generate', ['--month' => now()->format('Y-m')])
            ->expectsOutputToContain('1 tagihan baru dibuat, 0 tagihan dilewati')
            ->assertSuccessful();

        $this->assertDatabaseCount('invoices', 1);
    }

    public function test_command_defaults_to_current_month(): void
    {
        $this->artisan('invoices:generate')
            ->expectsOutputToContain(now()->translatedFormat('F Y'))
            ->assertSuccessful();
    }

    public function test_command_rejects_invalid_month_format(): void
    {
        $this->artisan('invoices:generate', ['--month' => '2026-13'])
            ->expectsOutputToContain('Format --month tidak valid')
            ->assertFailed();
    }

    public function test_scheduler_registers_invoices_generate_on_first_of_month(): void
    {
        $events = collect(app(Schedule::class)->events());

        $event = $events->first(fn ($item) => str_contains((string) $item->command, 'invoices:generate'));

        $this->assertNotNull($event);
        $this->assertSame('10 0 1 * *', $event->expression);
        $this->assertTrue($event->withoutOverlapping);
    }
}
