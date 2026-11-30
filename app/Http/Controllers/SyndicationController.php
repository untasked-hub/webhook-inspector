<?php

namespace App\Http\Controllers;

use App\Models\Blog;
use App\Models\Page;
use App\Models\Post;
use App\Services\MarkdownExportService;
use DOMDocument;
use DOMElement;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\Response;

class SyndicationController extends Controller
{
    public function __construct(private readonly MarkdownExportService $markdown) {}

    public function llms(Blog $blog): Response
    {
        return $this->text($this->markdown->renderLlmsTxt($blog, $this->posts($blog), $this->pages($blog)));
    }

    public function llmsFull(Blog $blog): Response
    {
        return $this->text($this->markdown->renderLlmsFullTxt($blog, $this->posts($blog), $this->pages($blog)));
    }

    public function postMarkdown(Blog $blog, string $postSlug): Response
    {
        abort_unless($blog->is_published, 404);

        $post = $blog->posts()->published()->where('slug', $postSlug)->firstOrFail();

        return $this->text($this->markdown->renderPostMarkdown($blog, $post), 'text/markdown');
    }

    public function rss(Blog $blog): Response
    {
        $posts = $this->posts($blog);
        $xml = new DOMDocument('1.0', 'UTF-8');
        $rss = $xml->appendChild($xml->createElement('rss'));
        $rss->setAttribute('version', '2.0');
        $channel = $rss->appendChild($xml->createElement('channel'));
        $this->element($channel, 'title', $blog->name);
        $this->element($channel, 'link', $blog->publicUrl('index'));
        $this->element($channel, 'description', $this->description($blog));

        foreach ($posts as $post) {
            $url = $blog->publicUrl('post', $post->slug);
            $item = $channel->appendChild($xml->createElement('item'));
            $this->element($item, 'title', $post->title);
            $this->element($item, 'link', $url);
            $this->element($item, 'guid', $url);
            $this->element($item, 'description', $post->excerpt ?: $this->markdown->postBody($blog, $post));
            if ($post->published_at) {
                $this->element($item, 'pubDate', $post->published_at->toRssString());
            }
            foreach ($this->markdown->categories($blog, $post) as $category) {
                $this->element($item, 'category', $category);
            }
        }

        return $this->text($xml->saveXML(), 'application/rss+xml');
    }

    public function atom(Blog $blog): Response
    {
        $posts = $this->posts($blog);
        $xml = new DOMDocument('1.0', 'UTF-8');
        $feed = $xml->appendChild($xml->createElementNS('http://www.w3.org/2005/Atom', 'feed'));
        $this->element($feed, 'id', $blog->publicUrl('index'));
        $this->element($feed, 'title', $blog->name);
        $this->element($feed, 'updated', ($posts->max('updated_at') ?? $blog->updated_at)->toAtomString());
        $author = $feed->appendChild($xml->createElement('author'));
        $this->element($author, 'name', $blog->name);
        $link = $feed->appendChild($xml->createElement('link'));
        $link->setAttribute('rel', 'self');
        $link->setAttribute('href', $blog->publicUrl('feed.atom'));

        foreach ($posts as $post) {
            $url = $blog->publicUrl('post', $post->slug);
            $entry = $feed->appendChild($xml->createElement('entry'));
            $this->element($entry, 'id', $url);
            $this->element($entry, 'title', $post->title);
            $entry->appendChild($xml->createElement('link'))->setAttribute('href', $url);
            $this->element($entry, 'updated', $post->updated_at->toAtomString());
            $this->element($entry, 'summary', $post->excerpt ?: $this->markdown->postBody($blog, $post));
        }

        return $this->text($xml->saveXML(), 'application/atom+xml');
    }

    public function jsonFeed(Blog $blog): Response
    {
        $posts = $this->posts($blog);

        return response()->json([
            'version' => 'https://jsonfeed.org/version/1.1',
            'title' => $blog->name,
            'home_page_url' => $blog->publicUrl('index'),
            'feed_url' => $blog->publicUrl('feed.json'),
            'description' => $this->description($blog),
            'items' => $posts->map(function (Post $post) use ($blog) {
                $url = $blog->publicUrl('post', $post->slug);

                return array_filter([
                    'id' => $url,
                    'url' => $url,
                    'title' => $post->title,
                    'content_text' => $this->markdown->postBody($blog, $post),
                    'summary' => $post->excerpt,
                    'date_published' => $post->published_at?->toAtomString(),
                    'date_modified' => $post->updated_at?->toAtomString(),
                    'tags' => $this->markdown->categories($blog, $post),
                    '_untasked_sources' => $post->normalizedSources() ?: null,
                ], fn ($value) => $value !== null);
            }),
        ], 200, ['Content-Type' => 'application/feed+json; charset=utf-8']);
    }

    public function blogSitemap(Blog $blog): Response
    {
        abort_unless($blog->is_published, 404);

        return $this->sitemapDocument(collect([$blog->publicUrl('index')])
            ->concat($blog->categories->map(fn ($category) => $blog->publicUrl('category', $category->slug)))
            ->concat($this->posts($blog)->map(fn (Post $post) => $blog->publicUrl('post', $post->slug)))
            ->concat($this->pages($blog)->map(fn (Page $page) => $blog->publicUrl('page', $page->slug))));
    }

    private function posts(Blog $blog): Collection
    {
        abort_unless($blog->is_published, 404);

        return $blog->posts()->published()->with(['category', 'mediaItems'])
            ->orderByRaw('CASE WHEN published_at IS NULL THEN 1 ELSE 0 END')
            ->latest('published_at')->latest('id')->get();
    }

    private function pages(Blog $blog): Collection
    {
        return $blog->pages()->where('status', Page::STATUS_PUBLISHED)->orderBy('sort_order')->orderBy('id')->get();
    }

    private function description(Blog $blog): string
    {
        return $blog->tagline ?: $blog->seo_description ?: $blog->description ?: $blog->name;
    }

    private function sitemapDocument(Collection $urls): Response
    {
        $xml = new DOMDocument('1.0', 'UTF-8');
        $root = $xml->appendChild($xml->createElementNS('http://www.sitemaps.org/schemas/sitemap/0.9', 'urlset'));
        foreach ($urls as $url) {
            $entry = $root->appendChild($xml->createElement('url'));
            $this->element($entry, 'loc', $url);
        }

        return $this->text($xml->saveXML(), 'application/xml');
    }

    private function element(DOMElement $parent, string $name, string $value): void
    {
        $xml = $parent->ownerDocument;
        $element = $parent->appendChild($xml->createElement($name));
        $element->appendChild($xml->createTextNode(preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $value) ?? ''));
    }

    private function text(string $body, string $type = 'text/plain'): Response
    {
        return response($body, 200, ['Content-Type' => $type.'; charset=utf-8']);
    }
}
