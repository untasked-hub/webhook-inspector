<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Webhook Inspector Blog')</title>
    <meta name="description" content="@yield('meta_description')">
    <meta property="og:title" content="@yield('title', 'Webhook Inspector Blog')">
    <meta property="og:description" content="@yield('meta_description')">
    @hasSection('og_image')
        <meta property="og:image" content="@yield('og_image')">
    @endif
    <link rel="canonical" href="@yield('canonical_url', url()->current())">
    @hasSection('robots')
        <meta name="robots" content="@yield('robots')">
    @endif
    <link rel="stylesheet" href="/css/blog.css">
    @stack('head')
    @include('partials.cookiebanner')
</head>
<body>
    <header class="site-header">
        <div class="container">
            <div class="header-inner">
                <a href="/" class="brand">
                    <svg viewBox="0 0 28 28" width="28" height="28" fill="none" aria-hidden="true" style="color:#34d399">
                        <path d="M5 8h8l4 6h6M5 20h8l4-6" stroke="currentColor" stroke-width="2"/>
                        <circle cx="5" cy="8" r="3" fill="currentColor"/>
                        <circle cx="5" cy="20" r="3" fill="currentColor"/>
                        <circle cx="23" cy="14" r="3" fill="currentColor"/>
                    </svg>
                    Webhook Inspector
                </a>
                <nav class="nav-links" aria-label="Main navigation">
                    <a href="/docs">Docs</a>
                    <a href="/pricing">Plans</a>
                    <a href="/self-hosting">Self-host</a>
                    <a href="/blog" @if(request()->is('blog', 'blog/*')) aria-current="page" @endif>Blog</a>
                    <a href="/dashboard">Dashboard</a>
                </nav>
            </div>
        </div>
    </header>
    <main>@yield('content')</main>
    <footer class="site-footer">
        <div class="container">
            <a class="btn" href="{{ route('contact', absolute: false) }}">Contact</a>
            <a class="btn" href="#cookie-preferences" data-cookiebanner-preferences>Cookie preferences</a>
        </div>
    </footer>
</body>
</html>
