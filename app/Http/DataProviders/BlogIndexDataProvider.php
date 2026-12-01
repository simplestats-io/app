<?php

namespace App\Http\DataProviders;

use App\Services\BlogService;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class BlogIndexDataProvider extends AbstractDataProvider
{
    private const int PER_PAGE = 12;

    public function __construct(
        private readonly Request $request,
        private readonly BlogService $blogService,
    ) {}

    public function toArray(): array
    {
        $tag = $this->request->query('tag');
        $tag = is_string($tag) && $tag !== '' ? $tag : null;
        $allPosts = $this->blogService->publishedPosts($tag);

        abort_if($tag !== null && $allPosts->isEmpty(), 404);

        $page = $this->request->integer('page', 1);
        $paginatedPosts = $allPosts->forPage($page, self::PER_PAGE)->values();
        $postCards = $this->blogService->toPostCards($paginatedPosts);

        return [
            'posts' => $this->buildPaginator($postCards, $allPosts->count(), $page)->appends(array_filter(['tag' => $tag])),
            // A post links all of its tags, also those too rare or too common for the bar.
            'tags' => $this->blogService->filterableTags()->when(
                $tag !== null,
                fn (Collection $tags): Collection => $tags->contains($tag) ? $tags : $tags->push($tag),
            ),
            'activeTag' => $tag,
        ];
    }

    private function buildPaginator(Collection $postCards, int $totalCount, int $page): LengthAwarePaginator
    {
        return new LengthAwarePaginator(
            $postCards,
            $totalCount,
            self::PER_PAGE,
            $page,
            ['path' => route('blog.index')]
        );
    }
}
