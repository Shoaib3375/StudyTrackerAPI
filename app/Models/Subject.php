<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Subject extends Model
{
    protected $fillable = [
        'name',
        'description',
        'duration_goal_days',
        'daily_study_minutes',
        'start_date',
        'end_date',
        'is_public',
        'daily_contributions',
        'schedule'
    ];

    protected $casts = [
        'daily_contributions' => 'array',
        'schedule' => 'array',
        'start_date' => 'date',
        'end_date' => 'date',
        'is_public' => 'boolean'
    ];

    protected $appends = ['contribution_grid', 'subject_color'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function topics(): HasMany
    {
        return $this->hasMany(Topic::class);
    }

    public function studySessions(): HasMany
    {
        return $this->hasMany(StudySession::class);
    }

    public function generateStudySchedule()
    {
        $topics = $this->topics()->orderBy('order')->get();
        $totalDays = $this->duration_goal_days;

        if ($topics->isEmpty() || !$totalDays) {
            return [];
        }

        $topicsPerDay = ceil($topics->count() / $totalDays);
        $schedule = [];
        $currentDate = $this->start_date;

        foreach ($topics->chunk($topicsPerDay) as $dailyTopics) {
            $schedule[$currentDate->format('Y-m-d')] = [
                'topics' => $dailyTopics->map(function ($topic) {
                    return [
                        'id' => $topic->id,
                        'name' => $topic->name,
                        'duration_minutes' => $this->daily_study_minutes / count($topic->tasks),
                        'tasks' => $topic->tasks->pluck('id')
                    ];
                })->toArray()
            ];
            $currentDate = $currentDate->addDay();
        }

        $this->schedule = $schedule;
        $this->save();

        return $schedule;
    }

    public function getDailyProgress($date)
    {
        return [
            'planned_minutes' => $this->daily_study_minutes,
            'actual_minutes' => $this->daily_contributions[$date] ?? 0,
            'completion_percentage' => $this->daily_study_minutes > 0
                ? round((($this->daily_contributions[$date] ?? 0) / $this->daily_study_minutes) * 100, 2)
                : 0
        ];
    }

    public function getSubjectColorAttribute()
    {
        // Generate a unique color based on subject name
        return '#' . substr(md5($this->name), 0, 6);
    }

    public function getContributionGridAttribute()
    {
        if (!$this->daily_contributions || !$this->schedule) {
            return [];
        }

        $grid = [];
        $startDate = $this->start_date;
        $endDate = $this->end_date;

        while ($startDate <= $endDate) {
            $date = $startDate->format('Y-m-d');
            $daySchedule = $this->schedule[$date] ?? null;
            $minutesStudied = $this->daily_contributions[$date] ?? 0;
            $plannedMinutes = $this->daily_study_minutes;

            // Calculate completion level (0-4 like GitHub)
            $completionLevel = 0;
            if ($minutesStudied > 0) {
                $percentage = ($minutesStudied / $plannedMinutes) * 100;
                $completionLevel = match(true) {
                    $percentage >= 100 => 4,
                    $percentage >= 75 => 3,
                    $percentage >= 50 => 2,
                    $percentage >= 25 => 1,
                    default => 0
                };
            }

            $grid[$date] = [
                'completion_level' => $completionLevel,
                'color' => $this->getIntensityColor($completionLevel),
                'minutes_studied' => $minutesStudied,
                'topics' => $daySchedule ? array_map(function($topic) {
                    return [
                        'name' => $topic['name'],
                        'duration_minutes' => $topic['duration_minutes']
                    ];
                }, $daySchedule['topics']) : [],
                'hover_text' => $this->generateHoverText($date, $minutesStudied, $daySchedule)
            ];

            $startDate = $startDate->addDay();
        }

        return $grid;
    }

    protected function getIntensityColor($level)
    {
        $baseColor = $this->subject_color;

        // Convert hex to RGB
        $r = hexdec(substr($baseColor, 1, 2));
        $g = hexdec(substr($baseColor, 3, 2));
        $b = hexdec(substr($baseColor, 5, 2));

        // Calculate opacity based on level
        $opacity = match($level) {
            4 => 1.0,    // 100% opacity
            3 => 0.75,   // 75% opacity
            2 => 0.5,    // 50% opacity
            1 => 0.25,   // 25% opacity
            default => 0.1 // 10% opacity for empty cells
        };

        return "rgba($r, $g, $b, $opacity)";
    }

    protected function generateHoverText($date, $minutesStudied, $daySchedule): string
    {
        $parts = [];
        $parts[] = date('M j, Y', strtotime($date));

        if ($daySchedule) {
            foreach ($daySchedule['topics'] as $topic) {
                $parts[] = "{$topic['name']}: {$topic['duration_minutes']} min planned";
            }
        }

        if ($minutesStudied > 0) {
            $parts[] = "Time studied: $minutesStudied minutes";
            $percentage = round(($minutesStudied / $this->daily_study_minutes) * 100);
            $parts[] = "Completion: $percentage%";
        } else {
            $parts[] = "No study time recorded";
        }

        return implode("\n", $parts);
    }

    public function updateDailyContribution($date, $minutesStudied, $completedTopics = [])
    {
        $contributions = $this->daily_contributions ?? [];
        $contributions[$date] = ($contributions[$date] ?? 0) + $minutesStudied;
        $this->daily_contributions = $contributions;

        if ($this->schedule && isset($this->schedule[$date])) {
            $schedule = $this->schedule;
            foreach ($completedTopics as $topicId) {
                foreach ($schedule[$date]['topics'] as &$topic) {
                    if ($topic['id'] == $topicId) {
                        $topic['completed'] = true;
                    }
                }
            }
            $this->schedule = $schedule;
        }

        $this->save();

        return $this->getContributionGridAttribute()[$date] ?? null;
    }
}
