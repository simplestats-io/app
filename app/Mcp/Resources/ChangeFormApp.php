<?php

namespace App\Mcp\Resources;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\AppResource;
use Laravel\Mcp\Server\Attributes\AppMeta;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Ui\Enums\Library;

/**
 * The host loads this page once and passes each open-change-form call's fields in
 * the tool result, so the page carries no data of its own. Claude already frames
 * every widget across the chat width; prefersBorder would add a second card inside.
 */
#[Name('change-form')]
#[Description('Form for a change in the current team.')]
#[AppMeta(prefersBorder: false, libraries: [Library::Tailwind, Library::Alpine])]
class ChangeFormApp extends AppResource
{
    public function handle(Request $request): Response
    {
        return Response::view('mcp.change-form-app');
    }
}
