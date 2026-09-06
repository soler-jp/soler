<?php

use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\BlueReturnStatementPdfController;
use App\Http\Controllers\PortalController;
use App\Http\Controllers\SandboxController;
use App\Http\Controllers\SetupController;
use App\Livewire\Pages\ProposalWorkflow;
use Illuminate\Support\Facades\Route;

Route::view('/', 'welcome');

if (config('sandbox.enabled')) {
    Route::get('/sandbox', [SandboxController::class, 'index'])->name('sandbox.index');
    Route::post('/sandbox', [SandboxController::class, 'issue'])->name('sandbox.issue');
    Route::get('/sandbox/expired', [SandboxController::class, 'expired'])->name('sandbox.expired');
    Route::get('/sandbox/{token}', [SandboxController::class, 'enter'])->name('sandbox.enter');
}

Route::view('profile', 'profile')
    ->middleware(['auth', 'sandbox.active'])
    ->name('profile');

Route::middleware(['auth', 'sandbox.active'])->group(function () {

    Route::get('/dashboard', PortalController::class)->name('dashboard');
    Route::get('/initialize', [SetupController::class, 'initialize'])->name('initialize');
    Route::get('/help/accounting-basics', [SetupController::class, 'accountingBasics'])->name('help.accounting-basics');

    Route::get('/fixed-expenses', [PortalController::class, 'fixedExpenses'])
        ->name('fixed-expenses');
    Route::get('/recurring-incomes', [PortalController::class, 'recurringIncomes'])
        ->name('recurring-incomes');

    Route::get('/fixed-assets', [PortalController::class, 'fixedAssets'])
        ->name('fixed-assets.index');

    Route::get('/counterparties', [PortalController::class, 'counterparties'])
        ->name('counterparties.index');
    Route::get('/projects', [PortalController::class, 'projects'])->name('projects.index');
    Route::get('/credit-cards', [PortalController::class, 'creditCards'])
        ->name('credit-cards.index');
    Route::get('/proposals', ProposalWorkflow::class)
        ->name('proposals.workflow');

    Route::get('/blue-return-statement/pdf', [BlueReturnStatementPdfController::class, 'show'])
        ->name('blue-return-statement.pdf.show');
    Route::post('/blue-return-statement/pdf', [BlueReturnStatementPdfController::class, 'download'])
        ->name('blue-return-statement.pdf.download');

    Route::get('/transactions/revenues', [PortalController::class, 'transactionIndex'])
        ->defaults('kind', 'revenue')
        ->name('transactions.revenues');
    Route::get('/transactions/expenses', [PortalController::class, 'transactionIndex'])
        ->defaults('kind', 'expense')
        ->name('transactions.expenses');
    Route::get('/transactions/expense-types', [PortalController::class, 'transactionIndex'])
        ->defaults('kind', 'expense_type')
        ->name('transactions.expense-types');
    Route::get('/transactions/purchases', [PortalController::class, 'transactionIndex'])
        ->defaults('kind', 'purchase')
        ->name('transactions.purchases');
    Route::get('/transactions/others', [PortalController::class, 'transactionIndex'])
        ->defaults('kind', 'other')
        ->name('transactions.others');
    Route::get('/transactions/journal', [PortalController::class, 'transactionJournal'])
        ->name('transactions.journal');

    Route::get('/accounts/summary', [PortalController::class, 'accountSummary'])
        ->name('accounts.summary');

    Route::get('/consumption-tax-summary', [PortalController::class, 'consumptionTaxSummary'])
        ->name('consumption-tax-summary.index');

    Route::get('/fiscal-years', [PortalController::class, 'fiscalYears'])
        ->name('fiscal-years.index');
    Route::get('/payment-locations', [PortalController::class, 'paymentLocations'])
        ->name('payment-locations.index');

    Route::get('/audit-logs', [PortalController::class, 'auditLogs'])
        ->name('audit-logs.index');

});

Route::middleware(['auth', 'admin'])
    ->prefix('admin')
    ->group(function () {
        Route::get('/users', [UserController::class, 'index'])->name('admin.users');
    });

require __DIR__.'/auth.php';
