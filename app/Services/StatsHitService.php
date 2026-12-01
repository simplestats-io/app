<?php

namespace App\Services;

use App\Helpers\AppHelper;
use App\Helpers\PagePathHelper;
use App\Jobs\TrackStatsViews;
use App\Jobs\TrackStatsVisitor;
use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Str;
use SimpleStatsIo\PhpClient\Rules\Host;
use SimpleStatsIo\PhpClient\Rules\PageView;
use SimpleStatsIo\PhpClient\Rules\TrackingCodes;
use Symfony\Component\HttpFoundation\HeaderUtils;

use function Illuminate\Support\defer;

/**
 * A hit is one raw page request forwarded by an edge function (e.g. a Cloudflare Worker in
 * front of a static site). The Laravel client applies its page view rules before it sends
 * anything, here they run on the backend instead, so the forwarder stays a few lines that
 * never have to change. Both use the shared rules of the php-client.
 */
class StatsHitService
{
    public function __construct(
        private readonly ReferrerSpamService $referrerSpam,
        private readonly StatsViewItemsSanitizer $viewSanitizer,
    ) {}

    /**
     * @param  array{time: string, url: string, method: string, status: int, content_type?: string|null, ip?: string|null, user_agent?: string|null, headers?: array<string, string|null>|null}  $hit
     * @return bool whether the hit was counted as a page view
     */
    public function track(array $hit): bool
    {
        $headers = array_change_key_case(array_filter((array) ($hit['headers'] ?? [])), CASE_LOWER);
        $userAgent = (string) ($hit['user_agent'] ?? '');
        $url = parse_url($hit['url']);
        $page = PagePathHelper::normalize($url['path'] ?? '/');

        if ($page === null
            || ! PageView::qualifies($hit['method'], (int) $hit['status'], $hit['content_type'] ?? null, $headers)
            || BotDetectionService::isBot($userAgent)
            || PageView::hasInconsistentBrowserHeaders($userAgent, $headers)) {
            return false;
        }

        // The Laravel client's default aliases: the app's own config/simplestats-client.php is outdated.
        $trackingCodes = Arr::mapWithKeys(
            TrackingCodes::resolve(HeaderUtils::parseQuery($url['query'] ?? '')),
            fn (?string $value, string $code): array => ['track_'.$code => $value],
        );
        $referer = $this->externalReferer($headers['referer'] ?? null, $url['host'] ?? '');

        if ($this->referrerSpam->isSpam($trackingCodes['track_source']) || $this->referrerSpam->isSpam($referer)) {
            return false;
        }

        $visitorHash = AppHelper::createVisitorHash($hit['time'], $hit['ip'] ?? '', $userAgent);

        $visitor = [
            'time' => $hit['time'],
            'ip' => $hit['ip'] ?? null,
            // the visitor model decodes the user agent, because the Laravel client sends it encoded
            'user_agent' => rawurlencode($userAgent),
            'track_referer' => $referer,
            ...$trackingCodes,
            'page_entry' => $page,
            'visitor_hash' => $visitorHash,
        ];

        // A stateless forwarder sends the visitor with every view: the visitor job keeps only the
        // first one of the day, and the chain lets the view find its visitor without waiting. A
        // visitor the job filters out (datacenter IP) never comes later, so its view is not retried.
        $view = [
            'batch_id' => (string) Str::uuid(),
            'items' => $this->viewSanitizer->sanitize([[
                'h' => $visitorHash,
                't' => CarbonImmutable::parse($hit['time'])->startOfMinute()->getTimestamp(),
                'n' => 1,
                'p' => $url['path'] ?? '/',
            ]])['items'],
            'mode' => 'hit',
            'retry_unmatched' => false,
        ];

        defer(fn () => Bus::chain([new TrackStatsVisitor(input: $visitor), new TrackStatsViews(input: $view)])->dispatch());

        return true;
    }

    private function externalReferer(?string $referer, string $ownHost): ?string
    {
        $host = Host::extract($referer);

        return $host !== '' && ! Host::isOwn($host, [$ownHost]) ? $host : null;
    }
}
