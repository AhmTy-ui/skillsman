<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Writes append-only audit events. Metadata must stay minimal: never pass secrets,
 * document contents, OTPs or exact addresses.
 */
class AuditLogger
{
    public function __construct(private readonly Request $request) {}

    public function record(string $action, ?Model $resource = null, array $metadata = [], ?User $actor = null): AuditLog
    {
        $actor ??= $this->request->user();
        $ip = $this->request->ip();

        return AuditLog::forceCreate([
            'actor_user_id' => $actor?->getKey(),
            'action' => $action,
            'resource_type' => $resource ? class_basename($resource) : null,
            'resource_id' => $resource?->getKey(),
            'request_id' => $this->request->attributes->get('request_id'),
            // Keyed hash rather than the raw address, so logs cannot be used to locate users.
            'ip_hash' => $ip ? hash_hmac('sha256', $ip, (string) config('app.key')) : null,
            'metadata' => $metadata ?: null,
        ]);
    }
}
