<?php

namespace App\Concerns;

use App\Helpers\MarkdownHelper;
use App\Models\StatsUser;
use App\Models\StatsVisitor;

trait DescribesStatsOrigin
{
    /**
     * Returned as Markdown with escaped values, the view prints it unescaped.
     */
    public function originSentence(StatsUser|StatsVisitor|null $statsPerson, string $who): string
    {
        $bold = fn (string $value): string => '**'.e(MarkdownHelper::escape($value)).'**';

        return match (true) {
            $statsPerson === null => '',
            $statsPerson->statsTrackCampaign !== null => " from {$who} who came through your ".$bold($statsPerson->statsTrackCampaign->name).' campaign',
            $statsPerson->statsTrackReferer !== null => " from {$who} who found you via ".$bold($statsPerson->statsTrackReferer->name),
            $statsPerson->statsTrackSource !== null => " from {$who} who came from ".$bold($statsPerson->statsTrackSource->name),
            // Without visitor tracking a missing referrer only means the origin is unknown,
            // and a lone utm_medium or utm_term is no direct visit either.
            ($statsPerson instanceof StatsVisitor || $statsPerson->stats_visitor_id !== null)
                && collect(['medium', 'term', 'content'])->every(fn (string $type): bool => $statsPerson->{"stats_track_{$type}_id"} === null) => " from {$who} who came to your site directly",
            default => '',
        };
    }
}
