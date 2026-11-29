<?php

namespace App\Listeners;

use Laravel\Octane\Events\RequestReceived;

/**
 * FrankenPHP resolves the `current` symlink of the document root once when the
 * daemon starts (resolve_root_symlink), so the worker's cwd stays in that release
 * across deploys. Once the release is pruned, every subprocess started without an
 * explicit cwd (Browsershot for the OG images) fails because its cwd is gone.
 */
class ChangeToCurrentReleaseDirectory
{
    public function handle(RequestReceived $event): void
    {
        chdir($event->sandbox->publicPath());
    }
}
