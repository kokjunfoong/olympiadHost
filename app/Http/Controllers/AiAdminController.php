<?php

namespace App\Http\Controllers;

use App\Ai\AiSettings;
use App\Ai\ProviderKeys;
use App\Models\AiFeatureSetting;
use App\Models\AiUsageLog;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AiAdminController extends Controller
{
    public function __construct(private AiSettings $settings) {}

    public function index()
    {
        $features = collect($this->settings->features())->mapWithKeys(
            fn ($f) => [$f => $this->settings->for($f)]
        );
        $keys = collect(config('ai.providers'))->map(fn ($label, $p) => ProviderKeys::isSet($p));

        return view('admin.ai.settings', [
            'features' => $features,
            'providers' => config('ai.providers'),
            'keys' => $keys,
        ]);
    }

    public function update(Request $request, string $feature)
    {
        $this->knownFeature($feature);
        $providers = array_keys(config('ai.providers'));
        $model = ['string', 'max:100', 'regex:/^[A-Za-z0-9][A-Za-z0-9._:\/-]*$/'];

        $data = $request->validate([
            'provider' => ['required', Rule::in([...$providers, 'none'])],
            'model' => $model,
            'temperature' => ['required', 'numeric', 'between:0,2'],
            'max_tokens' => ['required', 'integer', 'between:1,32000'],
            'fallback_provider' => ['required', Rule::in([...$providers, 'none'])],
            'fallback_model' => ['nullable', ...$model],
        ]);
        $data['fallback_model'] = $data['fallback_provider'] === 'none' ? '' : (string) ($data['fallback_model'] ?? '');

        if ($data['fallback_provider'] !== 'none' && $data['fallback_model'] === '') {
            return back()->withErrors(['fallback_model' => 'Choose a fallback model or set the fallback provider to none.'])->withInput();
        }

        DB::transaction(function () use ($feature, $data) {
            $before = AiFeatureSetting::where('feature', $feature)->first()?->only(array_keys($data));
            AiFeatureSetting::updateOrCreate(['feature' => $feature], $data);
            Audit::record('ai.settings', 'ai_feature', $feature, null, $before, $data);
        });

        return redirect()->route('ai.settings')->with('success', __('ai.ai_settings_saved'));
    }

    public function reset(string $feature)
    {
        $this->knownFeature($feature);
        DB::transaction(function () use ($feature) {
            $before = AiFeatureSetting::where('feature', $feature)->first()?->only(['provider', 'model', 'temperature', 'max_tokens', 'fallback_provider', 'fallback_model']);
            AiFeatureSetting::where('feature', $feature)->delete();
            Audit::record('ai.settings.reset', 'ai_feature', $feature, null, $before);
        });

        return redirect()->route('ai.settings')->with('success', __('ai.reset_to_the_configured_defaults'));
    }

    public function usage(Request $request)
    {
        $chosenOnly = $request->boolean('chosen');
        $scope = fn ($q) => $chosenOnly ? $q->where('chosen_by_user', true) : $q;

        $totals = $scope(AiUsageLog::query())->selectRaw('feature, provider, model, count(*) as calls, sum(case when success then 0 else 1 end) as failures, sum(input_tokens) as input_tokens, sum(output_tokens) as output_tokens, sum(cost) as cost')
            ->groupBy('feature', 'provider', 'model')->orderBy('feature')->get();

        return view('admin.ai.usage', [
            'totals' => $totals,
            'grand' => (object) [
                'calls' => $totals->sum('calls'),
                'failures' => $totals->sum('failures'),
                'input_tokens' => $totals->sum('input_tokens'),
                'output_tokens' => $totals->sum('output_tokens'),
                'cost' => $totals->sum('cost'),
            ],
            'logs' => $scope(AiUsageLog::query())->latest('id')->paginate(50)->withQueryString(),
            'chosenOnly' => $chosenOnly,
        ]);
    }

    private function knownFeature(string $feature): void
    {
        abort_unless(in_array($feature, $this->settings->features(), true), 404);
    }
}
