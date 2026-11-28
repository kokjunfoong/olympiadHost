<?php

use App\Support\TextDiff;

test('added and removed lines are found, unchanged are context', function () {
    $d = TextDiff::diffHtml('<p>one</p><p>two</p><p>three</p>', '<p>one</p><p>2</p><p>three</p><p>four</p>');
    expect($d['added'])->toBe(2)->and($d['removed'])->toBe(1)->and($d['changed'])->toBeTrue();
    $types = array_column($d['rows'], 'type');
    expect($types)->toContain('same', 'add', 'del');
});

test('a create shows every line as added', function () {
    $d = TextDiff::diffHtml(null, '<p>a</p><p>b</p>');
    expect($d['added'])->toBe(2)->and($d['removed'])->toBe(0);
});

test('formatting only changes are not a text change', function () {
    $d = TextDiff::diffHtml('<p>Hello world</p>', '<p><strong>Hello</strong> world</p>');
    expect($d['changed'])->toBeFalse();
});

test('html entities are decoded and br breaks lines', function () {
    expect(TextDiff::htmlToLines('a &amp; b&nbsp;c<br>d &lt;e&gt;'))->toBe(['a & b c', 'd <e>']);
});

test('script content is dropped and tags never survive in the text', function () {
    $lines = TextDiff::htmlToLines('<p>hi</p><script>alert(1)</script><p>&lt;script&gt;x&lt;/script&gt;</p>');
    expect($lines)->toBe(['hi', '<script>x</script>']);
});

test('long unchanged runs collapse', function () {
    $old = array_map(fn ($i) => "l$i", range(1, 20));
    $new = $old;
    $new[10] = 'changed';
    $d = TextDiff::diffText($old, $new);
    $skips = array_values(array_filter($d['rows'], fn ($r) => $r['type'] === 'skip'));
    expect($skips)->toHaveCount(2)->and($skips[0]['text'])->toBe(8)->and($skips[1]['text'])->toBe(7);
});

test('changed word pairs get segments', function () {
    $d = TextDiff::diffText(['the quick fox'], ['the slow fox']);
    $del = collect($d['rows'])->firstWhere('type', 'del');
    expect(collect($del['segments'])->where('changed', true)->pluck('text')->all())->toBe(['quick']);
});
