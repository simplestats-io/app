<?php

use App\Helpers\PagePathHelper;

it('normalizes page paths', function (?string $path, ?string $expected): void {
    expect(PagePathHelper::normalize($path))->toBe($expected);
})->with([
    'trailing slash' => ['/pricing/', '/pricing'],
    'case is kept' => ['/Blog/Hello', '/Blog/Hello'],
    'null' => [null, null],
    'file extension' => ['/report.pdf', null],
]);
