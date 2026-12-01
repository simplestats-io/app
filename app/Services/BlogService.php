<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use JCFrane\MdBlog\Facades\MdBlog;
use JCFrane\MdBlog\Post;

readonly class BlogService
{
    public function __construct(
        private CodeHighlightService $highlightService,
    ) {}

    /**
     * Newest first. Posts dated after today stay hidden until their day, so several
     * posts can be written and deployed at once and still go live one after another.
     *
     * No `Post` generic on purpose: the package is saas-only, and callers outside this
     * (analysis-excluded) file would otherwise fail Larastan on the self-hosted build.
     */
    public function publishedPosts(?string $tag = null): Collection
    {
        return MdBlog::latest()
            ->reject(fn (Post $post): bool => $this->isScheduled($post))
            ->filter(fn (Post $post): bool => $tag === null || in_array($tag, $post->tags, true))
            ->values();
    }

    /**
     * Compared by calendar day in UTC: md-blog parses the date in whatever timezone is
     * active (a logged-in visitor switches it to their team's) and caches the result,
     * so comparing instants would let that visitor's timezone decide the release.
     * Posts go live at 00:00 UTC, right before the scheduled cache warming at 00:05.
     */
    private function isScheduled(Post $post): bool
    {
        return $post->date->toDateString() > now('UTC')->toDateString();
    }

    /**
     * @return array{post: array, htmlContent: string, relatedPosts: Collection}|null
     */
    public function postPage(string $slug): ?array
    {
        $post = MdBlog::find($slug);

        // Locally a scheduled post stays reachable by its link for proofreading.
        if ($post === null || ($this->isScheduled($post) && ! app()->isLocal())) {
            return null;
        }

        $authorId = $post->meta['author_id'] ?? null;

        return [
            'post' => [
                ...$post->toArray(),
                'author' => $authorId ? User::query()->find($authorId, ['id', 'name', 'profile_photo_path']) : null,
            ],
            'htmlContent' => $this->resolvePostContent($post),
            'relatedPosts' => $this->relatedPostCards($post, 3),
        ];
    }

    public function latestPostCards(int $limit): Collection
    {
        return $this->toPostCards($this->publishedPosts()->take($limit)->values());
    }

    /**
     * Most used first, without tags that would filter nothing: one on a single post
     * only, or one on nearly every post (like "Laravel").
     *
     * @return Collection<int, string>
     */
    public function filterableTags(): Collection
    {
        $posts = $this->publishedPosts();

        return $this->tagCounts($posts)
            ->filter(fn (int $count): bool => $count > 1 && $count < $posts->count() * 0.8)
            ->keys();
    }

    /**
     * Ranked by shared tags, weighted by how rare each tag is: nearly every post is
     * tagged "Laravel", so sharing it says little, sharing "Retention" says a lot.
     * Posts without a shared tag fill up the remaining slots, newest first.
     */
    private function relatedPostCards(Post $post, int $limit): Collection
    {
        $others = $this->publishedPosts()->reject(fn (Post $other): bool => $other->slug === $post->slug);
        $tagCounts = $this->tagCounts($others->concat([$post]));

        $related = $others
            ->map(fn (Post $other): array => [
                'post' => $other,
                'score' => collect($other->tags)
                    ->intersect($post->tags)
                    ->sum(fn (string $tag): float => 1 / $tagCounts->get($tag)),
            ])
            ->sortBy([['score', 'desc'], [fn (array $a, array $b): int => $b['post']->date <=> $a['post']->date]])
            ->take($limit)
            ->pluck('post')
            ->values();

        return $this->toPostCards($related);
    }

    /**
     * @param  Collection<int, Post>  $posts
     * @return Collection<string, int>
     */
    private function tagCounts(Collection $posts): Collection
    {
        return $posts->flatMap(fn (Post $post): array => $post->tags)->countBy()->sortKeys()->sortDesc();
    }

    /**
     * Card-shaped post data for list views, without the full body/html payload.
     *
     * @param  Collection<int, Post>  $posts
     * @return Collection<int, array{slug: string, title: string, excerpt: string, tags: array, date: string, author: ?User}>
     */
    public function toPostCards(Collection $posts): Collection
    {
        $authors = $this->loadAuthors($posts);

        return $posts->map(fn (Post $post): array => [
            'slug' => $post->slug,
            'title' => $post->title,
            'excerpt' => $post->excerpt,
            'tags' => $post->tags,
            'date' => $post->date->toIso8601String(),
            'author' => $authors->get($post->meta['author_id'] ?? null),
        ]);
    }

    private function loadAuthors(Collection $posts): Collection
    {
        $authorIds = $posts
            ->pluck('meta.author_id')
            ->filter()
            ->unique()
            ->values();

        if ($authorIds->isEmpty()) {
            return collect();
        }

        return User::query()
            ->whereIn('id', $authorIds)
            ->get(['id', 'name', 'profile_photo_path'])
            ->keyBy('id');
    }

    public function resolvePostContent(Post $post): string
    {
        return Cache::get(
            $this->highlightPostCacheKey($post),
            $post->html
        );
    }

    public function warmPostHighlightCache(Post $post): void
    {
        Cache::put(
            $this->highlightPostCacheKey($post),
            $this->highlightService->highlightCodeBlocks($post->html),
            config('md-blog.cache.ttl')
        );
    }

    public function hasWarmHighlightCache(Post $post): bool
    {
        return Cache::has($this->highlightPostCacheKey($post));
    }

    /**
     * Keyed by content hash instead of $post->lastModified: every deploy is a
     * fresh git clone, so file mtimes rotate on all posts while their content
     * stays the same. The hash keeps unchanged posts warm across deploys.
     */
    private function highlightPostCacheKey(Post $post): string
    {
        return 'blog.highlighted.'.$post->slug.'.'.md5($post->html);
    }
}
