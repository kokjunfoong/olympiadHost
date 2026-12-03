<?php

namespace App\Livewire;

use App\Ai\Contracts\AiClient;
use App\Ai\Exceptions\AiException;
use App\Ai\Exceptions\ModelNotApproved;
use App\Ai\FailureMessage;
use App\Ai\HelpChat\HelpChatLimits;
use App\Ai\HelpChat\HelpChatPrompt;
use App\Ai\Limits\FeatureLimits;
use App\Ai\ModelAllowlist;
use App\Ai\UserAiDefaults;
use App\Models\User;
use Illuminate\Support\Facades\Route;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** "How do I use this site" chat. It only answers; the conversation lives in the session. */
class HelpChat extends Component
{
    public const FEATURE = 'help_chat';

    public const SESSION_KEY = 'help_chat.history';

    /** The page the chat was opened on; locked so the browser cannot put text into the system prompt. */
    #[Locked]
    public ?string $page = null;

    public string $message = '';

    public ?string $model = null;

    public ?string $notice = null;

    public static function visibleTo(?User $user): bool
    {
        return $user !== null && $user->permissionMap() !== [] && app(AiClient::class)->available(self::FEATURE);
    }

    public function mount(?string $page = null): void
    {
        $this->page = $page !== null && Route::has($page) ? $page : null;
        $this->model = app(ModelAllowlist::class)->default(self::FEATURE)?->key();
    }

    public function ask(AiClient $ai, ModelAllowlist $allowlist, HelpChatLimits $limits, HelpChatPrompt $prompt): void
    {
        $user = auth()->user();
        abort_unless(self::visibleTo($user), 403);

        $this->notice = null;
        $text = HelpChatPrompt::clean($this->message);
        try {
            $choice = $allowlist->resolve(self::FEATURE, $this->model);
        } catch (ModelNotApproved $e) {
            $this->notice = $e->getMessage();

            return;
        }

        // The question's own checks apply whoever's key answers it.
        if ($message = $limits->inputRefusal($text)) {
            $this->notice = $message;

            return;
        }

        $history = self::history();
        $reply = '';
        try {
            $refusal = (new FeatureLimits)->guarded($user, self::FEATURE, fn () => $limits->budgetRefusal($user), function () use (&$reply, $ai, $prompt, $user, $history, $text, $choice) {
                $reply = $ai->text(self::FEATURE, $prompt->system($user, $this->page, $text.' '.implode(' ', array_column($history, 'text'))), $prompt->userMessage($history, $text), $choice)->text;
            }, $ai->usesOwnKey(self::FEATURE, $choice));
        } catch (AiException $e) {
            $this->notice = FailureMessage::for($e);

            return;
        }
        if ($refusal) {
            $this->notice = $refusal;

            return;
        }

        $history[] = ['role' => 'user', 'text' => $text];
        $history[] = ['role' => 'assistant', 'text' => mb_substr($reply, 0, 8000)];
        session()->put(self::SESSION_KEY, self::trim($history));
        $this->message = '';
    }

    public function clear(): void
    {
        session()->forget(self::SESSION_KEY);
        $this->notice = null;
    }

    public function setDefault(UserAiDefaults $defaults): void
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);
        $defaults->set($user, self::FEATURE, (string) $this->model);
        $this->notice = __('ai.default_saved');
    }

    public function clearDefault(UserAiDefaults $defaults): void
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);
        $defaults->clear($user, self::FEATURE);
        $this->model = app(ModelAllowlist::class)->globalDefault(self::FEATURE)?->key();
        $this->notice = __('ai.default_cleared');
    }

    /** @return list<array{role:string,text:string}> */
    public static function history(): array
    {
        return self::trim((array) session(self::SESSION_KEY, []));
    }

    private static function trim(array $history): array
    {
        $keep = max(0, (int) config('ai.help_chat.history_turns', 6)) * 2;

        return $keep === 0 ? [] : array_values(array_slice($history, -$keep));
    }

    public function render()
    {
        $allowlist = app(ModelAllowlist::class);
        $models = $allowlist->for(self::FEATURE);
        $saved = $allowlist->savedDefault(self::FEATURE);
        $userChoice = $allowlist->userDefaultFrom($models, $saved);

        return view('livewire.help-chat', [
            'history' => self::history(),
            'models' => $models,
            'adapters' => config('ai.providers'),
            'userKey' => $userChoice?->key(),
            'globalKey' => $allowlist->globalDefaultFrom($models)?->key(),
            'staleDefault' => $saved !== null && $userChoice === null,
        ]);
    }
}
