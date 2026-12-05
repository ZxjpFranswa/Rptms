<?php

namespace App\Http\Controllers\Api;

use App\Enums\ApplicationStatus;
use App\Enums\PropertyRecordStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreApplicationRequest;
use App\Http\Requests\UpdateApplicationRequest;
use App\Http\Resources\ApplicationResource;
use App\Http\Resources\AuditLogResource;
use App\Models\Application;
use App\Models\AuditLog;
use App\Models\Property;
use App\Rules\ValidPinFormat;
use App\Services\ApplicationService;
use App\Services\ApplicationWorkflowService;
use App\Services\DuplicatePropertyDetectionService;
use App\Services\IntakeAutomationService;
use App\Services\NoticeDocumentService;
use App\Services\PinSuggestionService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ApplicationController extends Controller
{
    public function __construct(
        private readonly ApplicationService $applications,
        private readonly ApplicationWorkflowService $workflow,
        private readonly DuplicatePropertyDetectionService $duplicates,
        private readonly IntakeAutomationService $intakeAutomation,
        private readonly PinSuggestionService $pinSuggestions,
        private readonly NoticeDocumentService $notices,
    ) {}

    public function reviews(Request $request): JsonResponse
    {
        $request->merge(['review' => '1']);

        return $this->index($request);
    }

    public function summary(): JsonResponse
    {
        $nowManila = Carbon::now('Asia/Manila');
        $appTz = (string) config('app.timezone', 'Asia/Manila');
        $todayStart = $nowManila->copy()->startOfDay()->timezone($appTz);
        $todayEnd = $nowManila->copy()->endOfDay()->timezone($appTz);

        $counts = Application::query()
            ->visibleToStaff()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $activatedToday = Application::query()
            ->where('status', ApplicationStatus::Active->value)
            ->where(function ($q) use ($todayStart, $todayEnd) {
                $q->whereBetween('approved_at', [$todayStart, $todayEnd])
                    ->orWhere(function ($q2) use ($todayStart, $todayEnd) {
                        $q2->whereNull('approved_at')->whereBetween('updated_at', [$todayStart, $todayEnd]);
                    });
            })
            ->count();

        $returnedToday = Application::query()
            ->where('status', ApplicationStatus::Returned->value)
            ->where(function ($q) use ($todayStart, $todayEnd) {
                $q->whereBetween('reviewed_at', [$todayStart, $todayEnd])
                    ->orWhere(function ($q2) use ($todayStart, $todayEnd) {
                        $q2->whereNull('reviewed_at')->whereBetween('updated_at', [$todayStart, $todayEnd]);
                    });
            })
            ->count();

        $rejectedToday = Application::query()
            ->where('status', ApplicationStatus::Rejected->value)
            ->where(function ($q) use ($todayStart, $todayEnd) {
                $q->whereBetween('rejected_at', [$todayStart, $todayEnd])
                    ->orWhere(function ($q2) use ($todayStart, $todayEnd) {
                        $q2->whereNull('rejected_at')->whereBetween('updated_at', [$todayStart, $todayEnd]);
                    });
            })
            ->count();

        $submittedToday = Application::query()
            ->whereBetween('submitted_at', [$todayStart, $todayEnd])
            ->count();

        $activeProperties = Property::query()
            ->where('record_status', PropertyRecordStatus::Active->value)
            ->count();

        $byBarangay = Application::query()
            ->visibleToStaff()
            ->where('barangay', '!=', '')
            ->selectRaw('barangay, COUNT(*) as total')
            ->groupBy('barangay')
            ->orderByDesc('total')
            ->limit(10)
            ->get()
            ->map(fn ($row) => ['barangay' => $row->barangay, 'count' => (int) $row->total])
            ->values();

        $pendingIntakeApps = Application::query()
            ->where('status', ApplicationStatus::PendingIntake->value)
            ->with(['taxpayer', 'propertyDetail', 'location', 'technicalData', 'currentDocuments', 'assessment.items'])
            ->get();

        $readyForFastTrack = 0;
        $intakeCutoff = now()->subDays(3);
        $overduePendingIntake = 0;
        foreach ($pendingIntakeApps as $pendingApp) {
            if ($this->intakeAutomation->screen($pendingApp)['verdict'] === 'ready') {
                $readyForFastTrack++;
            }
            $submittedAt = $pendingApp->taxpayer_submitted_at ?? $pendingApp->updated_at;
            if ($submittedAt && $submittedAt->lessThanOrEqualTo($intakeCutoff)) {
                $overduePendingIntake++;
            }
        }

        $overdueReturned = Application::query()
            ->where('status', ApplicationStatus::Returned->value)
            ->where('updated_at', '<=', now()->subDays(5))
            ->count();

        return response()->json([
            'total' => (int) $counts->sum(),
            'draft' => (int) ($counts[ApplicationStatus::Draft->value] ?? 0),
            'pendingIntake' => (int) ($counts[ApplicationStatus::PendingIntake->value] ?? 0),
            'readyForFastTrack' => $readyForFastTrack,
            'overduePendingIntake' => $overduePendingIntake,
            'overdueReturned' => $overdueReturned,
            'underReview' => (int) ($counts[ApplicationStatus::UnderReview->value] ?? 0),
            'onHold' => (int) ($counts[ApplicationStatus::OnHold->value] ?? 0),
            'returned' => (int) ($counts[ApplicationStatus::Returned->value] ?? 0),
            'active' => (int) ($counts[ApplicationStatus::Active->value] ?? 0),
            'rejected' => (int) ($counts[ApplicationStatus::Rejected->value] ?? 0),
            'activeProperties' => $activeProperties,
            'activatedToday' => $activatedToday,
            'returnedToday' => $returnedToday,
            'rejectedToday' => $rejectedToday,
            'submittedToday' => $submittedToday,
            'byBarangay' => $byBarangay,
            'timezone' => 'Asia/Manila',
        ]);
    }

    public function checkDuplicates(Request $request): JsonResponse
    {
        $data = $request->validate([
            'excludeApplicationId' => ['nullable', 'uuid'],
            'pin' => ['nullable', 'string', 'max:60'],
            'arpNumber' => ['nullable', 'string', 'max:60'],
            'titleType' => ['nullable', 'string', 'max:60'],
            'titleNumber' => ['nullable', 'string', 'max:120'],
            'surveyNumber' => ['nullable', 'string', 'max:120'],
            'tdNumber' => ['nullable', 'string', 'max:80'],
            'barangay' => ['nullable', 'string', 'max:120'],
            'cadastralLotNo' => ['nullable', 'string', 'max:100'],
            'blockNo' => ['nullable', 'string', 'max:100'],
        ]);

        return response()->json(
            $this->duplicates->check($data, $data['excludeApplicationId'] ?? null),
        );
    }

    public function suggestPin(Request $request): JsonResponse
    {
        $data = $request->validate([
            'barangay' => ['required', 'string', 'max:120'],
            'section' => ['nullable', 'string', 'max:10'],
        ]);

        return response()->json(
            $this->pinSuggestions->suggestForBarangay(
                $data['barangay'],
                $data['section'] ?? '001',
            ),
        );
    }

    public function intakeScreening(Application $application): JsonResponse
    {
        $this->authorize('view', $application);

        return response()->json(
            $this->intakeAutomation->screen($application),
        );
    }

    public function fastTrack(Request $request, Application $application): JsonResponse
    {
        $this->authorize('update', $application);

        $data = $request->validate([
            'remarks' => ['nullable', 'string', 'max:2000'],
        ]);

        $application = $this->workflow->fastTrackToAssessor(
            $application,
            $request->user(),
            $data['remarks'] ?? null,
        );
        $application->load($this->applications->eagerRelations());

        return response()->json(new ApplicationResource($application));
    }

    public function notices(Application $application): JsonResponse
    {
        $this->authorize('view', $application);

        return response()->json($this->notices->listNotices($application));
    }

    public function streamNotice(Application $application, string $fileName): StreamedResponse|JsonResponse
    {
        $this->authorize('view', $application);

        $path = $this->notices->resolveNoticePath($application, $fileName);
        if (! $path) {
            return response()->json(['message' => 'Archived notice not found.'], 404);
        }

        return Storage::disk('local')->response(
            $path,
            basename($path),
            [
                'Content-Type' => 'text/html; charset=UTF-8',
                'X-Content-Type-Options' => 'nosniff',
            ],
        );
    }

    public function index(Request $request): JsonResponse
    {
        $query = Application::query()
            ->visibleToStaff()
            ->with($this->applications->eagerRelations());

        if ($status = $request->query('status')) {
            $statuses = array_filter(array_map('trim', explode(',', (string) $status)));
            if (count($statuses) === 1) {
                $query->where('status', $statuses[0]);
            } elseif (count($statuses) > 1) {
                $query->whereIn('status', $statuses);
            }
        } elseif ($request->query('review') === '1' || $request->routeIs('reviews.index')) {
            $query->whereIn('status', [
                ApplicationStatus::UnderReview->value,
                ApplicationStatus::OnHold->value,
            ]);
        }

        if ($barangay = trim((string) $request->query('barangay', ''))) {
            $query->where('barangay', $barangay);
        }

        if ($propertyType = trim((string) $request->query('property_type', ''))) {
            $query->where('property_type', $propertyType);
        }

        if ($search = trim((string) $request->query('search', ''))) {
            $like = "%{$search}%";
            $query->where(function ($q) use ($like) {
                $q->where('intake_ref', 'like', $like)
                    ->orWhere('taxpayer_name', 'like', $like)
                    ->orWhere('barangay', 'like', $like)
                    ->orWhere('property_type', 'like', $like)
                    ->orWhere('remarks', 'like', $like)
                    ->orWhere('declarant_name', 'like', $like)
                    ->orWhereHas('propertyDetail', function ($p) use ($like) {
                        $p->where('pin', 'like', $like)
                            ->orWhere('arp_number', 'like', $like)
                            ->orWhere('title_number', 'like', $like)
                            ->orWhere('survey_number', 'like', $like)
                            ->orWhere('cadastral_lot_no', 'like', $like);
                    })
                    ->orWhereHas('taxpayer', function ($t) use ($like) {
                        $t->where('tin', 'like', $like)
                            ->orWhere('corporate_name', 'like', $like)
                            ->orWhere('last_name', 'like', $like)
                            ->orWhere('first_name', 'like', $like);
                    });
            });
        }

        $sortMap = [
            'intakeRef' => 'intake_ref',
            'taxpayerName' => 'taxpayer_name',
            'propertyType' => 'property_type',
            'barangay' => 'barangay',
            'submissionDate' => 'submission_date',
            'status' => 'status',
            'verificationStatus' => 'verification_status',
            'updatedAt' => 'updated_at',
            'createdAt' => 'created_at',
        ];
        $sortBy = $sortMap[(string) $request->query('sort_by', '')] ?? 'updated_at';
        $sortDir = strtolower((string) $request->query('sort_dir', 'desc')) === 'asc' ? 'asc' : 'desc';

        $perPage = max(1, min(100, (int) $request->query('per_page', 15)));

        $items = $query->orderBy($sortBy, $sortDir)->paginate($perPage);

        return ApplicationResource::collection($items)->response();
    }

    public function show(Application $application): JsonResponse
    {
        $this->authorize('view', $application);

        $application->load($this->applications->eagerRelations());

        return response()->json(new ApplicationResource($application));
    }

    public function auditLogs(Request $request, Application $application): JsonResponse
    {
        $this->authorize('view', $application);

        $perPage = max(1, min(100, (int) $request->query('per_page', 50)));

        $logs = AuditLog::query()
            ->where(function ($q) use ($application) {
                $q->where(function ($sub) use ($application) {
                    $sub->where('entity_type', 'Application')
                        ->where('entity_id', $application->id);
                })->orWhere('entity_ref', $application->intake_ref);

                if ($application->property_id) {
                    $q->orWhere(function ($sub) use ($application) {
                        $sub->where('entity_type', 'Property')
                            ->where('entity_id', $application->property_id);
                    });
                }
            })
            ->orderByDesc('created_at')
            ->paginate($perPage);

        return AuditLogResource::collection($logs)->response();
    }

    public function store(StoreApplicationRequest $request): JsonResponse
    {
        $payload = $request->validated();
        $asDraft = (bool) ($payload['asDraft'] ?? false);

        $application = $this->applications->create($payload, $request->user(), $asDraft);

        return response()->json(new ApplicationResource($application), 201);
    }

    public function update(UpdateApplicationRequest $request, Application $application): JsonResponse
    {
        $this->authorize('update', $application);

        $application = $this->applications->update($application, $request->validated(), $request->user());

        return response()->json(new ApplicationResource($application));
    }

    public function destroy(Request $request, Application $application): JsonResponse
    {
        $this->authorize('delete', $application);

        $this->applications->deleteDraft($application, $request->user());

        return response()->json(['message' => 'Draft registration discarded successfully.']);
    }

    public function submit(Request $request, Application $application): JsonResponse
    {
        $this->authorize('update', $application);

        $application = $this->workflow->submitDraft($application, $request->user());
        $application->load($this->applications->eagerRelations());

        return response()->json(new ApplicationResource($application));
    }

    public function resubmit(Request $request, Application $application): JsonResponse
    {
        $this->authorize('update', $application);

        $data = $request->validate([
            'correctionNotes' => ['required', 'string', 'min:3', 'max:2000'],
        ]);

        $application = $this->workflow->resubmit($application, $request->user(), $data['correctionNotes']);
        $application->load($this->applications->eagerRelations());

        return response()->json(new ApplicationResource($application));
    }

    public function returnToTaxpayer(Request $request, Application $application): JsonResponse
    {
        $this->authorize('update', $application);

        $data = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:2000'],
        ]);

        $application = $this->workflow->returnToTaxpayer($application, $request->user(), trim($data['reason']));
        $application->load($this->applications->eagerRelations());

        return response()->json(new ApplicationResource($application));
    }

    public function hold(Request $request, Application $application): JsonResponse
    {
        $this->authorize('review', Application::class);

        $data = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:2000'],
        ]);

        $application = $this->workflow->hold($application, $request->user(), trim($data['reason']));
        $application->load($this->applications->eagerRelations());

        return response()->json(new ApplicationResource($application));
    }

    public function resumeReview(Request $request, Application $application): JsonResponse
    {
        $this->authorize('review', Application::class);

        $data = $request->validate([
            'remarks' => ['nullable', 'string', 'max:2000'],
        ]);

        $application = $this->workflow->resumeReview($application, $request->user(), $data['remarks'] ?? null);
        $application->load($this->applications->eagerRelations());

        return response()->json(new ApplicationResource($application));
    }

    public function approve(Request $request, Application $application): JsonResponse
    {
        $this->authorize('review', Application::class);

        $data = $request->validate([
            'remarks' => ['nullable', 'string', 'max:2000'],
            'pin' => ['nullable', 'string', 'max:60', new ValidPinFormat()],
            'arpNumber' => ['nullable', 'string', 'max:60'],
            'mappingReference' => ['nullable', 'string', 'max:120'],
            'ocularInspectionDate' => ['nullable', 'date', 'before_or_equal:today'],
            'technicalVerificationNotes' => ['nullable', 'string', 'max:2000'],
            'boundariesVerified' => ['sometimes', 'boolean'],
        ]);

        $techFields = array_intersect_key($data, array_flip([
            'mappingReference',
            'ocularInspectionDate',
            'technicalVerificationNotes',
            'boundariesVerified',
        ]));

        $application = $this->workflow->approve(
            $application,
            $request->user(),
            trim((string) ($data['remarks'] ?? '')) ?: 'Application approved and Property Master Record established',
            $data['pin'] ?? null,
            $data['arpNumber'] ?? null,
            $techFields,
        );
        $application->load($this->applications->eagerRelations());

        return response()->json(new ApplicationResource($application));
    }

    public function returnApplication(Request $request, Application $application): JsonResponse
    {
        $this->authorize('review', Application::class);

        $data = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:2000'],
        ]);

        $application = $this->workflow->return($application, $request->user(), trim($data['reason']));
        $application->load($this->applications->eagerRelations());

        return response()->json(new ApplicationResource($application));
    }

    public function reject(Request $request, Application $application): JsonResponse
    {
        $this->authorize('review', Application::class);

        $data = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:2000'],
        ]);

        $application = $this->workflow->reject($application, $request->user(), trim($data['reason']));
        $application->load($this->applications->eagerRelations());

        return response()->json(new ApplicationResource($application));
    }
}
