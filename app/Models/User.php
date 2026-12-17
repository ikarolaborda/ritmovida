<?php

declare(strict_types=1);

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;
use Laravel\Paddle\Billable;
use Laravel\Sanctum\HasApiTokens;

#[Fillable(['name', 'email', 'password', 'locale'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use Billable, HasApiTokens, HasFactory, Notifiable;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'password_set_at' => 'datetime',
            'subscription_comped_at' => 'datetime',
        ];
    }

    /** Whether this user holds a manually granted complimentary entitlement. */
    public function isComped(): bool
    {
        return $this->subscription_comped_at !== null;
    }

    /**
     * The reverse-DNS-ish suffix we synthesize for the unique+not-null email column when Apple
     * withholds the user's real address. These accounts cannot use email-based login/recovery
     * until a real verified email is absorbed.
     */
    public const string SYNTHETIC_APPLE_EMAIL_SUFFIX = '@appleid.local';

    /** Whether the user has chosen their own password (vs only the Apple bootstrap random one). */
    public function hasChosenPassword(): bool
    {
        // Some email signups predate consistent password timestamp recording.
        return $this->apple_user_id === null || $this->password_set_at !== null;
    }

    /** Whether `email` is the synthetic Apple fallback rather than a real, deliverable address. */
    public function hasSyntheticAppleEmail(): bool
    {
        return str_ends_with($this->email, self::SYNTHETIC_APPLE_EMAIL_SUFFIX);
    }

    /**
     * @return HasOne<Profile, $this>
     */
    public function profile(): HasOne
    {
        return $this->hasOne(Profile::class);
    }

    /**
     * @return HasMany<ScaleReading, $this>
     */
    public function scaleReadings(): HasMany
    {
        return $this->hasMany(ScaleReading::class);
    }

    /**
     * @return HasMany<BodyComposition, $this>
     */
    public function bodyCompositions(): HasMany
    {
        return $this->hasMany(BodyComposition::class);
    }

    /**
     * @return HasMany<BloodGlucoseReading, $this>
     */
    public function bloodGlucoseReadings(): HasMany
    {
        return $this->hasMany(BloodGlucoseReading::class);
    }

    /**
     * @return HasMany<DailyLog, $this>
     */
    public function dailyLogs(): HasMany
    {
        return $this->hasMany(DailyLog::class);
    }

    /**
     * @return HasMany<Medication, $this>
     */
    public function medications(): HasMany
    {
        return $this->hasMany(Medication::class);
    }

    /**
     * @return HasMany<Prescription, $this>
     */
    public function prescriptions(): HasMany
    {
        return $this->hasMany(Prescription::class);
    }

    /**
     * @return HasMany<Meal, $this>
     */
    public function meals(): HasMany
    {
        return $this->hasMany(Meal::class);
    }

    /**
     * @return HasMany<Workout, $this>
     */
    public function workouts(): HasMany
    {
        return $this->hasMany(Workout::class);
    }

    /**
     * @return HasMany<Goal, $this>
     */
    public function goals(): HasMany
    {
        return $this->hasMany(Goal::class);
    }

    /**
     * @return HasMany<AiRecommendation, $this>
     */
    public function aiRecommendations(): HasMany
    {
        return $this->hasMany(AiRecommendation::class);
    }

    /**
     * @return HasMany<CoachConversation, $this>
     */
    public function coachConversations(): HasMany
    {
        return $this->hasMany(CoachConversation::class);
    }

    /**
     * @return HasMany<DeviceToken, $this>
     */
    public function deviceTokens(): HasMany
    {
        return $this->hasMany(DeviceToken::class);
    }

    /**
     * The Apple StoreKit2 subscription. Named `appleSubscription` (not `subscription`) so it does not
     * clash with Cashier's Billable::subscription() now that Paddle web billing shares this model.
     *
     * @return HasOne<Subscription, $this>
     */
    public function appleSubscription(): HasOne
    {
        return $this->hasOne(Subscription::class)->latestOfMany();
    }

    /**
     * @return HasMany<CoachMemory, $this>
     */
    public function coachMemories(): HasMany
    {
        return $this->hasMany(CoachMemory::class);
    }

    /**
     * @return HasMany<TherapyBooking, $this>
     */
    public function therapyBookings(): HasMany
    {
        return $this->hasMany(TherapyBooking::class);
    }

    /**
     * @return HasMany<TherapyGuardianConsent, $this>
     */
    public function therapyGuardianConsents(): HasMany
    {
        return $this->hasMany(TherapyGuardianConsent::class);
    }

    /**
     * The StoreKit2 appAccountToken the iOS client sends at purchase so Apple's signed payloads map
     * back to this user. Generated once on first read; never an authentication credential.
     */
    public function appAccountToken(): string
    {
        if ($this->app_account_token === null) {
            $this->app_account_token = (string) Str::uuid();
            $this->save();
        }

        return $this->app_account_token;
    }
}
