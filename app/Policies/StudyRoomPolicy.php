<?php

namespace App\Policies;

use App\Models\StudyRoom;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class StudyRoomPolicy
{
    use HandlesAuthorization;

    public function view(User $user, StudyRoom $room): bool
    {
        return $room->members()->where('user_id', $user->id)->exists();
    }

    public function update(User $user, StudyRoom $room): bool
    {
        return $room->members()
            ->where('user_id', $user->id)
            ->whereIn('role', ['owner', 'admin'])
            ->exists();
    }

    public function delete(User $user, StudyRoom $room): bool
    {
        return $room->created_by === $user->id;
    }

    public function manageMembers(User $user, StudyRoom $room): bool
    {
        return $room->members()
            ->where('user_id', $user->id)
            ->whereIn('role', ['owner', 'admin'])
            ->exists();
    }
}
