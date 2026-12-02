<?php

namespace App\Services;

use App\Enums\BudgetActualCategory;
use App\Enums\BudgetActualSource;
use App\Enums\ProjectStatus;
use App\Exceptions\BudgetActualRuleException;
use App\Models\BudgetActual;
use App\Models\Project;
use App\Models\ProjectBudgetHistory;
use App\Models\User;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * 実績明細（budget_actuals）の登録・取消と、案件の実績合計（projects.actual_amount）の再計算を行う。
 *
 * - 明細への書き込みは、このサービスだけが行う（シーダーと移行処理を除く）。
 * - projects.actual_amount は明細の合計を保存する列。差額を足さず、常に明細から計算し直す。
 * - 明細は編集・削除しない。訂正は、反対の金額の明細を追加する取消で行う。
 * - 将来の会計システム連携も、このサービスに取り込み用の入口を追加して同じ経路を通す。
 *
 * 設計: materials/Design/budget-actuals/01-database-design.md（9章）、07-actual-entries.md（6章）
 */
class BudgetActualService
{
    /** 取消の明細の摘要の先頭に付ける文字列 */
    public const REVERSAL_PREFIX = '取消：';

    /** 元の明細に摘要がない場合の、取消の明細の摘要 */
    public const REVERSAL_DESCRIPTION = '取消';

    /** 実績合計の上限は、確定予算のこの倍数（桁の誤りを防ぐ） */
    public const TOTAL_LIMIT_MULTIPLIER = 2;

    /**
     * 明細を1件登録する（I6、I10、I11）。
     *
     * @param  CarbonInterface|string  $appliedOn  計上日
     * @param  CarbonInterface|null  $occurredAt  登録した日時。省略時は現在時刻。
     *                                           初期データの投入で、過去の入力を再現するときに指定する。
     */
    public function recordEntry(
        Project $project,
        int $amount,
        CarbonInterface|string $appliedOn,
        BudgetActualCategory $category,
        string $description,
        User $actor,
        ?CarbonInterface $occurredAt = null,
    ): BudgetActual {
        $occurredAt = $this->occurredAt($occurredAt);
        $appliedDate = Carbon::parse($appliedOn)->toDateString();
        $description = trim($description);

        if ($amount < 1) {
            throw new BudgetActualRuleException('支出額は 1 以上で入力してください。', 'amount');
        }
        if ($description === '') {
            throw new BudgetActualRuleException('摘要は必須です。', 'description');
        }

        return DB::transaction(function () use ($project, $amount, $appliedDate, $category, $description, $actor, $occurredAt): BudgetActual {
            $locked = $this->lockProject($project->getKey());

            $approvedOn = self::approvedOn($locked);
            if ($appliedDate < $approvedOn || $appliedDate > $occurredAt->toDateString()) {
                throw new BudgetActualRuleException(
                    sprintf('計上日は、承認日（%s）から本日までの日付を入力してください。', str_replace('-', '/', $approvedOn)),
                    'applied_on',
                );
            }

            $currentTotal = $this->sumFor($locked);
            if ($currentTotal + $amount > self::totalLimit($locked) + 0.005) {
                throw new BudgetActualRuleException(
                    '登録後の実績合計が、確定予算の2倍を超えます。金額を確認してください。',
                    'amount',
                );
            }

            $entry = $this->insert($locked, [
                'amount' => $amount,
                'applied_on' => $appliedDate,
                'category' => $category,
                'description' => mb_substr($description, 0, 255),
                'reverses_id' => null,
            ], $actor, $occurredAt);

            $this->afterChange($locked, $project, $currentTotal, $actor, $occurredAt);

            return $entry;
        });
    }

    /**
     * 明細を取り消す。反対の金額で、計上日・費目が同じ明細を登録する（I7〜I10）。
     *
     * @param  CarbonInterface|null  $occurredAt  取り消した日時。省略時は現在時刻。
     */
    public function reverseEntry(BudgetActual $entry, User $actor, ?CarbonInterface $occurredAt = null): BudgetActual
    {
        $occurredAt = $this->occurredAt($occurredAt);

        return DB::transaction(function () use ($entry, $actor, $occurredAt): BudgetActual {
            $locked = $this->lockProject($entry->project_id);

            /** @var BudgetActual $original */
            $original = BudgetActual::query()->whereKey($entry->getKey())->lockForUpdate()->firstOrFail();

            if (! $original->isReversibleKind()) {
                throw new BudgetActualRuleException('この明細は取り消せません。', 'entry');
            }
            if ($original->reversal()->exists()) {
                throw new BudgetActualRuleException('この明細は、すでに取り消されています。', 'entry');
            }

            $currentTotal = $this->sumFor($locked);
            if ($currentTotal - (float) $original->amount < -0.005) {
                throw new BudgetActualRuleException('取り消すと実績合計が 0 円を下回るため、取り消せません。', 'entry');
            }

            $description = $original->description !== null && trim($original->description) !== ''
                ? self::REVERSAL_PREFIX.$original->description
                : self::REVERSAL_DESCRIPTION;

            $reversal = $this->insert($locked, [
                'amount' => -1 * (float) $original->amount,
                'applied_on' => $original->applied_on->toDateString(),
                'category' => $original->category,
                'description' => mb_substr($description, 0, 255),
                'reverses_id' => $original->id,
            ], $actor, $occurredAt);

            $caller = $entry->relationLoaded('project') && $entry->project !== null ? $entry->project : $locked;
            $this->afterChange($locked, $caller, $currentTotal, $actor, $occurredAt);

            return $reversal;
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

    /**
     * 計上日の下限（承認日）。承認日がない場合は、案件の登録日（集計と同じ扱い）。
     */
    public static function approvedOn(Project $project): string
    {
        $base = $project->approved_at ?? $project->created_at ?? Carbon::now();

        return Carbon::parse($base)->toDateString();
    }

    /**
     * 実績合計の上限（確定予算の2倍）。
     */
    public static function totalLimit(Project $project): float
    {
        return (float) ($project->budget_amount ?? 0) * self::TOTAL_LIMIT_MULTIPLIER;
    }

    private function occurredAt(?CarbonInterface $occurredAt): Carbon
    {
        $occurredAt = $occurredAt !== null ? Carbon::instance($occurredAt) : Carbon::now();

        if ($occurredAt->toDateString() > Carbon::now()->toDateString()) {
            throw new DomainException('実績は、未来の日時で登録できません。');
        }

        return $occurredAt;
    }

    private function lockProject(int|string $projectId): Project
    {
        /** @var Project $locked */
        $locked = Project::query()->whereKey($projectId)->lockForUpdate()->firstOrFail();
        $this->assertCanHoldActuals($locked);

        return $locked;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function insert(Project $project, array $attributes, User $actor, Carbon $occurredAt): BudgetActual
    {
        $entry = new BudgetActual($attributes + [
            'project_id' => $project->id,
            'source' => BudgetActualSource::Manual,
            'external_id' => null,
            'created_by' => $actor->id,
        ]);
        $entry->created_at = $occurredAt;
        $entry->updated_at = $occurredAt;
        $entry->save();

        return $entry;
    }

    /**
     * 明細の登録・取消の後に、合計を書き込み（I1）、累計額の変更履歴を記録する。
     */
    private function afterChange(Project $locked, Project $caller, float $previousTotal, User $actor, Carbon $occurredAt): void
    {
        $total = $this->recalculate($locked);

        $history = new ProjectBudgetHistory([
            'project_id' => $locked->id,
            'user_id' => $actor->id,
            'old_actual_amount' => (int) round($previousTotal),
            'new_actual_amount' => (int) round($total),
        ]);
        $history->created_at = $occurredAt;
        $history->updated_at = $occurredAt;
        $history->save();

        $this->syncAmount($caller, $total);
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
