<?php

use App\Http\Controllers\StudySessionController;
use App\Http\Controllers\SubjectController;
use App\Http\Controllers\TopicController;
use Illuminate\Support\Facades\Route;

// Subjects Routes
Route::apiResource('subjects', SubjectController::class);
Route::post('subjects/create-with-schedule', [SubjectController::class, 'createWithSchedule']);
Route::post('subjects/{subject}/pomodoro-progress', [SubjectController::class, 'updatePomodoroProgress']);
Route::get('subjects/{subject}/daily-schedule', [SubjectController::class, 'getDailySchedule']);
Route::get('subjects/{subject}/topics', [SubjectController::class, 'topics']);
Route::get('subjects/{subject}/contribution-grid', [SubjectController::class, 'getContributionGrid']);

// Topics Routes
Route::apiResource('topics', TopicController::class);
Route::get('topics/{topic}/tasks', [TopicController::class, 'tasks']);

// Study Sessions Routes
Route::apiResource('study-sessions', StudySessionController::class);
Route::get('study-sessions/{session}/progress', [StudySessionController::class, 'progress']);

// Users & Contributions
Route::get('users/{user}/contributions', [SubjectController::class, 'showUserContributions']);
Route::post('subjects/create-with-topics', [SubjectController::class, 'createWithTopics']);
