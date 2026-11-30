@php
    $image = $featured ? '/blog/debugging-webhook-captures.svg' : ($theme['show_post_covers'] ? $post->coverImageUrl() : null);
    $imageAlt = $featured
        ? 'The capture endpoint returns HTTP 202 to the sender. The handler returns HTTP 415 during forwarding.'
        : ($post->coverMedia?->alt ?: $post->title);
    $heading = $featured ? 'h2' : 'h3';
@endphp
<article @class(['card post-card', 'lead-story' => $featured, 'has-image' => $image])>
    @if($image)
        <img src="{{ $image }}" alt="{{ $imageAlt }}" class="post-cover" @unless($featured) loading="lazy" @endunless>
    @endif
    <div class="post-card-content">
        <div class="meta">
            @if($post->category)
                <a href="{{ $blog->publicUrl('category', $post->category->slug) }}" class="badge">{{ $post->category->name }}</a>
            @endif
            @if($post->published_at)
                <time datetime="{{ $post->published_at->toDateString() }}">{{ $post->published_at->format('M j, Y') }}</time>
            @endif
            @if($theme['show_reading_time'])
                <span>{{ $post->readingTimeMinutes() }} min read</span>
            @endif
        </div>
        <{{ $heading }}><a href="{{ $blog->publicUrl('post', $post->slug) }}">{{ $post->title }}</a></{{ $heading }}>
        @if($post->excerpt)
            <p>{{ $post->excerpt }}</p>
        @endif
        @include('blog._tag-pills')
        @if($featured)
            <a class="lead-link" href="{{ $blog->publicUrl('post', $post->slug) }}">Read the guide &rarr;</a>
        @endif
    </div>
</article>
