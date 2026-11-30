<?php

use App\Models\Blog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

return new class extends Migration
{
    public function up(): void
    {
        $slugs = [
            'debugging-webhook-captures',
            'verifying-webhook-signatures-hmac-sha256',
            'webhook-retries-and-replay',
            'testing-conditional-webhook-forwarding',
            'production-webhook-canaries',
        ];

        $bodies = [];
        foreach ($slugs as $slug) {
            $body = File::get(base_path('database/seeders/webhook-inspector/'.$slug.'.md'));
            if (trim($body) === '') {
                throw new RuntimeException('Empty Webhook Inspector article: '.$slug);
            }
            $bodies[$slug] = $body;
        }

        DB::transaction(function () use ($slugs, $bodies): void {
            $blog = DB::table('blogs')->where('slug', Blog::PRIMARY_SLUG)->lockForUpdate()->sole();
            $posts = DB::table('posts')->where('blog_id', $blog->id)
                ->whereIn('slug', $slugs)->lockForUpdate()->get();

            if ($posts->count() !== count($slugs) || $posts->pluck('slug')->unique()->count() !== count($slugs)) {
                throw new RuntimeException('Expected all five Webhook Inspector articles before revising their bodies.');
            }

            foreach ($posts as $post) {
                $slug = $post->slug;
                if ($post->body !== $bodies[$slug]) {
                    DB::table('posts')->where('id', $post->id)->update(['body' => $bodies[$slug]]);
                }
            }
        });
    }

    public function down(): void
    {
        // Leave the bodies in place so rollback cannot overwrite later editorial changes.
    }
};
