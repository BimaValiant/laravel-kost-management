<?php

namespace Tests\Feature;

use App\Models\Contract;
use App\Models\Invoice;
use App\Models\Room;
use App\Models\User;
use App\Notifications\AppNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class ContractEndInvoiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    protected function tearDown(): void
    {
        $this->travelBack();

        parent::tearDown();
    }

    private function tenant(): User
    {
        return User::where('email', 'penghuni@kost.test')->firstOrFail();
    }

    private function admin(): User
    {
        return User::where('email', 'admin@kost.test')->firstOrFail();
    }

    private function activeContract(string $endDate): Contract
    {
        $room = Room::where('room_number', 'A-01')->firstOrFail();

        return Contract::create([
            'user_id' => $this->tenant()->id,
            'room_id' => $room->id,
            'start_date' => now()->startOfMonth()->toDateString(),
            'end_date' => $endDate,
            'due_day' => 5,
            'emergency_contact' => '081234567890',
            'status' => Contract::STATUS_ACTIVE,
        ]);
    }

    private function invoice(
        Contract $contract,
        string $billingMonth,
        string $start,
        string $end,
        string $status = Invoice::STATUS_UNPAID,
        float $amountPaid = 0,
    ): Invoice {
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
            'amount_paid' => $amountPaid,
            'due_date' => $start,
            'status' => $status,
            'paid_at' => $status === Invoice::STATUS_PAID ? now() : null,
        ]);
    }

    public function test_manual_checkout_prorates_current_invoice_and_voids_future_invoices(): void
    {
        Notification::fake();
        $this->travelTo(now()->startOfMonth()->addDays(14)->setTime(10, 0));

        $contract = $this->activeContract(now()->addMonths(11)->toDateString());
        $tenant = $this->tenant();
        $rent = $contract->rent();
        $daysInMonth = now()->daysInMonth;
        $occupiedDays = now()->day;

        $current = $this->invoice(
            $contract,
            now()->startOfMonth()->toDateString(),
            now()->startOfMonth()->toDateString(),
            now()->endOfMonth()->toDateString(),
        );

        $next = $this->invoice(
            $contract,
            now()->addMonthNoOverflow()->startOfMonth()->toDateString(),
            now()->addMonthNoOverflow()->startOfMonth()->toDateString(),
            now()->addMonthNoOverflow()->endOfMonth()->toDateString(),
        );

        $paidLater = $this->invoice(
            $contract,
            now()->addMonthsNoOverflow(2)->startOfMonth()->toDateString(),
            now()->addMonthsNoOverflow(2)->startOfMonth()->toDateString(),
            now()->addMonthsNoOverflow(2)->endOfMonth()->toDateString(),
            Invoice::STATUS_PAID,
            $rent,
        );

        $this->actingAs($this->admin())
            ->patch(route('admin.contracts.end', $contract))
            ->assertRedirect();

        $contract->refresh();
        $this->assertSame(Contract::STATUS_ENDED, $contract->status);
        $this->assertSame(Room::STATUS_AVAILABLE, $contract->room->fresh()->status);

        $current->refresh();
        $this->assertSame(now()->toDateString(), $current->period_end->toDateString());
        $this->assertSame($occupiedDays, $current->proration_days);
        $this->assertTrue($current->is_prorated);
        $this->assertEqualsWithDelta($rent * $occupiedDays / $daysInMonth, (float) $current->base_amount, 0.02);
        $this->assertContains($current->status, Invoice::PAYABLE_STATUSES);

        $next->refresh();
        $this->assertSame(Invoice::STATUS_VOID, $next->status);
        $this->assertNotNull($next->voided_at);
        $this->assertStringContainsString('Kontrak diakhiri', (string) $next->cancellation_reason);

        // Tagihan yang sudah dibayar tidak boleh diubah otomatis.
        $paidLater->refresh();
        $this->assertSame(Invoice::STATUS_PAID, $paidLater->status);
        $this->assertEquals($rent, (float) $paidLater->amount_paid);
        $this->assertNull($paidLater->voided_at);

        Notification::assertSentTo(
            $tenant,
            AppNotification::class,
            function (AppNotification $notification) use ($current, $next, $paidLater): bool {
                return ($notification->meta['kind'] ?? null) === 'invoice.adjusted'
                    && str_contains($notification->message, $current->invoice_number)
                    && str_contains($notification->message, $next->invoice_number)
                    && ! str_contains($notification->message, $paidLater->invoice_number);
            },
        );
    }

    public function test_expiry_command_uses_contract_end_date_and_voids_future_invoices(): void
    {
        Notification::fake();
        $this->travelTo(now()->startOfMonth()->addDays(14)->setTime(10, 0));

        $endDate = now()->subDays(2); // tanggal 13, masih di bulan berjalan
        $contract = $this->activeContract($endDate->toDateString());
        $tenant = $this->tenant();
        $rent = $contract->rent();
        $daysInMonth = now()->daysInMonth;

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

        $this->artisan('contracts:expire')->assertSuccessful();

        $contract->refresh();
        $this->assertSame(Contract::STATUS_ENDED, $contract->status);

        $current->refresh();
        $this->assertSame($endDate->toDateString(), $current->period_end->toDateString());
        $this->assertSame($endDate->day, $current->proration_days);
        $this->assertEqualsWithDelta($rent * $endDate->day / $daysInMonth, (float) $current->base_amount, 0.02);

        $future->refresh();
        $this->assertSame(Invoice::STATUS_VOID, $future->status);

        Notification::assertSentTo(
            $tenant,
            AppNotification::class,
            function (AppNotification $notification) use ($current, $future): bool {
                return ($notification->meta['kind'] ?? null) === 'invoice.adjusted'
                    && str_contains($notification->message, $current->invoice_number)
                    && str_contains($notification->message, $future->invoice_number);
            },
        );
    }
}
