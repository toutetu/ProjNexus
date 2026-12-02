<?php

namespace Tests\Feature;

use App\Enums\ProjectStatus;
use App\Enums\Role;
use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Models\Department;
use App\Models\Project;
use App\Models\ProjectWorkItem;
use App\Models\User;
use Database\Seeders\DepartmentSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 予算一覧の「状況」「70%以上」の絞り込み、要注意案件の件数、完了の表示（設計 02-aggregation.md の7章、T-A11）。
 */
class ProjectBudgetTabStateTest extends TestCase
{
    use RefreshDatabase;

    private User $hq;

    /** @var array<string, int> */
    private array $ids = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([DepartmentSeeder::class, RolePermissionSeeder::class]);

        $dept = Department::query()->where('name', '開発1部')->firstOrFail();
        $this->hq = User::factory()->create();
        $this->hq->assignRole(Role::HqManager->value);
        $applicant = User::factory()->create(['department_id' => $dept->id]);
        $applicant->assignRole(Role::Applicant->value);

        // [予算, 実績, タスクの状態]
        $definitions = [
            'active_90' => [1_000_000, 900_000, [TaskStatus::InProgress, TaskStatus::Closed]],
            'active_72' => [1_000_000, 720_000, [TaskStatus::Open]],
            'active_50' => [1_000_000, 500_000, [TaskStatus::Resolved]],
            'completed_97' => [1_000_000, 970_000, [TaskStatus::Closed, TaskStatus::Closed]],
            'no_tasks_88' => [1_000_000, 880_000, []],
        ];

        foreach ($definitions as $key => [$budget, $actual, $statuses]) {
            $project = Project::query()->create([
                'title' => "予算タブの検証 {$key}",
                'applicant_id' => $applicant->id,
                'department_id' => $dept->id,
                'primary_assignee_id' => $applicant->id,
                'status' => ProjectStatus::Approved,
                'estimated_amount' => $budget,
                'budget_amount' => $budget,
                'actual_amount' => $actual,
                'approved_at' => now()->subMonths(3),
                'revision' => 1,
            ]);
            foreach ($statuses as $i => $status) {
                ProjectWorkItem::query()->create([
                    'project_id' => $project->id,
                    'created_by' => $applicant->id,
                    'title' => "タスク{$i}",
                    'task_type' => TaskType::Task,
                    'priority' => TaskPriority::Medium,
                    'status' => $status,
                    'progress_rate' => $status === TaskStatus::Closed ? 100 : 0,
                ]);
            }
            $this->ids[$key] = $project->id;
        }
    }

    /**
     * @param  array<string, string>  $query
     * @return array<string, mixed>
     */
    private function budgetProps(array $query = []): array
    {
        $response = $this->actingAs($this->hq)->get(
            route('projects.index', ['tab' => 'budget', ...$query], absolute: false),
        );
        $response->assertOk();

        return $response->viewData('page')['props'];
    }

    /**
     * @param  array<string, mixed>  $props
     * @return list<int>
     */
    private function ids(array $props): array
    {
        $ids = collect($props['projects']['data'])->pluck('id')->sort()->values()->all();

        return array_map('intval', $ids);
    }

    /**
     * @param  list<string>  $keys
     * @return list<int>
     */
    private function expected(array $keys): array
    {
        $ids = array_map(fn (string $key) => $this->ids[$key], $keys);
        sort($ids);

        return $ids;
    }

    public function test_state_filter_separates_active_and_completed(): void
    {
        $active = $this->budgetProps(['state' => 'active']);
        $this->assertSame($this->expected(['active_90', 'active_72', 'active_50', 'no_tasks_88']), $this->ids($active));
        $this->assertSame('active', $active['state']);

        $completed = $this->budgetProps(['state' => 'completed']);
        $this->assertSame($this->expected(['completed_97']), $this->ids($completed));
    }

    public function test_alert_band_matches_dashboard_condition(): void
    {
        $props = $this->budgetProps(['consumption' => 'alert', 'state' => 'active']);

        $this->assertSame($this->expected(['active_90', 'active_72', 'no_tasks_88']), $this->ids($props));
    }

    public function test_warning_count_excludes_completed_projects(): void
    {
        $summary = $this->budgetProps()['budgetSummary'];

        // 86% 以上は active_90・completed_97・no_tasks_88。完了を除いて 2 件
        $this->assertSame(2, $summary['warningCount']);
        $this->assertSame(5_000_000.0, (float) $summary['budgetTotal']);
    }

    public function test_rows_carry_completed_flag(): void
    {
        $rows = collect($this->budgetProps()['projects']['data'])->keyBy('id');

        foreach ($this->ids as $key => $id) {
            $this->assertSame(str_starts_with($key, 'completed'), $rows[$id]['isCompleted'], $key);
        }
    }

    public function test_invalid_state_is_rejected(): void
    {
        $this->actingAs($this->hq)
            ->get(route('projects.index', ['tab' => 'budget', 'state' => 'unknown'], absolute: false))
            ->assertSessionHasErrors('state');
    }
}
