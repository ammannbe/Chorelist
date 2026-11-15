<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Local copy of an announcement of the AccountManager (App\Announcements\AnnouncementSync). Texts per language
 * (de, en; null when missing, the other one is used). body_html is sanitized by the AccountManager.
 *
 * @property int $id
 * @property string $account_manager_uuid
 * @property string $type
 * @property array<string, string|null> $title
 * @property array<string, string|null> $body_html
 * @property array<string, string|null> $excerpt
 * @property list<string> $channels
 * @property string|null $link
 * @property string|null $image_url
 * @property CarbonInterface $publish_at
 * @property CarbonInterface|null $expires_at
 * @property CarbonInterface|null $remote_updated_at
 * @property CarbonInterface|null $withdrawn_at
 * @property CarbonInterface|null $push_sent_at
 * @property CarbonInterface|null $email_sent_at
 */
class Announcement extends Model
{
    public const TYPES = ['feature', 'info', 'maintenance'];

    public const MAINTENANCE = 'maintenance';

    public const CHANNELS = ['in_app', 'banner', 'push', 'email'];

    public const LANGUAGES = ['de', 'en'];

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'title' => 'array',
            'body_html' => 'array',
            'excerpt' => 'array',
            'channels' => 'array',
            'publish_at' => 'datetime',
            'expires_at' => 'datetime',
            'remote_updated_at' => 'datetime',
            'withdrawn_at' => 'datetime',
            'push_sent_at' => 'datetime',
            'email_sent_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<AnnouncementRead, $this>
     */
    public function reads(): HasMany
    {
        return $this->hasMany(AnnouncementRead::class);
    }

    /**
     * Published, not expired and not withdrawn.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeLive(Builder $query): Builder
    {
        return $query->whereNull('withdrawn_at')
            ->where('publish_at', '<=', now())
            ->where(fn (Builder $query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }

    /**
     * Live and meant for the user: announcements published before the registration only if maintenance.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $query->live()->where(fn (Builder $query) => $query
            ->where('type', self::MAINTENANCE)
            ->orWhere('publish_at', '>=', $user->created_at ?? '1970-01-01 00:00:00'));
    }

    public function isLive(): bool
    {
        return $this->withdrawn_at === null && $this->publish_at->lessThanOrEqualTo(now()) && ($this->expires_at === null || $this->expires_at->greaterThan(now()));
    }

    public function isVisibleTo(User $user): bool
    {
        return $this->isLive() && ($this->type === self::MAINTENANCE || $user->created_at === null || $this->publish_at->greaterThanOrEqualTo($user->created_at));
    }

    public function hasChannel(string $channel): bool
    {
        return in_array($channel, $this->channels, true);
    }

    /**
     * de, de_CH … → de, everything else → en.
     */
    public static function language(?string $locale): string
    {
        return str_starts_with((string) $locale, 'de') ? 'de' : 'en';
    }

    /**
     * A text in the language of the locale, otherwise in the other language.
     *
     * @param  'title'|'body_html'|'excerpt'  $field
     */
    public function text(string $field, ?string $locale = null): string
    {
        $values = $this->{$field} ?? [];
        $language = self::language($locale ?? app()->getLocale());
        $other = $language === 'de' ? 'en' : 'de';

        return (string) ($values[$language] ?? $values[$other] ?? '');
    }

    /**
     * For the app (GET /announcements): texts in the user's language.
     *
     * @return array<string, mixed>
     */
    public function toClient(?AnnouncementRead $read, ?string $locale = null): array
    {
        return [
            'id' => $this->account_manager_uuid,
            'type' => in_array($this->type, self::TYPES, true) ? $this->type : 'info',
            'title' => $this->text('title', $locale),
            'body_html' => $this->text('body_html', $locale),
            'excerpt' => $this->text('excerpt', $locale),
            'link' => $this->link,
            'image_url' => $this->image_url,
            'in_app' => $this->hasChannel('in_app'),
            'banner' => $this->hasChannel('banner'),
            'published_at' => $this->publish_at->getTimestampMs(),
            // Hides it on the device after expiry, also offline (same as Shoppinglist).
            'expires_at' => $this->expires_at?->getTimestampMs(),
            'read' => $read?->read_at !== null,
            'dismissed' => $read?->dismissed_at !== null,
        ];
    }
}
