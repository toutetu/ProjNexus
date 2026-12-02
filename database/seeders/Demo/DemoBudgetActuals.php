<?php

namespace Database\Seeders\Demo;

use App\Enums\BudgetActualCategory;
use App\Models\Project;
use App\Models\User;
use App\Services\BudgetActualService;
use Carbon\CarbonImmutable;

/**
 * 承認済みのデモ案件について、月1回の実績の登録を再現する。
 * 設計: materials/Design/budget-actuals/03-demo-data.md（4章）、07-actual-entries.md（8章）
 *
 * 画面から明細を登録したときと同じ処理（BudgetActualService）を通すため、
 * 実績明細と累計額の変更履歴が両方できる。
 */
final class DemoBudgetActuals
{
    /** 実績を登録する時刻 */
    private const ENTRY_TIME = [15, 0];

    /** 費目を機材費にする登録の回（1回目から数える） */
    private const EQUIPMENT_ROUNDS = [4, 8, 12];

    /** 取消の例を作る案件（07 の 8.2） */
    public const REVERSAL_EXAMPLE_CODE = 'PRJ-SEED-0011';

    /** 取消の例：誤って登録した明細 */
    public const REVERSAL_EXAMPLE = [
        'amount' => 150_000,
        'category' => BudgetActualCategory::Equipment,
        'description' => '検証用端末（別案件の費用）',
        'time' => [15, 10],
    ];

    public function __construct(
        private readonly BudgetActualService $service,
        private readonly DemoCalendar $calendar,
    ) {
    }

    /**
     * @param  array<string, mixed>  $definition
     * @return CarbonImmutable|null 最後に登録した日時
     */
    public function record(Project $project, array $definition, User $actor): ?CarbonImmutable
    {
        $dates = $this->entryDates($project, $definition);
        $completed = $definition['completed'] !== null;
        $totals = $this->cumulativeTotals((int) $definition['actual'], count($dates), $completed);
        $keyword = (string) ($definition['keyword'] ?? $project->title);

        $lastAt = null;
        $previousTotal = 0;
        foreach ($dates as $i => $date) {
            $amount = $totals[$i] - $previousTotal;
            $previousTotal = $totals[$i];
            if ($amount <= 0) {
                continue;
            }

            $at = $this->calendar->notAfterNow($date->setTime(...self::ENTRY_TIME));
            [$category, $description] = $this->categoryAndDescription($i, count($dates), $completed, $keyword, $date);
            $this->service->recordEntry($project, $amount, $date->toDateString(), $category, $description, $actor, $at);
            $lastAt = $this->later($lastAt, $at);

            if ($i === 0 && $definition['code'] === self::REVERSAL_EXAMPLE_CODE) {
                $lastAt = $this->later($lastAt, $this->recordReversalExample($project, $date, $actor));
            }
        }

        return $lastAt;
    }

    /**
     * 費目と摘要（07 の 8.1）。上から順に判定する。
     *
     * @return array{0: BudgetActualCategory, 1: string}
     */
    private function categoryAndDescription(int $index, int $count, bool $completed, string $keyword, CarbonImmutable $date): array
    {
        $round = $index + 1;

        return match (true) {
            $index === 0 => [BudgetActualCategory::License, "{$keyword}の開発ツール利用料"],
            $completed && $count >= 3 && $round === $count => [BudgetActualCategory::Other, "{$keyword}の移行作業と利用者研修"],
            in_array($round, self::EQUIPMENT_ROUNDS, true) => [BudgetActualCategory::Equipment, "{$keyword}の検証用機材"],
            default => [BudgetActualCategory::Outsourcing, "{$keyword}の開発委託（{$date->month}月分）"],
        };
    }

    /**
     * 取消の例（07 の 8.2）。1回目の登録日に誤って登録した明細と、翌日 10:00 の取消。
     *
     * @return CarbonImmutable 取消の日時
     */
    private function recordReversalExample(Project $project, CarbonImmutable $date, User $actor): CarbonImmutable
    {
        $example = self::REVERSAL_EXAMPLE;
        $registeredAt = $this->calendar->notAfterNow($date->setTime(...$example['time']));
        $entry = $this->service->recordEntry(
            $project,
            $example['amount'],
            $date->toDateString(),
            $example['category'],
            $example['description'],
            $actor,
            $registeredAt,
        );

        $reversedAt = $this->calendar->notAfterNow($date->addDay()->setTime(10, 0));
        $this->service->reverseEntry($entry, $actor, $reversedAt);

        return $reversedAt;
    }

    private function later(?CarbonImmutable $a, CarbonImmutable $b): CarbonImmutable
    {
        return $a === null || $b->greaterThan($a) ? $b : $a;
    }

    /**
     * 登録する日（03 の 4.1）。
     *
     * @param  array<string, mixed>  $definition
     * @return list<CarbonImmutable>
     */
    private function entryDates(Project $project, array $definition): array
    {
        $today = $this->calendar->today();
        $approvedDay = CarbonImmutable::instance($project->approved_at)->startOfDay();
        $from = $approvedDay->addDays(12);
        $completedDay = $definition['completed'] !== null
            ? $this->calendar->at($definition['completed'], '00:00')
            : null;
        $limit = $completedDay ?? $today;
        $entryDay = (int) $definition['entry_day'];

        $dates = [];
        $month = $from->startOfMonth();
        while (true) {
            $date = $month->setDay(min($entryDay, $month->daysInMonth));
            if ($date->greaterThan($limit)) {
                break;
            }
            if ($date->greaterThanOrEqualTo($from)) {
                $dates[] = $date;
            }
            $month = $month->addMonthNoOverflow()->startOfMonth();
        }

        if ($completedDay !== null) {
            // 完了した月の登録は完了日に行う
            $last = end($dates);
            if ($last !== false && $last->format('Y-m') === $completedDay->format('Y-m')) {
                array_pop($dates);
            }
            $dates[] = $completedDay;
        }

        if ($dates === []) {
            $fallback = $approvedDay->addDays(10);
            $dates[] = $fallback->greaterThan($today) ? $today : $fallback;
        }

        return $dates;
    }

    /**
     * 各登録後の累計額（03 の 4.2）。最初の登録の重みは 0.6、完了した案件で登録が3件以上なら最後は 0.8。
     * 各登録の金額は、累計額の差とする。
     *
     * @return list<int>
     */
    private function cumulativeTotals(int $actual, int $count, bool $completed): array
    {
        $weights = array_fill(0, $count, 1.0);
        $weights[0] = 0.6;
        if ($completed && $count >= 3) {
            $weights[$count - 1] = 0.8;
        }

        $sum = array_sum($weights);
        $running = 0.0;
        $totals = [];
        foreach ($weights as $i => $weight) {
            $running += $weight;
            $totals[] = $i === $count - 1
                ? $actual
                : (int) (round($actual * $running / $sum / 1000) * 1000);
        }

        return $totals;
    }
}
