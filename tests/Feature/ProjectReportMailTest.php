<?php

use App\Enums\UserNotificationFrequency;
use Illuminate\Mail\Markdown;

function renderProjectReport(array $tracking, string $type, string $name, string $projectName = 'Demo', ?string $projectDomain = 'demo.example'): string
{
    $stats = ['name' => $name, 'visitors' => 10, 'reg' => 2, 'cr' => 20, 'dau' => 1, 'net' => 1000];

    return (string) resolve(Markdown::class)->render('emails.project-report', [
        'frequency' => UserNotificationFrequency::WEEKLY,
        'timeRange' => 'Nov 23rd - Nov 29th',
        'projectName' => $projectName,
        'projectDomain' => $projectDomain,
        'trackingSettings' => $tracking,
        'currency' => 'EUR',
        'statsAll' => ['pd_visitor' => 10, 'pd_reg' => 2, 'pd_cr' => 20, 'pd_dau' => 1, 'pd_net' => 1000],
        'statsAllPrev' => [],
        'statsGroups' => collect([['type' => $type, 'title' => 'Group', 'stats' => [$stats]]]),
        'statsGroupsPrev' => collect(),
    ]);
}

test('the breakdown name gets more room the fewer metric columns the report shows', function (): void {
    $name = 'spring_sale_2026_newsletter_variant_b';

    expect(renderProjectReport(['visitors' => true], 'track_campaign', $name))->toContain($name)
        ->and(renderProjectReport(['visitors' => true, 'users' => true, 'payments' => true], 'track_campaign', $name))
        ->toContain('spring_sale_2026_new...');
});

test('pages are shortened at their start, other dimensions at their end', function (): void {
    $path = '/blog/how-to-track-laravel-registrations-server-side';
    $tracking = ['visitors' => true, 'users' => true, 'payments' => true];

    expect(renderProjectReport($tracking, 'page_entry', $path))->toContain('...trations-server-side')
        ->and(renderProjectReport($tracking, 'track_referer', $path))->toContain('/blog/how-to-track-l...');
});

test('a pipe in a breakdown name stays in its cell instead of splitting the row', function (): void {
    expect(renderProjectReport(['visitors' => true], 'track_campaign', 'a|b'))->toContain('>a|b</span></td>');
});

test('the report shows the favicon and the domain next to the project name', function (): void {
    expect(renderProjectReport(['visitors' => true], 'track_campaign', 'a'))
        ->toContain('url=http://demo.example&amp;size=32')
        ->toContain('>Demo</b>')
        ->toContain('>demo.example</a>');
});

test('a project named like its domain shows the domain once', function (): void {
    expect(renderProjectReport(['visitors' => true], 'track_campaign', 'a', 'Demo.example'))
        ->toContain('url=http://demo.example&amp;size=32')
        ->toContain('>Demo.example</b>')
        ->not->toContain('>demo.example</a>');
});

test('a project without a domain shows only its name', function (): void {
    expect(renderProjectReport(['visitors' => true], 'track_campaign', 'a', 'Demo', null))
        ->toContain('>Demo</b>')
        ->not->toContain('faviconV2');
});
