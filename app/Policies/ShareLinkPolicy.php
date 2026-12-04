<?php

namespace App\Policies;

use App\Models\Project;
use App\Models\ShareLink;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

/**
 * A share link publishes a project's numbers to anyone holding it, so managing
 * links needs the same rights as changing the project itself.
 */
class ShareLinkPolicy
{
    use HandlesAuthorization;

    public function create(User $user, Project $project): bool
    {
        return resolve(ProjectPolicy::class)->update($user, $project);
    }

    public function delete(User $user, ShareLink $shareLink): bool
    {
        return $shareLink->project !== null
            && resolve(ProjectPolicy::class)->update($user, $shareLink->project);
    }
}
