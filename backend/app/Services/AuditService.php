<?php

namespace App\Services;

use App\Enums\AuditLogStatus;
use App\Models\AuditLog;
use App\Models\User;

class AuditService
{
    public function log(
        ?User $user,
        string $action,
        ?string $previousValue = null,
        ?string $newValue = null,
        AuditLogStatus $status = AuditLogStatus::Success,
        ?string $entityType = null,
        ?string $entityId = null,
        ?string $entityRef = null,
        ?array $oldValues = null,
        ?array $newValues = null,
    ): AuditLog {
        $role = $user?->role instanceof \BackedEnum ? $user->role->value : ($user?->role ?? null);

        return AuditLog::create([
            'user_id' => $user?->id,
            'user_name' => $user?->full_name ?? 'System',
            'user_role' => $role,
            'action' => $action,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'entity_ref' => $entityRef,
            'status' => $status,
            'previous_value' => $previousValue,
            'new_value' => $newValue,
            'old_values' => $oldValues,
            'new_values' => $newValues,
        ]);
    }
}
