<?php

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\File;
use Spatie\OgImage\OgImageGenerator;

beforeEach(function (): void {
    $this->skipUnlessSaas();

    $this->blogPath = storage_path('app/testing/blog');
    File::ensureDirectoryExists($this->blogPath);
    config(['md-blog.path' => $this->blogPath]);
    config(['md-blog.cache.enabled' => false]);
});

afterEach(function (): void {
    if (! isset($this->blogPath)) {
        return;
    }

    File::deleteDirectory($this->blogPath);
});

function createMarkdownPost(string $path, string $slug, bool $published = true, array $extra = []): void
{
    $title = $extra['title'] ?? ucfirst(str_replace('-', ' ', $slug));
    $date = $extra['date'] ?? '2026-03-01';
    $excerpt = $extra['excerpt'] ?? 'Test excerpt';
    $authorId = $extra['author_id'] ?? null;

    $tags = collect($extra['tags'] ?? ['Testing'])->map(fn (string $tag): string => "  - {$tag}\n")->implode('');

    $frontMatter = "---\ntitle: \"{$title}\"\nslug: \"{$slug}\"\ndate: \"{$date}\"\nexcerpt: \"{$excerpt}\"\npublished: ".($published ? 'true' : 'false')."\ntags:\n{$tags}";

    if ($authorId) {
        $frontMatter .= "author_id: {$authorId}\n";
    }

    $frontMatter .= "---\n\nThis is test content for **{$slug}**.";

    file_put_contents("{$path}/{$slug}.md", $frontMatter);
}

test('blog index page returns successful response', function (): void {
    $this->get(route('blog.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Blog/Index'));
});

test('blog index page displays published posts', function (): void {
    createMarkdownPost($this->blogPath, 'published-post-one');
    createMarkdownPost($this->blogPath, 'published-post-two');
    createMarkdownPost($this->blogPath, 'published-post-three');
    createMarkdownPost($this->blogPath, 'draft-post', published: false);

    $this->get(route('blog.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Blog/Index')
            ->has('posts.data', 3)
        );
});

test('blog index hydrates posts with author data', function (): void {
    $author = User::factory()->create();
    createMarkdownPost($this->blogPath, 'post-with-author', extra: [
        'author_id' => $author->id,
        'date' => '2026-03-02',
    ]);
    createMarkdownPost($this->blogPath, 'post-without-author', extra: [
        'date' => '2026-03-01',
    ]);

    $this->get(route('blog.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Blog/Index')
            ->has('posts.data', 2)
            ->missing('posts.data.0.author.id')
            ->where('posts.data.0.author.name', $author->name)
            ->where('posts.data.1.author', null)
        );
});

test('landing page shows the latest three blog posts without full content', function (): void {
    $author = User::factory()->create();
    createMarkdownPost($this->blogPath, 'oldest-post', extra: ['date' => '2026-01-01']);
    createMarkdownPost($this->blogPath, 'middle-post', extra: ['date' => '2026-02-01']);
    createMarkdownPost($this->blogPath, 'newer-post', extra: ['date' => '2026-03-01']);
    createMarkdownPost($this->blogPath, 'newest-post', extra: ['date' => '2026-04-01', 'author_id' => $author->id]);
    createMarkdownPost($this->blogPath, 'draft-post', published: false, extra: ['date' => '2026-05-01']);

    $this->get(route('home'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Home/LandingPage')
            ->has('latestPosts', 3)
            ->where('latestPosts.0.slug', 'newest-post')
            ->missing('latestPosts.0.author.id')
            ->where('latestPosts.0.author.name', $author->name)
            ->where('latestPosts.1.slug', 'newer-post')
            ->where('latestPosts.2.slug', 'middle-post')
            ->missing('latestPosts.0.html')
            ->missing('latestPosts.0.body')
        );
});

test('landing page latest posts are empty when no posts exist', function (): void {
    $this->get(route('home'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Home/LandingPage')
            ->has('latestPosts', 0)
        );
});

test('blog show page returns successful response for published post', function (): void {
    $author = User::factory()->create();
    createMarkdownPost($this->blogPath, 'test-published-post', extra: ['author_id' => $author->id]);

    $this->get(route('blog.show', 'test-published-post'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Blog/Show')
            ->has('post')
            ->has('htmlContent')
        );
});

test('blog show page uses the post title and excerpt for meta tags', function (): void {
    createMarkdownPost($this->blogPath, 'meta-post', extra: ['title' => 'Meta Post Title', 'excerpt' => 'Meta post excerpt']);

    $this->get(route('blog.show', 'meta-post'))
        ->assertOk()
        ->assertSee('<meta property="og:title" content="Meta Post Title">', false)
        ->assertSee('<meta property="og:description" content="Meta post excerpt">', false)
        ->assertSee('<meta property="og:type" content="article">', false);
});

test('blog show page returns 404 for draft post', function (): void {
    createMarkdownPost($this->blogPath, 'draft-post', published: false);

    $this->get(route('blog.show', 'draft-post'))
        ->assertNotFound();
});

test('blog show page returns 404 for non-existent slug', function (): void {
    $this->get(route('blog.show', 'non-existent-slug'))
        ->assertNotFound();
});

test('a post dated in the future stays hidden until its day', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-01 12:00:00'));
    createMarkdownPost($this->blogPath, 'live-post', extra: ['date' => '2026-12-01']);
    createMarkdownPost($this->blogPath, 'scheduled-post', extra: ['date' => '2026-12-10']);

    $this->get(route('blog.index'))
        ->assertInertia(fn ($page) => $page
            ->has('posts.data', 1)
            ->where('posts.data.0.slug', 'live-post')
        );
    $this->get(route('home'))
        ->assertInertia(fn ($page) => $page->has('latestPosts', 1));
    $this->get(route('blog.show', 'scheduled-post'))->assertNotFound();

    $this->travelTo(CarbonImmutable::parse('2026-12-10 00:00:00'));

    $this->get(route('blog.show', 'scheduled-post'))->assertOk();
    $this->get(route('blog.index'))
        ->assertInertia(fn ($page) => $page->where('posts.data.0.slug', 'scheduled-post'));
});

test('blog index filters posts by tag and offers only tags that narrow the list down', function (): void {
    createMarkdownPost($this->blogPath, 'retention-one', extra: ['tags' => ['Laravel', 'Retention']]);
    createMarkdownPost($this->blogPath, 'retention-two', extra: ['tags' => ['Laravel', 'Retention']]);
    createMarkdownPost($this->blogPath, 'payments', extra: ['tags' => ['Laravel', 'Payments']]);
    createMarkdownPost($this->blogPath, 'statamic', extra: ['tags' => ['Laravel', 'Statamic']]);
    createMarkdownPost($this->blogPath, 'php', extra: ['tags' => ['PHP', 'Payments']]);

    $this->get(route('blog.index', ['tag' => 'Retention']))
        ->assertInertia(fn ($page) => $page
            ->has('posts.data', 2)
            ->where('activeTag', 'Retention')
            ->where('tags', ['Payments', 'Retention'])
            ->where('posts.links.1.url', route('blog.index', ['tag' => 'Retention', 'page' => 1]))
        );
});

test('related posts rank a shared rare tag above a tag every post has', function (): void {
    createMarkdownPost($this->blogPath, 'current', extra: ['tags' => ['Laravel', 'Retention'], 'date' => '2026-03-01']);
    createMarkdownPost($this->blogPath, 'same-topic', extra: ['tags' => ['Laravel', 'Retention'], 'date' => '2026-02-01']);
    createMarkdownPost($this->blogPath, 'newer-unrelated', extra: ['tags' => ['Laravel', 'Payments'], 'date' => '2026-03-05']);
    createMarkdownPost($this->blogPath, 'older-unrelated', extra: ['tags' => ['Laravel', 'Payments'], 'date' => '2026-01-01']);
    createMarkdownPost($this->blogPath, 'no-shared-tag', extra: ['tags' => ['Statamic'], 'date' => '2026-03-10']);

    $this->get(route('blog.show', 'current'))
        ->assertInertia(fn ($page) => $page
            ->has('relatedPosts', 3)
            ->where('relatedPosts.0.slug', 'same-topic')
            ->where('relatedPosts.1.slug', 'newer-unrelated')
            ->where('relatedPosts.2.slug', 'older-unrelated')
        );
});

test('a scheduled post goes live by its UTC day, not by the timezone that parsed it', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-09 23:00:00', 'UTC'));
    createMarkdownPost($this->blogPath, 'scheduled-post', extra: ['date' => '2026-12-10']);
    $defaultTimezone = date_default_timezone_get();
    date_default_timezone_set('Pacific/Auckland');

    try {
        $this->get(route('blog.show', 'scheduled-post'))->assertNotFound();
    } finally {
        date_default_timezone_set($defaultTimezone);
    }
});

test('blog index returns 404 for an unknown tag and ignores a malformed one', function (): void {
    createMarkdownPost($this->blogPath, 'post', extra: ['tags' => ['Laravel']]);

    $this->get(route('blog.index', ['tag' => 'Unknown']))->assertNotFound();
    $this->get('/blog?tag[]=Laravel')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('posts.data', 1)->where('activeTag', null));
});

test('blog index keeps a tag outside the filter bar selectable when it is active', function (): void {
    createMarkdownPost($this->blogPath, 'post', extra: ['tags' => ['Laravel', 'Statamic']]);

    $this->get(route('blog.index', ['tag' => 'Statamic']))
        ->assertInertia(fn ($page) => $page->where('tags', ['Statamic']));
});

test('pre-generates OG images only for published posts', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-01 12:00:00'));
    createMarkdownPost($this->blogPath, 'live-post', extra: ['date' => '2026-12-01']);
    createMarkdownPost($this->blogPath, 'scheduled-post', extra: ['date' => '2026-12-10']);

    $this->mock(OgImageGenerator::class)
        ->shouldReceive('generateForUrl')
        ->once()
        ->with(route('blog.show', 'live-post'))
        ->andReturn('https://example.com/og-image/live-post.png');

    $this->artisan('blog:generate-og-images')->assertSuccessful();
});
