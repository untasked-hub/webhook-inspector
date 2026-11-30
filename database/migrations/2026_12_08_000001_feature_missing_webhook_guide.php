<?php

use App\Models\Blog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('posts')
            ->where('blog_id', DB::table('blogs')->select('id')->where('slug', Blog::PRIMARY_SLUG))
            ->where('slug', Blog::MISSING_WEBHOOK_GUIDE)
            ->update([
                'title' => 'Your webhook says “delivered.” Where did it go?',
                'cover_url' => null,
                'cover_media_item_id' => null,
            ]);
    }

    public function down(): void
    {
        // Preserve editorial selections made after this migration.
    }
};
