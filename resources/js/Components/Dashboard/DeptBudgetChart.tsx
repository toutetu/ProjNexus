import { Link, router } from '@inertiajs/react';

import ChartEmptyState from './ChartEmptyState';
import ClickableCard from './ClickableCard';
import DeptBudgetBars, { type DeptBudgetBarItem } from './DeptBudgetBars';

interface DeptBudgetChartProps {
    data: DeptBudgetBarItem[];
    /** 集計期間内に対象の案件がないとき true（グラフの代わりにメッセージを表示する） */
    empty?: boolean;
    /** 集計期間の表示（例：2025/12〜2026/12） */
    periodLabel: string;
    /** all：全部門の集計値（本部管理者と部門管理者）、own：担当案件の集計（申請者） */
    scope: 'all' | 'own';
    /** カードをクリックしたときの移動先（部門別分析） */
    href: string;
    /** 案件別の内訳を表示できる部門の棒をクリックしたときの移動先 */
    departmentHref: (departmentId: number) => string;
}

export default function DeptBudgetChart({
    data,
    empty = false,
    periodLabel,
    scope,
    href,
    departmentHref,
}: DeptBudgetChartProps) {
    return (
        <ClickableCard href={href} className="flex h-full flex-col">
            <div className="mb-3 flex items-start justify-between gap-2">
                <div>
                    <h2 className="text-lg font-semibold text-brand-dark">部門別 予算と実績</h2>
                    <p className="mt-0.5 text-xs text-brand-muted">
                        {scope === 'all'
                            ? '全部門の承認済み案件の合計（万円）'
                            : '担当案件のうち、承認済み案件の合計（万円）'}
                    </p>
                    <p className="mt-0.5 text-xs text-brand-muted">集計期間（承認日）：{periodLabel}</p>
                </div>
                <Link href={href} className="shrink-0 whitespace-nowrap text-sm font-medium text-brand-blue hover:underline">
                    詳細 →
                </Link>
            </div>
            {empty ? (
                <ChartEmptyState fill />
            ) : (
                <DeptBudgetBars
                    fill
                    data={data}
                    onSelect={(item) => {
                        if (item.id !== undefined) router.visit(departmentHref(item.id));
                    }}
                />
            )}
        </ClickableCard>
    );
}
