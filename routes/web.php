<?php

use App\Http\Controllers\CalculatorController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\FinanceController;
use App\Http\Controllers\OrderController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return auth()->guard()->check()
        ? redirect()->route('dashboard')
        : redirect()->route('login');
})->name('home');

Route::middleware(['auth'])->group(function () {
    Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // Daftar Job
    Route::get('jobs', [OrderController::class, 'index'])->name('jobs.index');
    Route::patch('jobs/{order}/status', [OrderController::class, 'updateStatus'])->name('jobs.status');
    Route::post('jobs/{order}/payments', [OrderController::class, 'storePayment'])->name('jobs.payments.store');
    Route::delete('jobs/{order}', [OrderController::class, 'destroyJob'])->name('jobs.destroy');

    // PDF SPK & Invoice (DomPDF A4)
    Route::get('jobs/{order}/pdf/spk', [OrderController::class, 'spkPdf'])->name('jobs.pdf.spk');
    Route::get('jobs/{order}/pdf/invoice', [OrderController::class, 'invoicePdf'])->name('jobs.pdf.invoice');

    // SPK
    Route::get('spk', [OrderController::class, 'spkForm'])->name('spk.index');
    Route::get('spk/{order}', [OrderController::class, 'spkForm'])->name('spk.edit');
    Route::post('spk', [OrderController::class, 'storeSpk'])->name('spk.store');
    Route::put('spk/{order}', [OrderController::class, 'updateSpk'])->name('spk.update');

    // Invoice
    Route::get('invoices', [OrderController::class, 'invoiceForm'])->name('invoices.index');
    Route::post('invoices', [OrderController::class, 'storeInvoice'])->name('invoices.store');
    Route::get('invoices/{order}', [OrderController::class, 'invoiceForm'])->name('invoices.edit');
    Route::put('invoices/{order}', [OrderController::class, 'updateInvoice'])->name('invoices.update');
    Route::delete('invoices/{order}', [OrderController::class, 'destroyInvoice'])->name('invoices.destroy');

    // Keuangan v2
    Route::get('finance', [FinanceController::class, 'index'])->name('finance.index');
    Route::post('finance/entries', [FinanceController::class, 'storeEntry'])->name('finance.entries.store');
    Route::post('finance/entries/{entry}/cancel', [FinanceController::class, 'cancelEntry'])->name('finance.entries.cancel');
    Route::post('finance/payments/{payment}/cancel', [FinanceController::class, 'cancelPayment'])->name('finance.payments.cancel');
    Route::post('finance/accounts/{account}/balance', [FinanceController::class, 'updateAccountBalance'])->name('finance.accounts.balance');
    Route::post('finance/masters/{entity}', [FinanceController::class, 'storeMaster'])->name('finance.masters.store');
    Route::get('finance/export', [FinanceController::class, 'exportCsv'])->name('finance.export');
    Route::get('finance/entries/{entry}/evidence', [FinanceController::class, 'downloadEvidence'])->name('finance.entries.evidence');

    // Kalkulator Penawaran Cetak
    Route::get('calculator', [CalculatorController::class, 'index'])->name('calculator.index');
    Route::post('calculator/quotes', [CalculatorController::class, 'storeQuote'])->name('calculator.quotes.store');
    Route::put('calculator/quotes/{quote}', [CalculatorController::class, 'updateQuote'])->name('calculator.quotes.update');
    Route::delete('calculator/quotes/{quote}', [CalculatorController::class, 'destroyQuote'])->name('calculator.quotes.destroy');
    Route::post('calculator/quotes/{quote}/to-spk', [CalculatorController::class, 'convertToSpk'])->name('calculator.quotes.toSpk');
    Route::post('calculator/quotes/{quote}/to-invoice', [CalculatorController::class, 'convertToInvoice'])->name('calculator.quotes.toInvoice');
    Route::get('calculator/quotes/{quote}/pdf', [CalculatorController::class, 'quotePdf'])->name('calculator.quotes.pdf');
    Route::post('calculator/presets', [CalculatorController::class, 'storePreset'])->name('calculator.presets.store');
    Route::delete('calculator/presets/{preset}', [CalculatorController::class, 'destroyPreset'])->name('calculator.presets.destroy');
    Route::post('calculator/papers', [CalculatorController::class, 'storePaper'])->name('calculator.papers.store');
    Route::delete('calculator/papers/{paper}', [CalculatorController::class, 'destroyPaper'])->name('calculator.papers.destroy');
});

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
