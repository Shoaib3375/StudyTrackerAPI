<?php

namespace App\Http\Controllers;

use App\Models\Subject;
use App\Models\Task;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class SubjectController extends Controller
{
    public function index()
    {
        $subjects = Auth::user()->subjects()->with('topics')->get();
        return response()->json($subjects);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'code' => 'nullable|string|max:50',
            'credits' => 'nullable|integer',
            'duration_goal_days' => 'required|integer|min:1',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after:start_date',
            'is_public' => 'boolean'
        ]);

        $subject = Auth::user()->subjects()->create($validated);

        // Initialize empty daily contributions
        $subject->daily_contributions = array_fill_keys(
            array_map(
                fn($date) => date('Y-m-d', $date),
                range(
                    strtotime($request->start_date),
                    strtotime($request->end_date),
                    86400
                )
            ),
            0
        );
        $subject->save();

        return response()->json($subject, 201);
    }

    public function show(Subject $subject)
    {
        $this->authorize('view', $subject);
        return response()->json($subject->load('topics'));
    }

    public function update(Request $request, Subject $subject)
    {
        $this->authorize('update', $subject);

        $validated = $request->validate([
            'name' => 'sometimes|required|string|max:255',
            'description' => 'nullable|string',
            'code' => 'nullable|string|max:50',
            'credits' => 'nullable|integer',
            'duration_goal_days' => 'sometimes|required|integer|min:1',
            'start_date' => 'sometimes|required|date',
            'end_date' => 'sometimes|required|date|after:start_date',
            'is_public' => 'boolean'
        ]);

        $subject->update($validated);

        return response()->json($subject);
    }

    public function destroy(Subject $subject)
    {
        $this->authorize('delete', $subject);
        $subject->delete();
        return response()->json(null, 204);
    }

    public function topics(Subject $subject)
    {
        $this->authorize('view', $subject);
        $topics = $subject->topics()->with('tasks')->get();
        return response()->json($topics);
    }

    public function updateProgress(Request $request, Subject $subject)
    {
        $this->authorize('update', $subject);

        $validated = $request->validate([
            'date' => 'required|date',
            'minutes_studied' => 'required|integer|min:1'
        ]);

        $contributions = $subject->daily_contributions ?? [];
        $contributions[$validated['date']] = ($contributions[$validated['date']] ?? 0) + $validated['minutes_studied'];
        $subject->daily_contributions = $contributions;
        $subject->save();

        return response()->json([
            'message' => 'Progress updated',
            'contributions' => $subject->daily_contributions
        ]);
    }

    public function getContributions(Subject $subject)
    {
        $this->authorize('view', $subject);

        return response()->json([
            'contributions' => $subject->daily_contributions ?? [],
            'total_minutes' => array_sum($subject->daily_contributions ?? []),
            'days_studied' => count(array_filter($subject->daily_contributions ?? [])),
            'average_minutes_per_day' => $subject->daily_contributions
                ? round(array_sum($subject->daily_contributions) / count(array_filter($subject->daily_contributions)))
                : 0
        ]);
    }

    public function createWithSchedule(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'duration_goal_days' => 'required|integer|min:1',
            'daily_study_minutes' => 'required|integer|min:15', // minimum 15 minutes per day
            'start_date' => 'required|date|after:now',
            'topics' => 'required|array|min:1',
            'topics.*.name' => 'required|string|max:255',
            'topics.*.tasks' => 'required|array|min:1',
            'topics.*.tasks.*.title' => 'required|string|max:255',
            'topics.*.tasks.*.description' => 'nullable|string'
        ]);

        // Create subject
        $subject = Auth::user()->subjects()->create([
            'name' => $validated['name'],
            'description' => $validated['description'],
            'duration_goal_days' => $validated['duration_goal_days'],
            'daily_study_minutes' => $validated['daily_study_minutes'],
            'start_date' => $validated['start_date'],
            'end_date' => date('Y-m-d', strtotime($validated['start_date'] . " + {$validated['duration_goal_days']} days")),
        ]);

        // Create topics and tasks
        foreach ($validated['topics'] as $index => $topicData) {
            $topic = $subject->topics()->create([
                'name' => $topicData['name'],
                'order' => $index
            ]);

            foreach ($topicData['tasks'] as $task) {
                $topic->tasks()->create([
                    'user_id' => Auth::id(),
                    'title' => $task['title'],
                    'description' => $task['description'] ?? null
                ]);
            }
        }

        // Generate study schedule
        $schedule = $subject->generateStudySchedule();

        return response()->json([
            'subject' => $subject->load('topics.tasks'),
            'schedule' => $schedule,
            'daily_pomodoros' => ceil($subject->daily_study_minutes / 25) // Standard 25-min pomodoros
        ]);
    }

    public function updatePomodoroProgress(Request $request, Subject $subject)
    {
        $validated = $request->validate([
            'date' => 'required|date',
            'completed_minutes' => 'required|integer|min:1',
            'completed_tasks' => 'array',
            'completed_tasks.*' => 'exists:tasks,id'
        ]);

        // Update daily contribution
        $contributions = $subject->daily_contributions ?? [];
        $contributions[$validated['date']] = ($contributions[$validated['date']] ?? 0) + $validated['completed_minutes'];
        $subject->daily_contributions = $contributions;
        $subject->save();

        // Mark completed tasks
        if (!empty($validated['completed_tasks'])) {
            Task::whereIn('id', $validated['completed_tasks'])->update([
                'completed' => true,
                'completed_at' => now()
            ]);
        }

        // Calculate today's progress
        $dailyProgress = $subject->getDailyProgress($validated['date']);
        $schedule = $subject->schedule[$validated['date']] ?? null;

        return response()->json([
            'daily_progress' => $dailyProgress,
            'today_schedule' => $schedule,
            'remaining_minutes' => max(0, $subject->daily_study_minutes - $dailyProgress['actual_minutes']),
            'remaining_pomodoros' => ceil(max(0, $subject->daily_study_minutes - $dailyProgress['actual_minutes']) / 25)
        ]);
    }

    public function getDailySchedule(Subject $subject, Request $request)
    {
        $date = $request->get('date', now()->format('Y-m-d'));

        $schedule = $subject->schedule[$date] ?? null;
        if (!$schedule) {
            return response()->json(['message' => 'No schedule found for this date'], 404);
        }

        $progress = $subject->getDailyProgress($date);

        return response()->json([
            'schedule' => $schedule,
            'progress' => $progress,
            'remaining_pomodoros' => ceil(max(0, $subject->daily_study_minutes - $progress['actual_minutes']) / 25),
            'completed_tasks' => Task::whereIn('id', collect($schedule['topics'])->pluck('tasks')->flatten())
                ->where('completed', true)
                ->pluck('id')
        ]);
    }

    public function getContributionGrid(Subject $subject)
    {
        $this->authorize('view', $subject);

        return response()->json([
            'grid' => $subject->contribution_grid,
            'subject_color' => $subject->subject_color,
            'metadata' => [
                'total_days' => $subject->duration_goal_days,
                'completed_days' => count(array_filter($subject->daily_contributions ?? [], fn($minutes) => $minutes >= $subject->daily_study_minutes)),
                'streak' => $this->calculateCurrentStreak($subject),
                'total_study_time' => array_sum($subject->daily_contributions ?? [])
            ]
        ]);
    }

    private function calculateCurrentStreak(Subject $subject): int
    {
        if (!$subject->daily_contributions) {
            return 0;
        }

        $streak = 0;
        $currentDate = now()->format('Y-m-d');

        while (isset($subject->daily_contributions[$currentDate]) &&
               $subject->daily_contributions[$currentDate] >= $subject->daily_study_minutes) {
            $streak++;
            $currentDate = date('Y-m-d', strtotime("$currentDate -1 day"));
        }

        return $streak;
    }

    public function showUserContributions(User $user, Request $request)
    {
        // Check if requesting user has permission to view
        if (!$user->is_public &&
            Auth::id() !== $user->id &&
            !in_array(Auth::id(), $user->study_friends ?? [])) {
            return response()->json(['message' => 'Profile is private'], 403);
        }

        $subjects = $user->subjects()
            ->where('is_public', true)
            ->orWhere('user_id', Auth::id())
            ->get()
            ->map(function ($subject) {
                return [
                    'id' => $subject->id,
                    'name' => $subject->name,
                    'contribution_grid' => $subject->contribution_grid,
                    'color' => $subject->subject_color,
                    'total_days' => $subject->duration_goal_days,
                    'completed_days' => count(array_filter(
                        $subject->daily_contributions ?? [],
                        fn($minutes) => $minutes >= $subject->daily_study_minutes
                    ))
                ];
            });

        return response()->json([
            'user' => [
                'name' => $user->name,
                'avatar' => $user->avatar,
                'joined_at' => $user->created_at->diffForHumans()
            ],
            'subjects' => $subjects
        ]);
    }

    public function createWithTopics(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'duration_goal_days' => 'required|integer|min:1',
            'daily_study_minutes' => 'required|integer|min:15',
            'start_date' => 'required|date|after:now',
            'topics' => 'required|array|min:1',
            'topics.*.name' => 'required|string',
            'topics.*.description' => 'nullable|string',
            'topics.*.estimated_days' => 'required|integer|min:1',
            'is_public' => 'boolean'
        ]);

        // Create the subject
        $subject = Auth::user()->subjects()->create([
            'name' => $validated['name'],
            'description' => $validated['description'],
            'duration_goal_days' => $validated['duration_goal_days'],
            'daily_study_minutes' => $validated['daily_study_minutes'],
            'start_date' => $validated['start_date'],
            'end_date' => date('Y-m-d', strtotime($validated['start_date'] . " + {$validated['duration_goal_days']} days")),
            'is_public' => $validated['is_public'] ?? false
        ]);

        // Calculate days distribution
        $totalEstimatedDays = array_sum(array_column($validated['topics'], 'estimated_days'));
        $daysMultiplier = $validated['duration_goal_days'] / $totalEstimatedDays;

        $currentDate = carbon($validated['start_date']);
        $schedule = [];

        // Create topics with calculated duration
        foreach ($validated['topics'] as $topicData) {
            $topic = $subject->topics()->create([
                'name' => $topicData['name'],
                'description' => $topicData['description'] ?? null
            ]);

            $topicDays = ceil($topicData['estimated_days'] * $daysMultiplier);

            // Create daily schedule entries
            for ($i = 0; $i < $topicDays && $currentDate->diffInDays($subject->end_date) >= 0; $i++) {
                $dateKey = $currentDate->format('Y-m-d');
                $schedule[$dateKey] = [
                    'topic_id' => $topic->id,
                    'topic_name' => $topic->name,
                    'minutes_required' => $subject->daily_study_minutes
                ];
                $currentDate->addDay();
            }
        }

        $subject->schedule = $schedule;
        $subject->save();

        return response()->json([
            'subject' => $subject->load('topics'),
            'schedule' => $schedule,
            'daily_pomodoros' => ceil($subject->daily_study_minutes / 25)
        ]);
    }
}
