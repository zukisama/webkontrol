<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\GDriveOAuthController;
use Illuminate\Support\Facades\Route;

Route::get('/', DashboardController::class);
Route::get('/gdrive/oauth/callback', GDriveOAuthController::class);
