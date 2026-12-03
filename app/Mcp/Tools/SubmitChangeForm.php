<?php

namespace App\Mcp\Tools;

use App\Mcp\Tools\Concerns\ResolvesMcpUser;
use App\Services\Ai\McpChangeFormFields;
use App\Services\Ai\McpChangeFormStore;
use App\Services\Ai\McpToolRunner;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Override;
use Throwable;

/**
 * The submit button of the open-change-form app. It runs the unchanged writing
 * tool, which checks role, project access, plan limits and input itself.
 */
#[Description('Submits a form opened by open-change-form. Only the form itself calls this tool when the user clicks submit; never call it yourself.')]
#[IsReadOnly(false)]
#[IsDestructive(false)]
class SubmitChangeForm extends Tool
{
    use ResolvesMcpUser;

    public function shouldRegister(): bool
    {
        return $this->signedInUser() !== null && ! $this->isReadOnlyConnection();
    }

    /**
     * Hosts that know MCP App visibility keep the tool away from the model.
     *
     * @return array<string, mixed>
     */
    #[Override]
    public function toArray(): array
    {
        $this->setMeta('ui', ['visibility' => ['app']]);

        return parent::toArray();
    }

    public function handle(Request $request, McpChangeFormStore $forms, McpChangeFormFields $fields, McpToolRunner $runner): Response|ResponseFactory
    {
        try {
            $user = $this->mcpUser();
            $this->ensureWriteAccess();

            $request->validate([
                'form_id' => ['required', 'string'],
                'values' => ['nullable', 'array'],
            ]);

            $form = $forms->claim((string) $request->get('form_id'), $user);
        } catch (ValidationException $e) {
            return Response::error('Invalid arguments: '.collect($e->errors())->flatten()->implode(' '));
        } catch (AuthorizationException $e) {
            return Response::error($e->getMessage());
        }

        try {
            $tool = $fields->writingTool($form['tool']) ?? throw new AuthorizationException('This connection cannot run '.$form['tool'].'.');
            $arguments = $fields->apply($form['fields'], (array) $request->get('values'));
            $response = $runner->run($tool, $arguments);
        } catch (AuthorizationException $e) {
            $forms->release($form);

            return Response::error($e->getMessage());
        } catch (Throwable $e) {
            $forms->release($form);
            report($e);

            return Response::error('Could not save the form. The error was reported, try again.');
        }

        if (! $response instanceof ResponseFactory) {
            $forms->release($form);
        }

        return $response;
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'form_id' => $schema->string()
                ->description('The form_id from the result of open-change-form.')
                ->required(),
            'values' => $schema->object()
                ->description('The user\'s entries for every field of the form, keyed by field. Fields left out are not sent to the writing tool.'),
        ];
    }
}
