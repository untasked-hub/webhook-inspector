@if($post->tags !== [])
    <div class="category-pills" aria-label="Post tags">
        @foreach($post->tags as $tag)
            <a class="pill" href="{{ $blog->publicUrl('tag', $tag) }}">#{{ $tag }}</a>
        @endforeach
    </div>
@endif
