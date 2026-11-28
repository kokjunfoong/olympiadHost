<?php

namespace App\View\Components;

use App\Support\TextDiff;
use Illuminate\View\Component;
use Illuminate\View\View;

class Diff extends Component
{
    public array $result;

    public function __construct(public ?string $old = null, public ?string $new = null, public bool $html = true, public int $context = 2)
    {
        $this->result = $html
            ? TextDiff::diffHtml($old, $new, $context)
            : TextDiff::diffText(self::lines($old), self::lines($new), $context);
    }

    private static function lines(?string $text): array
    {
        return $text === null || $text === '' ? [] : preg_split('/\r\n|\r|\n/', $text);
    }

    public function render(): View
    {
        return view('components.diff');
    }
}
