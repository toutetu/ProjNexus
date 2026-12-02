<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * 分析ページの基準値（設計 05-analysis-pages.md の10章。11章 T-P13、T-P14）と、進捗の区分の基準値（15.5。T-B6）。
 * デモデータを基準日 2026-12-01 で投入した場合の値と照合する。
 */
class AnalysisReferenceValuesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-01 10:00:00');
        $this->seed();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    private function props(string $email, string $route, array $query = []): array
    {
        $user = User::query()->where('email', $email)->firstOrFail();
        $response = $this->actingAs($user)->get(route($route, $query, absolute: false));
        $response->assertOk();

        return $response->viewData('page')['props'];
    }

    private function departmentId(string $name): int
    {
        return (int) Department::query()->where('name', $name)->value('id');
    }

    /**
     * @param  array<string, mixed>  $summary
     * @return list<mixed>
     */
    private function totals(array $summary): array
    {
        return [$summary['count'], $summary['budget'], $summary['actual'], $summary['rate']];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<list<mixed>>
     */
    private function departmentRows(array $rows): array
    {
        return array_map(
            static fn (array $row): array => [$row['name'], $row['count'], $row['budget'], $row['actual'], $row['rate'], $row['alertCount']],
            $rows,
        );
    }

    /**
     * @param  list<array<string, mixed>>  $months
     * @return list<list<mixed>>
     */
    private function monthRows(array $months): array
    {
        return array_map(
            static fn (array $row): array => [$row['month'], $row['budget'], $row['actual'], $row['rate'], $row['approvedInMonth'], $row['actualInMonth']],
            $months,
        );
    }

    public function test_department_analysis_matches_design_values(): void
    {
        $hq = 'hq@example.com';

        // 10.1 部門別分析（本部管理者）
        $last12 = $this->props($hq, 'dashboard.departments');
        $this->assertSame([25, 107_300_000.0, 66_925_000.0, 62.4], $this->totals($last12['summary']));
        $this->assertSame([
            ['開発1部', 11, 59_000_000.0, 33_428_000.0, 56.7, 2],
            ['開発2部', 7, 27_100_000.0, 19_265_000.0, 71.1, 1],
            ['開発3部', 7, 21_200_000.0, 14_232_000.0, 67.1, 1],
        ], $this->departmentRows($last12['rows']));

        $this->assertSame([15, 71_700_000.0, 31_995_000.0, 44.6], $this->totals($this->props($hq, 'dashboard.departments', ['state' => 'active'])['summary']));
        $this->assertSame([10, 35_600_000.0, 34_930_000.0, 98.1], $this->totals($this->props($hq, 'dashboard.departments', ['state' => 'completed'])['summary']));
        $this->assertSame([25, 107_300_000.0, 66_925_000.0, 62.4], $this->totals($this->props($hq, 'dashboard.departments', ['period' => 'all'])['summary']));

        $last6 = $this->props($hq, 'dashboard.departments', ['period' => 'last6']);
        $this->assertSame([14, 67_200_000.0, 27_135_000.0, 40.4], $this->totals($last6['summary']));
        $this->assertSame([
            ['開発1部', 7, 44_600_000.0, 19_378_000.0, 43.4, 2],
            ['開発2部', 3, 10_900_000.0, 2_715_000.0, 24.9, 0],
            ['開発3部', 4, 11_700_000.0, 5_042_000.0, 43.1, 1],
        ], $this->departmentRows($last6['rows']));

        $fiscal = $this->props($hq, 'dashboard.departments', ['period' => 'fiscal']);
        $this->assertSame([17, 78_700_000.0, 39_085_000.0, 49.7], $this->totals($fiscal['summary']));
        $this->assertSame([
            ['開発1部', 7, 44_600_000.0, 19_378_000.0, 43.4, 2],
            ['開発2部', 5, 19_000_000.0, 11_355_000.0, 59.8, 1],
            ['開発3部', 5, 15_100_000.0, 8_352_000.0, 55.3, 1],
        ], $this->departmentRows($fiscal['rows']));

        $dev2 = $this->props($hq, 'dashboard.departments', ['department' => $this->departmentId('開発2部')]);
        $this->assertSame([
            ['開発2部 旧基盤撤去フェーズ1', '2026-05-15', false, 108.0],
            ['ログ収集基盤の統合', '2026-04-24', true, 105.0],
            ['生産実績データ連携 API', '2026-01-09', true, 98.0],
            ['テスト環境のコンテナ化', '2026-03-04', true, 96.9],
            ['再申請：設備保全データ連携（要件補強版）', '2026-08-28', false, 35.0],
            ['開発2部 CI 高速化基盤整備', '2026-09-11', false, 30.0],
            ['部品発注ワークフロー改善', '2026-11-13', false, 10.0],
        ], array_map(static fn (array $row): array => [$row['title'], $row['approvedOn'], $row['isCompleted'], $row['rate']], $dev2['rows']));
    }

    public function test_monthly_analysis_matches_design_values(): void
    {
        $hq = 'hq@example.com';

        // 10.2 月次分析（全部門、直近12か月）
        $last12 = $this->props($hq, 'dashboard.trend', ['period' => 'last12']);
        $this->assertSame([
            ['2025/12', 6_000_000.0, 0.0, 0.0, 6_000_000.0, 0.0],
            ['2026/01', 14_700_000.0, 794_000.0, 5.4, 8_700_000.0, 794_000.0],
            ['2026/02', 21_300_000.0, 3_835_000.0, 18.0, 6_600_000.0, 3_041_000.0],
            ['2026/03', 28_600_000.0, 8_809_000.0, 30.8, 7_300_000.0, 4_974_000.0],
            ['2026/04', 32_200_000.0, 14_997_000.0, 46.6, 3_600_000.0, 6_188_000.0],
            ['2026/05', 40_100_000.0, 21_722_000.0, 54.2, 7_900_000.0, 6_725_000.0],
            ['2026/06', 48_700_000.0, 28_037_000.0, 57.6, 8_600_000.0, 6_315_000.0],
            ['2026/07', 51_100_000.0, 34_083_000.0, 66.7, 2_400_000.0, 6_046_000.0],
            ['2026/08', 74_400_000.0, 39_003_000.0, 52.4, 23_300_000.0, 4_920_000.0],
            ['2026/09', 88_800_000.0, 45_905_000.0, 51.7, 14_400_000.0, 6_902_000.0],
            ['2026/10', 101_300_000.0, 54_955_000.0, 54.2, 12_500_000.0, 9_050_000.0],
            ['2026/11', 107_300_000.0, 66_925_000.0, 62.4, 6_000_000.0, 11_970_000.0],
            ['2026/12', 107_300_000.0, 66_925_000.0, 62.4, 0.0, 0.0],
        ], $this->monthRows($last12['months']));

        $last6 = $this->props($hq, 'dashboard.trend');
        $this->assertSame([67_200_000.0, 45_203_000.0], [$last6['summary']['approvedInPeriod'], $last6['summary']['actualInPeriod']]);

        $dev2 = $this->props($hq, 'dashboard.trend', ['department' => $this->departmentId('開発2部')]);
        $this->assertSame([
            ['2026/06', 16_200_000.0, 9_348_000.0, 57.7, 0.0, 2_934_000.0],
            ['2026/07', 16_200_000.0, 11_533_000.0, 71.2, 0.0, 2_185_000.0],
            ['2026/08', 20_300_000.0, 13_259_000.0, 65.3, 4_100_000.0, 1_726_000.0],
            ['2026/09', 23_300_000.0, 15_145_000.0, 65.0, 3_000_000.0, 1_886_000.0],
            ['2026/10', 23_300_000.0, 16_903_000.0, 72.5, 0.0, 1_758_000.0],
            ['2026/11', 27_100_000.0, 19_265_000.0, 71.1, 3_800_000.0, 2_362_000.0],
            ['2026/12', 27_100_000.0, 19_265_000.0, 71.1, 0.0, 0.0],
        ], $this->monthRows($dev2['months']));
    }

    public function test_role_specific_values_match_design(): void
    {
        // 10.3 部門管理者（開発1部）
        $manager = 'dept@example.com';
        $departments = $this->props($manager, 'dashboard.departments');
        $this->assertSame('departments', $departments['mode']);
        $this->assertSame([25, 107_300_000.0, 66_925_000.0, 62.4], $this->totals($departments['summary']));
        $this->assertSame([true, false, false], array_column($departments['rows'], 'isOwn'));
        $this->assertSame([true, false, false], array_column($departments['rows'], 'drillable'));
        $this->assertSame(11, $this->props($manager, 'dashboard.departments', ['department' => $this->departmentId('開発1部')])['summary']['count']);

        $trend = $this->props($manager, 'dashboard.trend');
        $this->assertSame(['全部門', '開発1部（自部門）', '開発2部', '開発3部'], array_column($trend['departmentOptions'], 'label'));
        $this->assertSame([
            ['2026/06', 23_000_000.0, 13_390_000.0, 58.2, 8_600_000.0, 1_640_000.0],
            ['2026/07', 23_000_000.0, 15_222_000.0, 66.2, 0.0, 1_832_000.0],
            ['2026/08', 38_700_000.0, 17_257_000.0, 44.6, 15_700_000.0, 2_035_000.0],
            ['2026/09', 46_500_000.0, 20_749_000.0, 44.6, 7_800_000.0, 3_492_000.0],
            ['2026/10', 59_000_000.0, 25_952_000.0, 44.0, 12_500_000.0, 5_203_000.0],
            ['2026/11', 59_000_000.0, 33_428_000.0, 56.7, 0.0, 7_476_000.0],
            ['2026/12', 59_000_000.0, 33_428_000.0, 56.7, 0.0, 0.0],
        ], $this->monthRows($trend['months']));

        $managerDashboard = $this->props($manager, 'dashboard');
        $this->assertSame([59_000_000.0, 27_100_000.0, 21_200_000.0], array_column($managerDashboard['departmentBudget'], 'budget'));
        $this->assertSame([true, false, false], array_column($managerDashboard['departmentBudget'], 'isOwn'));

        // 10.3 申請者（開発1部の小林）
        $applicant = 'applicant@example.com';
        $own = $this->props($applicant, 'dashboard.departments');
        $this->assertSame('projects', $own['mode']);
        $this->assertSame([3, 25_300_000.0, 12_360_000.0, 48.9], $this->totals($own['summary']));
        $this->assertSame([
            ['設備台帳データ移行', '2025-12-16', true, 97.0],
            ['次世代 EAM システム開発', '2026-08-14', false, 36.5],
            ['EAM 次世代ワークフロー改善', '2026-09-04', false, 30.0],
        ], array_map(static fn (array $row): array => [$row['title'], $row['approvedOn'], $row['isCompleted'], $row['rate']], $own['rows']));

        $applicantDashboard = $this->props($applicant, 'dashboard');
        $this->assertSame([['開発1部', 25_300_000.0, 12_360_000.0]], array_map(
            static fn (array $row): array => [$row['name'], $row['budget'], $row['actual']],
            $applicantDashboard['departmentBudget'],
        ));
        $this->assertSame([], $applicantDashboard['trendOptions']);
        $this->assertSame([6_000_000.0, 5_820_000.0], [$applicantDashboard['budgetTrend'][0]['budget'], $applicantDashboard['budgetTrend'][0]['actual']]);
        $this->assertSame([25_300_000.0, 12_360_000.0], [$applicantDashboard['budgetTrend'][6]['budget'], $applicantDashboard['budgetTrend'][6]['actual']]);
    }

    public function test_kpi_destinations_show_the_same_numbers(): void
    {
        // 10.4 KPI の移動先
        foreach (['hq@example.com' => 15, 'dept@example.com' => 7, 'applicant@example.com' => 2] as $email => $count) {
            $this->assertSame($count, $this->props($email, 'dashboard')['kpi']['activeProjects'], $email);
            $this->assertSame($count, $this->props($email, 'projects.index', ['tab' => 'dev', 'progress' => 'active'])['projects']['total'], $email);
        }

        $this->assertSame(4, $this->props('hq@example.com', 'projects.index', ['tab' => 'approval', 'filter' => 'pending'])['projects']['total']);
        $this->assertSame(62.4, $this->props('hq@example.com', 'projects.index', ['tab' => 'budget'])['budgetSummary']['averageConsumptionRate']);
    }

    public function test_progress_filters_show_the_reference_numbers(): void
    {
        // 15.5 進捗の区分（本部管理者、承認済み 25 件）
        $list = fn (array $query): array => $this->props('hq@example.com', 'projects.index', ['tab' => 'dev', ...$query])['projects'];

        $this->assertSame(25, $list([])['total']);
        foreach (['not_started' => 1, 'in_progress' => 14, 'completing' => 0, 'completed' => 10] as $band => $count) {
            $this->assertSame($count, $list(['progress' => $band])['total'], $band);
        }

        // 完了したタスクがなく、進行中のタスクがある案件は、未着手に入る
        $notStarted = $list(['progress' => 'not_started'])['data'];
        $this->assertSame(
            [['部品発注ワークフロー改善', 8, 0, 1, 0, 'not_started']],
            array_map(static fn (array $row): array => [
                $row['title'], $row['taskCount'], $row['closedTaskCount'], $row['inProgressTaskCount'], $row['progressRate'], $row['progressBand'],
            ], $notStarted),
        );
    }
}
