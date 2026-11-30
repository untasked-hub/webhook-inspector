<?php

use App\Http\Controllers\PublicBlogController;
use App\Http\Controllers\SyndicationController;
use Illuminate\Support\Facades\Route;

$storefront = function (): void {
    Route::get('/', [PublicBlogController::class, 'index'])->name('index');
    Route::get('/category/{categorySlug}', [PublicBlogController::class, 'category'])->name('category');
    Route::get('/tag/{tag}', [PublicBlogController::class, 'tag'])->name('tag');
    Route::get('/page/{pageSlug}', [PublicBlogController::class, 'page'])->name('page');
    Route::get('/feed.xml', [SyndicationController::class, 'rss'])->name('feed.xml');
    Route::get('/atom.xml', [SyndicationController::class, 'atom'])->name('feed.atom');
    Route::get('/feed.json', [SyndicationController::class, 'jsonFeed'])->name('feed.json');
    Route::get('/llms.txt', [SyndicationController::class, 'llms'])->name('llms');
    Route::get('/llms-full.txt', [SyndicationController::class, 'llmsFull'])->name('llms_full');
    Route::get('/sitemap.xml', [SyndicationController::class, 'blogSitemap'])->name('sitemap');
    Route::get('/post/{postSlug}.md', [SyndicationController::class, 'postMarkdown'])->name('post.md');
    Route::get('/post/{postSlug}', [PublicBlogController::class, 'post'])->name('post');
    Route::post('/post/{postSlug}/comments', [PublicBlogController::class, 'storeComment'])
        ->middleware('throttle:10,1')->name('post.comments.store');
    Route::post('/analytics/hit', [PublicBlogController::class, 'trackHit'])
        ->middleware('throttle:60,1')->name('analytics.hit');
};

// Retain a bound Blog argument for both mounts and constrain the primary mount to /blog.
Route::prefix('{blog}')->where(['blog' => 'blog'])->name('blog.')->group($storefront);
Route::prefix('b/{blog:slug}')->name('blog.alias.')->group($storefront);
