<?php

namespace App\Broadcasting;

use App\Models\StudyRoom;
use App\Models\User;

class StudyRoomChannel
{
    public function join(User $user, StudyRoom $room): array|bool
    {
        // Check if user is a member of the room
        return $room->members()->where('user_id', $user->id)->exists();
    }

    public function webhookReceived(array $payload): mixed
    {
        // Handle custom WebSocket events
        return $payload;
    }
}
