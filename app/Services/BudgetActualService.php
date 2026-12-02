<?php

namespace App\Services;

use App\Enums\BudgetActualSource;
use App\Enums\ProjectStatus;
use App\Models\BudgetActual;
use App\Models\Project;
use App\Models\ProjectBudgetHistory;
use App\Models\User;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * 実績明細（budget_actuals）の登録と、案件の実績合計（projects.actual_amount）の再計算を行う。
 *
 * - 明細への書き込みは、このサービスだけが行う（シーダーと移行処理を除く）。
 * - projects.actual_amount は明細の合計を保存する列。差額を足さず、常に明細から計算し直す。
 * - 将来の会計システム連携も、このサービスに取り込み用の入口を追加して同じ経路を通す。
 *
 * 設計: materials/Design/budget-actuals/01-database-design.md（9章）
 */
class BudgetActualService
{
    public const MANUAL_DESCRIPTION = '実績額の更新（累計入力）';

    /**
     * 累計額の手入力を、差額の明細として登録する。
     *
     * 差額が 0 のときは何も登録せず null を返す。累計額の変更履歴（project_budget_histories）も記録する。
     *
     * @param  CarbonInterface|null  $occurredAt  入力した日時。省略時は現在時刻。計上日はこの日付になる。
     *                                           初期データの投入で、過去の入力を再現するときに指定する。
     */
    public function recordManualTotal(
        Project $project,
        int $newTotal,
        User $actor,
        ?CarbonInterface $occurredAt = null,
    ): ?BudgetActual {
        $occurredAt = $occurredAt !== null ? Carbon::instance($occurredAt) : Carbon::now();

        if ($occurredAt->toDateString() > Carbon::now()->toDateString()) {
            throw new DomainException('手入力の実績は、未来の日付で計上できません。');
        }

        return DB::transaction(function () use ($project, $newTotal, $actor, $occurredAt): ?BudgetActual {
            /** @var Project $locked */
            $locked = Project::query()->whereKey($project->getKey())->lockForUpdate()->firstOrFail();
            $this->assertCanHoldActuals($locked);

            $currentTotal = $this->sumFor($locked);
            $difference = round($newTotal - $currentTotal, 2);

            if (abs($difference) < 0.005) {
                // 合計の保存値が明細とずれていた場合だけ直す
                $this->writeTotal($locked, $currentTotal);
                $this->syncAmount($project, $currentTotal);

                return null;
            }

            $entry = new BudgetActual([
                'project_id' => $locked->id,
                'amount' => $difference,
                'applied_on' => $occurredAt->toDateString(),
                'source' => BudgetActualSource::Manual,
                'external_id' => null,
                'description' => self::MANUAL_DESCRIPTION,
                'created_by' => $actor->id,
            ]);
            $entry->created_at = $occurredAt;
            $entry->updated_at = $occurredAt;
            $entry->save();

            $total = $this->recalculate($locked);

            $history = new ProjectBudgetHistory([
                'project_id' => $locked->id,
                'user_id' => $actor->id,
                'old_actual_amount' => (int) round($currentTotal),
                'new_actual_amount' => $newTotal,
            ]);
            $history->created_at = $occurredAt;
            $history->updated_at = $occurredAt;
            $history->save();

            $this->syncAmount($project, $total);

            return $entry;
        });
    }

    /**
     * 明細の合計を projects.actual_amount に書き込み、その合計を返す。
     */
    public function recalculate(Project $project): float
    {
        $total = $this->sumFor($project);
        $this->writeTotal($project, $total);

        return $total;
    }

    /**
     * 案件の明細の合計。
     */
    public function sumFor(Project $project): float
    {
        return round((float) BudgetActual::query()->where('project_id', $project->getKey())->sum('amount'), 2);
    }

    private function writeTotal(Project $project, float $total): void
    {
        if (abs((float) $project->actual_amount - $total) < 0.005) {
            return;
        }

        $project->forceFill(['actual_amount' => $total])->save();
    }

    /**
     * 呼び出し元が持っている案件のインスタンスにも、新しい合計を反映する（保存はしない）。
     */
    private function syncAmount(Project $project, float $total): void
    {
        $project->forceFill(['actual_amount' => $total]);
        $project->syncOriginalAttribute('actual_amount');
    }

    private function assertCanHoldActuals(Project $project): void
    {
        if ($project->status !== ProjectStatus::Approved || $project->budget_amount === null) {
            throw new DomainException('実績を登録できるのは、予算額が確定した承認済みの案件だけです。');
        }
    }
}
