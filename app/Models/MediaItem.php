<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class MediaItem extends Model
{
    protected $fillable = [
        'user_id',
        'uuid',
        'storage_key',
        'original_name',
        'mime',
        'size',
        'width',
        'height',
        'alt',
    ];

    protected static function booted(): void
    {
        static::creating(function (MediaItem $item) {
            if (blank($item->uuid)) {
                $item->uuid = Str::lower(Str::random(32));
            }
        });

    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function posts(): BelongsToMany
    {
        return $this->belongsToMany(Post::class, 'media_item_post')->withTimestamps();
    }

    public function coveredPosts(): HasMany
    {
        return $this->hasMany(Post::class, 'cover_media_item_id');
    }

    public function scopeOwnedBy(Builder $query, int $userId): Builder
    {
        return $query->where('user_id', $userId);
    }

    public function isImage(): bool
    {
        return str_starts_with($this->mime, 'image/');
    }

    public function publicUrl(): string
    {
        return asset('storage/'.$this->storage_key);
    }
}
