<?php

namespace Database\Seeders\Demo;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * デモデータの日付を、シーダーを実行した日（投入日）を基準に計算する。
 *
 * 記法（materials/Design/budget-actuals/03-demo-data.md の2章）
 * - [n, dd]   … M-n/dd：投入日が属する月の n か月前の dd 日（その月の日数を超える場合は月末日）
 * - ['D', n]  … D-n：投入日の n 日前
 */
final class DemoCalendar
{
    private readonly CarbonImmutable $now;

    private readonly CarbonImmutable $today;

    private readonly CarbonImmutable $monthStart;

    public function __construct(CarbonInterface $now)
    {
        $this->now = CarbonImmutable::instance($now);
        $this->today = $this->now->startOfDay();
        $this->monthStart = $this->today->startOfMonth();
    }

    public function now(): CarbonImmutable
    {
        return $this->now;
    }

    public function today(): CarbonImmutable
    {
        return $this->today;
    }

    /**
     * @param  array{0: int|string, 1: int}  $spec  [n, dd] または ['D', n]
     * @param  string  $time  "HH:MM"
     */
    public function at(array $spec, string $time): CarbonImmutable
    {
        [$hour, $minute] = array_map('intval', explode(':', $time));

        if ($spec[0] === 'D') {
            return $this->today->subDays($spec[1])->setTime($hour, $minute);
        }

        $month = $this->monthStart->subMonthsNoOverflow((int) $spec[0]);

        return $month->setDay(min($spec[1], $month->daysInMonth))->setTime($hour, $minute);
    }

    /**
     * 投入日の n 日後（負の値は n 日前）の日付。状態確認用タスクの期間に使う。
     */
    public function relativeDay(int $days): CarbonImmutable
    {
        return $this->today->addDays($days);
    }

    /**
     * 未来の日時を投入日時に丸める（記録の日時が投入日時を超えないようにする）。
     */
    public function notAfterNow(CarbonImmutable $at): CarbonImmutable
    {
        return $at->greaterThan($this->now) ? $this->now : $at;
    }
}
