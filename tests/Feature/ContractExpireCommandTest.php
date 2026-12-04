<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Contract;
use App\Models\Property;
use App\Models\Room;
use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ContractExpireCommandTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    private function makeContract(string $endDate): Contract
    {
        static $roomCounter = 1;

        $tenant = User::factory()->create(['role' => User::ROLE_TENANT]);
        $property = Property::firstOrFail();
        $room = Room::create([
            'property_id' => $property->id,
            'room_number' => 'T-'.str_pad((string) $roomCounter++, 3, '0', STR_PAD_LEFT),
            'type' => 'Standard',
            'price_monthly' => 1500000,
            'status' => Room::STATUS_OCCUPIED,
        ]);

        return Contract::create([
            'user_id' => $tenant->id,
            'room_id' => $room->id,
            'start_date' => now()->subMonths(6)->toDateString(),
            'end_date' => $endDate,
            'due_day' => 5,
            'emergency_contact' => '08123456789',
            'status' => Contract::STATUS_ACTIVE,
        ]);
    }

    public function test_command_expires_past_due_contracts_frees_room_and_notifies_tenant_and_admin(): void
    {
        $expired = $this->makeContract(now()->subDay()->toDateString());
        $endingToday = $this->makeContract(now()->toDateString());

        $admin = User::where('role', User::ROLE_ADMIN)->firstOrFail();

        $this->artisan('contracts:expire')
            ->expectsOutputToContain('1 diakhiri, 0 pengingat H-30/H-7/H-1 dikirim')
            ->assertSuccessful();

        $this->assertSame(Contract::STATUS_ENDED, $expired->fresh()->status);
        $this->assertSame(Room::STATUS_AVAILABLE, $expired->room->fresh()->status);

        $this->assertSame(Contract::STATUS_ACTIVE, $endingToday->fresh()->status);
        $this->assertSame(Room::STATUS_OCCUPIED, $endingToday->room->fresh()->status);

        $this->assertDatabaseHas('audit_logs', [
            'event' => AuditLog::EVENT_CONTRACT_ENDED,
            'auditable_type' => Contract::class,
            'auditable_id' => $expired->id,
            'user_id' => null,
        ]);

        $this->assertSame(
            1,
            $expired->user->notifications()->where('data->kind', 'contract.expired')->count(),
        );
        $this->assertSame(
            1,
            $admin->notifications()
                ->where('data->kind', 'contract.expired')
                ->where('data->contract_id', $expired->id)
                ->count(),
        );
    }

    public function test_command_sends_h30_h7_h1_reminders_idempotently(): void
    {
        $h30 = $this->makeContract(now()->addDays(30)->toDateString());
        $h7 = $this->makeContract(now()->addDays(7)->toDateString());
        $h1 = $this->makeContract(now()->addDay()->toDateString());
        $h15 = $this->makeContract(now()->addDays(15)->toDateString());

        $admin = User::where('role', User::ROLE_ADMIN)->firstOrFail();

        $this->artisan('contracts:expire')
            ->expectsOutputToContain('0 diakhiri, 3 pengingat H-30/H-7/H-1 dikirim')
            ->assertSuccessful();

        foreach ([[$h30, 30], [$h7, 7], [$h1, 1]] as [$contract, $days]) {
            $this->assertSame(
                1,
                $contract->user->notifications()
                    ->where('data->kind', 'contract.expiring')
                    ->where('data->days', $days)
                    ->count(),
            );
            $this->assertSame(
                1,
                $admin->notifications()
                    ->where('data->kind', 'contract.expiring')
                    ->where('data->contract_id', $contract->id)
                    ->where('data->days', $days)
                    ->count(),
            );
        }

        $this->assertSame(0, $h15->user->notifications()->count());

        // Re-running on the same day must not duplicate notifications.
        $this->artisan('contracts:expire')->assertSuccessful();

        $this->assertSame(1, $h7->user->notifications()->where('data->kind', 'contract.expiring')->count());
        $this->assertSame(
            1,
            $admin->notifications()
                ->where('data->kind', 'contract.expiring')
                ->where('data->contract_id', $h7->id)
                ->count(),
        );
    }

    public function test_scheduler_registers_contracts_expire_daily(): void
    {
        $events = collect(app(Schedule::class)->events());

        $event = $events->first(fn ($item) => str_contains((string) $item->command, 'contracts:expire'));

        $this->assertNotNull($event);
        $this->assertSame('1 0 * * *', $event->expression);
        $this->assertTrue($event->withoutOverlapping);
    }
}
