<?php

namespace App\Http\Controllers;

use App\Models\Progress;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ProgressController extends ApiController
{
    public function index()
    {
        $user = Auth::user();
        $progress = Progress::with(['studySession.subject'])
            ->whereHas('studySession', function($query) use ($user) {
                $query->where('user_id', $user->id);
            })
            ->latest()
            ->get()
            ->groupBy('study_session.subject.name');

        $stats = [
            'total_study_time' => $progress->sum('time_spent'),
            'subjects_studied' => $progress->count(),
            'daily_average' => $progress->avg('time_spent'),
            'completion_rate' => $this->calculateCompletionRate($user)
        ];

        return $this->successResponse([
            'progress' => $progress,
            'stats' => $stats
        ], 'Progress retrieved successfully');
    }

    public function userProgress(User $user)
    {
        // Check if the requesting user has permission to view
        if (!$user->is_public && Auth::id() !== $user->id &&
            !in_array(Auth::id(), $user->study_friends ?? [])) {
            return $this->errorResponse('User progress is private', 403);
        }

        $progress = Progress::with(['studySession.subject'])
            ->whereHas('studySession', function($query) use ($user) {
                $query->where('user_id', $user->id);
            })
            ->whereHas('studySession.subject', function($query) {
                $query->where('is_public', true);
            })
            ->latest()
            ->get();

        $subjectProgress = $progress->groupBy('study_session.subject.name')
            ->map(function($sessions) {
                return [
                    'total_time' => $sessions->sum('time_spent'),
                    'sessions_count' => $sessions->count(),
                    'average_time' => $sessions->avg('time_spent'),
                    'last_studied' => $sessions->max('created_at')
                ];
            });

        return $this->successResponse([
            'user' => [
                'name' => $user->name,
                'avatar' => $user->avatar,
                'joined_at' => $user->created_at->diffForHumans()
            ],
            'progress' => $subjectProgress
        ], 'User progress retrieved successfully');
    }

    private function calculateCompletionRate(User $user): float
    {
        $totalTasks = $user->tasks()->count();
        if ($totalTasks === 0) return 0;

        $completedTasks = $user->tasks()->where('completed', true)->count();
        return round(($completedTasks / $totalTasks) * 100, 2);
    }
}
