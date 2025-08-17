<?php

namespace App\Http\Controllers;

use App\Models\PomodoroSession;
use App\Models\Subject;
use App\Models\Task;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class PomodoroController extends ApiController
{
    public function start(Request $request)
    {
        $validated = $request->validate([
            'subject_id' => 'required|exists:subjects,id',
            'topic_id' => 'nullable|exists:topics,id',
            'task_id' => 'nullable|exists:tasks,id',
            'duration_minutes' => 'nullable|integer|min:1|max:120',
            'current_activity' => 'nullable|string|max:255'
        ]);

        // Check for active session
        $activeSession = Auth::user()->pomodoroSessions()
            ->whereIn('status', [
                PomodoroSession::STATUS_RUNNING,
                PomodoroSession::STATUS_PAUSED,
                PomodoroSession::STATUS_ON_BREAK
            ])
            ->first();

        if ($activeSession) {
            return $this->errorResponse('You have an active session running', 400);
        }

        // Verify subject belongs to user
        $subject = Auth::user()->subjects()->findOrFail($validated['subject_id']);

        // Default to standard 25-minute Pomodoro if no duration specified
        $duration = $validated['duration_minutes'] ?? PomodoroSession::STANDARD_POMODORO;

        $session = Auth::user()->pomodoroSessions()->create([
            'subject_id' => $validated['subject_id'],
            'topic_id' => $validated['topic_id'],
            'task_id' => $validated['task_id'],
            'started_at' => now(),
            'duration_minutes' => $duration,
            'status' => PomodoroSession::STATUS_RUNNING,
            'current_activity' => $validated['current_activity'] ?? 'Studying',
            'completed_minutes' => 0,
            'pomodoro_count' => 0
        ]);

        return $this->successResponse([
            'session' => $session->load(['subject', 'topic', 'task']),
            'next_break' => [
                'in_minutes' => PomodoroSession::STANDARD_POMODORO,
                'duration' => $session->getCurrentBreakDuration(),
                'is_long_break' => $session->shouldTakeLongBreak()
            ]
        ], 'Timer started successfully');
    }

    public function complete(PomodoroSession $session)
    {
        if ($session->user_id !== Auth::id()) {
            return $this->errorResponse('Unauthorized', 403);
        }

        if (!in_array($session->status, ['running', 'paused'])) {
            return $this->errorResponse('Session is not active', 400);
        }

        $session->update([
            'status' => 'completed',
            'completed_minutes' => $session->duration_minutes,
            'ended_at' => now()
        ]);

        // Update subject's daily contribution
        if ($session->subject_id) {
            $session->subject->updateDailyContribution(
                $session->started_at->format('Y-m-d'),
                $session->completed_minutes,
                $session->task_id ? [$session->task_id] : []
            );
        }

        return $this->successResponse([
            'session' => $session->fresh(['subject', 'task']),
            'daily_progress' => $session->subject?->getDailyProgress(now()->format('Y-m-d'))
        ], 'Session completed successfully');
    }

    public function pause(PomodoroSession $session)
    {
        if ($session->user_id !== Auth::id()) {
            return $this->errorResponse('Unauthorized', 403);
        }

        if ($session->status !== PomodoroSession::STATUS_RUNNING) {
            return $this->errorResponse('Session is not running', 400);
        }

        $session->status = PomodoroSession::STATUS_PAUSED;
        $session->save();

        return $this->successResponse([
            'session' => $session,
            'remaining_time' => $session->remaining_time,
            'completed_percentage' => round(($session->completed_minutes / $session->duration_minutes) * 100, 2)
        ], 'Timer paused successfully');
    }

    public function resume(PomodoroSession $session)
    {
        if ($session->user_id !== Auth::id()) {
            return $this->errorResponse('Unauthorized', 403);
        }

        if ($session->status !== PomodoroSession::STATUS_PAUSED) {
            return $this->errorResponse('Session is not paused', 400);
        }

        $session->status = PomodoroSession::STATUS_RUNNING;
        $session->save();

        return $this->successResponse([
            'session' => $session,
            'remaining_time' => $session->remaining_time,
            'completed_percentage' => round(($session->completed_minutes / $session->duration_minutes) * 100, 2)
        ], 'Timer resumed successfully');
    }

    public function startBreak(PomodoroSession $session)
    {
        if ($session->user_id !== Auth::id()) {
            return $this->errorResponse('Unauthorized', 403);
        }

        if ($session->status !== PomodoroSession::STATUS_RUNNING) {
            return $this->errorResponse('Session must be running to start break', 400);
        }

        $session->status = PomodoroSession::STATUS_ON_BREAK;
        $session->startBreak();

        return $this->successResponse([
            'session' => $session->fresh(),
            'break_info' => [
                'duration' => $session->getCurrentBreakDuration(),
                'is_long_break' => $session->shouldTakeLongBreak(),
                'remaining' => $session->getCurrentBreakTimeRemaining()
            ]
        ], 'Break started successfully');
    }

    public function endBreak(PomodoroSession $session)
    {
        if ($session->user_id !== Auth::id()) {
            return $this->errorResponse('Unauthorized', 403);
        }

        if ($session->status !== PomodoroSession::STATUS_ON_BREAK) {
            return $this->errorResponse('Session is not on break', 400);
        }

        $session->status = PomodoroSession::STATUS_RUNNING;
        $session->endBreak();

        return $this->successResponse([
            'session' => $session->fresh(),
            'next_pomodoro' => [
                'duration' => PomodoroSession::STANDARD_POMODORO,
                'remaining_for_long_break' => PomodoroSession::LONG_BREAK_INTERVAL -
                    ($session->pomodoro_count % PomodoroSession::LONG_BREAK_INTERVAL)
            ]
        ], 'Break ended successfully');
    }

    public function getDailySessions()
    {
        $sessions = Auth::user()->pomodoroSessions()
            ->with(['subject', 'topic', 'task'])
            ->whereDate('started_at', today())
            ->orderBy('started_at', 'desc')
            ->get();

        $stats = [
            'total_pomodoros' => $sessions->sum('pomodoro_count'),
            'total_minutes' => $sessions->sum('completed_minutes'),
            'completed_sessions' => $sessions->where('status', 'completed')->count(),
            'total_breaks' => $sessions->sum(function ($session) {
                return count($session->breaks ?? []);
            }),
            'subjects_studied' => $sessions->pluck('subject.name')->unique()->values()
        ];

        $bySubject = $sessions->groupBy('subject_id')
            ->map(function ($subjectSessions) {
                $subject = $subjectSessions->first()->subject;
                return [
                    'subject_name' => $subject->name,
                    'total_minutes' => $subjectSessions->sum('completed_minutes'),
                    'pomodoros_completed' => $subjectSessions->sum('pomodoro_count'),
                    'tasks_completed' => $subjectSessions
                        ->where('status', 'completed')
                        ->whereNotNull('task_id')
                        ->count()
                ];
            });

        return $this->successResponse([
            'sessions' => $sessions,
            'stats' => $stats,
            'by_subject' => $bySubject,
            'daily_goal_progress' => $this->calculateDailyGoalProgress($sessions)
        ], 'Daily sessions retrieved successfully');
    }

    private function calculateDailyGoalProgress($sessions)
    {
        $subjectProgress = [];
        foreach ($sessions->groupBy('subject_id') as $subjectId => $subjectSessions) {
            $subject = $subjectSessions->first()->subject;
            if (!$subject) continue;

            $totalMinutes = $subjectSessions->sum('completed_minutes');
            $goalMinutes = $subject->daily_study_minutes;

            $subjectProgress[$subject->name] = [
                'completed_minutes' => $totalMinutes,
                'goal_minutes' => $goalMinutes,
                'completion_percentage' => $goalMinutes > 0 ?
                    round(($totalMinutes / $goalMinutes) * 100, 2) : 0
            ];
        }

        return $subjectProgress;
    }
}
