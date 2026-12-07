<?php

use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\BookingController as AdminBookingController;
use App\Http\Controllers\Admin\ComplaintController as AdminComplaintController;
use App\Http\Controllers\Admin\ContractController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\ExpenseController;
use App\Http\Controllers\Admin\InvoiceController;
use App\Http\Controllers\Admin\PageController as AdminPageController;
use App\Http\Controllers\Admin\PropertyController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\Admin\RoomController;
use App\Http\Controllers\Admin\RoomDataController;
use App\Http\Controllers\Admin\SiteSettingController;
use App\Http\Controllers\Admin\SystemMonitorController;
use App\Http\Controllers\Admin\TenantController;
use App\Http\Controllers\Admin\TenantDataController;
use App\Http\Controllers\Admin\TenantRequestController as AdminTenantRequestController;
use App\Http\Controllers\Admin\TestimonialController;
use App\Http\Controllers\Admin\TwoFactorController;
use App\Http\Controllers\Admin\UserController as AdminUserController;
use App\Http\Controllers\Auth\TwoFactorChallengeController;
use App\Http\Controllers\BookingController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\MidtransWebhookController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\PrivateFileController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PropertyPageController;
use App\Http\Controllers\RoomPageController;
use App\Http\Controllers\Tenant\ComplaintController as TenantComplaintController;
use App\Http\Controllers\Tenant\ContractController as TenantContractController;
use App\Http\Controllers\Tenant\DashboardController as TenantDashboardController;
use App\Http\Controllers\Tenant\InvoiceController as TenantInvoiceController;
use App\Http\Controllers\Tenant\PaymentController as TenantPaymentController;
use App\Http\Controllers\Tenant\TenantRequestController;
use Illuminate\Support\Facades\Route;

Route::get('/', [HomeController::class, 'index'])->name('home');
Route::get('/kamar/{room}', [RoomPageController::class, 'show'])->name('rooms.show');
Route::get('/properti/{property}', [PropertyPageController::class, 'show'])->name('properties.show');
Route::get('/halaman/{page}', [PageController::class, 'show'])->name('pages.show');
Route::post('/bookings', [BookingController::class, 'store'])
    ->middleware('throttle:10,1')
    ->name('bookings.store');
Route::get('/booking/status/{reference?}', [BookingController::class, 'status'])
    ->middleware('throttle:30,1')
    ->name('bookings.status');
Route::post('/booking/status/cancel', [BookingController::class, 'cancel'])
    ->middleware('throttle:10,1')
    ->name('bookings.cancel');

// Midtrans calls this endpoint server-to-server, so it is outside auth and CSRF protected routes.
Route::post('/midtrans/webhook', [MidtransWebhookController::class, 'handle'])
    ->middleware('throttle:midtrans-webhook')
    ->name('midtrans.webhook');

Route::get('/two-factor/challenge', [TwoFactorChallengeController::class, 'create'])
    ->middleware('throttle:30,1')
    ->name('two-factor.challenge');
Route::post('/two-factor/challenge', [TwoFactorChallengeController::class, 'store'])
    ->middleware('throttle:10,1')
    ->name('two-factor.challenge.store');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/dashboard', function () {
        return auth()->user()->canAccessAdmin()
            ? redirect()->route('admin.dashboard')
            : redirect()->route('tenant.dashboard');
    })->name('dashboard');

    // Private uploads: only admins, assigned staff/owners and the file owner can open them.
    Route::get('/files/{type}/{filename}', [PrivateFileController::class, 'show'])
        ->whereIn('type', ['ktp', 'complaints', 'expenses'])
        ->where('filename', '[A-Za-z0-9_.-]+')
        ->name('files.show');

    Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('notifications/read-all', [NotificationController::class, 'markAllAsRead'])->name('notifications.read-all');
    Route::get('notifications/{notification}', [NotificationController::class, 'open'])->name('notifications.open');
    Route::post('notifications/{notification}/read', [NotificationController::class, 'markAsRead'])->name('notifications.read');

    Route::prefix('admin')->name('admin.')->middleware('role:admin,owner,staff')->group(function () {
        Route::get('two-factor/setup', [TwoFactorController::class, 'setup'])->name('two-factor.setup');
        Route::post('two-factor/confirm', [TwoFactorController::class, 'confirm'])->name('two-factor.confirm');
        Route::delete('two-factor', [TwoFactorController::class, 'disable'])->name('two-factor.disable');
        Route::post('two-factor/recovery-codes', [TwoFactorController::class, 'regenerateRecoveryCodes'])->name('two-factor.recovery-codes');
    });

    Route::prefix('admin')->name('admin.')->middleware(['role:admin,owner,staff', 'property.access', 'two-factor'])->group(function () {
        Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

        Route::resource('properties', PropertyController::class)->except(['show']);
        Route::resource('properties.rooms', RoomController::class)->except(['show'])->scoped();
        Route::get('rooms', [RoomController::class, 'all'])->name('rooms.index');
        Route::get('rooms/create', [RoomController::class, 'createGlobal'])->name('rooms.create');
        Route::post('rooms', [RoomController::class, 'storeGlobal'])->name('rooms.store');
        Route::get('rooms/export', [RoomDataController::class, 'export'])->name('rooms.export');
        Route::get('rooms/import-template', [RoomDataController::class, 'template'])->name('rooms.import-template');
        Route::post('rooms/import', [RoomDataController::class, 'import'])->name('rooms.import');
        Route::get('rooms/{room}/edit', [RoomController::class, 'editGlobal'])->name('rooms.edit');
        Route::put('rooms/{room}', [RoomController::class, 'updateGlobal'])->name('rooms.update');
        Route::delete('rooms/{room}', [RoomController::class, 'destroyGlobal'])->name('rooms.destroy');
        Route::patch('rooms/{room}/status', [RoomController::class, 'updateStatus'])->name('rooms.status');

        Route::get('tenants', [TenantController::class, 'index'])->name('tenants.index');
        Route::get('tenants/export', [TenantDataController::class, 'export'])->name('tenants.export');
        Route::get('tenants/import-template', [TenantDataController::class, 'template'])->name('tenants.import-template');
        Route::post('tenants/import', [TenantDataController::class, 'import'])->name('tenants.import');
        Route::get('tenants/{tenant}', [TenantController::class, 'show'])->name('tenants.show');
        Route::get('tenants/{tenant}/edit', [TenantController::class, 'edit'])->name('tenants.edit');
        Route::put('tenants/{tenant}', [TenantController::class, 'update'])->name('tenants.update');
        Route::delete('tenants/{tenant}', [TenantController::class, 'destroy'])->name('tenants.destroy');

        Route::get('users', [AdminUserController::class, 'index'])->middleware('role:admin')->name('users.index');
        Route::post('users', [AdminUserController::class, 'store'])->middleware('role:admin')->name('users.store');
        Route::put('users/{user}', [AdminUserController::class, 'update'])->middleware('role:admin')->name('users.update');

        Route::get('system', [SystemMonitorController::class, 'index'])->middleware('role:admin')->name('system.index');
        Route::post('system/backup', [SystemMonitorController::class, 'backup'])->middleware('role:admin')->name('system.backup');
        Route::post('system/queue-heartbeat', [SystemMonitorController::class, 'queueHeartbeat'])->middleware('role:admin')->name('system.queue-heartbeat');
        Route::post('system/retry-failed', [SystemMonitorController::class, 'retryFailed'])->middleware('role:admin')->name('system.retry-failed');

        Route::get('requests', [AdminTenantRequestController::class, 'index'])->name('requests.index');
        Route::patch('requests/{tenantRequest}', [AdminTenantRequestController::class, 'update'])->name('requests.update');

        Route::resource('contracts', ContractController::class)->except(['show', 'destroy']);
        Route::patch('contracts/{contract}/extend', [ContractController::class, 'extend'])->name('contracts.extend');
        Route::patch('contracts/{contract}/end', [ContractController::class, 'end'])->name('contracts.end');

        Route::get('bookings', [AdminBookingController::class, 'index'])->name('bookings.index');
        Route::patch('bookings/{booking}/approve', [AdminBookingController::class, 'approve'])->name('bookings.approve');
        Route::patch('bookings/{booking}/reject', [AdminBookingController::class, 'reject'])->name('bookings.reject');
        Route::patch('bookings/{booking}/cancel', [AdminBookingController::class, 'cancel'])->name('bookings.cancel');

        Route::get('invoices', [InvoiceController::class, 'index'])->name('invoices.index');
        Route::post('invoices/generate', [InvoiceController::class, 'generate'])->name('invoices.generate');
        Route::get('invoices/{invoice}/edit', [InvoiceController::class, 'edit'])->name('invoices.edit');
        Route::get('invoices/{invoice}/history', [InvoiceController::class, 'history'])->name('invoices.history');
        Route::get('invoices/{invoice}/receipt', [InvoiceController::class, 'receipt'])->name('invoices.receipt');
        Route::get('invoices/{invoice}/pdf', [InvoiceController::class, 'pdf'])->name('invoices.pdf');
        Route::put('invoices/{invoice}', [InvoiceController::class, 'update'])->name('invoices.update');
        Route::patch('invoices/{invoice}/pay', [InvoiceController::class, 'markAsPaid'])->name('invoices.pay');
        Route::post('invoices/{invoice}/payments', [InvoiceController::class, 'recordPayment'])->name('invoices.payments.store');
        Route::patch('invoices/{invoice}/cancel', [InvoiceController::class, 'cancel'])->name('invoices.cancel');
        Route::patch('invoices/{invoice}/void', [InvoiceController::class, 'void'])->name('invoices.void');
        Route::patch('invoices/{invoice}/check-payment', [InvoiceController::class, 'checkPayment'])->name('invoices.check-payment');
        Route::post('invoices/{invoice}/email', [InvoiceController::class, 'email'])->name('invoices.email');

        Route::get('audit-logs', [AuditLogController::class, 'index'])->middleware('role:admin')->name('audit-logs.index');

        Route::get('complaints', [AdminComplaintController::class, 'index'])->name('complaints.index');
        Route::get('complaints/{complaint}/edit', [AdminComplaintController::class, 'edit'])->name('complaints.edit');
        Route::put('complaints/{complaint}', [AdminComplaintController::class, 'update'])->name('complaints.update');
        Route::post('complaints/{complaint}/comments', [AdminComplaintController::class, 'comment'])->name('complaints.comments.store');

        Route::resource('expenses', ExpenseController::class)->except(['show']);

        Route::get('reports', [ReportController::class, 'index'])->name('reports.index');
        Route::get('reports/export', [ReportController::class, 'export'])->name('reports.export');

        Route::middleware('role:admin')->group(function () {
            Route::get('settings', [SiteSettingController::class, 'edit'])->name('settings.edit');
            Route::put('settings', [SiteSettingController::class, 'update'])->name('settings.update');

            Route::resource('testimonials', TestimonialController::class)->except(['show']);
            Route::resource('pages', AdminPageController::class)->except(['show']);
        });
    });

    Route::prefix('tenant')->name('tenant.')->middleware('role:tenant')->group(function () {
        Route::get('/dashboard', [TenantDashboardController::class, 'index'])->name('dashboard');

        Route::get('invoices', [TenantInvoiceController::class, 'index'])->name('invoices.index');
        Route::get('invoices/{invoice}/receipt', [TenantInvoiceController::class, 'receipt'])->name('invoices.receipt');
        Route::get('invoices/{invoice}/pdf', [TenantInvoiceController::class, 'pdf'])->name('invoices.pdf');
        Route::post('invoices/{invoice}/pay', [TenantInvoiceController::class, 'pay'])->name('invoices.pay');
        Route::patch('invoices/{invoice}/check-payment', [TenantInvoiceController::class, 'checkPayment'])->name('invoices.check-payment');

        Route::get('complaints', [TenantComplaintController::class, 'index'])->name('complaints.index');
        Route::get('complaints/create', [TenantComplaintController::class, 'create'])->name('complaints.create');
        Route::post('complaints', [TenantComplaintController::class, 'store'])->name('complaints.store');
        Route::post('complaints/{complaint}/comments', [TenantComplaintController::class, 'comment'])->name('complaints.comments.store');

        Route::get('contracts', [TenantContractController::class, 'index'])->name('contracts.index');
        Route::get('contracts/{contract}/pdf', [TenantContractController::class, 'pdf'])->name('contracts.pdf');
        Route::post('requests', [TenantRequestController::class, 'store'])->name('requests.store');

        Route::get('payments', [TenantPaymentController::class, 'index'])->name('payments.index');
        Route::get('payments/pdf', [TenantPaymentController::class, 'pdf'])->name('payments.pdf');
    });

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__.'/auth.php';
