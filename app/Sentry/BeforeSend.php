<?php

namespace App\Sentry;

use Filament\Notifications\Collection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Sentry\Event;
use Sentry\EventHint;
use Throwable;
use TypeError;

class BeforeSend
{
    /**
     * Client IP headers the SDK does not filter itself when `send_default_pii` is off.
     */
    private const array CLIENT_IP_HEADERS = [
        'cf-connecting-ip',
        'cf-connecting-ipv6',
        'cf-pseudo-ipv4',
        'true-client-ip',
        'x-client-ip',
        'forwarded',
        'remote-addr',
    ];

    /**
     * Filter Sentry events before they are sent.
     *
     * Must be referenced as an array callable in config/sentry.php (not a closure)
     * so the config stays serializable for `php artisan config:cache`.
     */
    public static function handle(Event $event, ?EventHint $hint): ?Event
    {
        $exception = $hint?->exception;

        // Malformed/tampered Livewire payloads against the Filament notifications component send
        // the hydrated collection items as ints instead of arrays, which makes Filament's
        // Notifications\Collection::fromLivewire() throw a TypeError. This is the same class of
        // probing as CannotUpdateLockedPropertyException (handled, no users affected), so we drop
        // it rather than report it. The validation gap is in Filament vendor code we don't control.
        if ($exception instanceof TypeError
            && str_contains($exception->getMessage(), Collection::class)) {
            return null;
        }

        self::removeQueryValues($event, $exception);
        self::removeStackFrameArguments($event);

        return self::withoutPersonalRequestData($event);
    }

    public static function handleTransaction(Event $event): Event
    {
        return self::withoutPersonalRequestData($event);
    }

    /**
     * Laravel writes the bound values into the message, regardless of the `sql_bindings` options,
     * and PostgreSQL quotes the offending value itself. Wrapping exceptions repeat both.
     */
    private static function removeQueryValues(Event $event, ?Throwable $exception): void
    {
        $replacements = [];

        for (; $exception instanceof Throwable; $exception = $exception->getPrevious()) {
            if (! $exception instanceof QueryException) {
                continue;
            }

            $driverMessage = (string) $exception->getPrevious()?->getMessage();
            $safeDriverMessage = self::withoutQuotedValues($driverMessage);

            $replacements[$driverMessage] = $safeDriverMessage;
            $replacements[$exception->getMessage()] = sprintf(
                '%s (Connection: %s, SQL: %s)',
                $safeDriverMessage,
                $exception->getConnectionName(),
                $exception->getSql(),
            );
        }

        unset($replacements['']);

        foreach ($event->getExceptions() as $exceptionBag) {
            $exceptionBag->setValue(strtr($exceptionBag->getValue(), $replacements));
        }
    }

    /**
     * Keeps the first line only (DETAIL and CONTEXT follow with row values) and drops the value
     * it may end with. Quoted identifiers such as constraint and column names stay readable.
     */
    private static function withoutQuotedValues(string $driverMessage): string
    {
        return (string) preg_replace('/(: |\bvalue )".*$/', '$1"[Filtered]"', Str::before($driverMessage, "\n"));
    }

    /**
     * PHP records call arguments unless `zend.exception_ignore_args` is on, which depends on the server.
     */
    private static function removeStackFrameArguments(Event $event): void
    {
        foreach ($event->getExceptions() as $exceptionBag) {
            foreach ($exceptionBag->getStacktrace()?->getFrames() ?? [] as $frame) {
                $frame->setVars([]);
            }
        }
    }

    private static function withoutPersonalRequestData(Event $event): Event
    {
        $request = $event->getRequest();

        unset($request['query_string']);

        if (isset($request['url'])) {
            $request['url'] = self::withoutUrlSecrets($request['url']);
        }

        foreach ($request['headers'] ?? [] as $name => $values) {
            $header = Str::lower((string) $name);

            if (in_array($header, self::CLIENT_IP_HEADERS, true)) {
                unset($request['headers'][$name]);
            } elseif ($header === 'referer') {
                $request['headers'][$name] = array_map(self::withoutUrlSecrets(...), Arr::wrap($values));
            }
        }

        $event->setRequest($request);

        $trace = $event->getContexts()['trace'] ?? [];

        if (isset($trace['data']['url'])) {
            $trace['data']['url'] = self::withoutUrlSecrets($trace['data']['url']);
            $event->setContext('trace', $trace);
        }

        return $event;
    }

    /**
     * Mirrored for browser events in resources/js/Helpers/SentryHelpers.js.
     */
    private static function withoutUrlSecrets(string $url): string
    {
        return (string) preg_replace(
            '~/(reset-password|share|email/verify/[^/]+)/[^/]+~',
            '/$1/[Filtered]',
            (string) preg_replace('/[?#].*$/s', '', $url),
        );
    }
}
