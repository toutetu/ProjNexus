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
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * 案件一覧（開発タブ）の進捗の絞り込み。
 *
 * 一覧の件数も数えるため、SQLite と MySQL のどちらでもエラーにならないことを確かめる。
 */
class ProjectProgressFilterTest extends TestCase
{
    use RefreshDatabase;

    private User $hq;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([DepartmentSeeder::class, RolePermissionSeeder::class]);

        $this->hq = User::factory()->create();
        $this->hq->assignRole(Role::HqManager->value);

        $department = Department::query()->where('name', '開発1部')->firstOrFail();
        $applicant = User::factory()->create(['department_id' => $department->id]);
        $applicant->assignRole(Role::Applicant->value);

        $open = TaskStatus::Open;
        $closed = TaskStatus::Closed;

        $this->project($applicant, 'タスクなし', []);
        $this->project($applicant, '未着手のタスクだけ', [$open, $open]);
        $this->project($applicant, '確認待ちと未着手', [TaskStatus::Resolved, $open]);
        $this->project($applicant, '進行中と未着手', [TaskStatus::InProgress, $open]);
        $this->project($applicant, '完了率50%', [$closed, $open]);
        $this->project($applicant, '完了率89%', [...array_fill(0, 8, $closed), $open]);
        $this->project($applicant, '完了率90%', [...array_fill(0, 9, $closed), $open]);
        $this->project($applicant, 'すべて完了', [$closed, $closed, $closed]);
    }

    /**
     * @param  list<TaskStatus>  $tasks
     */
    private function project(User $applicant, string $title, array $tasks): void
    {
        $project = Project::query()->create([
            'title' => $title,
            'applicant_id' => $applicant->id,
            'department_id' => $applicant->department_id,
            'primary_assignee_id' => $applicant->id,
            'status' => ProjectStatus::Approved,
            'estimated_amount' => 1_000_000,
            'budget_amount' => 1_000_000,
            'actual_amount' => 0,
            'approved_at' => now(),
            'revision' => 1,
        ]);

        foreach ($tasks as $i => $status) {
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
    }

    /**
     * @return array<string, array{0: string|null, 1: list<string>}>
     */
    public static function progressFilters(): array
    {
        return [
            'すべて' => [null, ['タスクなし', '未着手のタスクだけ', '確認待ちと未着手', '進行中と未着手', '完了率50%', '完了率89%', '完了率90%', 'すべて完了']],
            '未完了のタスクあり' => ['active', ['未着手のタスクだけ', '確認待ちと未着手', '進行中と未着手', '完了率50%', '完了率89%', '完了率90%']],
            '未着手' => ['not_started', ['タスクなし', '未着手のタスクだけ', '確認待ちと未着手']],
            '進行中' => ['in_progress', ['進行中と未着手', '完了率50%', '完了率89%', '完了率90%']],
            '完了間近' => ['completing', ['完了率90%']],
            '完了' => ['completed', ['すべて完了']],
        ];
    }

    /**
     * @param  list<string>  $expected
     */
    #[DataProvider('progressFilters')]
    public function test_progress_filter_lists_matching_projects(?string $progress, array $expected): void
    {
        $query = $progress === null ? ['tab' => 'dev'] : ['tab' => 'dev', 'progress' => $progress];

        $response = $this->actingAs($this->hq)->get(route('projects.index', $query, absolute: false));

        $response->assertOk();
        $projects = $response->viewData('page')['props']['projects'];
        $titles = array_column($projects['data'], 'title');
        sort($titles);
        sort($expected);
        $this->assertSame($expected, $titles);
        $this->assertSame(count($expected), $projects['total']);
    }
}
