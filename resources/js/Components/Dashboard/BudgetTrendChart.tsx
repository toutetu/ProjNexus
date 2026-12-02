import { Link } from '@inertiajs/react';

import ChartEmptyState from './ChartEmptyState';
import ClickableCard from './ClickableCard';
import CumulativeTrendChart, { type CumulativeTrendPoint } from './CumulativeTrendChart';

export interface TrendOption {
    value: string;
    label: string;
}

interface BudgetTrendChartProps {
    /** 各月末時点の累計予算と累計実績（円）。最後の要素が今月 */
    data: CumulativeTrendPoint[];
    /** 選んだ部署に予算対象の案件がないとき true（グラフの代わりにメッセージを表示する） */
    empty?: boolean;
    /** 部署の選択肢（本部管理者と部門管理者）。空のときはプルダウンを表示しない */
    options: TrendOption[];
    selection: string | null;
    onSelectionChange: (value: string) => void;
    /** カードをクリックしたときの移動先（月次分析） */
    href: string;
}

export default function BudgetTrendChart({
    data,
    empty = false,
    options,
    selection,
    onSelectionChange,
    href,
}: BudgetTrendChartProps) {
    return (
        <ClickableCard href={href} className="flex h-full flex-col">
            <div className="mb-3">
                <div className="flex items-start justify-between gap-2">
                    <h2 className="text-lg font-semibold text-brand-dark">月次 予算と実績（累計）</h2>
                    <Link href={href} className="shrink-0 whitespace-nowrap text-sm font-medium text-brand-blue hover:underline">
                        詳細 →
                    </Link>
                </div>
                <div className="mt-0.5 flex items-start justify-between gap-2">
                    <p className="text-xs text-brand-muted">各月末時点の累計・点線は今月（集計中）（万円）</p>
                    {options.length > 0 && (
                        <select
                            aria-label="部署"
                            value={selection ?? ''}
                            onChange={(event) => onSelectionChange(event.currentTarget.value)}
                            className="shrink-0 rounded-md border border-brand-border bg-white py-1 pl-2 pr-8 text-xs text-brand-dark focus:outline-none focus:ring-2 focus:ring-brand-blue/40"
                        >
                            {options.map((option) => (
                                <option key={option.value} value={option.value}>
                                    {option.label}
                                </option>
                            ))}
                        </select>
                    )}
                </div>
            </div>
            {empty ? <ChartEmptyState fill /> : <CumulativeTrendChart fill data={data} />}
        </ClickableCard>
    );
}
