@extends('layouts.blog')

@php
    $theme = $blog->resolvedTheme();
    $seoTitle = $post->seo_title ?: ($post->title . ' — ' . $blog->name);
    $seoDesc = $post->seo_description ?: ($post->excerpt ?: ($blog->seo_description ?: ''));
    $isMissingGuide = $blog->slug === \App\Models\Blog::PRIMARY_SLUG && $post->slug === \App\Models\Blog::MISSING_WEBHOOK_GUIDE;
    $coverImage = $isMissingGuide ? null : $post->coverImageUrl();
    $ogImage = $isMissingGuide ? url('/blog/debugging-webhook-captures.svg') : ($coverImage ?: $blog->seo_image_url);
    $hasBlocks = !empty($post->blocks);
    $sources = $post->normalizedSources();
@endphp

@section('title', $seoTitle)
@if($seoDesc !== '')
    @section('meta_description', $seoDesc)
    @section('og_description', $seoDesc)
@endif
@section('og_title', $seoTitle)
@if($ogImage)
    @section('og_image', $coverImage && str_starts_with($coverImage, '/') && !str_starts_with($coverImage, '//') ? url($coverImage) : $ogImage)
@endif
@section('canonical_url', $post->canonical_url ?: $blog->publicUrl('post', $post->slug))
@if($blog->noindex)
    @section('robots', 'noindex,nofollow')
@endif

@push('head')
@if(empty($isPreview))
    @include('blog._feed-links')
    <link rel="alternate" type="text/markdown" href="{{ $blog->publicUrl('post.md', $post->slug) }}">
    @php
        $author = $blog->owner?->name;
        $structuredData = array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'BlogPosting',
            'headline' => $post->title,
            'description' => $seoDesc ?: null,
            'url' => $post->canonical_url ?: $blog->publicUrl('post', $post->slug),
            'datePublished' => $post->published_at?->toAtomString(),
            'dateModified' => $post->updated_at?->toAtomString(),
            'image' => $ogImage,
            'author' => $author ? ['@type' => 'Person', 'name' => $author] : null,
            'publisher' => ['@type' => 'Organization', 'name' => $blog->name],
        ], fn ($value) => $value !== null);

        if ($sources !== []) {
            $structuredData['citation'] = array_map(fn (array $source) => array_filter([
                '@type' => 'CreativeWork',
                'name' => $source['title'],
                'url' => $source['url'],
                'publisher' => isset($source['publisher']) ? ['@type' => 'Organization', 'name' => $source['publisher']] : null,
                'description' => $source['excerpt'] ?? null,
            ], fn ($value) => $value !== null), $sources);
        }
    @endphp
    <script type="application/ld+json">@json($structuredData)</script>
@endif
@endpush

@section('content')
@include('blog._theme')
<div class="container article-page">
    <nav class="reading-column blog-nav" aria-label="Blog navigation">
        <a class="all-posts" href="{{ $blog->publicUrl('index') }}">&larr; All posts</a>
        @foreach($menuPages as $menuPage)
            <a href="{{ $blog->publicUrl('page', $menuPage->slug) }}">{{ $menuPage->title }}</a>
        @endforeach
        @foreach($blog->menuItems as $item)
            <a href="{{ $item->url }}" @if($item->open_in_new_tab) target="_blank" rel="noopener noreferrer" @endif>{{ $item->label }}</a>
        @endforeach
    </nav>
    @if(!empty($isPreview))
        <div class="reading-column preview-banner">{{ $post->isLive() ? 'Published post preview' : (\App\Models\Post::statuses()[$post->status] ?? 'Post').' preview. This post is private.' }}</div>
    @endif
    <article class="article-body reading-column">
        <h1>{{ $post->title }}</h1>
        <div class="meta" style="margin-bottom:0.75rem;">
            @if($post->category)
                <a href="{{ $blog->publicUrl('category', $post->category->slug) }}" class="badge">{{ $post->category->name }}</a>
            @endif
            @if($post->published_at)
                <span>{{ $post->isLive() ? 'Published' : 'Publication scheduled for' }} {{ $post->published_at->format('F j, Y') }}</span>
            @endif
            @if($theme['show_reading_time'])
                <span>{{ $post->readingTimeMinutes() }} min read</span>
            @endif
            @if($sources)
                <a href="#sources" class="badge post-sources-link">{{ count($sources) }} {{ Str::plural('source', count($sources)) }}</a>
            @endif
        </div>
        <div class="article-tools">
            @include('blog._tag-pills')
            @if(empty($isPreview))
                <details class="post-toolbar">
                    <summary class="btn btn-outline">Markdown</summary>
                    <div class="post-export-options">
                        <button type="button" class="btn btn-outline" id="copy-markdown" hidden>Copy as Markdown</button>
                        <a class="btn btn-outline" id="view-markdown" href="{{ $blog->publicUrl('post.md', $post->slug) }}">View .md</a>
                        <a class="btn btn-outline" href="{{ $blog->publicUrl('llms') }}">llms.txt</a>
                        <span id="copy-markdown-status" role="status"></span>
                    </div>
                </details>
                <script>
                    (() => {
                        const copy = document.getElementById('copy-markdown');
                        const status = document.getElementById('copy-markdown-status');
                        const markdown = document.getElementById('view-markdown');
    
                        copy.hidden = false;
                        copy.addEventListener('click', async () => {
                            copy.disabled = true;
                            status.textContent = '';
                            try {
                                const response = await fetch(markdown.href);
                                if (!response.ok) throw new Error('Markdown export unavailable');
                                await navigator.clipboard.writeText(await response.text());
                                status.textContent = 'Copied!';
                            } catch {
                                status.textContent = 'Could not copy. Open View .md to copy the Markdown.';
                            } finally {
                                copy.disabled = false;
                            }
                        });
                    })();
                </script>
            @endif
        </div>
        @if($theme['show_post_covers'] && $coverImage)
            <img src="{{ $coverImage }}" alt="{{ $post->coverMedia?->alt ?: $post->title }}" class="post-cover post-cover-full">
        @endif
        <div class="article-content">
            @if($hasBlocks)
                @include('blog._blocks')
            @else
                {!! \Illuminate\Support\Str::markdown($post->body ?? '', ['html_input' => 'strip', 'allow_unsafe_links' => false]) !!}
            @endif
        </div>

        @if($sources)
            <section id="sources" class="post-sources-card" aria-labelledby="post-sources-heading">
                <header>
                    <h2 id="post-sources-heading">Sources &amp; References</h2>
                    <span class="badge" aria-hidden="true">{{ count($sources) }}</span>
                </header>
                <ol role="list">
                    @foreach($sources as $source)
                        <li>
                            <span class="post-source-index" aria-hidden="true">[{{ $loop->iteration }}]</span>
                            <div>
                                <a class="post-source-title" href="{{ $source['url'] }}" target="_blank" rel="noopener noreferrer">{{ $source['title'] }}</a>
                                <div class="post-source-meta">
                                    <span>{{ parse_url($source['url'], PHP_URL_HOST) }}</span>
                                    @isset($source['publisher'])
                                        <span>{{ $source['publisher'] }}</span>
                                    @endisset
                                    @isset($source['accessed_at'])
                                        <span>Accessed {{ $source['accessed_at'] }}</span>
                                    @endisset
                                </div>
                                @isset($source['excerpt'])
                                    <blockquote>{{ $source['excerpt'] }}</blockquote>
                                @endisset
                            </div>
                        </li>
                    @endforeach
                </ol>
            </section>
        @endif
    </article>

    @if(isset($relatedPosts) && $relatedPosts->isNotEmpty())
        <section class="reading-column related-posts" aria-labelledby="related-posts-heading">
            <h2 id="related-posts-heading">Related Posts</h2>
            <div class="post-list">
                @foreach($relatedPosts as $relatedPost)
                    <article class="card">
                        <h3><a href="{{ $blog->publicUrl('post', $relatedPost->slug) }}">{{ $relatedPost->title }}</a></h3>
                        @if($relatedPost->excerpt)
                            <p>{{ $relatedPost->excerpt }}</p>
                        @endif
                        <div class="meta">
                            @if($relatedPost->published_at)
                                <time datetime="{{ $relatedPost->published_at->toDateString() }}">{{ $relatedPost->published_at->format('M j, Y') }}</time>
                            @endif
                            @if($theme['show_reading_time'])
                                <span>{{ $relatedPost->readingTimeMinutes() }} min read</span>
                            @endif
                        </div>
                    </article>
                @endforeach
            </div>
        </section>
    @endif

    @if($blog->comments_enabled)
        <section class="reading-column comments-section" aria-label="Comments">
            <h2>Comments ({{ $comments->count() }})</h2>

            @if(session('comment_status'))
                <div class="alert alert-success">{{ session('comment_status') }}</div>
            @endif

            @if($errors->any())
                <div class="alert alert-error">{{ $errors->first() }}</div>
            @endif

            @if($comments->isEmpty())
                <p style="color:var(--muted);">No comments yet. Be the first to share your thoughts.</p>
            @else
                <div class="comment-list">
                    @foreach($comments as $comment)
                        <div class="card comment-card">
                            <div class="meta">
                                <strong>{{ $comment->author_name }}</strong>
                                <span>{{ $comment->created_at->format('M j, Y') }}</span>
                            </div>
                            <p style="margin:0.5rem 0 0;white-space:pre-line;">{{ $comment->body }}</p>
                        </div>
                    @endforeach
                </div>
            @endif

            <div class="card" style="margin-top:1.5rem;">
                <h3>Leave a Comment</h3>
                <form method="POST" action="{{ $blog->publicUrl('post.comments.store', $post->slug) }}">
                    @csrf
                    <div style="position:absolute;left:-9999px;opacity:0;" aria-hidden="true">
                        <label for="website_honeypot">Website</label>
                        <input id="website_honeypot" type="text" name="website_honeypot" tabindex="-1" autocomplete="off">
                    </div>
                    <div class="field">
                        <label for="author_name">Name</label>
                        <input id="author_name" type="text" name="author_name" value="{{ old('author_name') }}" required maxlength="80">
                    </div>
                    <div class="field">
                        <label for="author_email">Email (optional, never shown publicly)</label>
                        <input id="author_email" type="email" name="author_email" value="{{ old('author_email') }}" maxlength="191">
                    </div>
                    <div class="field">
                        <label for="comment_body">Comment</label>
                        <textarea id="comment_body" name="body" rows="4" required maxlength="3000">{{ old('body') }}</textarea>
                    </div>
                    <button type="submit" class="btn btn-primary">Post Comment</button>
                </form>
            </div>
        </section>
    @endif
</div>
</div>
@endsection
