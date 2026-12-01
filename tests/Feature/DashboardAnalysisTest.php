<?php

namespace Tests\Feature;

use App\Enums\ProjectStatus;
use App\Enums\Role;
use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Models\BudgetActual;
use App\Models\Department;
use App\Models\Project;
use App\Models\ProjectWorkItem;
use App\Models\User;
use Database\Seeders\DepartmentSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * 部門別分析、月次分析、ダッシュボードの部署の選択（設計 05-analysis-pages.md の11章 T-P3〜T-P18）。
 */
class DashboardAnalysisTest extends TestCase
{
    use RefreshDatabase;

    private Department $dev1;

    private Department $dev2;

    private User $hq;

    private User $manager1;

    private User $applicant1;

    private User $applicant2;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([DepartmentSeeder::class, RolePermissionSeeder::class]);
        Carbon::setTestNow('2026-12-01 10:00:00');

        $this->dev1 = Department::query()->where('name', '開発1部')->firstOrFail();
        $this->dev2 = Department::query()->where('name', '開発2部')->firstOrFail();

        $this->hq = User::factory()->create();
        $this->hq->assignRole(Role::HqManager->value);
        $this->manager1 = User::factory()->create(['department_id' => $this->dev1->id]);
        $this->manager1->assignRole(Role::DeptManager->value);
        $this->applicant1 = User::factory()->create(['department_id' => $this->dev1->id]);
        $this->applicant1->assignRole(Role::Applicant->value);
        $this->applicant2 = User::factory()->create(['department_id' => $this->dev2->id]);
        $this->applicant2->assignRole(Role::Applicant->value);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /**
     * @param  list<array{0: string, 1: int}>  $entries  [計上日, 金額]
     * @param  list<TaskStatus>  $tasks
     */
    private function project(User $applicant, string $title, int $budget, string $approvedAt, array $entries, array $tasks): Project
    {
        $project = Project::query()->create([
            'title' => $title,
            'applicant_id' => $applicant->id,
            'department_id' => $applicant->department_id,
            'primary_assignee_id' => $applicant->id,
            'status' => ProjectStatus::Approved,
            'estimated_amount' => $budget,
            'budget_amount' => $budget,
            'actual_amount' => array_sum(array_column($entries, 1)),
            'approved_at' => $approvedAt,
            'revision' => 1,
        ]);

        foreach ($entries as [$date, $amount]) {
            BudgetActual::query()->create(['project_id' => $project->id, 'amount' => $amount, 'applied_on' => $date]);
        }

        foreach ($tasks as $i => $status) {
            ProjectWorkItem::query()->create([
                'project_id' => $project->id,
                'created_by' => $applicant->id,
                'title' => "タスク{$i}",
                'task_type' => TaskType::Task,
                'priority' => TaskPriority::Medium,
                'status' => $status,
                'progress_rate' => $status === TaskStatus::Closed ? 100 : 50,
            ]);
        }

        return $project;
    }

    /**
     * P1：直近12か月の開始日の前日に承認（期間外）
     * P2：直近12か月の開始日の 0 時に承認。6/30 と 7/01 に計上。消費率 75%（進行中）
     * P3：今日承認（期間内）。消費率 10%（進行中）
     * P4：開発2部・完了。消費率 96.7%
     */
    private function seedProjects(): void
    {
        $this->project($this->applicant1, '開発1部 期間外の案件', 1_000_000, '2025-11-30 23:00:00', [['2026-01-10', 500_000]], [TaskStatus::InProgress]);
        $this->project($this->applicant1, '開発1部 期首の案件', 2_000_000, '2025-12-01 00:00:00', [['2026-06-30', 800_000], ['2026-07-01', 700_000]], [TaskStatus::InProgress]);
        $this->project($this->applicant2, '開発2部 今日承認の案件', 1_000_000, '2026-12-01 09:00:00', [['2026-12-01', 100_000]], [TaskStatus::Open]);
        $this->project($this->applicant2, '開発2部 完了した案件', 3_000_000, '2026-03-15 10:00:00', [['2026-04-30', 2_900_000]], [TaskStatus::Closed]);
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    private function props(User $user, string $route, array $query = []): array
    {
        $response = $this->actingAs($user)->get(route($route, $query, absolute: false));
        $response->assertOk();

        return $response->viewData('page')['props'];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<int, mixed>>
     */
    private function departmentValues(array $rows): array
    {
        return array_map(
            static fn (array $row): array => [$row['name'], $row['count'], $row['budget'], $row['actual'], $row['rate'], $row['alertCount']],
            $rows,
        );
    }

    public function test_department_analysis_uses_projects_approved_within_the_period(): void
    {
        $this->seedProjects();

        // T-P3：開始日の 0 時と今日の承認を含み、開始日の前日の承認を含まない
        $props = $this->props($this->hq, 'dashboard.departments');
        $this->assertSame('departments', $props['mode']);
        $this->assertSame('2025/12〜2026/12', $props['period']['label']);
        $this->assertSame(['count' => 3, 'budget' => 6_000_000.0, 'actual' => 4_500_000.0, 'rate' => 75.0, 'alertCount' => 1], $props['summary']);
        $this->assertSame([
            ['開発1部', 1, 2_000_000.0, 1_500_000.0, 75.0, 1],
            ['開発2部', 2, 4_000_000.0, 3_000_000.0, 75.0, 0],
            ['開発3部', 0, 0.0, 0.0, 0.0, 0],
        ], $this->departmentValues($props['rows']));
        $this->assertSame([true, true, true], array_column($props['rows'], 'drillable'));

        $all = $this->props($this->hq, 'dashboard.departments', ['period' => 'all']);
        $this->assertSame(4, $all['summary']['count']);
    }

    public function test_actuals_are_summed_up_to_the_end_of_the_period(): void
    {
        $this->seedProjects();

        // T-P4：6/30 の計上は含み、7/01 の計上は含まない
        $props = $this->props($this->hq, 'dashboard.departments', [
            'period' => 'custom', 'from' => '2025-12', 'to' => '2026-06', 'department' => $this->dev1->id,
        ]);

        $this->assertSame('projects', $props['mode']);
        $this->assertSame('開発1部', $props['scopeLabel']);
        $this->assertSame([['開発1部 期首の案件', 2_000_000.0, 800_000.0, 40.0]], array_map(
            static fn (array $row): array => [$row['title'], $row['budget'], $row['actual'], $row['rate']],
            $props['rows'],
        ));
    }

    public function test_state_filter_and_alert_count(): void
    {
        $this->seedProjects();

        // T-P5：70% 以上の件数は完了を除く
        $completed = $this->props($this->hq, 'dashboard.departments', ['state' => 'completed']);
        $this->assertSame(['count' => 1, 'budget' => 3_000_000.0, 'actual' => 2_900_000.0, 'rate' => 96.7, 'alertCount' => 0], $completed['summary']);

        $active = $this->props($this->hq, 'dashboard.departments', ['state' => 'active']);
        $this->assertSame(['count' => 2, 'budget' => 3_000_000.0, 'actual' => 1_600_000.0, 'rate' => 53.3, 'alertCount' => 1], $active['summary']);
    }

    public function test_selecting_a_department_lists_projects_by_consumption_rate(): void
    {
        $this->seedProjects();

        // T-P6：消費率の高い順
        $props = $this->props($this->hq, 'dashboard.departments', ['department' => $this->dev2->id]);

        $this->assertSame('projects', $props['mode']);
        $this->assertSame(['開発2部 完了した案件', '開発2部 今日承認の案件'], array_column($props['rows'], 'title'));
        $this->assertSame([96.7, 10.0], array_column($props['rows'], 'rate'));
        $this->assertSame([true, false], array_column($props['rows'], 'isCompleted'));
        $this->assertSame(['2026-03-15', '2026-12-01'], array_column($props['rows'], 'approvedOn'));
    }

    /**
     * @param  list<array<string, mixed>>  $months
     * @param  list<string>  $keys
     * @return list<list<mixed>>
     */
    private function pick(array $months, array $keys): array
    {
        return array_map(static fn (array $row): array => array_map(static fn (string $key) => $row[$key], $keys), $months);
    }

    public function test_cumulative_trend_matches_the_dashboard_and_follows_filters(): void
    {
        $this->seedProjects();

        // T-P7：累計の値はダッシュボードの月次グラフと一致する
        $trend = $this->props($this->hq, 'dashboard.trend');
        $dashboard = $this->props($this->hq, 'dashboard');
        $this->assertSame(
            $this->pick($dashboard['budgetTrend'], ['month', 'budget', 'actual']),
            $this->pick($trend['months'], ['month', 'budget', 'actual']),
        );
        $this->assertSame([7_000_000.0, 5_000_000.0], [$trend['summary']['budget'], $trend['summary']['actual']]);
        $this->assertSame('全部門', $trend['scopeLabel']);

        $completed = $this->props($this->hq, 'dashboard.trend', ['department' => $this->dev2->id, 'state' => 'completed']);
        $this->assertSame([[3_000_000.0, 2_900_000.0]], array_values(array_unique(
            $this->pick($completed['months'], ['budget', 'actual']),
            SORT_REGULAR,
        )));
        $this->assertSame('開発2部', $completed['scopeLabel']);
        $this->assertSame($this->dev2->id, $completed['drillableDepartment']);
    }

    public function test_monthly_values_split_at_month_boundaries(): void
    {
        $this->seedProjects();

        // T-P8：6/30 の計上は6月、7/01 の計上は7月。累計は表示期間より前の分を含む
        $actuals = $this->props($this->hq, 'dashboard.trend', [
            'department' => $this->dev1->id, 'period' => 'custom', 'from' => '2026-06', 'to' => '2026-07',
        ]);
        $this->assertSame([
            ['2026/06', 3_000_000.0, 1_300_000.0, 0.0, 800_000.0],
            ['2026/07', 3_000_000.0, 2_000_000.0, 0.0, 700_000.0],
        ], $this->pick($actuals['months'], ['month', 'budget', 'actual', 'approvedInMonth', 'actualInMonth']));
        $this->assertSame(1_500_000.0, $actuals['summary']['actualInPeriod']);

        // 11/30 23:00 の承認は11月、12/01 0:00 の承認は12月
        $approvals = $this->props($this->hq, 'dashboard.trend', ['period' => 'custom', 'from' => '2025-11', 'to' => '2025-12']);
        $this->assertSame([
            ['2025/11', 1_000_000.0, 1_000_000.0],
            ['2025/12', 3_000_000.0, 2_000_000.0],
        ], $this->pick($approvals['months'], ['month', 'budget', 'approvedInMonth']));
        $this->assertSame([false, false], array_column($approvals['months'], 'isCurrent'));
    }

    public function test_number_of_months_for_each_period(): void
    {
        $this->seedProjects();

        // T-P9
        $this->assertCount(7, $this->props($this->hq, 'dashboard.trend')['months']);
        $this->assertCount(13, $this->props($this->hq, 'dashboard.trend', ['period' => 'last12'])['months']);
        $this->assertCount(9, $this->props($this->hq, 'dashboard.trend', ['period' => 'fiscal'])['months']);
        $this->assertTrue($this->props($this->hq, 'dashboard.trend')['months'][6]['isCurrent']);

        $this->actingAs($this->hq)->get(route('dashboard.trend', ['period' => 'all'], absolute: false))->assertInvalid(['period']);
    }

    public function test_dashboard_trend_department_changes_only_the_monthly_chart(): void
    {
        $this->seedProjects();

        // T-P12：部門管理者の既定は自部門。全部門を選ぶと本部管理者と同じ値になる
        $own = $this->props($this->manager1, 'dashboard');
        $all = $this->props($this->manager1, 'dashboard', ['trend_department' => 'all']);
        $hq = $this->props($this->hq, 'dashboard');

        $this->assertSame((string) $this->dev1->id, $own['trendSelection']);
        $this->assertSame('all', $all['trendSelection']);
        $this->assertSame($hq['budgetTrend'], $all['budgetTrend']);
        $this->assertNotSame($own['budgetTrend'], $all['budgetTrend']);
        $this->assertSame($own['departmentBudget'], $all['departmentBudget']);
        $this->assertSame($own['kpi'], $all['kpi']);
        $this->assertSame('2025/12〜2026/12', $all['departmentPeriod']['label']);
        $this->assertSame(['全部門', '開発1部（自部門）', '開発2部', '開発3部'], array_column($own['trendOptions'], 'label'));

        $dev2 = $this->props($this->manager1, 'dashboard', ['trend_department' => $this->dev2->id]);
        $this->assertSame([4_000_000.0, 3_000_000.0], [end($dev2['budgetTrend'])['budget'], end($dev2['budgetTrend'])['actual']]);
    }

    public function test_department_manager_sees_department_totals_but_only_own_projects(): void
    {
        $this->seedProjects();

        // T-P10：全部門の集計値。案件別の内訳は自部門だけ
        $departments = $this->props($this->manager1, 'dashboard.departments');
        $this->assertSame('departments', $departments['mode']);
        $this->assertSame(3, $departments['summary']['count']);
        $this->assertSame([true, false, false], array_column($departments['rows'], 'isOwn'));
        $this->assertSame([true, false, false], array_column($departments['rows'], 'drillable'));
        $this->assertSame([['value' => (string) $this->dev1->id, 'label' => '開発1部']], $departments['departmentOptions']);

        $own = $this->props($this->manager1, 'dashboard.departments', ['department' => $this->dev1->id]);
        $this->assertSame(['開発1部 期首の案件'], array_column($own['rows'], 'title'));

        $trend = $this->props($this->manager1, 'dashboard.trend');
        $this->assertSame((string) $this->dev1->id, $trend['filters']['department']);
        $this->assertSame('開発1部', $trend['scopeLabel']);
        $this->assertSame($this->dev1->id, $trend['drillableDepartment']);

        $other = $this->props($this->manager1, 'dashboard.trend', ['department' => $this->dev2->id]);
        $this->assertSame('開発2部', $other['scopeLabel']);
        $this->assertNull($other['drillableDepartment']);

        // T-P17：他の部門の案件名は、画面に渡す値に含まれない
        foreach ([$departments, $trend, $other, $this->props($this->manager1, 'dashboard')] as $props) {
            $json = json_encode($props, JSON_UNESCAPED_UNICODE);
            $this->assertStringNotContainsString('開発2部 完了した案件', $json);
            $this->assertStringNotContainsString('開発2部 今日承認の案件', $json);
        }
    }

    public function test_applicant_sees_only_own_projects_without_department_choices(): void
    {
        $this->seedProjects();

        // T-P11
        $departments = $this->props($this->applicant1, 'dashboard.departments');
        $this->assertSame('projects', $departments['mode']);
        $this->assertSame('担当案件', $departments['scopeLabel']);
        $this->assertSame([], $departments['departmentOptions']);
        $this->assertSame(['開発1部 期首の案件'], array_column($departments['rows'], 'title'));

        $trend = $this->props($this->applicant1, 'dashboard.trend');
        $this->assertSame([], $trend['departmentOptions']);
        $this->assertNull($trend['filters']['department']);
        $this->assertNull($trend['drillableDepartment']);
        $this->assertSame([3_000_000.0, 2_000_000.0], [$trend['summary']['budget'], $trend['summary']['actual']]);
    }

    public function test_dev_tab_open_task_filter_matches_active_projects_kpi(): void
    {
        $this->seedProjects();
        // タスクのない承認済みの案件は、進行中案件にも「未完了のタスクあり」にも含まれない
        $this->project($this->applicant1, '開発1部 タスクのない案件', 500_000, '2026-10-01 10:00:00', [], []);

        // T-P13
        foreach ([$this->hq, $this->manager1, $this->applicant1] as $user) {
            $kpi = $this->props($user, 'dashboard')['kpi']['activeProjects'];
            $list = $this->props($user, 'projects.index', ['tab' => 'dev', 'progress' => 'active']);
            $this->assertSame($kpi, $list['projects']['total']);
        }
        $this->assertSame(3, $this->props($this->hq, 'dashboard')['kpi']['activeProjects']);
    }

    public function test_values_out_of_scope_are_rejected(): void
    {
        $this->seedProjects();

        // T-P16
        $get = fn (User $user, string $route, array $query) => $this->actingAs($user)->get(route($route, $query, absolute: false));

        $get($this->manager1, 'dashboard.departments', ['department' => $this->dev2->id])->assertInvalid(['department']);
        $get($this->applicant1, 'dashboard.departments', ['department' => $this->dev1->id])->assertInvalid(['department']);
        $get($this->applicant1, 'dashboard', ['trend_department' => 'all'])->assertInvalid(['trend_department']);
        $get($this->applicant1, 'dashboard.trend', ['department' => 'all'])->assertInvalid(['department']);
        $get($this->hq, 'dashboard', ['trend_department' => '999'])->assertInvalid(['trend_department']);
        $get($this->hq, 'dashboard.departments', ['period' => 'custom', 'from' => '2026-05', 'to' => '2026-04'])->assertInvalid(['from']);
        $get($this->hq, 'dashboard.departments', ['state' => 'done'])->assertInvalid(['state']);
        $get($this->hq, 'dashboard.trend', ['mode' => 'weekly'])->assertInvalid(['mode']);
    }

    public function test_empty_results_are_reported_per_page(): void
    {
        $this->seedProjects();
        $newcomer = User::factory()->create(['department_id' => $this->dev2->id]);
        $newcomer->assignRole(Role::Applicant->value);

        // T-P18
        $departments = $this->props($newcomer, 'dashboard.departments');
        $this->assertSame(0, $departments['summary']['count']);
        $this->assertSame([], $departments['rows']);

        $trend = $this->props($newcomer, 'dashboard.trend');
        $this->assertTrue($trend['empty']);
        $this->assertSame([0.0], array_values(array_unique(array_column($trend['months'], 'budget'))));

        $old = $this->props($this->hq, 'dashboard.departments', ['period' => 'custom', 'from' => '2024-01', 'to' => '2024-02']);
        $this->assertSame(0, $old['summary']['count']);
        $this->assertSame([0, 0, 0], array_column($old['rows'], 'count'));
    }
}
