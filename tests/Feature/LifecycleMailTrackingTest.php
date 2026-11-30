<?php

use App\Enums\LifecycleMailGoal;
use App\Filament\Pages\LifecycleMails;
use App\Models\LifecycleMail;
use App\Models\Project;
use App\Models\StatsVisitor;
use App\Models\User;
use App\Notifications\Lifecycle\InstallationReminderNotification;
use App\Notifications\Lifecycle\SetupReminderNotification;
use App\Services\LifecycleMailService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;

const BROWSER_USER_AGENT = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36';

beforeEach(function (): void {
    $this->owner = User::factory()->withPersonalTeam()->create();
    $this->team = $this->owner->currentTeam;
    $this->record = $this->team->lifecycleMails()->create(['mail' => SetupReminderNotification::key(), 'sent_at' => now()->subHour()]);
});

function lifecycleMailStats(): Collection
{
    return collect(resolve(LifecycleMailService::class)->stats())->keyBy('key');
}

function lifecycleClickUrl(LifecycleMail $record, string $url): string
{
    return URL::signedRoute('lifecycle-mails.click', ['lifecycleMail' => $record, 'url' => $url]);
}

it('routes the action button of a sent mail through the click tracker', function (): void {
    $mail = (new SetupReminderNotification($this->owner, $this->team, $this->record))->toMail($this->owner);

    expect($mail->actionUrl)->toContain("/lifecycle-mails/{$this->record->uuid}/click")
        ->and((string) $mail->viewData['footnote'])->toContain('mail='.$this->record->uuid);
});

it('records the first click and redirects to the target', function (): void {
    $url = lifecycleClickUrl($this->record, route('dashboard'));

    $this->withHeader('User-Agent', BROWSER_USER_AGENT)->get($url)->assertRedirect(route('dashboard'));
    $clickedAt = $this->record->fresh()->clicked_at;

    $this->travel(1)->hour();
    $this->withHeader('User-Agent', BROWSER_USER_AGENT)->get($url)->assertRedirect(route('dashboard'));

    expect($clickedAt)->not->toBeNull()
        ->and($this->record->fresh()->clicked_at->equalTo($clickedAt))->toBeTrue();
});

it('counts the click of a signed-in user whose current team is another one', function (): void {
    $this->actingAs(User::factory()->withPersonalTeam()->create());

    $this->withHeader('User-Agent', BROWSER_USER_AGENT)->get(lifecycleClickUrl($this->record, route('dashboard')))->assertRedirect();

    expect($this->record->fresh())
        ->clicked_at->not->toBeNull()
        ->team_id->toBe($this->team->id);
});

it('does not count link scanners', function (string $userAgent, int $minutesAfterSending): void {
    $this->record->update(['sent_at' => now()->subMinutes($minutesAfterSending)]);

    $this->withHeader('User-Agent', $userAgent)->get(lifecycleClickUrl($this->record, route('dashboard')))->assertRedirect();

    expect($this->record->fresh()->clicked_at)->toBeNull();
})->with([
    'bot user agent' => ['curl/8.4.0', 60],
    'browser right after sending' => [BROWSER_USER_AGENT, 1],
]);

it('rejects click links with a changed target', function (): void {
    $url = lifecycleClickUrl($this->record, route('dashboard'));

    $this->get(str_replace(urlencode(route('dashboard')), urlencode('https://evil.example'), $url))->assertForbidden();

    expect($this->record->fresh()->clicked_at)->toBeNull();
});

it('attributes an unsubscribe to the mail it came from', function (): void {
    $url = URL::signedRoute('lifecycle-mails.opt-out.create', ['user' => $this->owner, 'mail' => $this->record->uuid]);

    $this->post($url)->assertRedirect($url);

    expect($this->record->fresh()->unsubscribed_at)->not->toBeNull()
        ->and($this->owner->fresh()->lifecycle_mails_opted_out_at)->not->toBeNull();
});

it('reports sent, clicked, converted and unsubscribed mails per mail', function (): void {
    $this->record->forceFill(['sent_at' => now()->subDays(5), 'clicked_at' => now()->subDays(4)])->save();
    $this->owner->forceFill(['last_login_at' => now()->subDays(3)])->save();

    $otherOwner = User::factory()->withPersonalTeam()->create(['last_login_at' => now()->subDays(10)]);
    $otherOwner->currentTeam->lifecycleMails()->create(['mail' => SetupReminderNotification::key(), 'sent_at' => now()->subDays(5)]);

    $stats = lifecycleMailStats();

    expect($stats['setup_reminder'])->toBe([
        'key' => 'setup_reminder',
        'goal' => LifecycleMailGoal::LOGIN->title(),
        'sent' => 2,
        'clicked' => 1,
        'converted' => 1,
        'unsubscribed' => 0,
    ])->and($stats['win_back']['sent'])->toBe(0);
});

it('converts data mails only when data arrived within two weeks after the mail', function (int $daysAfterMail, int $converted): void {
    $this->team->update(['timezone' => 'UTC']);
    $project = Project::factory()->create(['team_id' => $this->team->id]);
    $this->team->lifecycleMails()->create(['mail' => InstallationReminderNotification::key(), 'sent_at' => now()->subDays(30)]);

    auth()->setUser($this->owner);
    StatsVisitor::factory()->create(['team_id' => $this->team->id, 'project_id' => $project->id, 'time' => now()->subDays(30 - $daysAfterMail)]);
    auth()->forgetGuards();

    $stats = lifecycleMailStats();

    expect($stats['installation_reminder']['converted'])->toBe($converted);
})->with([
    'two days after' => [2, 1],
    'three weeks after' => [21, 0],
]);

it('converts the win-back mail when the owner subscribed after it', function (): void {
    $this->team->lifecycleMails()->create(['mail' => 'win_back', 'sent_at' => now()->subDays(5)]);
    DB::table('subscriptions')->insert([
        'billable_id' => $this->owner->id,
        'billable_type' => $this->owner->getMorphClass(),
        'type' => 'default',
        'paddle_id' => 'sub_test',
        'status' => 'active',
        'created_at' => now()->subDays(2),
        'updated_at' => now()->subDays(2),
    ]);

    $stats = lifecycleMailStats();

    expect($stats['win_back']['converted'])->toBe(1);
});

it('shows the stats on the admin page', function (): void {
    $this->skipUnlessSaas();
    $this->actingAs(User::factory()->create(['is_admin' => true]));

    Livewire::test(LifecycleMails::class)
        ->assertOk()
        ->assertSee('setup_reminder')
        ->assertSee('0 (0.0%)');
});
