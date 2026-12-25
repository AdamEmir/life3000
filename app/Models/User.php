<?php

namespace App\Models;

use App\Modules\Insights\Models\ChatMessage;
use App\Modules\Insights\Models\Insight;
use App\Modules\Llm\Models\LlmDraft;
use App\Modules\Llm\Models\LlmRequest;
use App\Modules\Nutrition\Models\Meal;
use App\Modules\Nutrition\Models\SavedFood;
use App\Modules\Profile\Models\Profile;
use App\Modules\Reminders\Models\ReminderPreference;
use App\Modules\Reminders\Models\SentReminder;
use App\Modules\Vehicles\Models\ServiceType;
use App\Modules\Vehicles\Models\Vehicle;
use App\Modules\Water\Models\WaterLog;
use App\Modules\Weight\Models\BodyMeasurement;
use App\Modules\Weight\Models\ProgressPhoto;
use App\Modules\Weight\Models\WeightEntry;
use Carbon\CarbonImmutable;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use NotificationChannels\WebPush\HasPushSubscriptions;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string $timezone IANA time zone name, e.g. Asia/Kuala_Lumpur
 * @property string $locale Display language, en or ms
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property string|null $quiet_from Quiet hours start, 'HH:MM:SS' local wall-clock (both null = off)
 * @property string|null $quiet_until Quiet hours end, 'HH:MM:SS' local wall-clock (both null = off)
 * @property bool $hide_progress_photos Show progress photos behind a tap (default true)
 * @property bool $is_admin Owner-only admin flag; never mass-assigned, set with admin:grant / admin:revoke
 * @property CarbonImmutable|null $disabled_at When the account was disabled (null while active)
 * @property CarbonImmutable|null $last_seen_at Last authenticated request, throttled
 * @property bool|null $push_subscriptions_exists Set by withExists("pushSubscriptions"); null when not loaded
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 *
 * Uses HasPushSubscriptions: pushSubscriptions(), updatePushSubscription(), deletePushSubscription().
 */
#[Fillable(['name', 'email', 'password', 'timezone', 'locale', 'quiet_from', 'quiet_until', 'hide_progress_photos'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements HasLocalePreference, MustVerifyEmail, PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasPushSubscriptions, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    /**
     * Default attribute values, the same as the column defaults so a model that was never reloaded agrees.
     *
     * @var array<string, string|bool>
     */
    protected $attributes = [
        'quiet_from' => '22:00:00',
        'quiet_until' => '07:00:00',
        'hide_progress_photos' => true,
    ];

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
            'is_admin' => 'boolean',
            'hide_progress_photos' => 'boolean',
            'disabled_at' => 'immutable_datetime',
            'last_seen_at' => 'immutable_datetime',
        ];
    }

    /**
     * The language for mails and notifications sent to this user.
     *
     * Laravel applies it when it sends or queues a mail/notification without a request (queue workers, other
     * devices), so the message uses the user's own language rather than the app default.
     *
     * @return string|null en or ms; null (a model not yet reloaded after create) falls back to the app locale
     */
    public function preferredLocale(): ?string
    {
        return $this->locale;
    }

    /**
     * Whether the user is an admin and the account is not disabled.
     */
    public function isActiveAdmin(): bool
    {
        return $this->is_admin && $this->disabled_at === null;
    }

    /**
     * Start of today in the user's own time zone.
     *
     * "Today" is per user (users.timezone), while app.timezone stays UTC, so a
     * user logging at 00:30 local time still gets their local date.
     */
    public function today(): CarbonImmutable
    {
        return CarbonImmutable::now($this->timezone)->startOfDay();
    }

    /**
     * The user's weight log.
     *
     * @return HasMany<WeightEntry, $this>
     */
    public function weightEntries(): HasMany
    {
        return $this->hasMany(WeightEntry::class);
    }

    /**
     * The user's body measurements (tape sites), one row per day.
     *
     * @return HasMany<BodyMeasurement, $this>
     */
    public function bodyMeasurements(): HasMany
    {
        return $this->hasMany(BodyMeasurement::class);
    }

    /**
     * The user's progress photos (private; only the image route ever serves the files).
     *
     * @return HasMany<ProgressPhoto, $this>
     */
    public function progressPhotos(): HasMany
    {
        return $this->hasMany(ProgressPhoto::class);
    }

    /**
     * The user's newest weight entry by measured date (null without entries).
     *
     * One definition of "latest weight" for the weight page, Today and the body profile.
     *
     * @return HasOne<WeightEntry, $this>
     */
    public function latestWeightEntry(): HasOne
    {
        return $this->hasOne(WeightEntry::class)->latestOfMany('measured_on');
    }

    /**
     * The user's cars.
     *
     * @return HasMany<Vehicle, $this>
     */
    public function vehicles(): HasMany
    {
        return $this->hasMany(Vehicle::class);
    }

    /**
     * The user's logged meals.
     *
     * @return HasMany<Meal, $this>
     */
    public function meals(): HasMany
    {
        return $this->hasMany(Meal::class);
    }

    /**
     * The user's glasses of water.
     *
     * @return HasMany<WaterLog, $this>
     */
    public function waterLogs(): HasMany
    {
        return $this->hasMany(WaterLog::class);
    }

    /**
     * The user's LLM calls (the cost log).
     *
     * @return HasMany<LlmRequest, $this>
     */
    public function llmRequests(): HasMany
    {
        return $this->hasMany(LlmRequest::class);
    }

    /**
     * The user's AI estimate drafts (short-lived, pruned after a day).
     *
     * @return HasMany<LlmDraft, $this>
     */
    public function llmDrafts(): HasMany
    {
        return $this->hasMany(LlmDraft::class);
    }

    /**
     * The user's reusable foods.
     *
     * @return HasMany<SavedFood, $this>
     */
    public function savedFoods(): HasMany
    {
        return $this->hasMany(SavedFood::class);
    }

    /**
     * The user's own service types (the shared catalogue is not included; see ServiceType::visibleTo()).
     *
     * @return HasMany<ServiceType, $this>
     */
    public function serviceTypes(): HasMany
    {
        return $this->hasMany(ServiceType::class);
    }

    /**
     * The user's body profile and daily targets.
     *
     * @return HasOne<Profile, $this>
     */
    public function profile(): HasOne
    {
        return $this->hasOne(Profile::class);
    }

    /**
     * The user's saved reminder choices (a type without a row uses its source defaults).
     *
     * @return HasMany<ReminderPreference, $this>
     */
    public function reminderPreferences(): HasMany
    {
        return $this->hasMany(ReminderPreference::class);
    }

    /**
     * The user's weekly AI insights, one per local week.
     *
     * @return HasMany<Insight, $this>
     */
    public function insights(): HasMany
    {
        return $this->hasMany(Insight::class);
    }

    /**
     * The user's chat over their own logs: their questions and the model's answers.
     *
     * @return HasMany<ChatMessage, $this>
     */
    public function chatMessages(): HasMany
    {
        return $this->hasMany(ChatMessage::class);
    }

    /**
     * The reminders already sent to the user (the send-once log).
     *
     * @return HasMany<SentReminder, $this>
     */
    public function sentReminders(): HasMany
    {
        return $this->hasMany(SentReminder::class);
    }
}
