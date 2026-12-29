<?php

namespace Modules\WBS\App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\WBS\App\Models\Task;
use Modules\WBS\App\Models\WbsItem;
use Modules\Contract\App\Models\Contract;
use Modules\WBS\App\Http\Requests\StoreTaskRequest;
use Modules\WBS\Transformers\TaskResource;
use Illuminate\Database\Eloquent\ModelNotFoundException;

class TaskController extends Controller
{
    /**
     * GET /api/v1/wbs/{wbsItem}/tasks
     */
    public function index(Request $request, WbsItem $wbsItem): JsonResponse
    {
        // ✅ دیباگ
        \Log::info('Task index - wbsItem:', ['id' => $wbsItem->id]);

        $tasks = $wbsItem->tasks()
            ->with(['assignedUser', 'assignees', 'contractor', 'wbsItem'])
            ->withSum('progressEntries as completed_quantity', 'quantity')
            ->when($request->status, fn($q) => $q->where('status', $request->status))
            ->when($request->priority, fn($q) => $q->where('priority', $request->priority))
            ->latest()
            ->paginate(15);

        return TaskResource::collection($tasks)->response();
    }

    /** Return active contractors contracted for this WBS item and matching its expertise. */
    public function contractors(WbsItem $wbsItem): JsonResponse
    {
        $category = $wbsItem->category;
        $contracts = $wbsItem->contracts()
            ->with('contractor')
            ->where('contracts.project_id', $wbsItem->project_id)
            ->where('contracts.status', 'active')
            ->where(fn ($query) => $query->whereNull('contracts.start_date')->orWhereDate('contracts.start_date', '<=', today()))
            ->where(fn ($query) => $query->whereNull('contracts.end_date')->orWhereDate('contracts.end_date', '>=', today()))
            ->get();

        $contractors = $contracts
            ->filter(function ($contract) use ($category) {
                $contractor = $contract->contractor;
                if (!$contractor || $contractor->status !== 'active') {
                    return false;
                }

                return !$category || in_array($category, $contractor->expertise ?? [], true);
            })
            ->unique('contractor_id')
            ->values()
            ->map(fn ($contract) => [
                'id' => $contract->contractor->id,
                'name' => $contract->contractor->name,
                'expertise' => $contract->contractor->expertise ?? [],
                'contract_id' => $contract->id,
                'contract_title' => $contract->title,
                'contracted_quantity' => (float) $contract->pivot->quantity,
            ]);

        return response()->json(['data' => $contractors]);
    }

    /**
     * GET /api/v1/wbs/project-tasks?project_id={projectId}
     * Return all tasks belonging to a project for timeline views.
     */
    public function projectTasks(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'project_id' => 'required|integer|exists:projects,id',
            'status' => 'nullable|in:pending,in_progress,completed,blocked',
        ]);

        $tasks = Task::query()
            ->with(['assignedUser', 'assignees', 'wbsItem'])
            ->with(['contractor'])
            ->withSum('progressEntries as completed_quantity', 'quantity')
            ->whereHas('wbsItem', fn($query) => $query->where('project_id', $validated['project_id']))
            ->when($request->status, fn($query) => $query->where('status', $request->status))
            ->orderByRaw('CASE WHEN start_date IS NULL THEN 1 ELSE 0 END')
            ->orderBy('start_date')
            ->orderBy('due_date')
            ->get();

        return TaskResource::collection($tasks)->response();
    }

    /**
     * POST /api/v1/wbs/{wbsItem}/tasks
     */
    public function store(StoreTaskRequest $request, WbsItem $wbsItem): JsonResponse
    {
        // ✅ دیباگ
//        \Log::info('Creating task', [
//            'wbs_item_id_from_url' => $wbsItem,
//            'request_data' => $request->all(),
//            'validated_data' => $request->validated(),
//        ]);

        // ✅ دریافت داده‌های validated
        $data = $request->validated();
        $this->ensureEligibleContractor($wbsItem, $data['contractor_id'] ?? null);
        if (($data['status'] ?? null) === 'completed') {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'status' => 'تسک پس از رسیدن پیشرفت حجمی به مقدار هدف کامل می‌شود.',
            ]);
        }
        $assignees = $data['assignees'] ?? [];
        unset($data['assignees']);
        $data['progress_percent'] = 0;

        // ✅ اضافه کردن wbs_item_id
        $data['wbs_item_id'] = $wbsItem->id;

        \Log::info('Final data for create', ['data' => $data]);

        // ✅ ایجاد تسک
        $task = $wbsItem->tasks()->create($data);

        if (!empty($assignees)) {
            $syncData = [];
            foreach ($assignees as $assignee) {
                $syncData[$assignee['user_id']] = ['role' => $assignee['role']];
            }
            $task->assignees()->sync($syncData);
        }

        $task->load(['assignedUser', 'assignees', 'contractor', 'wbsItem']);

        return (new TaskResource($task))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * GET /api/v1/wbs/{wbsItem}/tasks/{task}
     */
    public function show(WbsItem $wbsItem, Task $task): JsonResponse
    {
        // ✅ اطمینان از اینکه تسک متعلق به wbsItem هست
        if ($task->wbs_item_id !== $wbsItem->id) {
            return response()->json([
                'message' => 'Task not found in this WBS item'
            ], 404);
        }

        $task->load(['assignedUser', 'assignees', 'wbsItem']);

        return (new TaskResource($task))->response();
    }

    /**
     * PUT /api/v1/wbs/{wbsItem}/tasks/{task}
     */
    public function update(Request $request, WbsItem $wbsItem, Task $task): JsonResponse
    {
        // ✅ اطمینان از اینکه تسک متعلق به wbsItem هست
        if ($task->wbs_item_id !== $wbsItem->id) {
            return response()->json([
                'message' => 'Task not found in this WBS item'
            ], 404);
        }

        $data = $request->validate([
            'title'            => 'sometimes|required|string|max:255',
            'description'      => 'nullable|string',
            'assigned_to'      => 'nullable|exists:users,id',
            'contractor_id'    => 'sometimes|nullable|exists:contractors,id',
            'target_quantity'  => 'sometimes|nullable|numeric|decimal:0,3|gt:0',
            'start_date'       => 'nullable|date',
            'due_date'         => 'nullable|date|after_or_equal:start_date',
            'priority'         => 'sometimes|required|in:low,medium,high,critical',
            'status'           => 'sometimes|required|in:pending,in_progress,completed,blocked',
            'estimated_hours'  => 'nullable|integer|min:0',
            'actual_hours'     => 'nullable|integer|min:0',
            'notes'            => 'nullable|string',
            'assignees'        => 'nullable|array',
            'assignees.*.user_id' => 'required|exists:users,id',
            'assignees.*.role'    => 'required|in:assignee,reviewer,observer',
        ]);

        $assignees = $data['assignees'] ?? null;
        unset($data['assignees']);

        $this->ensureEligibleContractor(
            $wbsItem,
            array_key_exists('contractor_id', $data) ? $data['contractor_id'] : $task->contractor_id
        );
        if (($data['status'] ?? null) === 'completed' && $task->target_quantity && (float) $task->progress_percent < 100) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'status' => 'تسک پس از رسیدن پیشرفت حجمی به مقدار هدف کامل می‌شود.',
            ]);
        }
        if (array_key_exists('target_quantity', $data)
            && (float) $data['target_quantity'] !== (float) $task->target_quantity
            && $task->progressEntries()->exists()) {
            return response()->json([
                'message' => 'پس از ثبت گزارش پیشرفت، مقدار هدف تسک قابل تغییر نیست.',
                'errors' => ['target_quantity' => ['پس از ثبت گزارش پیشرفت، مقدار هدف تسک قابل تغییر نیست.']],
            ], 422);
        }

        $task->update($data);

        if (array_key_exists('target_quantity', $data) && $task->target_quantity) {
            $totalDone = (float) $task->progressEntries()->sum('quantity');
            $percent = min(100, round(($totalDone / (float) $task->target_quantity) * 100, 2));
            $task->update([
                'progress_percent' => $percent,
                'status' => $percent >= 100 ? 'completed' : ($totalDone > 0 ? 'in_progress' : 'pending'),
                'completed_at' => $percent >= 100 ? ($task->completed_at ?: now()) : null,
            ]);
        }

        // ✅ به‌روزرسانی درصد پیشرفت WBS Item
        $wbsItem->updateProgressRecursive();

        if ($assignees !== null) {
            $syncData = [];
            foreach ($assignees as $assignee) {
                $syncData[$assignee['user_id']] = ['role' => $assignee['role']];
            }
            $task->assignees()->sync($syncData);
        }

        $task->load(['assignedUser', 'assignees', 'contractor', 'wbsItem']);

        return (new TaskResource($task))->response();
    }

    /**
     * PATCH /api/v1/wbs/{wbsItem}/tasks/{task}/complete
     */
    public function complete(WbsItem $wbsItem, Task $task): JsonResponse
    {
        if ($task->wbs_item_id !== $wbsItem->id) {
            return response()->json([
                'message' => 'Task not found in this WBS item'
            ], 404);
        }

        if ($task->target_quantity && (float) $task->progress_percent < 100) {
            return response()->json([
                'message' => 'برای تکمیل تسک ابتدا مقدار هدف را با گزارش‌های پیشرفت پوشش دهید.',
            ], 422);
        }

        $task->markAsCompleted();
        // ✅ به‌روزرسانی درصد پیشرفت WBS Item
        $wbsItem->updateProgressRecursive();

        return (new TaskResource($task))->response();
    }

    /**
     * DELETE /api/v1/wbs/{wbsItem}/tasks/{task}
     */
    public function destroy(WbsItem $wbsItem, Task $task): JsonResponse
    {
        if ($task->wbs_item_id !== $wbsItem->id) {
            return response()->json([
                'message' => 'Task not found in this WBS item'
            ], 404);
        }

        $task->delete();

        return response()->json(['message' => 'Task deleted successfully']);
    }

    private function ensureEligibleContractor(WbsItem $wbsItem, ?int $contractorId): void
    {
        if (!$contractorId) {
            return;
        }

        $eligible = Contract::query()
            ->where('contractor_id', $contractorId)
            ->where('project_id', $wbsItem->project_id)
            ->where('status', 'active')
            ->where(fn ($query) => $query->whereNull('start_date')->orWhereDate('start_date', '<=', today()))
            ->where(fn ($query) => $query->whereNull('end_date')->orWhereDate('end_date', '>=', today()))
            ->whereHas('wbsItems', fn ($query) => $query->where('wbs_items.id', $wbsItem->id))
            ->whereHas('contractor', function ($query) use ($wbsItem) {
                $query->where('status', 'active');
                if ($wbsItem->category) {
                    $query->whereJsonContains('expertise', $wbsItem->category);
                }
            })
            ->exists();

        if (!$eligible) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'contractor_id' => 'این پیمانکار قرارداد فعال و تخصص مرتبط با آیتم WBS انتخاب‌شده ندارد.',
            ]);
        }
    }
}
