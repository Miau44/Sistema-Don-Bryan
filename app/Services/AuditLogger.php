<?php

namespace App\Services;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class AuditLogger
{
    /** @param array<string, mixed>|null $metadata */
    public function record(string $action, Model|string $entity, ?string $entityId = null, ?string $reason = null, ?array $metadata = null): AuditLog
    {
        if ($entity instanceof Model) {
            $entityId = (string) $entity->getKey();
            $entity = $entity->getMorphClass();
        }

        return AuditLog::query()->create([
            'user_id' => Auth::id(),
            'action' => $action,
            'entity_type' => $entity,
            'entity_id' => $entityId,
            'reason' => $reason,
            'metadata' => $metadata,
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
        ]);
    }
}
