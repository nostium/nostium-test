<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class Activity extends Model
{
    use HasUuids;

    protected $fillable = ['name', 'description', 'price', 'min_people', 'max_people', 'duration_minutes', 'active'];
    protected $hidden = ['id'];
    protected $casts = [
        'price' => 'decimal:2', 'min_people' => 'integer', 'max_people' => 'integer',
        'duration_minutes' => 'integer', 'active' => 'boolean',
    ];

    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }
}
