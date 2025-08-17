<?php

use App\Http\Controllers\ProgressController;
use App\Http\Controllers\ReminderController;
use Illuminate\Support\Facades\Route;

// Progress Routes
Route::get('progress', [ProgressController::class, 'index']);
Route::get('progress/{user}', [ProgressController::class, 'userProgress']);

// Reminders Routes
Route::apiResource('reminders', ReminderController::class);
Route::post('reminders/{reminder}/done', [ReminderController::class, 'markDone']);
