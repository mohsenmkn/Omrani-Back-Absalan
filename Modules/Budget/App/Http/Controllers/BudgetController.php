<?php

namespace Modules\Budget\App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Budget\App\Models\Budget;
use Modules\Project\App\Models\Project;
use Modules\Budget\Transformers\BudgetResource;

class BudgetController extends Controller
{
    public function index(Request $request)
    {
        $query = Budget::query()
            ->when($request->project_id, fn($q) => $q->where('project_id', $request->project_id))
            ->when($request->type, fn($q) => $q->where('type', $request->type))
            ->when($request->fiscal_year, fn($q) => $q->where('fiscal_year', $request->fiscal_year));

        return BudgetResource::collection($query->paginate($request->per_page ?? 15));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'project_id'   => 'required|exists:projects,id',
            'title'        => 'required|string|max:255',
            'type'         => 'required|in:initial,revised,contingency',
            'amount'       => 'required|numeric|min:0',
            'used_amount'  => 'nullable|numeric|min:0',
            'fiscal_year'  => 'nullable|integer|min:1400|max:1420',
            'description'  => 'nullable|string',
        ]);
        $budget = DB::transaction(function () use ($data) {
            $project = Project::query()
                ->lockForUpdate()
                ->findOrFail($data['project_id']);

            $this->ensureWithinProjectBudget(
                $project,
                (int) round((float) $data['amount'] * 100)
            );

            $data['used_amount'] = 0;

            return Budget::create($data);
        });

        return new BudgetResource($budget);
    }

    public function show(Budget $budget)
    {
        return new BudgetResource($budget);
    }

    public function update(Request $request, Budget $budget)
    {
        $data = $request->validate([
            'project_id'   => 'sometimes|required|exists:projects,id',
            'title'        => 'sometimes|required|string|max:255',
            'type'         => 'sometimes|required|in:initial,revised,contingency',
            'amount'       => 'sometimes|required|numeric|min:0',
            'used_amount'  => 'sometimes|nullable|numeric|min:0|lte:amount',
            'fiscal_year'  => 'sometimes|nullable|integer|min:1400|max:1420',
            'description'  => 'sometimes|nullable|string',
        ]);

        $budget = DB::transaction(function () use ($budget, $data) {
            $budget = Budget::query()->lockForUpdate()->findOrFail($budget->id);
            $projectId = $data['project_id'] ?? $budget->project_id;
            $amount = $data['amount'] ?? $budget->amount;

            $project = Project::query()
                ->lockForUpdate()
                ->findOrFail($projectId);

            $this->ensureWithinProjectBudget(
                $project,
                (int) round((float) $amount * 100),
                $budget->project_id == $project->id ? $budget->id : null
            );

            $budget->update($data);

            return $budget->fresh();
        });

        return new BudgetResource($budget);
    }

    private function ensureWithinProjectBudget(Project $project, int $amountCents, ?int $exceptBudgetId = null): void
    {
        $allocatedCents = (int) round(
            (float) Budget::query()
                ->where('project_id', $project->id)
                ->when($exceptBudgetId, fn ($query) => $query->where('id', '<>', $exceptBudgetId))
                ->sum('amount') * 100
        );
        $projectLimitCents = (int) round((float) $project->total_budget * 100);

        if ($allocatedCents + $amountCents > $projectLimitCents) {
            $availableCents = max(0, $projectLimitCents - $allocatedCents);
            $availableAmount = number_format($availableCents / 100, 2, '.', ',');

            throw ValidationException::withMessages([
                'amount' => "مجموع بودجه‌های ثبت‌شده از بودجه کل پروژه بیشتر می‌شود. حداکثر مبلغ قابل ثبت در حال حاضر {$availableAmount} ریال است.",
            ]);
        }
    }

    public function destroy(Budget $budget)
    {
        $budget->delete();
        return response()->json(['message' => 'بودجه حذف شد.'], 200);
    }

    public function summary( $id)
    {
        //$request->validate(['project_id' => 'required|exists:projects,id']);

        $budgets = Budget::where('project_id', $id)->get();

        return response()->json([
            'total_budget'    => $budgets->sum('amount'),
            'total_used'      => $budgets->sum('used_amount'),
            'total_remaining' => $budgets->sum('amount') - $budgets->sum('used_amount'),
            'by_type'         => $budgets->groupBy('type')->map(fn($group) => [
                'amount'      => $group->sum('amount'),
                'used_amount' => $group->sum('used_amount'),
                'count'       => $group->count(),
            ]),
        ]);
    }
}
