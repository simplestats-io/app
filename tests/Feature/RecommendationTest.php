<?php

use App\Models\Team;
use App\Models\User;
use App\Notifications\WelcomeMailNotification;
use App\Services\RecommendationService;
use Illuminate\Support\Facades\DB;
use Laravel\Jetstream\Jetstream;

beforeEach(function (): void {
    $this->skipUnlessSaas();

    $this->recommender = User::factory()->withPersonalTeam()->create();
    $this->recommenderTeam = $this->recommender->currentTeam;
    $this->code = resolve(RecommendationService::class)->codeFor($this->recommenderTeam);
});

function registerThroughRecommendation(object $test, ?string $code, string $email = 'new@example.com'): Team
{
    auth()->forgetGuards();
    $test->flushSession();

    $request = $code === null ? $test : $test->withSession([RecommendationService::SESSION_KEY => $code]);
    $request->post('/register', [
        'name' => 'New User',
        'email' => $email,
        'password' => 'password',
        'password_confirmation' => 'password',
        'terms' => Jetstream::hasTermsAndPrivacyPolicyFeature(),
    ]);

    return User::where('email', $email)->sole()->personalTeam();
}

function recordTransaction(User $user, string $total, string $status = 'completed'): void
{
    DB::table('transactions')->insert([
        'billable_id' => $user->id,
        'billable_type' => $user->getMorphClass(),
        'paddle_id' => 'txn_'.uniqid(),
        'status' => $status,
        'total' => $total,
        'tax' => '0',
        'currency' => 'USD',
        'billed_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

it('keeps the same code for a team', function (): void {
    expect(resolve(RecommendationService::class)->codeFor($this->recommenderTeam->fresh()))->toBe($this->code)
        ->and($this->code)->toMatch('/^[a-z0-9]{8}$/');
});

it('keeps a valid code in the session and lands on the home page with recommendation UTMs', function (): void {
    $this->get(route('recommendations.show', $this->code))
        ->assertRedirect('/?utm_source=recommendation&utm_campaign='.$this->code)
        ->assertSessionHas(RecommendationService::SESSION_KEY, $this->code)
        ->assertCookieMissing('recommendation');
});

it('keeps no code for unknown codes or signed-in users', function (): void {
    $this->get(route('recommendations.show', 'zzzzzzzz'))->assertSessionMissing(RecommendationService::SESSION_KEY);

    $this->actingAs(User::factory()->withPersonalTeam()->create())
        ->get(route('recommendations.show', $this->code))
        ->assertSessionMissing(RecommendationService::SESSION_KEY);
});

it('attributes a registration with the code in the session to the recommending team', function (): void {
    $team = registerThroughRecommendation($this, $this->code);

    expect($team->recommendedBy?->is($this->recommenderTeam))->toBeTrue();
});

it('does not attribute registrations without or with an unknown code', function (?string $code): void {
    expect(registerThroughRecommendation($this, $code)->recommended_by_team_id)->toBeNull();
})->with([
    'no code' => [null],
    'unknown code' => ['zzzzzzzz'],
]);

it('counts only recommended teams whose owner paid an amount', function (): void {
    $free = registerThroughRecommendation($this, $this->code, 'free@example.com');
    $discounted = registerThroughRecommendation($this, $this->code, 'discounted@example.com');
    $paying = registerThroughRecommendation($this, $this->code, 'paying@example.com');
    recordTransaction($discounted->owner, '0');
    recordTransaction($paying->owner, '0');
    recordTransaction($paying->owner, '900');
    $paying->touch('recommendation_rewarded_at');
    // Not a recommendation: paying elsewhere must not count.
    recordTransaction($this->recommender, '900');

    expect(resolve(RecommendationService::class)->stats($this->recommenderTeam))
        ->toBe(['signed_up' => 3, 'paying' => 1, 'rewarded' => 1])
        ->and($free->recommended_by_team_id)->not->toBeNull();
});

it('shows the link of the personal team, whichever team is selected', function (): void {
    $this->actingAs($this->recommender)
        ->get(route('recommendations.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Recommendations/Index')
            ->where('link', route('recommendations.show', $this->code))
            ->where('stats.signed_up', 0));

    $member = User::factory()->withPersonalTeam()->create();
    $this->recommenderTeam->users()->attach($member, ['role' => 'editor']);
    $member->switchTeam($this->recommenderTeam);

    $this->actingAs($member)
        ->get(route('recommendations.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('link', route('recommendations.show', $member->personalTeam()->fresh()->recommendation_code)));
});

it('asks owners of active teams to invite others until they hide the hint', function (): void {
    $this->recommenderTeam->forceFill(['created_at' => now()->subDays(20), 'events_count_overall' => 100])->save();
    $recommendations = resolve(RecommendationService::class);

    expect($recommendations->dashboardHint($this->recommender->fresh()))->toBe(['type' => 'invite']);

    $this->actingAs($this->recommender)->post(route('recommendations.hide-hint'), ['type' => 'invite'])->assertRedirect();

    expect($recommendations->dashboardHint($this->recommender->fresh()))->toBeNull();
});

it('shows recommended owners on the free plan the discount code', function (): void {
    config(['app.recommendation.discount_code' => 'FRIEND', 'app.plan_auto_max_users' => []]);
    $team = registerThroughRecommendation($this, $this->code);
    // Outside production every user gets the top plan.
    app()->instance('env', 'production');

    expect(resolve(RecommendationService::class)->dashboardHint($team->owner->fresh()))->toBe(['type' => 'welcome', 'code' => 'FRIEND']);

    // Back on the free plan after paying, the first month is used up.
    recordTransaction($team->owner, '900');

    expect(resolve(RecommendationService::class)->dashboardHint($team->owner->fresh())['type'] ?? null)->not->toBe('welcome');
});

it('puts the discount code into the welcome mail of recommended users who never paid', function (): void {
    config(['app.recommendation.discount_code' => 'FRIEND', 'app.plan_auto_max_users' => []]);
    $recommended = registerThroughRecommendation($this, $this->code)->owner;
    $other = registerThroughRecommendation($this, null, 'other@example.com')->owner;
    app()->instance('env', 'production');

    $render = fn (User $user): string => (string) (new WelcomeMailNotification($user->fresh()))->toMail($user)->render();

    expect($render($recommended))->toContain('FRIEND')
        ->and($render($other))->not->toContain('FRIEND');

    // Verifying a changed email resends the welcome mail, possibly to a paying customer.
    recordTransaction($recommended, '900');

    expect($render($recommended))->not->toContain('FRIEND');
});

it('rejects unknown hint types', function (): void {
    $this->actingAs($this->recommender)->post(route('recommendations.hide-hint'), ['type' => 'other'])->assertSessionHasErrors('type');
});

it('shows no hint to young teams or to members of another team', function (): void {
    expect(resolve(RecommendationService::class)->dashboardHint($this->recommender->fresh()))->toBeNull();

    $this->recommenderTeam->forceFill(['created_at' => now()->subDays(20), 'events_count_overall' => 100])->save();
    $member = User::factory()->withPersonalTeam()->create();
    $this->recommenderTeam->users()->attach($member, ['role' => 'editor']);
    $member->switchTeam($this->recommenderTeam);

    expect(resolve(RecommendationService::class)->dashboardHint($member->fresh()))->toBeNull();
});
