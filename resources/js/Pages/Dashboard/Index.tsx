import { Head, router } from '@inertiajs/react';
import { AlertTriangle, Clock3, FolderOpen, TrendingUp } from 'lucide-react';

import BudgetAlertList from '@/Components/Dashboard/BudgetAlertList';
import BudgetTrendChart, { type TrendOption } from '@/Components/Dashboard/BudgetTrendChart';
import DeptBudgetChart from '@/Components/Dashboard/DeptBudgetChart';
import KpiCard from '@/Components/Dashboard/KpiCard';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';

interface DashboardProps {
    kpi: {
        activeProjects: number;
        activeDelta: number;
        pendingApprovals: number;
        averageProgressRate: number;
        budgetConsumptionRate: number;
    };
    /** 上部のバーで、ページ名に続けて表示する集計の範囲（全部門の状況／○○部の状況／担当案件の状況） */
    scopeLabel: string;
    /** 部門別グラフの集計期間（承認日） */
    departmentPeriod: { preset: string; from: string | null; to: string; label: string };
    /** all：全部門の集計値（本部管理者と部門管理者）、own：担当案件の集計（申請者） */
    departmentScope: 'all' | 'own';
    /** 集計期間内に、部門別グラフの対象の案件がないか */
    departmentEmpty: boolean;
    departmentBudget: Array<{
        id: number;
        name: string;
        budget: number;
        actual: number;
        isOwn: boolean;
        drillable: boolean;
    }>;
    /** 月次グラフの部署の選択肢（申請者は空） */
    trendOptions: TrendOption[];
    /** 月次グラフで選んでいる部署（all または部門の ID。申請者は null） */
    trendSelection: string | null;
    /** 月次グラフの対象の案件がないか */
    trendEmpty: boolean;
    budgetTrend: Array<{
        month: string;
        budget: number;
        actual: number;
    }>;
    budgetAlerts: Array<{
        id: number;
        title: string;
        department: string | null;
        budgetAmount: number;
        actualAmount: number;
        consumptionRate: number;
    }>;
    updatedAt: string;
}

export default function DashboardIndex({
    kpi,
    scopeLabel,
    departmentPeriod,
    departmentScope,
    departmentEmpty,
    departmentBudget,
    trendOptions,
    trendSelection,
    trendEmpty,
    budgetTrend,
    budgetAlerts,
    updatedAt,
}: DashboardProps) {
    const departmentsHref = route('dashboard.departments', { period: departmentPeriod.preset });
    const trendHref = route('dashboard.trend', trendSelection ? { department: trendSelection } : {});
    const activeProjectsHref = route('projects.index', { tab: 'dev', progress: 'active' });

    // 部署を選ぶと、月次グラフだけを取得し直す（選んだ部署は URL に残す）
    const changeTrendDepartment = (value: string) => {
        router.get(
            route('dashboard'),
            { trend_department: value },
            {
                only: ['budgetTrend', 'trendSelection', 'trendEmpty'],
                preserveState: true,
                preserveScroll: true,
                replace: true,
            },
        );
    };

    return (
        <AuthenticatedLayout
            activeKey="dashboard"
            fitScreen
            pageTitle="ダッシュボード"
            pageSubtitle={scopeLabel}
            headerAside={<>最終更新: {updatedAt}</>}
        >
            <Head title="ダッシュボード" />

            {/* 1画面に収める：上段に KPI、下段にグラフ2つと 70% 超の案件を並べ、下段を残りの高さいっぱいに広げる */}
            <div className="flex flex-col gap-3 fit:min-h-0 fit:flex-1">
                <section aria-label="主な指標" className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                    <KpiCard
                        compact
                        href={activeProjectsHref}
                        icon={FolderOpen}
                        label="進行中案件"
                        value={String(kpi.activeProjects)}
                        unit="件"
                        accent="cyan-blue"
                        badge={{ text: `+${kpi.activeDelta}`, tone: 'default' }}
                        footer="前週比"
                    />
                    <KpiCard
                        compact
                        href={route('projects.index', { tab: 'approval', filter: 'pending' })}
                        icon={Clock3}
                        label="承認待ち"
                        value={String(kpi.pendingApprovals)}
                        unit="件"
                        accent="yellow"
                        badge={{ text: '要対応', tone: 'warn' }}
                        footer="承認待ち一覧から対応可能"
                    />
                    <KpiCard
                        compact
                        href={activeProjectsHref}
                        icon={TrendingUp}
                        label="平均進捗率"
                        value={kpi.averageProgressRate.toFixed(1)}
                        unit="%"
                        accent="blue-purple"
                        badge={{ text: '順調', tone: 'default' }}
                        progress={kpi.averageProgressRate}
                        footer={`目標まで残り ${(100 - kpi.averageProgressRate).toFixed(1)}%`}
                    />
                    <KpiCard
                        compact
                        href={route('projects.index', { tab: 'budget' })}
                        icon={AlertTriangle}
                        label="予算消費率"
                        value={kpi.budgetConsumptionRate.toFixed(1)}
                        unit="%"
                        accent="red"
                        badge={{
                            text: kpi.budgetConsumptionRate >= 70 ? '超過リスク' : '監視中',
                            tone: 'danger',
                        }}
                        progress={kpi.budgetConsumptionRate}
                        footer="警告ライン 70%"
                    />
                </section>

                <section className="grid grid-cols-1 gap-3 lg:grid-cols-3 fit:max-h-[560px] fit:min-h-0 fit:flex-1 fit:grid-rows-[minmax(0,1fr)]">
                    <DeptBudgetChart
                        data={departmentBudget}
                        empty={departmentEmpty}
                        periodLabel={departmentPeriod.label}
                        scope={departmentScope}
                        href={departmentsHref}
                        departmentHref={(departmentId) =>
                            route('dashboard.departments', { period: departmentPeriod.preset, department: departmentId })
                        }
                    />
                    <BudgetTrendChart
                        data={budgetTrend}
                        empty={trendEmpty}
                        options={trendOptions}
                        selection={trendSelection}
                        onSelectionChange={changeTrendDepartment}
                        href={trendHref}
                    />
                    <BudgetAlertList rows={budgetAlerts} />
                </section>
            </div>
        </AuthenticatedLayout>
    );
}
