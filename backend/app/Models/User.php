<?php

namespace App\Models;

use App\Modules\Identity\AccountAccessRevoker;
use App\Modules\Identity\Username;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Laravel\Sanctum\HasApiTokens;

/**
 * @property string $id
 * @property string $name
 * @property string $username
 * @property string $email
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property bool $is_active
 * @property int $version
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'username', 'email', 'password'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasUuids, Notifiable;

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected static function booted(): void
    {
        static::creating(function (User $user): void {
            if (! isset($user->username)) {
                $user->username = Username::availableFromEmail($user->email);
            }
        });
        static::updated(function (User $user): void {
            if (($user->wasChanged('is_active') && ! $user->is_active) || $user->wasChanged('password')) {
                app(AccountAccessRevoker::class)->account($user);
            }
        });
    }

    /** @return Attribute<string, string> */
    protected function username(): Attribute
    {
        return Attribute::make(set: fn (string $value): string => Username::normalize($value));
    }

    protected function performUpdate(Builder $query): bool
    {
        // Join an action transaction so Laravel preserves the original MySQL error
        // for whole-command retries. Fortify still gets an atomic update at level 0.
        $write = fn () => parent::performUpdate($query);

        return $this->getConnection()->transactionLevel() > 0
            ? $write()
            : $this->getConnection()->transaction($write);
    }

    /** @return BelongsToMany<Role, $this> */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'role_user');
    }

    /** @return BelongsToMany<Site, $this> */
    public function sites(): BelongsToMany
    {
        return $this->belongsToMany(Site::class, 'user_sites');
    }

    /** @return HasMany<AuthDevice, $this> */
    public function authDevices(): HasMany
    {
        return $this->hasMany(AuthDevice::class);
    }

    /** @return HasMany<UserSiteAssignmentHistory, $this> */
    public function siteAssignmentHistories(): HasMany
    {
        return $this->hasMany(UserSiteAssignmentHistory::class);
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
            'is_active' => 'boolean',
            'version' => 'integer',
        ];
    }

    /**
     * Determine if two-factor authentication has been enabled on the account.
     */
    public function hasEnabledTwoFactorAuthentication(): bool
    {
        return ! is_null($this->two_factor_secret) && ! is_null($this->two_factor_confirmed_at);
    }

    /**
     * Get the user's initials
     */
    public function initials(): string
    {
        $initials = Str::initials($this->name, true);

        return Str::length($initials) > 1
            ? Str::substr($initials, 0, 1).Str::substr($initials, -1)
            : $initials;
    }
}
