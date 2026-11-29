<?php

namespace App\Http\Controllers\Api;

use App\Constants\DocumentTypes;
use App\Http\Controllers\Controller;
use App\Http\Resources\TaxpayerResource;
use App\Models\Taxpayer;
use App\Rules\ValidPhilippineContact;
use App\Rules\ValidTinFormat;
use App\Services\AuditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class TaxpayerController extends Controller
{
    public function __construct(
        private readonly AuditService $audit,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $query = Taxpayer::query();

        if ($q = trim((string) $request->query('q', ''))) {
            $like = "%{$q}%";
            $query->where(function ($sub) use ($like) {
                $sub->where('tin', 'like', $like)
                    ->orWhere('last_name', 'like', $like)
                    ->orWhere('first_name', 'like', $like)
                    ->orWhere('corporate_name', 'like', $like)
                    ->orWhere('contact', 'like', $like)
                    ->orWhere('email', 'like', $like);
            });
        }

        if ($tin = trim((string) $request->query('tin', ''))) {
            $query->where('tin', $tin);
        }

        if ($request->query('lastName') && $request->query('firstName')) {
            $query->where('last_name', 'like', '%'.trim((string) $request->query('lastName')).'%')
                ->where('first_name', 'like', '%'.trim((string) $request->query('firstName')).'%');
        }

        $limit = max(1, min(50, (int) $request->query('limit', 15)));
        $results = $query->orderBy('last_name')->orderBy('first_name')->limit($limit)->get();

        return response()->json(TaxpayerResource::collection($results));
    }

    public function show(Taxpayer $taxpayer): JsonResponse
    {
        return response()->json(new TaxpayerResource($taxpayer));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'ownerType' => ['nullable', 'string', Rule::in(DocumentTypes::OWNER_TYPES)],
            'corporateName' => ['nullable', 'string', 'max:255'],
            'lastName' => ['required_if:ownerType,Individual', 'nullable', 'string', 'max:120'],
            'firstName' => ['required_if:ownerType,Individual', 'nullable', 'string', 'max:120'],
            'middleName' => ['nullable', 'string', 'max:120'],
            'suffix' => ['nullable', 'string', 'max:20'],
            'citizenship' => ['nullable', 'string', 'max:80'],
            'civilStatus' => ['nullable', 'string', 'max:40'],
            'tin' => ['nullable', 'string', 'max:30', new ValidTinFormat()],
            'address' => ['required', 'string', 'max:500'],
            'contact' => ['required', 'string', 'max:50', new ValidPhilippineContact()],
            'email' => ['nullable', 'email', 'max:255'],
        ]);

        $ownerType = $data['ownerType'] ?? 'Individual';
        if ($ownerType !== 'Individual' && trim((string) ($data['corporateName'] ?? '')) === '') {
            throw ValidationException::withMessages([
                'corporateName' => 'Organization / entity name is required for non-individual owners.',
            ]);
        }

        $tin = isset($data['tin']) && trim((string) $data['tin']) !== '' ? trim((string) $data['tin']) : null;
        if ($tin !== null) {
            $tinDigits = ValidTinFormat::normalizeDigits($tin);
            $conflict = Taxpayer::query()
                ->whereNotNull('tin')
                ->whereRaw("REPLACE(REPLACE(tin, '-', ''), ' ', '') = ?", [$tinDigits])
                ->first();
            if ($conflict) {
                throw ValidationException::withMessages([
                    'tin' => "TIN {$tin} already belongs to {$conflict->display_name}.",
                ]);
            }
        }

        $isIndividual = $ownerType === 'Individual';

        $taxpayer = Taxpayer::create([
            'owner_type' => $ownerType,
            'corporate_name' => $isIndividual ? null : trim((string) ($data['corporateName'] ?? '')),
            'last_name' => $isIndividual ? trim((string) ($data['lastName'] ?? '')) : '',
            'first_name' => $isIndividual ? trim((string) ($data['firstName'] ?? '')) : '',
            'middle_name' => $isIndividual ? ($data['middleName'] ?? null) : null,
            'suffix' => $isIndividual ? ($data['suffix'] ?? null) : null,
            'citizenship' => $isIndividual ? ($data['citizenship'] ?? null) : null,
            'civil_status' => $isIndividual ? ($data['civilStatus'] ?? null) : null,
            'tin' => $tin,
            'address' => $data['address'],
            'contact' => $data['contact'],
            'email' => isset($data['email']) && trim((string) $data['email']) !== '' ? trim((string) $data['email']) : null,
        ]);

        $this->audit->log(
            $request->user(),
            'Created Taxpayer Record',
            '-',
            $taxpayer->display_name,
            entityType: 'Taxpayer',
            entityId: $taxpayer->id,
            entityRef: $taxpayer->tin ?? $taxpayer->display_name,
        );

        return response()->json(new TaxpayerResource($taxpayer), 201);
    }
}
