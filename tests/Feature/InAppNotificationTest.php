<?php

namespace Tests\Feature;

use App\Models\Complaint;
use App\Models\Contract;
use App\Models\Invoice;
use App\Models\Room;
use App\Models\User;
use App\Notifications\AppNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class InAppNotificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function admin(): User
    {
        return User::where('email', 'admin@kost.test')->firstOrFail();
    }

    private function tenant(): User
    {
        return User::where('email', 'penghuni@kost.test')->firstOrFail();
    }

    private function contractFor(User $tenant): Contract
    {
        return Contract::create([
            'user_id' => $tenant->id,
            'room_id' => Room::where('room_number', 'A-01')->firstOrFail()->id,
            'start_date' => now()->subMonth(),
            'end_date' => now()->addYear(),
            'due_day' => 5,
            'emergency_contact' => '081234567890',
            'status' => Contract::STATUS_ACTIVE,
        ]);
    }

    private function invoiceFor(Contract $contract, array $overrides = []): Invoice
    {
        return Invoice::create(array_merge([
            'contract_id' => $contract->id,
            'invoice_number' => Invoice::generateInvoiceNumber(),
            'billing_month' => now()->startOfMonth(),
            'base_amount' => 1500000,
            'additional_fee' => 0,
            'total_amount' => 1500000,
            'due_date' => now()->addDays(3),
            'status' => Invoice::STATUS_UNPAID,
        ], $overrides));
    }

    private function midtransPayload(Invoice $invoice, string $status, array $overrides = []): array
    {
        $payload = array_merge([
            'order_id' => (string) $invoice->midtrans_order_id,
            'status_code' => '200',
            'gross_amount' => (string) (int) $invoice->total_amount,
            'transaction_status' => $status,
            'fraud_status' => 'accept',
        ], $overrides);

        $payload['signature_key'] = hash(
            'sha512',
            $payload['order_id'].$payload['status_code'].$payload['gross_amount'].'test-server-key',
        );

        return $payload;
    }

    public function test_generated_invoice_creates_notification_for_tenant(): void
    {
        config()->set('whatsapp.enabled', false);

        $tenant = $this->tenant();
        $this->contractFor($tenant);

        $this->actingAs($this->admin())
            ->post(route('admin.invoices.generate'), ['month' => now()->format('Y-m')])
            ->assertRedirect();

        $notification = $tenant->notifications()->firstOrFail();

        $this->assertSame('invoice.created', $notification->data['kind']);
        $this->assertSame('Tagihan baru terbit', $notification->data['title']);
        $this->assertSame(route('tenant.invoices.index'), $notification->data['url']);
        $this->assertStringContainsString(now()->translatedFormat('F Y'), $notification->data['message']);
    }

    public function test_reminder_command_creates_one_notification_per_invoice_per_day(): void
    {
        config()->set('whatsapp.enabled', false);

        $tenant = $this->tenant();
        $invoice = $this->invoiceFor($this->contractFor($tenant), [
            'due_date' => now()->addDays(3),
        ]);

        $this->artisan('invoices:remind')->assertSuccessful();
        $this->artisan('invoices:remind')->assertSuccessful();

        $notifications = $tenant->notifications()
            ->where('data->kind', 'invoice.reminder')
            ->where('data->invoice_id', $invoice->id)
            ->get();

        $this->assertCount(1, $notifications);
        $this->assertSame('Pengingat jatuh tempo', $notifications->first()->data['title']);
    }

    public function test_overdue_command_notifies_tenant_once(): void
    {
        $tenant = $this->tenant();
        $invoice = $this->invoiceFor($this->contractFor($tenant), [
            'due_date' => now()->subDay(),
        ]);

        $this->artisan('invoices:mark-overdue')->assertSuccessful();
        $this->artisan('invoices:mark-overdue')->assertSuccessful();

        $this->assertSame(Invoice::STATUS_OVERDUE, $invoice->fresh()->status);

        $notifications = $tenant->notifications()
            ->where('data->kind', 'invoice.overdue')
            ->where('data->invoice_id', $invoice->id)
            ->get();

        $this->assertCount(1, $notifications);
        $this->assertSame('Tagihan sudah jatuh tempo', $notifications->first()->data['title']);
    }

    public function test_admin_reply_notifies_tenant(): void
    {
        $tenant = $this->tenant();
        $complaint = Complaint::create([
            'user_id' => $tenant->id,
            'room_id' => Room::where('room_number', 'A-01')->firstOrFail()->id,
            'title' => 'AC tidak dingin',
            'description' => 'AC kamar tidak dingin sejak kemarin.',
            'status' => Complaint::STATUS_PENDING,
        ]);

        $this->actingAs($this->admin())
            ->put(route('admin.complaints.update', $complaint), [
                'status' => Complaint::STATUS_IN_PROGRESS,
                'admin_reply' => 'Teknisi akan datang besok pagi.',
            ])
            ->assertRedirect(route('admin.complaints.index'));

        $notification = $tenant->notifications()->firstOrFail();

        $this->assertSame('complaint.replied', $notification->data['kind']);
        $this->assertSame('Komplain ditanggapi', $notification->data['title']);
        $this->assertStringContainsString('Teknisi akan datang besok pagi.', $notification->data['message']);
    }

    public function test_tenant_complaint_notifies_admins(): void
    {
        $tenant = $this->tenant();
        $this->contractFor($tenant);

        $this->actingAs($tenant)
            ->post(route('tenant.complaints.store'), [
                'title' => 'Keran bocor',
                'description' => 'Keran kamar mandi bocor sejak pagi.',
                'photo' => UploadedFile::fake()->image('keran.jpg'),
            ])
            ->assertRedirect(route('tenant.complaints.index'));

        $notification = $this->admin()->notifications()->firstOrFail();

        $this->assertSame('complaint.created', $notification->data['kind']);
        $this->assertSame('Komplain baru masuk', $notification->data['title']);
        $this->assertStringContainsString('Keran bocor', $notification->data['message']);
    }

    public function test_manual_payment_notifies_tenant(): void
    {
        $tenant = $this->tenant();
        $invoice = $this->invoiceFor($this->contractFor($tenant));

        $this->actingAs($this->admin())
            ->patch(route('admin.invoices.pay', $invoice))
            ->assertRedirect();

        $notification = $tenant->notifications()->firstOrFail();

        $this->assertSame('invoice.paid', $notification->data['kind']);
        $this->assertSame('Pembayaran berhasil', $notification->data['title']);
        $this->assertSame(0, $this->admin()->notifications()->count());
    }

    public function test_midtrans_settlement_notifies_tenant_and_admins_once(): void
    {
        config()->set('midtrans.server_key', 'test-server-key');
        config()->set('whatsapp.enabled', false);
        Http::fake();

        $tenant = $this->tenant();
        $invoice = $this->invoiceFor($this->contractFor($tenant));
        $invoice->update(['midtrans_order_id' => 'ORDER-NOTIFY']);

        $payload = $this->midtransPayload($invoice, 'settlement');

        $this->postJson(route('midtrans.webhook'), $payload)->assertOk();
        $this->postJson(route('midtrans.webhook'), $payload)->assertOk();

        $tenantNotifications = $tenant->notifications()
            ->where('data->kind', 'invoice.paid')
            ->get();
        $adminNotifications = $this->admin()->notifications()
            ->where('data->kind', 'invoice.paid')
            ->get();

        $this->assertCount(1, $tenantNotifications);
        $this->assertSame('Pembayaran berhasil', $tenantNotifications->first()->data['title']);
        $this->assertCount(1, $adminNotifications);
        $this->assertSame('Pembayaran Midtrans diterima', $adminNotifications->first()->data['title']);
    }

    public function test_notification_page_and_bell_expose_unread_items_and_mark_them_read(): void
    {
        $tenant = $this->tenant();

        $tenant->notify(new AppNotification(
            title: 'Judul Uji',
            message: 'Pesan notifikasi uji.',
            url: route('tenant.invoices.index'),
            icon: 'receipt',
            tone: 'success',
            meta: ['kind' => 'test'],
        ));

        $notification = $tenant->notifications()->firstOrFail();

        $this->actingAs($tenant)
            ->get(route('tenant.dashboard'))
            ->assertOk()
            ->assertSee('Judul Uji');

        $this->actingAs($tenant)
            ->get(route('notifications.index'))
            ->assertOk()
            ->assertSee('Judul Uji')
            ->assertSee('Pesan notifikasi uji.')
            ->assertViewHas('unreadCount', 1);

        $this->actingAs($tenant)
            ->get(route('notifications.open', $notification->id))
            ->assertRedirect(route('tenant.invoices.index'));

        $this->assertNotNull($notification->fresh()->read_at);

        $tenant->notify(new AppNotification(
            title: 'Judul Kedua',
            message: 'Pesan kedua.',
            url: route('tenant.invoices.index'),
        ));

        $this->actingAs($tenant)
            ->post(route('notifications.read-all'))
            ->assertRedirect();

        $this->assertSame(0, $tenant->unreadNotifications()->count());
    }

    public function test_tenant_cannot_open_another_users_notification(): void
    {
        $tenant = $this->tenant();
        $tenant->notify(new AppNotification('Privat', 'Hanya untuk pemilik.'));
        $notification = $tenant->notifications()->firstOrFail();

        $other = User::factory()->create(['role' => User::ROLE_TENANT]);

        $this->actingAs($other)
            ->get(route('notifications.open', $notification->id))
            ->assertNotFound();
    }
}
