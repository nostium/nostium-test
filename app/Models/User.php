<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasUuids;

    protected $fillable = ['source_id', 'name', 'email', 'password', 'role', 'active'];
    protected $hidden = ['id', 'source_id', 'password'];
    protected $casts = ['active' => 'boolean', 'password' => 'hashed'];

    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function isEmployee(): bool
    {
        return $this->role === 'employee';
    }
}
