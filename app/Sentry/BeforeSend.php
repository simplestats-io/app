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

        self::removeQueryBindings($event, $exception);
        self::removeStackFrameArguments($event);

        return self::withoutClientIpHeaders($event);
    }

    public static function handleTransaction(Event $event): Event
    {
        return self::withoutClientIpHeaders($event);
    }

    /**
     * Laravel writes the bound values into the message, regardless of the `sql_bindings` options.
     */
    private static function removeQueryBindings(Event $event, ?Throwable $exception): void
    {
        for (; $exception instanceof Throwable; $exception = $exception->getPrevious()) {
            if (! $exception instanceof QueryException) {
                continue;
            }

            foreach ($event->getExceptions() as $exceptionBag) {
                if ($exceptionBag->getValue() === $exception->getMessage()) {
                    $exceptionBag->setValue(sprintf(
                        '%s (Connection: %s, SQL: %s)',
                        $exception->getPrevious()?->getMessage(),
                        $exception->getConnectionName(),
                        $exception->getSql(),
                    ));
                }
            }
        }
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

    private static function withoutClientIpHeaders(Event $event): Event
    {
        $request = $event->getRequest();

        if (isset($request['headers'])) {
            $request['headers'] = Arr::reject(
                $request['headers'],
                fn (mixed $values, int|string $name): bool => in_array(Str::lower((string) $name), self::CLIENT_IP_HEADERS, true),
            );

            $event->setRequest($request);
        }

        return $event;
    }
}
