<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Carbon\CarbonImmutable;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Laravel\Passport\Contracts\OAuthenticatable;
use Laravel\Passport\HasApiTokens;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $timezone
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'email', 'password', 'timezone'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements OAuthenticatable, PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    /**
     * Every new user starts with the default flags.
     */
    protected static function booted(): void
    {
        static::created(function (User $user): void {
            foreach (Flag::DEFAULTS as $flag) {
                $user->flags()->create($flag);
            }
        });
    }

    /**
     * @return HasMany<CalendarItem, $this>
     */
    public function calendarItems(): HasMany
    {
        return $this->hasMany(CalendarItem::class);
    }

    /**
     * The user's calendar items, in start order, that are on a timeline from
     * one moment to another, either themselves or with the time before or
     * after them, which can reach onto it from a day either side.
     *
     * @return Collection<int, CalendarItem>
     */
    public function calendarItemsOnTimeline(CarbonImmutable $from, CarbonImmutable $until): Collection
    {
        return $this->calendarItems()
            ->where('starts_at', '<', $until->addMinutes(CalendarItem::MAX_EXTRA_MINUTES))
            ->where('ends_at', '>', $from->subMinutes(CalendarItem::MAX_EXTRA_MINUTES))
            ->with(['subCategory.category', 'flags'])
            ->orderBy('starts_at')
            ->orderBy('id')
            ->get()
            ->filter(fn (CalendarItem $calendarItem): bool => $calendarItem->startsWithTimeBefore() < $until && $calendarItem->endsWithTimeAfter() > $from)
            ->values();
    }

    /**
     * @return HasMany<Category, $this>
     */
    public function categories(): HasMany
    {
        return $this->hasMany(Category::class);
    }

    /**
     * @return HasMany<Flag, $this>
     */
    public function flags(): HasMany
    {
        return $this->hasMany(Flag::class);
    }

    /**
     * The user's timezone, or the app's until their browser has set one.
     */
    public function localTimezone(): string
    {
        return $this->timezone ?? config()->string('app.timezone');
    }

    /**
     * The time it is now in the user's timezone.
     */
    public function now(): CarbonImmutable
    {
        return CarbonImmutable::now($this->localTimezone());
    }

    /**
     * The start of today in the user's timezone. Calendar item times are the
     * times the user typed in, with no timezone of their own, so it is the
     * same date and time in the app's timezone, which they are stored in.
     */
    public function today(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->now()->toDateString());
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }
}
