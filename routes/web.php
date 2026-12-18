<?php

use App\Http\Controllers\Admin\GatewaySettingsController;
use App\Http\Controllers\CompanyLookupController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\FilingDraftController;
use App\Http\Controllers\FilingImportController;
use App\Http\Controllers\FilingWorkflowController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\SubmissionHistoryController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => auth()->check() ? redirect()->route('dashboard') : redirect()->route('login'));

Route::middleware('auth')->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/approval', [FilingDraftController::class, 'approvalQueue'])->name('approval.index');
    Route::get('/filings/submissions', [SubmissionHistoryController::class, 'index'])->name('filings.submissions.index');
    Route::get('/company-lookup', [CompanyLookupController::class, 'index'])->name('companies.lookup');
    Route::post('/company-lookup', [CompanyLookupController::class, 'search'])->middleware('throttle:20,1')->name('companies.lookup.search');

    Route::get('/filings/import', [FilingImportController::class, 'index'])->name('filings.import');
    Route::get('/filings/template', [FilingImportController::class, 'template'])->name('filings.template');
    Route::post('/filings/import', [FilingImportController::class, 'store'])->middleware('throttle:10,1')->name('filings.import.store');
    Route::get('/filings/{filingDraft}', [FilingDraftController::class, 'show'])->whereNumber('filingDraft')->name('filings.show');
    Route::get('/filings/{filingDraft}/preview', [FilingWorkflowController::class, 'preview'])->whereNumber('filingDraft')->name('filings.preview');
    Route::get('/filings/{filingDraft}/edit', [FilingDraftController::class, 'edit'])->whereNumber('filingDraft')->name('filings.edit');
    Route::put('/filings/{filingDraft}', [FilingDraftController::class, 'update'])->whereNumber('filingDraft')->middleware('throttle:20,1')->name('filings.update');
    Route::delete('/filings/{filingDraft}', [FilingDraftController::class, 'destroy'])->whereNumber('filingDraft')->name('filings.destroy');
    Route::post('/filings/{filingDraft}/submissions/{submission}/correction', [FilingDraftController::class, 'createCorrection'])->whereNumber('filingDraft')->whereNumber('submission')->name('filings.corrections.store');

    Route::get('/filings/{filingDraft}/disclosures', [FilingWorkflowController::class, 'disclosures'])->whereNumber('filingDraft')->name('filings.disclosures');
    Route::put('/filings/{filingDraft}/disclosures', [FilingWorkflowController::class, 'saveDisclosures'])->whereNumber('filingDraft')->name('filings.disclosures.save');
    Route::post('/filings/{filingDraft}/accountant-review', [FilingWorkflowController::class, 'accountantReview'])->whereNumber('filingDraft')->name('filings.accountant-review');
    Route::post('/filings/{filingDraft}/director-approval', [FilingWorkflowController::class, 'directorApprove'])->whereNumber('filingDraft')->name('filings.director-approval');
    Route::post('/filings/{filingDraft}/snapshot', [FilingWorkflowController::class, 'snapshot'])->whereNumber('filingDraft')->name('filings.snapshot');
    Route::post('/filings/{filingDraft}/ixbrl/generate', [FilingWorkflowController::class, 'generate'])->whereNumber('filingDraft')->name('filings.ixbrl');
    Route::post('/filings/{filingDraft}/ixbrl/validate', [FilingWorkflowController::class, 'validateIxbrl'])->whereNumber('filingDraft')->name('filings.ixbrl.validate');
    Route::post('/filings/{filingDraft}/package', [FilingWorkflowController::class, 'package'])->whereNumber('filingDraft')->name('filings.package');
    Route::post('/filings/{filingDraft}/simulated-submit', [FilingWorkflowController::class, 'submitSimulated'])->whereNumber('filingDraft')->name('filings.simulated-submit');
    Route::post('/filings/{filingDraft}/companies-house-test-submit', [FilingWorkflowController::class, 'submitCompaniesHouseTest'])->whereNumber('filingDraft')->middleware('throttle:3,1')->name('filings.companies-house-test-submit');
    Route::post('/filings/{filingDraft}/submissions/{submission}/poll', [FilingWorkflowController::class, 'pollSimulated'])->whereNumber('filingDraft')->whereNumber('submission')->name('filings.submissions.poll');
    Route::post('/filings/{filingDraft}/companies-house-submissions/{submission}/poll', [FilingWorkflowController::class, 'pollCompaniesHouseStatus'])->whereNumber('filingDraft')->whereNumber('submission')->middleware('throttle:20,1')->name('filings.companies-house-status.poll');

    Route::get('/admin/taxonomy-mappings', [FilingWorkflowController::class, 'taxonomy'])->name('admin.taxonomy-mappings.index');
    Route::put('/admin/taxonomy-mappings/{mapping}', [FilingWorkflowController::class, 'updateTaxonomy'])->name('admin.taxonomy-mappings.update');

    Route::middleware('admin')->prefix('admin')->name('admin.')->group(function () {
        Route::get('/gateway-settings', [GatewaySettingsController::class, 'edit'])->name('gateway-settings.edit');
        Route::put('/gateway-settings', [GatewaySettingsController::class, 'update'])->name('gateway-settings.update');
        Route::post('/gateway-settings/test-api', [GatewaySettingsController::class, 'testApi'])->middleware('throttle:5,1')->name('gateway-settings.test-api');
        Route::get('/accountant-reviewers', [FilingWorkflowController::class, 'accountantReviewers'])->name('accountant-reviewers.index');
        Route::put('/users/{user}/accountant-reviewer', [FilingWorkflowController::class, 'setAccountantRole'])->name('users.accountant-reviewer');
    });

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

Route::get('/companies-house/sandbox-requirements/download', function () {
    $path = storage_path('app/docs/Companies-House-Sandbox-Testing-Requirements.docx');
    abort_unless(file_exists($path), 404);

    return response()->download($path, 'Companies-House-Sandbox-Testing-Requirements.docx');
})->middleware('auth')->name('companies-house.sandbox-requirements.download');

Route::get('/companies-house/project-clarifications/download', function () {
    $path = storage_path('app/docs/Companies-House-Project-Clarifications-for-Sir.docx');
    abort_unless(file_exists($path), 404);

    return response()->download($path, 'Companies-House-Project-Clarifications-for-Sir.docx');
})->middleware('auth')->name('companies-house.project-clarifications.download');

require __DIR__.'/auth.php';
