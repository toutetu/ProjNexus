<?php

namespace Tests\Unit;

use App\Models\Project;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * 進捗率と進捗の区分（設計 05-analysis-pages.md の 15.2。15.6 の T-B5）。
 */
class ProjectProgressTest extends TestCase
{
    /**
     * @return array<string, array{0: int, 1: int, 2: int, 3: string}> [タスクの件数, 完了の件数, 進捗率, 区分]
     */
    public static function cases(): array
    {
        return [
            'タスクなし' => [0, 0, 0, 'not_started'],
            '完了なし' => [2, 0, 0, 'not_started'],
            '1/201（0.5% 未満）' => [201, 1, 1, 'in_progress'],
            '1/2' => [2, 1, 50, 'in_progress'],
            '23/40（57.5%）' => [40, 23, 58, 'in_progress'],
            '17/19（89.47%）' => [19, 17, 89, 'in_progress'],
            '43/48（89.58%）' => [48, 43, 90, 'completing'],
            '179/200（89.5%）' => [200, 179, 90, 'completing'],
            '9/10' => [10, 9, 90, 'completing'],
            '199/200（99.5%）' => [200, 199, 99, 'completing'],
            '3/3' => [3, 3, 100, 'completed'],
        ];
    }

    #[DataProvider('cases')]
    public function test_progress_rate_and_band(int $taskCount, int $closedCount, int $rate, string $band): void
    {
        $this->assertSame($rate, Project::progressRate($taskCount, $closedCount));
        $this->assertSame($band, Project::progressBand($taskCount, $closedCount));
        $this->assertContains($band, Project::PROGRESS_BANDS);
    }

    /**
     * 区分が、絞り込み（scopeProgressBand）の条件と、凡例の進捗率の範囲の両方に一致する。
     */
    public function test_bands_match_the_filter_conditions_and_the_rate_ranges_for_all_counts(): void
    {
        $mismatches = [];

        for ($n = 1; $n <= 400; $n++) {
            $previousRate = -1;

            for ($c = 0; $c <= $n; $c++) {
                $rate = Project::progressRate($n, $c);
                $band = Project::progressBand($n, $c);

                $bandByCondition = match (true) {
                    $c === 0 => 'not_started',
                    $c === $n => 'completed',
                    200 * $c >= 179 * $n => 'completing',
                    default => 'in_progress',
                };
                $rateInRange = match ($band) {
                    'not_started' => $rate === 0,
                    'in_progress' => $rate >= 1 && $rate <= 89,
                    'completing' => $rate >= 90 && $rate <= 99,
                    'completed' => $rate === 100,
                    default => false,
                };

                if ($band !== $bandByCondition || ! $rateInRange || $rate < $previousRate) {
                    $mismatches[] = "{$c}/{$n}: {$rate}% {$band}";
                }

                $previousRate = $rate;
            }
        }

        $this->assertSame([], $mismatches);
    }
}
