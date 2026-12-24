<?php

use App\Http\Controllers\Api\AccountCheckController;
use App\Http\Controllers\Api\AccountController;
use App\Http\Controllers\Api\AnnualEventController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BudgetController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\CreditCardController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\DeductionController;
use App\Http\Controllers\Api\FortnightController;
use App\Http\Controllers\Api\HealthController;
use App\Http\Controllers\Api\HomeController;
use App\Http\Controllers\Api\HomeProjectController;
use App\Http\Controllers\Api\HomeWealthController;
use App\Http\Controllers\Api\HomeLogController;
use App\Http\Controllers\Api\InstallmentPlanController;
use App\Http\Controllers\Api\LoanController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\RecurringPaymentController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\RetirementController;
use App\Http\Controllers\Api\SavingsGoalController;
use App\Http\Controllers\Api\ShoppingListController;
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

    // Plan de la quincena e ingresos fijos
    Route::get('/fortnight', [FortnightController::class, 'index']);
    Route::post('/fortnight/adjustments', [FortnightController::class, 'adjust']);
    Route::post('/fortnight/adjustments/reset', [FortnightController::class, 'resetAdjustment']);
    Route::post('/fortnight-items', [FortnightController::class, 'storeItem']);
    Route::put('/fortnight-items/{item}', [FortnightController::class, 'updateItem']);
    Route::delete('/fortnight-items/{item}', [FortnightController::class, 'destroyItem']);
    Route::post('/fortnight-items/{item}/complete', [FortnightController::class, 'completeItem']);
    Route::get('/income-sources', [FortnightController::class, 'sources']);
    Route::post('/income-sources', [FortnightController::class, 'store']);
    Route::put('/income-sources/{incomeSource}', [FortnightController::class, 'update']);
    Route::delete('/income-sources/{incomeSource}', [FortnightController::class, 'destroy']);
    Route::post('/income-sources/{incomeSource}/received', [FortnightController::class, 'received']);
    Route::post('/income-sources/{incomeSource}/skip', [FortnightController::class, 'skip']);

    // Eventos del año (aguinaldo, Navidad, regreso a clases...)
    Route::get('/events', [AnnualEventController::class, 'index']);
    Route::get('/events/windfall', [AnnualEventController::class, 'windfall']);
    Route::post('/events/templates', [AnnualEventController::class, 'fromTemplates']);
    Route::post('/events', [AnnualEventController::class, 'store']);
    Route::put('/events/{event}', [AnnualEventController::class, 'update']);
    Route::delete('/events/{event}', [AnnualEventController::class, 'destroy']);
    Route::post('/events/{event}/savings', [AnnualEventController::class, 'save']);
    Route::post('/events/{event}/complete', [AnnualEventController::class, 'complete']);
    Route::delete('/event-savings/{saving}', [AnnualEventController::class, 'destroySaving']);

    // Mi salud (solo lo que cuesta)
    Route::get('/health', [HealthController::class, 'index']);
    Route::post('/health/expenses', [HealthController::class, 'storeExpense']);
    Route::put('/health/expenses/{expense}', [HealthController::class, 'updateExpense']);
    Route::delete('/health/expenses/{expense}', [HealthController::class, 'destroyExpense']);
    Route::post('/health/people', [HealthController::class, 'storePerson']);
    Route::put('/health/people/{person}', [HealthController::class, 'updatePerson']);
    Route::delete('/health/people/{person}', [HealthController::class, 'destroyPerson']);
    Route::post('/health/policies', [HealthController::class, 'storePolicy']);
    Route::put('/health/policies/{policy}', [HealthController::class, 'updatePolicy']);
    Route::delete('/health/policies/{policy}', [HealthController::class, 'destroyPolicy']);
    Route::post('/health/checkups', [HealthController::class, 'storeCheckup']);
    Route::put('/health/checkups/{checkup}', [HealthController::class, 'updateCheckup']);
    Route::delete('/health/checkups/{checkup}', [HealthController::class, 'destroyCheckup']);

    // Mi retiro (Afore, Ley 97)
    Route::get('/retirement', [RetirementController::class, 'index']);
    Route::put('/retirement/profile', [RetirementController::class, 'saveProfile']);
    Route::put('/retirement/balance', [RetirementController::class, 'updateBalance']);
    Route::delete('/retirement/snapshots/{id}', [RetirementController::class, 'destroySnapshot']);
    Route::post('/retirement/contributions', [RetirementController::class, 'storeContribution']);
    Route::put('/retirement/contributions/{contribution}', [RetirementController::class, 'updateContribution']);
    Route::delete('/retirement/contributions/{contribution}', [RetirementController::class, 'destroyContribution']);

    // Deducibles (declaración anual)
    Route::get('/deductions', [DeductionController::class, 'index']);
    Route::put('/deductions/income', [DeductionController::class, 'income']);
    Route::patch('/transactions/{transaction}/deductible', [DeductionController::class, 'mark']);
    Route::post('/deductions', [DeductionController::class, 'store']);
    Route::put('/deductions/{deduction}', [DeductionController::class, 'update']);
    Route::delete('/deductions/{deduction}', [DeductionController::class, 'destroy']);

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
    Route::post('/vehicle-documents/{document}/file', [VehicleLogController::class, 'uploadDocumentFile']);
    Route::get('/vehicle-documents/{document}/file', [VehicleLogController::class, 'documentFile']);
    Route::delete('/vehicle-documents/{document}/file', [VehicleLogController::class, 'destroyDocumentFile']);
    Route::post('/vehicles/{vehicle}/tires', [VehicleLogController::class, 'storeTire']);
    Route::post('/vehicles/{vehicle}/tires/rotate', [VehicleLogController::class, 'rotateTires']);
    Route::put('/vehicle-tires/{tire}', [VehicleLogController::class, 'updateTire']);
    Route::delete('/vehicle-tires/{tire}', [VehicleLogController::class, 'destroyTire']);
    Route::apiResource('vehicles', VehicleController::class);

    // Mi casa
    Route::get('/home-providers', [HomeController::class, 'providers']);
    Route::post('/home-providers', [HomeController::class, 'storeProvider']);
    Route::put('/home-providers/{provider}', [HomeController::class, 'updateProvider']);
    Route::delete('/home-providers/{provider}', [HomeController::class, 'destroyProvider']);
    Route::post('/homes/{home}/equipment', [HomeController::class, 'storeEquipment']);
    Route::put('/home-equipment/{equipment}', [HomeController::class, 'updateEquipment']);
    Route::delete('/home-equipment/{equipment}', [HomeController::class, 'destroyEquipment']);
    Route::post('/homes/{home}/maintenance-items', [HomeController::class, 'storeItem']);
    Route::put('/home-maintenance-items/{item}', [HomeController::class, 'updateItem']);
    Route::delete('/home-maintenance-items/{item}', [HomeController::class, 'destroyItem']);
    Route::post('/homes/{home}/services', [HomeLogController::class, 'storeService']);
    Route::put('/home-services/{service}', [HomeLogController::class, 'updateService']);
    Route::delete('/home-services/{service}', [HomeLogController::class, 'destroyService']);
    Route::post('/homes/{home}/bills', [HomeLogController::class, 'storeBill']);
    Route::put('/home-bills/{bill}', [HomeLogController::class, 'updateBill']);
    Route::delete('/home-bills/{bill}', [HomeLogController::class, 'destroyBill']);
    Route::post('/homes/{home}/documents', [HomeLogController::class, 'storeDocument']);
    Route::put('/home-documents/{document}', [HomeLogController::class, 'updateDocument']);
    Route::delete('/home-documents/{document}', [HomeLogController::class, 'destroyDocument']);
    Route::post('/home-documents/{document}/file', [HomeLogController::class, 'uploadDocumentFile']);
    Route::get('/home-documents/{document}/file', [HomeLogController::class, 'documentFile']);
    Route::delete('/home-documents/{document}/file', [HomeLogController::class, 'destroyDocumentFile']);
    // Mi casa · patrimonio
    Route::post('/homes/{home}/valuations', [HomeWealthController::class, 'storeValuation']);
    Route::put('/home-valuations/{valuation}', [HomeWealthController::class, 'updateValuation']);
    Route::delete('/home-valuations/{valuation}', [HomeWealthController::class, 'destroyValuation']);
    Route::post('/homes/{home}/mortgages', [HomeWealthController::class, 'storeMortgage']);
    Route::put('/home-mortgages/{mortgage}', [HomeWealthController::class, 'updateMortgage']);
    Route::delete('/home-mortgages/{mortgage}', [HomeWealthController::class, 'destroyMortgage']);
    Route::post('/home-mortgages/{mortgage}/statements', [HomeWealthController::class, 'storeStatement']);
    Route::delete('/home-mortgage-statements/{statement}', [HomeWealthController::class, 'destroyStatement']);
    // Mi casa · proyectos
    Route::post('/homes/{home}/projects', [HomeProjectController::class, 'store']);
    Route::put('/home-projects/{project}', [HomeProjectController::class, 'update']);
    Route::delete('/home-projects/{project}', [HomeProjectController::class, 'destroy']);
    Route::post('/home-projects/{project}/quotes', [HomeProjectController::class, 'storeQuote']);
    Route::put('/home-project-quotes/{quote}', [HomeProjectController::class, 'updateQuote']);
    Route::post('/home-project-quotes/{quote}/choose', [HomeProjectController::class, 'chooseQuote']);
    Route::delete('/home-project-quotes/{quote}', [HomeProjectController::class, 'destroyQuote']);
    Route::post('/home-projects/{project}/expenses', [HomeProjectController::class, 'storeExpense']);
    Route::put('/home-project-expenses/{expense}', [HomeProjectController::class, 'updateExpense']);
    Route::delete('/home-project-expenses/{expense}', [HomeProjectController::class, 'destroyExpense']);
    Route::post('/home-projects/{project}/tasks', [HomeProjectController::class, 'storeTask']);
    Route::patch('/home-project-tasks/{task}', [HomeProjectController::class, 'updateTask']);
    Route::delete('/home-project-tasks/{task}', [HomeProjectController::class, 'destroyTask']);
    Route::apiResource('homes', HomeController::class);

    // Súper: tiendas, productos con historial de precios y listas de compra
    Route::get('/stores', [ProductController::class, 'stores']);
    Route::post('/stores', [ProductController::class, 'storeStore']);
    Route::put('/stores/{store}', [ProductController::class, 'updateStore']);
    Route::delete('/stores/{store}', [ProductController::class, 'destroyStore']);
    Route::post('/products/seed', [ProductController::class, 'seed']);
    Route::post('/products/household', [ProductController::class, 'household']);
    Route::post('/products/{product}/prices', [ProductController::class, 'addPriceRecord']);
    Route::delete('/product-prices/{price}', [ProductController::class, 'destroyPrice']);
    Route::apiResource('products', ProductController::class);
    Route::get('/shopping/analysis', [ShoppingListController::class, 'analysis']);
    Route::get('/shopping-lists/suggest', [ShoppingListController::class, 'suggest']);
    Route::post('/shopping-lists/{shoppingList}/items', [ShoppingListController::class, 'addItem']);
    Route::patch('/shopping-list-items/{item}', [ShoppingListController::class, 'updateItem']);
    Route::delete('/shopping-list-items/{item}', [ShoppingListController::class, 'destroyItem']);
    Route::post('/shopping-lists/{shoppingList}/close', [ShoppingListController::class, 'close']);
    Route::post('/shopping-lists/{shoppingList}/reopen', [ShoppingListController::class, 'reopen']);
    Route::apiResource('shopping-lists', ShoppingListController::class);

    Route::post('/recurring-payments/{recurringPayment}/pay', [RecurringPaymentController::class, 'pay']);
    Route::post('/recurring-payments/{recurringPayment}/skip', [RecurringPaymentController::class, 'skip']);
    Route::apiResource('recurring-payments', RecurringPaymentController::class)->except('show');
});
