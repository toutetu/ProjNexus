import { Head, router, usePage } from '@inertiajs/react';
import { BarChart3, LayoutDashboard, Wallet } from 'lucide-react';

import { type FilterOption, FilterSelect, PeriodFilter, type PeriodValue } from '@/Components/Dashboard/AnalysisFilters';
import AnalysisSummaryCards from '@/Components/Dashboard/AnalysisSummaryCards';
import {
    type AnalysisSummary,
    type DepartmentAnalysisRow,
    DepartmentTable,
    type ProjectAnalysisRow,
    ProjectTable,
} from '@/Components/Dashboard/AnalysisTables';
import DeptBudgetBars from '@/Components/Dashboard/DeptBudgetBars';
import ProjectBudgetBars from '@/Components/Dashboard/ProjectBudgetBars';
import {
    ANALYSIS_BODY,
    ANALYSIS_CHART_CARD,
    ANALYSIS_FILTER_BAR,
    ANALYSIS_PAGE,
    ANALYSIS_TABLE_CARD,
} from '@/Components/Dashboard/analysisLayout';
import { formatYen } from '@/Components/Dashboard/budgetChartStyle';
import EmptyState from '@/Components/EmptyState';
import { Button } from '@/Components/ui/button';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { cn } from '@/lib/utils';
import type { PageProps } from '@/types';

interface DepartmentsProps {
    filters: { period: string; state: string | null; department: string | null };
    period: { preset: string; from: string | null; to: string; label: string };
    periodOptions: FilterOption[];
    currentMonth: string;
    /** 集計の範囲（全部門／部門名／担当案件） */
    scopeLabel: string;
    /** 案件別の内訳を表示できる部門（申請者は空） */
    departmentOptions: FilterOption[];
    mode: 'departments' | 'projects';
    summary: AnalysisSummary;
    rows: DepartmentAnalysisRow[] | ProjectAnalysisRow[];
}

const STATE_OPTIONS: FilterOption[] = [
    { value: 'active', label: '進行中' },
    { value: 'completed', label: '完了' },
];

export default function DashboardDepartments({
    filters,
    period,
    periodOptions,
    currentMonth,
    scopeLabel,
    departmentOptions,
    mode,
    summary,
    rows,
}: DepartmentsProps) {
    const { errors } = usePage<PageProps>().props;

    // 条件を変えると、すぐに表示を更新する（条件は URL に残す）
    const visit = (next: { period?: PeriodValue; state?: string | null; department?: string | null }) => {
        const periodValue: PeriodValue = next.period ?? {
            period: period.preset,
            ...(period.preset === 'custom' ? { from: period.from ?? undefined, to: period.to } : {}),
        };
        const state = next.state !== undefined ? next.state : filters.state;
        const department = next.department !== undefined ? next.department : filters.department;
        router.get(
            route('dashboard.departments'),
            {
                period: periodValue.period,
                ...(periodValue.period === 'custom' ? { from: periodValue.from, to: periodValue.to } : {}),
                ...(state ? { state } : {}),
                ...(department ? { department } : {}),
            },
            { preserveScroll: true },
        );
    };

    const isEmpty = summary.count === 0;
    const canGoBack = mode === 'projects' && filters.department !== null;

    return (
        <AuthenticatedLayout
            activeKey="dashboard-departments"
            breadcrumb={[
                { label: '予算管理', icon: Wallet },
                { label: 'ダッシュボード', href: route('dashboard'), icon: LayoutDashboard },
                { label: '部門別分析' },
            ]}
            fitScreen
            pageSubtitle={`集計期間（承認日）：${period.label}　対象：${scopeLabel}`}
        >
            <Head title="部門別分析" />

            <div className={ANALYSIS_PAGE}>
                <div className={ANALYSIS_FILTER_BAR}>
                    <PeriodFilter
                        label="集計期間"
                        preset={period.preset}
                        from={period.from}
                        to={period.to}
                        options={periodOptions}
                        maxMonth={currentMonth}
                        error={errors.from ?? errors.to}
                        onChange={(value) => visit({ period: value })}
                    />
                    <FilterSelect
                        label="状況"
                        value={filters.state ?? ''}
                        allLabel="すべて"
                        options={STATE_OPTIONS}
                        onChange={(value) => visit({ state: value || null })}
                    />
                    {departmentOptions.length > 0 && (
                        <FilterSelect
                            label="部門"
                            value={filters.department ?? ''}
                            allLabel="すべて"
                            options={departmentOptions}
                            onChange={(value) => visit({ department: value || null })}
                        />
                    )}
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        className="ml-auto"
                        onClick={() => router.get(route('dashboard.departments'))}
                    >
                        クリア
                    </Button>
                </div>

                <AnalysisSummaryCards
                    items={[
                        { label: '対象案件数', value: String(summary.count), unit: '件' },
                        { label: '予算合計', value: formatYen(summary.budget), unit: '円' },
                        { label: '実績合計', value: formatYen(summary.actual), unit: '円', danger: summary.actual > summary.budget },
                        { label: '消費率', value: summary.rate.toFixed(1), unit: '%', danger: summary.rate > 100 },
                    ]}
                />

                {isEmpty ? (
                    <EmptyState icon={BarChart3} title="条件に合う承認済み案件がありません" />
                ) : (
                    <div className={cn(ANALYSIS_BODY, 'lg:grid-cols-[5fr_8fr]')}>
                        <section className={ANALYSIS_CHART_CARD}>
                            {mode === 'departments' ? (
                                <>
                                    <h2 className="text-lg font-semibold text-brand-dark">部門別 予算と実績</h2>
                                    <p className="mb-3 mt-0.5 text-xs text-brand-muted">
                                        全部門の承認済み案件の合計（万円）。
                                        {departmentOptions.length > 0 &&
                                            '案件別の内訳を表示できる部門は、棒または表の行をクリックすると内訳に移ります。'}
                                    </p>
                                    <DeptBudgetBars
                                        fill
                                        data={rows as DepartmentAnalysisRow[]}
                                        onSelect={(item) => item.id !== undefined && visit({ department: String(item.id) })}
                                    />
                                </>
                            ) : (
                                <>
                                    <div className="flex items-start justify-between gap-2">
                                        <div>
                                            <h2 className="text-lg font-semibold text-brand-dark">
                                                案件別 予算と実績（{scopeLabel}）
                                            </h2>
                                            <p className="mb-3 mt-0.5 text-xs text-brand-muted">承認済み案件の予算と実績（万円）</p>
                                        </div>
                                        {canGoBack && (
                                            <button
                                                type="button"
                                                onClick={() => visit({ department: null })}
                                                className="shrink-0 text-sm font-medium text-brand-blue hover:underline"
                                            >
                                                ← 部門別の表示に戻る
                                            </button>
                                        )}
                                    </div>
                                    <ProjectBudgetBars fill data={rows as ProjectAnalysisRow[]} />
                                </>
                            )}
                        </section>
                        <section className={ANALYSIS_TABLE_CARD}>
                            {mode === 'departments' ? (
                                <DepartmentTable
                                    rows={rows as DepartmentAnalysisRow[]}
                                    summary={summary}
                                    onSelect={(row) => visit({ department: String(row.id) })}
                                />
                            ) : (
                                <ProjectTable rows={rows as ProjectAnalysisRow[]} />
                            )}
                        </section>
                    </div>
                )}
            </div>
        </AuthenticatedLayout>
    );
}
