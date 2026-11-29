<?php

namespace App\Http\Controllers\Api;

use App\Constants\DocumentTypes;
use App\Http\Controllers\Controller;
use App\Http\Resources\TaxpayerAccountRequestResource;
use App\Http\Resources\UserResource;
use App\Services\StoragePathResolver;
use App\Services\TaxpayerVerificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TaxpayerRegistrationController extends Controller
{
    public function __construct(
        private readonly TaxpayerVerificationService $verifications,
    ) {}

    public function me(Request $request): JsonResponse
    {
        $user = $request->user();
        $accountRequest = $user->accountRequest()
            ->with($this->verifications->eagerRelations())
            ->first();

        $user->setRelation('accountRequest', $accountRequest);

        return response()->json([
            'user' => new UserResource($user),
            'request' => $accountRequest ? new TaxpayerAccountRequestResource($accountRequest) : null,
        ]);
    }

    public function resubmitId(Request $request): JsonResponse
    {
        $data = $request->validate([
            'idDocumentType' => ['nullable', 'string', 'max:80', Rule::in(TaxpayerVerificationService::VALID_ID_TYPES)],
            'idFile' => ['required', 'file', 'max:10240', 'mimetypes:'.implode(',', DocumentTypes::MIME_TYPES)],
        ]);

        $updated = $this->verifications->resubmitId(
            $request->user(),
            $data['idFile'],
            $data['idDocumentType'] ?? null,
        );

        return response()->json([
            'message' => 'Replacement Government ID uploaded. Your account is back in the verification queue.',
            'request' => new TaxpayerAccountRequestResource($updated),
        ]);
    }

    public function streamOwnIdDocument(Request $request): StreamedResponse|JsonResponse
    {
        $accountRequest = $request->user()->accountRequest()->first();

        if (! $accountRequest || ! $accountRequest->id_storage_path || ! Storage::disk('local')->exists($accountRequest->id_storage_path)) {
            return response()->json(['message' => 'Verification ID file not found.'], 404);
        }

        $safeName = StoragePathResolver::sanitizeDownloadName($accountRequest->id_file_name, 'government_id');

        return Storage::disk('local')->response(
            $accountRequest->id_storage_path,
            $safeName,
            [
                'Content-Type' => $accountRequest->id_mime_type ?: 'application/octet-stream',
                'X-Content-Type-Options' => 'nosniff',
            ],
        );
    }
}
