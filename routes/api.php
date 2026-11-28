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

    Route::post('/recurring-payments/{recurringPayment}/pay', [RecurringPaymentController::class, 'pay']);
    Route::post('/recurring-payments/{recurringPayment}/skip', [RecurringPaymentController::class, 'skip']);
    Route::apiResource('recurring-payments', RecurringPaymentController::class)->except('show');
});
