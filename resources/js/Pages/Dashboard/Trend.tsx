import { Head, Link, router, usePage } from '@inertiajs/react';
import { BarChart3, LayoutDashboard, Wallet } from 'lucide-react';

import { type FilterOption, FilterSelect, PeriodFilter, type PeriodValue } from '@/Components/Dashboard/AnalysisFilters';
import AnalysisSummaryCards from '@/Components/Dashboard/AnalysisSummaryCards';
import CumulativeTrendChart from '@/Components/Dashboard/CumulativeTrendChart';
import MonthlyBudgetBars from '@/Components/Dashboard/MonthlyBudgetBars';
import {
    formatRate,
    formatYen,
    monthTickFormatter,
    toMonthParam,
} from '@/Components/Dashboard/budgetChartStyle';
import EmptyState from '@/Components/EmptyState';
import { Button } from '@/Components/ui/button';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { cn } from '@/lib/utils';
import type { PageProps } from '@/types';

interface MonthRow {
    month: string;
    budget: number;
    actual: number;
    rate: number;
    approvedInMonth: number;
    actualInMonth: number;
    isCurrent: boolean;
}

interface TrendProps {
    filters: { department: string | null; period: string; mode: 'cumulative' | 'monthly'; state: string | null };
    period: { preset: string; from: string | null; to: string; label: string };
    periodOptions: FilterOption[];
    currentMonth: string;
    /** 集計の範囲（全部門／部門名／担当案件） */
    scopeLabel: string;
    /** 部署の選択肢（全部門と各部門。申請者は空） */
    departmentOptions: FilterOption[];
    /** 選んでいる部署が、案件別の内訳を表示できる部門の場合の ID */
    drillableDepartment: number | null;
    months: MonthRow[];
    summary: { budget: number; actual: number; rate: number; approvedInPeriod: number; actualInPeriod: number };
    empty: boolean;
}

const MODE_OPTIONS: FilterOption[] = [
    { value: 'cumulative', label: '累計' },
    { value: 'monthly', label: '月ごと' },
];

const STATE_OPTIONS: FilterOption[] = [
    { value: 'active', label: '進行中' },
    { value: 'completed', label: '完了' },
];

const TH = 'px-3 py-2 font-medium';
const TD_NUM = 'px-3 py-2.5 text-right font-mono';

export default function DashboardTrend({
    filters,
    period,
    periodOptions,
    currentMonth,
    scopeLabel,
    departmentOptions,
    drillableDepartment,
    months,
    summary,
    empty,
}: TrendProps) {
    const { errors } = usePage<PageProps>().props;
    const formatMonth = monthTickFormatter(months.map((row) => row.month));
    const lastIsCurrent = months[months.length - 1]?.isCurrent ?? false;

    // 条件を変えると、すぐに表示を更新する（条件は URL に残す）
    const visit = (next: { department?: string; period?: PeriodValue; mode?: string; state?: string | null }) => {
        const periodValue: PeriodValue = next.period ?? {
            period: period.preset,
            ...(period.preset === 'custom' ? { from: period.from ?? undefined, to: period.to } : {}),
        };
        const department = next.department ?? filters.department;
        const mode = next.mode ?? filters.mode;
        const state = next.state !== undefined ? next.state : filters.state;
        router.get(
            route('dashboard.trend'),
            {
                ...(department ? { department } : {}),
                period: periodValue.period,
                ...(periodValue.period === 'custom' ? { from: periodValue.from, to: periodValue.to } : {}),
                mode,
                ...(state ? { state } : {}),
            },
            { preserveScroll: true },
        );
    };

    // 当月の承認額から、その月を集計期間にした部門別分析を開く（状況を引き継ぐ）
    const approvalsHref = (month: string) =>
        route('dashboard.departments', {
            period: 'custom',
            from: toMonthParam(month),
            to: toMonthParam(month),
            ...(filters.state ? { state: filters.state } : {}),
            ...(drillableDepartment !== null ? { department: drillableDepartment } : {}),
        });

    return (
        <AuthenticatedLayout
            activeKey="dashboard-trend"
            breadcrumb={[
                { label: '予算管理', icon: Wallet },
                { label: 'ダッシュボード', href: route('dashboard'), icon: LayoutDashboard },
                { label: '月次分析' },
            ]}
        >
            <Head title="月次分析" />

            <div className="mb-4">
                <h1 className="text-2xl font-bold text-brand-dark">月次分析</h1>
                <p className="mt-1 text-sm text-brand-muted">
                    表示期間：{period.label}　対象：{scopeLabel}
                </p>
            </div>

            <div className="mb-4 flex flex-wrap items-start gap-2 rounded-lg border border-brand-border bg-white p-3 shadow-sm">
                {departmentOptions.length > 0 && (
                    <FilterSelect
                        label="部署"
                        value={filters.department ?? ''}
                        options={departmentOptions}
                        onChange={(value) => visit({ department: value })}
                    />
                )}
                <PeriodFilter
                    label="表示期間"
                    preset={period.preset}
                    from={period.from}
                    to={period.to}
                    options={periodOptions}
                    maxMonth={currentMonth}
                    error={errors.from ?? errors.to}
                    onChange={(value) => visit({ period: value })}
                />
                <FilterSelect
                    label="表示方法"
                    value={filters.mode}
                    options={MODE_OPTIONS}
                    onChange={(value) => visit({ mode: value })}
                />
                <FilterSelect
                    label="状況"
                    value={filters.state ?? ''}
                    allLabel="すべて"
                    options={STATE_OPTIONS}
                    onChange={(value) => visit({ state: value || null })}
                />
                <Button type="button" variant="outline" size="sm" className="ml-auto" onClick={() => router.get(route('dashboard.trend'))}>
                    クリア
                </Button>
            </div>

            <div className="mb-4">
                <AnalysisSummaryCards
                    items={[
                        { label: '期間末の累計予算', value: formatYen(summary.budget), unit: '円' },
                        { label: '期間末の累計実績', value: formatYen(summary.actual), unit: '円', danger: summary.actual > summary.budget },
                        { label: '期間末の消化率', value: summary.rate.toFixed(1), unit: '%', danger: summary.rate > 100 },
                        { label: '期間内の実績', value: formatYen(summary.actualInPeriod), unit: '円' },
                    ]}
                />
            </div>

            {empty ? (
                <EmptyState icon={BarChart3} title="条件に合う承認済み案件がありません" />
            ) : (
                <>
                    <section className="mb-4 rounded-lg border border-brand-border bg-white p-5 shadow-sm">
                        <h2 className="text-lg font-semibold text-brand-dark">
                            {filters.mode === 'monthly' ? '月ごとの承認額と実績' : '月次 予算と実績（累計）'}
                        </h2>
                        <p className="mb-3 mt-0.5 text-xs text-brand-muted">
                            {filters.mode === 'monthly'
                                ? 'その月に承認された案件の予算額と、その月に計上された実績（万円）'
                                : `各月末時点の累計。表示期間より前の分も含む${lastIsCurrent ? '・点線は今月（集計中）' : ''}（万円）`}
                        </p>
                        {filters.mode === 'monthly' ? (
                            <MonthlyBudgetBars data={months} formatMonth={formatMonth} />
                        ) : (
                            <CumulativeTrendChart
                                data={months}
                                lastIsCurrent={lastIsCurrent}
                                formatMonth={formatMonth}
                                heightClass="h-[300px]"
                            />
                        )}
                    </section>
                    <section className="rounded-lg border border-brand-border bg-white p-5 shadow-sm">
                        <p className="mb-2 text-xs text-brand-muted">
                            「当月の承認額」をクリックすると、その月に承認された案件を部門別分析で表示します。
                        </p>
                        <div className="overflow-x-auto">
                            <table className="w-full text-sm">
                                <thead>
                                    <tr className="border-b border-brand-border text-left text-xs text-brand-muted">
                                        <th className={TH}>月</th>
                                        <th className={cn(TH, 'text-right')}>累計予算</th>
                                        <th className={cn(TH, 'text-right')}>累計実績</th>
                                        <th className={cn(TH, 'text-right')}>消化率</th>
                                        <th className={cn(TH, 'text-right')}>当月の承認額</th>
                                        <th className={cn(TH, 'text-right')}>当月の実績</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-brand-border">
                                    {months.map((row) => (
                                        <tr key={row.month}>
                                            <td className="px-3 py-2.5 font-mono text-brand-dark">
                                                {row.month}
                                                {row.isCurrent && <span className="ml-1 font-sans text-xs text-brand-muted">（集計中）</span>}
                                            </td>
                                            <td className={TD_NUM}>{formatYen(row.budget)}</td>
                                            <td className={cn(TD_NUM, row.actual > row.budget && 'text-brand-red')}>{formatYen(row.actual)}</td>
                                            <td className={cn(TD_NUM, row.rate > 100 && 'font-semibold text-brand-red')}>{formatRate(row.rate)}</td>
                                            <td className={TD_NUM}>
                                                {row.approvedInMonth > 0 ? (
                                                    <Link href={approvalsHref(row.month)} className="text-brand-blue hover:underline">
                                                        {formatYen(row.approvedInMonth)}
                                                    </Link>
                                                ) : (
                                                    formatYen(row.approvedInMonth)
                                                )}
                                            </td>
                                            <td className={TD_NUM}>{formatYen(row.actualInMonth)}</td>
                                        </tr>
                                    ))}
                                </tbody>
                                <tfoot>
                                    <tr className="border-t-2 border-brand-border font-semibold">
                                        <td className="px-3 py-2.5 text-brand-dark">期間内の合計</td>
                                        <td className={TD_NUM} />
                                        <td className={TD_NUM} />
                                        <td className={TD_NUM} />
                                        <td className={TD_NUM}>{formatYen(summary.approvedInPeriod)}</td>
                                        <td className={TD_NUM}>{formatYen(summary.actualInPeriod)}</td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    </section>
                </>
            )}
        </AuthenticatedLayout>
    );
}
