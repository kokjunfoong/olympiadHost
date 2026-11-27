<?php

namespace App\Models\Audit;

use Illuminate\Database\Eloquent\Builder;

/**
 * @template TModel of \Illuminate\Database\Eloquent\Model
 *
 * @extends Builder<TModel>
 */
class ImmutableBuilder extends Builder
{
    public function update(array $values)
    {
        throw new \LogicException('Audit events are immutable.');
    }

    public function upsert(array $values, $uniqueBy, $update = null)
    {
        throw new \LogicException('Audit events are immutable.');
    }

    public function delete()
    {
        throw new \LogicException('Audit events are immutable.');
    }

    public function forceDelete()
    {
        throw new \LogicException('Audit events are immutable.');
    }
}
