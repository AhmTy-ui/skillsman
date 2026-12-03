<?php

namespace App\Actions\Identity;

use App\Enums\Role;
use App\Enums\UserStatus;
use App\Exceptions\ApiException;
use App\Models\User;
use App\Models\UserRole;
use App\Notifications\SecurityAlertNotification;
use App\Services\AuditLogger;
use App\Services\SessionService;
use Illuminate\Support\Facades\DB;

/** Privileged account operations. Every change requires a reason and is audited. */
class AdministerAccounts
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly SessionService $sessions,
    ) {}

    public function grantRole(User $target, Role $role, User $admin, string $reason): void
    {
        DB::transaction(function () use ($target, $role, $admin, $reason) {
            if ($target->hasRole($role)) {
                throw ApiException::conflict('role_exists', 'The user already has this role.');
            }

            UserRole::forceCreate([
                'user_id' => $target->id,
                'role' => $role,
                'granted_by' => $admin->id,
                'granted_at' => now(),
            ]);
            $this->audit->record('role.granted', $target, ['role' => $role->value, 'reason' => $reason], $admin);
        });

        $target->flushRoleCache();
        // Privilege change: force re-authentication everywhere.
        $this->sessions->revokeAll($target);
        $target->notify(new SecurityAlertNotification("The {$role->value} role was added to your account."));
    }

    public function revokeRole(User $target, Role $role, User $admin, string $reason): void
    {
        if ($target->is($admin) && $role === Role::Admin) {
            throw ApiException::conflict('cannot_revoke_self', 'You cannot remove your own admin role.');
        }

        $updated = UserRole::where('user_id', $target->id)
            ->where('role', $role->value)
            ->whereNull('revoked_at')
            ->update(['revoked_at' => now()]);

        if ($updated === 0) {
            throw ApiException::conflict('role_missing', 'The user does not have this role.');
        }

        $this->audit->record('role.revoked', $target, ['role' => $role->value, 'reason' => $reason], $admin);
        $target->flushRoleCache();
        $this->sessions->revokeAll($target);
    }

    public function suspend(User $target, User $admin, string $reason): void
    {
        if ($target->is($admin)) {
            throw ApiException::conflict('cannot_suspend_self', 'You cannot suspend your own account.');
        }

        DB::transaction(function () use ($target, $admin, $reason) {
            $target->forceFill([
                'status' => UserStatus::Suspended,
                'suspended_at' => now(),
                'suspension_reason' => $reason,
            ])->save();
            $target->providerProfile?->forceFill(['is_published' => false])->save();
            $this->audit->record('user.suspended', $target, ['reason' => $reason], $admin);
        });

        $this->sessions->revokeAll($target);
    }

    public function reinstate(User $target, User $admin, string $reason): void
    {
        if ($target->status !== UserStatus::Suspended) {
            throw ApiException::conflict('not_suspended', 'The account is not suspended.');
        }

        $target->forceFill([
            'status' => $target->hasVerifiedContact() ? UserStatus::Active : UserStatus::PendingContactVerification,
            'suspended_at' => null,
            'suspension_reason' => null,
        ])->save();
        $this->audit->record('user.reinstated', $target, ['reason' => $reason], $admin);
    }
}
