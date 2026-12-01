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
use Symfony\Component\HttpFoundation\HeaderUtils;

use function Illuminate\Support\defer;

/**
 * A hit is one raw page request forwarded by an edge function (e.g. a Cloudflare Worker in
 * front of a static site). The rules that the Laravel client applies in CheckTracking and
 * PageViewQualifier are applied here instead, so the forwarder stays a few lines that never
 * have to change. Keep both in sync.
 */
class StatsHitService
{
    /** The default tracking codes of the Laravel client (the app's own config/simplestats-client.php is outdated). */
    private const array TRACKING_CODES = [
        'track_source' => ['utm_source', 'ref'],
        'track_medium' => ['utm_medium', 'adGroup', 'adGroupId'],
        'track_campaign' => ['utm_campaign'],
        'track_term' => ['utm_term'],
        'track_content' => ['utm_content'],
    ];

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
            || ! $this->isPageView($hit, $headers)
            || BotDetectionService::isBot($userAgent)
            || $this->hasInconsistentBrowserHeaders($userAgent, $headers)) {
            return false;
        }

        $trackingCodes = $this->trackingCodes(HeaderUtils::parseQuery($url['query'] ?? ''));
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

    /**
     * @param  array{method: string, status: int, content_type?: string|null}  $hit
     * @param  array<string, string>  $headers
     */
    private function isPageView(array $hit, array $headers): bool
    {
        if (Str::upper($hit['method']) !== 'GET' || $this->isSpeculative($headers) || ! $this->isDocumentRequest($headers)) {
            return false;
        }

        $status = (int) $hit['status'];
        $contentType = Str::lower((string) ($hit['content_type'] ?? ''));

        // The browser shows its cached copy, and a 304 may carry no Content-Type.
        if ($status === 304) {
            return $contentType === '' || Str::startsWith($contentType, 'text/html');
        }

        return $status >= 200 && $status <= 299
            && ! in_array($status, [204, 205], true)
            && Str::startsWith($contentType, 'text/html');
    }

    /**
     * @param  array<string, string>  $headers
     */
    private function isSpeculative(array $headers): bool
    {
        return Str::contains($headers['sec-purpose'] ?? '', ['prefetch', 'prerender'])
            || ($headers['purpose'] ?? null) === 'prefetch'
            || ($headers['x-moz'] ?? null) === 'prefetch';
    }

    /**
     * Browsers without Sec-Fetch headers (old ones) are judged by what they accept.
     *
     * @param  array<string, string>  $headers
     */
    private function isDocumentRequest(array $headers): bool
    {
        if (isset($headers['sec-fetch-dest'])) {
            return $headers['sec-fetch-dest'] === 'document';
        }

        return ($headers['x-requested-with'] ?? null) !== 'XMLHttpRequest'
            && Str::contains($headers['accept'] ?? '', 'text/html');
    }

    /**
     * Chromium sends Sec-Fetch headers with every request since v76, so a Chrome user agent
     * without them is a script with a faked user agent.
     *
     * @param  array<string, string>  $headers
     */
    private function hasInconsistentBrowserHeaders(string $userAgent, array $headers): bool
    {
        return preg_match('/Chrome\/(\d+)/', $userAgent, $matches) === 1
            && (int) $matches[1] >= 80
            && ! isset($headers['sec-fetch-mode']);
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, string|null>
     */
    private function trackingCodes(array $query): array
    {
        return Arr::map(self::TRACKING_CODES, function (array $names) use ($query): ?string {
            foreach ($names as $name) {
                if (is_string($query[$name] ?? null) && $query[$name] !== '') {
                    return $query[$name];
                }
            }

            return null;
        });
    }

    private function externalReferer(?string $referer, string $ownHost): ?string
    {
        $host = $this->bareHost(parse_url((string) $referer, PHP_URL_HOST));

        return $host !== '' && $host !== $this->bareHost($ownHost) ? $host : null;
    }

    private function bareHost(mixed $host): string
    {
        return Str::replaceStart('www.', '', Str::lower((string) $host));
    }
}
