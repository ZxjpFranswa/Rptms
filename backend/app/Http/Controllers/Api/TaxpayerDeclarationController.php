<?php

namespace App\Http\Controllers\Api;

use App\Enums\ApplicationStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\TaxpayerDeclarationRequest;
use App\Http\Resources\TaxpayerDeclarationResource;
use App\Models\Application;
use App\Models\ApplicationDocument;
use App\Models\Taxpayer;
use App\Services\ApplicationService;
use App\Services\ApplicationWorkflowService;
use App\Services\AuditService;
use App\Services\DocumentStorageService;
use App\Services\StoragePathResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class TaxpayerDeclarationController extends Controller
{
    public function __construct(
        private readonly ApplicationService $applications,
        private readonly ApplicationWorkflowService $workflow,
        private readonly DocumentStorageService $storage,
        private readonly AuditService $audit,
        private readonly StoragePathResolver $paths,
    ) {}

    private function resolveTaxpayerOrFail(Request $request): Taxpayer
    {
        $user = $request->user();
        abort_if(! $user || ! $user->taxpayer_id, 403, 'Verified taxpayer profile is required.');

        $taxpayer = Taxpayer::find($user->taxpayer_id);
        abort_if(! $taxpayer, 403, 'Linked taxpayer profile was not found.');

        return $taxpayer;
    }

    public function index(Request $request): JsonResponse
    {
        $taxpayer = $this->resolveTaxpayerOrFail($request);

        $baseQuery = Application::query()->where('taxpayer_id', $taxpayer->id);

        $counts = (clone $baseQuery)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $draftCount = (int) ($counts[ApplicationStatus::Draft->value] ?? 0);
        $pendingAssessorReviewCount = (int) ($counts[ApplicationStatus::PendingAssessorReview->value] ?? 0);
        $pendingIntakeCount = (int) ($counts[ApplicationStatus::PendingIntake->value] ?? 0);
        $underReviewCount = (int) ($counts[ApplicationStatus::UnderReview->value] ?? 0);
        $onHoldCount = (int) ($counts[ApplicationStatus::OnHold->value] ?? 0);
        $activeCount = (int) ($counts[ApplicationStatus::Active->value] ?? 0);
        $rejectedCount = (int) ($counts[ApplicationStatus::Rejected->value] ?? 0);

        $returnedForTaxpayerCount = (clone $baseQuery)
            ->where('status', ApplicationStatus::Returned->value)
            ->where(function ($q) {
                $q->whereNull('return_target')->orWhere('return_target', '!=', 'clerk');
            })
            ->count();

        $returnedForClerkCount = (clone $baseQuery)
            ->where('status', ApplicationStatus::Returned->value)
            ->where('return_target', 'clerk')
            ->count();

        $query = (clone $baseQuery)->with($this->applications->eagerRelations());

        if ($bucket = trim((string) $request->query('bucket', ''))) {
            if ($bucket === 'action') {
                $query->where(function ($q) {
                    $q->where('status', ApplicationStatus::Draft->value)
                        ->orWhere(function ($ret) {
                            $ret->where('status', ApplicationStatus::Returned->value)
                                ->where(function ($rt) {
                                    $rt->whereNull('return_target')
                                        ->orWhere('return_target', '!=', 'clerk');
                                });
                        });
                });
            } elseif ($bucket === 'review') {
                $query->where(function ($q) {
                    $q->whereIn('status', [
                        ApplicationStatus::PendingAssessorReview->value,
                        ApplicationStatus::PendingIntake->value,
                        ApplicationStatus::UnderReview->value,
                        ApplicationStatus::OnHold->value,
                    ])->orWhere(function ($ret) {
                        $ret->where('status', ApplicationStatus::Returned->value)
                            ->where('return_target', 'clerk');
                    });
                });
            } elseif ($bucket === 'completed') {
                $query->whereIn('status', [
                    ApplicationStatus::Active->value,
                    ApplicationStatus::Rejected->value,
                ]);
            }
        } elseif ($status = trim((string) $request->query('status', ''))) {
            $statuses = array_filter(array_map('trim', explode(',', $status)));
            if (count($statuses) === 1) {
                $query->where('status', $statuses[0]);
            } elseif (count($statuses) > 1) {
                $query->whereIn('status', $statuses);
            }
        }

        if ($search = trim((string) $request->query('search', ''))) {
            $like = "%{$search}%";
            $query->where(function ($q) use ($like) {
                $q->where('intake_ref', 'like', $like)
                    ->orWhere('barangay', 'like', $like)
                    ->orWhere('property_type', 'like', $like)
                    ->orWhereHas('propertyDetail', function ($p) use ($like) {
                        $p->where('title_number', 'like', $like)
                            ->orWhere('survey_number', 'like', $like)
                            ->orWhere('cadastral_lot_no', 'like', $like);
                    });
            });
        }

        $perPage = max(1, min(50, (int) $request->query('per_page', 15)));
        $paginated = $query->orderByDesc('updated_at')->paginate($perPage);

        return response()->json([
            'data' => TaxpayerDeclarationResource::collection($paginated->items()),
            'meta' => [
                'current_page' => $paginated->currentPage(),
                'last_page' => $paginated->lastPage(),
                'per_page' => $paginated->perPage(),
                'total' => $paginated->total(),
            ],
            'summary' => [
                'total' => (int) $counts->sum(),
                'actionRequired' => $draftCount + $returnedForTaxpayerCount,
                'awaitingReview' => $pendingAssessorReviewCount + $pendingIntakeCount + $underReviewCount + $onHoldCount + $returnedForClerkCount,
                'completed' => $activeCount + $rejectedCount,
                'draft' => $draftCount,
                'returned' => $returnedForTaxpayerCount,
                'pendingAssessorReview' => $pendingAssessorReviewCount,
                'pendingIntake' => $pendingIntakeCount,
                'underReview' => $underReviewCount,
                'onHold' => $onHoldCount,
                'active' => $activeCount,
                'rejected' => $rejectedCount,
            ],
            'taxpayer' => [
                'id' => $taxpayer->id,
                'ownerType' => $taxpayer->owner_type ?? 'Individual',
                'corporateName' => $taxpayer->corporate_name,
                'lastName' => $taxpayer->last_name,
                'firstName' => $taxpayer->first_name,
                'middleName' => $taxpayer->middle_name,
                'suffix' => $taxpayer->suffix,
                'displayName' => $taxpayer->display_name,
                'tin' => $taxpayer->tin,
                'address' => $taxpayer->address,
                'contact' => $taxpayer->contact,
                'email' => $taxpayer->email,
            ],
        ]);
    }

    public function store(TaxpayerDeclarationRequest $request): JsonResponse
    {
        $taxpayer = $this->resolveTaxpayerOrFail($request);
        $payload = $request->sanitizedForTaxpayer($taxpayer);

        $application = $this->applications->createForTaxpayer($payload, $request->user(), $taxpayer);

        return response()->json(new TaxpayerDeclarationResource($application), 201);
    }

    public function show(Request $request, Application $application): JsonResponse
    {
        $this->authorize('view', $application);

        $application->load($this->applications->eagerRelations());

        return response()->json(new TaxpayerDeclarationResource($application));
    }

    public function update(TaxpayerDeclarationRequest $request, Application $application): JsonResponse
    {
        $this->authorize('updateAsTaxpayer', $application);

        $taxpayer = $this->resolveTaxpayerOrFail($request);
        $payload = $request->sanitizedForTaxpayer($taxpayer);

        $updated = $this->applications->update($application, $payload, $request->user());

        return response()->json(new TaxpayerDeclarationResource($updated));
    }

    public function destroy(Request $request, Application $application): JsonResponse
    {
        $this->authorize('deleteAsTaxpayer', $application);

        $this->applications->deleteDraft($application, $request->user());

        return response()->json(['message' => 'Draft declaration discarded successfully.']);
    }

    public function uploadDocument(Request $request, Application $application): JsonResponse
    {
        $this->authorize('updateAsTaxpayer', $application);

        $data = $request->validate([
            'type' => ['required', 'string', 'max:100'],
            'file' => ['required', 'file'],
            'documentRefNo' => ['nullable', 'string', 'max:120'],
            'issuedDate' => ['nullable', 'date', 'before_or_equal:today'],
            'isCertifiedTrueCopy' => ['nullable', 'boolean'],
        ]);

        $document = $this->storage->store(
            $application,
            $data['type'],
            $data['file'],
            $request->user(),
            [
                'documentRefNo' => $data['documentRefNo'] ?? null,
                'issuedDate' => $data['issuedDate'] ?? null,
                'isCertifiedTrueCopy' => $data['isCertifiedTrueCopy'] ?? false,
            ],
        );

        $this->audit->log(
            $request->user(),
            'Taxpayer Uploaded Document',
            $application->intake_ref,
            "{$data['type']} (v{$document->version}: {$document->file_name})",
            entityType: 'Application',
            entityId: $application->id,
            entityRef: $application->intake_ref,
            newValues: [
                'document_type' => $data['type'],
                'file_name' => $document->file_name,
                'original_file_name' => $document->original_file_name,
                'storage_folder' => StoragePathResolver::extractStorageFolder($document->storage_path),
                'version' => $document->version,
                'submission_channel' => 'taxpayer_portal',
            ],
        );

        return response()->json(
            TaxpayerDeclarationResource::formatDocument($document->load(['uploader', 'verifier'])),
            201,
        );
    }

    public function updateDocumentMeta(Request $request, Application $application, string $type): JsonResponse
    {
        $this->authorize('updateAsTaxpayer', $application);

        $data = $request->validate([
            'documentRefNo' => ['nullable', 'string', 'max:120'],
            'issuedDate' => ['nullable', 'date', 'before_or_equal:today'],
            'isCertifiedTrueCopy' => ['sometimes', 'boolean'],
        ]);

        $document = $this->storage->updateMeta($application, $type, $data);

        $this->audit->log(
            $request->user(),
            'Taxpayer Updated Document Metadata',
            "{$application->intake_ref}: {$type}",
            implode(' | ', array_filter([
                $document->document_ref_no ? "Ref: {$document->document_ref_no}" : null,
                $document->issued_date ? "Issued: {$document->issued_date->format('Y-m-d')}" : null,
                $document->is_certified_true_copy ? 'Certified True Copy' : null,
            ])) ?: 'Cleared metadata',
            entityType: 'Application',
            entityId: $application->id,
            entityRef: $application->intake_ref,
        );

        return response()->json(
            TaxpayerDeclarationResource::formatDocument($document->load(['uploader', 'verifier'])),
        );
    }

    public function streamDocument(Request $request, Application $application, string $type): Response
    {
        $this->authorize('view', $application);

        $document = ApplicationDocument::query()
            ->where('application_id', $application->id)
            ->where('type', $type)
            ->where('is_current', true)
            ->firstOrFail();

        if (! $document->storage_path || ! $this->paths->documentsDisk()->exists($document->storage_path)) {
            return response()->json(['message' => 'File not found.'], 404);
        }

        return $this->paths->streamFileResponse(
            $document->storage_path,
            $document->file_name,
            $document->mime_type ?? 'application/octet-stream',
            'document',
        );
    }

    public function removeDocument(Request $request, Application $application, string $type): JsonResponse
    {
        $this->authorize('updateAsTaxpayer', $application);

        $document = $this->storage->remove($application, $type);

        $this->audit->log(
            $request->user(),
            'Taxpayer Removed Document',
            "{$application->intake_ref}: {$type}",
            'Pending',
            entityType: 'Application',
            entityId: $application->id,
            entityRef: $application->intake_ref,
        );

        return response()->json(
            TaxpayerDeclarationResource::formatDocument($document->load(['uploader', 'verifier'])),
        );
    }

    public function submit(Request $request, Application $application): JsonResponse
    {
        $this->authorize('updateAsTaxpayer', $application);

        $data = $request->validate([
            'attested' => ['required', 'accepted'],
        ], [
            'attested.accepted' => 'Please confirm that all submitted information and documents are true and accurate.',
        ]);

        $submitted = $this->workflow->submitByTaxpayer($application, $request->user(), (bool) $data['attested']);
        $submitted->load($this->applications->eagerRelations());

        return response()->json(new TaxpayerDeclarationResource($submitted));
    }

    public function resubmit(Request $request, Application $application): JsonResponse
    {
        $this->authorize('updateAsTaxpayer', $application);

        $data = $request->validate([
            'correctionNotes' => ['required', 'string', 'min:3', 'max:2000'],
            'attested' => ['required', 'accepted'],
        ], [
            'attested.accepted' => 'Please confirm that all updated information and replacement documents are accurate.',
        ]);

        $resubmitted = $this->workflow->resubmitByTaxpayer(
            $application,
            $request->user(),
            trim($data['correctionNotes']),
            (bool) $data['attested'],
        );
        $resubmitted->load($this->applications->eagerRelations());

        return response()->json(new TaxpayerDeclarationResource($resubmitted));
    }
}
