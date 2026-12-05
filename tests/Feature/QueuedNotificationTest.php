<?php

namespace Tests\Feature;

use App\Jobs\SendWhatsAppMessage;
use App\Models\Contract;
use App\Models\Invoice;
use App\Models\Room;
use App\Models\User;
use App\Services\WhatsAppService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use Tests\TestCase;

class QueuedNotificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();

        config()->set('whatsapp.token', 'test-fonnte-token');
        config()->set('whatsapp.enabled', true);
    }

    private function tenant(): User
    {
        return User::where('email', 'penghuni@kost.test')->firstOrFail();
    }

    private function admin(): User
    {
        return User::where('email', 'admin@kost.test')->firstOrFail();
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

    public function test_reminder_command_queues_whatsapp_and_in_app_notification(): void
    {
        Queue::fake();

        $tenant = $this->tenant();
        $this->invoiceFor($this->contractFor($tenant));

        $this->artisan('invoices:remind')
            ->expectsOutputToContain('masuk antrean')
            ->assertSuccessful();

        Queue::assertPushed(SendWhatsAppMessage::class, function (SendWhatsAppMessage $job) use ($tenant) {
            return $job->target === $tenant->phone
                && str_contains(strtolower($job->message), 'pengingat');
        });

        Queue::assertPushed(SendQueuedNotifications::class);

        // Notifications are queued, not written synchronously.
        $this->assertSame(0, $tenant->notifications()->count());
    }

    public function test_generated_invoice_queues_whatsapp_and_in_app_notification(): void
    {
        Queue::fake();

        $tenant = $this->tenant();
        $this->contractFor($tenant);

        $this->actingAs($this->admin())
            ->post(route('admin.invoices.generate'), ['month' => now()->format('Y-m')])
            ->assertRedirect();

        Queue::assertPushed(SendWhatsAppMessage::class, function (SendWhatsAppMessage $job) {
            return str_contains(strtolower($job->message), 'tagihan baru');
        });

        Queue::assertPushed(SendQueuedNotifications::class);
    }

    public function test_whatsapp_job_sends_message_through_gateway(): void
    {
        Http::fake([
            '*fonnte*' => Http::response(['status' => true], 200),
        ]);

        (new SendWhatsAppMessage('081234567890', 'Halo penghuni'))->handle(app(WhatsAppService::class));

        Http::assertSent(fn ($request) => $request['target'] === '6281234567890'
            && $request['message'] === 'Halo penghuni');
    }

    public function test_whatsapp_job_throws_when_gateway_rejects_message(): void
    {
        Http::fake([
            '*fonnte*' => Http::response(['status' => false], 500),
        ]);

        $this->expectException(RuntimeException::class);

        (new SendWhatsAppMessage('081234567890', 'Halo penghuni'))->handle(app(WhatsAppService::class));
    }
}
