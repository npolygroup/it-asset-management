<?php

use App\Http\Controllers\Admin\ActivityLogController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Asset\AssetHistoryController;
use App\Http\Controllers\Asset\AttachmentController;
use App\Http\Controllers\Transaction\HandoverController;
use App\Http\Controllers\Transaction\TakeoverController;
use App\Http\Controllers\Asset\DeviceController;
use App\Http\Controllers\Asset\MaintenanceController;
use App\Http\Controllers\Asset\StockController;
use App\Http\Controllers\Asset\BulkDeviceController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\Master\BrandController;
use App\Http\Controllers\Master\DepartmentController;
use App\Http\Controllers\Master\DeviceAccessoryController;
use App\Http\Controllers\Master\DeviceCategoryController;
use App\Http\Controllers\Master\EmployeeController;
use App\Http\Controllers\Master\OrganizationController;
use App\Http\Controllers\Master\SupplierController;
use App\Http\Controllers\Master\UnitController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard');

// ---- Guests ---------------------------------------------------------------
Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    // Route-level throttle on top of LoginService's per-account / per-IP limits.
    Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:20,1')->name('login.store');
});

// ---- Authenticated --------------------------------------------------------
Route::middleware('auth')->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');
    Route::get('/password', [PasswordController::class, 'edit'])->name('password.edit');
    Route::put('/password', [PasswordController::class, 'update'])->middleware('throttle:6,1')->name('password.update');

    Route::middleware('password.changed')->group(function () {
        Route::get('/dashboard', DashboardController::class)->middleware('permission:dashboard.view')->name('dashboard');

        // ---- Asset management --------------------------------------------
        // Before the resource route so "bulk" is not taken as a {device} id.
        Route::get('devices/bulk', [BulkDeviceController::class, 'create'])->name('devices.bulk.create');
        Route::post('devices/bulk', [BulkDeviceController::class, 'store'])->middleware('throttle:uploads')->name('devices.bulk.store');
        Route::patch('devices/{device}/status', [DeviceController::class, 'changeStatus'])->name('devices.status');
        Route::resource('devices', DeviceController::class)->middlewareFor(['store', 'update'], 'throttle:uploads');

        Route::get('attachments/{attachment}', [AttachmentController::class, 'show'])->name('attachments.show');
        Route::delete('attachments/{attachment}', [AttachmentController::class, 'destroy'])->name('attachments.destroy');

        Route::get('stock', [StockController::class, 'index'])->name('stock.index');
        Route::post('stock/receive', [StockController::class, 'receive'])->name('stock.receive');
        Route::get('stock/{stock}', [StockController::class, 'show'])->name('stock.show');
        Route::post('stock/{stock}/adjust', [StockController::class, 'adjust'])->name('stock.adjust');
        Route::patch('stock/{stock}/reorder-level', [StockController::class, 'reorderLevel'])->name('stock.reorder');

        Route::post('maintenance/{maintenance}/close', [MaintenanceController::class, 'close'])->name('maintenance.close');
        Route::post('maintenance/{maintenance}/cancel', [MaintenanceController::class, 'cancel'])->name('maintenance.cancel');
        Route::resource('maintenance', MaintenanceController::class)->only(['index', 'create', 'store', 'show', 'edit', 'update']);

        Route::get('asset-history', [AssetHistoryController::class, 'index'])->name('history.index');

        // ---- Reports ------------------------------------------------------
        Route::prefix('reports')->name('reports.')->controller(ReportController::class)->group(function () {
            Route::get('/', 'index')->middleware('permission:report.view')->name('index');
            Route::get('{key}', 'show')->name('show');
            Route::get('{key}/print', 'print')->name('print');
            Route::get('{key}/export/{format}', 'export')->middleware('throttle:20,1')->name('export');
        });

        // ---- Handover / Takeover -----------------------------------------
        Route::prefix('handovers')->name('handovers.')->controller(HandoverController::class)->group(function () {
            Route::get('available-devices', 'availableDevices')->middleware('throttle:120,1')->name('available-devices');
            Route::get('stock-levels', 'stockLevels')->name('stock-levels');
            Route::post('{handover}/complete', 'complete')->name('complete');
            Route::post('{handover}/cancel', 'cancel')->name('cancel');
            Route::get('{handover}/print', 'print')->name('print');
            Route::post('{handover}/attachments', 'attach')->middleware('throttle:uploads')->name('attach');
        });
        Route::resource('handovers', HandoverController::class)->except('destroy');

        Route::prefix('takeovers')->name('takeovers.')->controller(TakeoverController::class)->group(function () {
            Route::get('holdings/{employee}', 'holdings')->name('holdings');
            Route::get('{takeover}/print', 'print')->name('print');
            Route::post('{takeover}/attachments', 'attach')->middleware('throttle:uploads')->name('attach');
        });
        Route::resource('takeovers', TakeoverController::class)->only(['index', 'create', 'store', 'show']);

        // ---- Master data -------------------------------------------------
        Route::resource('organizations', OrganizationController::class)->except(['show', 'destroy'])->middlewareFor(['store', 'update'], 'throttle:uploads');
        Route::resource('units', UnitController::class)->except(['show', 'destroy']);
        Route::resource('departments', DepartmentController::class)->except('show');

        Route::get('employees/form-options', [EmployeeController::class, 'formOptions'])->name('employees.form-options');
        Route::get('employees/lookup', [EmployeeController::class, 'lookup'])
            ->middleware('throttle:60,1')->name('employees.lookup');
        Route::post('employees/{employee}/transfer', [EmployeeController::class, 'transfer'])->name('employees.transfer');
        Route::patch('employees/{employee}/status', [EmployeeController::class, 'changeStatus'])->name('employees.status');
        Route::resource('employees', EmployeeController::class)->except('destroy');

        Route::middleware('permission:device-category.manage')->group(function () {
            Route::resource('device-categories', DeviceCategoryController::class)->except('show');
            Route::resource('brands', BrandController::class)->except('show');
            Route::resource('suppliers', SupplierController::class)->except('show');
            Route::resource('accessories', DeviceAccessoryController::class)->only(['index', 'store', 'edit', 'update', 'destroy']);
        });

        // ---- Administration ----------------------------------------------
        Route::prefix('admin')->name('admin.')->group(function () {
            Route::patch('users/{user}/status', [UserController::class, 'toggleStatus'])->name('users.status');
            Route::post('users/{user}/reset-password', [UserController::class, 'resetPassword'])
                ->middleware('throttle:10,1')->name('users.reset-password');
            Route::resource('users', UserController::class);

            Route::resource('roles', RoleController::class)->except('show');

            Route::get('activity-logs', [ActivityLogController::class, 'index'])
                ->middleware('permission:activity-log.view')->name('activity-logs.index');
        });
    });
});
