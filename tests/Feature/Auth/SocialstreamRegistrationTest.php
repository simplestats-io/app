<?php

namespace Tests\Feature;

use App\Models\User as UserModel;
use GuzzleHttp\Exception\ClientException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Illuminate\Support\Facades\Session;
use JoelButcher\Socialstream\Providers;
use Laravel\Fortify\Features as FortifyFeatures;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User;
use Mockery;
use SimpleStatsIo\LaravelClient\SimplestatsClient as SimplestatsClientClass;

use function Pest\Laravel\get;

test('users get redirected correctly', function (string $provider): void {
    if (! Providers::enabled($provider)) {
        $this->markTestSkipped("Registration support with the $provider provider is not enabled.");
    }

    config()->set("services.$provider", [
        'client_id' => 'client-id',
        'client_secret' => 'client-secret',
        'redirect' => "http://localhost/oauth/$provider/callback",
    ]);

    $response = get("/oauth/$provider");
    $response->assertRedirectContains($provider);
})->with([
    [Providers::bitbucket()],
    [Providers::facebook()],
    [Providers::github()],
    [Providers::gitlab()],
    [Providers::google()],
    [Providers::linkedin()],
    [Providers::linkedinOpenId()],
    [Providers::slack()],
    [Providers::twitterOAuth1()],
    [Providers::twitterOAuth2()],
]);

test('registering via socialite tracks the registration without double counting the login', function (): void {
    if (! FortifyFeatures::enabled(FortifyFeatures::registration())) {
        $this->markTestSkipped('Registration support is not enabled.');
    }

    $socialiteProvider = Providers::google();

    if (! Providers::enabled($socialiteProvider)) {
        $this->markTestSkipped("Registration support with the $socialiteProvider provider is not enabled.");
    }

    // SSO users are created already-verified, which lets the package's UserObserver track the
    // registration automatically. Since the user is not signed in yet when the condition is met,
    // the observer must NOT add a login (the subsequent Login event records it) so #250 stays fixed.
    $this->partialMock(SimplestatsClientClass::class)
        ->shouldReceive('trackUser')
        ->once()
        ->withArgs(fn ($user, $addLogin = null): bool => $user->email === 'janedoe@example.com' && $addLogin === false);

    $user = (new User)
        ->map([
            'id' => 'abcdefgh',
            'nickname' => 'Jane',
            'name' => 'Jane Doe',
            'email' => 'janedoe@example.com',
            'avatar' => null,
            'avatar_original' => null,
        ])
        ->setToken('user-token')
        ->setRefreshToken('refresh-token')
        ->setExpiresIn(3600);

    $provider = Mockery::mock('Laravel\\Socialite\\Two\\'.$socialiteProvider.'Provider');
    $provider->shouldReceive('user')->once()->andReturn($user);

    Socialite::shouldReceive('driver')->once()->with($socialiteProvider)->andReturn($provider);

    Session::put('socialstream.previous_url', route('register'));

    get("/oauth/$socialiteProvider/callback");

    $this->assertAuthenticated();
});

test('users can register using socialite providers', function (string $socialiteProvider): void {
    if (! FortifyFeatures::enabled(FortifyFeatures::registration())) {
        $this->markTestSkipped('Registration support is not enabled.');
    }

    if (! Providers::enabled($socialiteProvider)) {
        $this->markTestSkipped("Registration support with the $socialiteProvider provider is not enabled.");
    }

    $user = (new User)
        ->map([
            'id' => 'abcdefgh',
            'nickname' => 'Jane',
            'name' => 'Jane Doe',
            'email' => 'janedoe@example.com',
            'avatar' => null,
            'avatar_original' => null,
        ])
        ->setToken('user-token')
        ->setRefreshToken('refresh-token')
        ->setExpiresIn(3600);

    $provider = Mockery::mock('Laravel\\Socialite\\Two\\'.$socialiteProvider.'Provider');
    $provider->shouldReceive('user')->once()->andReturn($user);

    Socialite::shouldReceive('driver')->once()->with($socialiteProvider)->andReturn($provider);

    Session::put('socialstream.previous_url', route('register'));

    $response = get("/oauth/$socialiteProvider/callback");

    $this->assertAuthenticated();
    $response->assertRedirect(route('dashboard', absolute: false));
})->with([
    [Providers::bitbucket()],
    [Providers::facebook()],
    [Providers::github()],
    [Providers::gitlab()],
    [Providers::google()],
    [Providers::linkedin()],
    [Providers::linkedinOpenId()],
    [Providers::slack()],
    [Providers::twitterOAuth1()],
    [Providers::twitterOAuth2()],
]);

test('existing users can log in using a connected socialite provider', function (): void {
    $socialiteProvider = Providers::github();

    if (! Providers::enabled($socialiteProvider)) {
        $this->markTestSkipped("Login support with the $socialiteProvider provider is not enabled.");
    }

    $existingUser = UserModel::factory()->withPersonalTeam()->create(['email' => 'janedoe@example.com']);
    $existingUser->connectedAccounts()->create([
        'provider' => $socialiteProvider,
        'provider_id' => 'abcdefgh',
        'email' => 'janedoe@example.com',
        'token' => 'user-token',
    ]);

    $user = (new User)
        ->map([
            'id' => 'abcdefgh',
            'nickname' => 'Jane',
            'name' => 'Jane Doe',
            'email' => 'janedoe@example.com',
            'avatar' => null,
            'avatar_original' => null,
        ])
        ->setToken('user-token')
        ->setRefreshToken('refresh-token')
        ->setExpiresIn(3600);

    $provider = Mockery::mock('Laravel\\Socialite\\Two\\'.$socialiteProvider.'Provider');
    $provider->shouldReceive('user')->once()->andReturn($user);

    Socialite::shouldReceive('driver')->once()->with($socialiteProvider)->andReturn($provider);

    Session::put('socialstream.previous_url', route('login'));

    $response = get("/oauth/$socialiteProvider/callback");

    $this->assertAuthenticatedAs($existingUser);
    $response->assertRedirect(route('dashboard', absolute: false));
});

test('a login the provider rejects shows the expired message instead of an error page', function (): void {
    $socialiteProvider = Providers::github();

    if (! Providers::enabled($socialiteProvider)) {
        $this->markTestSkipped("Login support with the $socialiteProvider provider is not enabled.");
    }

    $provider = Mockery::mock('Laravel\\Socialite\\Two\\'.$socialiteProvider.'Provider');
    $provider->shouldReceive('user')->once()->andThrow(new ClientException(
        'Bad credentials',
        new Request('GET', 'https://api.github.com/user'),
        new Response(401),
    ));

    Socialite::shouldReceive('driver')->once()->with($socialiteProvider)->andReturn($provider);

    Session::put('socialstream.previous_url', route('login'));

    $response = $this->from(route('login'))->get("/oauth/$socialiteProvider/callback");

    $this->assertGuest();
    $response->assertRedirect(route('login'))->assertSessionHasErrors('socialite');
});

test('unknown providers return 404', function (string $uri): void {
    get($uri)->assertNotFound();
})->with([
    'redirect' => '/oauth/authorize',
    'callback' => '/oauth/authorize/callback',
]);
