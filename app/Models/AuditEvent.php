<?php

namespace App\Models;

use App\Models\Audit\ImmutableBuilder;
use Illuminate\Database\Eloquent\Model;

/**
 * One line of the unified audit trail. Append-only: the model and its query
 * builder refuse update and delete, and no route reaches either.
 */
class AuditEvent extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected $casts = ['before' => 'array', 'after' => 'array', 'created_at' => 'datetime'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('Audit events are immutable.'));
        static::deleting(fn () => throw new \LogicException('Audit events are immutable.'));
    }

    /** @return ImmutableBuilder<static> */
    public function newEloquentBuilder($query): ImmutableBuilder
    {
        /** @var ImmutableBuilder<static> $builder */
        $builder = new ImmutableBuilder($query);

        return $builder;
    }

    public function actor()
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    public function delegation()
    {
        return $this->belongsTo(Delegation::class);
    }

    /** The newest state-changing event of these actions, for state kept in the trail itself. */
    public static function latestOf(array $actions): ?self
    {
        return static::whereIn('action', $actions)->orderByDesc('id')->first();
    }
}
