<?php

namespace App\Services\Ai;

use App\Helpers\AppHelper;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * The open forms of open-change-form. A host shows a tool result again whenever
 * the chat is reopened, so the form would offer its button again: each form
 * saves once, bound to the user and team that opened it.
 *
 * @phpstan-import-type Field from McpChangeFormFields
 *
 * @phpstan-type ChangeForm array{id: string, tool: string, fields: list<Field>, user_id: int, team_id: int|null}
 */
class McpChangeFormStore
{
    private const string CACHE_PREFIX = 'mcp-change-form:';

    private const int TTL_SECONDS = 24 * 60 * 60;

    /**
     * @param  list<Field>  $fields
     */
    public function open(string $toolName, array $fields, User $user): string
    {
        $id = (string) Str::uuid();

        Cache::put(self::CACHE_PREFIX.$id, [
            'id' => $id,
            'tool' => $toolName,
            'fields' => $fields,
            'user_id' => $user->id,
            'team_id' => AppHelper::getTeamId(),
        ], self::TTL_SECONDS);

        return $id;
    }

    /**
     * @return ChangeForm
     *
     * @throws AuthorizationException when the form expired, belongs to someone else or was saved already
     */
    public function claim(string $id, User $user): array
    {
        $form = Cache::get(self::CACHE_PREFIX.$id);

        if (! is_array($form) || $form['user_id'] !== $user->id || $form['team_id'] !== AppHelper::getTeamId()) {
            throw new AuthorizationException('This form expired. Ask the assistant to open it again.');
        }

        // add() is atomic, so a double click or a reopened chat cannot save twice.
        if (! Cache::add(self::CACHE_PREFIX.$id.':saved', true, self::TTL_SECONDS)) {
            throw new AuthorizationException('This form was already submitted.');
        }

        return $form;
    }

    /**
     * The change did not happen, so the person may correct the form and submit it again.
     *
     * @param  ChangeForm  $form
     */
    public function release(array $form): void
    {
        Cache::forget(self::CACHE_PREFIX.$form['id'].':saved');
    }
}
