<?php

namespace App\Http\Controllers;

use App\Enums\ProjectStatus;
use App\Enums\Role;
use App\Enums\TaskStatus;
use App\Models\BudgetActual;
use App\Models\Department;
use App\Models\Project;
use App\Models\ProjectWorkItem;
use App\Models\User;
use App\Services\BudgetAnalysisService;
use App\Support\AnalysisPeriod;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

/**
 * ダッシュボード（S-02）。
 * 集計の定義: materials/Design/budget-actuals/02-aggregation.md
 */
class DashboardController extends Controller
{
    /** 月次グラフに表示する月数（今月を含む） */
    private const TREND_MONTHS = 7;

    /** 「予算消費 70% 超の案件」に表示する最大件数 */
    private const ALERT_LIMIT = 5;

    public function __construct(private readonly BudgetAnalysisService $analysis) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $this->authorize('viewAny', Project::class);

        $approved = $this->scopedProjectsQuery($user)
            ->where('status', ProjectStatus::Approved->value);

        // 進行中：未完了のタスクが1件以上ある承認済みの案件
        $activeProjects = (clone $approved)->whereHas('tasks', function (Builder $query): void {
            $query->where('status', '!=', TaskStatus::Closed->value);
        });

        $activeCount = (clone $activeProjects)->count();
        $activeDelta = (clone $activeProjects)
            ->where('updated_at', '>=', now()->subWeek())
            ->count();

        $pendingCount = Project::query()
            ->visibleTo($user)
            ->pendingFor($user)
            ->count();

        // 平均進捗率：進行中の案件のタスクだけを対象にする（完了した案件のタスクは 100% で固定されるため）
        $progressRate = (float) ProjectWorkItem::query()
            ->whereIn('project_id', (clone $activeProjects)->select('projects.id'))
            ->avg('progress_rate');

        // 予算対象：承認済みで、予算額が 0 より大きい案件（完了を含む）
        $budgetBase = $this->analysis->detailProjects($user);
        $now = Carbon::now();

        $budgetTotal = (float) (clone $budgetBase)->sum('budget_amount');
        $actualTotal = (float) (clone $budgetBase)->sum('actual_amount');
        $consumptionRate = $budgetTotal > 0 ? round($actualTotal / $budgetTotal * 100, 1) : 0.0;

        return Inertia::render('Dashboard/Index', [
            'kpi' => [
                'activeProjects' => $activeCount,
                'activeDelta' => $activeDelta,
                'pendingApprovals' => $pendingCount,
                'averageProgressRate' => round($progressRate, 1),
                'budgetConsumptionRate' => $consumptionRate,
            ],
            'scopeLabel' => $this->scopeLabel($user),
            'hasApprovedProjects' => (clone $budgetBase)->exists(),
            'departmentBudget' => array_map(
                static fn (array $row): array => ['name' => $row['name'], 'budget' => $row['budget'], 'actual' => $row['actual']],
                $this->analysis->departmentBreakdown(
                    $budgetBase,
                    AnalysisPeriod::make(AnalysisPeriod::ALL, now: $now),
                    $user->hasRole(Role::HqManager->value),
                )['rows'],
            ),
            'budgetTrend' => array_map(
                static fn (array $row): array => ['month' => $row['month'], 'budget' => $row['budget'], 'actual' => $row['actual']],
                $this->analysis->monthlyTrend($budgetBase, AnalysisPeriod::make(AnalysisPeriod::LAST6, now: $now)->months(), $now),
            ),
            'budgetAlerts' => $this->budgetAlerts($budgetBase),
            'updatedAt' => now()->format('H:i'),
        ]);
    }

    /**
     * 予算消費 70% 超の案件。完了した案件は除き、消費率の高い順に最大5件。
     *
     * @return list<array<string, mixed>>
     */
    private function budgetAlerts(Builder $budgetBase): array
    {
        return (clone $budgetBase)
            ->notCompleted()
            ->consumptionAtLeast(Project::CONSUMPTION_ALERT_PERCENT)
            ->with(['department:id,name'])
            ->select(['id', 'title', 'department_id', 'budget_amount', 'actual_amount'])
            ->orderByConsumptionDesc()
            ->limit(self::ALERT_LIMIT)
            ->get()
            ->map(function (Project $project): array {
                $budget = (float) ($project->budget_amount ?? 0);
                $actual = (float) ($project->actual_amount ?? 0);
                $rate = $budget > 0 ? round($actual / $budget * 100, 1) : 0.0;

                return [
                    'id' => $project->id,
                    'title' => $project->title,
                    'department' => $project->department?->name,
                    'budgetAmount' => $budget,
                    'actualAmount' => $actual,
                    'consumptionRate' => $rate,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * 見出しの下に表示する、集計の範囲。
     */
    private function scopeLabel(User $user): string
    {
        if ($user->hasRole(Role::HqManager->value)) {
            return '全部門の状況';
        }

        if ($user->hasRole(Role::DeptManager->value)) {
            return ($user->department?->name ?? '自部門').'の状況';
        }

        return '担当案件の状況';
    }

    private function scopedProjectsQuery(User $user): Builder
    {
        return Project::query()
            ->visibleTo($user)
            ->where(function (Builder $query): void {
                $query->where('status', '!=', ProjectStatus::Rejected->value)
                    ->orWhereDoesntHave('childProjects');
            });
    }
}
