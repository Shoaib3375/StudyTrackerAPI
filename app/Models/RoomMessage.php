<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RoomMessage extends Model
{
    protected $fillable = [
        'room_id',
        'user_id',
        'message'
    ];

    protected $with = ['user'];

    public function room(): BelongsTo
    {
        return $this->belongsTo(StudyRoom::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
