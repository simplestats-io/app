<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class CreateTeam extends Command
{
    protected $signature = 'app:create-team {name} {owner : Email of the existing user who owns the team}';

    protected $description = 'Create an additional team for an existing user, e.g. one per business or client';

    public function handle(): int
    {
        $validator = Validator::make(
            ['name' => $this->argument('name')],
            ['name' => ['required', 'string', 'min:1', 'max:30']],
        );

        if ($validator->fails()) {
            $this->error($validator->errors()->first());

            return self::FAILURE;
        }

        // Emails are stored lowercased (Fortify CreateNewUser), and Postgres compares case-sensitively.
        $owner = User::query()->where('email', Str::lower(trim($this->argument('owner'))))->first();

        if (! $owner instanceof User) {
            $this->error("No user with the email {$this->argument('owner')}. Create one first with app:create-new-user.");

            return self::FAILURE;
        }

        $owner->ownedTeams()->create([
            'name' => $this->argument('name'),
            'personal_team' => false,
        ]);

        $this->info("Team {$this->argument('name')} created for {$owner->email}. Switch to it in the team menu and invite members there.");

        return self::SUCCESS;
    }
}
