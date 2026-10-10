<?php

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

class AlertResource extends JsonResource
{
    /** The alert as API data (id, title, severity, payload, read state, times). */
    public function toArray($request)
    {
        return [
            'id' => $this->id,
            'severity' => $this->severity,
            'title' => $this->title,
            'description' => $this->description,
            'is_read' => $this->is_read,
            'read_at' => $this->read_at?->toIso8601String(),
            'reference_type' => $this->reference_type,
            'reference_id' => $this->reference_id,
            'deep_link' => $this->getDeepLink(),
            'sender' => [
                'id' => $this->sender?->id,
                'name' => $this->sender?->name,
            ],
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}
