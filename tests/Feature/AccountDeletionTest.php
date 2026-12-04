<?php

namespace Tests\Feature;

use App\Models\Contract;
use App\Models\Invoice;
use App\Models\Room;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccountDeletionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    public function test_tenant_with_active_contract_cannot_delete_account(): void
    {
        $tenant = User::where('email', 'penghuni@kost.test')->firstOrFail();
        $room = Room::where('room_number', 'A-01')->firstOrFail();

        $contract = Contract::create([
            'user_id' => $tenant->id,
            'room_id' => $room->id,
            'start_date' => now()->subMonth(),
            'end_date' => now()->addMonths(11),
            'due_day' => 5,
            'emergency_contact' => '081234567890',
            'status' => Contract::STATUS_ACTIVE,
        ]);

        $response = $this->actingAs($tenant)->delete(route('profile.destroy'), [
            'password' => 'password',
        ]);

        $response
            ->assertRedirect(route('profile.edit'))
            ->assertSessionHasErrorsIn('userDeletion', 'password')
            ->assertSessionHas('error');

        $this->assertNotNull($tenant->fresh());
        $this->assertDatabaseHas('contracts', ['id' => $contract->id]);
        $this->assertSame(Room::STATUS_OCCUPIED, $room->fresh()->status);
    }

    public function test_tenant_with_contract_history_cannot_delete_account_or_financial_records(): void
    {
        $tenant = User::where('email', 'penghuni@kost.test')->firstOrFail();
        $room = Room::where('room_number', 'A-02')->firstOrFail();

        $contract = Contract::create([
            'user_id' => $tenant->id,
            'room_id' => $room->id,
            'start_date' => now()->subYear(),
            'end_date' => now()->subMonth(),
            'due_day' => 5,
            'emergency_contact' => '081234567890',
            'status' => Contract::STATUS_ENDED,
        ]);

        $invoice = Invoice::create([
            'contract_id' => $contract->id,
            'invoice_number' => 'INV-TEST-0001',
            'billing_month' => now()->subMonth()->startOfMonth(),
            'base_amount' => $room->price_monthly,
            'additional_fee' => 0,
            'total_amount' => $room->price_monthly,
            'due_date' => now()->subMonth()->day(10),
            'status' => Invoice::STATUS_PAID,
            'paid_at' => now()->subMonth(),
        ]);

        $this->actingAs($tenant)
            ->delete(route('profile.destroy'), ['password' => 'password'])
            ->assertRedirect(route('profile.edit'))
            ->assertSessionHasErrorsIn('userDeletion', 'password');

        $this->assertNotNull($tenant->fresh());
        $this->assertDatabaseHas('contracts', ['id' => $contract->id]);
        $this->assertDatabaseHas('invoices', ['id' => $invoice->id]);
    }

    public function test_tenant_without_contract_can_delete_account(): void
    {
        $tenant = User::factory()->create(['role' => User::ROLE_TENANT]);

        $this->actingAs($tenant)
            ->delete(route('profile.destroy'), ['password' => 'password'])
            ->assertRedirect('/');

        $this->assertNull($tenant->fresh());
    }
}
