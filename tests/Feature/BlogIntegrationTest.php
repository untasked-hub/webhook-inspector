<?php

use App\Models\Blog;
use App\Models\Comment;
use App\Models\Post;
use Database\Seeders\WebhookInspectorBlogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->blog = Blog::where('slug', Blog::PRIMARY_SLUG)->sole();
    $this->post = $this->blog->posts()->where('slug', 'verifying-webhook-signatures-hmac-sha256')->sole();
    $this->postPath = '/blog/post/'.$this->post->slug;
});

it('seeds one author, one blog, four categories and five published articles idempotently', function () {
    $this->seed(WebhookInspectorBlogSeeder::class);
    $this->assertDatabaseCount('blogs', 1);
    $this->assertDatabaseCount('users', 1);
    $this->assertDatabaseCount('categories', 4);
    $this->assertDatabaseCount('posts', 5);
    $this->assertDatabaseCount('category_post', 5);
    expect($this->blog->owner->email)->toBe('editorial@webhook-inspector.local')
        ->and($this->blog->comments_auto_approve)->toBeFalse()
        ->and($this->blog->posts()->published()->count())->toBe(5)
        ->and($this->blog->posts()->distinct()->count('published_at'))->toBe(5);
});

it('lists every title, links to the inspector and supports the slug storefront', function () {
    $response = $this->get('/blog')->assertOk()->assertSee('href="/dashboard"', false)
        ->assertSee('href="/docs"', false)->assertSee('href="/pricing"', false);
    foreach ($this->blog->posts as $post) {
        $response->assertSee($post->title)->assertSee('/blog/post/'.$post->slug);
    }
    $this->get('/b/webhook-inspector')->assertOk()->assertSee($this->post->title);
    $this->get('/b/unknown')->assertNotFound();
    $this->blog->update(['is_published' => false]);
    $this->get('/blog')->assertNotFound();
});

it('renders each article with its own content, canonical URL and description', function () {
    $headings = [
        'debugging-webhook-captures' => 'Build a capture timeline',
        'verifying-webhook-signatures-hmac-sha256' => 'Verify the bytes your server received',
        'webhook-retries-and-replay' => 'Exercise the acknowledgment failure',
        'testing-conditional-webhook-forwarding' => 'Verify the destination separately',
        'production-webhook-canaries' => 'Choose a completion signal',
    ];

    expect($this->blog->posts()->pluck('slug')->all())->toEqualCanonicalizing(array_keys($headings));
    foreach ($this->blog->posts as $post) {
        $path = '/blog/post/'.$post->slug;
        $this->get($path)->assertOk()
            ->assertSee('<h1>'.$post->title.'</h1>', false)
            ->assertSee('<h2>'.$headings[$post->slug].'</h2>', false)
            ->assertSee('<link rel="canonical" href="'.url($path).'">', false)
            ->assertSee('<meta name="description" content="'.e($post->excerpt).'">', false)
            ->assertSee('<pre><code class="language-python">', false)
            ->assertSee('<img src="/blog/'.$post->slug.'.svg" alt="', false);
        expect(file_exists(public_path('blog/'.$post->slug.'.svg')))->toBeTrue();
    }
    $this->get('/blog/post/debugging-webhook-captures')
        ->assertSee('sender -&gt; capture:', false);
});

it('preserves the four other guide covers on cards, articles and social previews', function () {
    $slugs = [
        'production-webhook-canaries',
        'testing-conditional-webhook-forwarding',
        'verifying-webhook-signatures-hmac-sha256',
        'webhook-retries-and-replay',
    ];

    expect($this->blog->show_post_covers)->toBeTrue();
    $index = $this->get('/blog')->assertOk();

    foreach ($slugs as $slug) {
        $cover = '/blog/covers/'.$slug.'.jpg';
        $post = $this->blog->posts()->published()->where('slug', $slug)->sole();
        expect($post->cover_url)->toBe($cover)
            ->and($post->coverImageUrl())->toBe($cover)
            ->and(is_file(public_path(ltrim($cover, '/'))))->toBeTrue();

        $image = '<img src="'.$cover.'" alt="'.e($post->title).'"';
        $index->assertSee($image.' class="post-cover"', false);
        $this->get('https://guides.example.test/blog/post/'.$slug)->assertOk()
            ->assertSee($image.' class="post-cover post-cover-full">', false)
            ->assertSee('<meta property="og:image" content="https://guides.example.test'.$cover.'">', false);
    }
});

it('pins the missing-webhook guide with its timeline and opens the article with that timeline', function () {
    $slug = Blog::MISSING_WEBHOOK_GUIDE;
    $path = '/blog/post/'.$slug;
    $timeline = '/blog/'.$slug.'.svg';
    $guide = $this->blog->posts()->where('slug', $slug)->sole();

    expect($guide->coverImageUrl())->toBeNull();

    $this->get('/blog')->assertOk()
        ->assertSeeInOrder(['lead-story', '<img src="'.$timeline.'"', '<h2><a href="'.url($path).'">Your webhook says “delivered.” Where did it go?</a></h2>', 'blog-post-grid'], false)
        ->assertSee('The capture endpoint returns HTTP 202 to the sender. The handler returns HTTP 415 during forwarding.')
        ->assertDontSee('/blog/covers/'.$slug.'.jpg');

    $response = $this->get($path)->assertOk()
        ->assertSee('<meta property="og:image" content="'.url($timeline).'">', false)
        ->assertDontSee('post-cover-full')
        ->assertDontSee('/blog/covers/'.$slug.'.jpg');

    expect($response->getContent())->toMatch(
        '~<div class="article-content">\s*<p>The sender says “delivered,” but your handler never logs the event\..*?</p>\s*<p><img src="'.preg_quote($timeline, '~').'"~s'
    );

    $this->get('/blog?category=tutorials')->assertOk()
        ->assertSee($guide->title)
        ->assertDontSee('lead-story');
});

it('preserves absolute cover URLs and the social image fallback', function () {
    $fallback = 'https://cdn.example.test/blog.jpg';
    $cover = 'https://cdn.example.test/guide.jpg';
    $this->blog->update(['seo_image_url' => $fallback]);
    $this->post->update(['cover_url' => $cover]);

    $this->get($this->postPath)->assertOk()
        ->assertSee('<meta property="og:image" content="'.$cover.'">', false);

    $this->post->update(['cover_url' => null]);
    $this->get($this->postPath)->assertOk()
        ->assertSee('<meta property="og:image" content="'.$fallback.'">', false);

    $this->blog->update(['seo_image_url' => null]);
    $this->get($this->postPath)->assertOk()
        ->assertDontSee('<meta property="og:image"', false);
});

it('applies guide covers to existing published posts and can be reapplied', function () {
    $migration = require database_path('migrations/2026_12_07_000001_add_webhook_inspector_guide_covers.php');
    $this->blog->update(['show_post_covers' => false]);
    $this->blog->posts()->update(['cover_url' => null]);
    $draft = $this->blog->posts()->where('slug', 'production-webhook-canaries')->sole();
    $draft->update(['status' => Post::STATUS_DRAFT]);

    $otherBlog = $this->blog->replicate();
    $otherBlog->slug = 'other-blog';
    $otherBlog->save();
    $otherPost = $this->post->replicate();
    $otherPost->blog_id = $otherBlog->id;
    $otherPost->cover_url = '/other-cover.jpg';
    $otherPost->save();

    $expected = $this->blog->posts()->published()->pluck('slug')
        ->mapWithKeys(fn (string $slug) => [$slug => '/blog/covers/'.$slug.'.jpg'])
        ->all();

    for ($run = 0; $run < 2; $run++) {
        $migration->up();

        expect($this->blog->refresh()->show_post_covers)->toBeTrue()
            ->and($this->blog->posts()->published()->pluck('cover_url', 'slug')->all())->toEqual($expected)
            ->and($draft->refresh()->cover_url)->toBeNull()
            ->and($otherBlog->refresh()->show_post_covers)->toBeFalse()
            ->and($otherPost->refresh()->cover_url)->toBe('/other-cover.jpg');
    }
});

it('revises only the five primary blog bodies and can be reapplied', function () {
    $migration = require database_path('migrations/2026_12_06_000001_revise_webhook_inspector_articles.php');
    $targets = $this->blog->posts()->pluck('id', 'slug');
    $otherBlog = $this->blog->replicate();
    $otherBlog->slug = 'editorial-test';
    $otherBlog->save();
    $otherPost = $this->post->replicate();
    $otherPost->blog_id = $otherBlog->id;
    $otherPost->body = 'Other blog article';
    $otherPost->save();
    $unrelated = $this->post->replicate();
    $unrelated->slug = 'unrelated-article';
    $unrelated->body = 'Unrelated primary blog article';
    $unrelated->save();

    DB::table('posts')->whereIn('id', $targets->values())->update(['body' => 'Previously published body']);
    $before = DB::table('posts')->orderBy('id')->get()->map(fn ($row) => (array) $row)->all();
    $expected = array_map(function (array $row) use ($targets) {
        if ($targets->get($row['slug']) === $row['id']) {
            $row['body'] = file_get_contents(database_path('seeders/webhook-inspector/'.$row['slug'].'.md'));
        }

        return $row;
    }, $before);

    $migration->up();
    expect(DB::table('posts')->orderBy('id')->get()->map(fn ($row) => (array) $row)->all())->toBe($expected);
    $migration->up();
    expect(DB::table('posts')->orderBy('id')->get()->map(fn ($row) => (array) $row)->all())->toBe($expected);
});

it('leaves existing articles alone when one expected slug is missing', function () {
    $migration = require database_path('migrations/2026_12_06_000001_revise_webhook_inspector_articles.php');
    $this->blog->posts()->where('id', '<>', $this->post->id)->update(['body' => 'Previously published body']);
    DB::table('posts')->where('id', $this->post->id)->update(['slug' => 'unexpected-slug']);

    expect(fn () => $migration->up())->toThrow(RuntimeException::class, 'Expected all five');
    expect($this->blog->posts()->where('body', 'Previously published body')->count())->toBe(4);
});

it('filters by keyword, category, tag and combinations', function () {
    $this->get('/blog?q=rotation')->assertOk()->assertSee($this->post->title)
        ->assertDontSee('Run a Production Webhook Canary');
    $this->get('/blog?category=tutorials')->assertOk()->assertSee('Where did it go?')
        ->assertSee('Test Conditional Webhook Forwarding')->assertDontSee($this->post->title);
    $this->get('/blog?tag=DEBUGGING')->assertOk()->assertSee('Where did it go?')
        ->assertSee('Test Conditional Webhook Forwarding')->assertDontSee($this->post->title);
    $this->get('/blog?category=security&tag=hmac')->assertOk()->assertSee($this->post->title)
        ->assertDontSee('Where did it go?');
    $this->get('/blog/category/security')->assertOk()->assertSee($this->post->title);
    $this->get('/blog/category/missing')->assertNotFound();
    $this->get('/blog/tag/replay')->assertOk()->assertSee('Test Webhook Retries and Replay')
        ->assertDontSee($this->post->title);
});

it('paginates published articles and retains the filter on subsequent pages', function () {
    for ($i = 1; $i <= 13; $i++) {
        $this->blog->posts()->create([
            'title' => 'Pagination fixture '.$i,
            'status' => Post::STATUS_PUBLISHED,
            'tags_json' => ['sample'],
            'published_at' => now()->subSeconds($i),
        ]);
    }

    $this->get('/blog?tag=sample')->assertOk()->assertSee('Pagination fixture 12')
        ->assertDontSee('Pagination fixture 13')->assertSee('tag=sample&amp;page=2', false);
    $this->get('/blog?tag=sample&page=2')->assertOk()->assertSee('Pagination fixture 13')
        ->assertDontSee('Pagination fixture 12');
});

it('renders post metadata and negotiates Markdown while excluding drafts', function () {
    $this->get($this->postPath)->assertOk()->assertSee($this->post->title)
        ->assertSee('<h2>Verify the bytes your server received</h2>', false)
        ->assertSee('min read')->assertSee('Security')->assertSee('#hmac')
        ->assertSee('Webhook Inspector Editorial')->assertSee('name="author_name"', false)
        ->assertSee($this->post->excerpt);
    $this->get($this->postPath, ['Accept' => 'text/markdown, text/html;q=0.5'])->assertOk()
        ->assertHeader('Content-Type', 'text/markdown; charset=utf-8')->assertSee('## Verify the bytes');
    $this->get('/blog/post/unknown')->assertNotFound();
    $this->post->update(['status' => Post::STATUS_SCHEDULED, 'published_at' => now()->addDay()]);
    $this->get($this->postPath)->assertNotFound();
    $this->get($this->postPath.'.md')->assertNotFound();
});

it('validates comments and publishes or moderates them according to the blog settings', function () {
    $url = $this->postPath.'/comments';
    $this->blog->update(['comments_auto_approve' => true]);
    $this->postJson($url, ['author_email' => 'invalid'])->assertUnprocessable()
        ->assertJsonValidationErrors(['author_name', 'author_email', 'body']);
    $this->post($url, ['author_name' => 'Taylor', 'body' => 'A useful test matrix.'])
        ->assertRedirect($this->postPath);
    $this->assertDatabaseHas('comments', ['post_id' => $this->post->id, 'status' => Comment::STATUS_APPROVED]);
    $this->get($this->postPath)->assertSee('A useful test matrix.');

    $this->blog->update(['comments_auto_approve' => false]);
    $this->post($url, ['author_name' => 'Taylor', 'body' => 'Pending review.'])->assertRedirect();
    $this->post($url, ['author_name' => 'Bot', 'body' => 'Honeypot example.', 'website_honeypot' => 'filled'])->assertRedirect();
    $this->assertDatabaseHas('comments', ['body' => 'Pending review.', 'status' => Comment::STATUS_PENDING]);
    $this->assertDatabaseHas('comments', ['body' => 'Honeypot example.', 'status' => Comment::STATUS_SPAM]);
    $this->get($this->postPath)->assertDontSee('Pending review.')->assertDontSee('Honeypot example.');
    $this->blog->update(['comments_enabled' => false]);
    $this->post($url, ['author_name' => 'Taylor', 'body' => 'Closed.'])->assertForbidden();
});

it('tracks page views and ignores crawler and prefetch traffic', function () {
    $this->get('/blog', ['User-Agent' => 'Mozilla/5.0'])->assertOk();
    $this->postJson('/blog/analytics/hit', ['view_type' => 'post', 'post_id' => $this->post->id, 'path' => $this->postPath],
        ['User-Agent' => 'Mozilla/5.0', 'Referer' => 'https://external.example/article'])
        ->assertOk()->assertJson(['recorded' => true]);
    $this->assertDatabaseHas('page_views', ['view_type' => 'post', 'post_id' => $this->post->id,
        'path' => $this->postPath, 'referrer_host' => 'external.example']);
    $this->get('/blog', ['User-Agent' => 'Googlebot'])->assertOk();
    $this->postJson('/blog/analytics/hit', ['view_type' => 'index'], ['Sec-Purpose' => 'prefetch'])->assertOk();
    $this->postJson('/blog/analytics/hit', ['view_type' => 'invalid'])->assertUnprocessable();
    $this->assertDatabaseCount('page_views', 2);
});

it('renders published pages, menu links, and structured post blocks', function () {
    $page = $this->blog->pages()->create([
        'title' => 'About the editorial team', 'slug' => 'about', 'status' => 'published', 'show_in_menu' => true,
        'body' => 'We write **practical guides**.',
    ]);
    $this->blog->menuItems()->create(['label' => 'Docs', 'url' => '/docs']);
    $this->get('/blog')->assertSee('/blog/page/about');
    $this->get('/blog/page/about')->assertOk()->assertSee('<strong>practical guides</strong>', false);
    $this->postJson('/blog/analytics/hit', ['view_type' => 'page', 'page_id' => $page->id])->assertOk();
    $this->assertDatabaseHas('page_views', ['view_type' => 'page', 'page_id' => $page->id]);
    $this->get('/blog/page/unknown')->assertNotFound();

    $this->post->update(['blocks' => [
        ['type' => 'heading', 'data' => ['level' => 'h3', 'text' => 'Structured example']],
        ['type' => 'code', 'data' => ['language' => 'json', 'code' => '{"fixture":true}']],
    ]]);
    $this->get($this->postPath)->assertOk()->assertSee('<h3>Structured example</h3>', false);
    $this->get($this->postPath.'.md')->assertOk()->assertSee('### Structured example')
        ->assertSee('{"fixture":true}', false);
});

it('syndicates articles and exposes canonical links in both sitemaps', function () {
    $page = $this->blog->pages()->create(['title' => 'About', 'status' => 'published',
        'body' => '<p>Read the <strong>editorial notes</strong>.</p>']);
    foreach (['feed.xml' => 'application/rss+xml', 'atom.xml' => 'application/atom+xml'] as $feed => $type) {
        $response = $this->get('/blog/'.$feed)->assertOk()->assertHeader('Content-Type', $type.'; charset=utf-8')
            ->assertSee($this->postPath);
        expect(simplexml_load_string($response->getContent()))->toBeInstanceOf(SimpleXMLElement::class);
    }
    $json = $this->get('/blog/feed.json')->assertOk()
        ->assertHeader('Content-Type', 'application/feed+json; charset=utf-8')->assertJsonCount(5, 'items');
    foreach ($this->blog->posts as $post) {
        $json->assertJsonFragment(['title' => $post->title, 'url' => url('/blog/post/'.$post->slug)]);
    }
    $this->get('/blog/llms.txt')->assertOk()->assertSee($this->postPath.'.md')->assertSee('/blog/page/'.$page->slug);
    $this->get('/blog/llms-full.txt')->assertOk()->assertSee('## Verify the bytes')->assertSee('**editorial notes**');
    $this->get($this->postPath.'.md')->assertOk()->assertHeader('Content-Type', 'text/markdown; charset=utf-8')
        ->assertSee('published_at:')->assertSee('## Verify the bytes');
    $response = $this->get('/sitemap.xml')->assertOk()->assertSee(url('/blog').'</loc>', false);
    foreach ($this->blog->posts as $post) {
        $response->assertSee('/blog/post/'.$post->slug);
    }
    $this->get('/blog/sitemap.xml')->assertOk()->assertSee('/blog/category/security')->assertSee('/blog/page/about');
});
