import { Link } from '@inertiajs/react';

import { cn } from '@/lib/utils';

export interface BudgetAlertRow {
    id: number;
    title: string;
    department: string | null;
    budgetAmount: number;
    actualAmount: number;
    consumptionRate: number;
}

interface BudgetAlertListProps {
    /** 消費率の高い順（最大5件） */
    rows: BudgetAlertRow[];
}

const formatCurrency = (value: number): string => `¥${Math.trunc(value).toLocaleString('ja-JP')}`;

const barClass = (rate: number): string => {
    if (rate > 100) return 'bg-brand-red';
    if (rate >= 86) return 'bg-brand-accent';
    if (rate >= 61) return 'bg-brand-blue';
    return 'bg-green-600';
};

/**
 * 予算消費 70% 超の案件の一覧。
 * グラフと横に並べるため、表ではなく縦の一覧にする。行をクリックすると、案件詳細の予算タブに移る。
 */
export default function BudgetAlertList({ rows }: BudgetAlertListProps) {
    return (
        <section className="flex h-full flex-col rounded-lg border border-brand-border bg-white p-5 shadow-sm fit:min-h-0">
            {/* 幅が狭いときは、見出しを折り返さずに、「全件を見る」を次の行に回す */}
            <div className="flex flex-wrap items-baseline justify-between gap-x-2">
                <h2 className="whitespace-nowrap text-lg font-semibold text-brand-dark">予算消費 70% 超の案件</h2>
                <Link
                    href="/projects?tab=budget&consumption=alert&state=active"
                    className="ml-auto shrink-0 whitespace-nowrap text-sm font-medium text-brand-blue hover:underline"
                >
                    全件を見る →
                </Link>
            </div>
            <p className="mb-2 mt-0.5 text-xs text-brand-muted">早期対応が必要な案件を抽出（完了した案件は除く）</p>

            {rows.length === 0 ? (
                <p className="flex flex-1 items-center justify-center py-8 text-sm text-brand-muted">
                    70%超の案件はありません
                </p>
            ) : (
                <ul className="divide-y divide-brand-border border-t border-brand-border fit:min-h-0 fit:flex-1 fit:overflow-y-auto">
                    {rows.map((row) => (
                        <li key={row.id}>
                            <Link
                                href={`/projects/${row.id}?detailTab=budget`}
                                className="block px-1 py-2 transition-colors hover:bg-brand-bg/60 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-blue/40"
                            >
                                <div className="flex items-baseline justify-between gap-2">
                                    <span className="truncate text-sm font-semibold text-brand-dark" title={row.title}>
                                        {row.title}
                                    </span>
                                    <span
                                        className={cn(
                                            'shrink-0 font-mono text-sm font-bold',
                                            row.consumptionRate > 100 ? 'text-brand-red' : 'text-brand-dark',
                                        )}
                                    >
                                        {row.consumptionRate.toFixed(0)}%
                                    </span>
                                </div>
                                <div className="mt-1.5 h-2 overflow-hidden rounded-full bg-brand-border">
                                    <div
                                        className={cn('h-full', barClass(row.consumptionRate))}
                                        style={{ width: `${Math.max(0, Math.min(100, row.consumptionRate))}%` }}
                                    />
                                </div>
                                <div className="mt-1 flex items-baseline justify-between gap-2 text-xs text-brand-muted">
                                    <span className="truncate">{row.department ?? '未設定'}</span>
                                    <span className="shrink-0 whitespace-nowrap">
                                        実績 {formatCurrency(row.actualAmount)} ／ 予算 {formatCurrency(row.budgetAmount)}
                                    </span>
                                </div>
                            </Link>
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}
