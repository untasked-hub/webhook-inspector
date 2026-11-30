<?php

use App\Models\Blog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $slugs = [
            'debugging-webhook-captures',
            'production-webhook-canaries',
            'testing-conditional-webhook-forwarding',
            'verifying-webhook-signatures-hmac-sha256',
            'webhook-retries-and-replay',
        ];

        DB::transaction(function () use ($slugs): void {
            $blog = DB::table('blogs')->where('slug', Blog::PRIMARY_SLUG)->first();
            if ($blog === null) {
                return;
            }

            foreach ($slugs as $slug) {
                DB::table('posts')->where('blog_id', $blog->id)
                    ->where('slug', $slug)
                    ->where('status', 'published')
                    ->update(['cover_url' => "/blog/covers/{$slug}.jpg"]);
            }

            DB::table('blogs')->where('id', $blog->id)->update(['show_post_covers' => true]);
        });
    }

    public function down(): void
    {
        // Preserve cover selections and display preferences on rollback.
    }
};
