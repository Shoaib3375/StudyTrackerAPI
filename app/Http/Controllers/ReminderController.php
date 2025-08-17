<?php

namespace App\Http\Controllers;

use App\Models\Reminder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ReminderController extends Controller
{
    public function index(Request $request)
    {
        $reminders = Auth::user()->reminders()
            ->when($request->completed !== null, function($query) use ($request) {
                $query->where('completed', $request->completed);
            })
            ->when($request->upcoming, function($query) {
                $query->where('reminder_time', '>', now())
                    ->where('completed', false);
            })
            ->orderBy('reminder_time')
            ->get();

        return response()->json([
            'reminders' => $reminders,
            'stats' => [
                'total' => $reminders->count(),
                'completed' => $reminders->where('completed', true)->count(),
                'upcoming' => $reminders->where('completed', false)
                    ->where('reminder_time', '>', now())
                    ->count()
            ]
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'reminder_time' => 'required|date|after:now',
            'repeat_type' => 'nullable|in:daily,weekly,monthly,none',
            'priority' => 'nullable|in:low,medium,high'
        ]);

        $reminder = Auth::user()->reminders()->create($validated);

        return response()->json($reminder, 201);
    }

    public function show(Reminder $reminder)
    {
        $this->authorize('view', $reminder);
        return response()->json($reminder);
    }

    public function update(Request $request, Reminder $reminder)
    {
        $this->authorize('update', $reminder);

        $validated = $request->validate([
            'title' => 'sometimes|required|string|max:255',
            'description' => 'nullable|string',
            'reminder_time' => 'sometimes|required|date|after:now',
            'repeat_type' => 'nullable|in:daily,weekly,monthly,none',
            'priority' => 'nullable|in:low,medium,high'
        ]);

        $reminder->update($validated);

        return response()->json($reminder);
    }

    public function destroy(Reminder $reminder)
    {
        $this->authorize('delete', $reminder);
        $reminder->delete();
        return response()->json(null, 204);
    }

    public function markDone(Reminder $reminder)
    {
        $this->authorize('update', $reminder);

        $reminder->update([
            'completed' => true,
            'completed_at' => now()
        ]);

        // If it's a repeating reminder, create the next occurrence
        if ($reminder->repeat_type !== 'none' && $reminder->repeat_type !== null) {
            $nextReminderTime = match($reminder->repeat_type) {
                'daily' => now()->addDay(),
                'weekly' => now()->addWeek(),
                'monthly' => now()->addMonth(),
                default => null
            };

            if ($nextReminderTime) {
                Auth::user()->reminders()->create([
                    'title' => $reminder->title,
                    'description' => $reminder->description,
                    'reminder_time' => $nextReminderTime,
                    'repeat_type' => $reminder->repeat_type,
                    'priority' => $reminder->priority
                ]);
            }
        }

        return response()->json([
            'message' => 'Reminder marked as done',
            'reminder' => $reminder
        ]);
    }
}
