<?php

namespace App\Providers;

use App\Models\Blog;
use Illuminate\Routing\Route as MatchedRoute;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class BlogServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Route::bind('blog', function (string $slug, MatchedRoute $route): Blog {
            return Blog::query()->where('slug', $route->named('blog.alias.*') ? $slug : Blog::PRIMARY_SLUG)
                ->where('is_published', true)->firstOrFail();
        });
    }
}
