<?php

namespace Tests\Feature;

use App\Enums\BudgetActualSource;
use App\Enums\ProjectStatus;
use App\Enums\Role;
use App\Models\BudgetActual;
use App\Models\Department;
use App\Models\Project;
use App\Models\ProjectBudgetHistory;
use App\Models\User;
use App\Services\BudgetActualService;
use Database\Seeders\DepartmentSeeder;
use Database\Seeders\RolePermissionSeeder;
use DomainException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * 実績明細の登録と合計の一致（設計 01-database-design.md の14章 T-D1〜T-D7、T-D9）。
 */
class BudgetActualServiceTest extends TestCase
{
    use RefreshDatabase;

    private Department $dept;

    private User $assignee;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([DepartmentSeeder::class, RolePermissionSeeder::class]);

        $this->dept = Department::query()->where('name', '開発1部')->firstOrFail();
        $this->assignee = User::factory()->create(['department_id' => $this->dept->id]);
        $this->assignee->assignRole(Role::Applicant->value);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function project(array $attributes = []): Project
    {
        return Project::query()->create(array_merge([
            'title' => '実績明細の検証',
            'applicant_id' => $this->assignee->id,
            'department_id' => $this->dept->id,
            'primary_assignee_id' => $this->assignee->id,
            'status' => ProjectStatus::Approved,
            'estimated_amount' => 1_000_000,
            'budget_amount' => 1_000_000,
            'actual_amount' => 0,
            'approved_at' => '2026-10-01 16:00:00',
            'revision' => 1,
        ], $attributes));
    }

    private function inputTotal(Project $project, int $total): void
    {
        $this->actingAs($this->assignee)
            ->put(route('projects.budget.update', $project, absolute: false), [
                'actual_amount' => $total,
                'source' => 'show-budget',
            ])
            ->assertRedirect(route('projects.show', ['project' => $project->id, 'detailTab' => 'budget'], absolute: false))
            ->assertSessionHas('success', '予算実績を更新しました。');
    }

    public function test_total_input_records_difference_entries_and_keeps_total_in_sync(): void
    {
        $project = $this->project();

        Carbon::setTestNow('2026-10-25 15:00:00');
        $this->inputTotal($project, 300_000);
        Carbon::setTestNow('2026-11-25 15:00:00');
        $this->inputTotal($project, 450_000);

        $entries = BudgetActual::query()->where('project_id', $project->id)->orderBy('id')->get();
        $this->assertSame([300000.0, 150000.0], $entries->map(fn (BudgetActual $e) => (float) $e->amount)->all());
        $this->assertSame(['2026-10-25', '2026-11-25'], $entries->map(fn (BudgetActual $e) => $e->applied_on->toDateString())->all());
        $this->assertSame([BudgetActualSource::Manual], $entries->pluck('source')->unique()->values()->all());
        $this->assertSame([$this->assignee->id], $entries->pluck('created_by')->unique()->values()->all());
        $this->assertSame([BudgetActualService::MANUAL_DESCRIPTION], $entries->pluck('description')->unique()->values()->all());
        $this->assertNull($entries->first()->external_id);

        $this->assertEqualsWithDelta(450_000, (float) $project->fresh()->actual_amount, 0.001);

        // 累計額の変更履歴は現行どおり（変更前・変更後・利用者）
        $histories = ProjectBudgetHistory::query()->where('project_id', $project->id)->orderBy('id')->get();
        $this->assertSame([[0, 300000], [300000, 450000]], $histories->map(fn ($h) => [(int) $h->old_actual_amount, (int) $h->new_actual_amount])->all());
        $this->assertSame([$this->assignee->id], $histories->pluck('user_id')->unique()->values()->all());
    }

    public function test_same_total_does_not_add_entries_or_histories(): void
    {
        $project = $this->project();
        $this->inputTotal($project, 200_000);
        $this->inputTotal($project, 200_000);

        $this->assertSame(1, BudgetActual::query()->where('project_id', $project->id)->count());
        $this->assertSame(1, ProjectBudgetHistory::query()->where('project_id', $project->id)->count());
    }

    public function test_lower_total_records_negative_entry(): void
    {
        $project = $this->project();
        $this->inputTotal($project, 500_000);
        $this->inputTotal($project, 420_000);

        $amounts = BudgetActual::query()->where('project_id', $project->id)->orderBy('id')->pluck('amount')->map(fn ($a) => (float) $a)->all();
        $this->assertSame([500000.0, -80000.0], $amounts);
        $this->assertEqualsWithDelta(420_000, (float) $project->fresh()->actual_amount, 0.001);
    }

    public function test_service_rejects_projects_that_cannot_hold_actuals(): void
    {
        $service = app(BudgetActualService::class);

        foreach ([
            ['status' => ProjectStatus::PendingHq, 'budget_amount' => null, 'approved_at' => null],
            ['status' => ProjectStatus::Approved, 'budget_amount' => null],
        ] as $attributes) {
            $project = $this->project($attributes);
            try {
                $service->recordManualTotal($project, 100_000, $this->assignee);
                $this->fail('例外が発生しなかった: '.json_encode($attributes));
            } catch (DomainException) {
                $this->assertSame(0, BudgetActual::query()->where('project_id', $project->id)->count());
            }
        }
    }

    public function test_service_rejects_future_manual_entries(): void
    {
        Carbon::setTestNow('2026-11-25 10:00:00');
        $project = $this->project();

        $this->expectException(DomainException::class);
        app(BudgetActualService::class)->recordManualTotal($project, 100_000, $this->assignee, Carbon::parse('2026-11-26 09:00:00'));
    }

    public function test_service_can_replay_a_past_input(): void
    {
        Carbon::setTestNow('2026-12-01 10:00:00');
        $project = $this->project();

        app(BudgetActualService::class)->recordManualTotal($project, 250_000, $this->assignee, Carbon::parse('2026-10-25 15:00:00'));

        $entry = BudgetActual::query()->where('project_id', $project->id)->sole();
        $this->assertSame('2026-10-25', $entry->applied_on->toDateString());
        $this->assertSame('2026-10-25 15:00:00', $entry->created_at->format('Y-m-d H:i:s'));
        $history = ProjectBudgetHistory::query()->where('project_id', $project->id)->sole();
        $this->assertSame('2026-10-25 15:00:00', $history->created_at->format('Y-m-d H:i:s'));
    }

    public function test_external_entries_are_unique_per_source(): void
    {
        $project = $this->project();
        $attributes = [
            'project_id' => $project->id,
            'amount' => 10_000,
            'applied_on' => '2026-11-01',
            'source' => BudgetActualSource::Accounting,
            'external_id' => 'JV-0001',
        ];
        BudgetActual::query()->create($attributes);

        // 手入力（external_id が NULL）は何件あってもよい
        BudgetActual::query()->create(['project_id' => $project->id, 'amount' => 1, 'applied_on' => '2026-11-01']);
        BudgetActual::query()->create(['project_id' => $project->id, 'amount' => 1, 'applied_on' => '2026-11-01']);

        $this->expectException(QueryException::class);
        BudgetActual::query()->create($attributes);
    }

    public function test_entries_are_deleted_with_project(): void
    {
        $project = $this->project();
        $this->inputTotal($project, 100_000);

        $project->delete();

        $this->assertSame(0, BudgetActual::query()->count());
    }

    public function test_applied_on_is_stored_without_time(): void
    {
        $project = $this->project();
        BudgetActual::query()->create(['project_id' => $project->id, 'amount' => 1, 'applied_on' => Carbon::parse('2026-11-30 23:59:59')]);

        $this->assertSame('2026-11-30', BudgetActual::query()->toBase()->value('applied_on'));
    }

    public function test_unauthorized_user_cannot_input_total(): void
    {
        $project = $this->project();
        $other = User::factory()->create(['department_id' => $this->dept->id]);
        $other->assignRole(Role::Applicant->value);

        $this->actingAs($other)
            ->put(route('projects.budget.update', $project, absolute: false), ['actual_amount' => 100_000])
            ->assertForbidden();

        $this->assertSame(0, BudgetActual::query()->count());
    }
}
