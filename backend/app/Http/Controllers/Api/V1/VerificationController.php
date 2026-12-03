<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Verification\ManageVerification;
use App\Enums\SubmissionStatus;
use App\Enums\VerificationLevel;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\VerificationSubmissionResource;
use App\Models\VerificationDocument;
use App\Models\VerificationSubmission;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;

/** Provider side of verification: create a submission, upload private evidence, submit. */
class VerificationController extends Controller
{
    public const DOCUMENT_TYPES = ['government_id', 'trade_certificate', 'licence', 'work_photo', 'reference_letter', 'other'];

    public function __construct(private readonly AuditLogger $audit) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $profile = $this->profile($request);

        return VerificationSubmissionResource::collection(
            $profile->verificationSubmissions()->with('documents')->latest()->get()
        );
    }

    public function store(Request $request): JsonResponse
    {
        $profile = $this->profile($request);
        $data = $request->validate(['requested_level' => ['required', Rule::enum(VerificationLevel::class)]]);

        $submission = DB::transaction(function () use ($profile, $data, $request) {
            $open = $profile->verificationSubmissions()
                ->whereIn('status', [SubmissionStatus::Draft->value, SubmissionStatus::CorrectionsRequested->value, SubmissionStatus::Submitted->value, SubmissionStatus::InReview->value])
                ->lockForUpdate()
                ->exists();

            if ($open) {
                throw ApiException::conflict('submission_open', 'You already have a verification submission in progress.');
            }

            return VerificationSubmission::forceCreate([
                'provider_id' => $profile->id,
                'submitted_by' => $request->user()->id,
                'status' => SubmissionStatus::Draft,
                'requested_level' => $data['requested_level'],
            ]);
        });

        return (new VerificationSubmissionResource($submission->load('documents')))->response()->setStatusCode(201);
    }

    public function upload(Request $request, VerificationSubmission $submission): JsonResponse
    {
        $this->authorize('manage', $submission);

        $data = $request->validate([
            'document_type' => ['required', Rule::in(self::DOCUMENT_TYPES)],
            // Type is checked from file content, not the client-supplied name or MIME header.
            'file' => ['required', File::types(['pdf', 'jpg', 'jpeg', 'png'])->max((int) config('skillsman.uploads.max_kb'))],
        ]);

        if (! $submission->status->isEditableByProvider()) {
            throw ApiException::conflict('submission_locked', 'This submission has already been sent for review.');
        }
        if ($submission->documents()->count() >= 10) {
            throw ApiException::unprocessable('too_many_documents', 'You can upload up to 10 documents per submission.');
        }

        $file = $data['file'];
        $mime = $file->getMimeType();
        if (! in_array($mime, config('skillsman.uploads.verification_mimes'), true)) {
            throw ApiException::unprocessable('unsupported_file', 'Upload a PDF, JPG or PNG file.');
        }

        // Random object key: never derived from the user's file name.
        $key = 'verification/'.$submission->id.'/'.Str::uuid().'.'.$file->guessExtension();
        Storage::disk(config('skillsman.uploads.disk'))->putFileAs(dirname($key), $file, basename($key));

        $document = VerificationDocument::forceCreate([
            'submission_id' => $submission->id,
            'document_type' => $data['document_type'],
            'object_key' => $key,
            'original_filename' => Str::limit(basename((string) $file->getClientOriginalName()), 200, ''),
            'mime_type' => $mime,
            'size_bytes' => $file->getSize(),
            'uploaded_at' => now(),
        ]);

        $this->audit->record('verification.document_uploaded', $submission, ['document_id' => $document->id, 'type' => $data['document_type']]);

        return (new VerificationSubmissionResource($submission->load('documents')))->response()->setStatusCode(201);
    }

    public function destroyDocument(Request $request, VerificationSubmission $submission, VerificationDocument $document): Response
    {
        $this->authorize('manage', $submission);
        abort_unless($document->submission_id === $submission->id && $document->deleted_at === null, 404);

        if (! $submission->status->isEditableByProvider()) {
            throw ApiException::conflict('submission_locked', 'This submission has already been sent for review.');
        }

        Storage::disk(config('skillsman.uploads.disk'))->delete($document->object_key);
        $document->forceFill(['deleted_at' => now()])->save();
        $this->audit->record('verification.document_deleted', $submission, ['document_id' => $document->id]);

        return response()->noContent();
    }

    public function submit(Request $request, VerificationSubmission $submission, ManageVerification $verification): VerificationSubmissionResource
    {
        $this->authorize('manage', $submission);

        return new VerificationSubmissionResource($verification->submit($submission, $request->user())->load('documents'));
    }

    private function profile(Request $request)
    {
        return $request->user()->providerProfile ?? throw ApiException::forbidden('not_a_provider', 'Apply as a provider first.');
    }
}
