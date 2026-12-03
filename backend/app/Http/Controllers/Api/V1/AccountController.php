<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\UserResource;
use App\Models\Profile;
use App\Notifications\SecurityAlertNotification;
use App\Services\AuditLogger;
use App\Services\ContactVerificationService;
use App\Services\SessionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The signed-in user's own account, contact verification, sessions and notifications. */
class AccountController extends Controller
{
    public function show(Request $request): UserResource
    {
        return new UserResource($request->user()->load(['profile', 'providerProfile']));
    }

    /** Email/phone changes need re-verification and are not editable here yet. */
    public function update(Request $request): UserResource
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'min:2', 'max:100'],
            'display_name' => ['sometimes', 'string', 'min:2', 'max:100'],
            'preferred_language' => ['sometimes', 'nullable', Rule::in(['en', 'ig', 'pcm'])],
        ]);

        $user = $request->user();

        if (isset($data['name'])) {
            $user->fill(['name' => $data['name']])->save();
        }

        $profile = $user->profile ?? (new Profile(['display_name' => $user->name]))->user()->associate($user);
        $profile->fill(array_intersect_key($data, array_flip(['display_name', 'preferred_language'])))->save();

        return new UserResource($user->fresh(['profile', 'providerProfile']));
    }

    public function sendVerification(Request $request, ContactVerificationService $verification): JsonResponse
    {
        $data = $request->validate(['channel' => ['required', Rule::in([ContactVerificationService::CHANNEL_EMAIL, ContactVerificationService::CHANNEL_PHONE])]]);

        $verification->send($request->user(), $data['channel']);

        return response()->json(['message' => 'A new code has been sent.'], 202);
    }

    public function confirmVerification(Request $request, ContactVerificationService $verification): UserResource
    {
        $data = $request->validate([
            'channel' => ['required', Rule::in([ContactVerificationService::CHANNEL_EMAIL, ContactVerificationService::CHANNEL_PHONE])],
            'code' => ['required', 'digits:6'],
        ]);

        $verification->verify($request->user(), $data['channel'], $data['code']);

        return new UserResource($request->user()->fresh(['profile', 'providerProfile']));
    }

    /** "Sign out other devices": keeps the current session. */
    public function revokeOtherSessions(Request $request, SessionService $sessions, AuditLogger $audit): JsonResponse
    {
        $user = $request->user();
        $count = $sessions->revokeAll($user, $request->hasSession() ? $request->session()->getId() : null);

        $audit->record('auth.sessions_revoked', $user, ['count' => $count], $user);
        $user->notify(new SecurityAlertNotification('You signed out of Skillsman on all other devices.'));

        return response()->json(['revoked' => $count]);
    }

    public function notifications(Request $request): JsonResponse
    {
        $page = $request->user()->notifications()->latest()->paginate($this->perPage($request));

        return response()->json([
            'data' => collect($page->items())->map(fn ($n) => [
                'id' => $n->id,
                'kind' => $n->data['kind'] ?? null,
                'message' => $n->data['message'] ?? null,
                'path' => $n->data['path'] ?? null,
                'read' => $n->read_at !== null,
                'created_at' => $n->created_at?->toIso8601ZuluString(),
            ]),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'unread' => $request->user()->unreadNotifications()->count(),
            ],
        ]);
    }

    public function markNotificationsRead(Request $request): JsonResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return response()->json(['unread' => 0]);
    }
}
