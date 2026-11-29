<?php

use App\Listeners\ChangeToCurrentReleaseDirectory;
use Illuminate\Http\Request;
use Laravel\Octane\Events\RequestReceived;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(fn (): string|false => $this->originalCwd = getcwd());

afterEach(fn (): bool => chdir($this->originalCwd));

it('moves the worker out of a stale release directory', function (): void {
    chdir(sys_get_temp_dir());

    (new ChangeToCurrentReleaseDirectory)->handle(new RequestReceived($this->app, $this->app, Request::create('/')));

    expect(getcwd())->toBe(realpath(public_path()));
});

it('runs on every Octane request', function (): void {
    expect(config('octane.listeners')[RequestReceived::class])->toContain(ChangeToCurrentReleaseDirectory::class);
});
