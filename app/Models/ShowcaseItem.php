<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Marks the example objects the Showcase page links to (written by olym:demo),
 * so they are found by a stable key instead of a hard-coded id. A key may point
 * at several rows, e.g. one draft translation per delegation.
 */
class ShowcaseItem extends Model
{
    protected $fillable = ['key', 'model_type', 'model_id'];

    public static function remember(string $key, Model $model): void
    {
        static::firstOrCreate(['key' => $key, 'model_type' => $model::class, 'model_id' => $model->getKey()]);
    }

    /**
     * The objects still present under this key, in the order they were marked.
     * Rows whose object was deleted are skipped (olym:demo prunes them).
     *
     * @return Collection<int, mixed>
     */
    public static function targets(string $key): Collection
    {
        $rows = static::where('key', $key)->orderBy('id')->get();
        $found = [];
        foreach ($rows->groupBy('model_type') as $type => $group) {
            if (is_a($type, Model::class, true)) {
                $found[$type] = $type::query()->whereKey($group->pluck('model_id'))->get()->keyBy(fn (Model $m) => $m->getKey());
            }
        }

        return $rows->map(fn (self $row) => $found[$row->model_type][$row->model_id] ?? null)->filter()->values();
    }

    /** @return mixed the model, or null */
    public static function target(string $key)
    {
        return static::targets($key)->first();
    }

    /** Drops the markers whose object no longer exists. */
    public static function prune(): int
    {
        $removed = 0;
        foreach (static::all()->groupBy('model_type') as $type => $group) {
            $alive = is_a($type, Model::class, true) ? $type::query()->whereKey($group->pluck('model_id'))->pluck((new $type)->getKeyName())->all() : [];
            $removed += static::whereIn('id', $group->reject(fn (self $row) => in_array($row->model_id, $alive))->pluck('id'))->delete();
        }

        return $removed;
    }
}
