<?php

namespace App\Actions\Socialstream;

use GuzzleHttp\Exception\ClientException;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\ServerException;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use JoelButcher\Socialstream\Contracts\ResolvesSocialiteUsers;
use JoelButcher\Socialstream\Providers;
use JoelButcher\Socialstream\Socialstream;
use Laravel\Socialite\Contracts\User;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;

class ResolveSocialiteUser implements ResolvesSocialiteUsers
{
    /**
     * Resolve the user for a given provider.
     */
    public function resolve(string $provider): User
    {
        try {
            $user = Socialite::driver($provider)->user();
        } catch (InvalidStateException) {
            throw ValidationException::withMessages([
                'socialstream' => __('Authentication session expired. Please try again.'),
            ]);
        } catch (ClientException $exception) {
            // The provider rejects a reused or expired code (e.g. a reloaded callback page).
            // Still reported: a wrong client secret fails the same way for every login.
            report($exception);

            throw ValidationException::withMessages([
                'socialstream' => __('Authentication session expired. Please try again.'),
            ]);
        } catch (ConnectException|ServerException) {
            throw ValidationException::withMessages([
                'socialstream' => __(':provider is not reachable right now. Please try again in a moment.', ['provider' => Providers::name($provider)]),
            ]);
        }

        $email = $user->getEmail();

        if ($email === null && Socialstream::generatesMissingEmails()) {
            $email = "{$user->id}@{$provider}".config('app.domain');
        }

        if ($email !== null) {
            $user->email = Str::lower($email);
        }

        return $user;
    }
}
