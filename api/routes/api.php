<?php

use App\Http\Controllers\Admin\AuditLogExportController;
use App\Http\Controllers\Admin\AuditLogIndexController;
use App\Http\Controllers\Admin\ImportCarriedApplyController;
use App\Http\Controllers\Admin\ImportConfirmController;
use App\Http\Controllers\Admin\ImportDiscardController;
use App\Http\Controllers\Admin\ImportEditController;
use App\Http\Controllers\Admin\ImportFileController;
use App\Http\Controllers\Admin\ImportIndexController;
use App\Http\Controllers\Admin\ImportRollBackController;
use App\Http\Controllers\Admin\ImportRowExcludeController;
use App\Http\Controllers\Admin\ImportRowIndexController;
use App\Http\Controllers\Admin\ImportRowStoreController;
use App\Http\Controllers\Admin\ImportRowUpdateController;
use App\Http\Controllers\Admin\ImportShowController;
use App\Http\Controllers\Admin\ImportStoreController;
use App\Http\Controllers\Admin\LoginController;
use App\Http\Controllers\Admin\LogoutController;
use App\Http\Controllers\Admin\MeController;
use App\Http\Controllers\Admin\MePasswordController;
use App\Http\Controllers\Admin\OpsDigestController;
use App\Http\Controllers\Admin\OpsDigestSendController;
use App\Http\Controllers\Admin\OpsLoadTestIndexController;
use App\Http\Controllers\Admin\OpsLoadTestStoreController;
use App\Http\Controllers\Admin\OpsSummaryController;
use App\Http\Controllers\Admin\StCheckReviewController;
use App\Http\Controllers\Admin\StCheckRunController;
use App\Http\Controllers\Admin\StCheckShowController;
use App\Http\Controllers\Admin\UserIndexController;
use App\Http\Controllers\Admin\UserStoreController;
use App\Http\Controllers\Admin\UserUpdateController;
use App\Http\Controllers\Ask\AskController;
use App\Http\Controllers\Ask\AskStatusController;
use App\Http\Controllers\DataQuality\DataQualityIssuesController;
use App\Http\Controllers\DataQuality\DataQualitySummaryController;
use App\Http\Controllers\Ops\OpsDigestDispatchController;
use App\Http\Controllers\Ops\OpsReportStoreController;
use App\Http\Controllers\Ops\StCheckStoreController;
use App\Http\Controllers\PingController;
use App\Http\Controllers\Sites\SiteExportController;
use App\Http\Controllers\Sites\SiteFiltersController;
use App\Http\Controllers\Sites\SiteIndexController;
use App\Http\Controllers\Stats\BreakdownController;
use App\Http\Controllers\Stats\OperatorsController;
use App\Http\Controllers\Stats\OverviewController;
use App\Http\Controllers\Stats\PowerBandsController;
use App\Http\Controllers\Stats\StatesController;
use App\Http\Controllers\Stats\TrendController;
use Illuminate\Support\Facades\Route;

Route::get('/ping', PingController::class)->name('ping');

// Public, read-only dashboard statistics. Rate limited by the api group,
// cached server-side per import and cacheable by browsers for 5 minutes.
// `?view=st` counts the rows as ST's own report does (App\Stats\StatsView).
Route::prefix('stats')
    ->name('stats.')
    ->middleware(['cache.headers:public;max_age=300;etag', 'stats.view'])
    ->group(function (): void {
        Route::get('/overview', OverviewController::class)->name('overview');
        Route::get('/states', StatesController::class)->name('states');
        Route::get('/operators', OperatorsController::class)->name('operators');
        Route::get('/power-bands', PowerBandsController::class)->name('power-bands');
        Route::get('/trend', TrendController::class)->name('trend');
        Route::get('/breakdown', BreakdownController::class)->name('breakdown');
    });

// Explorer and Data Quality: same caching as the stats. The CSV export is
// streamed, so it sets its own Cache-Control instead of an ETag.
Route::middleware('cache.headers:public;max_age=300;etag')->group(function (): void {
    Route::get('/sites', SiteIndexController::class)->middleware('stats.view')->name('sites.index');
    Route::get('/sites/filters', SiteFiltersController::class)->name('sites.filters');
    Route::get('/data-quality', DataQualitySummaryController::class)->name('data-quality.summary');
    Route::get('/data-quality/issues', DataQualityIssuesController::class)->name('data-quality.issues');
});

Route::get('/sites/export', SiteExportController::class)->middleware('stats.view')->name('sites.export');

// Ask the data: a chat model answers from the stats above. Never cached by
// browsers; a few questions a minute per IP and a daily cap for everyone.
Route::get('/ask', AskStatusController::class)->name('ask.status');
Route::post('/ask', AskController::class)->middleware(['throttle:ask', 'stats.view'])->name('ask');

// Admin accounts, Sanctum bearer tokens. Never cached. The main admin (owner)
// manages the other accounts, gives each the pages it may use (`page:`), and
// alone reads the audit log.
Route::prefix('admin')->name('admin.')->group(function (): void {
    Route::post('/login', LoginController::class)->middleware('throttle:admin-login')->name('login');

    Route::middleware(['auth:sanctum', 'admin.active'])->group(function (): void {
        Route::post('/logout', LogoutController::class)->name('logout');
        Route::get('/me', MeController::class)->name('me');
        Route::post('/me/password', MePasswordController::class)->middleware('throttle:5,10')->name('me.password');
        Route::middleware('page:imports')->group(function (): void {
            Route::get('/imports', ImportIndexController::class)->name('imports.index');
            Route::post('/imports', ImportStoreController::class)->name('imports.store');
            Route::post('/imports/rollback', ImportRollBackController::class)->name('imports.rollback');
            Route::post('/imports/edit', ImportEditController::class)->name('imports.edit');
            Route::get('/imports/{import}', ImportShowController::class)->whereNumber('import')->name('imports.show');
            Route::post('/imports/{import}/confirm', ImportConfirmController::class)->whereNumber('import')->name('imports.confirm');
            Route::post('/imports/{import}/discard', ImportDiscardController::class)->whereNumber('import')->name('imports.discard');
            Route::get('/imports/{import}/file', ImportFileController::class)->whereNumber('import')->name('imports.file');
            Route::get('/imports/{import}/rows', ImportRowIndexController::class)->whereNumber('import')->name('imports.rows.index');
            Route::post('/imports/{import}/rows', ImportRowStoreController::class)->whereNumber('import')->name('imports.rows.store');
            Route::patch('/imports/{import}/rows/{row}', ImportRowUpdateController::class)->whereNumber(['import', 'row'])->name('imports.rows.update');
            Route::post('/imports/{import}/rows/{row}/exclude', ImportRowExcludeController::class)->whereNumber(['import', 'row'])->name('imports.rows.exclude');
            Route::post('/imports/{import}/carried/apply', ImportCarriedApplyController::class)->whereNumber('import')->name('imports.carried.apply');
            Route::get('/st-check', StCheckShowController::class)->name('st-check.show');
            Route::post('/st-check/run', StCheckRunController::class)->middleware('throttle:3,10')->name('st-check.run');
            Route::post('/st-check/{check}/review', StCheckReviewController::class)->whereNumber('check')->name('st-check.review');
        });
        Route::middleware('page:ops')->group(function (): void {
            Route::get('/ops', OpsSummaryController::class)->name('ops');
            Route::get('/ops/digest', OpsDigestController::class)->name('ops.digest');
            Route::post('/ops/digest/send', OpsDigestSendController::class)->middleware('throttle:5,10')->name('ops.digest.send');
            Route::get('/ops/load-test', OpsLoadTestIndexController::class)->name('ops.load-test.index');
            Route::post('/ops/load-test', OpsLoadTestStoreController::class)->middleware('throttle:3,10')->name('ops.load-test.store');
        });

        Route::middleware('page:audit')->group(function (): void {
            Route::get('/audit-logs', AuditLogIndexController::class)->name('audit-logs');
            Route::get('/audit-logs/export', AuditLogExportController::class)->name('audit-logs.export');
        });
        Route::middleware('page:users')->group(function (): void {
            Route::get('/users', UserIndexController::class)->name('users.index');
            Route::post('/users', UserStoreController::class)->name('users.store');
            Route::patch('/users/{user}', UserUpdateController::class)->whereNumber('user')->name('users.update');
        });
    });
});

// CI reports run summaries for the CloudOps dashboard, with the OPS_INGEST_TOKEN
// bearer token (not an admin session).
Route::post('/ops/reports', OpsReportStoreController::class)->middleware('throttle:30,1')->name('ops.reports.store');
// CI asks for the daily (and on Mondays the weekly) report to be emailed after the nightly run.
Route::post('/ops/digest', OpsDigestDispatchController::class)->middleware('throttle:6,60')->name('ops.digest.dispatch');
// CI posts the daily check of ST's website: the fetched register, or why it could not be fetched.
Route::post('/ops/st-check', StCheckStoreController::class)->middleware('throttle:10,60')->name('ops.st-check.store');
