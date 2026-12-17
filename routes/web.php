<?php

use App\Http\Controllers\Admin\GatewaySettingsController;
use App\Http\Controllers\CompanyLookupController;
use App\Http\Controllers\FilingDraftController;
use App\Http\Controllers\FilingImportController;
use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return auth()->check() ? redirect()->route('dashboard') : redirect()->route('login');
});
Route::middleware('auth')->group(function () {
    Route::get('/dashboard', fn () => view('dashboard'))->name('dashboard');
    Route::get('/company-lookup', [CompanyLookupController::class, 'index'])->name('companies.lookup');
    Route::post('/company-lookup', [CompanyLookupController::class, 'search'])->middleware('throttle:20,1')->name('companies.lookup.search');
    Route::get('/filings/import', [FilingImportController::class, 'index'])->name('filings.import');
    Route::get('/filings/template', [FilingImportController::class, 'template'])->name('filings.template');
    Route::post('/filings/import', [FilingImportController::class, 'store'])->middleware('throttle:10,1')->name('filings.import.store');
    Route::get('/filings/{filingDraft}', [FilingDraftController::class, 'show'])->whereNumber('filingDraft')->name('filings.show');
    Route::get('/filings/{filingDraft}/edit', [FilingDraftController::class, 'edit'])->whereNumber('filingDraft')->name('filings.edit');
    Route::put('/filings/{filingDraft}', [FilingDraftController::class, 'update'])->whereNumber('filingDraft')->middleware('throttle:20,1')->name('filings.update');
    Route::middleware('admin')->prefix('admin')->name('admin.')->group(function () {
        Route::get('/gateway-settings', [GatewaySettingsController::class, 'edit'])->name('gateway-settings.edit');
        Route::put('/gateway-settings', [GatewaySettingsController::class, 'update'])->name('gateway-settings.update');
        Route::post('/gateway-settings/test-api', [GatewaySettingsController::class, 'testApi'])->middleware('throttle:5,1')->name('gateway-settings.test-api');
    });
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});
Route::get('/companies-house/sandbox-requirements/download', function () {
    $path = storage_path('app/docs/Companies-House-Sandbox-Testing-Requirements.docx');
    abort_unless(file_exists($path), 404);

    return response()->download($path, 'Companies-House-Sandbox-Testing-Requirements.docx');
})->name('companies-house.sandbox-requirements.download');
Route::get('/companies-house/project-clarifications/download', function () {
    $path = storage_path('app/docs/Companies-House-Project-Clarifications-for-Sir.docx');
    abort_unless(file_exists($path), 404);

    return response()->download($path, 'Companies-House-Project-Clarifications-for-Sir.docx');
})->name('companies-house.project-clarifications.download');
require __DIR__.'/auth.php';
