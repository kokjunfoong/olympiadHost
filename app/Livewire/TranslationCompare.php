<?php

namespace App\Livewire;

use App\Ai\Compare\CompareLimits;
use App\Ai\Contracts\AiClient;
use App\Ai\Exceptions\AiException;
use App\Ai\Exceptions\ModelNotApproved;
use App\Ai\FailureMessage;
use App\Ai\Limits\FeatureLimits;
use App\Ai\ModelAllowlist;
use App\Ai\Pricing;
use App\Ai\Prompts;
use App\Models\GlossaryTerm;
use App\Models\QuestionTranslation;
use App\Support\Audit;
use App\Support\RichText;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Runs the same draft translation on 2-3 approved models, one model per request
 * so the page can show which is running, and hands a chosen output to the editor
 * without saving it. Every action re-checks the grant, the final lock and the allowlist.
 */
class TranslationCompare extends Component
{
    #[Locked]
    public int $questionTranslationId;

    /** @var list<string> "provider|model" keys ticked by the user */
    public array $selected = [];

    /** @var list<string> */
    #[Locked]
    public array $queue = [];

    /** @var list<array<string,mixed>> */
    #[Locked]
    public array $columns = [];

    public ?string $notice = null;

    public function mount(int $questionTranslationId): void
    {
        $this->questionTranslationId = $questionTranslationId;
        $this->qt();
    }

    private function qt(): QuestionTranslation
    {
        $qt = QuestionTranslation::with('translation.delegation', 'question')->findOrFail($this->questionTranslationId);
        abort_unless($qt->translation?->delegation && auth()->user()?->can('translate', $qt->translation->delegation), 403);

        return $qt;
    }

    public function start(ModelAllowlist $allowlist, AiClient $ai, CompareLimits $limits): void
    {
        $qt = $this->qt();
        $this->notice = null;
        $this->queue = [];
        $this->columns = [];

        if ($qt->isFinal()) {
            $this->notice = __('translation.final_reopen_to_change');

            return;
        }
        if (! $ai->available('translation')) {
            $this->notice = __('translation.ai_not_enabled');

            return;
        }

        $keys = array_values(array_unique(array_filter($this->selected, 'is_string')));
        if (count($keys) !== count($this->selected) || count($keys) < CompareLimits::minModels() || count($keys) > CompareLimits::maxModels()) {
            $this->notice = __('translation.pick_between_models', ['min' => CompareLimits::minModels(), 'max' => CompareLimits::maxModels()]);

            return;
        }

        $labels = [];
        try {
            foreach ($keys as $key) {
                $choice = $allowlist->resolve('translation', $key);
                if ($choice === null) {
                    throw new ModelNotApproved;
                }
                $labels[$key] = $choice;
            }
        } catch (ModelNotApproved $e) {
            $this->notice = $e->getMessage();

            return;
        }

        if ($refusal = $limits->startRefusal(auth()->user(), collect($labels)->every(fn ($choice) => $ai->usesOwnKey('translation', $choice)))) {
            $this->notice = $refusal;

            return;
        }

        $this->queue = $keys;
        Cache::put($this->queueKey(), $keys, now()->addMinutes(30));
        $this->columns = array_map(fn ($key) => [
            'key' => $key, 'label' => str_replace('|', ' / ', $key), 'status' => 'waiting',
            'text' => null, 'ms' => null, 'in' => null, 'out' => null, 'cost' => null, 'note' => null,
        ], $keys);
    }

    public function step(ModelAllowlist $allowlist, AiClient $ai, CompareLimits $limits, FeatureLimits $featureLimits): void
    {
        $qt = $this->qt();
        // The queue the client sends back is a replayable snapshot; only the copy kept here counts,
        // so replaying an old snapshot cannot run (and bill) the same model twice.
        // Popped under a lock: two concurrent steps (the poll plus a replayed request) must not both take the same model.
        $popped = Cache::lock($this->queueKey().':lock', 10)->block(5, function () {
            $queue = Cache::get($this->queueKey(), []);
            if (! is_array($queue) || $queue === []) {
                return null;
            }
            $key = array_shift($queue);
            if ($queue === []) {
                Cache::forget($this->queueKey());
            } else {
                Cache::put($this->queueKey(), $queue, now()->addMinutes(30));
            }

            return [$key, $queue];
        });
        if ($popped === null) {
            $this->queue = [];

            return;
        }
        [$key, $queue] = $popped;
        $this->queue = $queue;
        $i = array_search($key, array_column($this->columns, 'key'), true);

        $skip = null;
        $choice = null;
        if ($qt->isFinal()) {
            $skip = __('translation.final_reopen_to_change');
        } else {
            try {
                $choice = $allowlist->resolve('translation', $key);
            } catch (ModelNotApproved $e) {
                $skip = $e->getMessage();
            }
            if (! $skip && $choice === null) {
                $skip = ModelNotApproved::MESSAGE;
            }
        }

        if ($skip) {
            $this->columns[$i]['status'] = 'failed';
            $this->columns[$i]['note'] = $skip;
            $this->finishIfDone($qt);

            return;
        }

        [$system, $prompt] = Prompts::translate((string) $qt->question->content, (string) $qt->translation->language, GlossaryTerm::promptPairsFor($qt));
        $started = hrtime(true);
        $result = null;
        try {
            // The cost caps are checked and the call made under the user's lock and a global slot.
            $refusal = $featureLimits->guarded(auth()->user(), CompareLimits::FEATURE, fn () => $limits->stepRefusal(auth()->user()), function () use (&$result, $ai, $system, $prompt, $choice) {
                $result = $ai->text('translation', $system, $prompt, $choice);
            }, $ai->usesOwnKey('translation', $choice));
            if ($refusal !== null) {
                $this->columns[$i]['status'] = 'failed';
                $this->columns[$i]['note'] = $refusal;
                $this->finishIfDone($qt);

                return;
            }
            $this->columns[$i] = array_merge($this->columns[$i], [
                'status' => 'done',
                'text' => mb_substr($result->text, 0, (int) config('ai.compare.max_reply_chars', 20000)),
                'ms' => (int) ((hrtime(true) - $started) / 1_000_000),
                'in' => $result->inputTokens,
                'out' => $result->outputTokens,
                'cost' => Pricing::cost($result->provider, $result->model, $result->inputTokens, $result->outputTokens),
                'note' => $result->provider.'|'.$result->model === $key ? null : __('translation.answered_by', ['provider' => $result->provider, 'model' => $result->model]),
            ]);
        } catch (AiException $e) {
            $this->columns[$i]['status'] = 'failed';
            $this->columns[$i]['note'] = FailureMessage::for($e);
            $this->columns[$i]['ms'] = (int) ((hrtime(true) - $started) / 1_000_000);
        }

        $this->finishIfDone($qt);
    }

    private function queueKey(): string
    {
        return 'compare-queue:'.auth()->id().':'.$this->getId();
    }

    private function finishIfDone(QuestionTranslation $qt): void
    {
        if ($this->queue !== []) {
            return;
        }

        $costs = [];
        foreach ($this->columns as $c) {
            $costs[$c['key']] = $c['status'] === 'done' ? $c['cost'] : null;
        }
        Audit::record('ai.compare', 'translation', $qt->id, $qt->translation->delegation,
            after: ['models' => array_column($this->columns, 'key'), 'costs' => $costs, 'total_cost' => array_sum(array_filter($costs))]);
    }

    public function use(int $index): void
    {
        $qt = $this->qt();
        $column = $this->columns[$index] ?? null;
        if ($qt->isFinal() || $column === null || $column['status'] !== 'done') {
            $this->notice = $qt->isFinal() ? __('translation.final_reopen_to_change') : __('translation.model_no_output');

            return;
        }

        $this->dispatch('compare-use', text: RichText::clean($column['text']));
        $this->notice = __('translation.loaded_into_editor');
    }

    public function render()
    {
        return view('livewire.translation-compare', [
            'allowed' => app(ModelAllowlist::class)->for('translation'),
            'adapters' => config('ai.providers'),
            'max' => CompareLimits::maxModels(),
        ]);
    }
}
