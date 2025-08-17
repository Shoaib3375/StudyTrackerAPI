<?php

namespace App\Http\Controllers;

use App\Models\Note;
use App\Models\Subject;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class NoteController extends Controller
{
    public function index(Request $request)
    {
        $notes = Auth::user()->notes()
            ->with('subject')
            ->when($request->subject_id, function($query) use ($request) {
                $query->where('subject_id', $request->subject_id);
            })
            ->orderBy('created_at', 'desc')
            ->get();

        return response()->json($notes);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'subject_id' => 'required|exists:subjects,id',
            'title' => 'required|string|max:255',
            'content' => 'required|string',
            'tags' => 'nullable|array',
            'tags.*' => 'string|max:50'
        ]);

        // Verify subject belongs to user
        $subject = Auth::user()->subjects()->findOrFail($validated['subject_id']);

        $note = Auth::user()->notes()->create($validated);

        return response()->json($note->load('subject'), 201);
    }

    public function show(Note $note)
    {
        $this->authorize('view', $note);
        return response()->json($note->load('subject'));
    }

    public function update(Request $request, Note $note)
    {
        $this->authorize('update', $note);

        $validated = $request->validate([
            'title' => 'sometimes|required|string|max:255',
            'content' => 'sometimes|required|string',
            'tags' => 'nullable|array',
            'tags.*' => 'string|max:50'
        ]);

        $note->update($validated);

        return response()->json($note);
    }

    public function destroy(Note $note)
    {
        $this->authorize('delete', $note);
        $note->delete();
        return response()->json(null, 204);
    }

    public function subjectNotes(Subject $subject)
    {
        $this->authorize('view', $subject);

        $notes = $subject->notes()
            ->orderBy('created_at', 'desc')
            ->get()
            ->groupBy(function($note) {
                return $note->created_at->format('Y-m-d');
            });

        return response()->json([
            'notes' => $notes,
            'stats' => [
                'total_notes' => $subject->notes()->count(),
                'latest_note' => $subject->notes()->latest()->first(),
                'tags' => $subject->notes()
                    ->whereNotNull('tags')
                    ->pluck('tags')
                    ->flatten()
                    ->unique()
                    ->values()
            ]
        ]);
    }
}
