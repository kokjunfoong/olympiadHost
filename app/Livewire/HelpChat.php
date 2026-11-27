<?php

namespace App\Livewire;

use App\Ai\Contracts\AiClient;
use App\Ai\Exceptions\AiException;
use App\Ai\Exceptions\ModelNotApproved;
use App\Ai\Limits\FeatureLimits;
use App\Ai\HelpChat\HelpChatLimits;
use App\Ai\HelpChat\HelpChatPrompt;
use App\Ai\ModelAllowlist;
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

        $history = self::history();
        $reply = '';
        try {
            $refusal = (new FeatureLimits)->guarded($user, self::FEATURE, fn () => $limits->refusal($user, $text), function () use (&$reply, $ai, $prompt, $user, $history, $text, $choice) {
                $reply = $ai->text(self::FEATURE, $prompt->system($user, $this->page), $prompt->userMessage($history, $text), $choice)->text;
            });
        } catch (AiException) {
            $this->notice = 'The help assistant could not answer just now. Please try again later.';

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
        return view('livewire.help-chat', [
            'history' => self::history(),
            'models' => app(ModelAllowlist::class)->for(self::FEATURE),
            'adapters' => config('ai.providers'),
        ]);
    }
}
