<?php

namespace App\Http\Controllers;

use App\Models\Blog;
use App\Models\Comment;
use App\Models\Post;
use App\Services\AnalyticsService;
use App\Services\MarkdownExportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\AcceptHeader;
use Symfony\Component\HttpFoundation\Response;

class PublicBlogController extends Controller
{
    public function __construct(
        private readonly AnalyticsService $analytics,
        private readonly MarkdownExportService $markdown,
    ) {}

    public function index(Request $request, Blog $blog): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'category' => ['nullable', 'string', 'max:120'],
            'tag' => ['nullable', 'string', 'max:120'],
        ]);

        return $this->archive($request, $blog, trim($filters['q'] ?? ''), $filters['category'] ?? null, $filters['tag'] ?? null);
    }

    public function tag(Request $request, Blog $blog, string $tag): View
    {
        return $this->archive($request, $blog, tag: $tag);
    }

    public function category(Request $request, Blog $blog, string $categorySlug): View
    {
        return $this->archive($request, $blog, categorySlug: $categorySlug);
    }

    private function archive(Request $request, Blog $blog, string $search = '', ?string $categorySlug = null, ?string $tag = null): View
    {
        $category = $categorySlug === null ? null : $blog->categories()->where('slug', $categorySlug)->firstOrFail();
        $this->analytics->recordPublicView($request, $blog, $category ? 'category' : 'index');

        $pinGuide = $blog->slug === Blog::PRIMARY_SLUG && $category === null && $search === '' && $tag === null;
        $posts = $blog->posts()->published()
            ->when($pinGuide, fn ($query) => $query->orderByRaw(
                'CASE WHEN slug = ? THEN 0 ELSE 1 END', [Blog::MISSING_WEBHOOK_GUIDE]
            ))
            ->when($category, fn ($query) => $query->where(fn ($query) => $query->where('category_id', $category->id)
                ->orWhereHas('categories', fn ($categories) => $categories->whereKey($category->id))))
            ->with(['category', 'coverMedia'])
            ->orderByRaw('CASE WHEN published_at IS NULL THEN 1 ELSE 0 END')
            ->latest('published_at')->latest('id');

        $page = LengthAwarePaginator::resolveCurrentPage();
        $perPage = 12;
        if ($search !== '' || $tag !== null) {
            // Compare decoded fields consistently across SQLite and PostgreSQL.
            $normalizedTag = mb_strtolower(trim($tag ?? ''));
            $matchingIds = (clone $posts)->withoutEagerLoads()->select(['id', 'title', 'excerpt', 'body', 'blocks', 'tags_json'])
                ->lazy()->filter(fn (Post $post) => ($search === '' || $post->matchesKeyword($search))
                    && ($tag === null || in_array($normalizedTag, $post->normalizedTags(), true)))
                ->pluck('id')->collect();
            $results = new LengthAwarePaginator(
                $posts->whereKey($matchingIds->forPage($page, $perPage)->all())->get(),
                $matchingIds->count(), $perPage, $page, ['path' => $request->url()]
            );
        } else {
            $results = $posts->paginate($perPage);
        }

        $lead = $pinGuide && $results->onFirstPage() && $results->first()?->slug === Blog::MISSING_WEBHOOK_GUIDE
            ? $results->getCollection()->shift()
            : null;

        return view('blog.index', [
            'lead' => $lead,
            'blog' => $blog->load(['categories', 'menuItems']),
            'posts' => $results->withQueryString(),
            'activeCategory' => $category,
            'activeTag' => $tag,
            'searchQuery' => $search,
            'menuPages' => $blog->pages()->where('status', 'published')->where('show_in_menu', true)->orderBy('sort_order')->get(),
        ]);
    }

    public function post(Request $request, Blog $blog, string $postSlug): Response
    {
        $post = $blog->posts()
            ->published()
            ->where('slug', $postSlug)
            ->with(['category', 'coverMedia', 'approvedComments' => fn ($q) => $q->latest('id')])
            ->firstOrFail();

        $accept = AcceptHeader::fromString($request->header('Accept'))->all();
        $markdown = $accept['text/markdown'] ?? null;
        $html = $accept['text/html'] ?? $accept['text/*'] ?? $accept['*/*'] ?? null;
        if ($markdown && $markdown->getQuality() > 0
            && ($markdown->getQuality() > ($html?->getQuality() ?? 0)
                || ($markdown->getQuality() === $html?->getQuality() && $markdown->getIndex() < $html->getIndex()))) {
            return response($this->markdown->renderPostMarkdown($blog, $post), 200, [
                'Content-Type' => 'text/markdown; charset=utf-8',
                'Vary' => 'Accept',
            ]);
        }

        $this->analytics->recordPublicView($request, $blog, 'post', post: $post);

        $tags = $post->normalizedTags();
        $related = collect();
        $fallback = collect();
        $candidates = $blog->posts()->published()->whereKeyNot($post->id)
            ->orderByRaw('CASE WHEN published_at IS NULL THEN 1 ELSE 0 END')
            ->latest('published_at')->latest('id');

        foreach ((clone $candidates)->select(['id', 'category_id', 'tags_json'])->lazy(100) as $candidate) {
            if (($post->category_id !== null && $candidate->category_id === $post->category_id)
                || array_intersect($tags, $candidate->normalizedTags())) {
                $related->push($candidate->id);
                if ($related->count() === 3) {
                    break;
                }
            } elseif ($fallback->count() < 3) {
                $fallback->push($candidate->id);
                if ($post->category_id === null && $tags === [] && $fallback->count() === 3) {
                    break;
                }
            }
        }

        $relatedIds = $related->concat($fallback)->take(3);
        $relatedPosts = $candidates->whereKey($relatedIds->all())->get()->keyBy('id');

        return response()->view('blog.post', [
            'blog' => $blog->load(['categories', 'menuItems']),
            'post' => $post,
            'comments' => $post->approvedComments,
            'relatedPosts' => $relatedIds->map(fn ($id) => $relatedPosts->get($id))->filter(),
            'menuPages' => $blog->pages()->where('status', 'published')->where('show_in_menu', true)->orderBy('sort_order')->get(),
        ], 200, ['Vary' => 'Accept']);
    }

    public function page(Request $request, Blog $blog, string $pageSlug): View
    {
        $page = $blog->pages()
            ->where('status', 'published')
            ->where('slug', $pageSlug)
            ->firstOrFail();

        $this->analytics->recordPublicView($request, $blog, 'page', page: $page);

        return view('blog.page', [
            'blog' => $blog->load(['categories', 'menuItems']),
            'page' => $page,
            'menuPages' => $blog->pages()->where('status', 'published')->where('show_in_menu', true)->orderBy('sort_order')->get(),
        ]);
    }

    public function trackHit(Request $request, Blog $blog): JsonResponse
    {
        $validated = $request->validate([
            'view_type' => ['required', 'string', 'in:index,category,post,page'],
            'path' => ['nullable', 'string', 'max:255'],
            'post_id' => ['nullable', 'integer'],
            'page_id' => ['nullable', 'integer'],
        ]);

        $post = null;
        if (! empty($validated['post_id'])) {
            $post = $blog->posts()->published()->whereKey($validated['post_id'])->first();
        }

        $page = null;
        if (! empty($validated['page_id'])) {
            $page = $blog->pages()->where('status', 'published')->whereKey($validated['page_id'])->first();
        }

        // Only record an explicit client beacon with a custom synthetic path if it isn't a bot/prefetch.
        if (! $this->analytics->shouldIgnoreRequest($request)) {
            $today = now()->toDateString();
            $path = '/' . ltrim((string) ($validated['path'] ?? parse_url($blog->publicUrl('index'), PHP_URL_PATH)), '/');

            \App\Models\PageView::create([
                'blog_id' => $blog->id,
                'path' => $path,
                'view_type' => $validated['view_type'],
                'post_id' => $post?->id,
                'page_id' => $page?->id,
                'referrer_host' => $this->analytics->extractReferrerHost($request),
                'visitor_hash' => $this->analytics->anonymousVisitorHash($request, $today),
                'viewed_on' => $today,
                'created_at' => now(),
            ]);
        }

        return response()->json(['recorded' => true]);
    }

    public function storeComment(Request $request, Blog $blog, string $postSlug): RedirectResponse
    {
        abort_unless($blog->is_published, 404);
        abort_unless($blog->comments_enabled, 403);

        $post = $blog->posts()
            ->published()
            ->where('slug', $postSlug)
            ->firstOrFail();

        $validated = $request->validate([
            'author_name' => ['required', 'string', 'max:80'],
            'author_email' => ['nullable', 'email', 'max:191'],
            'body' => ['required', 'string', 'min:2', 'max:4000'],
            'website_honeypot' => ['nullable', 'string', 'max:100'],
        ]);

        $isHoneypotTriggered = filled($validated['website_honeypot'] ?? null);
        $status = $isHoneypotTriggered
            ? Comment::STATUS_SPAM
            : ($blog->comments_auto_approve ? Comment::STATUS_APPROVED : Comment::STATUS_PENDING);

        Comment::create([
            'blog_id' => $blog->id,
            'post_id' => $post->id,
            'author_name' => $validated['author_name'],
            'author_email' => $validated['author_email'] ?? null,
            'body' => $validated['body'],
            'status' => $status,
            'ip_hash' => $this->analytics->anonymousVisitorHash($request),
        ]);

        $message = match ($status) {
            Comment::STATUS_APPROVED => 'Your comment has been published.',
            Comment::STATUS_SPAM => 'Your comment was flagged for spam review.',
            default => 'Thank you! Your comment is awaiting moderation.',
        };

        return redirect()
            ->to($blog->publicUrl('post', $post->slug))
            ->with('comment_status', $message);
    }
}
