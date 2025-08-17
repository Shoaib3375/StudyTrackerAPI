<?php

namespace App\Events;

use App\Models\RoomTask;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PresenceChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class TaskStatusUpdated implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public RoomTask $task,
        public string $status,
        public array $updatedBy
    ) {}

    public function broadcastOn(): array
    {
        return [
            new PresenceChannel('study-room.' . $this->task->room_id)
        ];
    }

    public function broadcastWith(): array
    {
        return [
            'task_id' => $this->task->id,
            'status' => $this->status,
            'updated_by' => $this->updatedBy,
            'updated_at' => now()->toIso8601String(),
            'color' => $this->task->completed ?
                '#' . substr(md5($this->task->completed_by), 0, 6) :
                '#808080'
        ];
    }
}
