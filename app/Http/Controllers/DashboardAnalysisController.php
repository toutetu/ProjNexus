<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\Project;
use App\Services\BudgetAnalysisService;
use App\Support\AnalysisPeriod;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * 部門別分析（S-02a）と月次分析（S-02b）。
 * 設計: materials/Design/budget-actuals/05-analysis-pages.md の6章〜8章
 *
 * 他の部門の集計値は、本部管理者と部門管理者に表示する。案件別の内訳は、明細の範囲（現行の閲覧範囲）だけを表示する。
 */
class DashboardAnalysisController extends Controller
{
    public const MODE_CUMULATIVE = 'cumulative';

    public const MODE_MONTHLY = 'monthly';

    public function __construct(private readonly BudgetAnalysisService $analysis) {}

    public function departments(Request $request): Response
    {
        $user = $request->user();
        $this->authorize('viewAny', Project::class);

        $drillable = $this->analysis->drillableDepartments($user);
        $drillableIds = $drillable->map(static fn (Department $department): int => (int) $department->id)->values()->all();
        $validated = $request->validate([
            ...AnalysisPeriod::rules(AnalysisPeriod::DEPARTMENT_PRESETS),
            'state' => ['nullable', Rule::in(BudgetAnalysisService::STATES)],
            'department' => ['nullable', 'integer', Rule::in($drillableIds)],
        ]);

        $now = Carbon::now();
        $period = AnalysisPeriod::fromInput($validated, AnalysisPeriod::LAST12, $now);
        $state = $validated['state'] ?? null;
        $departmentId = isset($validated['department']) ? (int) $validated['department'] : null;

        if ($this->analysis->seesAllDepartments($user) && $departmentId === null) {
            // 部門別：全部門の集計値
            $mode = 'departments';
            $scopeLabel = '全部門';
            $result = $this->analysis->departmentBreakdown(
                $this->analysis->withState($this->analysis->aggregateProjects($user), $state),
                $period,
                true,
                $this->analysis->ownDepartmentId($user),
                $drillableIds,
            );
        } else {
            // 案件別：明細の範囲の案件だけ（申請者は担当案件）
            $mode = 'projects';
            $projects = $this->analysis->withState($this->analysis->detailProjects($user), $state);
            if ($departmentId !== null) {
                $projects->where('department_id', $departmentId);
            }
            $scopeLabel = $departmentId !== null
                ? (string) $drillable->first(static fn (Department $d): bool => (int) $d->id === $departmentId)?->name
                : '担当案件';
            $result = $this->analysis->projectBreakdown($projects, $period);
        }

        return Inertia::render('Dashboard/Departments', [
            'filters' => [
                'period' => $period->preset,
                'state' => $state,
                'department' => $departmentId === null ? null : (string) $departmentId,
            ],
            'period' => $period->toArray(),
            'periodOptions' => AnalysisPeriod::options(AnalysisPeriod::DEPARTMENT_PRESETS),
            'currentMonth' => $now->format('Y-m'),
            'scopeLabel' => $scopeLabel,
            'departmentOptions' => $drillable
                ->map(static fn (Department $d): array => ['value' => (string) $d->id, 'label' => $d->name])
                ->values()
                ->all(),
            'mode' => $mode,
            'summary' => $result['summary'],
            'rows' => $result['rows'],
        ]);
    }

    public function trend(Request $request): Response
    {
        $user = $request->user();
        $this->authorize('viewAny', Project::class);

        $seesAll = $this->analysis->seesAllDepartments($user);
        $options = $this->analysis->trendOptions($user);
        $validated = $request->validate([
            'department' => $seesAll ? ['nullable', Rule::in(array_column($options, 'value'))] : ['prohibited'],
            ...AnalysisPeriod::rules(AnalysisPeriod::TREND_PRESETS),
            'mode' => ['nullable', Rule::in([self::MODE_CUMULATIVE, self::MODE_MONTHLY])],
            'state' => ['nullable', Rule::in(BudgetAnalysisService::STATES)],
        ]);

        $now = Carbon::now();
        $period = AnalysisPeriod::fromInput($validated, AnalysisPeriod::LAST6, $now);
        $selection = $seesAll
            ? (string) ($validated['department'] ?? $this->analysis->defaultTrendSelection($user))
            : null;
        $mode = $validated['mode'] ?? self::MODE_CUMULATIVE;
        $state = $validated['state'] ?? null;

        $projects = $this->analysis->withState($this->analysis->trendProjects($user, $selection), $state);
        $months = $this->analysis->monthlyTrend($projects, $period->months(), $now);
        $last = $months[array_key_last($months)];

        $drillableIds = $this->analysis->drillableDepartments($user)
            ->map(static fn (Department $department): int => (int) $department->id)
            ->all();
        $isDepartment = $selection !== null && $selection !== BudgetAnalysisService::ALL_DEPARTMENTS;

        return Inertia::render('Dashboard/Trend', [
            'filters' => [
                'department' => $selection,
                'period' => $period->preset,
                'mode' => $mode,
                'state' => $state,
            ],
            'period' => $period->toArray(),
            'periodOptions' => AnalysisPeriod::options(AnalysisPeriod::TREND_PRESETS),
            'currentMonth' => $now->format('Y-m'),
            'scopeLabel' => match (true) {
                $selection === null => '担当案件',
                ! $isDepartment => '全部門',
                default => (string) Department::query()->whereKey((int) $selection)->value('name'),
            },
            'departmentOptions' => $options,
            // 当月の承認額から部門別分析へ移るときに、案件別の内訳を開く部門
            'drillableDepartment' => $isDepartment && in_array((int) $selection, $drillableIds, true) ? (int) $selection : null,
            'months' => $months,
            'summary' => [
                'budget' => $last['budget'],
                'actual' => $last['actual'],
                'rate' => $last['rate'],
                'approvedInPeriod' => (float) array_sum(array_column($months, 'approvedInMonth')),
                'actualInPeriod' => round((float) array_sum(array_column($months, 'actualInMonth')), 2),
            ],
            'empty' => ! (clone $projects)->exists(),
        ]);
    }
}
