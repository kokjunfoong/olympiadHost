<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Which countries the team generator and olym:provision may create.
 * The map keeps every printable language, including the source language:
 * those countries are filtered at offer time, and a stored code such as MYS
 * still has to become Malay in an AI prompt after the source language changes.
 */
final class ProvisionLanguages
{
    /** @return array<string, string> country code => English language name */
    public static function map(): array
    {
        $out = [];
        foreach ((array) config('olym.provision.countries') as $code => $language) {
            if (is_string($code) && is_string($language) && $language !== '') {
                $out[$code] = $language;
            }
        }

        return $out;
    }

    /** @return array<string, string> offered codes: mapped, and not the source language */
    public static function offered(): array
    {
        $out = [];
        foreach (self::map() as $code => $language) {
            if (! SourceLanguage::same($language)) {
                $out[$code] = $language;
            }
        }

        return $out;
    }

    /** A stored 3-letter code in the map becomes its language name. Any other string stays. */
    public static function promptName(string $language): string
    {
        $code = strtoupper(trim($language));
        $map = self::map();
        if (preg_match('/^[A-Z]{3}$/', $code) === 1 && isset($map[$code])) {
            return $map[$code];
        }

        return $language;
    }

    /** A stored language name shown in the UI language: a known English name is translated, a custom one is kept as entered. */
    public static function display(string $name): string
    {
        $key = 'languages.'.trim($name);
        $translated = __($key);

        return $translated === $key ? $name : mb_strtoupper(mb_substr($translated, 0, 1)).mb_substr($translated, 1);
    }

    public static function languageName(string $code): string
    {
        $map = self::map();
        if (! isset($map[$code])) {
            throw new InvalidArgumentException(self::refusalMessage($code));
        }

        return $map[$code];
    }

    /**
     * CLI and olym:provision. Upper-cases, so --country=deu is accepted.
     * The login form does not use this: it requires the exact key the select sent.
     */
    public static function country(string $input): string
    {
        $code = strtoupper(trim($input));
        $map = self::map();
        if (preg_match('/^[A-Z]{3}$/', $code) === 1 && isset($map[$code]) && ! SourceLanguage::same($map[$code])) {
            return $code;
        }

        throw new InvalidArgumentException(self::refusalMessage($input));
    }

    public static function refusalMessage(string $input): string
    {
        $shown = trim($input);
        $code = strtoupper($shown);
        if (preg_match('/^[A-Z]{3}$/', $code) !== 1) {
            return __('auth.country_code_invalid', ['country' => $shown !== '' ? $shown : $code]);
        }

        $map = self::map();
        if (isset($map[$code]) && SourceLanguage::same($map[$code])) {
            return __('auth.country_is_source_language', [
                'country' => $code,
                'language' => __('languages.'.$map[$code]),
            ]);
        }

        $reason = match ($code) {
            'KOR', 'PRK' => __('auth.country_reason_korean'),
            'SAU' => __('auth.country_reason_arabic'),
            'IND' => __('auth.country_reason_indic'),
            default => null,
        };
        if ($reason !== null) {
            return __('auth.country_refused', ['country' => $code, 'reason' => $reason]);
        }

        return __('auth.country_not_printable', ['country' => $code]);
    }

    /** @return array<string, string> code => "Country (Language)", sorted by that label */
    public static function options(): array
    {
        $options = [];
        foreach (self::offered() as $code => $language) {
            $options[$code] = __('countries.'.$code).' ('.__('languages.'.$language).')';
        }
        uasort($options, fn (string $a, string $b): int => strnatcasecmp($a, $b));

        return $options;
    }
}
