<?php

namespace App\Models;

use Database\Factories\PostFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

#[Fillable(['user_id', 'title', 'slug', 'excerpt', 'body', 'cover_image', 'is_published', 'published_at'])]
class Post extends Model
{
    /** @use HasFactory<PostFactory> */
    use HasFactory;

    private const WORDS_PER_MINUTE = 200;

    protected static function booted(): void
    {
        static::creating(function (Post $post): void {
            if (blank($post->slug)) {
                $post->slug = static::generateUniqueSlug($post->title);
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_published' => 'boolean',
            'published_at' => 'datetime',
        ];
    }

    public static function generateUniqueSlug(string $title): string
    {
        $base = Str::slug($title) ?: 'post';
        $slug = $base;
        $suffix = 2;

        while (static::where('slug', $slug)->exists()) {
            $slug = "{$base}-{$suffix}";
            $suffix++;
        }

        return $slug;
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id')->withDefault([
            'name' => 'Anonymous',
        ]);
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class);
    }

    #[Scope]
    protected function published(Builder $query): Builder
    {
        return $query->where('is_published', true)
            ->where('published_at', '<=', now());
    }

    public static function formatBodyAsHtml(string $body): string
    {
        if (preg_match('/^\s*<(?:p|h[1-6]|ul|ol|blockquote|pre|hr|table|div|figure|img)\b/i', $body) === 1) {
            return Str::sanitizeHtml($body);
        }

        return Str::markdown($body, [
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
            'renderer' => [
                'soft_break' => "<br />\n",
            ],
        ]);
    }

    protected function bodyHtml(): Attribute
    {
        return Attribute::get(fn (): string => static::formatBodyAsHtml($this->body));
    }

    protected function coverImageUrl(): Attribute
    {
        return Attribute::get(fn (): ?string => $this->cover_image
            ? Storage::disk(config('blog.media_disk') ?: config('blog.cover_disk') ?: 'public')->url($this->cover_image)
            : null);
    }

    protected function summary(): Attribute
    {
        return Attribute::get(function (): string {
            if (filled($this->excerpt)) {
                return $this->excerpt;
            }

            $spacedHtml = (string) preg_replace(
                '/<(?:\/(?:p|div|h[1-6]|li|blockquote|pre|tr|td|th)|br\s*\/?)>/i',
                ' ',
                $this->body_html,
            );
            $plainText = html_entity_decode(strip_tags($spacedHtml), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $normalized = trim((string) preg_replace('/\s+/u', ' ', $plainText));

            return Str::limit($normalized, 200);
        });
    }

    protected function readingTime(): Attribute
    {
        return Attribute::get(function (): int {
            $words = str_word_count(strip_tags($this->body));

            return max(1, (int) ceil($words / self::WORDS_PER_MINUTE));
        });
    }
}
