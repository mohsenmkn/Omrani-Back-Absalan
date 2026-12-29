<?php
// Modules/WBS/Transformers/TaskResource.php

namespace Modules\WBS\Transformers;

use Illuminate\Http\Resources\Json\JsonResource;

class TaskResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id'               => $this->id,
            'wbs_item_id'      => $this->wbs_item_id,
            'title'            => $this->title,
            'description'      => $this->description,
            'assigned_to'      => $this->assigned_to,
            'contractor_id'    => $this->contractor_id,
            'contractor'       => $this->whenLoaded('contractor', fn() => $this->contractor ? [
                'id' => $this->contractor->id,
                'name' => $this->contractor->name,
            ] : null),
            'priority'         => $this->priority,
            'status'           => $this->status,
            'progress_percent' => $this->progress_percent,
            'target_quantity'  => $this->target_quantity,
            'completed_quantity' => (float) ($this->completed_quantity ?? 0),
            'start_date'       => $this->start_date?->toDateString(),
            'due_date'         => $this->due_date?->toDateString(),
            'completed_at'     => $this->completed_at?->toDateTimeString(),
            'estimated_hours'  => $this->estimated_hours,
            'actual_hours'     => $this->actual_hours,
            'notes'            => $this->notes,
            'is_overdue'       => $this->isOverdue(),
            'assigned_user'    => $this->whenLoaded('assignedUser', fn() => [
                'id'   => $this->assignedUser->id,
                'name' => $this->assignedUser->name,
            ]),
            'assignees'        => $this->whenLoaded('assignees', fn() =>
            $this->assignees->map(fn($user) => [
                'id'   => $user->id,
                'name' => $user->name,
                'role' => $user->pivot->role,
            ])
            ),
            'wbs_item'         => $this->whenLoaded('wbsItem', fn() => [
                'id' => $this->wbsItem->id,
                'code' => $this->wbsItem->code,
                'name' => $this->wbsItem->name,
                'unit' => $this->wbsItem->unit,
            ]),
            'created_at'       => $this->created_at->toDateTimeString(),
        ];
    }
}
