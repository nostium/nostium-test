<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Reservation extends Model
{
    use HasUuids;

    protected $fillable = ['source_id', 'user_id', 'activity_id', 'created_by', 'people', 'starts_at', 'ends_at'];
    protected $hidden = ['id', 'source_id', 'user_id', 'activity_id', 'created_by'];
    protected $casts = ['starts_at' => 'immutable_datetime', 'ends_at' => 'immutable_datetime', 'people' => 'integer'];

    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function guest(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function activity(): BelongsTo
    {
        return $this->belongsTo(Activity::class);
    }

    public function publicData(): array
    {
        return [
            'uuid' => $this->uuid,
            'guest_id' => $this->guest->uuid,
            'activity_id' => $this->activity->uuid,
            'activity_name' => $this->activity->name,
            'people' => $this->people,
            'starts_at' => $this->starts_at->toIso8601String(),
            'ends_at' => $this->ends_at->toIso8601String(),
        ];
    }
}
