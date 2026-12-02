<?php

namespace Tests\Feature;

use App\Enums\BudgetActualCategory;
use App\Enums\BudgetActualSource;
use App\Enums\ProjectStatus;
use App\Enums\Role;
use App\Models\BudgetActual;
use App\Models\Department;
use App\Models\Project;
use App\Models\User;
use App\Services\BudgetActualService;
use Database\Seeders\DepartmentSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * 画面からの実績明細の登録と取消（設計 07-actual-entries.md の9章 T-E1、T-E2、T-E5〜T-E9）。
 */
class BudgetActualEntryTest extends TestCase
{
    use RefreshDatabase;

    private Department $dept;

    private User $assignee;

    private User $deptManager;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([DepartmentSeeder::class, RolePermissionSeeder::class]);
        Carbon::setTestNow('2026-11-25 10:00:00');

        $this->dept = Department::query()->where('name', '開発1部')->firstOrFail();
        $this->assignee = $this->user(Role::Applicant, $this->dept);
        $this->deptManager = $this->user(Role::DeptManager, $this->dept);
        $this->project = $this->project();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function user(Role $role, ?Department $dept): User
    {
        $user = User::factory()->create(['department_id' => $dept?->id]);
        $user->assignRole($role->value);

        return $user;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function project(array $attributes = []): Project
    {
        return Project::query()->create(array_merge([
            'title' => '支出明細の検証',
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

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'amount' => 400_000,
            'applied_on' => '2026-11-20',
            'category' => 'outsourcing',
            'description' => '結合テストの委託（11月分）',
        ], $overrides);
    }

    private function storeUrl(?Project $project = null): string
    {
        return route('projects.budget-actuals.store', $project ?? $this->project, absolute: false);
    }

    private function reverseUrl(BudgetActual $entry, ?Project $project = null): string
    {
        return route('projects.budget-actuals.reverse', [$project ?? $this->project, $entry], absolute: false);
    }

    private function budgetTabUrl(): string
    {
        return route('projects.show', ['project' => $this->project->id, 'detailTab' => 'budget'], absolute: false);
    }

    private function entry(int $amount = 150_000, ?Project $project = null): BudgetActual
    {
        return app(BudgetActualService::class)->recordEntry(
            $project ?? $this->project, $amount, '2026-10-15', BudgetActualCategory::Equipment, '検証用端末', $this->assignee,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function showProps(User $user): array
    {
        $response = $this->actingAs($user)->get(route('projects.show', $this->project, absolute: false));
        $response->assertOk();

        return $response->viewData('page')['props'];
    }

    public function test_assignee_registers_an_entry(): void
    {
        $this->actingAs($this->assignee)
            ->post($this->storeUrl(), $this->payload())
            ->assertRedirect($this->budgetTabUrl())
            ->assertSessionHas('success', '実績を登録しました。');

        $entry = BudgetActual::query()->sole();
        $this->assertSame(400000.0, (float) $entry->amount);
        $this->assertSame('2026-11-20', $entry->applied_on->toDateString());
        $this->assertSame(BudgetActualCategory::Outsourcing, $entry->category);
        $this->assertSame('結合テストの委託（11月分）', $entry->description);
        $this->assertSame($this->assignee->id, $entry->created_by);
        $this->assertEqualsWithDelta(400_000, (float) $this->project->fresh()->actual_amount, 0.001);
    }

    public function test_invalid_input_is_rejected(): void
    {
        $cases = [
            'amount' => [0, -1, '1.5', 'abc', 2_000_001, null],
            'applied_on' => ['2026-09-30', '2026-11-26', '2026/11/20', null],
            'category' => ['travel', null],
            'description' => ['', '   ', str_repeat('あ', 101), null],
        ];

        foreach ($cases as $field => $values) {
            foreach ($values as $value) {
                $this->actingAs($this->assignee)
                    ->from($this->budgetTabUrl())
                    ->post($this->storeUrl(), $this->payload([$field => $value]))
                    ->assertRedirect($this->budgetTabUrl())
                    ->assertSessionHasErrors($field);
            }
        }

        // 境界の値は登録できる（承認日、本日、100文字）
        foreach (['2026-10-01', '2026-11-25'] as $date) {
            $this->actingAs($this->assignee)->post($this->storeUrl(), $this->payload(['applied_on' => $date, 'amount' => 1]))
                ->assertSessionHasNoErrors();
        }
        $this->actingAs($this->assignee)->post($this->storeUrl(), $this->payload(['description' => str_repeat('あ', 100), 'amount' => 1]))
            ->assertSessionHasNoErrors();

        $this->assertSame(3, BudgetActual::query()->count());
    }

    public function test_applied_on_error_names_the_approval_date(): void
    {
        $this->actingAs($this->assignee)
            ->post($this->storeUrl(), $this->payload(['applied_on' => '2026-09-30']))
            ->assertSessionHasErrors(['applied_on' => '計上日は、承認日（2026/10/01）から本日までの日付を入力してください。']);
    }

    public function test_total_over_twice_the_budget_is_reported_on_amount(): void
    {
        $this->entry(1_800_000);

        $this->actingAs($this->assignee)
            ->post($this->storeUrl(), $this->payload(['amount' => 200_001]))
            ->assertSessionHasErrors(['amount' => '登録後の実績合計が、確定予算の2倍を超えます。金額を確認してください。']);

        $this->assertSame(1, BudgetActual::query()->count());
    }

    public function test_assignee_reverses_an_entry(): void
    {
        $entry = $this->entry();

        $this->actingAs($this->assignee)
            ->post($this->reverseUrl($entry))
            ->assertRedirect($this->budgetTabUrl())
            ->assertSessionHas('success', '実績を取り消しました。');

        $reversal = BudgetActual::query()->where('reverses_id', $entry->id)->sole();
        $this->assertSame(-150000.0, (float) $reversal->amount);
        $this->assertEqualsWithDelta(0, (float) $this->project->fresh()->actual_amount, 0.001);
    }

    public function test_entries_that_cannot_be_reversed_return_errors(): void
    {
        $entry = $this->entry();
        $this->actingAs($this->assignee)->post($this->reverseUrl($entry))->assertSessionHasNoErrors();
        $reversal = BudgetActual::query()->where('reverses_id', $entry->id)->sole();

        $this->actingAs($this->assignee)->post($this->reverseUrl($entry))
            ->assertSessionHasErrors(['entry' => 'この明細は、すでに取り消されています。']);
        $this->actingAs($this->assignee)->post($this->reverseUrl($reversal))
            ->assertSessionHasErrors(['entry' => 'この明細は取り消せません。']);

        $this->assertSame(2, BudgetActual::query()->count());
    }

    public function test_entry_of_another_project_is_not_found(): void
    {
        $other = $this->project(['title' => '別の案件']);
        $otherEntry = $this->entry(10_000, $other);

        $this->actingAs($this->assignee)->post($this->reverseUrl($otherEntry))->assertNotFound();
        $this->assertNull($otherEntry->fresh()->reversal);
    }

    public function test_only_assignee_and_department_manager_can_register_or_reverse(): void
    {
        $entry = $this->entry();
        $hq = $this->user(Role::HqManager, null);
        $sameDeptApplicant = $this->user(Role::Applicant, $this->dept);
        $otherDept = Department::query()->where('name', '開発2部')->firstOrFail();
        $otherManager = $this->user(Role::DeptManager, $otherDept);

        foreach ([$hq, $sameDeptApplicant, $otherManager] as $user) {
            $this->actingAs($user)->post($this->storeUrl(), $this->payload())->assertForbidden();
            $this->actingAs($user)->post($this->reverseUrl($entry))->assertForbidden();
            $this->actingAs($user)->get(route('projects.budget-input', $this->project, absolute: false))->assertForbidden();
        }
        $this->assertSame(1, BudgetActual::query()->count());

        $this->actingAs($this->deptManager)->post($this->storeUrl(), $this->payload())->assertSessionHasNoErrors();
        $this->actingAs($this->deptManager)->post($this->reverseUrl($entry))->assertSessionHasNoErrors();
        $this->assertSame(3, BudgetActual::query()->count());
        $this->assertSame([$this->assignee->id, $this->deptManager->id, $this->deptManager->id], BudgetActual::query()->orderBy('id')->pluck('created_by')->all());
    }

    public function test_projects_without_confirmed_budget_cannot_hold_entries(): void
    {
        foreach ([
            ['status' => ProjectStatus::PendingHq, 'budget_amount' => null, 'approved_at' => null],
            ['status' => ProjectStatus::Approved, 'budget_amount' => null],
        ] as $attributes) {
            $project = $this->project($attributes);
            $this->actingAs($this->assignee)->post($this->storeUrl($project), $this->payload())->assertForbidden();
        }

        $this->assertSame(0, BudgetActual::query()->count());
    }

    public function test_budget_input_link_opens_the_dialog_on_budget_tab(): void
    {
        $this->actingAs($this->assignee)
            ->get(route('projects.budget-input', $this->project, absolute: false))
            ->assertRedirect(route('projects.show', ['project' => $this->project->id, 'detailTab' => 'budget', 'budgetInput' => 1], absolute: false));
    }

    public function test_show_lists_entries_with_reversal_flags(): void
    {
        $service = app(BudgetActualService::class);
        $reversed = $this->entry(150_000);
        Carbon::setTestNow('2026-11-25 11:00:00');
        $service->recordEntry($this->project, 300_000, '2026-11-20', BudgetActualCategory::Outsourcing, '画面設計の委託', $this->assignee);
        Carbon::setTestNow('2026-11-25 12:00:00');
        $reversal = $service->reverseEntry($reversed, $this->assignee);
        // 累計入力の時期に登録された明細（費目なし、登録者なし）
        $legacy = new BudgetActual([
            'project_id' => $this->project->id, 'amount' => 20_000, 'applied_on' => '2026-10-15', 'source' => BudgetActualSource::Manual,
            'description' => '実績額の更新（累計入力）',
        ]);
        $legacy->created_at = '2026-10-15 15:00:00';
        $legacy->updated_at = '2026-10-15 15:00:00';
        $legacy->save();
        $service->recalculate($this->project);

        $props = $this->showProps($this->assignee);
        $entries = $props['project']['budgetActuals'];

        // 計上日の新しい順、同じ日は登録の新しい順
        $this->assertSame(
            [['2026-11-20', 300000.0], ['2026-10-15', -150000.0], ['2026-10-15', 150000.0], ['2026-10-15', 20000.0]],
            array_map(fn (array $e) => [$e['appliedOn'], $e['amount']], $entries),
        );
        $byId = collect($entries)->keyBy('id');
        $this->assertTrue($byId[$reversed->id]['isReversed']);
        $this->assertFalse($byId[$reversed->id]['canReverse']);
        $this->assertSame($reversed->id, $byId[$reversal->id]['reversesId']);
        $this->assertFalse($byId[$reversal->id]['canReverse']);
        $this->assertSame('取消：検証用端末', $byId[$reversal->id]['description']);
        $this->assertNull($byId[$legacy->id]['category']);
        $this->assertTrue($byId[$legacy->id]['canReverse']);
        $this->assertNull($byId[$legacy->id]['createdBy']);
        $this->assertSame('equipment', $byId[$reversed->id]['category']);
        $this->assertSame('manual', $byId[$reversed->id]['source']);
        $this->assertSame($this->assignee->name, $byId[$reversed->id]['createdBy']);

        $this->assertTrue($props['canUpdateBudget']);
        $this->assertSame('2026-10-01', $props['project']['approvedOn']);
        $this->assertSame(
            ['outsourcing' => '外注費', 'license' => 'ライセンス費', 'equipment' => '機材費', 'other' => 'その他'],
            collect($props['budgetCategoryOptions'])->pluck('label', 'value')->all(),
        );

        // 閲覧だけの利用者にも一覧が渡り、取消はできない
        $hqProps = $this->showProps($this->user(Role::HqManager, null));
        $this->assertFalse($hqProps['canUpdateBudget']);
        $this->assertCount(4, $hqProps['project']['budgetActuals']);
        $this->assertSame([false], collect($hqProps['project']['budgetActuals'])->pluck('canReverse')->unique()->values()->all());
    }

    public function test_show_has_no_entries_before_approval(): void
    {
        $this->project->forceFill(['status' => ProjectStatus::PendingHq, 'budget_amount' => null, 'approved_at' => null])->save();

        $props = $this->showProps($this->assignee);

        $this->assertSame([], $props['project']['budgetActuals']);
        $this->assertNull($props['project']['approvedOn']);
        $this->assertFalse($props['canUpdateBudget']);
    }

    public function test_total_input_route_is_removed(): void
    {
        $this->assertFalse(Route::has('projects.budget.update'));

        $this->actingAs($this->assignee)
            ->put('/projects/'.$this->project->id.'/budget', ['actual_amount' => 100_000])
            ->assertNotFound();
        $this->assertSame(0, BudgetActual::query()->count());
    }
}
