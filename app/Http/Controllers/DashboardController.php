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
        $budgetBase = (clone $approved)->where('budget_amount', '>', 0);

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
            'departmentBudget' => $this->departmentBudget($user, $budgetBase),
            'budgetTrend' => $this->budgetTrend($budgetBase, Carbon::now()),
            'budgetAlerts' => $this->budgetAlerts($budgetBase),
            'updatedAt' => now()->format('H:i'),
        ]);
    }

    /**
     * 部門別の予算と実績。本部管理者には、案件のない部門も 0 として含める。
     *
     * @return list<array{name: string, budget: float, actual: float}>
     */
    private function departmentBudget(User $user, Builder $budgetBase): array
    {
        $totals = (clone $budgetBase)
            ->toBase()
            ->select('department_id')
            ->selectRaw('SUM(budget_amount) as budget_total, SUM(COALESCE(actual_amount, 0)) as actual_total')
            ->groupBy('department_id')
            ->get()
            ->keyBy('department_id');

        $departmentIds = $totals->keys()->all();

        $departments = Department::query()
            ->when(
                $user->hasRole(Role::HqManager->value),
                static fn (Builder $query) => $query->where(static function (Builder $inner) use ($departmentIds): void {
                    $inner->where('type', Department::TYPE_DEPARTMENT)->orWhereIn('id', $departmentIds);
                }),
                static fn (Builder $query) => $query->whereIn('id', $departmentIds),
            )
            ->orderBy('id')
            ->get(['id', 'name']);

        return $departments
            ->map(static fn (Department $department): array => [
                'name' => $department->name,
                'budget' => (float) ($totals[$department->id]->budget_total ?? 0),
                'actual' => (float) ($totals[$department->id]->actual_total ?? 0),
            ])
            ->values()
            ->all();
    }

    /**
     * 月次の累計予算と累計実績（今月と、その前の6か月）。
     *
     * - 累計予算：承認日（なければ登録日）が各月の締め時点以前の案件の予算額の合計
     * - 累計実績：計上日が各月の締め時点以前の実績明細の合計
     * - 締め時点：各月の月末。今月は現在時刻
     *
     * 月の区切りはアプリ側で計算する（SQLite と MySQL で日付関数が異なるため）。
     *
     * @return list<array{month: string, budget: float, actual: float}>
     */
    private function budgetTrend(Builder $budgetBase, Carbon $now): array
    {
        $projects = (clone $budgetBase)
            ->toBase()
            ->get(['projects.id', 'budget_amount', 'approved_at', 'created_at'])
            ->map(static fn (object $project): array => [
                'budget' => (float) $project->budget_amount,
                'approvedAt' => Carbon::parse($project->approved_at ?? $project->created_at),
            ]);

        $dailyActuals = BudgetActual::query()
            ->whereIn('project_id', (clone $budgetBase)->select('projects.id'))
            ->toBase()
            ->selectRaw('applied_on, SUM(amount) as total')
            ->groupBy('applied_on')
            ->get()
            ->map(static fn (object $row): array => [
                'date' => Carbon::parse($row->applied_on)->toDateString(),
                'total' => (float) $row->total,
            ]);

        $trend = [];
        for ($offset = self::TREND_MONTHS - 1; $offset >= 0; $offset--) {
            $monthStart = $now->copy()->startOfMonth()->subMonthsNoOverflow($offset);
            $cutoff = $offset === 0 ? $now->copy() : $monthStart->copy()->endOfMonth();
            $cutoffDate = $cutoff->toDateString();

            $trend[] = [
                'month' => $monthStart->format('Y/m'),
                'budget' => (float) $projects
                    ->filter(static fn (array $project): bool => $project['approvedAt']->lessThanOrEqualTo($cutoff))
                    ->sum('budget'),
                'actual' => round((float) $dailyActuals
                    ->filter(static fn (array $row): bool => $row['date'] <= $cutoffDate)
                    ->sum('total'), 2),
            ];
        }

        return $trend;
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
