<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\AuditLogResource;
use App\Models\AuditLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuditLogController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = AuditLog::query()->orderByDesc('created_at');

        if ($action = trim((string) $request->query('action', ''))) {
            $query->where('action', $action);
        }

        if ($user = trim((string) $request->query('user', ''))) {
            $query->where(function ($q) use ($user) {
                $q->where('user_name', 'like', "%{$user}%")
                    ->orWhere('user_role', 'like', "%{$user}%");
            });
        }

        if ($entityType = trim((string) $request->query('entity_type', ''))) {
            $query->where('entity_type', $entityType);
        }

        if ($entityRef = trim((string) $request->query('entity_ref', ''))) {
            $query->where(function ($q) use ($entityRef) {
                $q->where('entity_ref', 'like', "%{$entityRef}%")
                    ->orWhere('previous_value', 'like', "%{$entityRef}%")
                    ->orWhere('new_value', 'like', "%{$entityRef}%");
            });
        }

        if ($dateFrom = trim((string) $request->query('date_from', ''))) {
            $query->whereDate('created_at', '>=', $dateFrom);
        }

        if ($dateTo = trim((string) $request->query('date_to', ''))) {
            $query->whereDate('created_at', '<=', $dateTo);
        }

        $perPage = max(1, min(100, (int) $request->query('per_page', 25)));

        return AuditLogResource::collection(
            $query->paginate($perPage),
        )->response();
    }
}
