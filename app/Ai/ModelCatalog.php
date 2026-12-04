<?php

namespace App\Ai;

use App\Models\AiCustomModel;

/** Every adapter and the models it offers: config first, then host-added models. */
final class ModelCatalog
{
    public const ID_REGEX = '/^(?!.*\.\.)[A-Za-z0-9][A-Za-z0-9._:\/-]*$/';

    /**
     * @return array<string,array{id:string,label:string,key_set:bool,models:list<array{id:string,name:string,note:string,input:?float,output:?float,custom:bool,vision:bool}>}>
     */
    public function adapters(): array
    {
        $custom = AiCustomModel::all()->groupBy('provider');
        $out = [];

        foreach (config('ai.providers') as $id => $label) {
            $models = [];
            foreach (config("ai.models.$id", []) as $model => $meta) {
                $models[$model] = $this->row($id, $model, $meta['name'] ?? $model, $meta['note'] ?? '', false, null, (bool) ($meta['vision'] ?? false));
            }
            foreach (array_keys(config("ai.prices.$id", [])) as $model) {
                $models[$model] ??= $this->row($id, $model, $model, '', false);
            }
            foreach ($custom[$id] ?? [] as $c) {
                $models[$c->model] ??= $this->row($id, $c->model, $c->model, 'Added by the host', true, [$c->input_price, $c->output_price], (bool) $c->vision);
            }

            $out[$id] = ['id' => $id, 'label' => $label, 'key_set' => ProviderKeys::isSet($id), 'models' => array_values($models)];
        }

        return $out;
    }

    public function has(string $provider, string $model): bool
    {
        foreach ($this->adapters()[$provider]['models'] ?? [] as $m) {
            if ($m['id'] === $model) {
                return true;
            }
        }

        return false;
    }

    /** Whether the model accepts images; unknown models count as text-only. */
    public function isVision(string $provider, string $model): bool
    {
        foreach ($this->adapters()[$provider]['models'] ?? [] as $m) {
            if ($m['id'] === $model) {
                return $m['vision'];
            }
        }

        return false;
    }

    private function row(string $provider, string $model, string $name, string $note, bool $custom, ?array $price = null, bool $vision = false): array
    {
        // config() splits on dots, and model ids contain dots, so the price is read off the provider array.
        $listed = config('ai.prices.'.$provider);
        $price ??= (is_array($listed) ? ($listed[$model] ?? null) : null) ?? [null, null];

        return ['id' => $model, 'name' => $name, 'note' => $note, 'input' => $price[0], 'output' => $price[1], 'custom' => $custom, 'vision' => $vision];
    }
}
