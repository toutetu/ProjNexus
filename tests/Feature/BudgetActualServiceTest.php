<?php

namespace Tests\Feature;

use App\Enums\BudgetActualCategory;
use App\Enums\BudgetActualSource;
use App\Enums\ProjectStatus;
use App\Enums\Role;
use App\Exceptions\BudgetActualRuleException;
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
 * 実績明細の登録・取消と合計の一致。
 * 設計 07-actual-entries.md の9章（T-E1、T-E3〜T-E5、T-E7、T-E10）と、01-database-design.md の14章（T-D5〜T-D7）。
 */
class BudgetActualServiceTest extends TestCase
{
    use RefreshDatabase;

    private Department $dept;

    private User $assignee;

    private BudgetActualService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([DepartmentSeeder::class, RolePermissionSeeder::class]);

        $this->dept = Department::query()->where('name', '開発1部')->firstOrFail();
        $this->assignee = User::factory()->create(['department_id' => $this->dept->id]);
        $this->assignee->assignRole(Role::Applicant->value);
        $this->service = app(BudgetActualService::class);

        Carbon::setTestNow('2026-11-25 10:00:00');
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

    private function record(Project $project, int $amount, string $appliedOn = '2026-11-20', BudgetActualCategory $category = BudgetActualCategory::Outsourcing, string $description = '開発委託'): BudgetActual
    {
        return $this->service->recordEntry($project, $amount, $appliedOn, $category, $description, $this->assignee);
    }

    private function assertRuleViolation(callable $action, string $field): void
    {
        try {
            $action();
            $this->fail('規則違反の例外が発生しなかった');
        } catch (BudgetActualRuleException $e) {
            $this->assertSame($field, $e->field);
        }
    }

    private function assertTotalInSync(Project $project, float $expected): void
    {
        $this->assertEqualsWithDelta($expected, (float) $project->fresh()->actual_amount, 0.001);
        $this->assertEqualsWithDelta($expected, (float) BudgetActual::query()->where('project_id', $project->id)->sum('amount'), 0.001);
    }

    public function test_record_entry_stores_details_and_keeps_total_in_sync(): void
    {
        $project = $this->project();

        $first = $this->record($project, 300_000, '2026-10-20', BudgetActualCategory::License, '開発ツールの年間契約');
        $this->record($project, 150_000, '2026-11-25', BudgetActualCategory::Outsourcing, '  画面設計の委託  ');

        $this->assertSame(300000.0, (float) $first->amount);
        $this->assertSame('2026-10-20', $first->applied_on->toDateString());
        $this->assertSame(BudgetActualCategory::License, $first->category);
        $this->assertSame('開発ツールの年間契約', $first->description);
        $this->assertSame(BudgetActualSource::Manual, $first->source);
        $this->assertSame($this->assignee->id, $first->created_by);
        $this->assertNull($first->external_id);
        $this->assertNull($first->reverses_id);
        $this->assertSame('2026-11-25 10:00:00', $first->created_at->format('Y-m-d H:i:s'));

        $this->assertSame('画面設計の委託', BudgetActual::query()->latest('id')->value('description'));
        $this->assertTotalInSync($project, 450_000);

        // 呼び出し元の案件にも、新しい合計が反映される
        $this->assertEqualsWithDelta(450_000, (float) $project->actual_amount, 0.001);

        // 累計額の変更履歴（変更前・変更後・利用者）
        $histories = ProjectBudgetHistory::query()->where('project_id', $project->id)->orderBy('id')->get();
        $this->assertSame([[0, 300000], [300000, 450000]], $histories->map(fn ($h) => [(int) $h->old_actual_amount, (int) $h->new_actual_amount])->all());
        $this->assertSame([$this->assignee->id], $histories->pluck('user_id')->unique()->values()->all());
    }

    public function test_record_entry_rejects_total_over_twice_the_budget(): void
    {
        $project = $this->project();
        $this->record($project, 1_500_000);

        // ちょうど2倍までは登録できる
        $this->record($project, 500_000);
        $this->assertTotalInSync($project, 2_000_000);

        $this->assertRuleViolation(fn () => $this->record($project, 1), 'amount');
        $this->assertSame(2, BudgetActual::query()->where('project_id', $project->id)->count());
        $this->assertSame(2, ProjectBudgetHistory::query()->where('project_id', $project->id)->count());
    }

    public function test_record_entry_checks_applied_on_range(): void
    {
        $project = $this->project();

        // 承認日と当日は登録できる
        $this->record($project, 1_000, '2026-10-01');
        $this->record($project, 1_000, '2026-11-25');

        $this->assertRuleViolation(fn () => $this->record($project, 1_000, '2026-09-30'), 'applied_on');
        $this->assertRuleViolation(fn () => $this->record($project, 1_000, '2026-11-26'), 'applied_on');
        $this->assertSame(2, BudgetActual::query()->where('project_id', $project->id)->count());
    }

    public function test_record_entry_rejects_non_positive_amount_and_empty_description(): void
    {
        $project = $this->project();

        $this->assertRuleViolation(fn () => $this->record($project, 0), 'amount');
        $this->assertRuleViolation(fn () => $this->record($project, -100), 'amount');
        $this->assertRuleViolation(fn () => $this->record($project, 100, description: '   '), 'description');
        $this->assertSame(0, BudgetActual::query()->count());
    }

    public function test_reverse_entry_adds_opposite_entry_on_same_date(): void
    {
        $project = $this->project();
        $original = $this->record($project, 150_000, '2026-10-15', BudgetActualCategory::Equipment, '検証用端末');
        $this->record($project, 300_000, '2026-10-20');

        Carbon::setTestNow('2026-11-26 09:00:00');
        $reversal = $this->service->reverseEntry($original, $this->assignee);

        $this->assertSame(-150000.0, (float) $reversal->amount);
        $this->assertSame('2026-10-15', $reversal->applied_on->toDateString());
        $this->assertSame(BudgetActualCategory::Equipment, $reversal->category);
        $this->assertSame('取消：検証用端末', $reversal->description);
        $this->assertSame($original->id, $reversal->reverses_id);
        $this->assertSame(BudgetActualSource::Manual, $reversal->source);
        $this->assertSame('2026-11-26 09:00:00', $reversal->created_at->format('Y-m-d H:i:s'));

        $this->assertSame($reversal->id, $original->fresh()->reversal?->id);
        $this->assertTotalInSync($project, 300_000);

        $last = ProjectBudgetHistory::query()->where('project_id', $project->id)->latest('id')->firstOrFail();
        $this->assertSame([450000, 300000], [(int) $last->old_actual_amount, (int) $last->new_actual_amount]);
    }

    public function test_reverse_entry_without_description_uses_default_text(): void
    {
        $project = $this->project();
        $legacy = BudgetActual::query()->create([
            'project_id' => $project->id, 'amount' => 200_000, 'applied_on' => '2026-10-10', 'source' => BudgetActualSource::Manual,
        ]);
        $this->service->recalculate($project);

        $reversal = $this->service->reverseEntry($legacy, $this->assignee);

        $this->assertSame('取消', $reversal->description);
        $this->assertNull($reversal->category);
        $this->assertTotalInSync($project, 0);
    }

    public function test_entries_that_cannot_be_reversed(): void
    {
        $project = $this->project();
        $original = $this->record($project, 100_000);
        $reversal = $this->service->reverseEntry($original, $this->assignee);

        // 2回目の取消、取消の明細
        $this->assertRuleViolation(fn () => $this->service->reverseEntry($original, $this->assignee), 'entry');
        $this->assertRuleViolation(fn () => $this->service->reverseEntry($reversal, $this->assignee), 'entry');

        // 負の明細（累計入力で累計額を下げたときの明細）、会計連携の明細
        $negative = BudgetActual::query()->create(['project_id' => $project->id, 'amount' => -5_000, 'applied_on' => '2026-11-01']);
        $accounting = BudgetActual::query()->create([
            'project_id' => $project->id, 'amount' => 30_000, 'applied_on' => '2026-11-01',
            'source' => BudgetActualSource::Accounting, 'external_id' => 'JV-0001',
        ]);
        $this->service->recalculate($project);
        $this->assertRuleViolation(fn () => $this->service->reverseEntry($negative, $this->assignee), 'entry');
        $this->assertRuleViolation(fn () => $this->service->reverseEntry($accounting, $this->assignee), 'entry');

        $this->assertSame(4, BudgetActual::query()->where('project_id', $project->id)->count());
        $this->assertTotalInSync($project, 25_000);
    }

    public function test_reverse_entry_rejects_total_below_zero(): void
    {
        $project = $this->project();
        $large = $this->record($project, 500_000);
        BudgetActual::query()->create(['project_id' => $project->id, 'amount' => -80_000, 'applied_on' => '2026-11-21']);
        $this->service->recalculate($project);

        $this->assertRuleViolation(fn () => $this->service->reverseEntry($large, $this->assignee), 'entry');
        $this->assertNull($large->fresh()->reversal);
        $this->assertTotalInSync($project, 420_000);
    }

    public function test_reversal_is_unique_per_entry_in_database(): void
    {
        $project = $this->project();
        $original = $this->record($project, 100_000);
        $this->service->reverseEntry($original, $this->assignee);

        $this->expectException(QueryException::class);
        BudgetActual::query()->create([
            'project_id' => $project->id, 'amount' => -100_000, 'applied_on' => '2026-11-20', 'reverses_id' => $original->id,
        ]);
    }

    public function test_service_rejects_projects_that_cannot_hold_actuals(): void
    {
        foreach ([
            ['status' => ProjectStatus::PendingHq, 'budget_amount' => null, 'approved_at' => null],
            ['status' => ProjectStatus::Approved, 'budget_amount' => null],
        ] as $attributes) {
            $project = $this->project($attributes);
            try {
                $this->record($project, 100_000);
                $this->fail('例外が発生しなかった: '.json_encode($attributes));
            } catch (DomainException $e) {
                $this->assertNotInstanceOf(BudgetActualRuleException::class, $e);
                $this->assertSame(0, BudgetActual::query()->where('project_id', $project->id)->count());
            }
        }
    }

    public function test_service_rejects_future_registration_time(): void
    {
        $project = $this->project();

        $this->expectException(DomainException::class);
        $this->service->recordEntry($project, 100_000, '2026-11-20', BudgetActualCategory::Other, '研修', $this->assignee, Carbon::parse('2026-11-26 09:00:00'));
    }

    public function test_service_can_replay_a_past_registration(): void
    {
        $project = $this->project();

        $this->service->recordEntry($project, 250_000, '2026-10-25', BudgetActualCategory::Outsourcing, '開発委託（10月分）', $this->assignee, Carbon::parse('2026-10-25 15:00:00'));

        $entry = BudgetActual::query()->where('project_id', $project->id)->sole();
        $this->assertSame('2026-10-25 15:00:00', $entry->created_at->format('Y-m-d H:i:s'));
        $history = ProjectBudgetHistory::query()->where('project_id', $project->id)->sole();
        $this->assertSame('2026-10-25 15:00:00', $history->created_at->format('Y-m-d H:i:s'));

        // 登録した日より後の計上日は、過去の登録を再現する場合も認めない
        $this->assertRuleViolation(fn () => $this->service->recordEntry(
            $project, 1_000, '2026-10-26', BudgetActualCategory::Other, '研修', $this->assignee, Carbon::parse('2026-10-25 15:00:00'),
        ), 'applied_on');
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

    public function test_entries_including_reversals_are_deleted_with_project(): void
    {
        $project = $this->project();
        $original = $this->record($project, 100_000);
        $this->record($project, 50_000);
        $this->service->reverseEntry($original, $this->assignee);

        $other = $this->project(['title' => '別の案件']);
        $this->record($other, 10_000);

        $project->delete();

        $this->assertSame(0, BudgetActual::query()->where('project_id', $project->id)->count());
        $this->assertSame(1, BudgetActual::query()->count());
    }

    public function test_applied_on_is_stored_without_time(): void
    {
        $project = $this->project();
        BudgetActual::query()->create(['project_id' => $project->id, 'amount' => 1, 'applied_on' => Carbon::parse('2026-11-30 23:59:59')]);

        $this->assertSame('2026-11-30', BudgetActual::query()->toBase()->value('applied_on'));
    }
}
