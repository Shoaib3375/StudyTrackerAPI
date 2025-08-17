<?php

use Illuminate\Support\Facades\Broadcast;
use App\Models\StudyRoom;

Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    return (int) $user->id === (int) $id;
});

Broadcast::channel('study-room.{roomId}', function ($user, $roomId) {
    $room = StudyRoom::find($roomId);
    if (!$room) return false;

    // Check if user is a member of the room
    return $room->members()->where('user_id', $user->id)->exists();
}, ['guards' => ['web', 'api']]);
