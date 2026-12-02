<?php

namespace Tests\Feature;

use App\Enums\ProjectStatus;
use App\Enums\Role;
use App\Http\Controllers\ProjectController;
use App\Models\Department;
use App\Models\Project;
use App\Models\User;
use Database\Seeders\DepartmentSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 案件一覧の表示件数（設計 06-one-screen-layout.md の10章）。
 * 既定は5件。利用者が選んだ件数は覚えておき、次からはその件数で表示する。
 */
class ProjectListPerPageTest extends TestCase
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

        for ($i = 1; $i <= 12; $i++) {
            Project::query()->create([
                'title' => "案件{$i}",
                'applicant_id' => $applicant->id,
                'department_id' => $department->id,
                'primary_assignee_id' => $applicant->id,
                'status' => ProjectStatus::Approved,
                'estimated_amount' => 1_000_000,
                'budget_amount' => 1_000_000,
                'actual_amount' => 0,
                'approved_at' => now(),
                'revision' => 1,
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    private function listProps(array $query): array
    {
        $response = $this->actingAs($this->hq)->get(route('projects.index', $query, absolute: false));
        $response->assertOk();

        return $response->viewData('page')['props'];
    }

    public function test_each_tab_shows_five_projects_per_page_by_default(): void
    {
        foreach (['approval', 'dev', 'budget'] as $tab) {
            $props = $this->listProps(['tab' => $tab]);

            $this->assertSame(ProjectController::DEFAULT_PER_PAGE, $props['perPage'], $tab);
            $this->assertSame(ProjectController::PER_PAGE_OPTIONS, $props['perPageOptions'], $tab);
            $this->assertCount(5, $props['projects']['data'], $tab);
            $this->assertSame(12, $props['projects']['total'], $tab);
            $this->assertSame(3, $props['projects']['last_page'], $tab);
        }
    }

    public function test_selected_count_is_used_and_remembered(): void
    {
        $props = $this->listProps(['tab' => 'dev', 'per_page' => 10]);
        $this->assertSame(10, $props['perPage']);
        $this->assertCount(10, $props['projects']['data']);

        // 表示件数を指定しない次の表示（ほかのタブを含む）でも、選んだ件数のままにする
        $next = $this->listProps(['tab' => 'budget']);
        $this->assertSame(10, $next['perPage']);
        $this->assertCount(10, $next['projects']['data']);

        $back = $this->listProps(['tab' => 'budget', 'per_page' => 5]);
        $this->assertSame(5, $back['perPage']);
        $this->assertCount(5, $back['projects']['data']);
    }

    public function test_only_roles_that_can_apply_see_the_new_application_button(): void
    {
        $this->assertFalse($this->listProps(['tab' => 'approval'])['canCreate']);

        $department = Department::query()->where('name', '開発1部')->firstOrFail();
        foreach ([Role::Applicant, Role::DeptManager] as $role) {
            $user = User::factory()->create(['department_id' => $department->id]);
            $user->assignRole($role->value);

            $response = $this->actingAs($user)->get(route('projects.index', ['tab' => 'approval'], absolute: false));
            $response->assertOk();
            $this->assertTrue($response->viewData('page')['props']['canCreate'], $role->value);
        }
    }

    public function test_count_outside_the_options_is_rejected(): void
    {
        $response = $this->actingAs($this->hq)->get(route('projects.index', ['tab' => 'dev', 'per_page' => 7], absolute: false));

        $response->assertSessionHasErrors('per_page');
    }
}
