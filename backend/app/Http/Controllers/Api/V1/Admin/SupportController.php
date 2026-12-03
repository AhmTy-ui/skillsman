<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Actions\Support\ResolveDispute;
use App\Enums\CaseStatus;
use App\Exceptions\ApiException;
use App\Http\Controllers\Api\V1\BookingController;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\BookingResource;
use App\Http\Resources\Api\V1\CaseResource;
use App\Models\Booking;
use App\Models\Dispute;
use App\Models\Report;
use App\Services\AuditLogger;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Support queue for reports and booking disputes. Staff act only on cases they have taken. */
class SupportController extends Controller
{
    public const RESOLUTION_CODES = ['resolved_with_parties', 'refund_arranged', 'warning_issued', 'account_suspended', 'no_action_needed', 'insufficient_evidence', 'duplicate', 'other'];

    public function __construct(private readonly AuditLogger $audit) {}

    public function disputes(Request $request): AnonymousResourceCollection
    {
        return CaseResource::collection($this->queue(Dispute::query(), $request));
    }

    public function reports(Request $request): AnonymousResourceCollection
    {
        return CaseResource::collection($this->queue(Report::query(), $request));
    }

    public function assignDispute(Request $request, Dispute $dispute): CaseResource
    {
        return new CaseResource($this->assign($dispute, $request));
    }

    public function assignReport(Request $request, Report $report): CaseResource
    {
        return new CaseResource($this->assign($report, $request));
    }

    public function resolveDispute(Request $request, Dispute $dispute, ResolveDispute $resolve): CaseResource
    {
        $data = $request->validate([
            'outcome' => ['required', Rule::in(array_keys(ResolveDispute::OUTCOMES))],
            'resolution_code' => ['required', Rule::in(self::RESOLUTION_CODES)],
            'notes' => ['nullable', 'string', 'max:3000'],
        ]);

        return new CaseResource($resolve->execute($dispute, $request->user(), $data['outcome'], $data['resolution_code'], $data['notes'] ?? null));
    }

    public function resolveReport(Request $request, Report $report): CaseResource
    {
        $data = $request->validate([
            'status' => ['required', Rule::in([CaseStatus::Resolved->value, CaseStatus::Dismissed->value])],
            'resolution_code' => ['required', Rule::in(self::RESOLUTION_CODES)],
            'notes' => ['nullable', 'string', 'max:3000'],
        ]);

        $report = DB::transaction(function () use ($report, $request, $data) {
            $report = Report::whereKey($report->id)->lockForUpdate()->firstOrFail();

            if ($report->status->isClosed()) {
                throw ApiException::conflict('case_closed', 'This report has already been closed.');
            }
            if ($report->assigned_to !== $request->user()->id) {
                throw ApiException::conflict('not_assigned', 'Take this case before resolving it.');
            }

            $report->forceFill([
                'status' => CaseStatus::from($data['status']),
                'resolution_code' => $data['resolution_code'],
                'resolution_notes' => $data['notes'] ?? null,
                'resolved_at' => now(),
            ])->save();

            $this->audit->record('report.resolved', $report, ['status' => $data['status'], 'resolution_code' => $data['resolution_code']]);

            return $report;
        });

        return new CaseResource($report);
    }

    /** Staff read of a booking for case handling; always audited. */
    public function booking(Request $request, Booking $booking): BookingResource
    {
        $this->authorize('viewAsStaff', $booking);
        $this->audit->record('booking.viewed_by_staff', $booking);

        return new BookingResource($booking->load(BookingController::DETAIL_RELATIONS));
    }

    private function queue($query, Request $request)
    {
        $status = $request->validate(['status' => ['nullable', Rule::in(['open', 'mine', 'closed'])]])['status'] ?? 'open';

        return $query
            ->when($status === 'open', fn ($q) => $q->whereIn('status', [CaseStatus::Open->value, CaseStatus::Assigned->value]))
            ->when($status === 'mine', fn ($q) => $q->where('assigned_to', $request->user()->id)->whereIn('status', [CaseStatus::Open->value, CaseStatus::Assigned->value]))
            ->when($status === 'closed', fn ($q) => $q->whereIn('status', [CaseStatus::Resolved->value, CaseStatus::Dismissed->value]))
            ->oldest()
            ->paginate($this->perPage($request));
    }

    private function assign(Model $case, Request $request): Model
    {
        $staff = $request->user();

        return DB::transaction(function () use ($case, $staff) {
            /** @var Dispute|Report $case */
            $case = $case::whereKey($case->getKey())->lockForUpdate()->firstOrFail();

            if ($case->status->isClosed()) {
                throw ApiException::conflict('case_closed', 'This case has already been closed.');
            }
            if ($case->assigned_to && $case->assigned_to !== $staff->id) {
                throw ApiException::conflict('already_assigned', 'This case is assigned to another staff member.');
            }

            // Staff never handle cases they are a party to.
            $booking = $case->booking_id ? Booking::with('provider')->find($case->booking_id) : null;
            if (($booking && $booking->isParty($staff)) || ($case instanceof Report && in_array($staff->id, [$case->reporter_id, $case->reported_user_id], true))) {
                throw ApiException::conflict('conflict_of_interest', 'You are involved in this case. Ask another staff member to take it.');
            }

            $case->forceFill(['assigned_to' => $staff->id, 'status' => CaseStatus::Assigned])->save();
            $this->audit->record(($case instanceof Dispute ? 'dispute' : 'report').'.assigned', $case, [], $staff);

            return $case;
        });
    }
}
