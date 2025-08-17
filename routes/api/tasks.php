<?php

use App\Http\Controllers\TaskController;
use App\Http\Controllers\NoteController;
use App\Http\Controllers\GoalController;
use Illuminate\Support\Facades\Route;

// Tasks Routes
Route::apiResource('tasks', TaskController::class);
Route::post('tasks/{task}/complete', [TaskController::class, 'complete']);

// Notes Routes
Route::apiResource('notes', NoteController::class);
Route::get('subjects/{subject}/notes', [NoteController::class, 'subjectNotes']);

// Goals Routes
Route::apiResource('goals', GoalController::class);
Route::post('goals/{goal}/complete', [GoalController::class, 'complete']);
