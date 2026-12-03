<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Actions\Verification\ManageVerification;
use App\Enums\Role;
use App\Enums\SubmissionStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\VerificationDecisionRequest;
use App\Http\Resources\Api\V1\StaffVerificationSubmissionResource;
use App\Models\VerificationDocument;
use App\Models\VerificationSubmission;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Verifier queue. Every view of evidence is audited. */
class VerificationReviewController extends Controller
{
    public function __construct(
        private readonly ManageVerification $verification,
        private readonly AuditLogger $audit,
    ) {}

    /** Unassigned submitted cases plus the verifier's own open cases. Admins see the full queue. */
    public function index(Request $request): AnonymousResourceCollection
    {
        $user = $request->user();

        $queue = VerificationSubmission::query()
            ->whereIn('status', [SubmissionStatus::Submitted->value, SubmissionStatus::InReview->value])
            ->when(! $user->hasRole(Role::Admin), fn ($q) => $q->where(fn ($w) => $w
                ->whereNull('assigned_to')
                ->orWhere('assigned_to', $user->id)))
            ->whereHas('provider', fn ($q) => $q->where('user_id', '!=', $user->id))
            ->with('provider')
            ->orderBy('submitted_at')
            ->paginate($this->perPage($request));

        return StaffVerificationSubmissionResource::collection($queue);
    }

    public function show(Request $request, VerificationSubmission $submission): StaffVerificationSubmissionResource
    {
        $this->authorize('review', $submission);
        $this->auditAccess($request, $submission, 'verification.viewed');

        return (new StaffVerificationSubmissionResource($submission->load(['provider', 'documents'])));
    }

    public function assign(Request $request, VerificationSubmission $submission): StaffVerificationSubmissionResource
    {
        $this->authorize('review', $submission);

        return (new StaffVerificationSubmissionResource(
            $this->verification->assign($submission, $request->user())->load(['provider', 'documents'])
        ));
    }

    public function decide(VerificationDecisionRequest $request, VerificationSubmission $submission): StaffVerificationSubmissionResource
    {
        $this->authorize('review', $submission);

        return (new StaffVerificationSubmissionResource(
            $this->verification->decide($submission, $request->user(), $request->validated())->load(['provider', 'documents'])
        ));
    }

    /** Streams evidence through the API; there is no public or long-lived URL for documents. */
    public function document(Request $request, VerificationSubmission $submission, VerificationDocument $document): StreamedResponse
    {
        $this->authorize('review', $submission);
        abort_unless($document->submission_id === $submission->id && $document->deleted_at === null, 404);

        $this->auditAccess($request, $submission, 'verification.document_viewed', ['document_id' => $document->id]);

        return Storage::disk(config('skillsman.uploads.disk'))->download(
            $document->object_key,
            'evidence-'.$document->id.'.'.pathinfo($document->object_key, PATHINFO_EXTENSION),
            [
                'Content-Type' => $document->mime_type,
                'Cache-Control' => 'no-store, private',
                'X-Content-Type-Options' => 'nosniff',
            ],
        );
    }

    private function auditAccess(Request $request, VerificationSubmission $submission, string $action, array $meta = []): void
    {
        $user = $request->user();
        // Admin access outside the assignment is an emergency path and is flagged as such.
        if ($user->hasRole(Role::Admin) && $submission->assigned_to !== $user->id) {
            $meta['emergency_access'] = true;
        }

        $this->audit->record($action, $submission, $meta, $user);
    }
}
