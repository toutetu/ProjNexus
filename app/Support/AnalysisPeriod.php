<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use LogicException;

/**
 * 分析の集計期間。
 * 定義: materials/Design/budget-actuals/05-analysis-pages.md の5章
 *
 * - 直近 n か月：今月とその前の n か月（開始は n か月前の月の1日、終了は今日）
 * - 今年度：直近の4月1日から今日まで
 * - 全期間：開始なし、終了は今日
 * - 期間指定：開始月の1日から終了月の末日まで（終了月が今月の場合は今日）
 */
final class AnalysisPeriod
{
    public const LAST6 = 'last6';

    public const LAST12 = 'last12';

    public const FISCAL = 'fiscal';

    public const ALL = 'all';

    public const CUSTOM = 'custom';

    /** 部門別分析で選べる集計期間 */
    public const DEPARTMENT_PRESETS = [self::LAST6, self::LAST12, self::FISCAL, self::ALL, self::CUSTOM];

    /** 月次分析で選べる表示期間（累計はもともと全期間を対象にするため、全期間は選べない） */
    public const TREND_PRESETS = [self::LAST6, self::LAST12, self::FISCAL, self::CUSTOM];

    public const LABELS = [
        self::LAST6 => '直近6か月',
        self::LAST12 => '直近12か月',
        self::FISCAL => '今年度',
        self::ALL => '全期間',
        self::CUSTOM => '期間指定',
    ];

    /** 年度の開始月 */
    public const FISCAL_START_MONTH = 4;

    /** 期間指定で選べる最大の月数 */
    public const MAX_CUSTOM_MONTHS = 36;

    private const MONTH_PATTERN = '/^\d{4}-(0[1-9]|1[0-2])$/';

    private function __construct(
        public readonly string $preset,
        /** 開始日（全期間は null） */
        public readonly ?CarbonImmutable $start,
        /** 終了日（今日、または終了月の末日） */
        public readonly CarbonImmutable $end,
    ) {}

    /**
     * 要求のパラメータ（period、from、to）の検査ルール。
     *
     * @param  list<string>  $presets
     * @return array<string, list<mixed>>
     */
    public static function rules(array $presets): array
    {
        return [
            'period' => ['nullable', Rule::in($presets)],
            'from' => ['nullable', 'required_if:period,'.self::CUSTOM, 'regex:'.self::MONTH_PATTERN],
            'to' => ['nullable', 'required_if:period,'.self::CUSTOM, 'regex:'.self::MONTH_PATTERN],
        ];
    }

    /**
     * 検査済みのパラメータから集計期間を求める。
     *
     * @param  array<string, mixed>  $input
     */
    public static function fromInput(array $input, string $default, ?CarbonInterface $now = null): self
    {
        $preset = (string) ($input['period'] ?? $default);

        return self::make($preset, $input['from'] ?? null, $input['to'] ?? null, $now);
    }

    /**
     * 期間指定の内容が条件（開始月が終了月以前、終了月が今月以前、36か月以内）に合わないときは、入力エラーにする。
     */
    public static function make(string $preset, ?string $from = null, ?string $to = null, ?CarbonInterface $now = null): self
    {
        $today = CarbonImmutable::instance($now ?? Carbon::now())->startOfDay();
        $thisMonth = $today->startOfMonth();

        return match ($preset) {
            self::LAST6 => new self($preset, $thisMonth->subMonthsNoOverflow(6), $today),
            self::LAST12 => new self($preset, $thisMonth->subMonthsNoOverflow(12), $today),
            self::FISCAL => new self($preset, self::fiscalYearStart($today), $today),
            self::ALL => new self($preset, null, $today),
            self::CUSTOM => self::custom($from, $to, $today),
            default => throw new InvalidArgumentException("Unknown analysis period: {$preset}"),
        };
    }

    /**
     * @param  list<string>  $presets
     * @return list<array{value: string, label: string}>
     */
    public static function options(array $presets): array
    {
        return array_map(
            static fn (string $preset): array => ['value' => $preset, 'label' => self::LABELS[$preset]],
            $presets,
        );
    }

    public function startDate(): ?string
    {
        return $this->start?->toDateString();
    }

    public function endDate(): string
    {
        return $this->end->toDateString();
    }

    /**
     * 日付（Y-m-d）が集計期間に含まれるか。開始日と終了日の当日を含む。
     */
    public function contains(string $date): bool
    {
        return ($this->start === null || $date >= $this->start->toDateString())
            && $date <= $this->end->toDateString();
    }

    /**
     * 表示：「2025/12〜2026/12」。全期間は「全期間（〜2026/12）」。
     */
    public function label(): string
    {
        $end = $this->end->format('Y/m');

        return $this->start === null ? "全期間（〜{$end}）" : $this->start->format('Y/m').'〜'.$end;
    }

    /**
     * 集計期間の各月の1日（開始月から終了月まで）。
     *
     * @return list<CarbonImmutable>
     */
    public function months(): array
    {
        if ($this->start === null) {
            throw new LogicException('全期間には、月の一覧がありません。');
        }

        $months = [];
        for ($month = $this->start->startOfMonth(); $month->lessThanOrEqualTo($this->end); $month = $month->addMonthNoOverflow()) {
            $months[] = $month;
        }

        return $months;
    }

    /**
     * @return array{preset: string, from: string|null, to: string, label: string}
     */
    public function toArray(): array
    {
        return [
            'preset' => $this->preset,
            'from' => $this->start?->format('Y-m'),
            'to' => $this->end->format('Y-m'),
            'label' => $this->label(),
        ];
    }

    private static function fiscalYearStart(CarbonImmutable $today): CarbonImmutable
    {
        $year = $today->month >= self::FISCAL_START_MONTH ? $today->year : $today->year - 1;

        return $today->setDate($year, self::FISCAL_START_MONTH, 1);
    }

    private static function custom(?string $from, ?string $to, CarbonImmutable $today): self
    {
        $start = self::parseMonth($from, $today);
        $endMonth = self::parseMonth($to, $today);

        $errors = [];
        if ($start === null) {
            $errors['from'] = '開始月を選んでください。';
        }
        if ($endMonth === null) {
            $errors['to'] = '終了月を選んでください。';
        }
        if ($start !== null && $endMonth !== null) {
            $length = self::monthIndex($endMonth) - self::monthIndex($start) + 1;
            if ($length < 1) {
                $errors['from'] = '開始月は、終了月と同じか、それより前の月にしてください。';
            } elseif ($endMonth->greaterThan($today->startOfMonth())) {
                $errors['to'] = '終了月は、今月か、それより前の月にしてください。';
            } elseif ($length > self::MAX_CUSTOM_MONTHS) {
                $errors['to'] = '期間は'.self::MAX_CUSTOM_MONTHS.'か月以内にしてください。';
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $end = $endMonth->isSameMonth($today) ? $today : $endMonth->endOfMonth()->startOfDay();

        return new self(self::CUSTOM, $start, $end);
    }

    private static function parseMonth(?string $value, CarbonImmutable $today): ?CarbonImmutable
    {
        if ($value === null || preg_match(self::MONTH_PATTERN, $value) !== 1) {
            return null;
        }

        [$year, $month] = array_map('intval', explode('-', $value));

        return $today->setDate($year, $month, 1);
    }

    private static function monthIndex(CarbonInterface $date): int
    {
        return $date->year * 12 + $date->month;
    }
}
