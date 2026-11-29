<?php

namespace App\Http\Controllers\Api;

use App\Constants\DocumentTypes;
use App\Enums\TaxpayerVerificationStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\TaxpayerAccountRequestResource;
use App\Models\TaxpayerAccountRequest;
use App\Services\StoragePathResolver;
use App\Services\TaxpayerMatchingService;
use App\Services\TaxpayerVerificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TaxpayerVerificationController extends Controller
{
    public function __construct(
        private readonly TaxpayerVerificationService $verifications,
        private readonly TaxpayerMatchingService $matcher,
    ) {}

    public function summary(): JsonResponse
    {
        $counts = TaxpayerAccountRequest::query()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        return response()->json([
            'total' => (int) $counts->sum(),
            'pending' => (int) ($counts[TaxpayerVerificationStatus::Pending->value] ?? 0),
            'needsInfo' => (int) ($counts[TaxpayerVerificationStatus::NeedsInfo->value] ?? 0),
            'approved' => (int) ($counts[TaxpayerVerificationStatus::Approved->value] ?? 0),
            'rejected' => (int) ($counts[TaxpayerVerificationStatus::Rejected->value] ?? 0),
            'suspended' => (int) ($counts[TaxpayerVerificationStatus::Suspended->value] ?? 0),
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $query = TaxpayerAccountRequest::query()->with($this->verifications->eagerRelations());

        if ($status = trim((string) $request->query('status', ''))) {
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
                $q->where('last_name', 'like', $like)
                    ->orWhere('first_name', 'like', $like)
                    ->orWhere('corporate_name', 'like', $like)
                    ->orWhere('tin', 'like', $like)
                    ->orWhere('contact', 'like', $like)
                    ->orWhere('claimed_reference', 'like', $like)
                    ->orWhereHas('user', function ($u) use ($like) {
                        $u->where('username', 'like', $like)
                            ->orWhere('email', 'like', $like)
                            ->orWhere('full_name', 'like', $like);
                    });
            });
        }

        $perPage = max(1, min(100, (int) $request->query('per_page', 15)));
        $items = $query->orderByDesc('created_at')->paginate($perPage);

        return TaxpayerAccountRequestResource::collection($items)->response();
    }

    public function show(TaxpayerAccountRequest $verification): JsonResponse
    {
        $verification->load($this->verifications->eagerRelations());

        return response()->json(new TaxpayerAccountRequestResource($verification));
    }

    public function matches(TaxpayerAccountRequest $verification): JsonResponse
    {
        return response()->json($this->matcher->evaluate($verification));
    }

    public function streamIdDocument(TaxpayerAccountRequest $verification): StreamedResponse|JsonResponse
    {
        if (! $verification->id_storage_path || ! Storage::disk('local')->exists($verification->id_storage_path)) {
            return response()->json(['message' => 'Verification ID file not found.'], 404);
        }

        $safeName = StoragePathResolver::sanitizeDownloadName($verification->id_file_name, 'government_id');

        return Storage::disk('local')->response(
            $verification->id_storage_path,
            $safeName,
            [
                'Content-Type' => $verification->id_mime_type ?: 'application/octet-stream',
                'X-Content-Type-Options' => 'nosniff',
            ],
        );
    }

    public function approve(Request $request, TaxpayerAccountRequest $verification): JsonResponse
    {
        $data = $request->validate([
            'mode' => ['required', 'in:link,create'],
            'taxpayerId' => ['required_if:mode,link', 'nullable', 'uuid', 'exists:taxpayers,id'],
            'remarks' => ['nullable', 'string', 'max:2000'],
            'ownerType' => ['nullable', 'string', Rule::in(DocumentTypes::OWNER_TYPES)],
            'corporateName' => ['nullable', 'string', 'max:255'],
            'lastName' => ['nullable', 'string', 'max:120'],
            'firstName' => ['nullable', 'string', 'max:120'],
            'middleName' => ['nullable', 'string', 'max:120'],
            'suffix' => ['nullable', 'string', 'max:20'],
            'tin' => ['nullable', 'string', 'max:30'],
            'contact' => ['nullable', 'string', 'max:50'],
            'address' => ['nullable', 'string', 'max:500'],
        ]);

        if ($data['mode'] === 'link') {
            $updated = $this->verifications->approveAndLink(
                $verification,
                $request->user(),
                $data['taxpayerId'],
                $data['remarks'] ?? null,
            );
        } else {
            $updated = $this->verifications->approveAndCreateTaxpayer(
                $verification,
                $request->user(),
                $data,
                $data['remarks'] ?? null,
            );
        }

        return response()->json(new TaxpayerAccountRequestResource($updated));
    }

    public function requestInfo(Request $request, TaxpayerAccountRequest $verification): JsonResponse
    {
        $data = $request->validate([
            'remarks' => ['required', 'string', 'min:5', 'max:2000'],
        ]);

        $updated = $this->verifications->requestMoreInfo(
            $verification,
            $request->user(),
            $data['remarks'],
        );

        return response()->json(new TaxpayerAccountRequestResource($updated));
    }

    public function reject(Request $request, TaxpayerAccountRequest $verification): JsonResponse
    {
        $data = $request->validate([
            'remarks' => ['required', 'string', 'min:5', 'max:2000'],
        ]);

        $updated = $this->verifications->reject(
            $verification,
            $request->user(),
            $data['remarks'],
        );

        return response()->json(new TaxpayerAccountRequestResource($updated));
    }

    public function suspend(Request $request, TaxpayerAccountRequest $verification): JsonResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:2000'],
        ]);

        $updated = $this->verifications->suspendLinkedAccount(
            $verification,
            $request->user(),
            $data['reason'],
        );

        return response()->json(new TaxpayerAccountRequestResource($updated));
    }
}
