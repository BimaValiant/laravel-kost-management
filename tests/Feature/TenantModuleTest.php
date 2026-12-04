<?php

namespace Tests\Feature;

use App\Models\Complaint;
use App\Models\Contract;
use App\Models\Invoice;
use App\Models\Room;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TenantModuleTest extends TestCase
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
            'start_date' => now()->subMonth(),
            'end_date' => now()->addMonths(11),
            'due_day' => 5,
            'emergency_contact' => '081234567890',
            'status' => Contract::STATUS_ACTIVE,
        ]);
    }

    public function test_tenant_portal_is_protected_and_shows_room_and_invoices(): void
    {
        $this->get(route('tenant.dashboard'))->assertRedirect('/login');

        $this->actingAs($this->admin())
            ->get(route('tenant.dashboard'))
            ->assertForbidden();

        $contract = $this->activeContract();

        Invoice::create([
            'contract_id' => $contract->id,
            'invoice_number' => Invoice::generateInvoiceNumber(),
            'billing_month' => now()->startOfMonth(),
            'base_amount' => $contract->room->price_monthly,
            'additional_fee' => 0,
            'total_amount' => $contract->room->price_monthly,
            'due_date' => now()->addDays(3),
            'status' => Invoice::STATUS_UNPAID,
        ]);

        $this->actingAs($this->tenant())
            ->get(route('tenant.dashboard'))
            ->assertOk()
            ->assertSee('Portal Penghuni')
            ->assertSee('A-01')
            ->assertSee('Sisa Masa Sewa')
            ->assertSee('Bayar Sekarang');

        $this->get(route('tenant.invoices.index'))
            ->assertOk()
            ->assertSee('Riwayat Tagihan');
    }

    public function test_tenant_can_report_damage_and_admin_can_update_status(): void
    {
        Storage::fake('public');

        $contract = $this->activeContract();

        $this->actingAs($this->tenant())
            ->post(route('tenant.complaints.store'), [
                'title' => 'AC bocor',
                'description' => 'AC kamar A-01 bocor sejak kemarin.',
                'photo' => UploadedFile::fake()->image('rusak.jpg'),
            ])
            ->assertRedirect(route('tenant.complaints.index'));

        $complaint = Complaint::where('title', 'AC bocor')->firstOrFail();

        $this->assertSame($contract->room_id, $complaint->room_id);
        $this->assertSame(Complaint::STATUS_PENDING, $complaint->status);
        Storage::disk('local')->assertExists($complaint->photo_path);

        $this->get(route('tenant.complaints.index'))
            ->assertOk()
            ->assertSee('AC bocor');

        $this->actingAs($this->admin())
            ->put(route('admin.complaints.update', $complaint), [
                'status' => Complaint::STATUS_IN_PROGRESS,
                'admin_reply' => 'Teknisi akan datang besok.',
            ])
            ->assertRedirect(route('admin.complaints.index'));

        $this->assertSame(Complaint::STATUS_IN_PROGRESS, $complaint->fresh()->status);
        $this->assertSame('Teknisi akan datang besok.', $complaint->fresh()->admin_reply);

        $this->actingAs($this->tenant())
            ->get(route('tenant.complaints.index'))
            ->assertOk()
            ->assertSee('Teknisi akan datang besok.');
    }

    public function test_tenant_without_active_contract_cannot_submit_complaint(): void
    {
        Storage::fake('public');

        $this->actingAs($this->tenant())
            ->post(route('tenant.complaints.store'), [
                'title' => 'Kerusakan',
                'description' => 'Deskripsi kerusakan.',
                'photo' => UploadedFile::fake()->image('rusak.jpg'),
            ])
            ->assertRedirect();

        $this->assertDatabaseMissing('complaints', ['title' => 'Kerusakan']);
    }

    public function test_public_home_shows_only_available_rooms_with_whatsapp_booking_link(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('Katalog Kamar')
            ->assertSee('A-02')
            ->assertSee('A-05')
            ->assertDontSee('A-01')
            ->assertSee('Booking via WhatsApp')
            ->assertSee('wa.me/6281234567890');
    }

    public function test_all_tenant_pages_render(): void
    {
        Storage::fake('public');

        $contract = $this->activeContract();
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

        $this->actingAs($this->tenant());

        foreach ([
            route('tenant.dashboard'),
            route('tenant.invoices.index'),
            route('tenant.complaints.index'),
            route('tenant.complaints.create'),
        ] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_tenant_summary_counts_all_unpaid_and_overdue_invoices(): void
    {
        $contract = $this->activeContract();

        // 6th oldest invoice (outside the 5 most recent on dashboard) is overdue.
        Invoice::create([
            'contract_id' => $contract->id,
            'invoice_number' => 'INV-OLD-OVERDUE',
            'billing_month' => now()->subMonths(6)->startOfMonth(),
            'base_amount' => 1000000,
            'additional_fee' => 0,
            'total_amount' => 1000000,
            'due_date' => now()->subMonths(6)->day(5),
            'status' => Invoice::STATUS_OVERDUE,
        ]);

        // 4 paid invoices in between so the oldest overdue invoice falls outside limit(5).
        foreach (range(2, 5) as $monthsAgo) {
            Invoice::create([
                'contract_id' => $contract->id,
                'invoice_number' => "INV-PAID-{$monthsAgo}",
                'billing_month' => now()->subMonths($monthsAgo)->startOfMonth(),
                'base_amount' => 1000000,
                'additional_fee' => 0,
                'total_amount' => 1000000,
                'due_date' => now()->subMonths($monthsAgo)->day(5),
                'status' => Invoice::STATUS_PAID,
                'paid_at' => now()->subMonths($monthsAgo)->day(4),
            ]);
        }

        // Most recent invoice is unpaid.
        Invoice::create([
            'contract_id' => $contract->id,
            'invoice_number' => 'INV-RECENT-UNPAID',
            'billing_month' => now()->startOfMonth(),
            'base_amount' => 1500000,
            'additional_fee' => 0,
            'total_amount' => 1500000,
            'due_date' => now()->addDays(3),
            'status' => Invoice::STATUS_UNPAID,
        ]);

        $this->actingAs($this->tenant())
            ->get(route('tenant.dashboard'))
            ->assertOk()
            ->assertViewHas('unpaidAmount', 2500000)
            ->assertViewHas('unpaidCount', 2);

        $this->get(route('tenant.invoices.index'))
            ->assertOk()
            ->assertViewHas('unpaidAmount', 2500000)
            ->assertSee('Rp 2.500.000');
    }
}
