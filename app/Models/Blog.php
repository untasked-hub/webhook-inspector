<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Blog extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'name',
        'slug',
        'tagline',
        'description',
        'accent_color',
        'untasked_agent_id',
        'subdomain',
        'is_published',
        'layout',
        'header_style',
        'theme_preset',
        'surface_mode',
        'font_pairing',
        'container_width',
        'card_radius',
        'hero_banner_style',
        'show_post_covers',
        'show_reading_time',
        'seo_title',
        'seo_description',
        'seo_og_image',
        'seo_image_url',
        'noindex',
        'comments_enabled',
        'comments_auto_approve',
        'akismet_enabled',
        'akismet_api_key',
        'show_in_directory',
    ];

    protected $casts = [
        'is_published' => 'boolean',
        'show_post_covers' => 'boolean',
        'show_reading_time' => 'boolean',
        'noindex' => 'boolean',
        'comments_enabled' => 'boolean',
        'comments_auto_approve' => 'boolean',
        'akismet_enabled' => 'boolean',
        'show_in_directory' => 'boolean',
    ];

    public const THEME_ACCENT_PATTERN = '/^#[0-9a-fA-F]{6}$/D';

    public static function themePresets(): array
    {
        return [
            'editorial' => [
                'label' => 'Editorial Classic',
                'surface_mode' => 'light',
                'font_pairing' => 'editorial',
                'layout' => 'classic',
                'header_style' => 'light',
                'hero_banner_style' => 'compact',
                'container_width' => 'standard',
                'card_radius' => 'rounded',
                'accent_color' => '#2563eb',
                'show_post_covers' => true,
                'show_reading_time' => true,
            ],
            'paper' => [
                'label' => 'Warm Paper',
                'surface_mode' => 'warm',
                'font_pairing' => 'serif',
                'layout' => 'classic',
                'header_style' => 'light',
                'hero_banner_style' => 'centered',
                'container_width' => 'narrow',
                'card_radius' => 'rounded',
                'accent_color' => '#b45309',
                'show_post_covers' => true,
                'show_reading_time' => true,
            ],
            'midnight' => [
                'label' => 'Midnight Studio',
                'surface_mode' => 'dark',
                'font_pairing' => 'sans',
                'layout' => 'grid',
                'header_style' => 'dark',
                'hero_banner_style' => 'split',
                'container_width' => 'wide',
                'card_radius' => 'rounded',
                'accent_color' => '#38bdf8',
                'show_post_covers' => true,
                'show_reading_time' => true,
            ],
            'minimalist' => [
                'label' => 'Minimalist Reader',
                'surface_mode' => 'light',
                'font_pairing' => 'serif',
                'layout' => 'minimal',
                'header_style' => 'light',
                'hero_banner_style' => 'centered',
                'container_width' => 'narrow',
                'card_radius' => 'sharp',
                'accent_color' => '#0f172a',
                'show_post_covers' => false,
                'show_reading_time' => true,
            ],
            'bold' => [
                'label' => 'Bold Magazine',
                'surface_mode' => 'light',
                'font_pairing' => 'editorial',
                'layout' => 'grid',
                'header_style' => 'accent',
                'hero_banner_style' => 'split',
                'container_width' => 'wide',
                'card_radius' => 'pill',
                'accent_color' => '#7c3aed',
                'show_post_covers' => true,
                'show_reading_time' => true,
            ],
        ];
    }

    public static function surfaceModes(): array
    {
        return ['light' => 'Light', 'warm' => 'Warm', 'dark' => 'Dark'];
    }

    public static function fontPairings(): array
    {
        return ['sans' => 'Sans', 'serif' => 'Serif', 'editorial' => 'Editorial', 'mono' => 'Monospace'];
    }

    public static function containerWidths(): array
    {
        return ['narrow' => 'Narrow', 'standard' => 'Standard', 'wide' => 'Wide'];
    }

    public static function cardRadii(): array
    {
        return ['sharp' => 'Sharp', 'rounded' => 'Rounded', 'pill' => 'Pill'];
    }

    public static function heroBannerStyles(): array
    {
        return ['compact' => 'Compact', 'centered' => 'Centered', 'split' => 'Split'];
    }

    public static function layouts(): array
    {
        return ['classic' => 'Classic', 'grid' => 'Grid', 'minimal' => 'Minimal'];
    }

    public static function headerStyles(): array
    {
        return ['light' => 'Light', 'dark' => 'Dark', 'accent' => 'Accent'];
    }

    public static function themeOptions(): array
    {
        return [
            'theme_preset' => array_map(fn (array $preset) => $preset['label'], self::themePresets()),
            'surface_mode' => self::surfaceModes(),
            'font_pairing' => self::fontPairings(),
            'container_width' => self::containerWidths(),
            'card_radius' => self::cardRadii(),
            'hero_banner_style' => self::heroBannerStyles(),
            'layout' => self::layouts(),
            'header_style' => self::headerStyles(),
        ];
    }

    public function resolvedTheme(): array
    {
        $options = self::themeOptions();
        $preset = $this->theme_preset;
        $preset = isset($options['theme_preset'][$preset]) ? $preset : 'editorial';

        $defaults = self::themePresets()[$preset];
        unset($defaults['label']);
        // Preserve the original sans typography for legacy editorial blogs.
        if ($preset === 'editorial') {
            $defaults['font_pairing'] = 'sans';
        }

        $theme = ['theme_preset' => $preset];
        foreach ($defaults as $field => $default) {
            $value = $this->getAttribute($field);
            $theme[$field] = match (true) {
                isset($options[$field]) => isset($options[$field][$value]) ? $value : $default,
                $field === 'accent_color' => preg_match(self::THEME_ACCENT_PATTERN, (string) $value) ? $value : $default,
                default => $value ?? $default,
            };
        }

        return $theme;
    }

    /**
     * Fill the preset settings. The caller controls when to save the blog.
     */
    public function applyThemePreset(string $preset): array
    {
        $settings = self::themePresets()[$preset]
            ?? throw new \InvalidArgumentException("Unknown blog theme preset: {$preset}");
        unset($settings['label']);

        $this->fill(['theme_preset' => $preset] + $settings);

        return $this->resolvedTheme();
    }

    protected static function booted(): void
    {
        static::creating(function (Blog $blog) {
            if (blank($blog->slug)) {
                $blog->slug = Str::slug($blog->name);
            }
        });
    }

    public const PRIMARY_SLUG = 'webhook-inspector';

    public const MISSING_WEBHOOK_GUIDE = 'debugging-webhook-captures';

    public function publicUrl(string $route, string ...$parameters): string
    {
        if ($this->slug === self::PRIMARY_SLUG) {
            return route('blog.'.$route, ['blog', ...$parameters]);
        }

        return route('blog.alias.'.$route, [$this->slug, ...$parameters]);
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function categories(): HasMany
    {
        return $this->hasMany(Category::class);
    }

    public function posts(): HasMany
    {
        return $this->hasMany(Post::class);
    }

    public function pages(): HasMany
    {
        return $this->hasMany(Page::class);
    }

    public function menuItems(): HasMany
    {
        return $this->hasMany(MenuItem::class)->orderBy('position');
    }

    public function apiTokens(): HasMany
    {
        return $this->hasMany(BlogApiToken::class);
    }

    public function pageViews(): HasMany
    {
        return $this->hasMany(PageView::class);
    }

    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class);
    }
}
