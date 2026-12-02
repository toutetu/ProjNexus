<?php

namespace Tests\Unit;

use App\Support\AnalysisPeriod;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * 集計期間（設計 05-analysis-pages.md の5章。11章 T-P1、T-P2、T-P9）。
 */
class AnalysisPeriodTest extends TestCase
{
    private const NOW = '2026-12-01 10:00:00';

    public function test_presets_resolve_start_and_end_dates(): void
    {
        $now = Carbon::parse(self::NOW);

        $last6 = AnalysisPeriod::make(AnalysisPeriod::LAST6, now: $now);
        $this->assertSame(['2026-06-01', '2026-12-01'], [$last6->startDate(), $last6->endDate()]);
        $this->assertSame('2026/06〜2026/12', $last6->label());
        $this->assertCount(7, $last6->months());

        $last12 = AnalysisPeriod::make(AnalysisPeriod::LAST12, now: $now);
        $this->assertSame(['2025-12-01', '2026-12-01'], [$last12->startDate(), $last12->endDate()]);
        $this->assertSame('2025/12〜2026/12', $last12->label());
        $this->assertCount(13, $last12->months());

        $fiscal = AnalysisPeriod::make(AnalysisPeriod::FISCAL, now: $now);
        $this->assertSame(['2026-04-01', '2026-12-01'], [$fiscal->startDate(), $fiscal->endDate()]);
        $this->assertCount(9, $fiscal->months());

        $all = AnalysisPeriod::make(AnalysisPeriod::ALL, now: $now);
        $this->assertNull($all->startDate());
        $this->assertSame(
            ['preset' => 'all', 'from' => null, 'to' => '2026-12', 'label' => '全期間（〜2026/12）'],
            $all->toArray(),
        );
    }

    public function test_fiscal_year_starts_in_april(): void
    {
        $start = static fn (string $now): ?string => AnalysisPeriod::make(AnalysisPeriod::FISCAL, now: Carbon::parse($now))->startDate();

        $this->assertSame('2026-04-01', $start('2027-01-15 09:00:00'));
        $this->assertSame('2026-04-01', $start('2027-03-31 23:00:00'));
        $this->assertSame('2027-04-01', $start('2027-04-01 00:30:00'));
    }

    public function test_recent_months_do_not_overflow_at_month_end(): void
    {
        $period = AnalysisPeriod::make(AnalysisPeriod::LAST6, now: Carbon::parse('2026-08-31 12:00:00'));

        $this->assertSame(['2026-02-01', '2026-08-31'], [$period->startDate(), $period->endDate()]);
        $this->assertSame('2026-02', $period->months()[0]->format('Y-m'));
    }

    public function test_custom_period_ends_at_month_end_or_today(): void
    {
        $now = Carbon::parse(self::NOW);

        $past = AnalysisPeriod::make(AnalysisPeriod::CUSTOM, '2026-01', '2026-02', $now);
        $this->assertSame(['2026-01-01', '2026-02-28'], [$past->startDate(), $past->endDate()]);
        $this->assertSame('2026/01〜2026/02', $past->label());

        $current = AnalysisPeriod::make(AnalysisPeriod::CUSTOM, '2026-11', '2026-12', $now);
        $this->assertSame(['2026-11-01', '2026-12-01'], [$current->startDate(), $current->endDate()]);
        $this->assertCount(2, $current->months());

        $leap = AnalysisPeriod::make(AnalysisPeriod::CUSTOM, '2024-02', '2024-02', $now);
        $this->assertSame('2024-02-29', $leap->endDate());

        $longest = AnalysisPeriod::make(AnalysisPeriod::CUSTOM, '2023-12', '2026-11', $now);
        $this->assertCount(AnalysisPeriod::MAX_CUSTOM_MONTHS, $longest->months());
    }

    public function test_contains_includes_start_and_end_dates(): void
    {
        $period = AnalysisPeriod::make(AnalysisPeriod::CUSTOM, '2026-01', '2026-03', Carbon::parse(self::NOW));

        $this->assertTrue($period->contains('2026-01-01'));
        $this->assertTrue($period->contains('2026-03-31'));
        $this->assertFalse($period->contains('2025-12-31'));
        $this->assertFalse($period->contains('2026-04-01'));
    }

    /**
     * @return array<string, array{0: string|null, 1: string|null, 2: string}>
     */
    public static function invalidCustomPeriods(): array
    {
        return [
            '開始が終了より後' => ['2026-05', '2026-04', 'from'],
            '終了が未来' => ['2026-10', '2027-01', 'to'],
            '36か月を超える' => ['2023-11', '2026-11', 'to'],
            '形式の誤り' => ['2026/01', '2026-02', 'from'],
            '開始月なし' => [null, '2026-02', 'from'],
        ];
    }

    #[DataProvider('invalidCustomPeriods')]
    public function test_invalid_custom_periods_are_rejected(?string $from, ?string $to, string $field): void
    {
        try {
            AnalysisPeriod::make(AnalysisPeriod::CUSTOM, $from, $to, Carbon::parse(self::NOW));
            $this->fail('入力エラーにならなかった');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey($field, $exception->errors());
        }
    }
}
