<?php

namespace Tests\Feature;

use App\Models\Contract;
use App\Models\Invoice;
use App\Models\Room;
use App\Models\User;
use App\Notifications\AppNotification;
use App\Services\InvoiceGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class RoomMoveInvoiceTest extends TestCase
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
            'start_date' => now()->startOfMonth()->toDateString(),
            'end_date' => now()->addMonths(11)->toDateString(),
            'due_day' => 5,
            'emergency_contact' => '081234567890',
            'status' => Contract::STATUS_ACTIVE,
        ]);
    }

    private function invoice(Contract $contract, string $billingMonth, string $start, string $end): Invoice
    {
        $rent = $contract->rent();

        return Invoice::create([
            'contract_id' => $contract->id,
            'invoice_number' => Invoice::generateInvoiceNumber(),
            'billing_month' => $billingMonth,
            'period_start' => $start,
            'period_end' => $end,
            'is_prorated' => false,
            'proration_days' => null,
            'base_amount' => $rent,
            'additional_fee' => 0,
            'total_amount' => $rent,
            'amount_paid' => 0,
            'due_date' => $start,
            'status' => Invoice::STATUS_UNPAID,
        ]);
    }

    private function moveTo(Room $target, Contract $contract)
    {
        return $this->actingAs($this->admin())->put(route('admin.contracts.update', $contract), [
            'room_id' => $target->id,
            'start_date' => $contract->start_date->toDateString(),
            'end_date' => $contract->end_date->toDateString(),
            'due_day' => $contract->due_day,
            'monthly_rent' => $contract->rent(),
            'emergency_contact' => $contract->emergency_contact,
        ]);
    }

    public function test_move_prorates_current_month_invoice_and_voids_future_invoices(): void
    {
        $contract = $this->activeContract();
        $target = Room::where('room_number', 'A-02')->firstOrFail();
        $rent = $contract->rent();
        $daysInMonth = now()->daysInMonth;
        $oldDays = now()->day - 1;

        $current = $this->invoice(
            $contract,
            now()->startOfMonth()->toDateString(),
            now()->startOfMonth()->toDateString(),
            now()->endOfMonth()->toDateString(),
        );

        $future = $this->invoice(
            $contract,
            now()->addMonthNoOverflow()->startOfMonth()->toDateString(),
            now()->addMonthNoOverflow()->startOfMonth()->toDateString(),
            now()->addMonthNoOverflow()->endOfMonth()->toDateString(),
        );

        $response = $this->moveTo($target, $contract);
        $response->assertRedirect(route('admin.contracts.index'));

        $contract->refresh();
        $this->assertSame(Contract::STATUS_ENDED, $contract->status);

        $current->refresh();
        $this->assertSame(now()->subDay()->toDateString(), $current->period_end->toDateString());
        $this->assertSame($oldDays, $current->proration_days);
        $this->assertTrue($current->is_prorated);
        $this->assertEqualsWithDelta($rent * $oldDays / $daysInMonth, (float) $current->base_amount, 0.02);
        $this->assertEqualsWithDelta((float) $current->base_amount, (float) $current->total_amount, 0.02);
        $this->assertContains($current->status, Invoice::PAYABLE_STATUSES);
        $this->assertNull($current->midtrans_order_id);

        $future->refresh();
        $this->assertSame(Invoice::STATUS_VOID, $future->status);
        $this->assertNotNull($future->voided_at);
        $this->assertStringContainsString('Pindah kamar', (string) $future->cancellation_reason);

        $newContract = Contract::where('user_id', $this->tenant()->id)
            ->where('room_id', $target->id)
            ->where('status', Contract::STATUS_ACTIVE)
            ->firstOrFail();

        // Saat tagihan bulan berjalan digenerate ulang, kontrak baru hanya
        // menagih hari-hari setelah pindah sehingga totalnya tidak dobel.
        app(InvoiceGenerator::class)->generate(now()->format('Y-m'));

        $newInvoice = Invoice::where('contract_id', $newContract->id)
            ->whereDate('billing_month', now()->startOfMonth()->toDateString())
            ->firstOrFail();

        $newDays = $daysInMonth - $oldDays;
        $this->assertSame(now()->toDateString(), $newInvoice->period_start->toDateString());
        $this->assertSame($newDays, $newInvoice->proration_days);
        $this->assertEqualsWithDelta($rent * $newDays / $daysInMonth, (float) $newInvoice->base_amount, 0.02);
        $this->assertEqualsWithDelta($rent, (float) $current->base_amount + (float) $newInvoice->base_amount, 0.05);
    }

    public function test_move_is_blocked_when_move_month_invoice_has_payment(): void
    {
        $contract = $this->activeContract();
        $target = Room::where('room_number', 'A-02')->firstOrFail();
        $roomStatus = $contract->room->status;

        $invoice = $this->invoice(
            $contract,
            now()->startOfMonth()->toDateString(),
            now()->startOfMonth()->toDateString(),
            now()->endOfMonth()->toDateString(),
        );
        $invoice->update([
            'status' => Invoice::STATUS_PARTIAL,
            'amount_paid' => 100000,
        ]);

        $response = $this->moveTo($target, $contract);
        $response->assertSessionHas('error');

        $contract->refresh();
        $invoice->refresh();

        $this->assertSame(Contract::STATUS_ACTIVE, $contract->status);
        $this->assertSame($contract->room_id, Room::where('room_number', 'A-01')->value('id'));
        $this->assertSame(Invoice::STATUS_PARTIAL, $invoice->status);
        $this->assertEquals(100000, (float) $invoice->amount_paid);
        $this->assertSame(Room::STATUS_AVAILABLE, $target->fresh()->status);
        $this->assertSame($roomStatus, $contract->room->fresh()->status);
    }

    public function test_move_on_first_day_voids_the_old_month_invoice(): void
    {
        $this->travelTo(now()->startOfMonth()->setTime(10, 0));

        $contract = $this->activeContract();
        $target = Room::where('room_number', 'A-02')->firstOrFail();

        $invoice = $this->invoice(
            $contract,
            now()->startOfMonth()->toDateString(),
            now()->startOfMonth()->toDateString(),
            now()->endOfMonth()->toDateString(),
        );

        $this->moveTo($target, $contract)->assertRedirect(route('admin.contracts.index'));

        $invoice->refresh();

        $this->assertSame(Invoice::STATUS_VOID, $invoice->status);
        $this->assertNotNull($invoice->voided_at);
        $this->assertSame(
            Contract::STATUS_ACTIVE,
            Contract::where('user_id', $this->tenant()->id)
                ->where('room_id', $target->id)
                ->value('status'),
        );

        $this->travelBack();
    }

    public function test_move_notifies_tenant_about_adjusted_and_voided_invoices(): void
    {
        Notification::fake();

        $contract = $this->activeContract();
        $target = Room::where('room_number', 'A-02')->firstOrFail();
        $tenant = $this->tenant();

        $current = $this->invoice(
            $contract,
            now()->startOfMonth()->toDateString(),
            now()->startOfMonth()->toDateString(),
            now()->endOfMonth()->toDateString(),
        );

        $future = $this->invoice(
            $contract,
            now()->addMonthNoOverflow()->startOfMonth()->toDateString(),
            now()->addMonthNoOverflow()->startOfMonth()->toDateString(),
            now()->addMonthNoOverflow()->endOfMonth()->toDateString(),
        );

        $this->moveTo($target, $contract)->assertRedirect(route('admin.contracts.index'));

        Notification::assertSentTo(
            $tenant,
            AppNotification::class,
            function (AppNotification $notification) use ($current, $future): bool {
                return ($notification->meta['kind'] ?? null) === 'invoice.adjusted'
                    && $notification->mail === true
                    && str_contains($notification->message, $current->invoice_number)
                    && str_contains($notification->message, $future->invoice_number)
                    && str_contains($notification->message, 'pindah kamar');
            },
        );
    }
}
