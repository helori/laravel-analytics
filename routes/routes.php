<?php

use Helori\LaravelAnalytics\Http\Controllers\ApiController;
use Helori\LaravelAnalytics\Http\Controllers\ConfirmVisitController;
use Helori\LaravelAnalytics\Http\Middleware\AuthenticateToken;
use Illuminate\Support\Facades\Route;

// Confirmation of a visit by the page's JavaScript (resources/js/analytics.js)
Route::post(config('analytics.confirm.path'), ConfirmVisitController::class)
    ->middleware((array) config('analytics.confirm.middleware'))
    ->name('analytics.confirm');

// API read by the control tower
Route::prefix(config('analytics.api.prefix'))
    ->middleware(array_merge([AuthenticateToken::class], (array) config('analytics.api.middleware')))
    ->name('analytics.')
    ->group(function(){
        Route::get('summary', [ApiController::class, 'summary'])->name('summary');
        Route::get('breakdown', [ApiController::class, 'breakdown'])->name('breakdown');
    });
