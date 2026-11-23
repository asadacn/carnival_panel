<?php

use App\Http\Controllers\API\HotspotZoneController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| is assigned the "api" middleware group. Enjoy building your API!
|
*/

Route::middleware('auth:api')->group(function () {
    Route::get('/user', function (Request $request) {
        return $request->user();
    });

    Route::get('htzones', [HotspotZoneController::class, 'index']);
    Route::get('htzones/show/{id}', [HotspotZoneController::class, 'show']);
    Route::put('htzones/update/{id}', [HotspotZoneController::class, 'update']);
});

// MikroTik auto block: the router calls these itself (secret token in the URL, no login).
Route::match(['get', 'post'], 'mikrotik/{token}/sync', [App\Http\Controllers\API\MikrotikSyncController::class, 'sync'])
    ->where('token', '[A-Za-z0-9]{20,80}')->name('mikrotik.router.sync');
Route::get('mikrotik/{token}/install.rsc', [App\Http\Controllers\API\MikrotikSyncController::class, 'install'])
    ->where('token', '[A-Za-z0-9]{20,80}')->name('mikrotik.router.install');
Route::get('mikrotik/{token}/backup-key.pub', [App\Http\Controllers\API\MikrotikSyncController::class, 'backupKey'])
    ->where('token', '[A-Za-z0-9]{20,80}')->name('mikrotik.router.backup-key');
