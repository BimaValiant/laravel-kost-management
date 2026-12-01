<?php

use App\Http\Controllers\Admin\ComplaintController as AdminComplaintController;
use App\Http\Controllers\Admin\ContractController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\ExpenseController;
use App\Http\Controllers\Admin\InvoiceController;
use App\Http\Controllers\Admin\PropertyController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\Admin\RoomController;
use App\Http\Controllers\Admin\TenantController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\MidtransWebhookController;
use App\Http\Controllers\PrivateFileController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\Tenant\ComplaintController as TenantComplaintController;
use App\Http\Controllers\Tenant\DashboardController as TenantDashboardController;
use App\Http\Controllers\Tenant\InvoiceController as TenantInvoiceController;
use Illuminate\Support\Facades\Route;

Route::get('/', [HomeController::class, 'index'])->name('home');

// Midtrans calls this endpoint server-to-server, so it is outside auth and CSRF protected routes.
Route::post('/midtrans/webhook', [MidtransWebhookController::class, 'handle'])->name('midtrans.webhook');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/dashboard', function () {
        return auth()->user()->isAdmin()
            ? redirect()->route('admin.dashboard')
            : redirect()->route('tenant.dashboard');
    })->name('dashboard');

    // Private uploads: only admins and the file owner can open them.
    Route::get('/files/{type}/{filename}', [PrivateFileController::class, 'show'])
        ->whereIn('type', ['ktp', 'complaints'])
        ->where('filename', '[A-Za-z0-9_.-]+')
        ->name('files.show');

    Route::prefix('admin')->name('admin.')->middleware('role:admin')->group(function () {
        Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

        Route::resource('properties', PropertyController::class)->except(['show']);
        Route::resource('properties.rooms', RoomController::class)->except(['show'])->scoped();
        Route::patch('rooms/{room}/status', [RoomController::class, 'updateStatus'])->name('rooms.status');

        Route::get('tenants', [TenantController::class, 'index'])->name('tenants.index');

        Route::resource('contracts', ContractController::class)->except(['show', 'destroy']);
        Route::patch('contracts/{contract}/end', [ContractController::class, 'end'])->name('contracts.end');

        Route::get('invoices', [InvoiceController::class, 'index'])->name('invoices.index');
        Route::post('invoices/generate', [InvoiceController::class, 'generate'])->name('invoices.generate');
        Route::get('invoices/{invoice}/edit', [InvoiceController::class, 'edit'])->name('invoices.edit');
        Route::put('invoices/{invoice}', [InvoiceController::class, 'update'])->name('invoices.update');
        Route::patch('invoices/{invoice}/pay', [InvoiceController::class, 'markAsPaid'])->name('invoices.pay');

        Route::get('complaints', [AdminComplaintController::class, 'index'])->name('complaints.index');
        Route::get('complaints/{complaint}/edit', [AdminComplaintController::class, 'edit'])->name('complaints.edit');
        Route::put('complaints/{complaint}', [AdminComplaintController::class, 'update'])->name('complaints.update');

        Route::resource('expenses', ExpenseController::class)->except(['show']);

        Route::get('reports', [ReportController::class, 'index'])->name('reports.index');
        Route::get('reports/export', [ReportController::class, 'export'])->name('reports.export');
    });

    Route::prefix('tenant')->name('tenant.')->middleware('role:tenant')->group(function () {
        Route::get('/dashboard', [TenantDashboardController::class, 'index'])->name('dashboard');

        Route::get('invoices', [TenantInvoiceController::class, 'index'])->name('invoices.index');
        Route::post('invoices/{invoice}/pay', [TenantInvoiceController::class, 'pay'])->name('invoices.pay');

        Route::get('complaints', [TenantComplaintController::class, 'index'])->name('complaints.index');
        Route::get('complaints/create', [TenantComplaintController::class, 'create'])->name('complaints.create');
        Route::post('complaints', [TenantComplaintController::class, 'store'])->name('complaints.store');
    });

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__.'/auth.php';
