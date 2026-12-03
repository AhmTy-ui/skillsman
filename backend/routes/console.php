<?php

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\ContactVerificationCode;
use App\Models\IdempotencyKey;
use App\Models\User;
use App\Models\UserRole;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

/*
| Bootstrap path for the first staff account (there is no admin yet to grant roles via the API).
| Run on the server by an operator; the grant is audited with the operator-supplied reason.
*/
Artisan::command('skillsman:grant-staff-role {email} {role} {--reason=}', function (string $email, string $role) {
    $role = Role::tryFrom($role);
    if (! $role || ! $role->isStaff()) {
        $this->error('Role must be one of: support, verifier, admin.');

        return 1;
    }

    $reason = (string) $this->option('reason');
    if (mb_strlen($reason) < 10) {
        $this->error('Give a --reason of at least 10 characters; it is recorded in the audit log.');

        return 1;
    }

    $user = User::where('email', mb_strtolower(trim($email)))->first();
    if (! $user) {
        $this->error('No account uses that email address. The person must register first.');

        return 1;
    }

    if ($user->hasRole($role)) {
        $this->info('The user already has this role.');

        return 0;
    }

    UserRole::forceCreate(['user_id' => $user->id, 'role' => $role, 'granted_at' => now()]);
    AuditLog::forceCreate([
        'action' => 'role.granted',
        'resource_type' => 'User',
        'resource_id' => $user->id,
        'metadata' => ['role' => $role->value, 'reason' => $reason, 'via' => 'console'],
    ]);

    $this->info("Granted {$role->value} to {$user->email}. They must set up two-step verification before using staff tools.");

    return 0;
})->purpose('Grant a staff role from the server console (audited)');

// Housekeeping: expired one-time codes and idempotency records carry no value once expired.
Schedule::call(function () {
    IdempotencyKey::where('expires_at', '<', now())->delete();
    ContactVerificationCode::where('expires_at', '<', now()->subDay())->delete();
})->daily()->name('skillsman:prune-expired-keys')->withoutOverlapping();
