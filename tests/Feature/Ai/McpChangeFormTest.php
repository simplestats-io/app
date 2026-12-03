<?php

use App\Enums\McpScope;
use App\Models\AdSpend;
use App\Models\Campaign;
use App\Models\Project;
use App\Models\User;
use Illuminate\Testing\TestResponse;
use Laravel\Passport\Passport;

beforeEach(function (): void {
    $this->owner = User::factory()->withPersonalTeam()->create();
    $this->team = $this->owner->currentTeam;
    $this->team->update(['currency' => 'EUR', 'timezone' => 'Europe/Berlin']);

    $this->shop = Project::factory()->create(['team_id' => $this->team->id, 'name' => 'Shop', 'domain' => 'shop.example.com']);
    $this->blog = Project::factory()->create(['team_id' => $this->team->id, 'name' => 'Blog', 'domain' => 'blog.example.com']);

    $this->foreignProject = Project::factory()->create([
        'team_id' => User::factory()->withPersonalTeam()->create()->currentTeam->id,
        'name' => 'Foreign Shop',
    ]);
});

function changeFormCall(string $method, array $params, ?User $user = null, array $scopes = [McpScope::READ->value, McpScope::WRITE->value]): TestResponse
{
    Passport::actingAs($user ?? test()->owner, $scopes);

    return test()->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => $params], [
        'Accept' => 'application/json, text/event-stream',
    ])->assertOk();
}

function openChangeForm(string $tool, array $arguments = [], ?User $user = null): TestResponse
{
    return changeFormCall('tools/call', ['name' => 'open-change-form', 'arguments' => ['tool' => $tool, 'arguments' => $arguments]], $user);
}

function submitChangeForm(string $formId, array $values, ?User $user = null): TestResponse
{
    return changeFormCall('tools/call', ['name' => 'submit-change-form', 'arguments' => ['form_id' => $formId, 'values' => $values]], $user);
}

/**
 * @return array<string, array<string, mixed>>
 */
function changeFormFields(TestResponse $response): array
{
    return collect($response->json('result.structuredContent.fields'))->keyBy('key')->all();
}

it('links the form tool to the app resource and hides the submit tool from the model', function (): void {
    $tools = collect(changeFormCall('tools/list', [])->json('result.tools'))->keyBy('name');

    expect($tools['open-change-form']['_meta']['ui']['resourceUri'])->toBe('ui://resources/change-form-app')
        ->and($tools['submit-change-form']['_meta']['ui']['visibility'])->toBe(['app']);

    changeFormCall('resources/read', ['uri' => 'ui://resources/change-form-app'])
        ->assertJsonPath('result.contents.0.mimeType', 'text/html;profile=mcp-app')
        ->assertSee('submit-change-form');
});

it('offers only the accessible projects and prefills the given arguments', function (): void {
    $fields = changeFormFields(openChangeForm('create-campaign', ['name' => 'Black Week']));

    expect($fields['name'])->toMatchArray(['type' => 'text', 'value' => 'Black Week', 'required' => true])
        ->and($fields['project_id']['type'])->toBe('choice')
        ->and(collect($fields['project_id']['options'])->pluck('label')->all())->toBe(['All projects', 'Blog', 'Shop'])
        ->and($fields['utm_campaigns']['type'])->toBe('list');
});

it('creates the campaign from the submitted form exactly once', function (): void {
    $formId = openChangeForm('create-campaign', ['name' => 'Black Week'])->json('result.structuredContent.form_id');

    submitChangeForm($formId, ['name' => 'Black Week 2026', 'project_id' => (string) $this->shop->id, 'utm_campaigns' => "bw-2026\nbw-mail"])
        ->assertJsonPath('result.isError', false)
        ->assertJsonPath('result.structuredContent.campaign.name', 'Black Week 2026')
        ->assertJsonPath('result.structuredContent.campaign.utm_campaigns', ['bw-2026', 'bw-mail']);

    expect(Campaign::query()->where('name', 'Black Week 2026')->sole()->project_id)->toBe($this->shop->id);

    submitChangeForm($formId, ['name' => 'Black Week 2026'])
        ->assertJsonPath('result.isError', true)
        ->assertSee('already submitted');
});

it('shows the stored values of an update and sends only what changed', function (): void {
    $response = openChangeForm('update-project', ['project_id' => $this->shop->id]);
    $fields = changeFormFields($response);

    expect($fields['project_id'])->toMatchArray(['type' => 'fixed', 'display' => 'Shop'])
        ->and($fields['domain']['value'])->toBe('shop.example.com')
        ->and($fields['usages']['type'])->toBe('multi');

    submitChangeForm($response->json('result.structuredContent.form_id'), [
        'name' => 'Webshop',
        'domain' => 'shop.example.com',
        'usages' => $fields['usages']['value'],
        'flags' => $fields['flags']['value'],
    ])->assertJsonPath('result.isError', false);

    expect($this->shop->fresh())->name->toBe('Webshop')->domain->toBe('shop.example.com');
});

it('clears a stored value the person emptied', function (): void {
    $campaign = Campaign::factory()->create(['project_id' => $this->shop->id, 'name' => 'Spring']);
    $adSpend = AdSpend::factory()->create(['campaign_id' => $campaign->id, 'name' => 'Reddit', 'amount' => 5000, 'starts_on' => '2026-03-01', 'ends_on' => '2026-03-10']);

    $response = openChangeForm('update-ad-spend', ['ad_spend_id' => $adSpend->uuid]);

    expect(changeFormFields($response)['amount']['value'])->toEqual(50);

    submitChangeForm($response->json('result.structuredContent.form_id'), ['name' => '', 'amount' => '60,5', 'starts_on' => '2026-03-01', 'ends_on' => '2026-03-10'])
        ->assertJsonPath('result.isError', false);

    expect($adSpend->fresh())->name->toBeNull()->amount->toBe(6050);
});

it('lets the person correct a form the tool refused', function (): void {
    $formId = openChangeForm('create-project')->json('result.structuredContent.form_id');

    submitChangeForm($formId, ['name' => 'Landing', 'domain' => 'landing.example.com', 'usages' => []])
        ->assertJsonPath('result.isError', true);

    submitChangeForm($formId, ['name' => 'Landing', 'domain' => 'landing.example.com', 'usages' => ['visitors']])
        ->assertJsonPath('result.isError', false)
        ->assertJsonPath('result.structuredContent.project.name', 'Landing');
});

it('refuses ids of another team', function (): void {
    openChangeForm('update-project', ['project_id' => $this->foreignProject->id])
        ->assertJsonPath('result.isError', true);

    expect(changeFormFields(openChangeForm('invite-team-member'))['project_ids']['options'])
        ->not->toContain(['value' => $this->foreignProject->id, 'label' => 'Foreign Shop']);
});

it('binds a form to the user who opened it', function (): void {
    $formId = openChangeForm('update-team-settings')->json('result.structuredContent.form_id');
    $admin = User::factory()->create();
    $this->team->users()->attach($admin, ['role' => 'admin']);
    $admin->switchTeam($this->team);

    submitChangeForm($formId, ['name' => 'Hijacked'], $admin->fresh())
        ->assertJsonPath('result.isError', true)
        ->assertSee('expired');

    expect($this->team->fresh()->name)->not->toBe('Hijacked');
});

it('refuses viewers and tools that are not writing tools', function (): void {
    $viewer = User::factory()->create();
    $this->team->users()->attach($viewer, ['role' => 'viewer']);
    $viewer->switchTeam($this->team);

    openChangeForm('create-campaign', user: $viewer->fresh())
        ->assertJsonPath('result.isError', true);

    openChangeForm('get-team')->assertJsonPath('result.isError', true);
});

it('hides the form tools from read-only connections', function (): void {
    $tools = collect(changeFormCall('tools/list', [], scopes: [McpScope::READ->value])->json('result.tools'))->pluck('name');

    expect($tools)->not->toContain('open-change-form', 'submit-change-form');
});

it('clears a stored value even when the model proposed another one', function (): void {
    $campaign = Campaign::factory()->create(['project_id' => $this->shop->id, 'name' => 'Spring']);
    $adSpend = AdSpend::factory()->create(['campaign_id' => $campaign->id, 'utm_source' => 'google', 'starts_on' => '2026-03-01', 'ends_on' => '2026-03-10']);

    $formId = openChangeForm('update-ad-spend', ['ad_spend_id' => $adSpend->uuid, 'utm_source' => 'fb'])->json('result.structuredContent.form_id');

    submitChangeForm($formId, ['utm_source' => ''])->assertJsonPath('result.isError', false);

    expect($adSpend->fresh()->utm_source)->toBeNull();
});

it('runs the tool only with the submitted entries, never with the proposed ones', function (): void {
    $formId = openChangeForm('invite-team-member', ['email' => 'someone@example.com', 'role' => 'editor'])->json('result.structuredContent.form_id');

    submitChangeForm($formId, [])->assertJsonPath('result.isError', true);

    expect($this->team->teamInvitations()->count())->toBe(0);
});
