import {
    Bar,
    BarChart,
    CartesianGrid,
    Cell,
    ResponsiveContainer,
    Tooltip,
    XAxis,
    YAxis,
} from 'recharts';

import BudgetTooltipContent from './BudgetTooltipContent';
import { DeptBudgetLegend } from './DeptBudgetBars';
import { BUDGET_COLORS, formatManYen } from './budgetChartStyle';

export interface ProjectBudgetBarItem {
    id: number;
    title: string;
    budget: number;
    actual: number;
}

/** グラフに表示する最大件数（予算額の大きい順） */
export const PROJECT_BAR_LIMIT = 15;

const TITLE_MAX_LENGTH = 16;

const shorten = (title: string): string =>
    title.length > TITLE_MAX_LENGTH ? `${title.slice(0, TITLE_MAX_LENGTH)}…` : title;

/** 案件別の予算と実績の横棒グラフ。予算額の大きい順に最大15件 */
export default function ProjectBudgetBars({ data }: { data: ProjectBudgetBarItem[] }) {
    const items = [...data].sort((a, b) => b.budget - a.budget || a.id - b.id).slice(0, PROJECT_BAR_LIMIT);
    const height = Math.max(160, items.length * 36 + 40);

    return (
        <>
            <DeptBudgetLegend />
            {data.length > PROJECT_BAR_LIMIT && (
                <p className="mb-2 text-xs text-brand-muted">
                    予算額の大きい順に {PROJECT_BAR_LIMIT} 件を表示（全 {data.length} 件は下の表を参照）
                </p>
            )}
            <div style={{ height }}>
                <ResponsiveContainer width="100%" height="100%">
                    <BarChart data={items} layout="vertical" barGap={2} margin={{ left: 8, right: 16 }}>
                        <CartesianGrid stroke="#DEE2E6" strokeDasharray="3 3" horizontal={false} />
                        <XAxis
                            type="number"
                            tickFormatter={(value: number) => formatManYen(value)}
                            tick={{ fill: '#6C757D', fontSize: 12 }}
                        />
                        <YAxis
                            type="category"
                            dataKey="title"
                            width={200}
                            interval={0}
                            tickFormatter={(title: string) => shorten(title)}
                            tick={{ fill: '#495057', fontSize: 11 }}
                        />
                        <Tooltip
                            cursor={{ fill: '#F8F9FA' }}
                            content={({ active, payload }) => {
                                if (!active || !payload || payload.length === 0) return null;
                                const item = payload[0]?.payload as ProjectBudgetBarItem | undefined;
                                if (!item) return null;
                                return <BudgetTooltipContent title={item.title} budget={item.budget} actual={item.actual} />;
                            }}
                        />
                        <Bar dataKey="budget" fill={BUDGET_COLORS.budget} radius={[0, 4, 4, 0]} maxBarSize={12} />
                        <Bar dataKey="actual" radius={[0, 4, 4, 0]} maxBarSize={12}>
                            {items.map((item) => (
                                <Cell
                                    key={item.id}
                                    fill={item.actual > item.budget ? BUDGET_COLORS.over : BUDGET_COLORS.actual}
                                />
                            ))}
                        </Bar>
                    </BarChart>
                </ResponsiveContainer>
            </div>
        </>
    );
}
