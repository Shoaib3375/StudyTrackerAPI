<?php

use App\Http\Controllers\Auth\GoogleAuthController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
*/

// Public routes
require __DIR__ . '/api/auth.php';

// Google Authentication
Route::get('auth/google', [GoogleAuthController::class, 'redirectToGoogle']);
Route::get('auth/google/callback', [GoogleAuthController::class, 'handleGoogleCallback']);

// Protected routes
Route::middleware('auth:sanctum')->group(function () {
    // Include modular route files
    require __DIR__ . '/api/study.php';    // Study, Subjects, Topics routes
    require __DIR__ . '/api/tasks.php';    // Tasks, Notes, Goals routes
    require __DIR__ . '/api/progress.php'; // Progress and Reminders
});
