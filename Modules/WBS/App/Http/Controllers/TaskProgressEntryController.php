<?php

namespace Modules\WBS\App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\WBS\App\Models\Task;
use Modules\WBS\App\Models\WbsItem;
use Modules\WBS\Transformers\TaskProgressEntryResource;
use Modules\WBS\Transformers\TaskResource;

class TaskProgressEntryController extends Controller
{
    public function index(WbsItem $wbsItem, Task $task): JsonResponse
    {
        $this->ensureTaskBelongsToWbsItem($wbsItem, $task);

        $entries = $task->progressEntries()
            ->with(['creator', 'documents.uploader'])
            ->orderByDesc('reported_at')
            ->orderByDesc('id')
            ->get();

        return TaskProgressEntryResource::collection($entries)->response();
    }

    public function store(Request $request, WbsItem $wbsItem, Task $task): JsonResponse
    {
        $this->ensureTaskBelongsToWbsItem($wbsItem, $task);

        $data = $request->validate([
            'quantity' => 'required|numeric|decimal:0,3|gt:0',
            'notes' => 'nullable|string|max:5000',
            'reported_at' => 'nullable|date',
            'file' => 'nullable|file|max:20480',
        ]);

        if (!$task->target_quantity || (float) $task->target_quantity <= 0) {
            throw ValidationException::withMessages([
                'quantity' => 'برای این تسک مقدار هدف ثبت نشده است.',
            ]);
        }

        $storedPath = null;

        try {
            $entry = DB::transaction(function () use ($request, $wbsItem, $task, $data, &$storedPath) {
                $lockedTask = Task::query()->lockForUpdate()->findOrFail($task->id);
                $alreadyDone = (float) $lockedTask->progressEntries()->sum('quantity');
                $newTotal = $alreadyDone + (float) $data['quantity'];
                $target = (float) $lockedTask->target_quantity;

                if ($newTotal > $target + 0.0005) {
                    throw ValidationException::withMessages([
                        'quantity' => 'مجموع مقدار انجام‌شده نمی‌تواند از مقدار هدف تسک بیشتر شود.',
                    ]);
                }

                $percent = min(100, round(($newTotal / $target) * 100, 2));
                $entry = $lockedTask->progressEntries()->create([
                    'created_by' => $request->user()->id,
                    'quantity' => $data['quantity'],
                    'cumulative_quantity' => $newTotal,
                    'progress_percent' => $percent,
                    'notes' => $data['notes'] ?? null,
                    'reported_at' => $data['reported_at'] ?? now(),
                ]);

                $lockedTask->update([
                    'progress_percent' => $percent,
                    'status' => $percent >= 100 ? 'completed' : 'in_progress',
                    'completed_at' => $percent >= 100 ? now() : null,
                ]);

                if ($request->hasFile('file')) {
                    $file = $request->file('file');
                    $folder = "documents/{$wbsItem->project->company_id}/task_progress/{$entry->id}";
                    $storedPath = $file->storeAs(
                        $folder,
                        Str::uuid() . '.' . $file->getClientOriginalExtension(),
                        'public'
                    );

                    $entry->documents()->create([
                        'company_id' => $wbsItem->project->company_id,
                        'title' => $file->getClientOriginalName(),
                        'file_name' => $file->getClientOriginalName(),
                        'file_path' => $storedPath,
                        'mime_type' => $file->getMimeType() ?: 'application/octet-stream',
                        'file_size' => $file->getSize(),
                        'type' => 'other',
                        'uploaded_by' => $request->user()->id,
                    ]);
                }

                $wbsItem->updateProgressRecursive();

                return $entry;
            });
        } catch (\Throwable $exception) {
            if ($storedPath) {
                Storage::disk('public')->delete($storedPath);
            }

            throw $exception;
        }

        $entry->load(['creator', 'documents.uploader']);
        $task->refresh()->load(['assignedUser', 'assignees', 'contractor', 'wbsItem']);
        $task->loadSum('progressEntries as completed_quantity', 'quantity');

        return response()->json([
            'entry' => new TaskProgressEntryResource($entry),
            'task' => new TaskResource($task),
        ], 201);
    }

    private function ensureTaskBelongsToWbsItem(WbsItem $wbsItem, Task $task): void
    {
        abort_unless((int) $task->wbs_item_id === (int) $wbsItem->id, 404, 'Task not found in this WBS item');
    }
}
