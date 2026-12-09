<?php

use App\Http\Controllers\PingController;
use App\Http\Controllers\Stats\OperatorsController;
use App\Http\Controllers\Stats\OverviewController;
use App\Http\Controllers\Stats\PowerBandsController;
use App\Http\Controllers\Stats\StatesController;
use App\Http\Controllers\Stats\TrendController;
use Illuminate\Support\Facades\Route;

Route::get('/ping', PingController::class)->name('ping');

// Public, read-only dashboard statistics. Rate limited by the api group,
// cached server-side per import and cacheable by browsers for 5 minutes.
Route::prefix('stats')
    ->name('stats.')
    ->middleware('cache.headers:public;max_age=300;etag')
    ->group(function (): void {
        Route::get('/overview', OverviewController::class)->name('overview');
        Route::get('/states', StatesController::class)->name('states');
        Route::get('/operators', OperatorsController::class)->name('operators');
        Route::get('/power-bands', PowerBandsController::class)->name('power-bands');
        Route::get('/trend', TrendController::class)->name('trend');
    });
