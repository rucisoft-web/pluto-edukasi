<?php

use App\Http\Controllers\GovController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\V1\IntegrationController as V1;
use Illuminate\Support\Facades\Route;

/*
 | Kontrak API v1 Pluto Edukasi (Bab 17). Spesifikasi: public/openapi.yaml
 | Autentikasi: Authorization: Bearer hub_… (pengguna) | pms_… (layanan modul) | pmd_… (perangkat Player)
 | Galat: {code, message, request_id}; 401/403/409/422/429 sesuai kondisi.
 */
Route::prefix('v1')->group(function () {
    Route::post('auth/token', [V1::class, 'token'])->middleware('throttle:10,1');
    Route::post('webhooks/payments/{provider}', [V1::class, 'paymentWebhook'])->middleware('throttle:120,1');

    Route::middleware(['bearer:user,service', 'throttle:600,1'])->group(function () {
        Route::get('schools', [V1::class, 'schools']);
        Route::get('memberships/me', [V1::class, 'membershipsMe']);
    });
    Route::middleware(['bearer:service', 'throttle:600,1'])->post('events/batch', [V1::class, 'events']);
    Route::middleware(['bearer:device', 'throttle:120,1'])->post('player/sync', [V1::class, 'playerSync']);

    Route::middleware(['bearer:user', 'throttle:240,1'])->group(function () {
        Route::post('schools/{id}/geocode', [V1::class, 'geocode'])->whereNumber('id');
        Route::post('workshops/{id}/register', [V1::class, 'register'])->whereNumber('id');
        Route::post('attendance/check-in', [V1::class, 'checkIn']);
        Route::post('memberships/{id}/renew', [V1::class, 'renew'])->whereNumber('id');

        Route::get('government/dashboard', [GovController::class, 'dashboard']);
        Route::get('government/maps', [GovController::class, 'maps']);
        Route::get('government/schools', [GovController::class, 'schools']);
        Route::get('government/schools/{id}', [GovController::class, 'school'])->whereNumber('id');
        Route::get('government/teachers', [GovController::class, 'teachers']);
        Route::get('government/follow-ups', [GovController::class, 'followUps']);
        Route::post('government/follow-ups', [GovController::class, 'createFollowUp']);
        Route::post('government/reports', [ReportController::class, 'store']);
        Route::get('reports/{id}', [ReportController::class, 'show']);
    });
});
