<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Actions\Identity\AdministerAccounts;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Admin-only account controls. Every action requires a written reason and is audited. */
class AccountAdminController extends Controller
{
    public function __construct(private readonly AdministerAccounts $accounts) {}

    public function suspend(Request $request, User $user): JsonResponse
    {
        $this->accounts->suspend($user, $request->user(), $this->reason($request));

        return $this->status($user);
    }

    public function reinstate(Request $request, User $user): JsonResponse
    {
        $this->accounts->reinstate($user, $request->user(), $this->reason($request));

        return $this->status($user);
    }

    public function grantRole(Request $request, User $user): JsonResponse
    {
        $data = $request->validate([
            'role' => ['required', Rule::enum(Role::class)->except([Role::Customer])],
            'reason' => ['required', 'string', 'min:10', 'max:500'],
        ]);

        $this->accounts->grantRole($user, Role::from($data['role']), $request->user(), $data['reason']);

        return $this->status($user);
    }

    public function revokeRole(Request $request, User $user, string $role): JsonResponse
    {
        $role = Role::tryFrom($role) ?? abort(404);
        $this->accounts->revokeRole($user, $role, $request->user(), $this->reason($request));

        return $this->status($user);
    }

    private function reason(Request $request): string
    {
        return $request->validate(['reason' => ['required', 'string', 'min:10', 'max:500']])['reason'];
    }

    private function status(User $user): JsonResponse
    {
        $user->refresh()->flushRoleCache();

        return response()->json([
            'id' => $user->id,
            'status' => $user->status->value,
            'roles' => $user->roleNames()->values(),
        ]);
    }
}
