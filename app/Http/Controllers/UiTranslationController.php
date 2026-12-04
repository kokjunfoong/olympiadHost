<?php

namespace App\Http\Controllers;

use App\Models\UiTranslation;
use App\Support\Audit;
use App\Support\Translation\DbOverrideLoader;
use App\Support\Translation\UiStrings;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/** Host-only editor for the UI strings: the database value overrides the lang file's. */
class UiTranslationController extends Controller
{
    public function index(Request $request)
    {
        $locales = config('olym.locales');
        $others = array_diff_key($locales, ['en' => 1]);
        // Nothing asked for: open on the language the host is reading the site in, so the page matches the UI.
        $default = array_key_exists(app()->getLocale(), $others) ? app()->getLocale() : (array_key_first($others) ?? 'en');
        $locale = array_key_exists((string) $request->query('locale'), $locales) ? $request->query('locale') : $default;
        $q = trim((string) $request->query('q', ''));
        $missing = $request->boolean('missing');

        $english = UiStrings::english();
        $file = UiStrings::fromFile($locale);
        $overrides = UiTranslation::where('locale', $locale)->pluck('value', 'key')->all();

        $rows = [];
        foreach ($english as $key => $en) {
            $current = $overrides[$key] ?? $file[$key] ?? $en;
            // A key the locale file defines counts as translated even when the value equals English ("ID", "ms").
            $isMissing = $locale !== 'en' && ! isset($overrides[$key]) && ! array_key_exists($key, $file) && ! in_array($key, ['ai.warning'], true);
            if ($missing && ! $isMissing) {
                continue;
            }
            if ($q !== '' && stripos($key.' '.$en.' '.$current, $q) === false) {
                continue;
            }
            $rows[] = ['key' => $key, 'english' => $en, 'current' => $current, 'overridden' => isset($overrides[$key]), 'missing' => $isMissing];
        }

        $page = max(1, (int) $request->query('page', 1));
        $per = 40;

        return view('admin.translations.index', [
            'rows' => (new LengthAwarePaginator(array_slice($rows, ($page - 1) * $per, $per), count($rows), $per, $page, ['path' => $request->url()]))->withQueryString(),
            'locale' => $locale,
            'locales' => $locales,
            'q' => $q,
            'missing' => $missing,
        ]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'locale' => ['required', 'string', 'in:'.implode(',', array_keys(config('olym.locales')))],
            'key' => ['required', 'string', 'max:191'],
            'value' => ['nullable', 'string', 'max:4000'],
        ]);
        $english = UiStrings::english();
        abort_unless(isset($english[$data['key']]), 422, 'Unknown key.');

        $value = trim((string) ($data['value'] ?? ''));
        if ($value !== '') {
            if (strip_tags($value) !== $value || preg_match('/<\s*[a-z\/!?]/i', $value)) {
                return back()->withErrors(['value' => __('localization.error_html')])->withInput();
            }
            if (UiStrings::placeholders($value) !== UiStrings::placeholders($english[$data['key']])) {
                return back()->withErrors(['value' => __('localization.error_placeholders', ['list' => implode(' ', UiStrings::placeholders($english[$data['key']])) ?: '-'])])->withInput();
            }
        }

        DB::transaction(function () use ($data, $value, $request) {
            $row = UiTranslation::where('locale', $data['locale'])->where('key', $data['key'])->first();
            $before = $row?->value;
            if ($value === '') {
                $row?->delete();
            } else {
                UiTranslation::updateOrCreate(['locale' => $data['locale'], 'key' => $data['key']], ['value' => $value, 'updated_by' => $request->user()->id]);
            }
            Audit::record('ui_translation.update', 'ui_translation', $data['locale'].':'.$data['key'], null, ['value' => $before], ['value' => $value === '' ? null : $value]);
        });
        DbOverrideLoader::forget($data['locale'], $data['key']);

        return back()->with('success', __('localization.saved'));
    }
}
