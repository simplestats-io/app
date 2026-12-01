<?php

namespace App\Console\Commands;

use App\Services\BlogService;
use Illuminate\Console\Command;

class GenerateBlogOgImagesCommand extends Command
{
    protected $signature = 'blog:generate-og-images';

    /**
     * Without this the first request to a post's image renders it with Browsershot,
     * which takes seconds, and link preview crawlers (e.g. X) give up and show no image
     * the first time a new post is shared. Existing images are skipped.
     */
    protected $description = 'Pre-generate the OG images of all published blog posts';

    public function handle(BlogService $blogService): int
    {
        $urls = $blogService->publishedPosts()
            ->map(fn ($post): string => route('blog.show', $post->slug))
            ->all();

        if ($urls === []) {
            return self::SUCCESS;
        }

        return $this->call('og-image:generate', ['urls' => $urls]);
    }
}
