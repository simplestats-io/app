<?php

use GuzzleHttp\Psr7\ServerRequest;
use Illuminate\Database\QueryException;
use Illuminate\View\ViewException;
use Sentry\ClientBuilder;
use Sentry\Event;
use Sentry\ExceptionDataBag;
use Sentry\Frame;
use Sentry\Integration\RequestIntegration;
use Sentry\Laravel\Http\LaravelRequestFetcher;
use Sentry\SentrySdk;
use Sentry\State\Hub;
use Sentry\Transport\Result;
use Sentry\Transport\ResultStatus;
use Sentry\Transport\TransportInterface;

beforeEach(function (): void {
    $this->originalHub = SentrySdk::getCurrentHub();

    $this->transport = new class implements TransportInterface
    {
        /** @var array<int, Event> */
        public array $events = [];

        public function send(Event $event): Result
        {
            $this->events[] = $event;

            return new Result(ResultStatus::success(), $event);
        }

        public function close(?int $timeout = null): Result
        {
            return new Result(ResultStatus::success());
        }
    };

    config(['sentry.dsn' => 'https://key@sentry.test/1']);

    $builder = resolve(ClientBuilder::class)->setTransport($this->transport);
    $builder->getOptions()->setDefaultIntegrations(false);
    $builder->getOptions()->setIntegrations([new RequestIntegration(new LaravelRequestFetcher)]);

    SentrySdk::setCurrentHub(new Hub($builder->getClient()));

    $body = json_encode(['ip' => '203.0.113.7', 'user_agent' => 'Visitor Browser']);

    app()->instance(LaravelRequestFetcher::CONTAINER_PSR7_INSTANCE_KEY, new ServerRequest('POST', 'https://app.test/api/v1/stats-visitor', [
        'Content-Type' => 'application/json',
        'Content-Length' => (string) strlen($body),
        'Accept' => 'application/json',
        'CF-Connecting-IP' => '203.0.113.7',
        'True-Client-IP' => '203.0.113.7',
        'Remote-Addr' => '203.0.113.7',
        'X-Forwarded-For' => '203.0.113.7',
    ], $body));
});

afterEach(function (): void {
    SentrySdk::setCurrentHub($this->originalHub);
});

test('sentry receives neither the request body nor the client ip', function (Closure $makeEvent): void {
    SentrySdk::getCurrentHub()->captureEvent($makeEvent());

    expect($this->transport->events)->toHaveCount(1);

    $request = $this->transport->events[0]->getRequest();

    expect($request)
        ->toHaveKey('url', 'https://app.test/api/v1/stats-visitor')
        ->not->toHaveKey('data')
        ->and($request['headers'])->toHaveKey('Accept')
        ->and(json_encode($request))->not->toContain('203.0.113.7');
})->with([
    'error' => [fn (): Event => Event::createEvent()],
    'transaction' => [fn (): Event => Event::createTransaction()],
]);

test('sentry receives urls without query strings and tokens', function (string $path, string $expected, Closure $makeEvent): void {
    app()->instance(LaravelRequestFetcher::CONTAINER_PSR7_INSTANCE_KEY, new ServerRequest('GET', 'https://app.test'.$path, [
        'Referer' => 'https://app.test'.$path,
    ]));

    $event = $makeEvent();
    $event->setContext('trace', ['data' => ['url' => $path]]);

    SentrySdk::getCurrentHub()->captureEvent($event);

    $event = $this->transport->events[0];

    expect($event->getRequest())
        ->toHaveKey('url', 'https://app.test'.$expected)
        ->not->toHaveKey('query_string')
        ->and($event->getRequest()['headers']['Referer'])->toBe(['https://app.test'.$expected])
        ->and($event->getContexts()['trace']['data']['url'])->toBe($expected);
})->with([
    'password reset' => ['/reset-password/secret?email=jane%40example.com', '/reset-password/[Filtered]'],
    'localized password reset' => ['/de/reset-password/secret?email=jane%40example.com', '/de/reset-password/[Filtered]'],
    'shared dashboard' => ['/share/secret', '/share/[Filtered]'],
    'email verification' => ['/email/verify/5/secret?signature=abc', '/email/verify/5/[Filtered]'],
    'other page' => ['/projects?search=jane', '/projects'],
])->with([
    'error' => [fn (): Event => Event::createEvent()],
    'transaction' => [fn (): Event => Event::createTransaction()],
]);

test('sentry receives database errors without the values postgres repeats', function (string $driverMessage, string $expected): void {
    $queryException = new QueryException('pgsql', 'select ?', ['jane@example.com'], new PDOException($driverMessage));

    SentrySdk::getCurrentHub()->captureException(
        new ViewException($queryException->getMessage().' (View: users.blade.php)', previous: $queryException),
    );

    $messages = collect($this->transport->events[0]->getExceptions())->map->getValue();

    expect($messages->all())->toContain(
        $expected,
        $expected.' (Connection: pgsql, SQL: select ?)',
        $expected.' (Connection: pgsql, SQL: select ?) (View: users.blade.php)',
    )->and($messages->implode(' '))->not->toContain('jane@example.com');
})->with([
    'unique violation' => [
        "ERROR:  duplicate key value violates unique constraint \"users_email_unique\"\nDETAIL:  Key (email)=(jane@example.com) already exists.",
        'ERROR:  duplicate key value violates unique constraint "users_email_unique"',
    ],
    'invalid input' => [
        "ERROR:  invalid input syntax for type integer: \"jane@example.com\"\nCONTEXT:  unnamed portal parameter $1 = 'jane@example.com'",
        'ERROR:  invalid input syntax for type integer: "[Filtered]"',
    ],
]);

test('sentry receives exceptions without query bindings and call arguments', function (): void {
    $previousSetting = ini_set('zend.exception_ignore_args', '0');

    try {
        (function (string $ip): void {
            throw new RuntimeException('Tracking failed', previous: new QueryException(
                'pgsql',
                'insert into "sessions" ("ip_address") values (?)',
                [$ip],
                new PDOException('Connection refused'),
            ));
        })('203.0.113.7');
    } catch (RuntimeException $exception) {
        SentrySdk::getCurrentHub()->captureException($exception);
    } finally {
        ini_set('zend.exception_ignore_args', $previousSetting);
    }

    $exceptions = collect($this->transport->events[0]->getExceptions());
    $variables = $exceptions
        ->flatMap(fn (ExceptionDataBag $bag): array => $bag->getStacktrace()?->getFrames() ?? [])
        ->flatMap(fn (Frame $frame): array => $frame->getVars());

    expect($exceptions->map->getValue()->all())
        ->toContain('Tracking failed', 'Connection refused (Connection: pgsql, SQL: insert into "sessions" ("ip_address") values (?))')
        ->and($exceptions->map->getValue()->implode(' '))->not->toContain('203.0.113.7')
        ->and($variables)->toBeEmpty();
});

test('sentry does not capture outgoing http requests or cache keys', function (string $feature): void {
    expect(config("sentry.breadcrumbs.{$feature}"))->toBeFalse()
        ->and(config("sentry.tracing.{$feature}"))->toBeFalse();
})->with(['http_client_requests', 'cache']);

test('sentry does not capture log messages and livewire form state', function (): void {
    expect(config('sentry.breadcrumbs.logs'))->toBeFalse()
        ->and(config('sentry.breadcrumbs.livewire'))->toBeFalse();
});
