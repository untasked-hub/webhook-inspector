@php
    $blocks = is_array($post->blocks) ? $post->blocks : [];
    $imageIds = collect($blocks)
        ->filter(fn ($block) => is_array($block) && ($block['type'] ?? '') === 'image')
        ->map(fn ($block) => $block['data']['media_item_id'] ?? $block['media_item_id'] ?? null)
        ->filter()
        ->map(fn ($id) => (int) $id)
        ->unique()
        ->values()
        ->all();
    $mediaById = $imageIds === []
        ? collect()
        : \App\Models\MediaItem::query()->where('user_id', $blog->user_id)->whereIn('id', $imageIds)->get()->keyBy('id');
@endphp
@foreach($blocks as $block)
    @php
        $type = $block['type'] ?? '';
        $data = $block['data'] ?? $block;
        // One column: every block renders full width, regardless of legacy position values.
        $position = 'full';
    @endphp
    <div class="block block-{{ $type }} block-pos-{{ $position }}">
        @switch($type)
            @case('paragraph')
                <p>{!! nl2br(e($data['text'] ?? '')) !!}</p>
                @break
            @case('heading')
                @php $level = in_array($data['level'] ?? 'h2', ['h2', 'h3', 'h4'], true) ? ($data['level'] ?? 'h2') : 'h2'; @endphp
                <{{ $level }}>{{ $data['text'] ?? '' }}</{{ $level }}>
                @break
            @case('image')
                @php
                    $mediaId = isset($data['media_item_id']) ? (int) $data['media_item_id'] : 0;
                    $media = $mediaId > 0 ? $mediaById->get($mediaId) : null;
                    $url = $data['url'] ?? null;
                @endphp
                @if($media || \App\Support\AgentContentInput::isSafeUrl($url))
                    <figure>
                        <img src="{{ $media?->publicUrl() ?? $url }}" alt="{{ $media?->alt ?: ($data['alt'] ?? $data['caption'] ?? $post->title) }}" loading="lazy">
                        @if(!empty($data['caption']))
                            <figcaption>{{ $data['caption'] }}</figcaption>
                        @endif
                    </figure>
                @endif
                @break
            @case('quote')
                <blockquote>
                    <p>{!! nl2br(e($data['text'] ?? '')) !!}</p>
                    @if(!empty($data['cite']))
                        <cite>&mdash; {{ $data['cite'] }}</cite>
                    @endif
                </blockquote>
                @break
            @case('code')
                <pre><code>{{ $data['code'] ?? '' }}</code></pre>
                @break
            @case('divider')
                <hr>
                @break
            @case('columns')
                @php $ratio = $data['ratio'] ?? '50-50'; @endphp
                <div class="block-columns ratio-{{ $ratio }}">
                    <div class="block-col">{!! nl2br(e($data['left'] ?? '')) !!}</div>
                    <div class="block-col">{!! nl2br(e($data['right'] ?? '')) !!}</div>
                </div>
                @break
        @endswitch
    </div>
@endforeach
