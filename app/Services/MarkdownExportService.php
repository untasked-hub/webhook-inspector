<?php

namespace App\Services;

use App\Models\Blog;
use App\Models\Page;
use App\Models\Post;
use Illuminate\Support\Collection;

class MarkdownExportService
{
    public function renderPostMarkdown(Blog $blog, Post $post): string
    {
        $metadata = [
            'title' => $post->title,
            'slug' => $post->slug,
            'blog' => $blog->name,
            'author' => $blog->owner?->name,
            'published_at' => $post->published_at?->toAtomString(),
            'updated_at' => $post->updated_at?->toAtomString(),
            'categories' => $this->categories($blog, $post),
            'url' => $post->canonical_url ?: $blog->publicUrl('post', $post->slug),
            'excerpt' => $post->excerpt,
        ];

        if ($count = $post->sourcesCount()) {
            $metadata['sources_count'] = $count;
        }

        // JSON scalars and flow sequences also work as quoted YAML values.
        $frontmatter = collect($metadata)->map(
            fn ($value, $key) => $key.': '.json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR)
        )->implode("\n");

        return "---\n".$frontmatter."\n---\n\n".$this->postDocument($blog, $post);
    }

    public function postBody(Blog $blog, Post $post): string
    {
        if (empty($post->blocks)) {
            return $this->bodyMarkdown($post->body);
        }

        $media = $post->mediaItems->where('user_id', $blog->user_id)->keyBy('id');

        return $this->blocksMarkdown($post->blocks, $media);
    }

    private function blocksMarkdown(array $blocks, Collection $media): string
    {
        return collect($blocks)->filter(fn ($block) => is_array($block))->map(function ($block) use ($media) {
            $data = $block['data'] ?? $block;
            $text = (string) ($data['text'] ?? $data['content'] ?? '');

            return match ($block['type'] ?? '') {
                'heading' => str_repeat('#', match ((string) ($data['level'] ?? 'h2')) {
                    'h1', '1' => 1,
                    'h3', '3' => 3,
                    'h4', '4' => 4,
                    'h5', '5' => 5,
                    'h6', '6' => 6,
                    default => 2,
                }).' '.$this->label($text),
                'paragraph', 'text' => $text,
                'rich_text' => $this->bodyMarkdown($text),
                'code' => $this->code((string) ($data['code'] ?? $text), (string) ($data['language'] ?? '')),
                'quote' => $this->quote($text.(!empty($data['cite']) ? "\n\n— ".$data['cite'] : '')),
                'callout' => $this->quote(trim(($data['title'] ?? '')."\n\n".$text)),
                'divider' => '---',
                'columns' => trim(($data['left'] ?? '')."\n\n".($data['right'] ?? '')),
                'image' => $this->blockImage($data, $media),
                'list' => $this->listMarkdown((array) ($data['items'] ?? []), (bool) ($data['ordered'] ?? (($data['style'] ?? '') === 'ordered'))),
                default => '',
            };
        })->filter(fn ($block) => trim($block) !== '')->implode("\n\n");
    }

    public function categories(Blog $blog, Post $post): array
    {
        return $post->category && (int) $post->category->blog_id === (int) $blog->id ? [$post->category->name] : [];
    }

    public function renderPageMarkdown(Blog $blog, Page $page): string
    {
        $body = empty($page->blocks)
            ? $this->bodyMarkdown($page->body)
            : $this->blocksMarkdown($page->blocks, \App\Models\MediaItem::query()
                ->where('user_id', $blog->user_id)
                ->whereIn('id', collect($page->blocks)->pluck('data.media_item_id')->filter()->unique())
                ->get()->keyBy('id'));

        return '# '.$this->label($page->title)."\n\n".$body."\n";
    }

    public function renderLlmsTxt(Blog $blog, Collection $posts, Collection $pages): string
    {
        $lines = ['# '.$this->label($blog->name)];
        if ($description = $this->label($blog->tagline ?: $blog->seo_description ?: '')) {
            $lines[] = "\n> ".$description;
        }

        $lines[] = "\n## Posts\n";
        foreach ($posts as $post) {
            $excerpt = $this->label($post->excerpt ?? '');
            $lines[] = '- '.$this->link($post->title, $blog->publicUrl('post.md', $post->slug)).($excerpt !== '' ? ': '.$excerpt : '');
        }

        $lines[] = "\n## Pages\n";
        foreach ($pages as $page) {
            $lines[] = '- '.$this->link($page->title, $blog->publicUrl('page', $page->slug));
        }

        $lines[] = "\n## Feeds & Sitemaps\n";
        foreach (['llms-full.txt' => 'blog.llms_full', 'feed.xml' => 'blog.feed.xml', 'feed.json' => 'blog.feed.json', 'sitemap.xml' => 'blog.sitemap'] as $label => $route) {
            $lines[] = '- '.$this->link($label, $blog->publicUrl(substr($route, 5)));
        }

        return implode("\n", $lines)."\n";
    }

    public function renderLlmsFullTxt(Blog $blog, Collection $posts, Collection $pages): string
    {
        return collect(['# '.$this->label($blog->name)])
            ->concat($posts->map(fn (Post $post) => $this->postDocument($blog, $post)))
            ->concat($pages->map(fn (Page $page) => $this->renderPageMarkdown($blog, $page)))
            ->map(fn (string $document) => rtrim($document))
            ->implode("\n\n---\n\n")."\n";
    }

    private function postDocument(Blog $blog, Post $post): string
    {
        $document = '# '.$this->label($post->title)."\n\n".$this->postBody($blog, $post);
        $sources = $post->normalizedSources();
        if ($sources === []) {
            return $document."\n";
        }

        $lines = ['## Sources & References', ''];
        foreach ($sources as $index => $source) {
            $number = ($index + 1).'. ';
            $url = strtr($source['url'], ['<' => '%3C', '>' => '%3E', '\\' => '%5C', '&' => '&amp;']);
            $line = $number.$this->link($this->citationText($source['title']), $url);
            if (isset($source['publisher'])) {
                $line .= '  '.$this->citationText($source['publisher']);
            }
            if (isset($source['accessed_at'])) {
                $line .= ' (accessed '.$this->citationText($source['accessed_at']).')';
            }
            $lines[] = $line;

            if (isset($source['excerpt'])) {
                $lines[] = str_repeat(' ', strlen($number)).'> '.$this->citationText($source['excerpt']);
            }
        }

        return rtrim($document)."\n\n".implode("\n", $lines)."\n";
    }

    private function citationText(string $text): string
    {
        return strtr($this->label($text), [
            '&' => '&amp;', '<' => '&lt;', '>' => '&gt;', '*' => '&#42;',
            '_' => '&#95;', '`' => '&#96;', '~' => '&#126;',
        ]);
    }

    private function label(string $text): string
    {
        return trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
    }

    private function link(string $text, string $url): string
    {
        return '['.str_replace(['\\', '[', ']'], ['\\\\', '\\[', '\\]'], $this->label($text)).']('
            .str_replace([' ', '(', ')'], ['%20', '%28', '%29'], $url).')';
    }

    private function blockImage(array $data, Collection $media): string
    {
        $item = $media->get((int) ($data['media_item_id'] ?? 0));
        $url = $item?->publicUrl() ?? ($data['url'] ?? $data['src'] ?? '');
        $caption = $data['caption'] ?? '';

        return $url === '' ? '' : '!'.$this->link($item?->alt ?: ($data['alt'] ?? $caption), $url)
            .($caption !== '' ? "\n\n".$caption : '');
    }

    private function quote(string $text): string
    {
        return '> '.str_replace("\n", "\n> ", str_replace(["\r\n", "\r"], "\n", $text));
    }

    private function code(string $text, string $language = ''): string
    {
        preg_match_all('/`+/', $text, $runs);
        $fence = str_repeat('`', max(3, max([0, ...array_map('strlen', $runs[0])]) + 1));

        return $fence.preg_replace('/[^a-zA-Z0-9_+-]/', '', $language)."\n".rtrim($text, "\r\n")."\n".$fence;
    }

    private function listMarkdown(array $items, bool $ordered): string
    {
        return collect(array_values($items))->map(function ($item, $index) use ($ordered) {
            $text = trim((string) (is_array($item) ? ($item['text'] ?? '') : $item));
            $marker = $ordered ? ($index + 1).'. ' : '- ';

            return $marker.str_replace("\n", "\n".str_repeat(' ', strlen($marker)), $text);
        })->implode("\n");
    }

    private function bodyMarkdown(?string $body): string
    {
        $body = trim($body ?? '');
        if (!preg_match('/<\/?[a-z][a-z0-9]*[\s\/>]/i', $body)) {
            return $body;
        }

        $document = \Dom\HTMLDocument::createFromString($body, LIBXML_NOERROR, 'UTF-8');

        return $document->body ? trim($this->htmlChildren($document->body)) : '';
    }

    private function htmlChildren(\Dom\Node $node): string
    {
        $markdown = '';
        foreach ($node->childNodes as $child) {
            if ($child instanceof \Dom\Text) {
                $markdown .= preg_replace('/[ \t\r\n]+/', ' ', $child->textContent);
                continue;
            }
            if (!$child instanceof \Dom\Element) {
                continue;
            }

            $tag = $child->localName;
            $content = $this->htmlChildren($child);
            $text = trim($content);

            $markdown .= match ($tag) {
                'script', 'style', 'template' => '',
                'h1', 'h2', 'h3', 'h4', 'h5', 'h6' => "\n\n".str_repeat('#', (int) $tag[1]).' '.$text."\n\n",
                'p', 'div', 'section', 'figure', 'figcaption' => "\n\n".$text."\n\n",
                'strong', 'b' => '**'.$text.'**',
                'em', 'i' => '*'.$text.'*',
                's', 'del', 'strike' => '~~'.$text.'~~',
                'a' => $child->getAttribute('href') ? $this->link($text, $child->getAttribute('href')) : $content,
                'img' => $child->getAttribute('src') ? '!'.$this->link($child->getAttribute('alt') ?? '', $child->getAttribute('src')) : '',
                'br' => "  \n",
                'hr' => "\n\n---\n\n",
                'blockquote' => "\n\n".$this->quote($text)."\n\n",
                'code' => '`'.str_replace('`', '\\`', $child->textContent).'`',
                'pre' => "\n\n".$this->code($child->textContent)."\n\n",
                'ul', 'ol' => "\n\n".$this->listMarkdown(collect(iterator_to_array($child->childNodes))
                    ->filter(fn ($item) => $item instanceof \Dom\Element && $item->localName === 'li')
                    ->map(fn ($item) => $this->htmlChildren($item))->all(), $tag === 'ol')."\n\n",
                default => $content,
            };
        }

        return $markdown;
    }
}
