<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Identity\RegisterUser;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\LoginRequest;
use App\Http\Requests\Api\V1\RegisterRequest;
use App\Http\Resources\Api\V1\UserResource;
use App\Models\User;
use App\Notifications\SecurityAlertNotification;
use App\Services\AuditLogger;
use App\Services\SessionService;
use App\Support\ContactNormalizer;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;

class AuthController extends Controller
{
    private const REGISTERED_MESSAGE = 'If these details can be used, we have sent a verification code. Sign in to continue.';

    private const RESET_REQUESTED_MESSAGE = 'If an account uses this email, we have sent a password reset link.';

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * The response is identical whether or not the email/phone is already registered, so the
     * endpoint cannot be used to discover accounts. The SPA signs in straight after registering.
     */
    public function register(RegisterRequest $request, RegisterUser $register): JsonResponse
    {
        $data = $request->validated();

        $existing = User::query()
            ->when($data['email'] ?? null, fn ($q, $email) => $q->orWhere('email', $email))
            ->when($data['phone'] ?? null, fn ($q, $phone) => $q->orWhere('phone_e164', $phone))
            ->first();

        if ($existing) {
            $existing->notify(new SecurityAlertNotification('Someone tried to create a new Skillsman account with your contact details. If this was you, sign in or reset your password instead.'));
        } else {
            try {
                $register->execute($data);
            } catch (UniqueConstraintViolationException) {
                // Lost a race with a concurrent registration for the same contact; same response.
            }
        }

        return response()->json(['message' => self::REGISTERED_MESSAGE], 202);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $login = trim($request->validated('login'));
        $user = str_contains($login, '@')
            ? User::where('email', ContactNormalizer::email($login))->first()
            : User::where('phone_e164', ContactNormalizer::phone($login))->first();

        if ($user?->password) {
            $passwordOk = Hash::check($request->validated('password'), $user->password);
        } else {
            Hash::make(Str::random(32)); // spend comparable time so unknown accounts are not detectable
            $passwordOk = false;
        }

        if (! $user || ! $passwordOk) {
            throw new ApiException('invalid_credentials', 'The sign-in details are incorrect.', 401);
        }

        if (! $user->status->canSignIn()) {
            $this->audit->record('auth.login_blocked', $user, ['status' => $user->status->value], $user);
            throw ApiException::forbidden('account_unavailable', 'This account cannot be used. Contact Skillsman support.');
        }

        Auth::guard('web')->login($user, $request->boolean('remember'));
        if ($request->hasSession()) {
            $request->session()->regenerate();
        }

        $user->forceFill(['last_login_at' => now()])->saveQuietly();
        $this->audit->record('auth.login', $user, [], $user);

        return response()->json([
            'user' => new UserResource($user->load(['profile', 'providerProfile'])),
            // Staff must pass an MFA challenge before staff routes open.
            'mfa_required' => $user->isStaff(),
        ]);
    }

    public function logout(Request $request): Response
    {
        $user = $request->user();
        Auth::guard('web')->logout();

        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        $this->audit->record('auth.logout', $user, [], $user);

        return response()->noContent();
    }

    public function forgotPassword(Request $request): JsonResponse
    {
        $request->merge(['email' => ContactNormalizer::email($request->input('email'))]);
        $request->validate(['email' => ['required', 'email:rfc', 'max:191']]);

        // The broker's status (sent / unknown user / throttled) is never revealed.
        Password::sendResetLink($request->only('email'));

        return response()->json(['message' => self::RESET_REQUESTED_MESSAGE], 202);
    }

    public function resetPassword(Request $request, SessionService $sessions): JsonResponse
    {
        $request->merge(['email' => ContactNormalizer::email($request->input('email'))]);
        $request->validate([
            'token' => ['required', 'string', 'max:200'],
            'email' => ['required', 'email:rfc', 'max:191'],
            'password' => ['required', 'string', 'max:200', 'confirmed', PasswordRule::defaults()],
        ]);

        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function (User $user, string $password) use ($sessions) {
                $user->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
                $sessions->revokeAll($user);
                $this->audit->record('auth.password_reset', $user, [], $user);
                $user->notify(new SecurityAlertNotification('Your Skillsman password was changed and you were signed out everywhere.'));
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            throw ApiException::unprocessable('invalid_reset_token', 'This reset link is invalid or has expired. Request a new one.');
        }

        return response()->json(['message' => 'Your password has been reset. Sign in with your new password.']);
    }
}
