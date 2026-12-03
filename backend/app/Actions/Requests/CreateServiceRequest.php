<?php

namespace App\Actions\Requests;

use App\Enums\InvitationStatus;
use App\Enums\ProviderVerificationStatus;
use App\Enums\ServiceRequestStatus;
use App\Exceptions\ApiException;
use App\Models\ProviderProfile;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Notifications\MarketplaceUpdateNotification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class CreateServiceRequest
{
    /**
     * @param  array<string, mixed>  $data  validated request input
     * @param  list<string>  $providerIds  providers the customer selected (may be empty)
     */
    public function execute(User $customer, array $data, array $providerIds = []): ServiceRequest
    {
        $providers = $this->resolveProviders($customer, $data['category_id'], $data['lga'], $providerIds);

        $request = DB::transaction(function () use ($customer, $data, $providers) {
            $request = new ServiceRequest($data);
            $request->forceFill([
                'customer_id' => $customer->id,
                'status' => ServiceRequestStatus::Open,
            ])->save();

            $now = now();
            $request->invitedProviders()->attach($providers->mapWithKeys(fn (ProviderProfile $p) => [
                $p->id => ['delivery_status' => InvitationStatus::Sent->value, 'sent_at' => $now],
            ])->all());

            return $request;
        });

        foreach ($providers as $provider) {
            $provider->user->notify(new MarketplaceUpdateNotification(
                'request.invited',
                'New service request: '.$request->title,
                '/provider/requests/'.$request->id,
                ['request_id' => $request->id],
            ));
        }

        return $request;
    }

    /** @return Collection<int, ProviderProfile> */
    private function resolveProviders(User $customer, string $categoryId, string $lga, array $providerIds): Collection
    {
        $base = ProviderProfile::query()
            ->publiclyVisible()
            ->serving($categoryId, $lga)
            ->where('user_id', '!=', $customer->id)
            ->with('user');

        if ($providerIds !== []) {
            $providers = (clone $base)->whereIn('id', array_unique($providerIds))->get();

            if ($providers->count() !== count(array_unique($providerIds))) {
                throw ApiException::unprocessable('provider_not_eligible', 'One or more selected providers do not offer this service in the selected area.');
            }

            return $providers;
        }

        $verified = array_map(fn ($s) => $s->value, array_filter(
            ProviderVerificationStatus::cases(),
            fn ($s) => $s->isVerifiedLevel(),
        ));

        return $base
            ->orderByRaw('CASE WHEN verification_status IN ('.implode(',', array_fill(0, count($verified), '?')).') THEN 0 ELSE 1 END', $verified)
            ->orderByDesc('review_count')
            ->limit((int) config('skillsman.marketplace.auto_invite_limit'))
            ->get();
    }
}
