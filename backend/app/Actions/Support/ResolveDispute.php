<?php

namespace App\Actions\Support;

use App\Actions\Bookings\TransitionBooking;
use App\Enums\BookingStatus;
use App\Enums\CaseStatus;
use App\Exceptions\ApiException;
use App\Models\Dispute;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;

/** Staff resolution of a booking dispute; moves the paused booking on via the state machine. */
class ResolveDispute
{
    public const OUTCOMES = [
        'resume' => BookingStatus::InProgress,
        'complete' => BookingStatus::Completed,
        'cancel' => BookingStatus::Cancelled,
        'close' => BookingStatus::Closed,
    ];

    public function __construct(
        private readonly TransitionBooking $transition,
        private readonly AuditLogger $audit,
    ) {}

    public function execute(Dispute $dispute, User $staff, string $outcome, string $resolutionCode, ?string $notes): Dispute
    {
        return DB::transaction(function () use ($dispute, $staff, $outcome, $resolutionCode, $notes) {
            $dispute = Dispute::whereKey($dispute->id)->lockForUpdate()->firstOrFail();

            if ($dispute->status->isClosed()) {
                throw ApiException::conflict('dispute_closed', 'This dispute has already been resolved.');
            }
            if ($dispute->assigned_to !== $staff->id) {
                throw ApiException::conflict('not_assigned', 'Take this case before resolving it.');
            }

            $this->transition->execute($dispute->booking, $staff, BookingStatus::ACTOR_STAFF, self::OUTCOMES[$outcome], [
                'note' => 'Dispute resolved: '.$resolutionCode,
            ]);

            $dispute->forceFill([
                'status' => CaseStatus::Resolved,
                'resolution_code' => $resolutionCode,
                'resolution_notes' => $notes,
                'resolved_at' => now(),
            ])->save();

            $this->audit->record('dispute.resolved', $dispute, ['outcome' => $outcome, 'resolution_code' => $resolutionCode], $staff);

            return $dispute;
        });
    }
}
