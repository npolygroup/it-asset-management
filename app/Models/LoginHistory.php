<?php

namespace App\Models;

use App\Enums\LoginEvent;
use App\Models\Concerns\AppendOnly;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LoginHistory extends Model
{
    use AppendOnly;

    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'identifier', 'event', 'ip_address', 'user_agent'];

    protected function casts(): array
    {
        return ['event' => LoginEvent::class];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
