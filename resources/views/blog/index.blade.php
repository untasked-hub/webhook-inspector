@extends('layouts.blog')

@php
    $theme = $blog->resolvedTheme();
    $searchQuery = $searchQuery ?? '';
    $activeTag = $activeTag ?? null;
    $seoTitle = $activeTag !== null
        ? ('#' . $activeTag . ' — ' . $blog->name)
        : ($activeCategory
        ? ($activeCategory->name . ' — ' . ($blog->seo_title ?: $blog->name))
        : ($blog->seo_title ?: ($blog->name . ' — UntaskedBlog')));
    $seoDesc = $blog->seo_description ?: ($blog->tagline ?: $blog->description ?: '');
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
@if(!$activeCategory)
    @include('blog._feed-links')
@endif
<style>
    .blog-search { display: flex; flex-wrap: wrap; align-items: center; gap: 0.75rem; margin-bottom: 1.25rem; }
    .blog-search .field { flex: 1 1 12rem; min-width: 0; margin: 0; }
    .search-summary { margin-bottom: 1rem; }
    .archive-pagination { display: flex; flex-wrap: wrap; align-items: center; gap: 1rem; margin-top: 1.5rem; }
</style>
@endpush

@section('content')
@include('blog._theme')
<div class="blog-banner blog-index-banner header-{{ $theme['header_style'] }}">
    <div class="container">
        <div class="blog-banner-identity">
            <h1><a href="{{ $blog->publicUrl('index') }}" style="color:inherit;text-decoration:none;">{{ $blog->name }}</a></h1>
            @if($blog->tagline)
                <p class="blog-tagline">{{ $blog->tagline }}</p>
            @endif
        </div>
        @if($menuPages->isNotEmpty() || $blog->menuItems->isNotEmpty())
            <nav class="blog-nav" aria-label="Blog navigation">
                @foreach($menuPages as $menuPage)
                    <a href="{{ $blog->publicUrl('page', $menuPage->slug) }}">{{ $menuPage->title }}</a>
                @endforeach
                @foreach($blog->menuItems as $item)
                    <a href="{{ $item->url }}" @if($item->open_in_new_tab) target="_blank" rel="noopener noreferrer" @endif>{{ $item->label }}</a>
                @endforeach
            </nav>
        @endif
    </div>
</div>

<section class="section layout-{{ $theme['layout'] }}">
    <div class="container">
        @if($activeCategory)
            <h2 class="section-title">Category: {{ $activeCategory->name }}</h2>
        @endif
        @if($activeTag !== null)
            <h2 class="section-title">Tagged: #{{ $activeTag }}</h2>
            <p><a href="{{ $blog->publicUrl('index') }}">All posts</a></p>
        @endif
        @if($searchQuery !== '')
            <p class="card search-summary">{{ $posts->total() }} {{ $posts->total() === 1 ? 'result' : 'results' }} for '{{ $searchQuery }}'</p>
        @endif

        @if($lead)
            @include('blog._post-card', ['post' => $lead, 'featured' => true])
        @endif

        <form class="blog-search" role="search" method="GET" action="{{ $blog->publicUrl('index') }}">
            <div class="field">
                <input type="search" name="q" aria-label="Search posts" placeholder="Search posts" value="{{ $searchQuery }}" maxlength="120">
            </div>
            <button class="btn btn-primary" type="submit">Search</button>
            @if($searchQuery !== '')
                <a href="{{ $blog->publicUrl('index') }}">Clear</a>
            @endif
        </form>

        @if($blog->categories->isNotEmpty())
            <div class="category-pills">
                <a href="{{ $blog->publicUrl('index') }}" class="pill {{ $activeCategory || $activeTag !== null || $searchQuery !== '' ? '' : 'active' }}">All</a>
                @foreach($blog->categories as $cat)
                    <a href="{{ $blog->publicUrl('category', $cat->slug) }}" class="pill {{ $activeCategory && $activeCategory->id === $cat->id ? 'active' : '' }}">
                        {{ $cat->name }}
                    </a>
                @endforeach
            </div>
        @endif

        @if($posts->isEmpty() && !$lead)
            <div class="card">
                @if($searchQuery !== '')
                    <h3>No posts match your search</h3>
                    <p>Try a different keyword or clear your search to see all posts.</p>
                @elseif($activeTag !== null)
                    <h3>No posts on this page</h3>
                    <p>Browse all posts to find something else to read.</p>
                @else
                    <h3>No published posts yet</h3>
                    <p>Add posts in UntaskedBlog Studio or publish via your connected Untasked agent.</p>
                @endif
            </div>
        @elseif($posts->isNotEmpty())
            <div class="post-list blog-post-grid">
                @foreach($posts as $post)
                    @include('blog._post-card', ['featured' => false])
                @endforeach
            </div>
        @endif
        @if($posts->hasPages())
            <nav class="archive-pagination" aria-label="Blog archive pages">
                @if($posts->previousPageUrl())
                    <a href="{{ $posts->previousPageUrl() }}" rel="prev">Previous</a>
                @endif
                <span>Page {{ $posts->currentPage() }} of {{ $posts->lastPage() }}</span>
                @if($posts->nextPageUrl())
                    <a href="{{ $posts->nextPageUrl() }}" rel="next">Next</a>
                @endif
            </nav>
        @endif
    </div>
</section>
</div>
@endsection
