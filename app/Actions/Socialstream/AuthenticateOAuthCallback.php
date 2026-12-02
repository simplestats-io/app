<?php

namespace App\Actions\Socialstream;

use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use JoelButcher\Socialstream\Actions\AuthenticateOAuthCallback as BaseAction;
use JoelButcher\Socialstream\Contracts\SocialstreamResponse;
use JoelButcher\Socialstream\Features;
use JoelButcher\Socialstream\Socialstream;
use Laravel\Passport\Passport;
use Laravel\Socialite\Contracts\User as ProviderUser;

class AuthenticateOAuthCallback extends BaseAction
{
    public function authenticate(string $provider, ProviderUser $providerAccount): SocialstreamResponse|RedirectResponse
    {
        if (Features::authenticatesExistingUnlinkedUsers()
            && ! auth()->check()
            && ! Socialstream::findConnectedAccountForProviderAndId($provider, $providerAccount->getId())) {
            $user = User::where('email', $providerAccount->getEmail())->first();

            if ($user && ! $user->hasVerifiedEmail()) {
                $this->claimUnverifiedAccount($user);
            }
        }

        return parent::authenticate($provider, $providerAccount);
    }

    /**
     * Anyone can register with someone else's address and never confirm it. When the real owner
     * later signs in with a provider that vouches for the address, the vendor links that account,
     * so nothing the registrant set up may keep working. Provider links and OAuth grants need no
     * verified email, and a refresh token would turn into full access once the email is verified.
     */
    protected function claimUnverifiedAccount(User $user): void
    {
        DB::transaction(function () use ($user): void {
            $user->connectedAccounts()->delete();
            $user->passkeys()->delete();
            Passport::refreshToken()->newQuery()
                ->whereIn('access_token_id', $user->tokens()->select('id'))
                ->delete();
            $user->tokens()->delete();

            if (config('session.driver') === 'database') {
                DB::connection(config('session.connection'))
                    ->table(config('session.table', 'sessions'))
                    ->where('user_id', $user->getAuthIdentifier())
                    ->delete();
            }

            $user->forceFill([
                'password' => Hash::make(Str::random(64)),
                'remember_token' => Str::random(60),
                'two_factor_secret' => null,
                'two_factor_recovery_codes' => null,
            ])->save();
        });

        if ($user->markEmailAsVerified()) {
            event(new Verified($user));
        }
    }
}
