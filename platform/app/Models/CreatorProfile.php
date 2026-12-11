<?php

namespace App\Models;

use App\Rules\SocialProfileUrl;
use App\Rules\StreamingChannelUrl;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class CreatorProfile extends Model
{
    use SoftDeletes;
    public const PLATFORM_FIELDS = ['Twitch' => 'twitch_url', 'Kick' => 'kick_url', 'Instagram' => 'instagram_url', 'YouTube' => 'youtube_url', 'TikTok' => 'tiktok_url', 'Facebook' => 'facebook_url'];
    public const NICHES = ['iGaming', 'Casino', 'Slots', 'Sports betting', 'Poker', 'Gaming', 'Esports', 'Crypto', 'Lifestyle'];
    public const AUDIENCE_COUNTRIES = ['Germany', 'Austria', 'Switzerland', 'France', 'Poland', 'Portugal', 'Spain', 'Italy', 'Netherlands', 'Belgium', 'Sweden', 'Norway', 'Denmark', 'Finland', 'Ireland', 'United Kingdom', 'United States', 'Canada', 'Brazil', 'Mexico', 'Argentina', 'Chile', 'Colombia', 'Georgia', 'Turkey', 'Ukraine', 'Romania', 'Greece', 'Australia', 'New Zealand', 'India', 'Japan', 'South Korea', 'Philippines', 'Indonesia', 'United Arab Emirates', 'Saudi Arabia', 'South Africa', 'Hungary', 'Kyrgyzstan'];

    protected $fillable = ['user_id', 'creator_type', 'public_name', 'country', 'language', 'platform', 'channel_url', 'twitch_url', 'kick_url', 'facebook_url', 'instagram_url', 'youtube_url', 'tiktok_url', 'verification_video_path', 'verification_video_original_name', 'verification_video_mime', 'verification_video_size', 'followers', 'average_viewers', 'audience_geos', 'vertical', 'rate', 'commercial_model', 'availability', 'bio', 'status', 'languages', 'platform_followers', 'niches', 'promotion_markets', 'historical_ftds', 'directory_platforms'];
    protected $hidden = ['historical_ftds'];

    protected function casts(): array
    {
        return ['audience_geos' => 'array', 'followers' => 'integer', 'average_viewers' => 'integer', 'rate' => 'decimal:2', 'verification_video_size' => 'integer', 'languages' => 'array', 'platform_followers' => 'array', 'niches' => 'array', 'promotion_markets' => 'array', 'historical_ftds' => 'integer', 'directory_platforms' => 'array'];
    }

    protected static function booted(): void
    {
        static::saving(function (self $profile): void {
            // Older application forms still edit one language and one audience total.
            // Discard an outdated breakdown when those legacy values are changed.
            if ($profile->exists && $profile->isDirty('language') && ! $profile->isDirty('languages')) $profile->languages = null;
            if ($profile->exists && $profile->isDirty(['platform', 'followers']) && ! $profile->isDirty('platform_followers')) $profile->platform_followers = null;
            $directoryData = $profile->only(['languages', 'platform_followers', 'niches', 'promotion_markets', 'directory_platforms']);
            $directoryData['historical_ftds'] = $profile->getAttributes()['historical_ftds'] ?? null;
            validator($directoryData, [
                'languages' => ['nullable', 'array', 'max:12'],
                'languages.*' => ['required', 'string', 'max:80', 'distinct:ignore_case'],
                'platform_followers' => ['nullable', 'array:'.implode(',', array_keys(self::PLATFORM_FIELDS))],
                'platform_followers.*' => ['nullable', 'integer', 'min:0', 'max:2147483647'],
                'niches' => ['nullable', 'array', 'max:9'],
                'niches.*' => ['required', 'distinct', \Illuminate\Validation\Rule::in(self::NICHES)],
                'promotion_markets' => ['nullable', 'array', 'max:60'],
                'promotion_markets.*' => ['required', 'string', 'max:80', 'distinct:ignore_case'],
                'historical_ftds' => ['nullable', 'integer', 'min:0', 'max:2147483647'],
                'directory_platforms' => ['nullable', 'array', 'max:6'],
                'directory_platforms.*' => ['required', 'distinct', \Illuminate\Validation\Rule::in(array_keys(self::PLATFORM_FIELDS))],
            ])->validate();
            if ($profile->isDirty('languages') && $profile->languages) $profile->language = $profile->languages[0];
            if ($profile->isDirty('platform_followers')) {
                $counts = array_filter($profile->platform_followers ?? [], fn ($value) => $value !== null && $value !== '');
                $profile->platform_followers = $counts ? array_map('intval', $counts) : null;
                if ($counts) $profile->followers = array_sum($counts);
            }
        });
    }

    public function directoryLanguages(): array
    {
        return $this->languages ?: array_values(array_filter(array_map('trim', preg_split('/[,;\/|]+/', $this->language ?? ''))));
    }

    public function directoryNiches(): array
    {
        return $this->niches ?: array_values(array_filter([$this->vertical]));
    }

    /** Private staff projection. Unknown platform counts remain unknown, not fabricated zeros. */
    public function directoryChannels(): array
    {
        $channels = [];
        foreach (self::PLATFORM_FIELDS as $platform => $field) {
            $url = $this->{$field} ?: ($this->platform === $platform ? $this->channel_url : null);
            $count = $this->platform_followers[$platform] ?? (! $this->platform_followers && $this->platform === $platform ? $this->followers : null);
            if (! $url && $count === null && $this->platform !== $platform) continue;
            $url = in_array($platform, ['Twitch', 'Kick'], true)
                ? StreamingChannelUrl::canonicalize($url, $platform) : SocialProfileUrl::canonicalize($url, $platform);
            $channels[] = ['platform' => $platform, 'followers' => $count, 'url' => $url];
        }
        return $channels;
    }

    public function directoryDisplayPlatforms(): array
    {
        return $this->directory_platforms ?? ['Twitch', 'Kick'];
    }

    public function directoryVisibleChannels(): array
    {
        return array_values(array_filter($this->directoryChannels(), fn (array $channel) => in_array($channel['platform'], $this->directoryDisplayPlatforms(), true)));
    }

    public function scopeOnDirectoryPlatform(Builder $query, string $platform): Builder
    {
        if (! isset(self::PLATFORM_FIELDS[$platform])) return $query->whereRaw('1 = 0');
        return $query->where(fn (Builder $q) => $q->where('platform', $platform)
            ->orWhere(self::PLATFORM_FIELDS[$platform], '<>', '')->orWhereNotNull('platform_followers->'.$platform));
    }

    public function scopeSpeaking(Builder $query, string $language): Builder
    {
        return $query->where(fn (Builder $q) => $q->whereJsonContains('languages', $language)
            ->orWhere(fn (Builder $legacy) => $legacy->where(fn (Builder $empty) => $empty->whereNull('languages')->orWhereJsonLength('languages', 0))
                ->where('language', $language)));
    }

    public function scopeInDirectoryNiche(Builder $query, string $niche): Builder
    {
        return $query->where(fn (Builder $q) => $q->whereJsonContains('niches', $niche)
            ->orWhere(fn (Builder $legacy) => $legacy->where(fn (Builder $empty) => $empty->whereNull('niches')->orWhereJsonLength('niches', 0))
                ->where('vertical', $niche)));
    }

    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function invitations(): HasMany { return $this->hasMany(Invitation::class); }
    public function getCodeAttribute(): string { return 'Creator #'.str_pad((string) $this->id, 3, '0', STR_PAD_LEFT); }
}
