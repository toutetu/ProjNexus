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
 * ダッシュボードの集計（設計 02-aggregation.md の11章 T-A1〜T-A10、T-A12）。
 */
class DashboardAggregationTest extends TestCase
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
     * @param  list<array{0: TaskStatus, 1: int}>  $tasks  [状態, 進捗率]
     */
    private function project(
        User $applicant,
        int $budget,
        string $approvedAt,
        array $entries = [],
        array $tasks = [[TaskStatus::InProgress, 50]],
        ?int $actual = null,
    ): Project {
        $project = Project::query()->create([
            'title' => '集計の検証 '.uniqid(),
            'applicant_id' => $applicant->id,
            'department_id' => $applicant->department_id,
            'primary_assignee_id' => $applicant->id,
            'status' => ProjectStatus::Approved,
            'estimated_amount' => $budget,
            'budget_amount' => $budget,
            'actual_amount' => $actual ?? array_sum(array_column($entries, 1)),
            'approved_at' => $approvedAt,
            'revision' => 1,
        ]);

        foreach ($entries as [$date, $amount]) {
            BudgetActual::query()->create(['project_id' => $project->id, 'amount' => $amount, 'applied_on' => $date]);
        }

        foreach ($tasks as $i => [$status, $progress]) {
            ProjectWorkItem::query()->create([
                'project_id' => $project->id,
                'created_by' => $applicant->id,
                'title' => "タスク{$i}",
                'task_type' => TaskType::Task,
                'priority' => TaskPriority::Medium,
                'status' => $status,
                'progress_rate' => $progress,
            ]);
        }

        return $project;
    }

    /**
     * @return array<string, mixed>
     */
    private function dashboardProps(User $user): array
    {
        $response = $this->actingAs($user)->get(route('dashboard', absolute: false));
        $response->assertOk();

        return $response->viewData('page')['props'];
    }

    /**
     * 部門別グラフの値（部門名、予算、実績）だけを取り出す。
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array{name: string, budget: float, actual: float}>
     */
    private function budgetValues(array $rows): array
    {
        return array_map(static fn (array $row): array => [
            'name' => $row['name'],
            'budget' => $row['budget'],
            'actual' => $row['actual'],
        ], $rows);
    }

    private function seedTrendProjects(): void
    {
        // 開発1部・進行中：表示期間より前の承認と実績、6/30 と 7/01 の境界
        $this->project($this->applicant1, 1_000_000, '2026-03-10 16:00:00', [
            ['2026-04-20', 200_000],
            ['2026-06-30', 100_000],
            ['2026-07-01', 50_000],
        ]);
        // 開発1部・完了：11/30 23:00 の承認は11月、12/01 の計上は今月
        $this->project($this->applicant1, 2_000_000, '2026-11-30 23:00:00', [
            ['2026-12-01', 300_000],
        ], [[TaskStatus::Closed, 100]]);
        // 開発2部・進行中
        $this->project($this->applicant2, 500_000, '2026-08-15 16:00:00', [
            ['2026-08-31', 400_000],
        ], [[TaskStatus::Open, 0]]);
    }

    public function test_hq_sees_all_departments_and_cumulative_trend(): void
    {
        $this->seedTrendProjects();

        $props = $this->dashboardProps($this->hq);

        $this->assertFalse($props['departmentEmpty']);
        $this->assertFalse($props['trendEmpty']);
        $this->assertSame('全部門の状況', $props['scopeLabel']);
        $this->assertSame('all', $props['departmentScope']);
        $this->assertSame('all', $props['trendSelection']);
        $this->assertSame([true, true, true], array_column($props['departmentBudget'], 'drillable'));
        $this->assertSame([false, false, false], array_column($props['departmentBudget'], 'isOwn'));
        $this->assertSame([
            ['name' => '開発1部', 'budget' => 3_000_000.0, 'actual' => 650_000.0],
            ['name' => '開発2部', 'budget' => 500_000.0, 'actual' => 400_000.0],
            ['name' => '開発3部', 'budget' => 0.0, 'actual' => 0.0],
        ], $this->budgetValues($props['departmentBudget']));

        $this->assertSame([
            ['month' => '2026/06', 'budget' => 1_000_000.0, 'actual' => 300_000.0],
            ['month' => '2026/07', 'budget' => 1_000_000.0, 'actual' => 350_000.0],
            ['month' => '2026/08', 'budget' => 1_500_000.0, 'actual' => 750_000.0],
            ['month' => '2026/09', 'budget' => 1_500_000.0, 'actual' => 750_000.0],
            ['month' => '2026/10', 'budget' => 1_500_000.0, 'actual' => 750_000.0],
            ['month' => '2026/11', 'budget' => 3_500_000.0, 'actual' => 750_000.0],
            ['month' => '2026/12', 'budget' => 3_500_000.0, 'actual' => 1_050_000.0],
        ], $props['budgetTrend']);

        // 最新の点は、予算対象の予算額・実績額の合計と一致する
        $this->assertSame(30.0, $props['kpi']['budgetConsumptionRate']);
        $this->assertSame(2, $props['kpi']['activeProjects']);
    }

    public function test_department_manager_sees_department_totals_and_applicant_sees_own_scope(): void
    {
        $this->seedTrendProjects();

        // 部門管理者：部門別グラフは全部門の集計値。月次グラフの既定は自部門
        $manager = $this->dashboardProps($this->manager1);
        $this->assertSame('開発1部の状況', $manager['scopeLabel']);
        $this->assertSame('all', $manager['departmentScope']);
        $this->assertSame([
            ['name' => '開発1部', 'budget' => 3_000_000.0, 'actual' => 650_000.0],
            ['name' => '開発2部', 'budget' => 500_000.0, 'actual' => 400_000.0],
            ['name' => '開発3部', 'budget' => 0.0, 'actual' => 0.0],
        ], $this->budgetValues($manager['departmentBudget']));
        $this->assertSame([true, false, false], array_column($manager['departmentBudget'], 'isOwn'));
        $this->assertSame([true, false, false], array_column($manager['departmentBudget'], 'drillable'));
        $this->assertSame((string) $this->dev1->id, $manager['trendSelection']);
        $this->assertSame(
            [300_000.0, 350_000.0, 350_000.0, 350_000.0, 350_000.0, 350_000.0, 650_000.0],
            array_column($manager['budgetTrend'], 'actual'),
        );

        $applicant = $this->dashboardProps($this->applicant2);
        $this->assertSame('担当案件の状況', $applicant['scopeLabel']);
        $this->assertSame('own', $applicant['departmentScope']);
        $this->assertSame([['name' => '開発2部', 'budget' => 500_000.0, 'actual' => 400_000.0]], $this->budgetValues($applicant['departmentBudget']));
        $this->assertSame([], $applicant['trendOptions']);
        $this->assertNull($applicant['trendSelection']);
        $this->assertSame(
            [0.0, 0.0, 500_000.0, 500_000.0, 500_000.0, 500_000.0, 500_000.0],
            array_column($applicant['budgetTrend'], 'budget'),
        );
    }

    public function test_alerts_exclude_completed_projects_and_compare_without_integer_division(): void
    {
        // 金額は整数で保存する（SQLite では整数どうしの割り算が切り捨てになる）
        $rate70 = $this->project($this->applicant1, 1_000_000, '2026-09-01 16:00:00', actual: 700_000);
        $this->project($this->applicant1, 1_000_000, '2026-09-01 16:00:00', actual: 699_000);
        $rate78 = $this->project($this->applicant1, 4_800_000, '2026-09-01 16:00:00', actual: 3_744_000);
        $this->project($this->applicant1, 1_000_000, '2026-09-01 16:00:00', tasks: [[TaskStatus::Closed, 100]], actual: 1_080_000);
        $noTasks = $this->project($this->applicant1, 1_000_000, '2026-09-01 16:00:00', tasks: [], actual: 900_000);

        $props = $this->dashboardProps($this->hq);

        $this->assertSame(
            [[$noTasks->id, 90.0], [$rate78->id, 78.0], [$rate70->id, 70.0]],
            array_map(fn (array $row) => [$row['id'], $row['consumptionRate']], $props['budgetAlerts']),
        );
    }

    public function test_alerts_are_limited_to_five_rows(): void
    {
        foreach ([71, 75, 80, 85, 90, 95] as $percent) {
            $this->project($this->applicant1, 1_000_000, '2026-09-01 16:00:00', actual: $percent * 10_000);
        }

        $rates = array_column($this->dashboardProps($this->hq)['budgetAlerts'], 'consumptionRate');

        $this->assertSame([95.0, 90.0, 85.0, 80.0, 75.0], $rates);
    }

    public function test_average_progress_uses_active_projects_only(): void
    {
        $this->project($this->applicant1, 1_000_000, '2026-09-01 16:00:00', tasks: [
            [TaskStatus::InProgress, 20],
            [TaskStatus::Open, 40],
        ]);
        $this->project($this->applicant1, 1_000_000, '2026-09-01 16:00:00', tasks: [
            [TaskStatus::Closed, 100],
            [TaskStatus::Closed, 100],
        ]);

        $this->assertSame(30.0, $this->dashboardProps($this->hq)['kpi']['averageProgressRate']);
    }

    public function test_user_without_approved_projects_gets_empty_state(): void
    {
        $this->seedTrendProjects();
        $newcomer = User::factory()->create(['department_id' => $this->dev2->id]);
        $newcomer->assignRole(Role::Applicant->value);

        $props = $this->dashboardProps($newcomer);

        $this->assertTrue($props['departmentEmpty']);
        $this->assertTrue($props['trendEmpty']);
        $this->assertSame([], $props['departmentBudget']);
        $this->assertCount(7, $props['budgetTrend']);
        $this->assertSame([0.0], array_values(array_unique(array_merge(
            array_column($props['budgetTrend'], 'budget'),
            array_column($props['budgetTrend'], 'actual'),
        ))));
        $this->assertSame([], $props['budgetAlerts']);
        $this->assertSame(0.0, $props['kpi']['budgetConsumptionRate']);
    }
}
