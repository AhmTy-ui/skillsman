<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\PricingMode;
use App\Enums\ProviderVerificationStatus;
use App\Enums\Role;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ProviderProfileRequest;
use App\Http\Resources\Api\V1\ProviderProfileResource;
use App\Models\ProviderProfile;
use App\Models\ProviderService;
use App\Models\User;
use App\Models\UserRole;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** A provider managing their own profile, services, coverage and availability. */
class ProviderProfileController extends Controller
{
    private const RELATIONS = ['services', 'serviceAreas', 'availability'];

    public function __construct(private readonly AuditLogger $audit) {}

    /** Provider application: creates an unpublished profile and grants the provider role. */
    public function store(ProviderProfileRequest $request): JsonResponse
    {
        $user = $request->user();

        if (! $user->hasVerifiedContact()) {
            throw ApiException::forbidden('contact_unverified', 'Verify your email or phone before applying as a provider.');
        }

        $profile = DB::transaction(function () use ($request, $user) {
            if (ProviderProfile::where('user_id', $user->id)->lockForUpdate()->exists()) {
                throw ApiException::conflict('provider_exists', 'You already have a provider profile.');
            }

            $profile = new ProviderProfile($request->safe()->except('is_published'));
            $profile->forceFill([
                'user_id' => $user->id,
                'verification_status' => ProviderVerificationStatus::Draft,
                'is_published' => false,
            ])->save();

            if (! $user->hasRole(Role::Provider)) {
                UserRole::forceCreate(['user_id' => $user->id, 'role' => Role::Provider, 'granted_at' => now()]);
                $user->flushRoleCache();
            }

            $this->audit->record('provider.applied', $profile, [], $user);

            return $profile;
        });

        return (new ProviderProfileResource($profile->load(self::RELATIONS)))->response()->setStatusCode(201);
    }

    public function show(Request $request): ProviderProfileResource
    {
        return new ProviderProfileResource($this->profile($request->user())->load(self::RELATIONS));
    }

    public function update(ProviderProfileRequest $request): ProviderProfileResource
    {
        $user = $request->user();
        $profile = $this->profile($user)->load(self::RELATIONS);

        $profile->fill($request->safe()->except('is_published'));

        if ($request->has('is_published')) {
            $publish = $request->boolean('is_published');

            if ($publish && ! $user->hasVerifiedContact()) {
                throw ApiException::unprocessable('contact_unverified', 'Verify your email or phone before publishing your profile.');
            }
            if ($publish && ($profile->services->where('is_active', true)->isEmpty() || $profile->serviceAreas->isEmpty())) {
                throw ApiException::unprocessable('profile_incomplete', 'Add at least one service and one service area before publishing.');
            }
            if ($publish && $profile->verification_status === ProviderVerificationStatus::Suspended) {
                throw ApiException::forbidden('provider_suspended', 'Your provider profile is suspended. Contact Skillsman support.');
            }

            $profile->is_published = $publish;
        }

        $profile->save();

        return new ProviderProfileResource($profile->fresh(self::RELATIONS));
    }

    public function storeService(Request $request): JsonResponse
    {
        $profile = $this->profile($request->user());
        $data = $this->validateService($request, true);

        if ($profile->services()->count() >= 20) {
            throw ApiException::unprocessable('too_many_services', 'You can list up to 20 services.');
        }

        $service = new ProviderService($data);
        $service->provider()->associate($profile)->save();

        return response()->json(['id' => $service->id], 201);
    }

    public function updateService(Request $request, ProviderService $service): ProviderProfileResource
    {
        $profile = $this->profile($request->user());
        abort_unless($service->provider_id === $profile->id, 404);

        $service->fill($this->validateService($request, false))->save();

        return new ProviderProfileResource($profile->load(self::RELATIONS));
    }

    public function destroyService(Request $request, ProviderService $service): Response
    {
        $profile = $this->profile($request->user());
        abort_unless($service->provider_id === $profile->id, 404);

        // Deactivate rather than delete; existing requests and quotes may reference the category.
        $service->forceFill(['is_active' => false])->save();

        return response()->noContent();
    }

    /** Replaces the full list of service areas. */
    public function replaceAreas(Request $request): ProviderProfileResource
    {
        $profile = $this->profile($request->user());
        $data = $request->validate([
            'areas' => ['present', 'array', 'max:15'],
            'areas.*.lga' => ['required', Rule::in(config('skillsman.launch_lgas'))],
            'areas.*.town_or_area' => ['nullable', 'string', 'max:120'],
            'areas.*.travel_radius_km' => ['nullable', 'numeric', 'min:0', 'max:200'],
        ]);

        DB::transaction(function () use ($profile, $data) {
            $profile->serviceAreas()->delete();
            $profile->serviceAreas()->createMany($data['areas']);

            if ($data['areas'] === []) {
                $profile->forceFill(['is_published' => false])->save();
            }
        });

        return new ProviderProfileResource($profile->fresh(self::RELATIONS));
    }

    /** Replaces the weekly availability pattern (weekday 0 = Sunday). */
    public function replaceAvailability(Request $request): ProviderProfileResource
    {
        $profile = $this->profile($request->user());
        $data = $request->validate([
            'slots' => ['present', 'array', 'max:21'],
            'slots.*.weekday' => ['required', 'integer', 'between:0,6'],
            'slots.*.start_time' => ['required', 'date_format:H:i'],
            'slots.*.end_time' => ['required', 'date_format:H:i', 'after:slots.*.start_time'],
            'slots.*.is_available' => ['sometimes', 'boolean'],
        ]);

        DB::transaction(function () use ($profile, $data) {
            $profile->availability()->delete();
            $profile->availability()->createMany($data['slots']);
        });

        return new ProviderProfileResource($profile->fresh(self::RELATIONS));
    }

    private function profile(User $user): ProviderProfile
    {
        return $user->providerProfile ?? throw ApiException::forbidden('not_a_provider', 'Apply as a provider first.');
    }

    private function validateService(Request $request, bool $creating): array
    {
        $required = $creating ? 'required' : 'sometimes';

        return $request->validate([
            'category_id' => [$required, 'uuid', Rule::exists('service_categories', 'id')->where('is_active', true)],
            'service_name' => [$required, 'string', 'min:2', 'max:120'],
            'description' => ['nullable', 'string', 'max:1000'],
            'pricing_mode' => [$required, Rule::enum(PricingMode::class)],
            'is_active' => ['sometimes', 'boolean'],
        ]);
    }
}
