<?php

use App\Http\Controllers\PublicController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Public API routes for catcomputerpoint.com
|--------------------------------------------------------------------------
| All routes here are prefixed with /api by RouteServiceProvider.
|
| Public (no auth, rate-limited):
|   GET  /api/ping                -> health check
|   GET  /api/courses             -> list active courses for website dropdowns
|   GET  /api/website-banner      -> currently live top banner (or null)
|   GET  /api/website-modal       -> currently live pop-up modal (or null)
|   POST /api/leads               -> submit a demo-booking form (stricter throttle)
|
| Admin-token protected (X-Admin-Token header or ?admin_token=…):
|   GET  /api/leads               -> list recent leads
*/

Route::get('/ping',           [PublicController::class, 'ping']);

Route::get('/courses',        [PublicController::class, 'courses']);
Route::get('/website-banner', [PublicController::class, 'banner']);
Route::get('/website-modal',  [PublicController::class, 'modal']);

Route::post('/leads', [PublicController::class, 'submitLead'])
    ->middleware('throttle:leads-submit');

Route::middleware('admin.token')->group(function () {
    Route::get('/leads', [PublicController::class, 'listLeads']);
});
