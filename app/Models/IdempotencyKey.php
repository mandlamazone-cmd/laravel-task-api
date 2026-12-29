<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['user_id', 'key', 'fingerprint', 'status', 'body'])]
class IdempotencyKey extends Model
{
    use MassPrunable;

    public const null UPDATED_AT = null;

    /**
     * @return Builder<static>
     */
    public function prunable(): Builder
    {
        return static::where('created_at', '<', now()->subDay());
    }
}
