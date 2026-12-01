<?php

namespace App\Http\Controllers;

use App\Enums\ProjectStatus;
use App\Enums\Role;
use App\Enums\TaskStatus;
use App\Models\Project;
use App\Models\ProjectWorkItem;
use App\Models\User;
use App\Services\BudgetAnalysisService;
use App\Support\AnalysisPeriod;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * ダッシュボード（S-02）。
 * 集計の定義: materials/Design/budget-actuals/02-aggregation.md、05-analysis-pages.md
 *
 * - KPI と 70% 超の一覧：明細の範囲（現行の閲覧範囲）
 * - 部門別グラフと月次グラフ：集計値の範囲（本部管理者と部門管理者は全部門、申請者は担当案件）
 *
 * 各項目は、必要なときに計算する。月次グラフの部署を選んだときは、月次グラフの項目だけを取得し直す。
 */
class DashboardController extends Controller
{
    /** 部門別グラフの集計期間 */
    private const DEPARTMENT_PERIOD = AnalysisPeriod::LAST12;

    /** 月次グラフの表示期間（今月と、その前の6か月） */
    private const TREND_PERIOD = AnalysisPeriod::LAST6;

    /** 「予算消費 70% 超の案件」に表示する最大件数 */
    private const ALERT_LIMIT = 5;

    public function __construct(private readonly BudgetAnalysisService $analysis) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $this->authorize('viewAny', Project::class);

        $seesAll = $this->analysis->seesAllDepartments($user);
        $trendOptions = $this->analysis->trendOptions($user);
        $validated = $request->validate([
            'trend_department' => $seesAll
                ? ['nullable', Rule::in(array_column($trendOptions, 'value'))]
                : ['prohibited'],
        ]);

        $now = Carbon::now();
        $trendSelection = $seesAll
            ? (string) ($validated['trend_department'] ?? $this->analysis->defaultTrendSelection($user))
            : null;
        $period = AnalysisPeriod::make(self::DEPARTMENT_PERIOD, now: $now);

        $departmentBreakdown = null;
        $departments = function () use (&$departmentBreakdown, $user, $period, $seesAll): array {
            return $departmentBreakdown ??= $this->analysis->departmentBreakdown(
                $this->analysis->aggregateProjects($user),
                $period,
                $seesAll,
                $this->analysis->ownDepartmentId($user),
                $this->analysis->drillableDepartments($user)->map(static fn ($department): int => (int) $department->id)->all(),
            );
        };
        $trendProjects = fn (): Builder => $this->analysis->trendProjects($user, $trendSelection);

        return Inertia::render('Dashboard/Index', [
            'kpi' => fn (): array => $this->kpi($user),
            'scopeLabel' => $this->scopeLabel($user),
            'departmentPeriod' => $period->toArray(),
            'departmentScope' => $seesAll ? 'all' : 'own',
            'departmentBudget' => fn (): array => array_map(
                static fn (array $row): array => [
                    'id' => $row['id'],
                    'name' => $row['name'],
                    'budget' => $row['budget'],
                    'actual' => $row['actual'],
                    'isOwn' => $row['isOwn'],
                    'drillable' => $row['drillable'],
                ],
                $departments()['rows'],
            ),
            'departmentEmpty' => fn (): bool => $departments()['summary']['count'] === 0,
            'trendOptions' => $trendOptions,
            'trendSelection' => $trendSelection,
            'budgetTrend' => fn (): array => array_map(
                static fn (array $row): array => ['month' => $row['month'], 'budget' => $row['budget'], 'actual' => $row['actual']],
                $this->analysis->monthlyTrend(
                    $trendProjects(),
                    AnalysisPeriod::make(self::TREND_PERIOD, now: $now)->months(),
                    $now,
                ),
            ),
            'trendEmpty' => fn (): bool => ! $trendProjects()->exists(),
            'budgetAlerts' => fn (): array => $this->budgetAlerts($this->analysis->detailProjects($user)),
            'updatedAt' => $now->format('H:i'),
        ]);
    }

    /**
     * KPI（明細の範囲）。
     *
     * @return array{activeProjects: int, activeDelta: int, pendingApprovals: int, averageProgressRate: float, budgetConsumptionRate: float}
     */
    private function kpi(User $user): array
    {
        $approved = $this->scopedProjectsQuery($user)
            ->where('status', ProjectStatus::Approved->value);

        // 進行中：未完了のタスクが1件以上ある承認済みの案件
        $activeProjects = (clone $approved)->whereHas('tasks', function (Builder $query): void {
            $query->where('status', '!=', TaskStatus::Closed->value);
        });

        // 平均進捗率：進行中の案件のタスクだけを対象にする（完了した案件のタスクは 100% で固定されるため）
        $progressRate = (float) ProjectWorkItem::query()
            ->whereIn('project_id', (clone $activeProjects)->select('projects.id'))
            ->avg('progress_rate');

        // 予算対象：承認済みで、予算額が 0 より大きい案件（完了を含む）
        $budgetBase = $this->analysis->detailProjects($user);
        $budgetTotal = (float) (clone $budgetBase)->sum('budget_amount');
        $actualTotal = (float) (clone $budgetBase)->sum('actual_amount');

        return [
            'activeProjects' => (clone $activeProjects)->count(),
            'activeDelta' => (clone $activeProjects)->where('updated_at', '>=', now()->subWeek())->count(),
            'pendingApprovals' => Project::query()->visibleTo($user)->pendingFor($user)->count(),
            'averageProgressRate' => round($progressRate, 1),
            'budgetConsumptionRate' => $budgetTotal > 0 ? round($actualTotal / $budgetTotal * 100, 1) : 0.0,
        ];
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
