<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Teams generated before the language map stored the country code (MYS) as their language.
 * Rename those to the language name so PDFs, prompts and the glossary see a real language.
 * The map is inlined: a later config change must not change what this migration did.
 */
return new class extends Migration
{
    private const MAP = [
        'FRA' => 'French', 'ESP' => 'Spanish', 'MEX' => 'Spanish', 'ARG' => 'Spanish', 'COL' => 'Spanish',
        'CHL' => 'Spanish', 'PER' => 'Spanish', 'BOL' => 'Spanish', 'ECU' => 'Spanish', 'VEN' => 'Spanish',
        'URY' => 'Spanish', 'PRY' => 'Spanish', 'CRI' => 'Spanish', 'PAN' => 'Spanish', 'GTM' => 'Spanish',
        'HND' => 'Spanish', 'SLV' => 'Spanish', 'NIC' => 'Spanish', 'CUB' => 'Spanish', 'DOM' => 'Spanish',
        'PRT' => 'Portuguese', 'BRA' => 'Portuguese', 'DEU' => 'German', 'AUT' => 'German', 'LIE' => 'German',
        'ITA' => 'Italian', 'NLD' => 'Dutch', 'POL' => 'Polish', 'CZE' => 'Czech', 'SVK' => 'Slovak',
        'HUN' => 'Hungarian', 'ROU' => 'Romanian', 'MDA' => 'Romanian', 'HRV' => 'Croatian', 'SVN' => 'Slovenian',
        'SRB' => 'Serbian', 'SWE' => 'Swedish', 'NOR' => 'Norwegian', 'DNK' => 'Danish', 'FIN' => 'Finnish',
        'EST' => 'Estonian', 'LVA' => 'Latvian', 'LTU' => 'Lithuanian', 'TUR' => 'Turkish', 'IDN' => 'Indonesian',
        'MYS' => 'Malay', 'BRN' => 'Malay', 'VNM' => 'Vietnamese', 'PHL' => 'Filipino', 'AZE' => 'Azerbaijani',
        'UZB' => 'Uzbek', 'ALB' => 'Albanian', 'ISL' => 'Icelandic', 'RUS' => 'Russian', 'UKR' => 'Ukrainian',
        'BGR' => 'Bulgarian', 'BLR' => 'Belarusian', 'KAZ' => 'Kazakh', 'MKD' => 'Macedonian', 'MNG' => 'Mongolian',
        'KGZ' => 'Kyrgyz', 'GRC' => 'Greek', 'CYP' => 'Greek', 'GEO' => 'Georgian', 'ARM' => 'Armenian',
        'CHN' => 'Chinese', 'JPN' => 'Japanese', 'USA' => 'English', 'GBR' => 'English', 'AUS' => 'English',
        'NZL' => 'English', 'IRL' => 'English', 'CAN' => 'English',
    ];

    public function up(): void
    {
        foreach (self::MAP as $code => $language) {
            DB::table('translations')->where('language', $code)->update(['language' => $language]);
            // glossary_terms is unique on (language, english_norm, delegation_scope): skip a term the new name already has.
            // MySQL refuses an UPDATE whose subquery reads the same table (error 1093), so the clashes are found first.
            $taken = DB::table('glossary_terms')->where('language', $language)->get(['english_norm', 'delegation_scope'])
                ->map(fn ($r) => $r->english_norm."\0".$r->delegation_scope)->flip();
            $ids = DB::table('glossary_terms')->where('language', $code)->get(['id', 'english_norm', 'delegation_scope'])
                ->reject(fn ($r) => $taken->has($r->english_norm."\0".$r->delegation_scope))->pluck('id');
            if ($ids->isNotEmpty()) {
                DB::table('glossary_terms')->whereIn('id', $ids)->update(['language' => $language]);
            }
        }
    }

    public function down(): void {}
};
