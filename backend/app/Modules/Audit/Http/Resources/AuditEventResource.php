<?php

namespace App\Modules\Audit\Http\Resources;

use App\Modules\Audit\Models\AuditEvent;
use App\Modules\Audit\Services\AuditActions;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin AuditEvent */
class AuditEventResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'occurred_at' => $this->occurred_at->utc()->toIso8601ZuluString(),
            'actor' => $this->actor_label,
            'action' => $this->action,
            'action_label' => AuditActions::label($this->action),
            'object_type' => $this->object_type,
            'object_reference' => $this->object_reference,
            'result' => $this->result,
            'ip' => (string) $this->ip,
            'user_agent' => (string) $this->user_agent,
            'context' => (object) $this->context,
            'hash' => $this->hash,
        ];
    }
}
