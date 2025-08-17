<?php

namespace App\Http\Controllers;

use App\Models\Task;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class TaskController extends ApiController
{
    public function index(Request $request)
    {
        $tasks = Auth::user()->tasks()
            ->with(['topic.subject'])
            ->when($request->topic_id, function($query) use ($request) {
                $query->where('topic_id', $request->topic_id);
            })
            ->when($request->completed !== null, function($query) use ($request) {
                $query->where('completed', $request->completed);
            })
            ->orderBy('due_date')
            ->orderBy('created_at')
            ->get();

        return $this->successResponse([
            'tasks' => $tasks,
            'stats' => [
                'total' => $tasks->count(),
                'completed' => $tasks->where('completed', true)->count(),
                'pending' => $tasks->where('completed', false)->count()
            ]
        ], 'Tasks retrieved successfully');
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'topic_id' => 'required|exists:topics,id',
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'due_date' => 'nullable|date',
            'priority' => 'nullable|in:low,medium,high',
            'estimated_time' => 'nullable|integer|min:1'
        ]);

        // Verify topic belongs to user's subject
        $topic = Auth::user()->subjects()
            ->whereHas('topics', function($query) use ($validated) {
                $query->where('id', $validated['topic_id']);
            })
            ->firstOrFail();

        $task = Auth::user()->tasks()->create($validated);

        return $this->respondCreated(
            $task->load('topic.subject'),
            'Task created successfully'
        );
    }

    public function show(Task $task)
    {
        $this->authorize('view', $task);
        return $this->successResponse(
            $task->load('topic.subject'),
            'Task retrieved successfully'
        );
    }

    public function update(Request $request, Task $task)
    {
        $this->authorize('update', $task);

        $validated = $request->validate([
            'title' => 'sometimes|required|string|max:255',
            'description' => 'nullable|string',
            'due_date' => 'nullable|date',
            'priority' => 'nullable|in:low,medium,high',
            'estimated_time' => 'nullable|integer|min:1'
        ]);

        $task->update($validated);

        return $this->successResponse(
            $task->fresh(),
            'Task updated successfully'
        );
    }

    public function destroy(Task $task)
    {
        $this->authorize('delete', $task);
        $task->delete();
        return $this->respondNoContent();
    }

    public function complete(Task $task)
    {
        $this->authorize('update', $task);

        $task->update([
            'completed' => true,
            'completed_at' => now()
        ]);

        // Update subject's daily contribution if task is part of daily goal
        if ($task->topic && $task->topic->subject) {
            $task->topic->subject->updateDailyContribution(
                now()->format('Y-m-d'),
                $task->estimated_time ?? 0,
                [$task->id]
            );
        }

        return $this->successResponse([
            'task' => $task->fresh(),
            'contribution_updated' => true,
            'completed_at' => $task->completed_at->format('Y-m-d H:i:s')
        ], 'Task marked as complete');
    }
}
