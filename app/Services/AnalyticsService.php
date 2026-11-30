<?php

namespace App\Services;

use App\Models\Blog;
use App\Models\Page;
use App\Models\PageView;
use App\Models\Post;
use Illuminate\Http\Request;

class AnalyticsService
{
    private const BOT_USER_AGENT_PATTERN = '/bot|crawl|spider|slurp|bingpreview|facebookexternalhit|headlesschrome|lighthouse|curl|wget|python-requests/i';

    public function recordPublicView(
        Request $request,
        Blog $blog,
        string $viewType,
        ?Post $post = null,
        ?Page $page = null
    ): ?PageView {
        if ($this->shouldIgnoreRequest($request)) {
            return null;
        }

        $today = now()->toDateString();

        return PageView::create([
            'blog_id' => $blog->id,
            'path' => '/' . ltrim($request->path(), '/'),
            'view_type' => $viewType,
            'post_id' => $post?->id,
            'page_id' => $page?->id,
            'referrer_host' => $this->extractReferrerHost($request),
            'visitor_hash' => $this->anonymousVisitorHash($request, $today),
            'viewed_on' => $today,
            'created_at' => now(),
        ]);
    }

    public function shouldIgnoreRequest(Request $request): bool
    {
        $purpose = strtolower((string) ($request->header('Sec-Purpose') ?: $request->header('Purpose')));
        if (str_contains($purpose, 'prefetch')) {
            return true;
        }

        $userAgent = (string) $request->userAgent();
        if ($userAgent !== '' && preg_match(self::BOT_USER_AGENT_PATTERN, $userAgent) === 1) {
            return true;
        }

        return false;
    }

    public function anonymousVisitorHash(Request $request, ?string $date = null): string
    {
        $day = $date ?? now()->toDateString();
        $ip = (string) ($request->ip() ?? '0.0.0.0');
        $ua = substr((string) $request->userAgent(), 0, 200);
        $salt = (string) config('app.key', 'untaskedblog-salt');

        return hash('sha256', $day . '|' . $ip . '|' . $ua . '|' . $salt);
    }

    public function extractReferrerHost(Request $request): ?string
    {
        $referer = (string) $request->headers->get('referer', '');
        if ($referer === '') {
            return null;
        }

        $host = parse_url($referer, PHP_URL_HOST);
        if (! is_string($host) || $host === '') {
            return null;
        }

        $currentHost = $request->getHost();
        if ($currentHost !== '' && strcasecmp($host, $currentHost) === 0) {
            return null;
        }

        return strtolower(substr($host, 0, 191));
    }
}
