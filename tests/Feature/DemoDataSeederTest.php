<?php

namespace Tests\Feature;

use App\Enums\ProjectStatus;
use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Models\Approval;
use App\Models\BudgetActual;
use App\Models\Project;
use App\Models\ProjectBudgetHistory;
use App\Models\ProjectWorkItem;
use App\Models\User;
use Database\Seeders\DemoWorkloadSeeder;
use Database\Seeders\ProjectSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * 1年分のデモデータ（設計 03-demo-data.md の11章 T-S1〜T-S10）。
 */
class DemoDataSeederTest extends TestCase
{
    use RefreshDatabase;

    /** 完了した案件（P-14） */
    private const COMPLETED_CODES = [
        'PRJ-SEED-0031', 'PRJ-SEED-0032', 'PRJ-SEED-0033', 'PRJ-SEED-0034', 'PRJ-SEED-0035',
        'PRJ-SEED-0036', 'PRJ-SEED-0037', 'PRJ-SEED-0038', 'PRJ-SEED-0039', 'PRJ-SEED-0040',
    ];

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /**
     * @return array<string, mixed>
     */
    private function dashboardProps(string $email): array
    {
        $user = User::query()->where('email', $email)->firstOrFail();
        $response = $this->actingAs($user)->get(route('dashboard', absolute: false));
        $response->assertOk();

        return $response->viewData('page')['props'];
    }

    /**
     * @return array<string, int>
     */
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

    private function counts(): array
    {
        return [
            'projects' => Project::query()->count(),
            'approvals' => Approval::query()->count(),
            'budget_actuals' => BudgetActual::query()->count(),
            'budget_histories' => ProjectBudgetHistory::query()->count(),
            'tasks' => ProjectWorkItem::query()->count(),
            'task_histories' => DB::table('task_histories')->count(),
        ];
    }

    public function test_reference_date_matches_design_values(): void
    {
        Carbon::setTestNow('2026-12-01 10:00:00');
        $this->seed();

        $this->assertSame([
            'projects' => 45,
            'approvals' => 61,
            'budget_actuals' => 96,
            'budget_histories' => 96,
            'tasks' => 223,
            'task_histories' => 659,
        ], $this->counts());

        // 07 の 8.3：PRJ-SEED-0011 の明細（計上日の順、同じ日は登録の順）
        $seed11 = Project::query()->where('project_code', 'PRJ-SEED-0011')->sole();
        $this->assertSame([
            ['2026-09-24', 'license', '承認ワークフローの開発ツール利用料', 540_000],
            ['2026-09-24', 'equipment', '検証用端末（別案件の費用）', 150_000],
            ['2026-09-24', 'equipment', '取消：検証用端末（別案件の費用）', -150_000],
            ['2026-10-24', 'outsourcing', '承認ワークフローの開発委託（10月分）', 900_000],
            ['2026-11-24', 'outsourcing', '承認ワークフローの開発委託（11月分）', 900_000],
        ], BudgetActual::query()->where('project_id', $seed11->id)->orderBy('applied_on')->orderBy('created_at')->orderBy('id')->get()
            ->map(fn (BudgetActual $e) => [$e->applied_on->toDateString(), $e->category->value, $e->description, (int) $e->amount])->all());

        // 07 の 8.1：完了した案件の最後は「その他」、4回目は「機材費」
        $seed31 = Project::query()->where('project_code', 'PRJ-SEED-0031')->sole();
        $this->assertSame(
            ['license', 'outsourcing', 'outsourcing', 'equipment', 'other'],
            BudgetActual::query()->where('project_id', $seed31->id)->orderBy('applied_on')->pluck('category')->map->value->all(),
        );

        $statuses = ProjectWorkItem::query()->get()->countBy(fn (ProjectWorkItem $t) => $t->status->value)->all();
        ksort($statuses);
        $this->assertSame(['closed' => 126, 'in_progress' => 20, 'open' => 68, 'resolved' => 9], $statuses);

        $hq = $this->dashboardProps('hq@example.com');
        $this->assertSame(15, $hq['kpi']['activeProjects']);
        $this->assertSame(4, $hq['kpi']['pendingApprovals']);
        $this->assertSame(45.4, $hq['kpi']['averageProgressRate']);
        $this->assertSame(62.4, $hq['kpi']['budgetConsumptionRate']);
        $this->assertSame([
            ['name' => '開発1部', 'budget' => 59_000_000.0, 'actual' => 33_428_000.0],
            ['name' => '開発2部', 'budget' => 27_100_000.0, 'actual' => 19_265_000.0],
            ['name' => '開発3部', 'budget' => 21_200_000.0, 'actual' => 14_232_000.0],
        ], $this->budgetValues($hq['departmentBudget']));
        $this->assertSame('2025/12〜2026/12', $hq['departmentPeriod']['label']);
        $this->assertSame([
            ['month' => '2026/06', 'budget' => 48_700_000.0, 'actual' => 28_037_000.0],
            ['month' => '2026/07', 'budget' => 51_100_000.0, 'actual' => 34_083_000.0],
            ['month' => '2026/08', 'budget' => 74_400_000.0, 'actual' => 39_003_000.0],
            ['month' => '2026/09', 'budget' => 88_800_000.0, 'actual' => 45_905_000.0],
            ['month' => '2026/10', 'budget' => 101_300_000.0, 'actual' => 54_955_000.0],
            ['month' => '2026/11', 'budget' => 107_300_000.0, 'actual' => 66_925_000.0],
            ['month' => '2026/12', 'budget' => 107_300_000.0, 'actual' => 66_925_000.0],
        ], $hq['budgetTrend']);
        $this->assertSame([108.0, 108.0, 78.0, 78.0], array_column($hq['budgetAlerts'], 'consumptionRate'));

        $manager = $this->dashboardProps('dept@example.com');
        $this->assertSame(7, $manager['kpi']['activeProjects']);
        $this->assertSame(45.6, $manager['kpi']['averageProgressRate']);
        $this->assertSame(56.7, $manager['kpi']['budgetConsumptionRate']);
        $this->assertSame(
            [13_390_000.0, 15_222_000.0, 17_257_000.0, 20_749_000.0, 25_952_000.0, 33_428_000.0, 33_428_000.0],
            array_column($manager['budgetTrend'], 'actual'),
        );
        $this->assertCount(2, $manager['budgetAlerts']);

        $applicant = $this->dashboardProps('applicant@example.com');
        $this->assertSame(2, $applicant['kpi']['activeProjects']);
        $this->assertSame(34.8, $applicant['kpi']['averageProgressRate']);
        $this->assertSame(48.9, $applicant['kpi']['budgetConsumptionRate']);
        $this->assertSame([], $applicant['budgetAlerts']);
    }

    public function test_reseeding_keeps_counts_and_user_created_data(): void
    {
        Carbon::setTestNow('2026-12-01 10:00:00');
        $this->seed();
        $before = $this->counts();

        $owner = User::query()->where('email', 'applicant@example.com')->firstOrFail();
        $own = Project::query()->create([
            'title' => '利用者が作成した案件',
            'applicant_id' => $owner->id,
            'department_id' => $owner->department_id,
            'primary_assignee_id' => $owner->id,
            'status' => ProjectStatus::Approved,
            'estimated_amount' => 1_000_000,
            'budget_amount' => 1_000_000,
            'actual_amount' => 0,
            'approved_at' => now()->subDays(3),
            'revision' => 1,
        ]);
        $ownTask = ProjectWorkItem::query()->create([
            'project_id' => $own->id,
            'created_by' => $owner->id,
            'title' => '利用者が作成したタスク',
            'task_type' => TaskType::Task,
            'priority' => TaskPriority::Medium,
            'status' => TaskStatus::Open,
            'progress_rate' => 0,
        ]);

        $this->seed([ProjectSeeder::class, DemoWorkloadSeeder::class]);

        $after = $this->counts();
        $this->assertSame($before['projects'] + 1, $after['projects']);
        $this->assertSame($before['tasks'] + 1, $after['tasks']);
        $this->assertSame(
            array_diff_key($before, ['projects' => 0, 'tasks' => 0]),
            array_diff_key($after, ['projects' => 0, 'tasks' => 0]),
        );
        $this->assertTrue(ProjectWorkItem::query()->whereKey($ownTask->id)->exists());
    }

    public function test_invariants_hold_for_various_seed_dates(): void
    {
        foreach (['2026-12-01 10:00:00', '2027-01-31 09:00:00', '2027-02-14 12:00:00', '2027-03-31 18:00:00'] as $index => $now) {
            Carbon::setTestNow($now);
            $index === 0 ? $this->seed() : $this->seed([ProjectSeeder::class, DemoWorkloadSeeder::class]);

            $this->assertDemoInvariants(Carbon::now(), $now);
        }
    }

    private function assertDemoInvariants(Carbon $now, string $label): void
    {
        $today = $now->copy()->startOfDay();
        $demoProjects = Project::query()
            ->where('project_code', 'like', 'PRJ-%')
            ->with(['approvals', 'tasks.assignee', 'tasks.reviewer', 'budgetActuals', 'budgetHistories'])
            ->get();
        $this->assertCount(45, $demoProjects, $label);

        foreach ($demoProjects as $project) {
            $code = "{$label} {$project->project_code}";

            // T-S3：起案 → 申請 → 部門の判断 → 本部の判断 → 最初の実績入力 の順に並び、未来の日時がない
            $sequence = array_values(array_filter([
                $project->created_at,
                $project->submitted_at,
                ...$project->approvals->sortBy('acted_at')->pluck('acted_at')->all(),
                $project->budgetActuals->min('created_at'),
            ]));
            for ($i = 1; $i < count($sequence); $i++) {
                $this->assertTrue($sequence[$i - 1]->lessThanOrEqualTo($sequence[$i]), "{$code} 日付の順序");
            }
            foreach ([$project->created_at, $project->updated_at, $project->submitted_at, $project->approved_at, $project->rejected_at] as $at) {
                $this->assertTrue($at === null || $at->lessThanOrEqualTo($now), "{$code} 未来の日時");
            }

            if ($project->status !== ProjectStatus::Approved) {
                $this->assertCount(0, $project->tasks, "{$code} 承認前のタスク");
                $this->assertCount(0, $project->budgetActuals, "{$code} 承認前の実績");

                continue;
            }

            // T-S2：実績額 = 明細の合計 = 最後の変更履歴の変更後の額
            $this->assertEqualsWithDelta((float) $project->actual_amount, (float) $project->budgetActuals->sum('amount'), 0.001, "{$code} 明細の合計");
            $this->assertEqualsWithDelta(
                (float) $project->actual_amount,
                (float) $project->budgetHistories->sortBy([['created_at', 'asc'], ['id', 'asc']])->last()->new_actual_amount,
                0.001,
                "{$code} 変更履歴",
            );
            foreach ($project->budgetActuals as $entry) {
                $this->assertTrue($entry->applied_on->lessThanOrEqualTo($today), "{$code} 計上日");
                // T-E12：費目と摘要があり、計上日は承認日以降
                $this->assertNotNull($entry->category, "{$code} 費目");
                $this->assertNotEmpty($entry->description, "{$code} 摘要");
                $this->assertTrue($entry->applied_on->greaterThanOrEqualTo($project->approved_at->copy()->startOfDay()), "{$code} 計上日の下限");
            }

            // T-S4：タスクがあり、担当者と確認者は案件と同じ部門
            $this->assertNotEmpty($project->tasks, "{$code} タスク");
            foreach ($project->tasks as $task) {
                $this->assertSame($project->department_id, $task->reviewer->department_id, "{$code} 確認者の部門");
                $this->assertTrue($task->assignee === null || $task->assignee->department_id === $project->department_id, "{$code} 担当者の部門");
                $this->assertTrue($task->updated_at->lessThanOrEqualTo($now), "{$code} タスクの更新日時");
            }

            // T-S5：完了の10件は全タスクが完了、進行中の15件は未完了のタスクがある
            $openTasks = $project->tasks->where('status', '!=', TaskStatus::Closed)->count();
            if (in_array($project->project_code, self::COMPLETED_CODES, true)) {
                $this->assertSame(0, $openTasks, "{$code} 完了");
            } else {
                $this->assertGreaterThan(0, $openTasks, "{$code} 進行中");
            }
        }

        $this->assertSame(0, DB::table('task_histories')->where('created_at', '>', $now->format('Y-m-d H:i:s'))->count(), "{$label} 履歴の日時");

        // T-E12：取消の組は PRJ-SEED-0011 の1組だけ。同じ計上日で、合計は 0
        $reversals = BudgetActual::query()->whereNotNull('reverses_id')->with(['reverses', 'project'])->get();
        $this->assertCount(1, $reversals, "{$label} 取消の組");
        $reversal = $reversals->first();
        $this->assertSame('PRJ-SEED-0011', $reversal->project->project_code, $label);
        $this->assertSame($reversal->reverses->applied_on->toDateString(), $reversal->applied_on->toDateString(), "{$label} 取消の計上日");
        $this->assertEqualsWithDelta(0, (float) $reversal->amount + (float) $reversal->reverses->amount, 0.001, "{$label} 取消の金額");
        $this->assertSame(0, BudgetActual::query()->where('created_at', '>', $now->format('Y-m-d H:i:s'))->count(), "{$label} 明細の登録日時");

        // T-S6：状態を確認するためのタスクがそろっている
        $tasks = ProjectWorkItem::query()->get();
        $notDone = $tasks->filter(fn (ProjectWorkItem $t) => ! in_array($t->status, [TaskStatus::Closed, TaskStatus::Resolved], true));
        $this->assertGreaterThan(0, $notDone->filter(fn (ProjectWorkItem $t) => $t->due_date?->lessThan($today))->count(), "{$label} 期限超過");
        $this->assertGreaterThan(0, $tasks->filter(fn (ProjectWorkItem $t) => $t->status !== TaskStatus::Closed
            && $t->due_date !== null && $t->due_date->betweenIncluded($today, $today->copy()->addDays(3)))->count(), "{$label} 期限間近");
        $this->assertGreaterThan(0, $tasks->where('status', TaskStatus::Resolved)->count(), "{$label} 確認待ち");
        $this->assertGreaterThan(0, $tasks->whereNull('assignee_id')->count(), "{$label} 担当者なし");
        $this->assertGreaterThan(0, $tasks->whereNull('due_date')->count(), "{$label} 期限なし");

        // T-S7：本部管理者の月次グラフの7点すべてに予算と実績が入る
        $trend = $this->dashboardProps('hq@example.com')['budgetTrend'];
        $this->assertCount(7, $trend, $label);
        foreach ($trend as $point) {
            $this->assertGreaterThan(0, $point['budget'], "{$label} {$point['month']} 予算");
            $this->assertGreaterThan(0, $point['actual'], "{$label} {$point['month']} 実績");
        }
    }
}
