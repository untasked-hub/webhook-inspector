<?php

namespace App\Models;

use App\Support\EditorialPostInput;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Illuminate\Validation\ValidationException;

class Post extends Model
{
    public const STATUS_DRAFT = 'draft';
    public const STATUS_PENDING_REVIEW = 'pending_review';
    public const STATUS_SCHEDULED = 'scheduled';
    public const STATUS_PUBLISHED = 'published';

    protected $fillable = [
        'blog_id',
        'category_id',
        'title',
        'slug',
        'excerpt',
        'body',
        'cover_url',
        'cover_media_item_id',
        'blocks',
        'sources',
        'tags_json',
        'status',
        'published_at',
        'seo_title',
        'seo_description',
        'canonical_url',
        'review_note',
        'review_feedback',
        'submitted_for_review_at',
        'submitted_by_type',
        'submitted_by_name',
        'reviewed_at',
        'reviewed_by_name',
    ];

    protected $casts = [
        'published_at' => 'datetime',
        'submitted_for_review_at' => 'datetime',
        'reviewed_at' => 'datetime',
        'blocks' => 'array',
        'sources' => 'array',
        'tags_json' => 'array',
    ];

    protected static function booted(): void
    {
        static::creating(function (Post $post) {
            if (blank($post->slug)) {
                $post->slug = Str::slug($post->title);
            }
        });

        static::saved(function (Post $post) {
            $post->syncMediaAttachments();
        });
    }

    public function coverMedia(): BelongsTo
    {
        return $this->belongsTo(MediaItem::class, 'cover_media_item_id');
    }

    public function mediaItems(): BelongsToMany
    {
        return $this->belongsToMany(MediaItem::class, 'media_item_post')->withTimestamps();
    }

    /**
     * Keep the media_item_post pivot in step with the cover and every image block.
     */
    public function syncMediaAttachments(): void
    {
        $ids = collect($this->blocks ?? [])
            ->map(fn ($block) => $block['data']['media_item_id'] ?? $block['media_item_id'] ?? null)
            ->push($this->cover_media_item_id)
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $existingIds = $ids === []
            ? []
            : MediaItem::query()->whereIn('id', $ids)->pluck('id')->all();

        $this->mediaItems()->sync($existingIds);
    }

    /**
     * Cover image for social cards and listings: media library first, legacy URL second.
     */
    public function coverImageUrl(): ?string
    {
        if ($this->coverMedia) {
            return $this->coverMedia->publicUrl();
        }

        return $this->cover_url ?: null;
    }

    public function normalizedSources(): array
    {
        return EditorialPostInput::normalizeSources($this->sources);
    }

    public function sourcesCount(): int
    {
        return count($this->normalizedSources());
    }

    public function blog(): BelongsTo
    {
        return $this->belongsTo(Blog::class);
    }

    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(PostRevision::class)->orderByDesc('revision_number');
    }

    public function recordRevision(
        string $editorType,
        ?string $editorName = null,
        ?string $editorId = null,
        ?string $summary = null,
    ): PostRevision {
        return $this->getConnection()->transaction(function () use ($editorType, $editorName, $editorId, $summary) {
            $post = $this->newQuery()->lockForUpdate()->findOrFail($this->getKey());
            $nextNumber = $post->revisions()->reorder()->max('revision_number') + 1;

            return $post->revisions()->create([
                'blog_id' => $post->blog_id,
                'revision_number' => $nextNumber,
                'editor_type' => $editorType,
                'editor_name' => $editorName,
                'editor_id' => $editorId,
                'change_summary' => $summary,
                'title' => $post->title,
                'slug' => $post->slug,
                'excerpt' => $post->excerpt,
                'body' => $post->body,
                'blocks' => $post->blocks,
                'sources' => $post->normalizedSources(),
                'tags' => $post->tags_json,
                'status' => $post->status,
            ]);
        });
    }

    public function restoreFromRevision(
        PostRevision $revision,
        ?string $editorName = null,
        ?string $editorId = null,
    ): self {
        $this->getConnection()->transaction(function () use ($revision, $editorName, $editorId) {
            $post = $this->newQuery()->lockForUpdate()->findOrFail($this->getKey());
            if ($revision->post_id !== $post->id || $revision->blog_id !== $post->blog_id) {
                throw new InvalidArgumentException('The revision belongs to a different post or blog.');
            }

            $post->update([
                'title' => $revision->title,
                'excerpt' => $revision->excerpt,
                'body' => $revision->body,
                'blocks' => $revision->blocks,
                'sources' => $revision->normalizedSources(),
                'tags_json' => $revision->tags,
            ]);
            $post->recordRevision('restore', $editorName, $editorId, "Restored revision #{$revision->revision_number}");
        });

        $this->unsetRelation('revisions');

        return $this->refresh();
    }

    public function pageViews(): HasMany
    {
        return $this->hasMany(PageView::class);
    }

    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class);
    }

    public function approvedComments(): HasMany
    {
        return $this->hasMany(Comment::class)->where('status', Comment::STATUS_APPROVED);
    }

    public function getTagsAttribute(): array
    {
        return array_values(array_filter($this->tags_json ?? [], fn ($tag) => is_string($tag) && trim($tag) !== ''));
    }

    public function normalizedTags(): array
    {
        return array_map(fn (string $tag) => mb_strtolower(trim($tag)), $this->tags);
    }

    public function matchesKeyword(string $term): bool
    {
        $fields = [
            $this->title,
            $this->excerpt,
            $this->body,
            json_encode($this->blocks, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            implode("\n", $this->tags),
        ];

        foreach ($fields as $text) {
            if (mb_stripos((string) $text, $term) !== false) {
                return true;
            }
        }

        return false;
    }

    public function readingTimeMinutes(): int
    {
        $text = [$this->title, $this->excerpt, $this->body];

        foreach ($this->blocks ?? [] as $block) {
            $data = $block['data'] ?? $block;
            foreach (['text', 'content', 'title', 'cite', 'caption', 'alt', 'left', 'right', 'code'] as $field) {
                $text[] = $data[$field] ?? null;
            }
            foreach ((array) ($data['items'] ?? []) as $item) {
                $text[] = is_array($item) ? ($item['text'] ?? null) : $item;
            }
        }

        $words = 0;
        foreach (array_filter($text, 'is_string') as $value) {
            $plain = html_entity_decode(preg_replace('/<[^>]*>/', ' ', $value), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $words += preg_match_all('/[\p{L}\p{N}][\p{L}\p{M}\p{N}]*(?:[\x{2019}\x{27}-][\p{L}\p{N}][\p{L}\p{M}\p{N}]*)*/u', $plain);
        }

        return max(1, (int) ceil($words / 220));
    }

    public static function statuses(): array
    {
        return [
            self::STATUS_DRAFT => 'Draft',
            self::STATUS_PENDING_REVIEW => 'Pending Review',
            self::STATUS_SCHEDULED => 'Scheduled',
            self::STATUS_PUBLISHED => 'Published',
        ];
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where(function (Builder $query) {
            $query->whereIn('status', [self::STATUS_PUBLISHED, self::STATUS_SCHEDULED])
                ->where(function (Builder $query) {
                    $query->where('published_at', '<=', now())
                        ->orWhere(fn (Builder $query) => $query->where('status', self::STATUS_PUBLISHED)->whereNull('published_at'));
                });
        });
    }

    public function isLive(): bool
    {
        return match ($this->status) {
            self::STATUS_PUBLISHED => $this->published_at === null || $this->published_at->lte(now()),
            self::STATUS_SCHEDULED => $this->published_at?->lte(now()) ?? false,
            default => false,
        };
    }
}
