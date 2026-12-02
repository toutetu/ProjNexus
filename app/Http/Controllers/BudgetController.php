<?php

namespace App\Http\Controllers;

use App\Enums\BudgetActualCategory;
use App\Exceptions\BudgetActualRuleException;
use App\Http\Requests\StoreBudgetActualRequest;
use App\Models\BudgetActual;
use App\Models\Project;
use App\Services\BudgetActualService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * 実績明細の登録と取消。設計: materials/Design/budget-actuals/07-actual-entries.md（6章）
 */
class BudgetController extends Controller
{
    public function __construct(private readonly BudgetActualService $budgetActualService)
    {
    }

    /**
     * 案件詳細の予算タブに移り、登録のダイアログを開く。
     */
    public function edit(Project $project): RedirectResponse
    {
        $this->authorize('updateBudget', $project);

        return redirect()->route('projects.show', [
            'project' => $project->id,
            'detailTab' => 'budget',
            'budgetInput' => 1,
        ]);
    }

    public function store(StoreBudgetActualRequest $request, Project $project): RedirectResponse
    {
        $validated = $request->validated();

        try {
            $this->budgetActualService->recordEntry(
                $project,
                (int) $validated['amount'],
                $validated['applied_on'],
                BudgetActualCategory::from($validated['category']),
                $validated['description'],
                $request->user(),
            );
        } catch (BudgetActualRuleException $e) {
            throw ValidationException::withMessages([$e->field => $e->getMessage()]);
        }

        return $this->backToBudgetTab($project, '実績を登録しました。');
    }

    public function reverse(Request $request, Project $project, BudgetActual $budgetActual): RedirectResponse
    {
        $this->authorize('updateBudget', $project);

        try {
            $this->budgetActualService->reverseEntry($budgetActual, $request->user());
        } catch (BudgetActualRuleException $e) {
            throw ValidationException::withMessages(['entry' => $e->getMessage()]);
        }

        return $this->backToBudgetTab($project, '実績を取り消しました。');
    }

    private function backToBudgetTab(Project $project, string $message): RedirectResponse
    {
        return redirect()
            ->route('projects.show', ['project' => $project->id, 'detailTab' => 'budget'])
            ->with('success', $message);
    }
}
