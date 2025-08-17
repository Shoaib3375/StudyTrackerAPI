<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Progress extends Model
{
    public function studySession(): BelongsTo
    {
        return $this->belongsTo(StudySession::class);
    }
}
