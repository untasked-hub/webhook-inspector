<?php

namespace App\Models;

use App\Support\EditorialPostInput;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PostRevision extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'blog_id',
        'revision_number',
        'editor_type',
        'editor_name',
        'editor_id',
        'change_summary',
        'title',
        'slug',
        'excerpt',
        'body',
        'blocks',
        'sources',
        'tags',
        'status',
    ];

    protected $casts = [
        'blocks' => 'array',
        'sources' => 'array',
        'tags' => 'array',
        'created_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (PostRevision $revision) {
            $revision->created_at ??= now();
        });
    }

    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class);
    }

    public function normalizedSources(): array
    {
        return EditorialPostInput::normalizeSources($this->sources);
    }

    public function blog(): BelongsTo
    {
        return $this->belongsTo(Blog::class);
    }
}
