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
import ChartArea from './ChartArea';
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

const NO_BREAK_SPACE = String.fromCharCode(0xa0);

// 縦軸の案件名は1行で表示する（グラフの部品は空白で折り返すため、空白を改行しない空白に置き換える）
const shorten = (title: string): string =>
    (title.length > TITLE_MAX_LENGTH ? `${title.slice(0, TITLE_MAX_LENGTH)}…` : title).replace(/ /g, NO_BREAK_SPACE);

interface ProjectBudgetBarsProps {
    data: ProjectBudgetBarItem[];
    /** 親の残りの高さいっぱいに広げる（1画面に収めるページ）。案件が少ないときは、棒の間隔が開きすぎない高さで止める */
    fill?: boolean;
}

/** 案件別の予算と実績の横棒グラフ。予算額の大きい順に最大15件 */
export default function ProjectBudgetBars({ data, fill = false }: ProjectBudgetBarsProps) {
    const items = [...data].sort((a, b) => b.budget - a.budget || a.id - b.id).slice(0, PROJECT_BAR_LIMIT);
    const height = Math.max(160, items.length * 36 + 40);
    const maxFillHeight = Math.max(220, items.length * 48 + 40);

    return (
        <>
            <DeptBudgetLegend />
            {data.length > PROJECT_BAR_LIMIT && (
                <p className="mb-2 text-xs text-brand-muted">
                    予算額の大きい順に {PROJECT_BAR_LIMIT} 件を表示（全 {data.length} 件は表を参照）
                </p>
            )}
            <ChartArea fill={fill} heightClass="" style={fill ? { maxHeight: maxFillHeight } : { height }}>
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
            </ChartArea>
        </>
    );
}
