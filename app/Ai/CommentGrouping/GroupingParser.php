<?php

namespace App\Ai\CommentGrouping;

/**
 * Strict reader of the model's JSON. The reply is data only: comment ids outside the question are dropped,
 * text is stripped of markup and clamped, and the number of groups is capped.
 */
final class GroupingParser
{
    public const MAX_TITLE = 120;

    public const MAX_SUMMARY = 600;

    public const MAX_SUGGESTION = 1000;

    public const MAX_GROUPS = 20;

    /**
     * @param  list<int>  $validIds  ids of the comments of this question
     * @return array{groups:list<array{title:string,summary:string,comment_ids:list<int>}>,suggestion:?string}|null null when nothing usable was found
     */
    public static function parse(string $raw, array $validIds): ?array
    {
        if (mb_strlen($raw) > (int) config('ai.comment_grouping.max_reply_chars', 100000)) {
            return null;
        }

        $json = trim($raw);
        if (preg_match('/^```(?:json)?\s*(.*?)\s*```$/s', $json, $m)) {
            $json = $m[1];
        }

        $data = json_decode($json, true, 8);
        if (is_array($data) && array_is_list($data)) {
            $data = ['groups' => $data];
        }
        if (! is_array($data) || ! isset($data['groups']) || ! is_array($data['groups']) || ! array_is_list($data['groups'])) {
            return null;
        }

        $valid = array_flip($validIds);
        $groups = [];
        foreach ($data['groups'] as $item) {
            if (! is_array($item) || count($groups) >= self::MAX_GROUPS) {
                continue;
            }
            $title = self::text($item['title'] ?? '', self::MAX_TITLE);
            if ($title === '') {
                continue;
            }
            $ids = [];
            foreach (is_array($item['comment_ids'] ?? null) ? $item['comment_ids'] : [] as $id) {
                if (is_string($id) && ctype_digit($id)) {
                    $id = (int) $id;
                }
                if (is_int($id) && isset($valid[$id])) {
                    $ids[$id] = $id;
                }
            }
            $groups[] = ['title' => $title, 'summary' => self::text($item['summary'] ?? '', self::MAX_SUMMARY), 'comment_ids' => array_values($ids)];
        }
        if ($groups === []) {
            return null;
        }

        $suggestion = self::text($data['suggestion'] ?? '', self::MAX_SUGGESTION);

        return ['groups' => $groups, 'suggestion' => $suggestion === '' ? null : $suggestion];
    }

    public static function text(mixed $value, int $max): string
    {
        if (! is_string($value)) {
            return '';
        }
        $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', strip_tags($value)) ?? '';

        return mb_substr(trim($value), 0, $max);
    }
}
