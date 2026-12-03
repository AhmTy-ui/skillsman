<?php

namespace App\Models;

use App\Enums\Role;
use App\Enums\UserStatus;
use App\Notifications\ResetPasswordNotification;
use Database\Factories\UserFactory;
use Illuminate\Auth\Passwords\CanResetPassword;
use Illuminate\Contracts\Auth\CanResetPassword as CanResetPasswordContract;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;

class User extends Authenticatable implements CanResetPasswordContract
{
    /** @use HasFactory<UserFactory> */
    use CanResetPassword, HasFactory, HasUuids, Notifiable;

    /**
     * Only identity fields the user may supply. Status, roles, verification timestamps and
     * MFA material are set explicitly by server-side code, never mass-assigned.
     */
    protected $fillable = [
        'name',
        'email',
        'phone_e164',
        'password',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'mfa_secret',
        'mfa_recovery_codes',
    ];

    /** @var Collection<int, string>|null */
    private ?Collection $activeRoleCache = null;

    protected function casts(): array
    {
        return [
            'status' => UserStatus::class,
            'email_verified_at' => 'datetime',
            'phone_verified_at' => 'datetime',
            'terms_accepted_at' => 'datetime',
            'mfa_secret' => 'encrypted',
            'mfa_recovery_codes' => 'encrypted:array',
            'mfa_confirmed_at' => 'datetime',
            'last_login_at' => 'datetime',
            'suspended_at' => 'datetime',
            'closed_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function roles(): HasMany
    {
        return $this->hasMany(UserRole::class);
    }

    public function activeRoles(): HasMany
    {
        return $this->roles()->whereNull('revoked_at');
    }

    public function profile(): HasOne
    {
        return $this->hasOne(Profile::class);
    }

    public function providerProfile(): HasOne
    {
        return $this->hasOne(ProviderProfile::class);
    }

    /** @return Collection<int, string> */
    public function roleNames(): Collection
    {
        // pluck() applies the enum cast, so normalize back to the string values callers compare against.
        return $this->activeRoleCache ??= $this->activeRoles()->pluck('role')
            ->map(fn (Role|string $role) => $role instanceof Role ? $role->value : $role)
            ->values();
    }

    public function hasRole(Role ...$roles): bool
    {
        $names = $this->roleNames();

        foreach ($roles as $role) {
            if ($names->contains($role->value)) {
                return true;
            }
        }

        return false;
    }

    public function isStaff(): bool
    {
        return $this->hasRole(...Role::staff());
    }

    public function flushRoleCache(): void
    {
        $this->activeRoleCache = null;
    }

    public function hasVerifiedContact(): bool
    {
        return $this->email_verified_at !== null || $this->phone_verified_at !== null;
    }

    public function hasMfaEnabled(): bool
    {
        return $this->mfa_confirmed_at !== null && $this->mfa_secret !== null;
    }

    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new ResetPasswordNotification($token));
    }

    public function routeNotificationForSms(): ?string
    {
        return $this->phone_e164;
    }
}
