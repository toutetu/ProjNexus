<?php

namespace App\Services;

use App\Enums\ProjectStatus;
use App\Enums\Role;
use App\Models\BudgetActual;
use App\Models\Department;
use App\Models\Project;
use App\Models\User;
use App\Support\AnalysisPeriod;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * 予算と実績の分析（部門別、案件別、月次）。
 * 定義: materials/Design/budget-actuals/02-aggregation.md、05-analysis-pages.md
 *
 * 集計では2つの範囲を使い分ける（05 の 5.5）。
 * - 明細の範囲：現行の閲覧範囲（visibleTo）の予算対象。KPI、70% 超の一覧、案件別の内訳に使う
 * - 集計値の範囲：本部管理者と部門管理者は予算対象の全案件、申請者は明細の範囲と同じ。部門別と月次の集計値に使う
 *
 * 集計値の範囲からは、部門単位と月単位の合計だけを画面に渡す（案件名などの明細は渡さない）。
 * 月の区切りと期間の判定はアプリ側で行う（SQLite と MySQL で日付関数が異なるため）。
 */
class BudgetAnalysisService
{
    public const STATE_ACTIVE = 'active';

    public const STATE_COMPLETED = 'completed';

    public const STATES = [self::STATE_ACTIVE, self::STATE_COMPLETED];

    /** 月次の部署で「全部門」を選んだときの値 */
    public const ALL_DEPARTMENTS = 'all';

    /**
     * 他の部門の集計値を表示するか（本部管理者と部門管理者）。
     */
    public function seesAllDepartments(User $user): bool
    {
        return $user->hasRole(Role::HqManager->value) || $user->hasRole(Role::DeptManager->value);
    }

    /**
     * 部門管理者の自部門。本部管理者と申請者は null。
     */
    public function ownDepartmentId(User $user): ?int
    {
        if ($user->hasRole(Role::HqManager->value) || ! $user->hasRole(Role::DeptManager->value)) {
            return null;
        }

        return $user->department_id === null ? null : (int) $user->department_id;
    }

    /**
     * 明細の範囲の予算対象（承認済みで、予算額が 0 より大きい案件）。
     */
    public function detailProjects(User $user): Builder
    {
        return Project::query()
            ->visibleTo($user)
            ->where(static function (Builder $query): void {
                $query->where('status', '!=', ProjectStatus::Rejected->value)
                    ->orWhereDoesntHave('childProjects');
            })
            ->where('status', ProjectStatus::Approved->value)
            ->where('budget_amount', '>', 0);
    }

    /**
     * 集計値の範囲の予算対象。
     */
    public function aggregateProjects(User $user): Builder
    {
        if (! $this->seesAllDepartments($user)) {
            return $this->detailProjects($user);
        }

        return Project::query()
            ->where('status', ProjectStatus::Approved->value)
            ->where('budget_amount', '>', 0);
    }

    /**
     * 状況で絞り込む。進行中は完了以外（未完了のタスクがある案件と、タスクのない案件）。
     */
    public function withState(Builder $projects, ?string $state): Builder
    {
        return match ($state) {
            self::STATE_ACTIVE => $projects->notCompleted(),
            self::STATE_COMPLETED => $projects->completed(),
            default => $projects,
        };
    }

    /**
     * 対象の部門：種別が department の部門と、予算対象の案件があるその他の部門。
     *
     * @return Collection<int, Department>
     */
    public function targetDepartments(): Collection
    {
        $withProjects = Project::query()
            ->where('status', ProjectStatus::Approved->value)
            ->where('budget_amount', '>', 0)
            ->select('department_id');

        return Department::query()
            ->where(static function (Builder $query) use ($withProjects): void {
                $query->where('type', Department::TYPE_DEPARTMENT)->orWhereIn('id', $withProjects);
            })
            ->orderBy('id')
            ->get(['id', 'name']);
    }

    /**
     * 案件別の内訳を表示できる部門。本部管理者は対象の全部門、部門管理者は自部門、申請者はなし。
     *
     * @return Collection<int, Department>
     */
    public function drillableDepartments(User $user): Collection
    {
        if ($user->hasRole(Role::HqManager->value)) {
            return $this->targetDepartments();
        }

        $own = $this->ownDepartmentId($user);

        return $own === null
            ? new Collection
            : Department::query()->whereKey($own)->get(['id', 'name']);
    }

    /**
     * 月次の部署の既定。本部管理者は全部門、部門管理者は自部門、申請者は選べないため null。
     */
    public function defaultTrendSelection(User $user): ?string
    {
        if (! $this->seesAllDepartments($user)) {
            return null;
        }

        $own = $this->ownDepartmentId($user);

        return $own === null ? self::ALL_DEPARTMENTS : (string) $own;
    }

    /**
     * 月次の部署の選択肢（全部門と各部門）。申請者は空。
     *
     * @return list<array{value: string, label: string}>
     */
    public function trendOptions(User $user): array
    {
        if (! $this->seesAllDepartments($user)) {
            return [];
        }

        $own = $this->ownDepartmentId($user);
        $options = [['value' => self::ALL_DEPARTMENTS, 'label' => '全部門']];
        foreach ($this->targetDepartments() as $department) {
            $options[] = [
                'value' => (string) $department->id,
                'label' => $department->name.((int) $department->id === $own ? '（自部門）' : ''),
            ];
        }

        return $options;
    }

    /**
     * 月次の集計の対象。部署を選んだ場合は、その部門の案件だけにする。
     */
    public function trendProjects(User $user, ?string $selection): Builder
    {
        $projects = $this->aggregateProjects($user);
        if ($selection !== null && $selection !== self::ALL_DEPARTMENTS) {
            $projects->where('department_id', (int) $selection);
        }

        return $projects;
    }

    public function rate(float $budget, float $actual): float
    {
        return $budget > 0 ? round($actual / $budget * 100, 1) : 0.0;
    }

    /**
     * 集計期間内に承認された案件（承認日が期間内。開始日と終了日の当日を含む）。
     * 実績は、計上日が集計期間の終了日以前の明細の合計とする。
     *
     * @return Collection<int, array{id: int, title: string, departmentId: int|null, approvedOn: string, budget: float, actual: float, isCompleted: bool}>
     */
    public function cohort(Builder $projects, AnalysisPeriod $period): Collection
    {
        $rows = (clone $projects)
            ->toBase()
            ->get(['projects.id', 'projects.title', 'projects.department_id', 'projects.budget_amount', 'projects.approved_at', 'projects.created_at'])
            ->map(static fn (object $row): array => [
                'id' => (int) $row->id,
                'title' => (string) $row->title,
                'departmentId' => $row->department_id === null ? null : (int) $row->department_id,
                'approvedOn' => Carbon::parse($row->approved_at ?? $row->created_at)->toDateString(),
                'budget' => (float) $row->budget_amount,
            ])
            ->filter(static fn (array $row): bool => $period->contains($row['approvedOn']))
            ->values();

        if ($rows->isEmpty()) {
            return $rows;
        }

        $ids = $rows->pluck('id')->all();
        $actuals = BudgetActual::query()
            ->whereIn('project_id', $ids)
            ->where('applied_on', '<=', $period->endDate())
            ->toBase()
            ->selectRaw('project_id, SUM(amount) as total')
            ->groupBy('project_id')
            ->pluck('total', 'project_id');
        $completed = Project::query()
            ->whereIn('id', $ids)
            ->completed()
            ->pluck('id')
            ->mapWithKeys(static fn ($id): array => [(int) $id => true]);

        return $rows->map(static fn (array $row): array => $row + [
            'actual' => round((float) ($actuals[$row['id']] ?? 0), 2),
            'isCompleted' => $completed->has($row['id']),
        ]);
    }

    /**
     * 部門別の集計（集計期間内に承認された案件）。
     *
     * @param  bool  $allDepartments  対象の全部門を表示するか（案件のない部門は 0）。false の場合は案件のある部門だけ
     * @param  list<int>  $drillableIds  案件別の内訳を表示できる部門
     * @return array{rows: list<array<string, mixed>>, summary: array<string, mixed>}
     */
    public function departmentBreakdown(
        Builder $projects,
        AnalysisPeriod $period,
        bool $allDepartments,
        ?int $ownDepartmentId = null,
        array $drillableIds = [],
    ): array {
        $cohort = $this->cohort($projects, $period);
        $byDepartment = $cohort->groupBy('departmentId');

        $departments = $allDepartments
            ? $this->targetDepartments()
            : Department::query()
                ->whereIn('id', $cohort->pluck('departmentId')->filter()->unique()->values()->all())
                ->orderBy('id')
                ->get(['id', 'name']);

        $rows = [];
        foreach ($departments as $department) {
            $id = (int) $department->id;
            $rows[] = [
                'id' => $id,
                'name' => $department->name,
                'isOwn' => $id === $ownDepartmentId,
                'drillable' => in_array($id, $drillableIds, true),
                ...$this->summarize($byDepartment->get($id, new Collection)),
            ];
        }

        return ['rows' => $rows, 'summary' => $this->summarize($cohort)];
    }

    /**
     * 案件別の集計（集計期間内に承認された案件）。消費率の高い順。
     *
     * @return array{rows: list<array<string, mixed>>, summary: array<string, mixed>}
     */
    public function projectBreakdown(Builder $projects, AnalysisPeriod $period): array
    {
        $cohort = $this->cohort($projects, $period);

        $rows = $cohort
            ->map(fn (array $project): array => [
                'id' => $project['id'],
                'title' => $project['title'],
                'approvedOn' => $project['approvedOn'],
                'isCompleted' => $project['isCompleted'],
                'budget' => $project['budget'],
                'actual' => $project['actual'],
                'rate' => $this->rate($project['budget'], $project['actual']),
            ])
            ->sort(static fn (array $a, array $b): int => [$b['rate'], $b['budget'], $a['id']] <=> [$a['rate'], $a['budget'], $b['id']])
            ->values()
            ->all();

        return ['rows' => $rows, 'summary' => $this->summarize($cohort)];
    }

    /**
     * @param  Collection<int, array{budget: float, actual: float, isCompleted: bool}>  $projects
     * @return array{count: int, budget: float, actual: float, rate: float, alertCount: int}
     */
    private function summarize(Collection $projects): array
    {
        $budget = (float) $projects->sum('budget');
        $actual = round((float) $projects->sum('actual'), 2);

        return [
            'count' => $projects->count(),
            'budget' => $budget,
            'actual' => $actual,
            'rate' => $this->rate($budget, $actual),
            // 完了以外で、消費率が 70 パーセント以上の案件の数（割り算を使わずに比べる）
            'alertCount' => $projects
                ->filter(static fn (array $p): bool => ! $p['isCompleted']
                    && $p['actual'] * 100 >= $p['budget'] * Project::CONSUMPTION_ALERT_PERCENT)
                ->count(),
        ];
    }

    /**
     * 月次の集計。各月の締め時点（月末。今月は今日）の累計予算と累計実績、当月の承認額と当月の実績。
     *
     * - 累計予算：承認日（なければ登録日）が締め時点以前の案件の予算額の合計
     * - 累計実績：計上日が締め時点以前の実績明細の合計
     *
     * @param  list<CarbonImmutable>  $months  各月の1日
     * @return list<array{month: string, budget: float, actual: float, rate: float, approvedInMonth: float, actualInMonth: float, isCurrent: bool}>
     */
    public function monthlyTrend(Builder $projects, array $months, CarbonInterface $now): array
    {
        $today = $now->toDateString();
        $currentMonth = $now->format('Y-m');

        $approvals = (clone $projects)
            ->toBase()
            ->get(['projects.budget_amount', 'projects.approved_at', 'projects.created_at'])
            ->map(static fn (object $project): array => [
                'budget' => (float) $project->budget_amount,
                'date' => Carbon::parse($project->approved_at ?? $project->created_at)->toDateString(),
            ]);

        $dailyActuals = BudgetActual::query()
            ->whereIn('project_id', (clone $projects)->select('projects.id'))
            ->toBase()
            ->selectRaw('applied_on, SUM(amount) as total')
            ->groupBy('applied_on')
            ->get()
            ->map(static fn (object $row): array => [
                'date' => Carbon::parse($row->applied_on)->toDateString(),
                'total' => (float) $row->total,
            ]);

        $trend = [];
        foreach ($months as $monthStart) {
            $first = $monthStart->toDateString();
            $isCurrent = $monthStart->format('Y-m') === $currentMonth;
            $cutoff = $isCurrent ? $today : $monthStart->endOfMonth()->toDateString();

            $budget = (float) $approvals->filter(static fn (array $p): bool => $p['date'] <= $cutoff)->sum('budget');
            $actual = round((float) $dailyActuals->filter(static fn (array $r): bool => $r['date'] <= $cutoff)->sum('total'), 2);

            $trend[] = [
                'month' => $monthStart->format('Y/m'),
                'budget' => $budget,
                'actual' => $actual,
                'rate' => $this->rate($budget, $actual),
                'approvedInMonth' => (float) $approvals
                    ->filter(static fn (array $p): bool => $p['date'] >= $first && $p['date'] <= $cutoff)
                    ->sum('budget'),
                'actualInMonth' => round((float) $dailyActuals
                    ->filter(static fn (array $r): bool => $r['date'] >= $first && $r['date'] <= $cutoff)
                    ->sum('total'), 2),
                'isCurrent' => $isCurrent,
            ];
        }

        return $trend;
    }
}
