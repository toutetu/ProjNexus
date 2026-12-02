import {
    Bar,
    BarChart,
    CartesianGrid,
    ResponsiveContainer,
    Tooltip,
    XAxis,
    YAxis,
} from 'recharts';

import ChartArea from './ChartArea';
import { BUDGET_COLORS, formatManYen, monthTickStep } from './budgetChartStyle';

export interface MonthlyBarItem {
    month: string;
    approvedInMonth: number;
    actualInMonth: number;
}

interface MonthlyBudgetBarsProps {
    data: MonthlyBarItem[];
    formatMonth: (month: string | undefined) => string;
    heightClass?: string;
    /** 親の残りの高さいっぱいに広げる（1画面に収めるページ） */
    fill?: boolean;
}

/**
 * 月ごとの承認額と実績の棒グラフ。
 * 承認額と実績は対象の案件が異なるため（その月に承認された案件と、その月に計上された実績）、予算超過の強調はしない。
 */
export default function MonthlyBudgetBars({ data, formatMonth, heightClass = 'h-[300px]', fill = false }: MonthlyBudgetBarsProps) {
    return (
        <>
            <div className="mb-2 flex flex-wrap gap-3 text-xs text-brand-muted">
                <span className="flex items-center gap-1">
                    <span className="h-2.5 w-2.5 rounded-sm" style={{ background: BUDGET_COLORS.budget }} />
                    当月の承認額
                </span>
                <span className="flex items-center gap-1">
                    <span className="h-2.5 w-2.5 rounded-sm" style={{ background: BUDGET_COLORS.actual }} />
                    当月の実績
                </span>
            </div>
            <ChartArea fill={fill} heightClass={heightClass}>
                <ResponsiveContainer width="100%" height="100%">
                    <BarChart data={data} barGap={4}>
                        <CartesianGrid stroke="#DEE2E6" strokeDasharray="3 3" vertical={false} />
                        <XAxis
                            dataKey="month"
                            interval={monthTickStep(data.length) - 1}
                            tickFormatter={(month: string) => formatMonth(month)}
                            tick={{ fill: '#6C757D', fontSize: 11 }}
                        />
                        <YAxis
                            width={48}
                            tickFormatter={(value: number) => formatManYen(value)}
                            tick={{ fill: '#6C757D', fontSize: 12 }}
                        />
                        <Tooltip
                            cursor={{ fill: '#F8F9FA' }}
                            content={({ active, payload }) => {
                                if (!active || !payload || payload.length === 0) return null;
                                const item = payload[0]?.payload as MonthlyBarItem | undefined;
                                if (!item) return null;
                                return (
                                    <div className="rounded border border-brand-border bg-white px-3 py-2 text-sm shadow-sm">
                                        <p className="font-semibold text-brand-dark">{item.month}</p>
                                        <p className="mt-1">当月の承認額: {formatManYen(item.approvedInMonth)}万円</p>
                                        <p>当月の実績: {formatManYen(item.actualInMonth)}万円</p>
                                    </div>
                                );
                            }}
                        />
                        <Bar dataKey="approvedInMonth" fill={BUDGET_COLORS.budget} radius={[4, 4, 0, 0]} maxBarSize={24} />
                        <Bar dataKey="actualInMonth" fill={BUDGET_COLORS.actual} radius={[4, 4, 0, 0]} maxBarSize={24} />
                    </BarChart>
                </ResponsiveContainer>
            </ChartArea>
        </>
    );
}
