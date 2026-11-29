<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\PropertyResource;
use App\Models\Property;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PropertyController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Property::query()->with([
            'originApplication:id,intake_ref,status',
            'approver:id,full_name',
            'taxpayer',
            'latestAssessment.taxDeclaration',
        ]);

        if ($status = trim((string) $request->query('record_status', ''))) {
            $query->where('record_status', $status);
        }

        if ($barangay = trim((string) $request->query('barangay', ''))) {
            $query->where('barangay', $barangay);
        }

        if ($classification = trim((string) $request->query('classification', ''))) {
            $query->where('declared_classification', $classification);
        }

        if ($taxability = trim((string) $request->query('taxability_status', ''))) {
            $query->where('taxability_status', $taxability);
        }

        if ($claim = trim((string) $request->query('exemption_claim_status', ''))) {
            $query->where('exemption_claim_status', $claim);
        }

        if ($search = trim((string) $request->query('search', ''))) {
            $like = "%{$search}%";
            $query->where(function ($q) use ($like) {
                $q->where('pin', 'like', $like)
                    ->orWhere('arp_number', 'like', $like)
                    ->orWhere('declared_owner_name', 'like', $like)
                    ->orWhere('barangay', 'like', $like)
                    ->orWhere('title_number', 'like', $like)
                    ->orWhere('survey_number', 'like', $like)
                    ->orWhere('cadastral_lot_no', 'like', $like)
                    ->orWhereHas('originApplication', fn ($app) => $app->where('intake_ref', 'like', $like));
            });
        }

        $sortMap = [
            'pin' => 'pin',
            'declaredOwnerName' => 'declared_owner_name',
            'barangay' => 'barangay',
            'declaredClassification' => 'declared_classification',
            'totalArea' => 'total_area',
            'recordStatus' => 'record_status',
            'activatedAt' => 'activated_at',
            'createdAt' => 'created_at',
        ];
        $sortBy = $sortMap[(string) $request->query('sort_by', '')] ?? 'activated_at';
        $sortDir = strtolower((string) $request->query('sort_dir', 'desc')) === 'asc' ? 'asc' : 'desc';
        $perPage = max(1, min(100, (int) $request->query('per_page', 15)));

        $page = $query->orderBy($sortBy, $sortDir)->paginate($perPage);

        return PropertyResource::collection($page)->response();
    }

    public function show(Property $property): JsonResponse
    {
        $property->load([
            'originApplication',
            'approver:id,full_name',
            'taxpayer',
            'latestAssessment.taxDeclaration',
        ]);

        return response()->json(new PropertyResource($property));
    }
}
