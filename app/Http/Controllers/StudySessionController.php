<?php

namespace App\Http\Controllers;

use App\Models\StudySession;
use App\Models\Progress;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class StudySessionController extends Controller
{
    public function index(Request $request)
    {
        $sessions = Auth::user()->studySessions()
            ->with(['subject', 'progress'])
            ->when($request->subject_id, function($query) use ($request) {
                $query->where('subject_id', $request->subject_id);
            })
            ->when($request->date, function($query) use ($request) {
                $query->whereDate('start_time', $request->date);
            })
            ->orderBy('start_time', 'desc')
            ->get();

        return response()->json($sessions);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'subject_id' => 'required|exists:subjects,id',
            'title' => 'nullable|string|max:255',
            'description' => 'nullable|string',
            'start_time' => 'required|date',
            'end_time' => 'required|date|after:start_time',
            'duration' => 'required|integer|min:1' // in minutes
        ]);

        // Verify subject belongs to user
        $subject = Auth::user()->subjects()->findOrFail($validated['subject_id']);

        $session = Auth::user()->studySessions()->create($validated);

        // Create initial progress record
        $session->progress()->create([
            'status' => 'started',
            'time_spent' => 0,
            'notes' => 'Session started'
        ]);

        return response()->json($session->load(['subject', 'progress']), 201);
    }

    public function show(StudySession $studySession)
    {
        $this->authorize('view', $studySession);
        return response()->json($studySession->load(['subject', 'progress']));
    }

    public function update(Request $request, StudySession $studySession)
    {
        $this->authorize('update', $studySession);

        $validated = $request->validate([
            'title' => 'nullable|string|max:255',
            'description' => 'nullable|string',
            'start_time' => 'sometimes|required|date',
            'end_time' => 'sometimes|required|date|after:start_time',
            'duration' => 'sometimes|required|integer|min:1'
        ]);

        $studySession->update($validated);

        return response()->json($studySession);
    }

    public function destroy(StudySession $studySession)
    {
        $this->authorize('delete', $studySession);
        $studySession->delete();
        return response()->json(null, 204);
    }

    public function progress(StudySession $studySession)
    {
        $this->authorize('view', $studySession);

        // Update progress with latest time spent
        if ($studySession->start_time <= now() && $studySession->end_time >= now()) {
            $timeSpent = now()->diffInMinutes($studySession->start_time);

            $studySession->progress()->create([
                'status' => 'in_progress',
                'time_spent' => $timeSpent,
                'notes' => 'Auto-updated progress'
            ]);
        }

        $progress = $studySession->progress()
            ->orderBy('created_at', 'desc')
            ->get();

        return response()->json([
            'progress' => $progress,
            'session_details' => [
                'total_duration' => $studySession->duration,
                'time_spent' => $progress->max('time_spent'),
                'completion_percentage' => $progress->max('time_spent') / $studySession->duration * 100
            ]
        ]);
    }

    public function completeSession(StudySession $studySession)
    {
        $this->authorize('update', $studySession);

        $finalProgress = $studySession->progress()->create([
            'status' => 'completed',
            'time_spent' => $studySession->duration,
            'notes' => 'Session completed'
        ]);

        // Update subject's daily contributions
        $date = $studySession->start_time->format('Y-m-d');
        $subject = $studySession->subject;
        $contributions = $subject->daily_contributions ?? [];
        $contributions[$date] = ($contributions[$date] ?? 0) + $studySession->duration;
        $subject->daily_contributions = $contributions;
        $subject->save();

        return response()->json([
            'message' => 'Session completed successfully',
            'progress' => $finalProgress
        ]);
    }
}
