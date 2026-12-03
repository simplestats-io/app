<?php

namespace App\Mcp\Tools;

use App\Mcp\Resources\ChangeFormApp;
use App\Mcp\Tools\Concerns\ResolvesMcpUser;
use App\Services\Ai\AiPendingActionService;
use App\Services\Ai\McpChangeFormFields;
use App\Services\Ai\McpChangeFormStore;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\RendersApp;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Throwable;

/**
 * The app sits on this reading tool, not on the writing one: there the form would
 * only appear after the change. Saving goes through submit-change-form, which runs
 * the writing tool, so role, project access and limits are checked there.
 */
#[Description('Open a form in the chat for a writing tool (e.g. create-campaign, record-ad-spend, update-project) with all its fields as real inputs, selects and checkboxes. Use it whenever the tool lacks details instead of asking for them as text, and do not ask before opening it: opening changes nothing. Pass the tool name and the arguments you already have, they are prefilled; for updates the form shows the stored values. The user completes and submits the form themselves, which is their confirmation; do not call the writing tool afterwards, wait for their message. If your client cannot show forms, ask for the missing details in one question instead.')]
#[IsReadOnly]
#[RendersApp(ChangeFormApp::class)]
class OpenChangeForm extends Tool
{
    use ResolvesMcpUser;

    /**
     * The in-app Ask AI chat has its own confirmation card and lists its tools itself.
     */
    public function shouldRegister(): bool
    {
        return $this->signedInUser() !== null && ! $this->isReadOnlyConnection();
    }

    public function handle(Request $request, McpChangeFormFields $fields, McpChangeFormStore $forms, AiPendingActionService $pendingActions): Response|ResponseFactory
    {
        try {
            $user = $this->mcpUser();
            $this->ensureWriteAccess();

            $request->validate([
                'tool' => ['required', 'string'],
                'arguments' => ['nullable', 'array'],
            ]);

            if (! $pendingActions->canProposeWrites($user)) {
                throw new AuthorizationException('Your team role only allows reading.');
            }

            $toolName = (string) $request->get('tool');
            $tool = $fields->writingTool($toolName)
                ?? throw ValidationException::withMessages(['tool' => 'Not a writing tool of this server: '.$toolName]);

            $described = $fields->describe($tool, (array) $request->get('arguments'));

            return Response::structured([
                'form_id' => $forms->open($toolName, $described, $user),
                'tool' => $toolName,
                'title' => AiPendingActionService::TITLES[$toolName] ?? Str::headline($toolName),
                'fields' => $described,
                'hint' => "The form is shown in the chat. The user submits it themselves: call neither {$toolName} nor submit-change-form, wait for their message.",
            ]);
        } catch (ValidationException $e) {
            return Response::error('Invalid arguments: '.collect($e->errors())->flatten()->implode(' '));
        } catch (AuthorizationException $e) {
            return Response::error($e->getMessage());
        } catch (Throwable $e) {
            report($e);

            return Response::error('Could not open the form. The error was reported, tell the user to try again.');
        }
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'tool' => $schema->string()
                ->enum(collect(AiPendingActionService::WRITE_TOOLS)->map(fn (string $class): string => resolve($class)->name())->all())
                ->description('Name of the writing tool the form is for.')
                ->required(),
            'arguments' => $schema->object()
                ->description('The arguments you already have, keyed by the writing tool\'s parameter names. They are prefilled in the form.'),
        ];
    }
}
