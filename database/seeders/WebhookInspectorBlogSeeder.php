<?php

namespace Database\Seeders;

use App\Models\Blog;
use App\Models\Post;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class WebhookInspectorBlogSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            $author = User::firstOrCreate(
                ['email' => 'editorial@webhook-inspector.local'],
                ['name' => 'Webhook Inspector Editorial', 'password' => Str::random(64)],
            );

            $blog = Blog::firstOrCreate(['slug' => Blog::PRIMARY_SLUG], [
                'user_id' => $author->id,
                'name' => 'Webhook Inspector Blog',
                'tagline' => 'Guides, security patterns, and workflows for capturing, inspecting, forwarding, and replaying HTTP webhooks.',
                'is_published' => true,
                'comments_enabled' => true,
                'comments_auto_approve' => false,
            ]);

            $categories = collect(['Tutorials', 'Security', 'Architecture', 'Automation'])
                ->mapWithKeys(fn ($name) => [$name => $blog->categories()->firstOrCreate(
                    ['slug' => Str::slug($name)], ['name' => $name],
                )]);

            $articles = [
                'debugging-webhook-captures' => [
                    'Your webhook says “delivered.” Where did it go?',
                    'Tutorials', ['capture', 'debugging'],
                    'Trace one sandbox event from the sender through the capture endpoint to your handler.',
                ],
                'verifying-webhook-signatures-hmac-sha256' => [
                    'Verify Webhook Signatures Against the Raw Request Body',
                    'Security', ['signatures', 'hmac'],
                    'Build a verification test that catches body rewriting, stale timestamps, and secret rotation mistakes.',
                ],
                'webhook-retries-and-replay' => [
                    'Test Webhook Retries and Replay Without Duplicate Side Effects',
                    'Architecture', ['idempotency', 'replay'],
                    'Use one event to test provider retries, inspector replay, and concurrent delivery.',
                ],
                'testing-conditional-webhook-forwarding' => [
                    'Test Conditional Webhook Forwarding with a Three-Request Matrix',
                    'Tutorials', ['forwarding', 'debugging'],
                    'Isolate routing conditions from destination failures with a small set of captures.',
                ],
                'production-webhook-canaries' => [
                    'Run a Production Webhook Canary with a Harmless Event',
                    'Automation', ['production', 'testing'],
                    'Check your live webhook path with a synthetic event and a measurable completion signal.',
                ],
            ];

            foreach ($articles as $slug => [$title, $category, $tags, $excerpt]) {
                $post = $blog->posts()->firstOrCreate(['slug' => $slug], [
                    'category_id' => $categories[$category]->id,
                    'title' => $title,
                    'excerpt' => $excerpt,
                    'body' => file_get_contents(__DIR__.'/webhook-inspector/'.$slug.'.md'),
                    'tags_json' => $tags,
                    'status' => Post::STATUS_PUBLISHED,
                    'published_at' => '2026-11-'.(12 + array_search($slug, array_keys($articles), true)).' 09:00:00',
                ]);

                if ($post->wasRecentlyCreated) {
                    $post->categories()->attach($categories[$category]);
                }
            }
        });
    }
}
