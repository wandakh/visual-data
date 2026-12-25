<?php

use App\Http\Controllers\ActivityLogController;
use App\Http\Controllers\Auth\SessionController;
use App\Http\Controllers\DiagramController;
use App\Http\Controllers\ExcelController;
use App\Http\Controllers\OvertimeController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\SalesRecordController;
use App\Http\Controllers\UserActivityLogController;
use App\Http\Controllers\UserManagementController;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
| Diperbaiki: gak ada lagi route registrasi publik (/sesi/register,
| /sesi/create). Akun sekarang cuma dibuat Admin lewat /kelola-user.
*/

Route::get('/health', fn () => response('ok', 200))->withoutMiddleware([StartSession::class]);

Route::middleware(['auth'])->group(function () {
    Route::post('/sesi/logout', [SessionController::class, 'logout'])->name('sesi.logout');

    Route::get('/lembur', [OvertimeController::class, 'blocked'])->name('overtime.blocked');
    Route::post('/lembur/minta', [OvertimeController::class, 'store'])->name('overtime.store');

    Route::middleware(['jamAkses'])->group(function () {
        Route::redirect('/', '/database');

        Route::get('/database', [SalesRecordController::class, 'index'])->name('database');
        Route::get('/database/trash', [SalesRecordController::class, 'trash'])->name('database.trash')->middleware('can:delete-data');
        Route::post('/database/{id}/restore', [SalesRecordController::class, 'restore'])->whereNumber('id')->name('database.restore')->middleware('can:delete-data');
        Route::get('/database/{record}', [SalesRecordController::class, 'show'])->whereNumber('record')->name('show');

        Route::post('/delete/{id}', [SalesRecordController::class, 'destroy'])->whereNumber('id')->name('delete')->middleware('can:delete-data');

        Route::get('/sales-record-options', [SalesRecordController::class, 'optionsForCustomer'])->name('sales-record-options');

        Route::middleware('can:create-data')->group(function () {
            Route::get('/tambahdata', [SalesRecordController::class, 'create'])->name('tambahdata');
            Route::post('/insertdata', [SalesRecordController::class, 'store'])->name('insertdata');
        });

        Route::middleware('can:edit-data')->group(function () {
            Route::get('/tampilkandata/{record}', [SalesRecordController::class, 'edit'])->whereNumber('record')->name('tampilkandata');
            Route::post('/updatedata/{record}', [SalesRecordController::class, 'update'])->whereNumber('record')->name('updatedata');
        });

        Route::get('/database-export', [ExcelController::class, 'export'])->name('database.export')->middleware('can:export-data');
        Route::post('/database-import', [ExcelController::class, 'import'])->name('database.import')->middleware('can:import-excel');
        Route::get('/database-import/status', [ExcelController::class, 'latestImportStatus'])->name('database.import.status')->middleware('can:import-excel');

        Route::get('/activity-log', [ActivityLogController::class, 'index'])->name('activity-log')->middleware('can:view-activity-logs');
        Route::get('/user-activity-log', [UserActivityLogController::class, 'index'])->name('user-activity-log')->middleware('can:view-user-logs');

        Route::middleware('can:manage-users')->prefix('kelola-user')->name('user-management.')->group(function () {
            Route::get('/', [UserManagementController::class, 'index'])->name('index');
            Route::get('/tambah', [UserManagementController::class, 'create'])->name('create');
            Route::post('/tambah', [UserManagementController::class, 'store'])->name('store');
            Route::post('/{user}/org-code', [UserManagementController::class, 'updateOrgCode'])->name('org-code');
            Route::post('/{user}/role', [UserManagementController::class, 'updateRole'])->name('role');
            Route::post('/{user}/reset-password', [UserManagementController::class, 'resetPassword'])->name('reset-password');
            Route::post('/{user}/nonaktifkan', [UserManagementController::class, 'deactivate'])->name('deactivate');
            Route::post('/{id}/aktifkan', [UserManagementController::class, 'reactivate'])->name('reactivate');
        });

        Route::middleware('can:manage-users')->group(function () {
            Route::post('/lembur/{overtime}/setujui', [OvertimeController::class, 'approve'])->name('overtime.approve');
            Route::post('/lembur/{overtime}/tolak', [OvertimeController::class, 'reject'])->name('overtime.reject');
        });

        Route::get('/diagram', [DiagramController::class, 'diagram'])->name('diagram');

        Route::get('/profile', [ProfileController::class, 'profile'])->name('profile');
        Route::post('/update/profile', [ProfileController::class, 'update_profile'])->name('update_profile');
        Route::post('/profile/password', [ProfileController::class, 'updatePassword'])->name('profile.password');
    });
});

Route::middleware(['guest'])->group(function () {
    Route::get('/sesi', [SessionController::class, 'index']);
    Route::post('/sesi/login', [SessionController::class, 'login'])->name('sesi.login')->middleware('throttle:login');
});
