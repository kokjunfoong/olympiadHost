<?php

namespace App\Http\Controllers;

use App\Ai\AiSettings;
use App\Ai\ModelCatalog;
use App\Models\AiCustomModel;
use App\Models\AiFeatureModel;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AiAdapterController extends Controller
{
    public function __construct(private AiSettings $settings, private ModelCatalog $catalog) {}

    public function catalog()
    {
        return view('ai.models', $this->viewData());
    }

    public function index()
    {
        return view('admin.ai.adapters', $this->viewData());
    }

    public function updateFeature(Request $request, string $feature)
    {
        abort_unless(in_array($feature, $this->settings->features(), true), 404);

        $data = $request->validate([
            'allowed' => ['nullable', 'array', 'max:100'],
            'allowed.*' => ['string', 'max:200'],
            'default' => ['nullable', 'string', 'max:200'],
        ]);
        $allowed = array_values(array_unique($data['allowed'] ?? []));
        $default = $data['default'] ?? null;

        $pairs = [];
        foreach ($allowed as $key) {
            [$provider, $model] = array_pad(explode('|', $key, 2), 2, '');
            if (! $this->catalog->has($provider, $model)) {
                throw ValidationException::withMessages(['allowed' => "Unknown model [$key]."]);
            }
            if ($this->settings->needsVision($feature) && ! $this->catalog->isVision($provider, $model)) {
                throw ValidationException::withMessages(['allowed' => "[$key] does not read images, so it cannot be used for this feature."]);
            }
            $pairs[$key] = [$provider, $model];
        }
        if ($default !== null && $default !== '' && ! isset($pairs[$default])) {
            throw ValidationException::withMessages(['default' => 'The default must be one of the ticked models.']);
        }

        DB::transaction(function () use ($feature, $pairs, $default) {
            $before = AiFeatureModel::where('feature', $feature)->get()->map(fn ($m) => ['model' => $m->provider.'|'.$m->model, 'default' => (bool) $m->is_default])->all();
            AiFeatureModel::where('feature', $feature)->delete();
            foreach ($pairs as $key => [$provider, $model]) {
                AiFeatureModel::create(['feature' => $feature, 'provider' => $provider, 'model' => $model, 'is_default' => $key === $default]);
            }
            Audit::record('ai.allowlist', 'ai_feature', $feature, null, ['models' => $before],
                ['models' => array_map(fn ($key) => ['model' => $key, 'default' => $key === $default], array_keys($pairs))]);
        });

        return redirect()->route('ai.adapters')->with('success', __('ai.approved_models_saved'));
    }

    public function storeModel(Request $request)
    {
        $data = $request->validate([
            'provider' => ['required', Rule::in(array_keys(config('ai.providers')))],
            'model' => ['required', 'string', 'max:100', 'regex:'.ModelCatalog::ID_REGEX],
            'input_price' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'output_price' => ['nullable', 'numeric', 'min:0', 'max:100000'],
        ]);

        if ($this->catalog->has($data['provider'], $data['model'])) {
            return back()->withErrors(['model' => 'That model is already listed.'])->withInput();
        }
        if (($data['input_price'] ?? null) === null xor ($data['output_price'] ?? null) === null) {
            return back()->withErrors(['input_price' => 'Give both prices or neither.'])->withInput();
        }

        DB::transaction(function () use ($data, $request) {
            $custom = AiCustomModel::create($data + ['vision' => $request->boolean('vision')]);
            Audit::record('ai.model.add', 'ai_model', $custom->id, null, null, $custom->only(['provider', 'model', 'vision', 'input_price', 'output_price']));
        });

        return redirect()->route('ai.adapters')->with('success', __('ai.model_added'));
    }

    public function destroyModel(int $id)
    {
        $custom = AiCustomModel::findOrFail($id);
        DB::transaction(function () use ($custom) {
            AiFeatureModel::where(['provider' => $custom->provider, 'model' => $custom->model])->delete();
            Audit::record('ai.model.remove', 'ai_model', $custom->id, null, $custom->only(['provider', 'model', 'vision', 'input_price', 'output_price']));
            $custom->delete();
        });

        return redirect()->route('ai.adapters')->with('success', __('ai.model_removed'));
    }

    private function viewData(): array
    {
        $approved = AiFeatureModel::all()->groupBy('feature');

        return [
            'adapters' => $this->catalog->adapters(),
            'features' => collect($this->settings->features())->mapWithKeys(fn ($f) => [$f => [
                'label' => config("ai.features.$f.label"),
                'vision' => $this->settings->needsVision($f),
                'approved' => ($approved[$f] ?? collect())->mapWithKeys(fn ($r) => [$r->provider.'|'.$r->model => $r->is_default]),
            ]]),
        ];
    }
}
