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
 * 案件一覧（開発タブ）の進捗の区分と絞り込み（設計 05-analysis-pages.md の15章。15.6 の T-B1〜T-B4、T-B7）。
 *
 * 絞り込みは一覧の件数も数えるため、SQLite と MySQL のどちらでもエラーにならないことも確かめる。
 */
class ProjectProgressFilterTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 案件名 => [タスクの件数, 完了の件数, 未完了のタスクのうち1件の状態, 進捗率, 区分]
     * 未完了のタスクの残りは未着手（open）にする。
     */
    private const PROJECTS = [
        'タスクなし' => [0, 0, TaskStatus::Open, 0, 'not_started'],
        '未着手のタスクだけ' => [2, 0, TaskStatus::Open, 0, 'not_started'],
        '進行中のタスクあり・完了なし' => [2, 0, TaskStatus::InProgress, 0, 'not_started'],
        '確認待ちのタスクあり・完了なし' => [2, 0, TaskStatus::Resolved, 0, 'not_started'],
        '完了 1/201' => [201, 1, TaskStatus::Open, 1, 'in_progress'],
        '完了 1/2' => [2, 1, TaskStatus::InProgress, 50, 'in_progress'],
        '完了 23/40' => [40, 23, TaskStatus::Open, 58, 'in_progress'],
        '完了 17/19' => [19, 17, TaskStatus::Open, 89, 'in_progress'],
        '完了 43/48' => [48, 43, TaskStatus::Open, 90, 'completing'],
        '完了 179/200' => [200, 179, TaskStatus::Open, 90, 'completing'],
        '完了 9/10' => [10, 9, TaskStatus::Resolved, 90, 'completing'],
        '完了 199/200' => [200, 199, TaskStatus::InProgress, 99, 'completing'],
        '完了 3/3' => [3, 3, TaskStatus::Open, 100, 'completed'],
    ];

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

        foreach (self::PROJECTS as $title => [$taskCount, $closedCount, $openStatus]) {
            $this->project($applicant, $title, $taskCount, $closedCount, $openStatus);
        }
    }

    private function project(User $applicant, string $title, int $taskCount, int $closedCount, TaskStatus $openStatus): void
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

        $rows = [];
        for ($i = 0; $i < $taskCount; $i++) {
            $status = match (true) {
                $i < $closedCount => TaskStatus::Closed,
                $i === $closedCount => $openStatus,
                default => TaskStatus::Open,
            };
            $rows[] = [
                'project_id' => $project->id,
                'created_by' => $applicant->id,
                'title' => "タスク{$i}",
                'task_type' => TaskType::Task->value,
                'priority' => TaskPriority::Medium->value,
                'status' => $status->value,
                'progress_rate' => $status === TaskStatus::Closed ? 100 : 0,
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }

        foreach (array_chunk($rows, 100) as $chunk) {
            ProjectWorkItem::query()->insert($chunk);
        }
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    private function devList(array $query = []): array
    {
        // 案件をすべて1ページに表示するため、表示件数を最大にする（既定は5件）
        $response = $this->actingAs($this->hq)->get(route('projects.index', ['tab' => 'dev', 'per_page' => 50, ...$query], absolute: false));
        $response->assertOk();

        return $response->viewData('page')['props']['projects'];
    }

    /**
     * @param  array<string, mixed>  $projects
     * @return list<string>
     */
    private function titles(array $projects): array
    {
        $titles = array_column($projects['data'], 'title');
        sort($titles);

        return $titles;
    }

    /**
     * @return list<string>
     */
    private function expectedTitles(callable $filter): array
    {
        $titles = array_keys(array_filter(self::PROJECTS, $filter));
        sort($titles);

        return $titles;
    }

    public function test_rows_carry_the_progress_rate_and_band_of_the_definition(): void
    {
        $projects = $this->devList();

        $this->assertSame(count(self::PROJECTS), $projects['total']);
        $this->assertCount(count(self::PROJECTS), $projects['data']);

        $rows = array_column($projects['data'], null, 'title');
        foreach (self::PROJECTS as $title => [$taskCount, $closedCount, , $rate, $band]) {
            $this->assertSame(
                [$taskCount, $closedCount, $rate, $band],
                [$rows[$title]['taskCount'], $rows[$title]['closedTaskCount'], $rows[$title]['progressRate'], $rows[$title]['progressBand']],
                $title,
            );
        }
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function bands(): array
    {
        return [
            '未着手' => ['not_started'],
            '進行中' => ['in_progress'],
            '完了間近' => ['completing'],
            '完了' => ['completed'],
        ];
    }

    #[DataProvider('bands')]
    public function test_progress_filter_lists_the_projects_of_the_band(string $band): void
    {
        $projects = $this->devList(['progress' => $band]);

        $expected = $this->expectedTitles(static fn (array $project): bool => $project[4] === $band);
        $this->assertNotEmpty($expected);
        $this->assertSame($expected, $this->titles($projects));
        $this->assertSame(count($expected), $projects['total']);
    }

    public function test_band_filters_split_the_list_by_the_band_of_each_row(): void
    {
        $all = $this->devList();
        $listed = [];

        foreach (Project::PROGRESS_BANDS as $band) {
            $rowsOfBand = array_filter($all['data'], static fn (array $row): bool => $row['progressBand'] === $band);
            $expected = array_column($rowsOfBand, 'title');
            sort($expected);

            $filtered = $this->titles($this->devList(['progress' => $band]));
            $this->assertSame($expected, $filtered, $band);
            $listed = [...$listed, ...$filtered];
        }

        // 4つの絞り込みの結果は重ならず、合わせるとすべての案件になる
        sort($listed);
        $this->assertSame($this->titles($all), $listed);
    }

    public function test_active_filter_lists_projects_with_an_unfinished_task(): void
    {
        $projects = $this->devList(['progress' => 'active']);

        $expected = $this->expectedTitles(static fn (array $project): bool => $project[1] < $project[0]);
        $this->assertCount(11, $expected);
        $this->assertSame($expected, $this->titles($projects));
        $this->assertSame(11, $projects['total']);
    }

    public function test_detail_page_shows_the_same_progress_rate_as_the_list(): void
    {
        $ids = Project::query()->pluck('id', 'title');

        foreach (self::PROJECTS as $title => [, , , $rate]) {
            $response = $this->actingAs($this->hq)->get(route('projects.show', $ids[$title], absolute: false));
            $response->assertOk();
            $this->assertSame($rate, $response->viewData('page')['props']['project']['progressRate'], $title);
        }
    }

    public function test_other_tabs_do_not_carry_progress_values(): void
    {
        $response = $this->actingAs($this->hq)->get(route('projects.index', ['tab' => 'budget'], absolute: false));
        $response->assertOk();

        foreach ($response->viewData('page')['props']['projects']['data'] as $row) {
            $this->assertNull($row['progressRate']);
            $this->assertNull($row['progressBand']);
        }
    }

    public function test_unknown_progress_value_is_rejected(): void
    {
        $response = $this->actingAs($this->hq)->get(route('projects.index', ['tab' => 'dev', 'progress' => 'unknown'], absolute: false));

        $response->assertSessionHasErrors('progress');
    }
}
