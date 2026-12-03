<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Profile extends Model
{
    use HasUuids;

    protected $fillable = ['display_name', 'preferred_language'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
