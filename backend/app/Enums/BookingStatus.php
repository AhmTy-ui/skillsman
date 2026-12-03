<?php

namespace App\Enums;

/**
 * Booking lifecycle. Every allowed transition and the party permitted to perform it is
 * declared here; anything else is rejected with 409 Conflict by the transition action.
 */
enum BookingStatus: string
{
    case Accepted = 'accepted';
    case Scheduled = 'scheduled';
    case InProgress = 'in_progress';
    case CompletionPending = 'completion_pending';
    case Completed = 'completed';
    case Cancelled = 'cancelled';
    case Disputed = 'disputed';
    case Closed = 'closed';

    public const ACTOR_CUSTOMER = 'customer';
    public const ACTOR_PROVIDER = 'provider';
    public const ACTOR_STAFF = 'staff';

    /** @return array<string, list<string>> target status => actors permitted */
    public function allowedTransitions(): array
    {
        $c = self::ACTOR_CUSTOMER;
        $p = self::ACTOR_PROVIDER;
        $s = self::ACTOR_STAFF;

        return match ($this) {
            self::Accepted => [
                self::Scheduled->value => [$p],
                self::InProgress->value => [$p],
                self::Cancelled->value => [$c, $p],
                self::Disputed->value => [$c, $p],
            ],
            self::Scheduled => [
                self::InProgress->value => [$p],
                self::Cancelled->value => [$c, $p],
                self::Disputed->value => [$c, $p],
            ],
            self::InProgress => [
                self::CompletionPending->value => [$p],
                self::Disputed->value => [$c, $p],
            ],
            self::CompletionPending => [
                self::Completed->value => [$c],
                self::InProgress->value => [$c],
                self::Disputed->value => [$c, $p],
            ],
            // A dispute pauses the ordinary flow; only staff resolution can move it on.
            self::Disputed => [
                self::InProgress->value => [$s],
                self::Completed->value => [$s],
                self::Cancelled->value => [$s],
                self::Closed->value => [$s],
            ],
            self::Completed => [
                self::Closed->value => [$s],
                self::Disputed->value => [$c, $p],
            ],
            self::Cancelled, self::Closed => [],
        };
    }

    public function canTransitionTo(self $to, string $actor): bool
    {
        return in_array($actor, $this->allowedTransitions()[$to->value] ?? [], true);
    }

    /** Which party is expected to act next, for "next action" UI hints. */
    public function nextActor(): ?string
    {
        return match ($this) {
            self::Accepted, self::Scheduled, self::InProgress => self::ACTOR_PROVIDER,
            self::CompletionPending => self::ACTOR_CUSTOMER,
            self::Disputed => self::ACTOR_STAFF,
            default => null,
        };
    }

    public function isActive(): bool
    {
        return in_array($this, [self::Accepted, self::Scheduled, self::InProgress, self::CompletionPending], true);
    }

    public function isReviewable(): bool
    {
        return in_array($this, [self::Completed, self::Closed], true);
    }
}
