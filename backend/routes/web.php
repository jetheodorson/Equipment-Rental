<?php

use App\Http\Controllers\AuthBridgeController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BorrowerLoanController;
use App\Http\Controllers\EquipmentCheckoutController;
use App\Http\Controllers\EquipmentController;
use App\Http\Controllers\EquipmentReturnController;
use App\Http\Controllers\StaffLoanController;
use App\Http\Controllers\UserController;
use App\Http\Middleware\ValidateEquipmentManagementRequest;
use App\Models\Loan;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

// First-party React SPA session authentication.
Route::prefix('api')->group(function () {
    Route::post('/login', [AuthController::class, 'login'])
        ->middleware('throttle:login');

    Route::post('/logout', [AuthController::class, 'logout']);

    Route::get('/session', [AuthController::class, 'session']);

    /*
    |--------------------------------------------------------------------------
    | Authenticated application resource endpoints
    |--------------------------------------------------------------------------
    |
    | Native Laravel controllers handle migrated application resources.
    | Remaining resource operations continue through the authenticated
    | Express bridge until their individual migrations are complete.
    |
    */

    Route::middleware('auth.active')->group(function () {
        // Native Laravel equipment inventory and availability.
        // EquipmentPolicy authorizes all recognized active application roles.
        Route::get('/equipment', [EquipmentController::class, 'index'])
            ->middleware('auth:sanctum');

        // The session is the only source of personal loan ownership.
        Route::get('/loans/my', BorrowerLoanController::class)
            ->middleware(['auth:sanctum', 'can:access-borrower']);

        // Shared Lab Staff and Department Lead functionality.
        Route::middleware('can:access-staff')->group(function () {
            // Equipment loan history remains bridged until Story 8.
            Route::get('/equipment/{id}/history', AuthBridgeController::class)
                ->where('id', '[1-9][0-9]*');

            // Native Laravel equipment management.
            // EquipmentPolicy enforces operation-specific authorization.
            Route::middleware([
                'auth:sanctum',
                ValidateEquipmentManagementRequest::class,
            ])->group(function () {
                Route::post('/equipment', [EquipmentController::class, 'store']);

                Route::put('/equipment/{id}', [EquipmentController::class, 'update'])
                    ->where('id', '[1-9][0-9]*');

                Route::delete('/equipment/{id}', [EquipmentController::class, 'destroy'])
                    ->where('id', '[1-9][0-9]*');
            });

            // Native account management. UserPolicy checks the locked
            // actor and target before committing each change.
            Route::middleware('auth:sanctum')->group(function () {
                Route::get('/users', [UserController::class, 'index']);
                Route::post('/users', [UserController::class, 'store']);

                Route::put('/users/{id}', [UserController::class, 'update'])
                    ->where('id', '[1-9][0-9]*');

                Route::delete('/users/{id}', [UserController::class, 'destroy'])
                    ->where('id', '[1-9][0-9]*');
            });

            // Native staff loan reads and writes.
            Route::middleware('auth:sanctum')->group(function () {
                Route::get('/loans', [StaffLoanController::class, 'index'])
                    ->can('viewAny', Loan::class);
                Route::get('/loans/active', [StaffLoanController::class, 'active'])
                    ->can('viewActiveLoans', Loan::class);
                Route::get('/loans/overdue', [StaffLoanController::class, 'overdue'])
                    ->can('viewOverdueLoans', Loan::class);
                Route::get('/loans/borrower/{borrower_id}', [StaffLoanController::class, 'borrower'])
                    ->where('borrower_id', '[1-9][0-9]*')
                    ->can('viewBorrowerLoans', Loan::class);
                Route::get('/loans/borrower/history/{borrower_id}', [StaffLoanController::class, 'history'])
                    ->where('borrower_id', '[1-9][0-9]*')
                    ->can('viewBorrowerHistory', Loan::class);

                Route::get('/loans/checkout-options', [EquipmentCheckoutController::class, 'options']);
                Route::post('/loans/checkout', [EquipmentCheckoutController::class, 'store']);
                Route::patch('/loans/{id}/return', EquipmentReturnController::class)
                    ->where('id', '[1-9][0-9]*');
            });
        });
    });
});
