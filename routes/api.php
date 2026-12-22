<?php

use App\Http\Controllers\Api\AccountCheckController;
use App\Http\Controllers\Api\AccountController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BudgetController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\CreditCardController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\InstallmentPlanController;
use App\Http\Controllers\Api\LoanController;
use App\Http\Controllers\Api\RecurringPaymentController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\SavingsGoalController;
use App\Http\Controllers\Api\TransactionController;
use App\Http\Controllers\Api\VehicleController;
use App\Http\Controllers\Api\VehicleLogController;
use Illuminate\Support\Facades\Route;

Route::middleware('throttle:10,1')->group(function () {
    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/login', [AuthController::class, 'login']);
});

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/me', [AuthController::class, 'me']);
    Route::put('/me', [AuthController::class, 'updateProfile']);
    Route::post('/logout', [AuthController::class, 'logout']);

    Route::get('/dashboard', [DashboardController::class, 'index']);
    Route::get('/reports', [ReportController::class, 'index']);

    Route::get('/accounts/{account}/checks', [AccountCheckController::class, 'index']);
    Route::post('/accounts/{account}/checks', [AccountCheckController::class, 'store']);
    Route::put('/account-checks/{check}', [AccountCheckController::class, 'update']);
    Route::delete('/account-checks/{check}', [AccountCheckController::class, 'destroy']);
    Route::apiResource('accounts', AccountController::class)->except('show');
    Route::apiResource('categories', CategoryController::class)->except('show');

    Route::get('/transactions/export', [TransactionController::class, 'export']);
    Route::apiResource('transactions', TransactionController::class)->except('show');

    Route::apiResource('credit-cards', CreditCardController::class);

    Route::post('/installment-plans/preview', [InstallmentPlanController::class, 'preview']);
    Route::post('/installment-plans/{installmentPlan}/pay-off', [InstallmentPlanController::class, 'payOff']);
    Route::patch('/installments/{installment}/toggle', [InstallmentPlanController::class, 'toggleInstallment']);
    Route::apiResource('installment-plans', InstallmentPlanController::class)->except('show');

    Route::post('/loans/preview', [LoanController::class, 'preview']);
    Route::post('/loans/{loan}/prepay', [LoanController::class, 'prepay']);
    Route::post('/loan-payments/{payment}/pay', [LoanController::class, 'pay']);
    Route::post('/loan-payments/{payment}/undo', [LoanController::class, 'undo']);
    Route::apiResource('loans', LoanController::class);

    Route::apiResource('budgets', BudgetController::class)->except('show');

    Route::post('/savings-goals/{savingsGoal}/contributions', [SavingsGoalController::class, 'addContribution']);
    Route::delete('/goal-contributions/{contribution}', [SavingsGoalController::class, 'deleteContribution']);
    Route::apiResource('savings-goals', SavingsGoalController::class)->except('show');

    // Mi auto
    Route::put('/vehicles/{vehicle}/odometer', [VehicleController::class, 'odometer']);
    Route::post('/vehicles/{vehicle}/maintenance-items', [VehicleController::class, 'storeItem']);
    Route::put('/maintenance-items/{item}', [VehicleController::class, 'updateItem']);
    Route::delete('/maintenance-items/{item}', [VehicleController::class, 'destroyItem']);
    Route::post('/vehicles/{vehicle}/services', [VehicleLogController::class, 'storeService']);
    Route::put('/vehicle-services/{service}', [VehicleLogController::class, 'updateService']);
    Route::delete('/vehicle-services/{service}', [VehicleLogController::class, 'destroyService']);
    Route::post('/vehicles/{vehicle}/fuel-logs', [VehicleLogController::class, 'storeFuel']);
    Route::put('/fuel-logs/{log}', [VehicleLogController::class, 'updateFuel']);
    Route::delete('/fuel-logs/{log}', [VehicleLogController::class, 'destroyFuel']);
    Route::post('/vehicles/{vehicle}/documents', [VehicleLogController::class, 'storeDocument']);
    Route::put('/vehicle-documents/{document}', [VehicleLogController::class, 'updateDocument']);
    Route::delete('/vehicle-documents/{document}', [VehicleLogController::class, 'destroyDocument']);
    Route::post('/vehicles/{vehicle}/tires', [VehicleLogController::class, 'storeTire']);
    Route::post('/vehicles/{vehicle}/tires/rotate', [VehicleLogController::class, 'rotateTires']);
    Route::put('/vehicle-tires/{tire}', [VehicleLogController::class, 'updateTire']);
    Route::delete('/vehicle-tires/{tire}', [VehicleLogController::class, 'destroyTire']);
    Route::apiResource('vehicles', VehicleController::class);

    Route::post('/recurring-payments/{recurringPayment}/pay', [RecurringPaymentController::class, 'pay']);
    Route::post('/recurring-payments/{recurringPayment}/skip', [RecurringPaymentController::class, 'skip']);
    Route::apiResource('recurring-payments', RecurringPaymentController::class)->except('show');
});
