<?php

namespace App\Models;

use App\Concerns\HasProjectAccessScope;
use App\Concerns\HasPublicUuid;
use App\Concerns\HasTeamScope;
use Carbon\CarbonImmutable;
use Database\Factories\ShareLinkFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * A secret link that shows one project's dashboard read-only to anyone holding it.
 *
 * @property string $token
 * @property bool $show_revenue
 * @property bool $show_breakdowns
 * @property string|null $expires_at UTC, naive on purpose: the active team timezone differs between the
 *                                   member who creates the link and the guest who opens it
 */
class ShareLink extends Model
{
    /** @use HasFactory<ShareLinkFactory> */
    use HasFactory;

    use HasProjectAccessScope;
    use HasPublicUuid;
    use HasTeamScope;

    protected $fillable = [
        'show_revenue',
        'show_breakdowns',
        'expires_at',
    ];

    protected $hidden = [
        'id',
        'team_id',
        'project_id',
        'created_by',
    ];

    protected static function booted(): void
    {
        static::creating(function (ShareLink $share): void {
            $share->token ??= Str::random(40);
        });
    }

    protected function casts(): array
    {
        return [
            'show_revenue' => 'boolean',
            'show_breakdowns' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Team, $this>
     */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function expiresAtUtc(): ?CarbonImmutable
    {
        return $this->expires_at === null ? null : CarbonImmutable::parse($this->expires_at, 'UTC');
    }

    public function isExpired(): bool
    {
        return $this->expiresAtUtc()?->isPast() ?? false;
    }

    /**
     * Looks the link up across all teams: the viewer is a guest (or a member of
     * another team), so neither the team nor the project access scope may apply.
     */
    public static function findActiveByToken(string $token): ?self
    {
        $share = self::withoutGlobalScopes()
            ->with(['project' => fn ($query) => $query->withoutGlobalScopes(), 'team'])
            ->where('token', $token)
            ->first();

        return $share === null || $share->isExpired() ? null : $share;
    }
}
