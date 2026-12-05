<?php

namespace Tests\Feature;

use App\Models\Contract;
use App\Models\Invoice;
use App\Models\Room;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class InvoiceOverdueTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    private function makeInvoice(array $overrides = []): Invoice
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

        return Invoice::create(array_merge([
            'contract_id' => $contract->id,
            'invoice_number' => Invoice::generateInvoiceNumber(),
            'billing_month' => now()->startOfMonth(),
            'base_amount' => 1500000,
            'additional_fee' => 0,
            'total_amount' => 1500000,
            'due_date' => now()->subDay()->toDateString(),
            'status' => Invoice::STATUS_UNPAID,
        ], $overrides));
    }

    public function test_command_marks_unpaid_past_due_invoices_as_overdue(): void
    {
        $overdue = $this->makeInvoice(['due_date' => now()->subDay()->toDateString(), 'status' => Invoice::STATUS_UNPAID]);
        $dueToday = $this->makeInvoice(['due_date' => now()->toDateString(), 'status' => Invoice::STATUS_UNPAID]);
        $paid = $this->makeInvoice(['due_date' => now()->subDays(2)->toDateString(), 'status' => Invoice::STATUS_PAID, 'paid_at' => now()]);

        $this->artisan('invoices:mark-overdue')
            ->expectsOutputToContain('1 tagihan diperbarui')
            ->assertSuccessful();

        $this->assertSame(Invoice::STATUS_OVERDUE, $overdue->fresh()->status);
        $this->assertSame(Invoice::STATUS_UNPAID, $dueToday->fresh()->status);
        $this->assertSame(Invoice::STATUS_PAID, $paid->fresh()->status);
    }

    public function test_dashboard_does_not_treat_invoices_due_today_as_overdue(): void
    {
        $pastDue = $this->makeInvoice(['due_date' => now()->subDay()->toDateString()]);
        $dueToday = $this->makeInvoice(['due_date' => now()->toDateString()]);

        $this->actingAs(User::where('email', 'admin@kost.test')->firstOrFail())
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertViewHas('overdueInvoices', function ($invoices) use ($pastDue, $dueToday) {
                $ids = $invoices->pluck('id');

                return $ids->contains($pastDue->id) && ! $ids->contains($dueToday->id);
            });
    }

    public function test_command_is_idempotent_for_already_overdue_invoices(): void
    {
        $invoice = $this->makeInvoice(['status' => Invoice::STATUS_OVERDUE, 'due_date' => now()->subDays(5)->toDateString()]);

        $this->artisan('invoices:mark-overdue')->assertSuccessful();
        $this->artisan('invoices:mark-overdue')->assertSuccessful();

        $this->assertSame(Invoice::STATUS_OVERDUE, $invoice->fresh()->status);
    }

    public function test_reminder_command_includes_overdue_invoices_due_on_target_date(): void
    {
        config()->set('whatsapp.token', 'test-fonnte-token');
        config()->set('whatsapp.enabled', true);

        Http::fake(['*fonnte*' => Http::response(['status' => true], 200)]);

        $this->makeInvoice([
            'status' => Invoice::STATUS_OVERDUE,
            'due_date' => now()->addDays(3)->toDateString(),
        ]);

        $this->artisan('invoices:remind --days=3')
            ->expectsOutputToContain('1 tagihan ditemukan')
            ->assertSuccessful();

        Http::assertSentCount(1);
    }
}
