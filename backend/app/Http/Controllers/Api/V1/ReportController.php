<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\CaseStatus;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\ProviderProfile;
use App\Models\Report;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Users report a provider, a booking or a general safety concern to support. */
class ReportController extends Controller
{
    public const REASONS = ['safety', 'harassment', 'fraud', 'no_show', 'off_platform_payment', 'fake_profile', 'inappropriate_content', 'other'];

    public function store(Request $request, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate([
            'reason_code' => ['required', Rule::in(self::REASONS)],
            'description' => ['required', 'string', 'min:10', 'max:3000'],
            'booking_id' => ['nullable', 'uuid'],
            'provider_id' => ['nullable', 'uuid'],
        ]);
        $user = $request->user();

        $booking = null;
        if (! empty($data['booking_id'])) {
            $booking = Booking::with('provider')->find($data['booking_id']);
            abort_unless($booking && $booking->isParty($user), 404);
        }

        $reportedUserId = null;
        if (! empty($data['provider_id'])) {
            $reportedUserId = ProviderProfile::findOrFail($data['provider_id'])->user_id;
        } elseif ($booking) {
            // Reporting from a booking implicitly concerns the other party.
            $reportedUserId = $booking->isCustomer($user) ? $booking->provider->user_id : $booking->customer_id;
        }

        $report = Report::forceCreate([
            'reporter_id' => $user->id,
            'reported_user_id' => $reportedUserId === $user->id ? null : $reportedUserId,
            'booking_id' => $booking?->id,
            'reason_code' => $data['reason_code'],
            'description' => $data['description'],
            'status' => CaseStatus::Open,
        ]);

        $audit->record('report.created', $report, ['reason_code' => $data['reason_code']], $user);

        return response()->json([
            'id' => $report->id,
            'status' => $report->status->value,
            'message' => 'Thank you. Skillsman support will review this report.',
        ], 201);
    }
}
