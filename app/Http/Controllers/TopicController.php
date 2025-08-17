<?php

namespace App\Http\Controllers;

use App\Models\Topic;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class TopicController extends Controller
{
    public function index(Request $request)
    {
        $topics = Topic::query()
            ->when($request->subject_id, function($query) use ($request) {
                $query->where('subject_id', $request->subject_id);
            })
            ->whereHas('subject', function($query) {
                $query->where('user_id', Auth::id());
            })
            ->with('tasks')
            ->get();

        return response()->json($topics);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'subject_id' => 'required|exists:subjects,id',
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'order' => 'nullable|integer',
            'estimated_hours' => 'nullable|numeric|min:0'
        ]);

        // Verify the subject belongs to the authenticated user
        $subject = Auth::user()->subjects()->findOrFail($validated['subject_id']);

        $topic = $subject->topics()->create($validated);

        return response()->json($topic, 201);
    }

    public function show(Topic $topic)
    {
        $this->authorize('view', $topic);
        return response()->json($topic->load(['tasks', 'subject']));
    }

    public function update(Request $request, Topic $topic)
    {
        $this->authorize('update', $topic);

        $validated = $request->validate([
            'name' => 'sometimes|required|string|max:255',
            'description' => 'nullable|string',
            'order' => 'nullable|integer',
            'estimated_hours' => 'nullable|numeric|min:0'
        ]);

        $topic->update($validated);

        return response()->json($topic);
    }

    public function destroy(Topic $topic)
    {
        $this->authorize('delete', $topic);
        $topic->delete();
        return response()->json(null, 204);
    }

    public function tasks(Topic $topic)
    {
        $this->authorize('view', $topic);

        $tasks = $topic->tasks()
            ->orderBy('due_date')
            ->orderBy('created_at')
            ->get();

        return response()->json([
            'tasks' => $tasks,
            'stats' => [
                'total' => $tasks->count(),
                'completed' => $tasks->where('completed', true)->count(),
                'pending' => $tasks->where('completed', false)->count()
            ]
        ]);
    }
}
