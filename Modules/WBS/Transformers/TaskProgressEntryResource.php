<?php

namespace Modules\WBS\Transformers;

use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Document\Transformers\DocumentResource;

class TaskProgressEntryResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'quantity' => (float) $this->quantity,
            'cumulative_quantity' => (float) $this->cumulative_quantity,
            'progress_percent' => (float) $this->progress_percent,
            'notes' => $this->notes,
            'reported_at' => $this->reported_at?->toDateTimeString(),
            'created_by' => $this->created_by,
            'creator' => $this->whenLoaded('creator', fn () => [
                'id' => $this->creator->id,
                'name' => $this->creator->name,
            ]),
            'documents' => DocumentResource::collection($this->whenLoaded('documents')),
        ];
    }
}
