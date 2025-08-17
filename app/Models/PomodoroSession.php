<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PomodoroSession extends Model
{
    // Pomodoro Constants
    public const STANDARD_POMODORO = 25; // Standard 25-minute pomodoro
    public const SHORT_BREAK = 5;        // 5-minute short break
    public const LONG_BREAK = 15;        // 15-minute long break
    public const LONG_BREAK_INTERVAL = 4; // Long break after 4 pomodoros

    // Session Status Enum
    public const STATUS_RUNNING = 'running';
    public const STATUS_PAUSED = 'paused';
    public const STATUS_ON_BREAK = 'on_break';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_INTERRUPTED = 'interrupted';

    protected $fillable = [
        'user_id',
        'subject_id',
        'topic_id',
        'task_id',
        'started_at',
        'ended_at',
        'duration_minutes',
        'status',
        'completed_minutes',
        'counted_towards_goal',
        'breaks',
        'pomodoro_count',
        'current_activity'
    ];

    protected $casts = [
        'started_at' => 'datetime',
        'ended_at' => 'datetime',
        'counted_towards_goal' => 'boolean',
        'breaks' => 'array'
    ];

    // Relationships
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    public function topic(): BelongsTo
    {
        return $this->belongsTo(Topic::class);
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    // Timer Methods
    public function getRemainingTimeAttribute(): int
    {
        if (in_array($this->status, [self::STATUS_COMPLETED, self::STATUS_INTERRUPTED])) {
            return 0;
        }

        if ($this->isOnBreak()) {
            return $this->getCurrentBreakTimeRemaining();
        }

        return $this->duration_minutes - $this->completed_minutes;
    }

    public function shouldTakeLongBreak(): bool
    {
        return ($this->pomodoro_count % self::LONG_BREAK_INTERVAL) === 0;
    }

    public function getCurrentBreakDuration(): int
    {
        return $this->shouldTakeLongBreak() ? self::LONG_BREAK : self::SHORT_BREAK;
    }

    public function isOnBreak(): bool
    {
        if (empty($this->breaks)) {
            return false;
        }
        $lastBreak = end($this->breaks);
        return isset($lastBreak['started']) && !isset($lastBreak['ended']);
    }

    public function startBreak(): void
    {
        $breaks = $this->breaks ?? [];
        $breaks[] = [
            'started' => now()->toDateTimeString(),
            'duration' => $this->getCurrentBreakDuration(),
            'is_long_break' => $this->shouldTakeLongBreak()
        ];
        $this->breaks = $breaks;
        $this->status = self::STATUS_ON_BREAK;
        $this->save();
    }

    public function endBreak(): void
    {
        if (!$this->isOnBreak()) {
            return;
        }

        $breaks = $this->breaks;
        $lastBreak = &$breaks[count($breaks) - 1];
        $lastBreak['ended'] = now()->toDateTimeString();
        $this->breaks = $breaks;
        $this->status = self::STATUS_RUNNING;
        $this->save();
    }

    public function completePomodoro(): void
    {
        $this->pomodoro_count++;
        $this->completed_minutes += self::STANDARD_POMODORO;

        if ($this->completed_minutes >= $this->duration_minutes) {
            $this->status = self::STATUS_COMPLETED;
            $this->ended_at = now();

            // Update subject's daily contribution
            if ($this->subject_id) {
                $this->subject->updateDailyContribution(
                    $this->started_at->format('Y-m-d'),
                    $this->completed_minutes,
                    $this->task_id ? [$this->task_id] : []
                );
            }
        } else {
            $this->startBreak();
        }

        $this->save();
    }

    private function getCurrentBreakTimeRemaining(): int
    {
        if (!$this->isOnBreak()) {
            return 0;
        }

        $breaks = $this->breaks;
        $lastBreak = end($breaks);
        $breakStart = \Carbon\Carbon::parse($lastBreak['started']);
        $elapsed = now()->diffInMinutes($breakStart);
        return max(0, $lastBreak['duration'] - $elapsed);
    }
}
