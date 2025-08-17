<?php

namespace App\Http\Controllers;

use App\Models\Goal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class GoalController extends Controller
{
    public function index(Request $request)
    {
        $goals = Auth::user()->goals()
            ->when($request->completed !== null, function($query) use ($request) {
                $query->where('completed', $request->completed);
            })
            ->when($request->due_date, function($query) use ($request) {
                $query->whereDate('due_date', $request->due_date);
            })
            ->orderBy('due_date')
            ->orderBy('created_at')
            ->get();

        return response()->json([
            'goals' => $goals,
            'stats' => [
                'total' => $goals->count(),
                'completed' => $goals->where('completed', true)->count(),
                'pending' => $goals->where('completed', false)->count(),
                'overdue' => $goals->where('completed', false)
                    ->where('due_date', '<', now())
                    ->count()
            ]
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'due_date' => 'required|date',
            'priority' => 'nullable|in:low,medium,high',
            'target_value' => 'nullable|numeric',
            'current_value' => 'nullable|numeric',
            'metric' => 'nullable|string|max:50' // e.g., 'hours', 'pages', 'problems'
        ]);

        $goal = Auth::user()->goals()->create($validated);

        return response()->json($goal, 201);
    }

    public function show(Goal $goal)
    {
        $this->authorize('view', $goal);
        return response()->json($goal);
    }

    public function update(Request $request, Goal $goal)
    {
        $this->authorize('update', $goal);

        $validated = $request->validate([
            'title' => 'sometimes|required|string|max:255',
            'description' => 'nullable|string',
            'due_date' => 'sometimes|required|date',
            'priority' => 'nullable|in:low,medium,high',
            'target_value' => 'nullable|numeric',
            'current_value' => 'nullable|numeric',
            'metric' => 'nullable|string|max:50'
        ]);

        $goal->update($validated);

        return response()->json($goal);
    }

    public function destroy(Goal $goal)
    {
        $this->authorize('delete', $goal);
        $goal->delete();
        return response()->json(null, 204);
    }

    public function complete(Goal $goal)
    {
        $this->authorize('update', $goal);

        $goal->update([
            'completed' => true,
            'completed_at' => now(),
            'current_value' => $goal->target_value
        ]);

        // Calculate achievement statistics
        $userStats = Auth::user()->goals()
            ->selectRaw('COUNT(*) as total_goals')
            ->selectRaw('SUM(CASE WHEN completed = true THEN 1 ELSE 0 END) as completed_goals')
            ->selectRaw('SUM(CASE WHEN completed = false AND due_date < NOW() THEN 1 ELSE 0 END) as overdue_goals')
            ->first();

        return response()->json([
            'goal' => $goal,
            'achievement_stats' => [
                'total_goals' => $userStats->total_goals,
                'completed_goals' => $userStats->completed_goals,
                'completion_rate' => round(($userStats->completed_goals / $userStats->total_goals) * 100, 2),
                'overdue_goals' => $userStats->overdue_goals
            ]
        ]);
    }

    public function updateProgress(Request $request, Goal $goal)
    {
        $this->authorize('update', $goal);

        $validated = $request->validate([
            'current_value' => 'required|numeric'
        ]);

        $goal->update([
            'current_value' => $validated['current_value'],
            'completed' => $validated['current_value'] >= $goal->target_value,
            'completed_at' => $validated['current_value'] >= $goal->target_value ? now() : null
        ]);

        return response()->json([
            'goal' => $goal,
            'progress_percentage' => round(($goal->current_value / $goal->target_value) * 100, 2)
        ]);
    }
}
