<?php

namespace Database\Seeders\Demo;

use App\Models\Project;
use App\Models\User;
use App\Services\BudgetActualService;
use Carbon\CarbonImmutable;

/**
 * 承認済みのデモ案件について、月1回の実績入力を再現する（4章）。
 *
 * 画面から累計額を入力したときと同じ処理（BudgetActualService）を通すため、
 * 実績明細と累計額の変更履歴が両方できる。
 */
final class DemoBudgetActuals
{
    /** 実績を入力する時刻 */
    private const ENTRY_TIME = [15, 0];

    public function __construct(
        private readonly BudgetActualService $service,
        private readonly DemoCalendar $calendar,
    ) {
    }

    /**
     * @param  array<string, mixed>  $definition
     * @return CarbonImmutable|null 最後に入力した日時
     */
    public function record(Project $project, array $definition, User $actor): ?CarbonImmutable
    {
        $dates = $this->entryDates($project, $definition);
        $totals = $this->cumulativeTotals((int) $definition['actual'], count($dates), $definition['completed'] !== null);

        $lastAt = null;
        foreach ($dates as $i => $date) {
            $lastAt = $this->calendar->notAfterNow($date->setTime(...self::ENTRY_TIME));
            $this->service->recordManualTotal($project, $totals[$i], $actor, $lastAt);
        }

        return $lastAt;
    }

    /**
     * 入力する日（4.1）。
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
            // 完了した月の入力は完了日に行う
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
     * 各入力後の累計額（4.2）。最初の入力の重みは 0.6、完了した案件で入力が3件以上なら最後は 0.8。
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
