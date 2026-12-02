<?php

namespace Tests\Feature;

use App\Enums\ProjectStatus;
use App\Enums\Role;
use App\Models\BudgetActual;
use App\Models\Department;
use App\Models\Project;
use App\Models\User;
use Database\Seeders\DepartmentSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * 既存の実績額を明細に移す処理（設計 01-database-design.md の11章、T-D8）。
 */
class BudgetActualBackfillTest extends TestCase
{
    use RefreshDatabase;

    public function test_backfill_builds_entries_from_histories_and_remaining_amount(): void
    {
        $this->seed([DepartmentSeeder::class, RolePermissionSeeder::class]);
        $dept = Department::query()->where('name', '開発1部')->firstOrFail();
        $user = User::factory()->create(['department_id' => $dept->id]);
        $user->assignRole(Role::Applicant->value);

        $make = fn (int $actual, string $approvedAt) => Project::query()->create([
            'title' => '移行の検証',
            'applicant_id' => $user->id,
            'department_id' => $dept->id,
            'status' => ProjectStatus::Approved,
            'estimated_amount' => 5_000_000,
            'budget_amount' => 5_000_000,
            'actual_amount' => $actual,
            'approved_at' => $approvedAt,
            'revision' => 1,
        ]);
        $history = fn (Project $p, ?int $old, int $new, string $at) => DB::table('project_budget_histories')->insert([
            'project_id' => $p->id, 'user_id' => $user->id, 'old_actual_amount' => $old, 'new_actual_amount' => $new,
            'created_at' => $at, 'updated_at' => $at,
        ]);

        // 履歴なし
        $noHistory = $make(2_340_000, '2026-09-04 16:00:00');
        // 履歴が最初からある（最初の変更前は NULL）
        $fromStart = $make(1_500_000, '2026-09-10 16:00:00');
        $history($fromStart, null, 1_000_000, '2026-10-05 15:00:00');
        $history($fromStart, 1_000_000, 1_500_000, '2026-11-20 15:00:00');
        // 途中から履歴がある
        $partial = $make(1_500_000, '2026-08-01 16:00:00');
        $history($partial, 800_000, 1_500_000, '2026-11-20 15:00:00');
        // 実績額が 0 の案件は対象外
        $zero = $make(0, '2026-11-01 16:00:00');

        $migration = require database_path('migrations/2026_12_01_100000_create_budget_actuals_table.php');
        $migration->backfill();

        $entries = fn (Project $p) => BudgetActual::query()->where('project_id', $p->id)->orderBy('id')->get()
            ->map(fn (BudgetActual $e) => [(int) $e->amount, $e->applied_on->toDateString(), $e->created_by])->all();

        $this->assertSame([[2_340_000, '2026-09-04', null]], $entries($noHistory));
        $this->assertSame([[1_000_000, '2026-10-05', $user->id], [500_000, '2026-11-20', $user->id]], $entries($fromStart));
        $this->assertSame([[700_000, '2026-11-20', $user->id], [800_000, '2026-08-01', null]], $entries($partial));
        $this->assertSame([], $entries($zero));

        foreach ([$noHistory, $fromStart, $partial, $zero] as $project) {
            $this->assertEqualsWithDelta(
                (float) $project->fresh()->actual_amount,
                (float) BudgetActual::query()->where('project_id', $project->id)->sum('amount'),
                0.001,
            );
        }
    }

    /**
     * 費目と取消元の列の追加（設計 07-actual-entries.md の5.1、T-E11）。既存の明細は、どちらも NULL のまま残る。
     */
    public function test_category_and_reversal_columns_keep_existing_entries(): void
    {
        $this->seed([DepartmentSeeder::class, RolePermissionSeeder::class]);
        $dept = Department::query()->where('name', '開発1部')->firstOrFail();
        $user = User::factory()->create(['department_id' => $dept->id]);
        $project = Project::query()->create([
            'title' => '列の追加の検証',
            'applicant_id' => $user->id,
            'department_id' => $dept->id,
            'status' => ProjectStatus::Approved,
            'estimated_amount' => 1_000_000,
            'budget_amount' => 1_000_000,
            'actual_amount' => 300_000,
            'approved_at' => '2026-10-01 16:00:00',
            'revision' => 1,
        ]);

        $migration = require database_path('migrations/2026_12_03_100000_add_category_and_reversal_to_budget_actuals_table.php');
        $migration->down();
        $this->assertFalse(Schema::hasColumn('budget_actuals', 'category'));

        DB::table('budget_actuals')->insert([
            'project_id' => $project->id, 'amount' => 300_000, 'applied_on' => '2026-10-20', 'source' => 'manual',
            'description' => '実績額の更新（累計入力）', 'created_by' => $user->id,
            'created_at' => '2026-10-20 15:00:00', 'updated_at' => '2026-10-20 15:00:00',
        ]);

        $migration->up();

        $row = DB::table('budget_actuals')->where('project_id', $project->id)->sole();
        $this->assertNull($row->category);
        $this->assertNull($row->reverses_id);
        $this->assertSame('実績額の更新（累計入力）', $row->description);
        $this->assertEqualsWithDelta(300_000, (float) $row->amount, 0.001);
    }
}
