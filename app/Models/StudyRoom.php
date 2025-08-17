<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StudyRoom extends Model
{
    protected $fillable = [
        'name',
        'description',
        'created_by',
        'is_active',
        'invite_code',
        'invite_link_expires_at'
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'invite_link_expires_at' => 'datetime'
    ];

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($room) {
            $room->invite_code = strtoupper(substr(md5(uniqid()), 0, 8));
            $room->invite_link_expires_at = now()->addDays(7); // Default 7-day expiry
        });
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function members(): HasMany
    {
        return $this->hasMany(RoomMember::class, 'room_id');
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(RoomTask::class, 'room_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(RoomMessage::class, 'room_id');
    }

    public function refreshInviteCode()
    {
        $this->update([
            'invite_code' => strtoupper(substr(md5(uniqid()), 0, 8)),
            'invite_link_expires_at' => now()->addDays(7)
        ]);
    }

    public function getInviteLinkAttribute()
    {
        if ($this->invite_link_expires_at->isPast()) {
            return null;
        }
        return url("/study-rooms/join/{$this->invite_code}");
    }

    public function isTaskColorVisible(RoomTask $task): bool
    {
        return $task->completed && $task->completed_by !== null;
    }

    public function getTaskColor(RoomTask $task): string
    {
        if (!$this->isTaskColorVisible($task)) {
            return '#808080'; // Gray for pending tasks
        }

        // Generate unique color based on who completed the task
        return '#' . substr(md5($task->completed_by . $task->id), 0, 6);
    }

    public function getActiveMembers(): array
    {
        return $this->members()
            ->with('user:id,name,avatar')
            ->whereHas('user', function($query) {
                $query->where('last_seen_at', '>', now()->subMinutes(5));
            })
            ->get()
            ->map(function($member) {
                return [
                    'id' => $member->user->id,
                    'name' => $member->user->name,
                    'avatar' => $member->user->avatar,
                    'role' => $member->role
                ];
            })
            ->toArray();
    }

    public function broadcastRoomActivity(string $type, array $data = []): void
    {
        $this->messages()->create([
            'user_id' => null,
            'message' => json_encode($data),
            'is_system_message' => true,
            'activity_type' => $type
        ]);
    }
}
