<?php

namespace App\Http\Middleware;

use App\Models\Question;
use App\Models\QuestionTranslation;
use App\Models\Section;
use App\Models\Translation;
use App\Support\CanonicalId;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sections a delegation wrote for itself stay inside that delegation.
 * In the web group (no argument): any route naming a section, question or question
 * translation 404s unless the user may see that section, and a delegation-owned
 * section 404s on another delegation's pages (moderation, translation, ...).
 * As `section.author`: the write routes for sections and questions; the host
 * passes, a leader only on their own delegation's sections while the demo flag is on.
 */
class EnsureSectionAccess
{
    private const SECTION_KEYS = ['section', 'sectionId', 'section_id'];

    /** Read-only PDF routes that a shared section opens to everyone. */
    private const SHARED_READ_ROUTES = ['downloads.downloadUntranslatedPdf', 'downloads.downloadTranslatedPdf', 'translationPDF.file'];

    private const QUESTION_KEYS = ['question', 'questionId', 'question_id'];

    public function handle(Request $request, Closure $next, ?string $mode = null): Response
    {
        $route = $request->route();
        if (! $route) {
            return $next($request);
        }
        $author = $mode === 'author';
        $section = $this->sectionOf($route->parameters(), $author ? $request : null);
        $user = $request->user();

        if ($section) {
            $sharedRead = ! $author && $section->is_shared && in_array($route->getName(), self::SHARED_READ_ROUTES, true);
            abort_unless($sharedRead || $section->isVisibleTo($user), 404);
            $delegationId = $this->delegationOf($route->parameters());
            abort_if(! $sharedRead && $section->owner_delegation_id !== null && $delegationId !== null && (int) $section->owner_delegation_id !== $delegationId, 404);
        }

        if ($author) {
            $allowed = $section
                ? $section->canBeAuthoredBy($user)
                : ($user && ($user->isGloballyGranted('set-questions') || Section::authoringDelegationFor($user) !== null));
            abort_unless($allowed, 403, __('common.own_sections_only'));
        }

        return $next($request);
    }

    /** @param array<string, mixed> $params */
    private function sectionOf(array $params, ?Request $request): ?Section
    {
        foreach (self::SECTION_KEYS as $key) {
            if (isset($params[$key])) {
                return $params[$key] instanceof Section ? $params[$key] : $this->find(Section::class, $params[$key]);
            }
        }
        $keys = $request ? [...self::QUESTION_KEYS, 'id'] : self::QUESTION_KEYS;
        foreach ($keys as $key) {
            if (isset($params[$key])) {
                $question = $params[$key] instanceof Question ? $params[$key] : $this->find(Question::class, $params[$key]);

                return $question?->section;
            }
        }
        foreach (['questionTranslation', 'questionTranslationId'] as $key) {
            if (isset($params[$key])) {
                $qt = $params[$key] instanceof QuestionTranslation ? $params[$key] : $this->find(QuestionTranslation::class, $params[$key]);

                return $qt ? Question::find($qt->question_id)?->section : null;
            }
        }
        if ($request && $request->has('section_id')) {
            // A malformed section_id 404s in find(); an unknown one is refused by the controller's validation.
            return $this->find(Section::class, $request->input('section_id'));
        }

        return null;
    }

    /** @param array<string, mixed> $params */
    private function delegationOf(array $params): ?int
    {
        foreach (['delegation', 'delegation_id'] as $key) {
            if (isset($params[$key])) {
                $value = $params[$key];

                return is_object($value) ? (int) $value->getKey() : CanonicalId::orFail($value);
            }
        }
        if (isset($params['translationId'])) {
            $id = Translation::whereKey(CanonicalId::orFail($params['translationId']))->value('delegation_id');

            return $id === null ? null : (int) $id;
        }

        return null;
    }

    /**
     * A malformed id 404s here instead of returning null: null means "no such parameter" to the
     * callers, which would skip the section check while the controller still finds the row.
     *
     * @template T of \Illuminate\Database\Eloquent\Model
     *
     * @param  class-string<T>  $class
     * @return T|null
     */
    private function find(string $class, mixed $id): mixed
    {
        return $class::find(CanonicalId::orFail($id));
    }
}
