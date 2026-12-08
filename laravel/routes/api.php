<?php

use App\Http\Controllers\Api\ConfigController;
use App\Http\Controllers\Api\GDriveAutoCutController;
use App\Http\Controllers\Api\LogController;
use App\Http\Controllers\Api\SystemStatusController;
use App\Http\Controllers\Api\WebsiteMonitorController;
use App\Http\Controllers\Api\WhatsAppBridgeController;
use App\Http\Controllers\Api\WhatsAppWebhookController;
use Illuminate\Support\Facades\Route;

Route::get('/config', [ConfigController::class, 'show']);
Route::post('/config', [ConfigController::class, 'update']);

Route::get('/logs', [LogController::class, 'index']);
Route::delete('/logs', [LogController::class, 'clear']);

Route::get('/system/status', SystemStatusController::class);
Route::get('/wa/status', [WhatsAppBridgeController::class, 'status']);
Route::get('/wa/groups', [WhatsAppBridgeController::class, 'groups']);
Route::post('/wa/logout', [WhatsAppBridgeController::class, 'logout']);
Route::post('/wa/incoming', [WhatsAppWebhookController::class, 'store']);

Route::get('/gdrive/config', [GDriveAutoCutController::class, 'config']);
Route::post('/gdrive/config', [GDriveAutoCutController::class, 'updateConfig']);
Route::post('/gdrive/template', [GDriveAutoCutController::class, 'uploadTemplate']);
Route::post('/gdrive/local-folder', [GDriveAutoCutController::class, 'browseLocalFolder']);
Route::get('/gdrive/local-folder', [GDriveAutoCutController::class, 'localFolderResult']);
Route::get('/gdrive/status', [GDriveAutoCutController::class, 'status']);
Route::post('/gdrive/auth', [GDriveAutoCutController::class, 'auth']);
Route::get('/gdrive/folders', [GDriveAutoCutController::class, 'folders']);
Route::post('/gdrive/start', [GDriveAutoCutController::class, 'start']);
Route::post('/gdrive/stop', [GDriveAutoCutController::class, 'stop']);
Route::post('/gdrive/clear-history', [GDriveAutoCutController::class, 'clearHistory']);

Route::get('/monitor/websites', [WebsiteMonitorController::class, 'index']);
Route::post('/monitor/sync', [WebsiteMonitorController::class, 'sync']);
Route::post('/monitor/check', [WebsiteMonitorController::class, 'check']);
