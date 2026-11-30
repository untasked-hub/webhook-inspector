@extends('layouts.blog')

@php
    $theme = $blog->resolvedTheme();
    $seoTitle = $page->seo_title ?: ($page->title . ' — ' . $blog->name);
    $seoDesc = $page->seo_description ?: ($blog->seo_description ?: '');
@endphp

@section('title', $seoTitle)
@if($seoDesc !== '')
    @section('meta_description', $seoDesc)
    @section('og_description', $seoDesc)
@endif
@section('og_title', $seoTitle)
@if($blog->seo_image_url)
    @section('og_image', $blog->seo_image_url)
@endif
@if($blog->noindex)
    @section('robots', 'noindex,nofollow')
@endif

@push('head')
@include('blog._feed-links')
@endpush

@section('content')
@include('blog._theme')
<div class="blog-banner header-{{ $theme['header_style'] }}">
    <div class="container">
        <div class="blog-banner-identity">
            <h1><a href="{{ $blog->publicUrl('index') }}" style="color:inherit;text-decoration:none;">{{ $blog->name }}</a></h1>
            @if($blog->tagline)
                <p class="blog-tagline">{{ $blog->tagline }}</p>
            @endif
        </div>
        <nav class="blog-nav" aria-label="Blog navigation">
            <a href="{{ $blog->publicUrl('index') }}">&larr; Home</a>
            @foreach($menuPages as $menuPage)
                <a href="{{ $blog->publicUrl('page', $menuPage->slug) }}">{{ $menuPage->title }}</a>
            @endforeach
            @foreach($blog->menuItems as $item)
                <a href="{{ $item->url }}" @if($item->open_in_new_tab) target="_blank" rel="noopener noreferrer" @endif>{{ $item->label }}</a>
            @endforeach
        </nav>
    </div>
</div>

<div class="container">
    <article class="article-body">
        <h1>{{ $page->title }}</h1>
        <div class="article-content">
            @if (!empty($page->blocks))
                @include('blog._blocks', ['post' => $page])
            @else
                {!! \Illuminate\Support\Str::markdown($page->body ?? '', ['html_input' => 'strip', 'allow_unsafe_links' => false]) !!}
            @endif
        </div>
    </article>
</div>
</div>
@endsection
